<?php
/**
 * Unified activity log (normalized rows in custom table).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_ACTIVITY_LOG_DB_VERSION' ) ) {
	// 2: client_user_id, object_type, object_id, kind and level, with the keys the studio-wide feeds read by.
	define( 'MANKAI_PORTAL_ACTIVITY_LOG_DB_VERSION', '2' );
}

/**
 * Table name without prefix.
 */
function mankai_portal_activity_log_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_portal_activity_log';
}

/**
 * Create or upgrade the activity log table.
 */
function mankai_portal_activity_log_install() {
	global $wpdb;

	$table   = mankai_portal_activity_log_table_name();
	$charset = $wpdb->get_charset_collate();

	// A table with history gets what it lacks in two statements, so dbDelta below has nothing left to alter (activity-log-upgrade.php).
	if ( function_exists( 'mankai_portal_activity_log_widen' ) ) {
		mankai_portal_activity_log_widen();
	}

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		session_id bigint(20) unsigned NOT NULL DEFAULT 0,
		activity_type varchar(64) NOT NULL DEFAULT '',
		title varchar(500) NOT NULL DEFAULT '',
		description longtext NULL,
		actor_type varchar(16) NOT NULL DEFAULT 'system',
		actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		metadata longtext NULL,
		created_at datetime NOT NULL,
		client_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		object_type varchar(20) NOT NULL DEFAULT '',
		object_id bigint(20) unsigned NOT NULL DEFAULT 0,
		kind varchar(16) NOT NULL DEFAULT '',
		level tinyint(3) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY project_created (project_id, created_at),
		KEY session_created (session_id, created_at),
		KEY type_created (activity_type, created_at),
		KEY created_id (created_at, id),
		KEY level_created (level, created_at, id),
		KEY client_created (client_user_id, created_at),
		KEY object_created (object_type, object_id, created_at)
	) {$charset};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );

	// Still short of a column (an upgrade the server cut off): stay on the old version, which keeps
	// writing the old columns, and finish on the next admin or cron request.
	if ( ! mankai_portal_activity_log_has_column( 'level' ) ) {
		return;
	}
	update_option( 'mankai_portal_activity_log_db_version', MANKAI_PORTAL_ACTIVITY_LOG_DB_VERSION, false );

	/**
	 * The activity log table is at the current version. Rows from before it still need their new
	 * columns filled: activity-log-upgrade.php starts that here.
	 */
	do_action( 'mankai_portal_activity_log_installed' );
}

/**
 * Whether the activity log table has a column.
 *
 * @param string $column Column name.
 * @return bool False when the table is missing too.
 */
function mankai_portal_activity_log_has_column( $column ) {
	global $wpdb;
	$table = mankai_portal_activity_log_table_name();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false;
	}
	return null !== $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, (string) $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Whether rows can be written and read with the version 2 columns. False while an upgrade is
 * still waiting or running: writes keep to the old columns and the studio-wide feeds stay empty.
 *
 * @return bool
 */
function mankai_portal_activity_log_schema_ready() {
	return (int) get_option( 'mankai_portal_activity_log_db_version', 0 ) >= 2;
}

/**
 * Ensure table exists (late activation / version bump).
 *
 * DATA-003: verifies PHYSICAL existence, not just the version option — a
 * clone/partial restore can carry the option while the table is gone, which
 * previously made every activity write fail silently. The same hourly check
 * covers a restored table that lacks the newest column.
 *
 * A version bump alters a table that may hold years of history, so it runs for
 * one request at a time and never on a visitor's page load: an admin page, cron
 * or WP-CLI picks it up, and until then writes keep to the old columns.
 */
