<?php
/**
 * One-time, non-destructive copy of open client action-request rows onto
 * conversation task cards. Never writes project_action_items or cp_project_tasks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_LEGACY_REQUESTS_MIGRATION_OPTION = 'mankai_legacy_requests_migration_v1';
const MANKAI_LEGACY_REQUESTS_MIGRATION_LOCK   = 'mankai_legacy_requests_migration_lock';
const MANKAI_LEGACY_REQUESTS_MIGRATION_VER    = 'v1';
const MANKAI_LEGACY_ACTION_ITEMS_CRON_CLEAR   = 'mankai_legacy_action_items_cron_cleared_v1';

/**
 * Migration report option (defaults for a fresh site).
 *
 * @return array<string,mixed>
 */
function mankai_legacy_requests_report() {
	$raw      = function_exists( 'get_option' ) ? get_option( MANKAI_LEGACY_REQUESTS_MIGRATION_OPTION, array() ) : array();
	$out      = is_array( $raw ) ? $raw : array();
	$defaults = array(
		'state'           => '',
		'processed'       => 0,
		'created'         => 0,
		'skipped'         => 0,
		'no_conversation' => 0,
		'studio_todos'    => 0,
		'done_rows'       => 0,
		'last_run'        => '',
	);
	return array_merge( $defaults, $out );
}

/**
 * Saves the legacy requests migration report.
 *
 * @param array<string,mixed> $report Report.
 * @return void
 */
function mankai_legacy_requests_save_report( array $report ) {
	if ( function_exists( 'update_option' ) ) {
		update_option( MANKAI_LEGACY_REQUESTS_MIGRATION_OPTION, $report, false );
	}
}

/**
 * Private directory for the export JSON (never uploads).
 *
 * @return string
 */
function mankai_legacy_requests_storage_dir() {
	$root = '';
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$root = (string) mankai_private_media_storage_root();
	}
	if ( '' === $root ) {
		return '';
	}
	$dir = $root . '/legacy-action-items';
	if ( function_exists( 'wp_normalize_path' ) ) {
		$dir = wp_normalize_path( $dir );
	}
	if ( ! is_dir( $dir ) ) {
		if ( function_exists( 'wp_mkdir_p' ) ) {
			mankai_private_media_mkdir( $dir );
		} elseif ( ! @mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			return '';
		}
	}
	return is_dir( $dir ) ? $dir : '';
}

/**
 * Existing export for this migration version, if any.
 *
 * @return string Absolute path or empty.
 */
function mankai_legacy_requests_existing_export() {
	$report = mankai_legacy_requests_report();
	$known  = isset( $report['export_file'] ) ? (string) $report['export_file'] : '';
	if ( '' !== $known && is_file( $known ) ) {
		return $known;
	}
	$dir = mankai_legacy_requests_storage_dir();
	if ( '' === $dir ) {
		return '';
	}
	$found = glob( $dir . '/legacy-action-items-*.json' );
	if ( is_array( $found ) && ! empty( $found ) ) {
		sort( $found );
		return (string) $found[0];
	}
	return '';
}

/**
 * Session posts that store project_action_items.
 *
 * @return int[]
 */
function mankai_legacy_requests_post_ids() {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->posts, $wpdb->postmeta ) ) {
		return array();
	}
	$types = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		$types[] = MANKAI_PORTAL_SESSION_CPT;
	}
	$types = array_values( array_filter( array_unique( $types ) ) );
	if ( ! $types ) {
		$types = array( 'mankai_crm_session' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE pm.meta_key = %s AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND p.post_status <> %s ORDER BY p.ID ASC',
			array_merge( array( 'mankai_project_action_items' ), $types, array( 'trash' ) )
		)
	);
	if ( ! is_array( $ids ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'absint', $ids ) ) );
}

/**
 * Write every session post's raw project_action_items array to private JSON.
 *
 * Runs once per migration version.
 *
 * @return string Path written or already present, or empty on failure.
 */
function mankai_legacy_requests_export() {
	$existing = mankai_legacy_requests_existing_export();
	if ( '' !== $existing ) {
		return $existing;
	}
	$dir = mankai_legacy_requests_storage_dir();
	if ( '' === $dir ) {
		return '';
	}
	$stamp = function_exists( 'current_time' ) ? current_time( 'Ymd-His' ) : gmdate( 'Ymd-His' );
	$path  = $dir . '/legacy-action-items-' . $stamp . '.json';
	$posts = array();
	foreach ( mankai_legacy_requests_post_ids() as $post_id ) {
		$raw                        = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, 'mankai_project_action_items', true ) : array();
		$posts[ (string) $post_id ] = is_array( $raw ) ? $raw : array();
	}
	$payload = array(
		'version'     => MANKAI_LEGACY_REQUESTS_MIGRATION_VER,
		'exported_at' => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
		'posts'       => $posts,
	);
	$json    = (string) wp_json_encode( $payload );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$ok = false !== file_put_contents( $path, $json );
	if ( ! $ok || ! is_file( $path ) ) {
		return '';
	}
	$report                = mankai_legacy_requests_report();
	$report['export_file'] = $path;
	mankai_legacy_requests_save_report( $report );
	return $path;
}

