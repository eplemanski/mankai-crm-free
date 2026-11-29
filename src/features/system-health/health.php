<?php
/**
 * System Health - read-only diagnostics engine.
 *
 * Provides ONE pure entry point, mankai_portal_run_health_checks(), that runs every
 * check and returns a structured array. No output, no enqueues, no writes, no
 * transients - safe to call from anywhere (admin page, AJAX, CLI, notice).
 *
 * Each check is wrapped in its own try/catch so a single failing check can never
 * abort the rest; a thrown check is reported as status 'fail' with the message.
 *
 * Motivated by real pre-launch failures:
 *   - a fragile style dependency cascading and dropping the whole admin bundle,
 *   - leftover front slug colliding with a WP Page after a rewrite-rule regeneration,
 *   - a half-deployed plugin folder loading silently broken.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/checks-platform.php';
require_once __DIR__ . '/checks-services.php';
require_once __DIR__ . '/checks-app.php';

/**
 * Status constants for health checks.
 */
if ( ! defined( 'MANKAI_HEALTH_OK' ) ) {
	define( 'MANKAI_HEALTH_OK', 'ok' );
	define( 'MANKAI_HEALTH_WARN', 'warn' );
	define( 'MANKAI_HEALTH_FAIL', 'fail' );
}

/**
 * Staff leftover-bookmark check (existing id mkportal_rewrite).
 *
 * Passes when the 301 mapper and leftover slug constant exist.
 * Does not require pretty permalinks or a flushed leftover rewrite.
 *
 * @return array{0:string,1:string,2:string}
 */
function mankai_portal_health_staff_leftover_route_result() {
	$has_mapper = function_exists( 'mankai_admin_portal_map_front_request' );
	$has_slug   = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) && '' !== (string) MANKAI_ADMIN_PORTAL_SLUG;
	if ( ! $has_mapper || ! $has_slug ) {
		return array(
			MANKAI_HEALTH_FAIL,
			__( '301 mapper missing', 'mankai-crm' ),
			__( 'Staff leftover bookmarks cannot redirect to admin.php.', 'mankai-crm' ),
		);
	}
	return array(
		MANKAI_HEALTH_OK,
		__( '301 ready', 'mankai-crm' ),
		__( 'Old leftover front bookmarks 301 to admin.php?page=mankai. Staff does not need a live leftover rewrite. Client /account/ still needs pretty permalinks.', 'mankai-crm' ),
	);
}

/**
 * Run every system-health check and return a flat, structured list.
 *
 * Each check is its own cp_portal_health_check_<id>() in checks-platform.php or
 * checks-services.php; this function fixes their order.
 *
 * @return array<int, array{id:string,label:string,status:string,value:string,detail:string,group:string}>
 */