function mankai_portal_activity_log_maybe_install() {
	$v = (string) get_option( 'mankai_portal_activity_log_db_version', '' );
	if ( MANKAI_PORTAL_ACTIVITY_LOG_DB_VERSION === $v ) {
		// Cheap physical check at most once per hour (transient-gated).
		if ( get_transient( 'mankai_portal_activity_log_verified' ) ) {
			return;
		}
		if ( mankai_portal_activity_log_has_column( 'level' ) ) {
			set_transient( 'mankai_portal_activity_log_verified', 1, HOUR_IN_SECONDS );
			return;
		}
	}
	$upgrade = '' !== $v && MANKAI_PORTAL_ACTIVITY_LOG_DB_VERSION !== $v;
	// admin-ajax counts as admin, and a visitor's booking arrives through it.
	if ( $upgrade && ! ( ( is_admin() && ! wp_doing_ajax() ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( 'mankai_portal_activity_log_install', 300 ) ) {
		return;
	}
	if ( $upgrade && function_exists( 'set_time_limit' ) ) {
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- the one-time upgrade can outlast the default limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
		set_time_limit( 300 ); // Building four keys over a long history can outlast the default limit.
	}
	mankai_portal_activity_log_install();
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'mankai_portal_activity_log_install' );
	}
	if ( mankai_portal_activity_log_schema_ready() ) {
		set_transient( 'mankai_portal_activity_log_verified', 1, HOUR_IN_SECONDS );
	}
}

add_action( 'init', 'mankai_portal_activity_log_maybe_install', 2 );

/*
 * Retention (audit A6-24)
 *
 * The table carries two longtext columns per row and is written by ~50 hook
 * types, including every conversation message received. Nothing ever deleted a
 * row: no cron, no retention setting, no admin control, so on a busy studio it
 * grew without bound.
 *
 * Retention is OPT-IN and defaults to OFF. An activity log is a customer's
 * audit history; a plugin upgrade must never silently start discarding it. An
 * operator who wants a bounded table sets the number of days to keep, and
 * until they do, nothing here deletes anything.
 */

/**
 * Days of activity history to keep.
 *
 * @return int Days, or 0 meaning "keep everything" (the default).
 */
function mankai_portal_activity_log_retention_days() {
	$days = (int) get_option( 'mankai_portal_activity_log_retention_days', 0 );

	/**
	 * Filter the activity-log retention window in days.
	 *
	 * 0 or less disables pruning entirely, which is the default.
	 *
	 * @param int $days Days of history to keep.
	 */
	$days = (int) apply_filters( 'mankai_portal_activity_log_retention_days', $days );

	return $days > 0 ? $days : 0;
}

/**
 * Delete activity rows older than the retention window.
 *
 * No-ops unless retention has been switched on. Deletes are bounded per pass
 * so a first run on a large table cannot hold a long lock; the scheduled tick
 * catches up over subsequent runs.
 *
 * created_at is stored in SITE LOCAL time (mankai_portal_log_activity() writes
 * current_time( 'mysql' ) / wp_date()), so the cutoff is built the same way.
 * Comparing against gmdate() here would silently shift the window by the
 * site's UTC offset.
 *
 * @param int $limit Maximum rows to delete in one pass (1-5000).
 * @return int Rows deleted.
 */
function mankai_portal_activity_log_prune( $limit = 500 ) {
	global $wpdb;

	$days = mankai_portal_activity_log_retention_days();
	if ( $days < 1 ) {
		return 0;
	}

	$table = mankai_portal_activity_log_table_name();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 0;
	}

	$limit  = max( 1, min( 5000, (int) $limit ) );
	$cutoff = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

	return (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$table} WHERE created_at < %s ORDER BY created_at ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$cutoff,
			$limit
		)
	);
}

// The 3-hourly platform maintenance tick (see integrations/webhooks-cron.php)
// is the one event that runs regardless of which feature modules are enabled.
add_action( 'mankai_portal_webhook_cron', 'mankai_portal_activity_log_prune' );

/**
 * Resolve actor for the current request.
 *
 * @return array{type:string,user_id:int}
 */
function mankai_portal_activity_resolve_actor() {
	// Cron and WP-CLI act for nobody, whoever they happen to be running as.
	$uid = ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ? 0 : get_current_user_id();
	if ( ! $uid ) {
		return array(
			'type'    => 'system',
			'user_id' => 0,
		);
	}
	return array(
		'type'    => ( user_can( $uid, 'manage_options' ) || user_can( $uid, 'edit_posts' ) ) ? 'user' : 'client',
		'user_id' => $uid,
	);
}