/**
 * Court the old Action requests code used: missing / unknown → client.
 *
 * @param array<string,mixed> $row Raw row.
 * @return string me|client|later
 */
function mankai_legacy_requests_row_court( array $row ) {
	if ( function_exists( 'mankai_portal_unify_normalize_action_court' ) ) {
		return mankai_portal_unify_normalize_action_court( $row['court'] ?? '' );
	}
	$court = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $row['court'] ?? '' ) ) : strtolower( (string) ( $row['court'] ?? '' ) );
	if ( 'me' === $court || 'later' === $court ) {
		return $court;
	}
	return 'client';
}

/**
 * Returns a legacy request row status, treating unknown values as open.
 *
 * @param array<string,mixed> $row Raw row.
 * @return string open|completed|archived
 */
function mankai_legacy_requests_row_status( array $row ) {
	$status = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $row['status'] ?? 'open' ) ) : strtolower( (string) ( $row['status'] ?? 'open' ) );
	if ( ! in_array( $status, array( 'open', 'completed', 'archived' ), true ) ) {
		return 'open';
	}
	return $status;
}

/**
 * Stable item id without rewriting stored meta.
 *
 * @param array<string,mixed> $row     Raw row.
 * @param int                 $post_id Post ID.
 * @param int                 $idx     1-based index in the stored array.
 * @return string
 */
function mankai_legacy_requests_row_item_id( array $row, $post_id, $idx ) {
	$item_id = (string) ( $row['item_id'] ?? '' );
	if ( '' === $item_id ) {
		$item_id = 'ai_' . absint( $post_id ) . '_' . absint( $idx );
	}
	return function_exists( 'sanitize_key' ) ? sanitize_key( $item_id ) : $item_id;
}

/**
 * Whether a card already carries this legacy item id.
 *
 * @param string $legacy_item_id Item id.
 * @return bool
 */
function mankai_legacy_requests_card_exists( $legacy_item_id ) {
	global $wpdb;
	$legacy_item_id = (string) $legacy_item_id;
	if ( '' === $legacy_item_id || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_conv_cards_table' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$table  = mankai_conv_cards_table();
	$needle = '"legacy_item_id":"' . $legacy_item_id . '"';
	$like   = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $needle ) : $needle;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$found = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT id FROM %i WHERE meta LIKE %s LIMIT 1',
			$table,
			'%' . $like . '%'
		)
	);
	return absint( $found ) > 0;
}

/**
 * Conversation for this session/project. Same lookup order as
 * mankai_portal_obligation_conversation_id, but read-only: never get-or-create.
 *
 * @param int $post_id Entity post ID.
 * @param int $user_id Preferred client user.
 * @return int
 */
function mankai_legacy_requests_conversation_id( $post_id, $user_id ) {
	$post_id = absint( $post_id );
	$user_id = absint( $user_id );

	if ( $post_id && function_exists( 'get_post_meta' ) ) {
		$stored = absint( get_post_meta( $post_id, '_mankai_conversation_id', true ) );
		if ( $stored > 0 && function_exists( 'mankai_conv_get' ) && is_array( mankai_conv_get( $stored ) ) ) {
			return $stored;
		}
		if ( $stored > 0 && ! function_exists( 'mankai_conv_get' ) ) {
			return $stored;
		}
	}

	if ( $user_id < 1 && $post_id && function_exists( 'get_post_meta' ) ) {
		$user_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
	}
	if ( $user_id < 1 ) {
		return 0;
	}
	$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	if ( $contact_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_get_for_contact' ) ) {
		return absint( mankai_conv_get_for_contact( $contact_id ) );
	}
	return 0;
}

/**
 * Copy one open client row onto a custom card. Never writes action-item meta.
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $row     Raw row.
 * @param int                 $idx     1-based index.
 * @return string created|skipped|no_conversation|studio_todos|done_rows
 */