function mankai_portal_run_health_checks() {
	$checks = array();

	// --- 1. Environment -----------------------------------------------------
	$checks[] = mankai_portal_health_check_php_version();
	$checks[] = mankai_portal_health_check_wp_version();
	// ARCH-001: assert the bootstrap loaded every required module.
	$checks[] = mankai_portal_health_check_bootstrap_modules();
	// Audit A7-05: the vault's safety is a filesystem fact, not an assumption.
	$checks[] = mankai_portal_health_check_private_media_root();
	// SEC-010: warn while the diagnostics banner is visible.
	$checks[] = mankai_portal_health_check_diag_banner();
	$checks[] = mankai_portal_health_check_plugin_version();
	$checks[] = mankai_portal_health_check_opcache();
	// Whether the cache has room for this site: a full one makes every page slow, and only the host can raise it.
	$checks[] = mankai_portal_health_check_opcache_room();
	// How long that cache has lasted. No row when it is off or unreadable: the size row says so.
	$checks = array_merge( $checks, array_filter( array( mankai_portal_health_check_opcache_age() ) ) );
	$checks[] = mankai_portal_health_check_memory_limit();

	// --- 2. Filesystem ------------------------------------------------------
	$checks[] = mankai_portal_health_check_core_files();
	$checks[] = mankai_portal_health_check_uploads_writable();
	$checks[] = mankai_portal_health_check_gallery_upload_storage();

	// --- 3. Routing ---------------------------------------------------------
	$checks[] = mankai_portal_health_check_permalinks();
	$checks[] = mankai_portal_health_check_mkportal_rewrite();
	$checks[] = mankai_portal_health_check_mkportal_collision();

	// --- 4. Assets ----------------------------------------------------------
	$checks[] = mankai_portal_health_check_core_styles();
	$checks[] = mankai_portal_health_check_style_dep_integrity();
	$checks[] = mankai_portal_health_check_asset_safe_mode();
	$checks[] = mankai_portal_health_check_app_screens();

	// --- 5. Integrations (config presence only - no live network calls) -----
	// Stripe and PayPal are alternatives: one configured provider is enough.
	// No processor set up or chosen yet (the wizard's "Not now"): one calm line, not a PayPal warning.
	$checks = array_merge( $checks, mankai_portal_health_payments_unset() ? array( mankai_portal_health_check_payments_unset() ) : array( mankai_portal_health_check_stripe(), mankai_portal_health_check_paypal() ) );
	$checks[] = mankai_portal_health_check_smtp();

	// --- 5a. Background delivery (CONV-03/07) -------------------------------
	// WordPress runs scheduled work only when an HTTP request arrives, so
	// notification timing is best-effort. These checks make that visible rather
	// than letting a silently-dead cron look healthy.
	$checks[] = mankai_portal_health_check_wp_cron_mode();
	$checks[] = mankai_portal_health_check_wp_cron_age();
	$checks[] = mankai_portal_health_check_conv_notify_age();
	$checks[] = mankai_portal_health_check_conv_duplicates();

	// 5b. "Companion extensions" (ARCH-002) was removed; see the note in checks-services.php.

	// --- 6. Database --------------------------------------------------------
	$checks[] = mankai_portal_health_check_db_tables();

	// --- 7. Background jobs (DATA-001 observability) -------------------------
	$checks[] = mankai_portal_health_check_job_queues();

	// --- 8. Leftover storage of deleted galleries (audit B5-19) --------------
	// Read-only and bounded; see mankai_portal_health_gallery_orphan_scan(). There is
	// deliberately no reclaim action: the files may be client originals.
	$checks[] = mankai_portal_health_check_gallery_orphans();
	$checks[] = mankai_portal_health_check_legacy_requests_migration();

	/**
	 * Allow add-ons to contribute additional health checks.
	 *
	 * @param array $checks Existing normalized check rows.
	 */
	$checks = apply_filters( 'mankai_portal_health_checks', $checks );

	return array_values( array_filter( $checks ) );
}

/**
 * Run a single check callback safely and normalize its result.
 *
 * The callback returns a 3-tuple: [ status, value, detail ].
 * Any Throwable becomes a 'fail' row carrying the message, so one broken check
 * never aborts the rest.
 *
 * @param string   $id    Stable check id.
 * @param string   $label Human label.
 * @param string   $group Group key.
 * @param callable $fn    Returns array{0:string,1:string,2:string}.
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check( $id, $label, $group, $fn ) {
	$status = MANKAI_HEALTH_OK;
	$value  = '';
	$detail = '';

	try {
		$result = call_user_func( $fn );
		if ( is_array( $result ) ) {
			$status = isset( $result[0] ) ? (string) $result[0] : MANKAI_HEALTH_OK;
			$value  = isset( $result[1] ) ? (string) $result[1] : '';
			$detail = isset( $result[2] ) ? (string) $result[2] : '';
		}
	} catch ( \Throwable $e ) {
		$status = MANKAI_HEALTH_FAIL;
		$value  = __( 'check error', 'mankai-crm' );
		$detail = $e->getMessage();
	}

	if ( ! in_array( $status, array( MANKAI_HEALTH_OK, MANKAI_HEALTH_WARN, MANKAI_HEALTH_FAIL ), true ) ) {
		$status = MANKAI_HEALTH_OK;
	}

	// A row never carries the random part of the private folder's name: the screen and the copied report are shared.
	return array(
		'id'     => (string) $id,
		'label'  => (string) $label,
		'status' => $status,
		'value'  => function_exists( 'mankai_private_media_mask_text' ) ? mankai_private_media_mask_text( $value ) : $value,
		'detail' => function_exists( 'mankai_private_media_mask_text' ) ? mankai_private_media_mask_text( $detail ) : $detail,
		'group'  => (string) $group,
	);
}

/**
 * Convert a PHP ini size string (e.g. "256M", "1G", "-1") to bytes.
 *
 * @param string $value Raw ini value.
 * @return int Bytes, or 0 when unlimited / unparseable.
 */
