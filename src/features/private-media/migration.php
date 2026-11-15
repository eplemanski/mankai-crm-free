<?php
/**
 * SEC-001 / LB-001 — Private-media classification + migration pipeline.
 *
 * Stages (LB-001C / LB-001 final):
 *   DRY RUN → CLASSIFY → RELOCATE → VERIFY → COMPLETE
 *
 * - dry_run: inventory private candidates (no writes)
 * - classify: mark flags/owners; new marks with on-disk files protect synchronously
 * - relocate: copy into mankai-private/ (outside docroot), rewrite attachment paths
 * - verify: fingerprint check; delete public originals only after success
 * - complete: pipeline finished
 *
 * Mode `shadow` stops after classify (marks only when no sync file). Mode `physical`
 * auto-advances classify→relocate→verify for legacy inventory.
 *
 * Classification is conservative: unknown Media Library items stay public.
 * Intentional public branding/theme assets are never auto-marked private.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/service.php';
require_once __DIR__ . '/physical.php';

const MANKAI_PRIVATE_MEDIA_MIGRATION_OPT = 'mankai_private_media_migration_state';
const MANKAI_PRIVATE_MEDIA_HINT_META     = '_mankai_private_media_owner_hint';
const MANKAI_PRIVATE_MEDIA_CONTEXT_META  = '_mankai_private_media_context';

/**
 * Context keys that must remain publicly addressable (branding / theme / design).
 *
 * @return string[]
 */
function mankai_private_media_public_context_keys() {
	/**
	 * Filter intentional public private-media contexts (LB-001A).
	 *
	 * @param string[] $contexts Context keys.
	 */
	return array_values(
		array_unique(
			array_map(
				'sanitize_key',
				(array) apply_filters(
					'mankai_private_media_public_contexts',
					array(
						'crm_logo',
						'crm_support',
						'login_logo',
						'login_slide',
						'email_logo',
						'watermark',
						'session_type',
						'client_photo', // portal avatars — product policy: public
						'featured',
						'page_hero',
						'portfolio',
						'category_hero',
						'testimonial',
						'site_logo',
						'site_slideshow',
						'doc_template', // design chrome, not customer record PDFs
					)
				)
			)
		)
	);
}

/**
 * Context keys that identify confidential CRM media.
 *
 * @return string[]
 */
function mankai_private_media_confidential_context_keys() {
	/**
	 * Filter confidential private-media contexts (LB-001A).
	 *
	 * @param string[] $contexts Context keys.
	 */
	return array_values(
		array_unique(
			array_map(
				'sanitize_key',
				(array) apply_filters(
					'mankai_private_media_confidential_contexts',
					array(
						'gallery',
						'gallery_cover',
						'project_file',
						'deliverable',
						'session_deliverable',
						'print_order',
						'expense_receipt',
						'message',
						'filebase',
						'questionnaire_file',
						'client_upload',
					)
				)
			)
		)
	);
}

/**
 * Resolve the owning client user id for a CRM entity post.
 *
 * @param int $entity_id Session / gallery / message post ID.
 * @return int
 */
function mankai_private_media_entity_owner_user_id( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return 0;
	}
	return absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
}

/**
 * Collect attachment IDs that are intentionally public (branding / design).
 *
 * Deterministic: derived from current options / user avatars / known scanners.
 *
 * @return int[]
 */
function mankai_private_media_intentional_public_ids() {
	$ids = array();

	$scanners = array();
	if ( function_exists( 'mankai_filebase_usage_scan_foundation' ) ) {
		$scanners[] = 'mankai_filebase_usage_scan_foundation';
	}
	if ( function_exists( 'mankai_filebase_usage_scan_login' ) ) {
		$scanners[] = 'mankai_filebase_usage_scan_login';
	}
	if ( function_exists( 'mankai_filebase_usage_scan_email' ) ) {
		$scanners[] = 'mankai_filebase_usage_scan_email';
	}
	if ( function_exists( 'mankai_filebase_usage_scan_watermark' ) ) {
		$scanners[] = 'mankai_filebase_usage_scan_watermark';
	}

	$public_contexts = array_fill_keys( mankai_private_media_public_context_keys(), true );
	foreach ( $scanners as $fn ) {
		$refs = call_user_func( $fn );
		if ( ! is_array( $refs ) ) {
			continue;
		}
		foreach ( $refs as $ref ) {
			$ctx = sanitize_key( (string) ( $ref['context'] ?? '' ) );
			$aid = absint( $ref['attachment_id'] ?? 0 );
			if ( $aid && isset( $public_contexts[ $ctx ] ) ) {
				$ids[] = $aid;
			}
		}
	}

	// Avatars (user meta) — intentional public.
	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->usermeta ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cols = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value != '' LIMIT 500",
				'_mankai_portal_avatar'
			)
		);
		if ( is_array( $cols ) ) {
			foreach ( $cols as $raw ) {
				$aid = absint( $raw );
				if ( $aid ) {
					$ids[] = $aid;
				}
			}
		}
	}

	/**
	 * Filter the computed intentional-public attachment ID set.
	 *
	 * @param int[] $ids Attachment IDs.
	 */
	$ids = array_map( 'absint', (array) apply_filters( 'mankai_private_media_intentional_public_ids', $ids ) );
	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Whether an attachment is an intentional public exception.
 *
 * @param int $attachment_id Attachment post ID.
 * @return bool
 */