/**
 * Who did something a hook says a client took part in: the staff member signed in, else that
 * client (a payment a gateway reports arrives with nobody signed in), and the system on cron.
 *
 * @param int  $client_user_id The client the hook names (0 when it names none).
 * @param bool $client_act     True for something only a client does (an inquiry, a booking): it is
 *                             theirs even when they have no account yet.
 * @return array{actor_type:string,actor_user_id:int} Ready to merge into mankai_portal_log_activity() args.
 */
function mankai_portal_activity_actor_for( $client_user_id, $client_act = false ) {
	$resolved = mankai_portal_activity_resolve_actor();
	$client   = absint( $client_user_id );
	if ( ( $client || $client_act ) && 'user' !== $resolved['type'] && ! wp_doing_cron() ) {
		return array(
			'actor_type'    => 'client',
			'actor_user_id' => $client,
		);
	}
	return array(
		'actor_type'    => (string) $resolved['type'],
		'actor_user_id' => (int) $resolved['user_id'],
	);
}

/**
 * A row's details without email addresses: the log keeps ids, and a person's address is read
 * from their own record when it is needed.
 *
 * @param array<string|int,mixed> $metadata Details to store.
 * @return array<string|int,mixed>
 */
function mankai_portal_activity_scrub_metadata( array $metadata ) {
	foreach ( $metadata as $key => $value ) {
		if ( is_array( $value ) ) {
			$metadata[ $key ] = mankai_portal_activity_scrub_metadata( $value );
		} elseif ( false !== stripos( (string) $key, 'email' ) || ( is_string( $value ) && false !== strpos( $value, '@' ) && is_email( $value ) ) ) {
			unset( $metadata[ $key ] );
		}
	}
	return $metadata;
}

/**
 * Map a post ID to project_id / session_id columns for filtering.
 *
 * @param int $entity_id Post ID (session or other).
 * @return array{project_id:int,session_id:int}
 */
function mankai_portal_activity_entity_to_scope( $entity_id ) {
	$entity_id = absint( $entity_id );
	$out       = array(
		'project_id' => 0,
		'session_id' => 0,
	);
	if ( $entity_id < 1 ) {
		return $out;
	}
	$pt = get_post_type( $entity_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		$out['session_id'] = $entity_id;
		return $out;
	}
	return $out;
}

/**
 * Normalize a value to MySQL datetime in site timezone (for activity `created_at`).
 *
 * @param int|string $value Unix timestamp or datetime string.
 * @return string
 */
function mankai_portal_activity_sanitize_created_at_mysql( $value ) {
	if ( is_numeric( $value ) ) {
		$ts = (int) $value;
		if ( $ts < 1 ) {
			return current_time( 'mysql' );
		}
		return wp_date( 'Y-m-d H:i:s', $ts );
	}

	$s = trim( (string) $value );
	if ( '' === $s ) {
		return current_time( 'mysql' );
	}

	$dt = date_create( $s, wp_timezone() );
	if ( $dt instanceof DateTimeInterface ) {
		return $dt->format( 'Y-m-d H:i:s' );
	}

	$ts = strtotime( $s );
	if ( $ts ) {
		return wp_date( 'Y-m-d H:i:s', $ts );
	}

	return current_time( 'mysql' );
}

/**
 * Insert an activity row.
 *
 * @param array<string,mixed> $args What happened. type and title are required:
 *                                  type (machine slug listed in activity-types.php, e.g. document_signed);
 *                                  title (short headline, shown when the record it is about is gone);
 *                                  project_id, session_id (post ids, 0 if none);
 *                                  description (longer text);
 *                                  actor_type (user|system|client) with actor_user_id (worked out if omitted);
 *                                  metadata (JSON-serializable details: ids only, addresses are dropped);
 *                                  created_at (MySQL datetime or Unix time, default now);
 *                                  client_user_id, object_type (session|lead|quote|invoice|gallery|payment|
 *                                  conversation|task|client) and object_id (found from the records it names if omitted);
 *                                  kind and level (override the type's own: level 0 session page, 1 Activity page, 2 Overview);
 *                                  skip_activity_logged_action (true to skip {@see 'mankai_portal_activity_logged'}).
 * @return int|false Insert ID or false.
 */