function mankai_portal_health_bytes_from_ini( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '-1' === $value ) {
		return 0;
	}
	$unit   = strtolower( substr( $value, -1 ) );
	$number = (int) $value;
	switch ( $unit ) {
		case 'g':
			return $number * 1024 * 1024 * 1024;
		case 'm':
			return $number * 1024 * 1024;
		case 'k':
			return $number * 1024;
		default:
			return $number;
	}
}

/**
 * Of these gallery IDs, the ones with no gallery post (any status) behind them.
 *
 * A trashed gallery still exists and is not reported. ID 0 never has a post.
 *
 * @param int[]  $ids       Candidate gallery IDs (callers pass at most one batch).
 * @param string $post_type Gallery post type.
 * @return int[] IDs without a post, in input order.
 */
function mankai_portal_health_gallery_ids_without_post( array $ids, $post_type ) {
	global $wpdb;

	$ids      = array_values( array_unique( array_map( 'intval', $ids ) ) );
	$positive = array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return $id > 0;
			}
		)
	);

	$found = array();
	if ( $positive ) {
		$placeholders = implode( ',', array_fill( 0, count( $positive ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID IN ({$placeholders})", array_merge( array( (string) $post_type ), $positive ) ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$found[ (int) ( is_array( $row ) ? ( $row['ID'] ?? 0 ) : 0 ) ] = true;
		}
	}

	$missing = array();
	foreach ( $ids as $id ) {
		if ( ! isset( $found[ $id ] ) ) {
			$missing[] = $id;
		}
	}
	return $missing;
}

/**
 * Read-only scan for gallery storage whose gallery post no longer exists
 * (audit B5-19).
 *
 * Galleries now purge their private blob tree and rows on every deletion path
 * (mankai_portal_gallery_purge_for_deleted_post() from before_delete_post). A
 * gallery deleted before that fix - from the posts screen, WP-CLI, another
 * plugin or the 30-day trash purge - left `{private}/galleries/{id}/` and its
 * mankai_gallery_blobs / mankai_gallery_images rows behind, invisible everywhere. This
 * counts them.
 *
 * It deletes, moves, opens and creates nothing: those files may be a client's
 * originals, and reclaiming them is an operator decision. It deliberately does
 * not call mankai_gallery_storage_root(), which creates the directory and its deny
 * files; only stat, directory listing and file sizes are read.
 *
 * Bounded so System Health stays fast on large sites: distinct gallery IDs are
 * read per table in keyset batches up to max_ids, the directory listing stops
 * after max_dir_entries, and on-disk size is summed over at most max_files
 * files. Hitting a bound sets capped / size_partial, and the figures are then
 * minimums.
 *
 * @param array<string,int> $limits batch, max_ids, max_dir_entries, max_files.
 * @return array{db_checked:bool,dir_checked:bool,orphan_galleries:int,blob_rows:int,blob_bytes:int,image_rows:int,dirs:int,dir_bytes:int,capped:bool,size_partial:bool}
 */
function mankai_portal_health_gallery_orphan_scan( $limits = array() ) {
	global $wpdb;

	$limits = array_merge(
		array(
			'batch'           => 500,
			'max_ids'         => 5000,
			'max_dir_entries' => 5000,
			'max_files'       => 5000,
		),
		is_array( $limits ) ? array_map( 'intval', $limits ) : array()
	);
	$batch  = max( 1, $limits['batch'] );

	$out = array(
		'db_checked'       => false,
		'dir_checked'      => false,
		'orphan_galleries' => 0,
		'blob_rows'        => 0,
		'blob_bytes'       => 0,
		'image_rows'       => 0,
		'dirs'             => 0,
		'dir_bytes'        => 0,
		'capped'           => false,
		'size_partial'     => false,
	);

	// Orphan detection needs the posts table; without a database say nothing.
	if ( ! is_object( $wpdb ) || empty( $wpdb->posts ) ) {
		return $out;
	}

	$cpt     = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? (string) MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	$orphans = array();

	// --- Rows -------------------------------------------------------------
	$tables = array(
		'blobs'  => $wpdb->prefix . 'mankai_gallery_blobs',
		'images' => $wpdb->prefix . 'mankai_gallery_images',
	);
	foreach ( $tables as $kind => $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			continue;
		}
		$out['db_checked'] = true;

		$missing = array();
		$after   = -1;
		$seen    = 0;
		while ( true ) {
			if ( $seen >= $limits['max_ids'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( null !== $wpdb->get_var( $wpdb->prepare( "SELECT gallery_id FROM {$table} WHERE gallery_id > %d LIMIT 1", $after ) ) ) {
					$out['capped'] = true;
				}
				break;
			}
			$take = min( $batch, $limits['max_ids'] - $seen );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT gallery_id FROM {$table} WHERE gallery_id > %d ORDER BY gallery_id ASC LIMIT %d", $after, $take ), ARRAY_A );
			$ids   = array();
			foreach ( (array) $found as $row ) {
				$ids[] = (int) ( is_array( $row ) ? ( $row['gallery_id'] ?? 0 ) : 0 );
			}
			if ( ! $ids ) {
				break;
			}
			$seen += count( $ids );
			$after = max( $ids );
			foreach ( mankai_portal_health_gallery_ids_without_post( $ids, $cpt ) as $gallery_id ) {
				$missing[] = $gallery_id;
			}
			if ( count( $ids ) < $take ) {
				break;
			}
		}

		foreach ( array_chunk( $missing, $batch ) as $chunk ) {
			if ( 'blobs' === $kind ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$agg                = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(bytes), 0) AS b FROM {$table} WHERE gallery_id IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ), ARRAY_A );
				$out['blob_rows']  += (int) ( is_array( $agg ) ? ( $agg['n'] ?? 0 ) : 0 );
				$out['blob_bytes'] += (int) ( is_array( $agg ) ? ( $agg['b'] ?? 0 ) : 0 );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$out['image_rows'] += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE gallery_id IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
			}
			foreach ( $chunk as $gallery_id ) {
				$orphans[ $gallery_id ] = true;
			}
		}
	}

	// --- Directories: {private root}/galleries/{gallery_id}/ ------------------
	$root = function_exists( 'mankai_private_media_storage_root' ) ? (string) mankai_private_media_storage_root() : '';
	$root = '' !== $root ? rtrim( str_replace( '\\', '/', $root ), '/' ) . '/galleries' : '';
	if ( '' !== $root && is_dir( $root ) && is_readable( $root ) ) {
		$handle = opendir( $root );
		if ( false !== $handle ) {
			$out['dir_checked'] = true;

			$candidates = array();
			$entries    = 0;
			while ( false !== ( $entry = readdir( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}
				if ( ++$entries > $limits['max_dir_entries'] ) {
					$out['capped'] = true;
					break;
				}
				$path = $root . '/' . $entry;
				if ( ! ctype_digit( $entry ) || is_link( $path ) || ! is_dir( $path ) ) {
					continue;
				}
				$candidates[] = (int) $entry;
			}
			closedir( $handle );

			$budget = max( 0, $limits['max_files'] );
			foreach ( array_chunk( $candidates, $batch ) as $chunk ) {
				foreach ( mankai_portal_health_gallery_ids_without_post( $chunk, $cpt ) as $gallery_id ) {
					++$out['dirs'];
					$orphans[ $gallery_id ] = true;

					if ( $budget < 1 ) {
						$out['size_partial'] = true;
						continue;
					}
					try {
						$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $gallery_id, FilesystemIterator::SKIP_DOTS ) );
						foreach ( $files as $file ) {
							if ( $budget < 1 ) {
								$out['size_partial'] = true;
								break;
							}
							if ( $file->isFile() && ! $file->isLink() ) {
								$out['dir_bytes'] += (int) $file->getSize();
								--$budget;
							}
						}
					} catch ( \Throwable $e ) {
						$out['size_partial'] = true;
					}
				}
			}
		}
	}

	$out['orphan_galleries'] = count( $orphans );
	return $out;
}