function mankai_private_media_is_intentional_public( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return false;
	}
	$ctx = sanitize_key( (string) get_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_CONTEXT_META, true ) );
	if ( $ctx && in_array( $ctx, mankai_private_media_public_context_keys(), true ) ) {
		return true;
	}
	return in_array( $attachment_id, mankai_private_media_intentional_public_ids(), true );
}

/**
 * Record that an attachment belongs to a client (owner), so the migration will classify it
 * as confidential. Upload handlers and reference scanners call this; it does not itself
 * lock delivery (that happens when the migration/mark flags it).
 *
 * @param int $attachment_id Attachment post ID.
 * @param int $owner_user_id Owning client user ID.
 * @return void
 */
function mankai_private_media_set_owner_hint( $attachment_id, $owner_user_id ) {
	$attachment_id = absint( $attachment_id );
	$owner_user_id = absint( $owner_user_id );
	if ( $attachment_id && $owner_user_id ) {
		update_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_HINT_META, $owner_user_id );
	}
}

/**
 * Mark an attachment confidential at creation (or when attached to a CRM record).
 *
 * Idempotent. Refuses to mark intentional public exceptions. Stores owner + hint when known.
 *
 * @param int    $attachment_id Attachment post ID.
 * @param int    $owner_user_id Owning client user ID (0 when staff-only / unknown).
 * @param string $context       Confidential context key (see mankai_private_media_confidential_context_keys).
 * @return bool True when marked (or already private and refreshed), false when skipped.
 */