function mankai_portal_log_activity( $args ) {
	$args = is_array( $args ) ? $args : array();
	$row  = mankai_portal_activity_prepare_row( $args );
	if ( ! $row ) {
		return false;
	}

	/**
	 * Short-circuit or alter logging.
	 *
	 * @param bool  $log     Whether to log.
	 * @param array $args    Sanitized args.
	 */
	if ( ! apply_filters( 'mankai_portal_log_activity', true, array( 'type' => $row['activity_type'] ) + array_diff_key( $row, array_flip( array( 'activity_type', 'created_at' ) ) ) ) ) {
		return false;
	}

	$insert_id = mankai_portal_activity_insert_row( $row );
	if ( ! $insert_id ) {
		return false;
	}

	if ( empty( $args['skip_activity_logged_action'] ) ) {
		do_action( 'mankai_portal_activity_logged', $insert_id, $row );
	}

	return $insert_id;
}

/**
 * The row mankai_portal_log_activity() will store, from its args: every value sanitized, the actor
 * resolved, and the client, record, kind and level worked out where the caller named none.
 *
 * @param array<string,mixed> $args mankai_portal_log_activity() args.
 * @return array<string,mixed>|false Column => value (metadata still an array), or false with no type or title.
 */
function mankai_portal_activity_prepare_row( array $args ) {
	$type  = isset( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : '';
	$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
	if ( '' === $type || strlen( $type ) > 64 || '' === $title ) {
		return false;
	}

	$description = isset( $args['description'] ) ? wp_kses_post( (string) $args['description'] ) : '';
	$actor_type  = isset( $args['actor_type'] ) ? sanitize_key( (string) $args['actor_type'] ) : '';
	$actor_uid   = isset( $args['actor_user_id'] ) ? absint( $args['actor_user_id'] ) : 0;
	if ( ! in_array( $actor_type, array( 'user', 'system', 'client' ), true ) ) {
		$resolved   = mankai_portal_activity_resolve_actor();
		$actor_type = $resolved['type'];
		$actor_uid  = (int) $resolved['user_id'];
	} elseif ( 'system' === $actor_type ) {
		$actor_uid = 0;
	}

	$row = array(
		'project_id'    => isset( $args['project_id'] ) ? absint( $args['project_id'] ) : 0,
		'session_id'    => isset( $args['session_id'] ) ? absint( $args['session_id'] ) : 0,
		'activity_type' => $type,
		'title'         => strlen( $title ) > 500 ? substr( $title, 0, 500 ) : $title,
		'description'   => strlen( $description ) > 65535 ? substr( $description, 0, 65535 ) : $description,
		'actor_type'    => $actor_type,
		'actor_user_id' => $actor_uid,
		'metadata'      => mankai_portal_activity_scrub_metadata( isset( $args['metadata'] ) && is_array( $args['metadata'] ) ? $args['metadata'] : array() ),
		'created_at'    => isset( $args['created_at'] ) && '' !== $args['created_at'] ? mankai_portal_activity_sanitize_created_at_mysql( $args['created_at'] ) : current_time( 'mysql' ),
	);

	// The version 2 columns. Left at their defaults until the table has them: the backfill fills those rows in.
	$wide = mankai_portal_activity_log_schema_ready() && function_exists( 'mankai_portal_activity_refs' );
	$refs = $wide ? mankai_portal_activity_refs( $type, $row['session_id'], $row['project_id'], $row['metadata'] ) : array();
	$info = $wide ? mankai_portal_activity_type_info( $type, $row['metadata'], $actor_type ) : array();
	$kind = isset( $args['kind'] ) ? sanitize_key( (string) $args['kind'] ) : '';

	$row['client_user_id'] = isset( $args['client_user_id'] ) ? absint( $args['client_user_id'] ) : (int) ( $refs['client_user_id'] ?? 0 );
	$row['object_type']    = isset( $args['object_type'] ) ? substr( sanitize_key( (string) $args['object_type'] ), 0, 20 ) : (string) ( $refs['object_type'] ?? '' );
	$row['object_id']      = isset( $args['object_id'] ) ? absint( $args['object_id'] ) : (int) ( $refs['object_id'] ?? 0 );
	$row['kind']           = '' !== $kind ? substr( $kind, 0, 16 ) : (string) ( $info['kind'] ?? '' );
	$row['level']          = isset( $args['level'] ) ? max( 0, min( 2, (int) $args['level'] ) ) : (int) ( $info['level'] ?? 0 );

	return $row;
}

/**
 * Store one prepared row.
 *
 * @param array<string,mixed> $row mankai_portal_activity_prepare_row() result.
 * @return int Insert id, or 0.
 */
function mankai_portal_activity_insert_row( array $row ) {
	global $wpdb;

	$meta_json = null;
	if ( ! empty( $row['metadata'] ) ) {
		$meta_json = wp_json_encode( $row['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$meta_json = false === $meta_json ? '{}' : $meta_json;
	}
	$row['metadata'] = $meta_json;

	$table   = mankai_portal_activity_log_table_name();
	$formats = array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' );
	$narrow  = array_slice( $row, 0, 9, true );
	$wide    = mankai_portal_activity_log_schema_ready();

	$ok = $wide
		? $wpdb->insert( $table, $row, array_merge( $formats, array( '%d', '%s', '%d', '%s', '%d' ) ) )
		: $wpdb->insert( $table, $narrow, $formats );
	if ( ! $ok && $wide ) {
		// The table lost its new columns (restored from before the upgrade): keep the row, and have the next request repair the table.
		delete_transient( 'mankai_portal_activity_log_verified' );
		$ok = $wpdb->insert( $table, $narrow, $formats );
	}

	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Query recent activity for a project and/or session.
 *
 * @param array<string,mixed> $args Query args.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_activity_log_query( $args = array() ) {
	global $wpdb;

	$args = wp_parse_args(
		$args,
		array(
			'project_id' => 0,
			'session_id' => 0,
			'limit'      => 50,
			'offset'     => 0,
		)
	);

	$project_id = absint( $args['project_id'] );
	$session_id = absint( $args['session_id'] );
	$limit      = max( 1, min( 200, absint( $args['limit'] ) ) );
	$offset     = max( 0, absint( $args['offset'] ) );

	$table  = mankai_portal_activity_log_table_name();
	$where  = array( '1=1' );
	$params = array();

	if ( $project_id > 0 ) {
		$where[]  = 'project_id = %d';
		$params[] = $project_id;
	}
	if ( $session_id > 0 ) {
		$where[]  = 'session_id = %d';
		$params[] = $session_id;
	}

	$sql    = 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where ) . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
	$params = array_merge( array( $table ), $params, array( $limit, $offset ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the WHERE joins fixed fragments above; every value is a placeholder.
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

	if ( ! is_array( $rows ) ) {
		return array();
	}

	foreach ( $rows as &$row ) {
		$row = mankai_portal_activity_log_normalize_row( $row );
	}
	unset( $row );

	return $rows;
}

/**
 * Decode metadata JSON on a DB row.
 *
 * @param array<string,mixed> $row Raw row.
 * @return array<string,mixed>
 */
function mankai_portal_activity_log_normalize_row( $row ) {
	if ( ! is_array( $row ) ) {
		return array();
	}
	if ( isset( $row['metadata'] ) && is_array( $row['metadata'] ) ) {
		return $row; // Already decoded: a row is often handed on from one reader to the next.
	}
	if ( ! empty( $row['metadata'] ) && is_string( $row['metadata'] ) ) {
		$decoded         = json_decode( $row['metadata'], true );
		$row['metadata'] = is_array( $decoded ) ? $decoded : array();
	} else {
		$row['metadata'] = array();
	}
	return $row;
}

/**
 * Map activity rows from the DB to feed items (title, relative_time, etc.).
 *
 * @param array<int, array<string,mixed>|null> $rows Raw rows.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_activity_rows_to_items( $rows ) {
	if ( ! is_array( $rows ) ) {
		return array();
	}

	$out = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$row = mankai_portal_activity_log_normalize_row( $row );

		$ts_unix = mankai_portal_activity_local_to_unix( $row['created_at'] ?? '' );

		// The sentence built from the records as they are now ("Dana Lee signed Portrait Agreement"); the
		// stored headline when the builder isn't loaded. A row with no id is one a caller made up: left as given.
		$line = ( ! empty( $row['id'] ) && function_exists( 'mankai_portal_activity_line' ) ) ? mankai_portal_activity_line( $row ) : array();

		$out[] = array(
			'title'         => '' !== (string) ( $line['text'] ?? '' ) ? (string) $line['text'] : (string) ( $row['title'] ?? '' ),
			'stored_title'  => (string) ( $row['title'] ?? '' ),
			'description'   => isset( $line['description'] ) ? (string) $line['description'] : (string) ( $row['description'] ?? '' ),
			'timestamp'     => $ts_unix,
			'type'          => (string) ( $row['activity_type'] ?? '' ),
			'metadata'      => isset( $row['metadata'] ) && is_array( $row['metadata'] ) ? $row['metadata'] : array(),
			'created_at'    => (string) ( $row['created_at'] ?? '' ),
			'relative_time' => mankai_portal_format_relative_time( $row['created_at'] ?? '' ),
		);
	}

	return $out;
}

/**
 * Dashicon class suffix for admin activity feed (e.g. `dashicons-money-alt`).
 *
 * @param string $type Activity type slug.
 * @return string
 */
function mankai_portal_activity_type_dashicon( $type ) {
	// One list holds every type's kind, level and icons: activity-types.php.
	if ( ! function_exists( 'mankai_portal_activity_type_info' ) ) {
		return 'dashicons-marker';
	}
	$info = mankai_portal_activity_type_info( $type );
	return $info['dashicon'];
}

/**
 * Fetch recent activity for a single session (uses index `session_created`).
 *
 * @param int $session_id Session post ID.
 * @param int $limit      Max rows (default 5, max 200).
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_get_session_activity( $session_id, $limit = 5 ) {
	global $wpdb;

	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return array();
	}

	$limit = max( 1, min( 200, absint( $limit ) ) );

	$table = mankai_portal_activity_log_table_name();

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE session_id = %d ORDER BY created_at DESC, id DESC LIMIT %d',
			$table,
			$session_id,
			$limit
		),
		ARRAY_A
	);

	return mankai_portal_activity_rows_to_items( is_array( $rows ) ? $rows : array() );
}

/**
 * Manual updates as legacy row shapes (same as former `project_updates` meta), from the activity log.
 *
 * @param int $entity_id Session post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_activity_get_manual_update_rows_legacy( $entity_id ) {
	global $wpdb;

	$entity_id = absint( $entity_id );
	if ( $entity_id < 1 ) {
		return array();
	}

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $entity_id ) ) {
		return array();
	}

	$table = mankai_portal_activity_log_table_name();
	$limit = 500;

	$db_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM %i WHERE activity_type = 'manual_update' AND session_id = %d ORDER BY created_at DESC, id DESC LIMIT %d", $table, $entity_id, $limit ),
		ARRAY_A
	);
	if ( ! is_array( $db_rows ) ) {
		return array();
	}

	$out   = array();
	$index = 0;
	foreach ( $db_rows as $db_row ) {
		if ( ! is_array( $db_row ) ) {
			continue;
		}
		$db_row = mankai_portal_activity_log_normalize_row( $db_row );
		$meta   = isset( $db_row['metadata'] ) && is_array( $db_row['metadata'] ) ? $db_row['metadata'] : array();

		$ts = mankai_portal_activity_local_to_unix( $db_row['created_at'] ?? '' );

		$posted = isset( $meta['posted_date'] ) ? trim( (string) $meta['posted_date'] ) : '';
		if ( '' === $posted ) {
			$posted = $ts > 0 ? wp_date( 'Y-m-d', $ts ) : '';
		}

		++$index;
		$out[] = array(
			'ts'        => $ts,
			'date'      => $posted,
			'title'     => (string) ( $db_row['title'] ?? '' ),
			'message'   => (string) ( $db_row['description'] ?? '' ),
			'progress'  => isset( $meta['progress'] ) ? (string) $meta['progress'] : '',
			'update_id' => isset( $meta['update_id'] ) ? (string) $meta['update_id'] : '',
			'_i'        => $index,
		);
	}

	return $out;
}

/**
 * One-time migration: `project_updates` post meta → activity rows (`manual_update`), then remove meta.
 */
function mankai_portal_migrate_legacy_project_updates_meta() {
	if ( wp_installing() ) {
		return;
	}
	if ( 'yes' === get_option( 'mankai_portal_manual_updates_migrated_v1', '' ) ) {
		return;
	}

	global $wpdb;

	$table = mankai_portal_activity_log_table_name();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from trusted function.
	$exists = $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $table ) . "'" );
	if ( $exists !== $table ) {
		return;
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
			'mankai_project_updates'
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		update_option( 'mankai_portal_manual_updates_migrated_v1', 'yes', false );
		return;
	}

	foreach ( $rows as $meta_row ) {
		$post_id = isset( $meta_row['post_id'] ) ? absint( $meta_row['post_id'] ) : 0;
		if ( $post_id < 1 ) {
			continue;
		}
		if ( get_post_meta( $post_id, '_mankai_manual_updates_migrated', true ) ) {
			continue;
		}

		// Audit A7-29: raw DB bytes, not the meta API - so refuse object
		// instantiation. dompdf and the Freemius SDK are both in the autoload
		// path, which makes POP gadget chains plausible. Defence in depth:
		// there is no attacker write primitive into these keys today.
		$raw = mankai_portal_unserialize_data_only( $meta_row['meta_value'] ?? '' );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			update_post_meta( $post_id, '_mankai_manual_updates_migrated', '1' );
			delete_post_meta( $post_id, 'mankai_project_updates' );
			continue;
		}

		$scope      = mankai_portal_activity_entity_to_scope( $post_id );
		$proj_scope = (int) $scope['project_id'];
		$sess_scope = (int) $scope['session_id'];
		$pt         = get_post_type( $post_id );

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$date_raw   = isset( $row['date'] ) ? trim( (string) $row['date'] ) : '';
			$created_at = current_time( 'mysql' );
			if ( '' !== $date_raw ) {
				$dt = date_create( $date_raw, wp_timezone() );
				if ( $dt instanceof DateTimeInterface ) {
					$dt->setTime( 12, 0, 0 );
					$created_at = $dt->format( 'Y-m-d H:i:s' );
				}
			}

			$title = isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : '';
			if ( '' === $title ) {
				$title = ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt )
					? __( 'Session Update', 'mankai-crm' )
					: __( 'Project Update', 'mankai-crm' );
			}

			$message   = isset( $row['message'] ) ? wp_kses_post( (string) $row['message'] ) : '';
			$progress  = isset( $row['progress'] ) ? sanitize_text_field( (string) $row['progress'] ) : '';
			$update_id = isset( $row['update_id'] ) ? sanitize_text_field( (string) $row['update_id'] ) : '';
			if ( '' === $update_id ) {
				$update_id = 'upd_' . substr( md5( $post_id . '|' . $created_at . '|' . $title . '|' . $message ), 0, 16 );
			}

			$metadata = array(
				'progress'           => $progress,
				'update_id'          => $update_id,
				'posted_date'        => $date_raw,
				'legacy_row_hash'    => md5( $post_id . '|' . $date_raw . '|' . $title . '|' . $message ),
				'migrated_from_meta' => true,
			);

			mankai_portal_log_activity(
				array(
					'type'                        => 'manual_update',
					'title'                       => $title,
					'description'                 => $message,
					'project_id'                  => $proj_scope,
					'session_id'                  => $sess_scope,
					'actor_type'                  => 'system',
					'actor_user_id'               => 0,
					'metadata'                    => $metadata,
					'created_at'                  => $created_at,
					'skip_activity_logged_action' => true,
				)
			);
		}

		update_post_meta( $post_id, '_mankai_manual_updates_migrated', '1' );
		delete_post_meta( $post_id, 'mankai_project_updates' );
	}

	update_option( 'mankai_portal_manual_updates_migrated_v1', 'yes', false );
}