/**
 * Health tuple for leftover storage of deleted galleries (audit B5-19).
 *
 * WARN whenever any orphaned blob row, image row or directory exists. The
 * detail says plainly that nothing was removed and that reclaiming is the
 * operator's call; there is no action attached to this check.
 *
 * @param array<string,mixed>|null $scan Pre-computed scan (tests), else runs one.
 * @return array{0:string,1:string,2:string}
 */
function mankai_portal_health_gallery_orphans_result( $scan = null ) {
	$scan = is_array( $scan ) ? $scan : mankai_portal_health_gallery_orphan_scan();

	if ( empty( $scan['db_checked'] ) && empty( $scan['dir_checked'] ) ) {
		return array( MANKAI_HEALTH_OK, __( 'not applicable', 'mankai-crm' ), __( 'No gallery storage tables or directory were found.', 'mankai-crm' ) );
	}

	$bound = ! empty( $scan['capped'] )
		? __( 'The scan stopped at its size limit, so these are minimum figures.', 'mankai-crm' )
		: '';

	$galleries = (int) ( $scan['orphan_galleries'] ?? 0 );
	if ( $galleries < 1 ) {
		return array( MANKAI_HEALTH_OK, __( 'none found', 'mankai-crm' ), $bound );
	}

	$format = static function ( $bytes ) {
		$bytes = max( 0, (int) $bytes );
		return function_exists( 'size_format' ) ? (string) size_format( $bytes, 1 ) : round( $bytes / 1048576, 1 ) . ' MB';
	};
	$disk   = ! empty( $scan['size_partial'] )
		/* translators: %s: formatted size */
		? sprintf( __( 'at least %s', 'mankai-crm' ), $format( $scan['dir_bytes'] ?? 0 ) )
		/* translators: %s: formatted size */
		: sprintf( __( 'about %s', 'mankai-crm' ), $format( $scan['dir_bytes'] ?? 0 ) );

	$detail = sprintf(
		/* translators: 1: blob row count, 2: recorded size, 3: image row count, 4: directory count, 5: size on disk */
		__( '%1$d blob rows (%2$s recorded), %3$d image rows and %4$d directories (%5$s on disk) belong to galleries whose post no longer exists, left by deletions made before gallery storage was cleaned up on every deletion path. Nothing has been deleted: these may be client originals, and reclaiming them is an operator decision.', 'mankai-crm' ),
		(int) ( $scan['blob_rows'] ?? 0 ),
		$format( $scan['blob_bytes'] ?? 0 ),
		(int) ( $scan['image_rows'] ?? 0 ),
		(int) ( $scan['dirs'] ?? 0 ),
		$disk
	);
	if ( '' !== $bound ) {
		$detail .= ' ' . $bound;
	}

	return array(
		MANKAI_HEALTH_WARN,
		sprintf(
			/* translators: %d: number of deleted galleries */
			_n( '%d deleted gallery still has storage', '%d deleted galleries still have storage', $galleries, 'mankai-crm' ),
			$galleries
		),
		$detail,
	);
}