function mankai_private_media_mark_confidential( $attachment_id, $owner_user_id = 0, $context = '' ) {
	$attachment_id = absint( $attachment_id );
	$owner_user_id = absint( $owner_user_id );
	$context       = sanitize_key( (string) $context );

	if ( ! $attachment_id ) {
		return false;
	}
	if ( $context && in_array( $context, mankai_private_media_public_context_keys(), true ) ) {
		return false;
	}
	if ( mankai_private_media_is_intentional_public( $attachment_id ) ) {
		return false;
	}

	mankai_private_media_mark( $attachment_id, true, $owner_user_id > 0 ? $owner_user_id : null );
	if ( $owner_user_id > 0 ) {
		mankai_private_media_set_owner_hint( $attachment_id, $owner_user_id );
		// Refresh owner when previously unmarked owner was missing.
		if ( ! mankai_private_media_owner( $attachment_id ) ) {
			update_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_OWNER_META, $owner_user_id );
		}
	}
	if ( $context ) {
		update_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_CONTEXT_META, $context );
	}

	// LB-001 final: when bytes exist on disk, protect synchronously (no public window).
	$attached = function_exists( 'get_attached_file' ) ? get_attached_file( $attachment_id ) : '';
	$attached = $attached ? (string) $attached : '';
	if ( $attached && file_exists( $attached ) && function_exists( 'mankai_private_media_protect_attachment_now' ) ) {
		$result = mankai_private_media_protect_attachment_now( $attachment_id );
		if ( empty( $result['ok'] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Mark many attachments confidential (idempotent).
 *
 * @param int[]  $attachment_ids Attachment IDs.
 * @param int    $owner_user_id  Owner user id.
 * @param string $context        Context key.
 * @return int Number of IDs for which mark_confidential returned true.
 */
function mankai_private_media_mark_confidential_many( $attachment_ids, $owner_user_id = 0, $context = '' ) {
	$n = 0;
	foreach ( (array) $attachment_ids as $aid ) {
		if ( mankai_private_media_mark_confidential( $aid, $owner_user_id, $context ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * CRM post types whose child attachments are confidential by parentage.
 *
 * @return string[]
 */
function mankai_private_media_confidential_parent_post_types() {
	// Retired client projects stay listed by slug, so files under their old rows stay private (fail closed).
	$types = array( 'client-projects' );
	foreach ( array( 'MANKAI_PORTAL_SESSION_CPT', 'MANKAI_PORTAL_GALLERY_CPT', 'MANKAI_PORTAL_EXPENSE_CPT', 'MANKAI_PORTAL_INVOICE_CPT' ) as $const ) {
		if ( defined( $const ) ) {
			$types[] = constant( $const );
		}
	}
	/**
	 * Filter parent post types that imply confidential child attachments.
	 *
	 * @param string[] $types Post type slugs.
	 */
	return array_values( array_unique( (array) apply_filters( 'mankai_private_media_confidential_parent_types', $types ) ) );
}

/**
 * Infer confidential ownership from attachment parent post.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{private:bool,owner:int,context:string}
 */
function mankai_private_media_classify_from_parent( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$out           = array(
		'private' => false,
		'owner'   => 0,
		'context' => '',
	);
	if ( ! $attachment_id || ! function_exists( 'get_post' ) ) {
		return $out;
	}
	$post = get_post( $attachment_id );
	if ( ! $post || empty( $post->post_parent ) ) {
		return $out;
	}
	$parent_id = absint( $post->post_parent );
	if ( ! $parent_id ) {
		return $out;
	}
	$parent_type = get_post_type( $parent_id );
	if ( ! $parent_type || ! in_array( (string) $parent_type, mankai_private_media_confidential_parent_post_types(), true ) ) {
		return $out;
	}

	$context = 'client_upload';
	if ( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) && MANKAI_PORTAL_GALLERY_CPT === $parent_type ) {
		$context = 'gallery';
	} elseif ( defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && MANKAI_PORTAL_EXPENSE_CPT === $parent_type ) {
		$context = 'expense_receipt';
	} elseif ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $parent_type ) {
		$context = 'project_file';
	}

	$out['private'] = true;
	$out['owner']   = mankai_private_media_entity_owner_user_id( $parent_id );
	$out['context'] = $context;
	return $out;
}

/**
 * Infer confidential ownership from the filebase usage refs table (when available).
 *
 * @param int $attachment_id Attachment ID.
 * @return array{private:bool,owner:int,context:string}
 */
function mankai_private_media_classify_from_refs( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$out           = array(
		'private' => false,
		'owner'   => 0,
		'context' => '',
	);
	if ( ! $attachment_id || ! function_exists( 'mankai_filebase_refs_table' ) ) {
		return $out;
	}
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return $out;
	}
	$table = mankai_filebase_refs_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	if ( ! $exists ) {
		return $out;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare( 'SELECT context, source_type, source_id FROM %i WHERE attachment_id = %d LIMIT 50', $table, $attachment_id ),
		ARRAY_A
	);
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return $out;
	}

	$public = array_fill_keys( mankai_private_media_public_context_keys(), true );
	$conf   = array_fill_keys( mankai_private_media_confidential_context_keys(), true );

	foreach ( $rows as $row ) {
		$ctx = sanitize_key( (string) ( $row['context'] ?? '' ) );
		if ( isset( $public[ $ctx ] ) ) {
			// Public exception wins — never classify as private from this attachment.
			return array(
				'private' => false,
				'owner'   => 0,
				'context' => $ctx,
			);
		}
	}

	foreach ( $rows as $row ) {
		$ctx = sanitize_key( (string) ( $row['context'] ?? '' ) );
		if ( ! isset( $conf[ $ctx ] ) ) {
			continue;
		}
		$owner = 0;
		$sid   = absint( $row['source_id'] ?? 0 );
		if ( $sid && 'post' === (string) ( $row['source_type'] ?? '' ) ) {
			$owner = mankai_private_media_entity_owner_user_id( $sid );
		}
		return array(
			'private' => true,
			'owner'   => $owner,
			'context' => $ctx,
		);
	}

	return $out;
}

/**
 * Default migration state.
 *
 * @return array<string,mixed>
 */
function mankai_private_media_migration_default_state() {
	return array(
		'status'             => 'idle', // idle | running | complete | failed
		'stage'              => 'classify', // dry_run | classify | relocate | verify | complete
		'mode'               => 'shadow', // shadow | physical
		'cursor'             => 0, // last attachment ID (keyset for relocate/verify)
		'scanned'            => 0,
		'marked'             => 0,
		'dry_run_candidates' => 0,
		'relocated'          => 0,
		'verified'           => 0,
		'skipped'            => 0,
		'failed'             => 0,
		'last_error'         => '',
		'started'            => 0,
		'updated'            => 0,
	);
}

/**
 * Begin (or reset) a migration pipeline at a given stage.
 *
 * @param array<string,mixed> $args {
 *     Stage and mode for a new migration run.
 *
 *   @type string $stage dry_run|classify|relocate|verify|complete
 *   @type string $mode  shadow|physical
 * }
 * @return array<string,mixed>
 */
function mankai_private_media_migration_begin( array $args = array() ) {
	$stage  = sanitize_key( (string) ( $args['stage'] ?? 'dry_run' ) );
	$mode   = sanitize_key( (string) ( $args['mode'] ?? 'physical' ) );
	$stages = array( 'dry_run', 'classify', 'relocate', 'verify', 'complete' );
	if ( ! in_array( $stage, $stages, true ) ) {
		$stage = 'dry_run';
	}
	if ( ! in_array( $mode, array( 'shadow', 'physical' ), true ) ) {
		$mode = 'physical';
	}

	$state           = mankai_private_media_migration_default_state();
	$state['stage']  = $stage;
	$state['mode']   = $mode;
	$state['status'] = 'idle';
	mankai_private_media_migration_save_state( $state );

	if ( 'physical' === $mode && function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}

	return mankai_private_media_migration_state();
}

/**
 * Read the current migration state (merged over defaults).
 *
 * @return array<string,mixed>
 */
function mankai_private_media_migration_state() {
	$state = get_option( MANKAI_PRIVATE_MEDIA_MIGRATION_OPT, array() );
	if ( ! is_array( $state ) ) {
		$state = array();
	}
	return array_merge( mankai_private_media_migration_default_state(), $state );
}

/**
 * Persist the migration state (stamps the updated time).
 *
 * @param array<string,mixed> $state Migration state to persist.
 * @return void
 */
function mankai_private_media_migration_save_state( array $state ) {
	$state['updated'] = time();
	update_option( MANKAI_PRIVATE_MEDIA_MIGRATION_OPT, $state, false );
}

/**
 * Classify an attachment: is it confidential CRM media, and who owns it?
 *
 * Order (LB-001A safety):
 *  1. Intentional public exception → public
 *  2. Already flagged / owner hint
 *  3. Parent CRM CPT
 *  4. Filebase usage refs (confidential contexts)
 *  5. Stored context meta from create-time marking
 *  6. Filter override
 * Unknown → public (never over-lock the Media Library).
 *
 * @param int $attachment_id Attachment post ID.
 * @return array{private:bool,owner:int}
 */
function mankai_private_media_classify_attachment( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	if ( mankai_private_media_is_intentional_public( $attachment_id ) ) {
		$default = array(
			'private' => false,
			'owner'   => 0,
		);
	} else {
		$hint       = absint( get_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_HINT_META, true ) );
		$is_private = mankai_private_media_is_private( $attachment_id ) || $hint > 0;
		$owner      = mankai_private_media_owner( $attachment_id );
		if ( ! $owner && $hint > 0 ) {
			$owner = $hint;
		}

		if ( ! $is_private ) {
			$parent = mankai_private_media_classify_from_parent( $attachment_id );
			if ( ! empty( $parent['private'] ) ) {
				$is_private = true;
				if ( ! $owner && ! empty( $parent['owner'] ) ) {
					$owner = (int) $parent['owner'];
				}
			}
		}

		if ( ! $is_private ) {
			$refs = mankai_private_media_classify_from_refs( $attachment_id );
			if ( ! empty( $refs['private'] ) ) {
				$is_private = true;
				if ( ! $owner && ! empty( $refs['owner'] ) ) {
					$owner = (int) $refs['owner'];
				}
			}
		}

		if ( ! $is_private ) {
			$ctx = sanitize_key( (string) get_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_CONTEXT_META, true ) );
			if ( $ctx && in_array( $ctx, mankai_private_media_confidential_context_keys(), true ) ) {
				$is_private = true;
			}
		}

		$default = array(
			'private' => $is_private,
			'owner'   => $owner,
		);
	}

	/**
	 * Filter the private-media classification for an attachment during migration.
	 *
	 * @param array{private:bool,owner:int} $classification
	 * @param int                           $attachment_id
	 */
	$out = apply_filters( 'mankai_private_media_classify', $default, $attachment_id );

	// Public exceptions cannot be overridden to private by filters (Phase A safety).
	if ( mankai_private_media_is_intentional_public( $attachment_id ) ) {
		return array(
			'private' => false,
			'owner'   => 0,
		);
	}

	return array(
		'private' => ! empty( $out['private'] ),
		'owner'   => absint( $out['owner'] ?? 0 ),
	);
}

/**
 * Process one bounded, resumable batch for the current stage. Returns post-batch state.
 *
 * @param int $batch_size Items to process this pass.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_run_batch( $batch_size = 100 ) {
	$batch_size = max( 1, (int) $batch_size );
	$state      = mankai_private_media_migration_state();
	$stage      = sanitize_key( (string) ( $state['stage'] ?? 'classify' ) );
	$mode       = sanitize_key( (string) ( $state['mode'] ?? 'shadow' ) );

	if ( 'complete' === $state['status'] && ( 'complete' === $stage || 'shadow' === $mode ) ) {
		return $state;
	}
	if ( 'complete' === $state['status'] && 'dry_run' === $stage ) {
		return $state;
	}

	if ( 'idle' === $state['status'] ) {
		$state['status']  = 'running';
		$state['started'] = time();
	}

	switch ( $stage ) {
		case 'dry_run':
			return mankai_private_media_migration_run_dry_run_batch( $state, $batch_size );
		case 'relocate':
			return mankai_private_media_migration_run_relocate_batch( $state, $batch_size );
		case 'verify':
			return mankai_private_media_migration_run_verify_batch( $state, $batch_size );
		case 'complete':
			$state['status'] = 'complete';
			mankai_private_media_migration_save_state( $state );
			return $state;
		case 'classify':
		default:
			return mankai_private_media_migration_run_classify_batch( $state, $batch_size );
	}
}

/**
 * DRY RUN: count private candidates without writing flags or moving files.
 *
 * @param array<string,mixed> $state      Migration state.
 * @param int                 $batch_size Batch size.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_run_dry_run_batch( array $state, $batch_size ) {
	$batch_size = max( 1, (int) $batch_size );
	$offset     = (int) $state['scanned'];
	$ids        = mankai_private_media_migration_query_attachment_ids( $batch_size, $offset, 0, false );

	if ( empty( $ids ) ) {
		$state['status'] = 'complete';
		mankai_private_media_migration_save_state( $state );
		return $state;
	}

	foreach ( $ids as $att_id ) {
		$class = mankai_private_media_classify_attachment( $att_id );
		if ( ! empty( $class['private'] ) ) {
			++$state['dry_run_candidates'];
		}
		++$state['scanned'];
		$state['cursor'] = max( (int) $state['cursor'], (int) $att_id );
	}

	if ( count( $ids ) < $batch_size ) {
		$state['status'] = 'complete';
	}

	mankai_private_media_migration_save_state( $state );
	return $state;
}

/**
 * CLASSIFY: shadow-mark private attachments (no byte moves).
 *
 * @param array<string,mixed> $state      Migration state.
 * @param int                 $batch_size Batch size.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_run_classify_batch( array $state, $batch_size ) {
	$batch_size = max( 1, (int) $batch_size );
	$offset     = (int) $state['scanned'];
	$ids        = mankai_private_media_migration_query_attachment_ids( $batch_size, $offset, 0, false );

	if ( empty( $ids ) ) {
		return mankai_private_media_migration_finish_classify_stage( $state );
	}

	foreach ( $ids as $att_id ) {
		$class = mankai_private_media_classify_attachment( $att_id );
		if ( $class['private'] && ! mankai_private_media_is_private( $att_id ) ) {
			mankai_private_media_mark( $att_id, true, $class['owner'] );
			++$state['marked'];
		} elseif ( $class['private'] && $class['owner'] > 0 && ! mankai_private_media_owner( $att_id ) ) {
			mankai_private_media_mark( $att_id, true, $class['owner'] );
		}
		++$state['scanned'];
		$state['cursor'] = max( (int) $state['cursor'], (int) $att_id );
	}

	if ( count( $ids ) < $batch_size ) {
		return mankai_private_media_migration_finish_classify_stage( $state );
	}

	mankai_private_media_migration_save_state( $state );
	return $state;
}

/**
 * After classify exhausts the library: complete (shadow) or advance to relocate (physical).
 *
 * @param array<string,mixed> $state Migration state.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_finish_classify_stage( array $state ) {
	if ( 'physical' === (string) ( $state['mode'] ?? 'shadow' ) ) {
		$state['stage']  = 'relocate';
		$state['status'] = 'running';
		$state['cursor'] = 0;
		if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
			mankai_private_media_ensure_protected_dir();
		}
	} else {
		$state['status'] = 'complete';
	}
	mankai_private_media_migration_save_state( $state );
	return $state;
}

/**
 * RELOCATE: copy private files into cp-private/ and rewrite attachment meta.
 *
 * @param array<string,mixed> $state      Migration state.
 * @param int                 $batch_size Batch size.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_run_relocate_batch( array $state, $batch_size ) {
	$batch_size = max( 1, (int) $batch_size );
	$ids        = mankai_private_media_migration_pending_private_ids( $batch_size, 'relocate' );

	if ( empty( $ids ) ) {
		$state['stage']  = 'verify';
		$state['status'] = 'running';
		$state['cursor'] = 0;
		mankai_private_media_migration_save_state( $state );
		return $state;
	}

	$relocated_before = (int) $state['relocated'];
	$skipped_before   = (int) $state['skipped'];
	foreach ( $ids as $att_id ) {
		$result = mankai_private_media_relocate_attachment( $att_id );
		if ( ! empty( $result['ok'] ) ) {
			if ( ! empty( $result['skipped'] ) ) {
				++$state['skipped'];
			} else {
				++$state['relocated'];
			}
		} else {
			++$state['failed'];
			$state['last_error'] = (string) ( $result['error'] ?? 'relocate_failed' ) . ':' . $att_id;
		}
		$state['cursor'] = max( (int) $state['cursor'], (int) $att_id );
	}

	$pending_after = mankai_private_media_migration_pending_private_ids( 1, 'relocate' );
	if ( empty( $pending_after ) ) {
		$state['stage']  = 'verify';
		$state['status'] = 'running';
		$state['cursor'] = 0;
	} elseif ( (int) $state['relocated'] === $relocated_before && (int) $state['skipped'] === $skipped_before && (int) $state['failed'] > 0 ) {
		// No progress — pause so the operator can fix sources and re-run.
		$state['status'] = 'failed';
	}

	mankai_private_media_migration_save_state( $state );
	return $state;
}

/**
 * VERIFY: confirm protected bytes; delete public originals only after success.
 *
 * @param array<string,mixed> $state      Migration state.
 * @param int                 $batch_size Batch size.
 * @return array<string,mixed>
 */
function mankai_private_media_migration_run_verify_batch( array $state, $batch_size ) {
	$batch_size = max( 1, (int) $batch_size );
	$ids        = mankai_private_media_migration_pending_private_ids( $batch_size, 'verify' );

	if ( empty( $ids ) ) {
		$state['stage']  = 'complete';
		$state['status'] = 'complete';
		mankai_private_media_migration_save_state( $state );
		return $state;
	}

	$verified_before = (int) $state['verified'];
	foreach ( $ids as $att_id ) {
		$result = mankai_private_media_verify_attachment( $att_id, array( 'delete_source' => true ) );
		if ( ! empty( $result['ok'] ) ) {
			if ( ! empty( $result['skipped'] ) ) {
				++$state['skipped'];
			} else {
				++$state['verified'];
			}
		} else {
			++$state['failed'];
			$state['last_error'] = (string) ( $result['error'] ?? 'verify_failed' ) . ':' . $att_id;
		}
		$state['cursor'] = max( (int) $state['cursor'], (int) $att_id );
	}

	$pending_after = mankai_private_media_migration_pending_private_ids( 1, 'verify' );
	if ( empty( $pending_after ) ) {
		$state['stage']  = 'complete';
		$state['status'] = 'complete';
	} elseif ( (int) $state['verified'] === $verified_before && (int) $state['failed'] > 0 ) {
		$state['status'] = 'failed';
	}

	mankai_private_media_migration_save_state( $state );
	return $state;
}

/**
 * Private attachment IDs still pending for relocate or verify (idempotent resume).
 *
 * @param int    $limit Max IDs.
 * @param string $phase relocate|verify.
 * @return array<int,int>
 */
function mankai_private_media_migration_pending_private_ids( $limit, $phase ) {
	$limit = max( 1, (int) $limit );
	$phase = sanitize_key( (string) $phase );
	$ids   = mankai_private_media_migration_query_attachment_ids( 100000, 0, 0, true );
	$out   = array();

	foreach ( $ids as $att_id ) {
		$phys   = function_exists( 'mankai_private_media_get_phys_meta' ) ? mankai_private_media_get_phys_meta( $att_id ) : array();
		$status = sanitize_key( (string) ( $phys['status'] ?? '' ) );

		if ( 'relocate' === $phase ) {
			if ( in_array( $status, array( 'copied', 'verified' ), true ) ) {
				$dest = '';
				if ( ! empty( $phys['dest_file'] ) && function_exists( 'mankai_private_media_resolve_protected_path' ) ) {
					$dest = mankai_private_media_resolve_protected_path( (string) $phys['dest_file'] );
				}
				if ( $dest && file_exists( $dest ) ) {
					continue;
				}
			}
		} elseif ( 'verified' === $status && ! empty( $phys['source_removed'] ) ) {
			continue;
		}

		$out[] = (int) $att_id;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}

	return $out;
}

/**
 * Query attachment IDs for migration batches.
 *
 * @param int  $limit         Max IDs.
 * @param int  $offset        Offset (classify/dry_run).
 * @param int  $after_id      Keyset: only IDs greater than this (relocate/verify).
 * @param bool $private_only  Restrict to flagged private attachments.
 * @return array<int,int>
 */
function mankai_private_media_migration_query_attachment_ids( $limit, $offset = 0, $after_id = 0, $private_only = false ) {
	$limit    = max( 1, (int) $limit );
	$offset   = max( 0, (int) $offset );
	$after_id = max( 0, (int) $after_id );

	$args = array(
		'post_type'              => 'attachment',
		'post_status'            => 'inherit',
		'posts_per_page'         => $private_only ? -1 : $limit,
		'offset'                 => $private_only ? 0 : $offset,
		'orderby'                => 'ID',
		'order'                  => 'ASC',
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);
	if ( $private_only ) {
		$args['meta_query'] = array(
			array(
				'key'     => MANKAI_PRIVATE_MEDIA_FLAG_META,
				'compare' => 'EXISTS',
			),
		);
	}

	$ids = get_posts( $args );
	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

	if ( $private_only && $after_id > 0 ) {
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $after_id ) {
					return (int) $id > $after_id;
				}
			)
		);
	}
	if ( $private_only && count( $ids ) > $limit ) {
		$ids = array_slice( $ids, 0, $limit );
	}

	return $ids;
}