function mankai_legacy_requests_migrate_row( $post_id, array $row, $idx ) {
	$post_id = absint( $post_id );
	$court   = mankai_legacy_requests_row_court( $row );
	$status  = mankai_legacy_requests_row_status( $row );
	if ( 'me' === $court || 'later' === $court ) {
		return 'studio_todos';
	}
	if ( 'open' !== $status ) {
		return 'done_rows';
	}

	$item_id = mankai_legacy_requests_row_item_id( $row, $post_id, $idx );
	if ( mankai_legacy_requests_card_exists( $item_id ) ) {
		return 'skipped';
	}

	$user_id = absint( $row['client_user_id'] ?? 0 );
	if ( $user_id < 1 && function_exists( 'get_post_meta' ) ) {
		$user_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
	}
	$conversation_id = mankai_legacy_requests_conversation_id( $post_id, $user_id );
	if ( $conversation_id < 1 ) {
		return 'no_conversation';
	}

	if ( ! function_exists( 'mankai_conv_card_create' ) ) {
		return 'no_conversation';
	}

	$pt          = function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$session_id  = ( $session_cpt === $pt ) ? $post_id : 0;

	$title = function_exists( 'sanitize_text_field' )
		? sanitize_text_field( (string) ( $row['title'] ?? '' ) )
		: trim( (string) ( $row['title'] ?? '' ) );
	if ( '' === $title ) {
		$title = 'Action Request';
	}
	$body = (string) ( $row['description'] ?? '' );
	if ( function_exists( 'wp_kses_post' ) ) {
		$body = wp_kses_post( $body );
	}
	$due = (string) ( $row['due_date'] ?? '' );
	if ( '' === $due ) {
		$due = (string) ( $row['when'] ?? '' );
	}

	$card_id = mankai_conv_card_create(
		$conversation_id,
		array(
			'action_type'     => 'custom',
			'title'           => $title,
			'body'            => $body,
			'due_at'          => ( '' !== $due ) ? $due : null,
			'cta_label'       => __( 'Mark done', 'mankai-crm' ),
			'session_id'      => $session_id,
			'project_id'      => $post_id,
			'notify'          => 0,
			'created_by_type' => 'system',
			'created_by_id'   => 0,
			'meta'            => array(
				'source'         => 'legacy_action_item',
				'legacy_item_id' => $item_id,
			),
		)
	);
	return $card_id > 0 ? 'created' : 'skipped';
}

/**
 * Process up to $limit posts that still have raw action-item rows.
 *
 * @param int $limit Posts per batch.
 * @return array<string,mixed> Updated report.
 */
function mankai_legacy_requests_migrate_batch( int $limit = 40 ) {
	$limit  = max( 1, min( 200, $limit ) );
	$report = mankai_legacy_requests_report();
	if ( 'done' === (string) ( $report['state'] ?? '' ) ) {
		return $report;
	}

	$export = mankai_legacy_requests_export();
	if ( '' === $export ) {
		$report['state']    = 'pending';
		$report['last_run'] = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		mankai_legacy_requests_save_report( $report );
		return $report;
	}

	$report = mankai_legacy_requests_report();
	if ( empty( $report['export_file'] ) ) {
		$report['export_file'] = $export;
	}

	$ids             = mankai_legacy_requests_post_ids();
	$offset          = absint( $report['processed'] ?? 0 );
	$batch           = array_slice( $ids, $offset, $limit );
	$report['state'] = 'running';

	foreach ( $batch as $post_id ) {
		$raw  = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, 'mankai_project_action_items', true ) : array();
		$rows = is_array( $raw ) ? $raw : array();
		$idx  = 0;
		foreach ( $rows as $row ) {
			++$idx;
			if ( ! is_array( $row ) ) {
				continue;
			}
			$bucket = mankai_legacy_requests_migrate_row( $post_id, $row, $idx );
			if ( isset( $report[ $bucket ] ) ) {
				$report[ $bucket ] = absint( $report[ $bucket ] ) + 1;
			}
		}
		$report['processed'] = absint( $report['processed'] ) + 1;
	}

	$report['last_run'] = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
	if ( $report['processed'] >= count( $ids ) ) {
		$report['state'] = 'done';
	}
	mankai_legacy_requests_save_report( $report );
	return $report;
}

/**
 * Admin-only batched runner. No cron.
 *
 * @return void
 */
function mankai_legacy_requests_maybe_run() {
	if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
		return;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$report = mankai_legacy_requests_report();
	if ( 'done' === (string) ( $report['state'] ?? '' ) ) {
		return;
	}
	if ( function_exists( 'get_transient' ) && get_transient( MANKAI_LEGACY_REQUESTS_MIGRATION_LOCK ) ) {
		return;
	}
	if ( function_exists( 'set_transient' ) ) {
		set_transient( MANKAI_LEGACY_REQUESTS_MIGRATION_LOCK, 1, 20 );
	}
	mankai_legacy_requests_migrate_batch( 40 );
	if ( function_exists( 'delete_transient' ) ) {
		delete_transient( MANKAI_LEGACY_REQUESTS_MIGRATION_LOCK );
	}
}