/**
 * Convenience: summarize check results into counts + overall status.
 *
 * @param array|null $checks Optional pre-computed checks; runs them if omitted.
 * @return array{ok:int,warn:int,fail:int,total:int,overall:string}
 */
function mankai_portal_health_summary( $checks = null ) {
	if ( null === $checks ) {
		$checks = mankai_portal_run_health_checks();
	}
	$ok   = 0;
	$warn = 0;
	$fail = 0;
	foreach ( (array) $checks as $c ) {
		switch ( $c['status'] ?? '' ) {
			case MANKAI_HEALTH_FAIL:
				++$fail;
				break;
			case MANKAI_HEALTH_WARN:
				++$warn;
				break;
			default:
				++$ok;
				break;
		}
	}
	$overall = $fail > 0 ? MANKAI_HEALTH_FAIL : ( $warn > 0 ? MANKAI_HEALTH_WARN : MANKAI_HEALTH_OK );
	return array(
		'ok'      => $ok,
		'warn'    => $warn,
		'fail'    => $fail,
		'total'   => count( (array) $checks ),
		'overall' => $overall,
	);
}

/**
 * Core plugin files that must exist for the portal to function.
 * Shared by the full check and the cheap on-load quick check (single source).
 *
 * @return array<int,string> Paths relative to MANKAI_PORTAL_DIR.
 */