/**
 * Roll back the shadow migration: clear every private flag/owner and reset state.
 *
 * Safe when files were never moved. After physical verify+delete, use
 * {@see mankai_private_media_migration_rollback_physical_batch()} first to restore paths.
 *
 * @param int $batch_size Attachments to unflag this pass.
 * @return int Number of attachments unflagged in this batch.
 */
function mankai_private_media_migration_rollback_batch( $batch_size = 100 ) {
	$batch_size = max( 1, (int) $batch_size );
	$ids        = get_posts(
		array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'posts_per_page'         => $batch_size,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => MANKAI_PRIVATE_MEDIA_FLAG_META,
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$ids        = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

	$unflagged = 0;
	foreach ( $ids as $att_id ) {
		mankai_private_media_mark( $att_id, false );
		++$unflagged;
	}

	if ( empty( $ids ) ) {
		update_option( MANKAI_PRIVATE_MEDIA_MIGRATION_OPT, mankai_private_media_migration_default_state(), false );
	}

	return $unflagged;
}

/**
 * Physical rollback batch: restore previous attachment paths from cp-private copies.
 *
 * Does not clear private flags (use {@see mankai_private_media_migration_rollback_batch()} for that).
 *
 * @param int $batch_size Attachments to restore this pass.
 * @return array{restored:int,failed:int,skipped:int}
 */
function mankai_private_media_migration_rollback_physical_batch( $batch_size = 100 ) {
	$batch_size = max( 1, (int) $batch_size );
	$ids        = get_posts(
		array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'posts_per_page'         => $batch_size,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => MANKAI_PRIVATE_MEDIA_PHYS_META,
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$ids        = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

	$restored = 0;
	$failed   = 0;
	$skipped  = 0;
	foreach ( $ids as $att_id ) {
		$result = mankai_private_media_rollback_attachment_physical( $att_id );
		if ( ! empty( $result['skipped'] ) ) {
			++$skipped;
		} elseif ( ! empty( $result['ok'] ) ) {
			++$restored;
		} else {
			++$failed;
		}
	}

	return array(
		'restored' => $restored,
		'failed'   => $failed,
		'skipped'  => $skipped,
	);
}

/**
 * After questionnaire / booking answers are stored, mark file_upload attachments private.
 *
 * @param int                 $entity_id Session or lead ID.
 * @param array<string,mixed> $answers   Sanitized answers keyed by field id.
 * @param array<string,mixed> $form      Form definition (optional; used to find file_upload fields).
 * @return void
 */
function mankai_private_media_mark_questionnaire_uploads( $entity_id, array $answers, array $form = array() ) {
	$entity_id = absint( $entity_id );
	$owner     = mankai_private_media_entity_owner_user_id( $entity_id );
	$file_ids  = array();

	if ( ! empty( $form ) && function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
			if ( ( $field['type'] ?? '' ) !== 'file_upload' ) {
				continue;
			}
			$fid = (string) ( $field['id'] ?? '' );
			if ( '' === $fid || ! isset( $answers[ $fid ] ) ) {
				continue;
			}
			$vals = is_array( $answers[ $fid ] ) ? $answers[ $fid ] : array( $answers[ $fid ] );
			foreach ( $vals as $v ) {
				$aid = absint( $v );
				if ( $aid ) {
					$file_ids[] = $aid;
				}
			}
		}
	} else {
		// Fallback: any positive int list values look like attachment IDs.
		foreach ( $answers as $val ) {
			if ( ! is_array( $val ) ) {
				continue;
			}
			$all_ints = true;
			foreach ( $val as $v ) {
				if ( ! is_numeric( $v ) || (int) $v < 1 ) {
					$all_ints = false;
					break;
				}
			}
			if ( $all_ints ) {
				foreach ( $val as $v ) {
					$file_ids[] = absint( $v );
				}
			}
		}
	}

	mankai_private_media_mark_confidential_many( $file_ids, $owner, 'questionnaire_file' );
}

/**
 * Purge / migrate confidential leftovers still under public uploads + public watermark cache.
 *
 * Pre-launch safe: only touches files belonging to confidential attachments or the
 * known gallery watermark cache directory. Verifies protected copies before deletes.
 *
 * @param array<string,mixed> $args {
 *     Options for the purge.
 *
 *   @type bool $dry_run When true (default), report only — no deletes/moves.
 *   @type int  $limit   Max confidential attachments to process (0 = all).
 * }
 * @return array<string,mixed>
 */
function mankai_private_media_purge_public_leftovers( $args = array() ) {
	$dry_run = ! array_key_exists( 'dry_run', $args ) || ! empty( $args['dry_run'] );
	$limit   = isset( $args['limit'] ) ? absint( $args['limit'] ) : 0;

	$report = array(
		'dry_run'               => (bool) $dry_run,
		'attachments_scanned'   => 0,
		'attachments_protected' => 0,
		'public_files_found'    => 0,
		'public_files_removed'  => 0,
		'watermarks_found'      => 0,
		'watermarks_migrated'   => 0,
		'errors'                => array(),
		'files'                 => array(),
	);

	$query = array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'posts_per_page' => $limit > 0 ? $limit : -1,
		'fields'         => 'ids',
		'meta_query'     => array(
			array(
				'key'     => MANKAI_PRIVATE_MEDIA_FLAG_META,
				'compare' => 'EXISTS',
			),
		),
		'orderby'        => 'ID',
		'order'          => 'ASC',
	);
	$ids   = get_posts( $query );
	if ( ! is_array( $ids ) ) {
		$ids = array();
	}

	foreach ( $ids as $att_id ) {
		$att_id = absint( $att_id );
		if ( ! $att_id || ! mankai_private_media_is_private( $att_id ) ) {
			continue;
		}
		++$report['attachments_scanned'];

		$leftovers = function_exists( 'mankai_private_media_list_public_leftover_files' )
			? mankai_private_media_list_public_leftover_files( $att_id )
			: array();
		foreach ( $leftovers as $file ) {
			$path = (string) ( $file['path'] ?? '' );
			if ( '' === $path || ! file_exists( $path ) ) {
				continue;
			}
			++$report['public_files_found'];
			$report['files'][] = array(
				'attachment_id' => $att_id,
				'role'          => (string) ( $file['role'] ?? '' ),
				'path'          => $path,
				'action'        => $dry_run ? 'would_protect' : 'protect',
			);
		}

		if ( $dry_run || empty( $leftovers ) ) {
			continue;
		}

		if ( ! function_exists( 'mankai_private_media_protect_attachment_now' ) ) {
			$report['errors'][] = 'protect_unavailable:' . $att_id;
			continue;
		}
		$result = mankai_private_media_protect_attachment_now( $att_id );
		if ( empty( $result['ok'] ) ) {
			$report['errors'][] = 'protect_failed:' . $att_id . ':' . (string) ( $result['error'] ?? 'unknown' );
			continue;
		}
		++$report['attachments_protected'];
		$remaining                       = mankai_private_media_list_public_leftover_files( $att_id );
		$report['public_files_removed'] += max( 0, count( $leftovers ) - count( $remaining ) );
	}

	$wm                            = mankai_private_media_migrate_public_watermark_cache( array( 'dry_run' => $dry_run ) );
	$report['watermarks_found']    = (int) ( $wm['found'] ?? 0 );
	$report['watermarks_migrated'] = (int) ( $wm['migrated'] ?? 0 );
	if ( ! empty( $wm['errors'] ) && is_array( $wm['errors'] ) ) {
		$report['errors'] = array_merge( $report['errors'], $wm['errors'] );
	}
	if ( ! empty( $wm['files'] ) && is_array( $wm['files'] ) ) {
		$report['files'] = array_merge( $report['files'], $wm['files'] );
	}

	return $report;
}