add_action( 'init', 'mankai_portal_migrate_legacy_project_updates_meta', 5 );

/**
 * Human-readable relative time (site timezone).
 *
 * @param int|string $timestamp Unix timestamp, or MySQL datetime string stored in local time.
 * @return string
 */
function mankai_portal_format_relative_time( $timestamp ) {
	if ( null === $timestamp || '' === $timestamp ) {
		return '';
	}

	if ( is_numeric( $timestamp ) ) {
		$ts = (int) $timestamp;
	} else {
		$ts = mankai_portal_activity_local_to_unix( $timestamp );
	}

	if ( $ts < 1 ) {
		return '';
	}

	// Real UTC "now": current_time( 'timestamp' ) returns time() + gmt_offset, a
	// shifted pseudo-timestamp that must never be compared against or mixed with
	// real Unix timestamps (see civil-date.php:15-18). $ts above is real
	// (mankai_portal_activity_local_to_unix()), so $now must be real too.
	$now = time();

	$event_day = wp_date( 'Y-m-d', $ts );
	$today     = wp_date( 'Y-m-d', $now );
	$yesterday = wp_date( 'Y-m-d', $now - DAY_IN_SECONDS );

	if ( $event_day === $yesterday ) {
		return __( 'Yesterday', 'mankai-crm' );
	}

	// Earlier today, or within the last week.
	if ( $event_day === $today || ( $now - $ts ) < 7 * DAY_IN_SECONDS ) {
		return sprintf(
			/* translators: %s: human-readable time span, e.g. "2 hours" */
			__( '%s ago', 'mankai-crm' ),
			human_time_diff( $ts, $now )
		);
	}

	return wp_date( get_option( 'date_format' ), $ts );
}