function mankai_portal_health_required_core_files() {
	return array(
		'mankai-crm.php',
		'src/bootstrap.php',
		'src/shell/router.php',
		'assets/css/shared.css',
		'assets/css/admin.css',
		'assets/css/shell/staff-base.css',
	);
}

/**
 * Custom tables (sans prefix) the plugin relies on at runtime.
 * Shared by the full check and the cheap on-load quick check (single source).
 *
 * @return array<int,string>
 */
function mankai_portal_health_required_tables() {
	// DATA-003: single source of truth — the lifecycle registry — so the
	// health check can never drift from the installers again.
	if ( function_exists( 'mankai_portal_lifecycle_tables' ) ) {
		return array_keys( mankai_portal_lifecycle_tables() );
	}

	// Audit A6-29: this fallback listed 5 of the 17 registered tables. It
	// omitted the gallery, contact and mail-log tables and all six
	// conversation tables. It is unreachable today - core/lifecycle.php loads
	// before this file in every normal boot - but it was one manifest reorder
	// away from reporting "all 5 present" while 12 real tables went unchecked,
	// which is worse than no check at all. The list is now complete, and
	// SystemHealthRequiredTablesTest holds it against the registry so it
	// cannot silently drift again.
	return array(
		'mankai_portal_activity_log',
		'mankai_calendar_availability',
		'mankai_calendar_blocked',
		'mankai_media_refs',
		'mankai_portal_jobs',
		'mankai_gallery_images',
		'mankai_gallery_blobs',
		'mankai_contacts',
		'mankai_contact_emails',
		'mankai_mail_log',
		'mankai_conversations',
		'mankai_conversation_messages',
		'mankai_conversation_participants',
		'mankai_conversation_email_claims',
		'mankai_conversation_events',
		'mankai_conversation_tokens',
		'mankai_conversation_action_cards',
	);
}

/**
 * Transient key for the cached quick (on-load) health result.
 */
if ( ! defined( 'MANKAI_HEALTH_QUICK_TRANSIENT' ) ) {
	define( 'MANKAI_HEALTH_QUICK_TRANSIENT', 'mankai_portal_health_quick' );
}

/**
 * The language the quick summary is written in: its failed checks are named in the language in force, so a summary
 * kept in another language is made again.
 *
 * @return string
 */
function mankai_portal_health_quick_lang() {
	return function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
}

/**
 * Cheap, transient-cached subset of health checks for the every-request path.
 *
 * Runs ONLY O(1)-ish checks (file_exists on core files, a get_option for
 * permalinks + asset safe-mode, and a few cheap SHOW TABLES) - never the full
 * sweep (no WP_Query slug-collision scan, no wp_styles dependency walk, no
 * integration probing). The result is cached in a short transient so even this
 * subset does not recompute on every page load.
 *
 * @param bool $force Bypass + refresh the cache.
 * @return array{fail:int,warn:int,overall:string,fails:array<int,string>,lang:string}
 */