/**
 * Move gallery watermark cache files from public uploads into private storage.
 *
 * @param array<string,mixed> $args { dry_run?: bool }.
 * @return array<string,mixed>
 */
function mankai_private_media_migrate_public_watermark_cache( $args = array() ) {
	$dry_run = ! array_key_exists( 'dry_run', $args ) || ! empty( $args['dry_run'] );
	$out     = array(
		'dry_run'  => (bool) $dry_run,
		'found'    => 0,
		'migrated' => 0,
		'errors'   => array(),
		'files'    => array(),
	);

	$legacy = function_exists( 'mankai_portal_get_legacy_public_watermark_dir' )
		? mankai_portal_get_legacy_public_watermark_dir()
		: '';
	if ( ! $legacy || ! is_dir( $legacy ) ) {
		return $out;
	}

	if ( ! function_exists( 'mankai_portal_get_watermark_dir' ) ) {
		$out['errors'][] = 'watermark_dir_unavailable';
		return $out;
	}
	$dest_dir  = mankai_portal_get_watermark_dir();
	$dest_path = isset( $dest_dir['path'] ) ? (string) $dest_dir['path'] : '';
	if ( '' === $dest_path ) {
		$out['errors'][] = 'private_watermark_root_missing';
		return $out;
	}
	// If watermark dir still resolves to the legacy public path, do not "migrate" onto itself.
	if ( wp_normalize_path( $dest_path ) === wp_normalize_path( $legacy ) ) {
		$out['errors'][] = 'watermark_still_public_root';
		return $out;
	}
	if ( ! is_dir( $dest_path ) ) {
		mankai_private_media_mkdir( $dest_path );
	}

	$entries = scandir( $legacy );
	if ( ! is_array( $entries ) ) {
		return $out;
	}

	foreach ( $entries as $name ) {
		if ( ! preg_match( '/^(wm-[0-9a-f]{32}|g\d+-a\d+-wm)\.(jpe?g|png|webp|gif)$/', $name ) ) {
			continue; // Only image names the cache itself made: never guards, scripts or strays.
		}
		$src = wp_normalize_path( trailingslashit( $legacy ) . $name );
		if ( ! is_file( $src ) ) {
			continue;
		}
		++$out['found'];
		$dest           = wp_normalize_path( trailingslashit( $dest_path ) . $name );
		$out['files'][] = array(
			'src'    => $src,
			'dest'   => $dest,
			'action' => $dry_run ? 'would_migrate' : 'migrate',
		);
		if ( $dry_run ) {
			continue;
		}
		if ( file_exists( $dest ) ) {
			$src_fp  = function_exists( 'mankai_private_media_file_fingerprint' ) ? mankai_private_media_file_fingerprint( $src ) : null;
			$dest_fp = function_exists( 'mankai_private_media_file_fingerprint' ) ? mankai_private_media_file_fingerprint( $dest ) : null;
			if ( function_exists( 'mankai_private_media_fingerprints_match' ) && mankai_private_media_fingerprints_match( $src_fp, $dest_fp ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink( $src );
				++$out['migrated'];
				continue;
			}
			$out['errors'][] = 'dest_conflict:' . $name;
			continue;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		if ( ! copy( $src, $dest ) ) {
			$out['errors'][] = 'copy_failed:' . $name;
			continue;
		}
		$src_fp  = function_exists( 'mankai_private_media_file_fingerprint' ) ? mankai_private_media_file_fingerprint( $src ) : null;
		$dest_fp = function_exists( 'mankai_private_media_file_fingerprint' ) ? mankai_private_media_file_fingerprint( $dest ) : null;
		if ( function_exists( 'mankai_private_media_fingerprints_match' ) && ! mankai_private_media_fingerprints_match( $src_fp, $dest_fp ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $dest );
			$out['errors'][] = 'verify_failed:' . $name;
			continue;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		@unlink( $src );
		++$out['migrated'];
	}

	return $out;
}