/*
 * Audit A6-41. Three UNPREFIXED global functions were defined here -
 * get_project_activity(), get_session_activity() and format_relative_time() -
 * each a one-line wrapper delegating to its cp_portal_* canonical.
 *
 * They squatted very common names in the global namespace, and the
 * function_exists() guard around each made that worse rather than safer: if any
 * other plugin defined format_relative_time() first, ours silently never
 * registered, and if ours won the race, theirs did. Either way the failure is
 * silent and depends on load order.
 *
 * Removed rather than renamed: a repo-wide search for callers of all three -
 * across src/, includes/, assets/ and tests/ - found ZERO outside their own
 * definitions. They were pure namespace exposure with no consumers. The
 * canonical mankai_portal_get_session_activity() and mankai_portal_format_relative_time()
 * above remain the API (cp_portal_get_project_activity() went with client projects).
 */

/**
 * Real Unix time for an activity row's created_at, which is stored in the site's
 * timezone. mysql2date( 'U' ) is not used: it adds the zone offset (WordPress's
 * "timestamp + offset"), which made every entry look hours off on a non-UTC site.
 *
 * @param mixed $mysql Site-local "Y-m-d H:i:s".
 * @return int 0 when unreadable.
 */
function mankai_portal_activity_local_to_unix( $mysql ) {
	$mysql = trim( (string) $mysql );
	if ( '' === $mysql ) {
		return 0;
	}
	$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$when = date_create( $mysql, $zone );
	return $when ? (int) $when->getTimestamp() : 0;
}