function mankai_portal_health_quick_check( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( MANKAI_HEALTH_QUICK_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['overall'] ) && ( $cached['lang'] ?? '' ) === mankai_portal_health_quick_lang() ) {
			return $cached;
		}
	}

	$checks = array();

	// Core files present (file_exists only).
	$checks[] = mankai_portal_health_check(
		'core_files',
		__( 'Core plugin files', 'mankai-crm' ),
		'filesystem',
		static function () {
			if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'MANKAI_PORTAL_DIR undefined', 'mankai-crm' ), '' );
			}
			$dir     = trailingslashit( MANKAI_PORTAL_DIR );
			$missing = array();
			foreach ( mankai_portal_health_required_core_files() as $rel ) {
				if ( ! file_exists( $dir . $rel ) ) {
					$missing[] = $rel;
				}
			}
			return $missing
			? array( MANKAI_HEALTH_FAIL, sprintf( /* translators: %d: number of missing files */ _n( '%d file missing', '%d files missing', count( $missing ), 'mankai-crm' ), count( $missing ) ), implode( ', ', $missing ) )
			: array( MANKAI_HEALTH_OK, '', '' );
		}
	);

	// Client/public pretty permalinks (single get_option). Staff does not fail this.
	$checks[] = mankai_portal_health_check(
		'permalinks',
		__( 'Permalink structure', 'mankai-crm' ),
		'routing',
		static function () {
			return '' === (string) get_option( 'permalink_structure', '' )
			? array( MANKAI_HEALTH_FAIL, __( 'Plain', 'mankai-crm' ), '' )
			: array( MANKAI_HEALTH_OK, '', '' );
		}
	);

	// Asset safe-mode flag from last render (single get_option; warn only).
	$checks[] = mankai_portal_health_check(
		'asset_safe_mode',
		__( 'Asset safe-mode', 'mankai-crm' ),
		'assets',
		static function () {
			return '' === (string) get_option( 'mankai_portal_asset_safe_mode_last', '' )
			? array( MANKAI_HEALTH_OK, '', '' )
			: array( MANKAI_HEALTH_WARN, __( 'triggered', 'mankai-crm' ), '' );
		}
	);

	// Required tables present (a few cheap SHOW TABLES).
	$checks[] = mankai_portal_health_check(
		'db_tables',
		__( 'Custom database tables', 'mankai-crm' ),
		'database',
		static function () {
			global $wpdb;
			if ( ! ( $wpdb instanceof wpdb ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'no database', 'mankai-crm' ), '' );
			}
			$missing = array();
			foreach ( mankai_portal_health_required_tables() as $suffix ) {
				$table  = $wpdb->prefix . $suffix;
				$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $exists !== $table ) {
					$missing[] = $suffix;
				}
			}
			return $missing
			? array( MANKAI_HEALTH_FAIL, sprintf( /* translators: %d: number of missing tables */ _n( '%d table missing', '%d tables missing', count( $missing ), 'mankai-crm' ), count( $missing ) ), implode( ', ', $missing ) )
			: array( MANKAI_HEALTH_OK, '', '' );
		}
	);

	$fails = array();
	foreach ( $checks as $c ) {
		if ( MANKAI_HEALTH_FAIL === ( $c['status'] ?? '' ) ) {
			$fails[] = (string) $c['label'];
		}
	}
	$summary = mankai_portal_health_summary( $checks );

	$result = array(
		'fail'    => (int) $summary['fail'],
		'warn'    => (int) $summary['warn'],
		'overall' => (string) $summary['overall'],
		'fails'   => $fails,
		'lang'    => mankai_portal_health_quick_lang(),
	);

	set_transient( MANKAI_HEALTH_QUICK_TRANSIENT, $result, 5 * MINUTE_IN_SECONDS );

	return $result;
}