/**
 * One-line dismissible notice after the copy finishes, when it moved something (a site with no open requests,
 * a new install among them, is told nothing).
 *
 * @return void
 */
function mankai_legacy_requests_admin_notice() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$report = mankai_legacy_requests_report();
	if ( 'done' !== (string) ( $report['state'] ?? '' ) || ! empty( $report['notice_dismissed'] ) ) {
		return;
	}
	if ( isset( $_GET['mankai_legacy_requests_dismiss'] ) && function_exists( 'wp_verify_nonce' ) ) {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( wp_verify_nonce( $nonce, 'mankai_legacy_requests_dismiss' ) ) {
			$report['notice_dismissed'] = 1;
			mankai_legacy_requests_save_report( $report );
			return;
		}
	}
	$n = absint( $report['created'] ?? 0 );
	$m = absint( $report['no_conversation'] ?? 0 );
	if ( $n < 1 ) {
		return;
	}
	$dismiss = '';
	if ( function_exists( 'wp_nonce_url' ) && function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
		$dismiss = wp_nonce_url( add_query_arg( 'mankai_legacy_requests_dismiss', '1', admin_url() ), 'mankai_legacy_requests_dismiss' );
	}
	echo '<div class="notice notice-info is-dismissible cp-admin-notice"><p>';
	echo esc_html(
		sprintf(
			/* translators: 1: cards created, 2: rows with no conversation */
			__( 'Moved %1$d open requests to Messages tasks. %2$d could not be matched to a client conversation. See Settings, then System health.', 'mankai-crm' ),
			$n,
			$m
		)
	);
	if ( $dismiss ) {
		echo ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'mankai-crm' ) . '</a>';
	}
	echo '</p></div>';
}

/**
 * System health 3-tuple for the migration report.
 *
 * @return array{0:string,1:string,2:string}
 */
function mankai_legacy_requests_health_result() {
	$report = mankai_legacy_requests_report();
	$state  = (string) ( $report['state'] ?? '' );
	$value  = sprintf(
		/* translators: 1: created 2: unmatched 3: skipped */
		__( '%1$d created · %2$d unmatched · %3$d already copied', 'mankai-crm' ),
		absint( $report['created'] ?? 0 ),
		absint( $report['no_conversation'] ?? 0 ),
		absint( $report['skipped'] ?? 0 )
	);
	$detail = sprintf(
		/* translators: 1: studio todos 2: completed/archived 3: posts processed 4: state */
		__( 'Studio to-dos left in place: %1$d. Completed/archived left in place: %2$d. Posts scanned: %3$d. State: %4$s.', 'mankai-crm' ),
		absint( $report['studio_todos'] ?? 0 ),
		absint( $report['done_rows'] ?? 0 ),
		absint( $report['processed'] ?? 0 ),
		( '' !== $state ) ? $state : 'pending'
	);
	if ( 'done' === $state ) {
		return array( defined( 'MANKAI_HEALTH_OK' ) ? MANKAI_HEALTH_OK : 'ok', $value, $detail );
	}
	if ( 'running' === $state ) {
		return array( defined( 'MANKAI_HEALTH_WARN' ) ? MANKAI_HEALTH_WARN : 'warn', $value, $detail );
	}
	return array( defined( 'MANKAI_HEALTH_OK' ) ? MANKAI_HEALTH_OK : 'ok', __( 'not run yet', 'mankai-crm' ), $detail );
}

/**
 * One-time: drop the retired action-item auto-archive cron.
 *
 * @return void
 */
function mankai_legacy_action_items_maybe_clear_cron() {
	if ( ! function_exists( 'get_option' ) || get_option( MANKAI_LEGACY_ACTION_ITEMS_CRON_CLEAR ) ) {
		return;
	}
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'mankai_portal_action_items_auto_archive_cron' );
	}
	if ( function_exists( 'update_option' ) ) {
		update_option( MANKAI_LEGACY_ACTION_ITEMS_CRON_CLEAR, '1', false );
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_legacy_requests_maybe_run', 30 );
	add_action( 'admin_init', 'mankai_legacy_action_items_maybe_clear_cron', 31 );
	add_action( 'admin_notices', 'mankai_legacy_requests_admin_notice' );
}
