<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// The two outside services (Nominatim, sunrise-sunset.org) and the switches that turn them on.
require_once __DIR__ . '/location-services.php';

// ─────────────────────────────────────────────────────────────
// DB TABLE SETUP
// ─────────────────────────────────────────────────────────────

if ( ! defined( 'MANKAI_CAL_DB_VERSION' ) ) {
	// 1.1: weekly recurrence on blocked time (is_recurring, repeat_weekday, repeat_until).
	define( 'MANKAI_CAL_DB_VERSION', '1.1' );
}

/**
 * Returns the weekly availability table name.
 *
 * @return string Table name with the WordPress prefix.
 */
function mankai_cal_get_availability_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_calendar_availability';
}

/**
 * Returns the blocked-time table name.
 *
 * @return string Table name with the WordPress prefix.
 */
function mankai_cal_get_blocked_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_calendar_blocked';
}

/**
 * True when both calendar tables exist (used to fix old installs where mankai_cal_db_version was set but dbDelta never ran).
 */
function mankai_cal_calendar_tables_exist() {
	global $wpdb;
	$avail   = mankai_cal_get_availability_table();
	$blocked = mankai_cal_get_blocked_table();
	$ok_key  = 'mankai_schema_ok_' . md5( $avail . '|' . $blocked . '|' . MANKAI_CAL_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		return true;
	}
	$has_a = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $avail ) );
	$has_b = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $blocked ) );
	$ok    = ( $has_a === $avail && $has_b === $blocked );
	if ( $ok ) {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $ok;
}

add_action( 'admin_init', 'mankai_cal_maybe_create_tables' );
add_action( 'init', 'mankai_cal_maybe_create_tables' );
/**
 * Creates the calendar tables when the schema version is stale or a table is missing.
 *
 * @return void
 */
function mankai_cal_maybe_create_tables() {
	$ok_key = 'mankai_schema_ok_' . md5( mankai_cal_get_availability_table() . '|' . mankai_cal_get_blocked_table() . '|' . MANKAI_CAL_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		return;
	}
	// Do not skip dbDelta when the option says "installed" but tables are missing (migrations, clones, partial restores).
	if ( get_option( 'mankai_cal_db_version' ) === MANKAI_CAL_DB_VERSION && mankai_cal_calendar_tables_exist() ) {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
		return;
	}
	global $wpdb;
	$charset = $wpdb->get_charset_collate();

	$avail_table = mankai_cal_get_availability_table();
	// Audit A7-06: NO "IF NOT EXISTS". WordPress core parses the table name with
	// preg_match( '|CREATE TABLE ([^ ]*)|', ... ), so that clause makes dbDelta
	// read the name as the literal 'IF' - it then does SHOW TABLES LIKE 'IF',
	// finds nothing, and blindly re-issues a no-op CREATE. These were the only
	// two of the 17 tables with no working upgrade path: a future column or
	// index would reach fresh installs and silently never reach existing ones.
	// dbDelta is already idempotent, which is what the clause was reaching for.
	$sql1 = "CREATE TABLE {$avail_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		day_of_week VARCHAR(10) NOT NULL,
		start_time VARCHAR(5) NOT NULL DEFAULT '09:00',
		end_time VARCHAR(5) NOT NULL DEFAULT '17:00',
		is_available TINYINT(1) NOT NULL DEFAULT 1,
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY day_of_week (day_of_week)
	) {$charset};";

	$blocked_table = mankai_cal_get_blocked_table();
	// Audit A7-06: see above - dbDelta needs the bare CREATE TABLE form.
	$sql2 = "CREATE TABLE {$blocked_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		title VARCHAR(255) NOT NULL DEFAULT '',
		start_date DATE NOT NULL,
		end_date DATE NOT NULL,
		start_time VARCHAR(5) NOT NULL DEFAULT '00:00',
		end_time VARCHAR(5) NOT NULL DEFAULT '23:59',
		all_day TINYINT(1) NOT NULL DEFAULT 1,
		is_recurring TINYINT(1) NOT NULL DEFAULT 0,
		repeat_weekday VARCHAR(10) NOT NULL DEFAULT '',
		repeat_until DATE DEFAULT NULL,
		reason TEXT,
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY start_date (start_date),
		KEY end_date (end_date),
		KEY is_recurring (is_recurring)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql1 );
	dbDelta( $sql2 );

	// Seed default availability if empty
	$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $avail_table ) );
	if ( 0 === $count ) {
		mankai_cal_seed_default_availability_rows();
	}

	update_option( 'mankai_cal_db_version', MANKAI_CAL_DB_VERSION );
	if ( mankai_cal_calendar_tables_exist() ) {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
}

/**
 * Insert the seven default weekday rows (used on first install and when the table was emptied by a bad save).
 */
function mankai_cal_seed_default_availability_rows() {
	global $wpdb;
	$table    = mankai_cal_get_availability_table();
	$defaults = array(
		array( 'monday', '09:00', '17:00', 1 ),
		array( 'tuesday', '09:00', '17:00', 1 ),
		array( 'wednesday', '09:00', '17:00', 1 ),
		array( 'thursday', '09:00', '17:00', 1 ),
		array( 'friday', '09:00', '17:00', 1 ),
		array( 'saturday', '09:00', '17:00', 0 ),
		array( 'sunday', '09:00', '17:00', 0 ),
	);
	foreach ( $defaults as $d ) {
		$wpdb->insert(
			$table,
			array(
				'day_of_week'  => $d[0],
				'start_time'   => $d[1],
				'end_time'     => $d[2],
				'is_available' => $d[3],
			)
		);
	}
}

/**
 * Normalize time to HH:MM for VARCHAR(5) columns. HTML time inputs may send HH:MM:SS.
 *
 * @param string $t        Raw time string.
 * @param string $fallback Used when $t does not match H:i (e.g. default start/end).
 */
function mankai_cal_normalize_time_hhmm( $t, $fallback = '09:00' ) {
	$t = trim( (string) $t );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $t, $m ) ) {
		$h = max( 0, min( 23, (int) $m[1] ) );
		$i = max( 0, min( 59, (int) $m[2] ) );
		return sprintf( '%02d:%02d', $h, $i );
	}
	$fb = trim( (string) $fallback );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $fb, $m2 ) ) {
		$h = max( 0, min( 23, (int) $m2[1] ) );
		$i = max( 0, min( 59, (int) $m2[2] ) );
		return sprintf( '%02d:%02d', $h, $i );
	}
	return '09:00';
}

// ─────────────────────────────────────────────────────────────
// AVAILABILITY CRUD
// ─────────────────────────────────────────────────────────────

/**
 * Transient key for weekly availability rows (global booking calendar).
 */
function mankai_cal_availability_cache_key() {
	return 'mankai_cal_avail_rows_v1';
}

/**
 * Invalidate short-lived availability cache (after staff saves weekly hours).
 */
function mankai_cal_flush_availability_cache() {
	delete_transient( mankai_cal_availability_cache_key() );
}

/**
 * Load weekly availability directly from the database (no transient).
 *
 * @return array<int, array<string,mixed>>
 */
function mankai_cal_fetch_availability_rows() {
	global $wpdb;
	$table = mankai_cal_get_availability_table();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY FIELD(day_of_week,'monday','tuesday','wednesday','thursday','friday','saturday','sunday')", $table ), ARRAY_A );
	if ( empty( $rows ) ) {
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists === $table ) {
			mankai_cal_seed_default_availability_rows();
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY FIELD(day_of_week,'monday','tuesday','wednesday','thursday','friday','saturday','sunday')", $table ), ARRAY_A );
		}
	}
	return $rows ?: array();
}

/**
 * Weekly availability rows for the global calendar (used by booking UI and quick slots).
 *
 * Uses a short-lived transient to cut repeat queries on the public booking hot path.
 * Server-side booking validation should pass `$use_cache = false` so submits stay accurate
 * immediately after staff change hours. Staff saves call {@see mankai_cal_flush_availability_cache()}.
 *
 * @param bool $use_cache When false, always read from the database.
 * @return array<int, array<string,mixed>>
 */
function mankai_cal_get_availability( $use_cache = true ) {
	if ( $use_cache && apply_filters( 'mankai_cal_availability_use_cache', true ) ) {
		$ttl = (int) apply_filters( 'mankai_cal_availability_cache_ttl', 60 );
		if ( $ttl > 0 ) {
			$cached = get_transient( mankai_cal_availability_cache_key() );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}
	}

	$rows = mankai_cal_fetch_availability_rows();

	if ( $use_cache && apply_filters( 'mankai_cal_availability_use_cache', true ) ) {
		$ttl = (int) apply_filters( 'mankai_cal_availability_cache_ttl', 60 );
		if ( $ttl > 0 && ! empty( $rows ) ) {
			set_transient( mankai_cal_availability_cache_key(), $rows, $ttl );
		}
	}

	return $rows;
}

/**
 * Saves the seven weekday availability rows and clears the hours cache.
 *
 * @param array $days Weekday rows with day, start, end, and availability.
 * @return void
 * @throws RuntimeException When the payload is not seven weekdays or a database write fails.
 */
function mankai_cal_save_availability( array $days ) {
	global $wpdb;
	$table      = mankai_cal_get_availability_table();
	$valid_days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	$by_day = array();
	foreach ( $days as $day ) {
		if ( ! is_array( $day ) ) {
			continue;
		}
		$dow = preg_replace( '/[^a-z]/', '', strtolower( (string) ( $day['day_of_week'] ?? '' ) ) );
		if ( ! in_array( $dow, $valid_days, true ) ) {
			continue;
		}
		$by_day[ $dow ] = $day;
	}
	if ( count( $by_day ) !== 7 ) {
		throw new RuntimeException( 'Expected seven weekday rows in availability payload.' );
	}

	// Prefer UPDATE in place (one row per weekday). Full DELETE+INSERT on every save breaks on some DBs
	// (failed DELETE leaves rows → duplicate inserts) and is harder to recover from.
	$row_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	if ( 7 !== $row_count ) {
		$del = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
		if ( false === $del ) {
			throw new RuntimeException( esc_html( 'delete (repair): ' . $wpdb->last_error ) );
		}
		mankai_cal_seed_default_availability_rows();
		$row_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( 7 !== $row_count ) {
			throw new RuntimeException( esc_html( 'repair seed failed, count=' . $row_count . ' db=' . $wpdb->last_error ) );
		}
	}

	foreach ( $valid_days as $dow ) {
		$day = $by_day[ $dow ];
		$st  = mankai_cal_normalize_time_hhmm( $day['start_time'] ?? '', '09:00' );
		$et  = mankai_cal_normalize_time_hhmm( $day['end_time'] ?? '', '17:00' );
		$ok  = $wpdb->update(
			$table,
			array(
				'start_time'   => $st,
				'end_time'     => $et,
				'is_available' => absint( $day['is_available'] ?? 0 ),
			),
			array( 'day_of_week' => $dow ),
			array( '%s', '%s', '%d' ),
			array( '%s' )
		);
		if ( false === $ok ) {
			throw new RuntimeException( esc_html( 'update ' . $dow . ': ' . $wpdb->last_error ) );
		}
	}

	mankai_cal_flush_availability_cache();
}

/**
 * Which weekdays are marked available (global calendar).
 *
 * @param bool $use_cache Pass false for authoritative reads (e.g. booking submit validation).
 * @return string[]
 */
function mankai_cal_get_available_days( $use_cache = true ) {
	$rows = mankai_cal_get_availability( $use_cache );
	$days = array();
	foreach ( $rows as $r ) {
		if ( ! empty( $r['is_available'] ) ) {
			$days[] = $r['day_of_week'];
		}
	}
	return $days;
}

/**
 * Returns the open hours for one available weekday.
 *
 * @param string $day_of_week Weekday name such as monday.
 * @return array Start and end times, or 09:00 and 17:00 when the day is closed.
 */
function mankai_cal_get_hours_for_day( $day_of_week ) {
	global $wpdb;
	$table = mankai_cal_get_availability_table();
	$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT start_time, end_time FROM %i WHERE day_of_week = %s AND is_available = 1 LIMIT 1', $table, $day_of_week ), ARRAY_A );
	return $row ?: array(
		'start_time' => '09:00',
		'end_time'   => '17:00',
	);
}

// ─────────────────────────────────────────────────────────────
// BLOCKED TIME CRUD
// ─────────────────────────────────────────────────────────────

/**
 * Returns blocked-time rows, optionally limited to a date window.
 *
 * @param string $start_date Window start as Y-m-d, or empty for every row.
 * @param string $end_date   Window end as Y-m-d, or empty for every row.
 * @return array Rows from the blocked-time table.
 */
function mankai_cal_get_blocked_times( $start_date = '', $end_date = '' ) {
	global $wpdb;
	$table = mankai_cal_get_blocked_table();
	if ( $start_date && $end_date ) {
		// A weekly row stores only its first occurrence, so its start_date/end_date
		// sit before any later window it still blocks. Match those on the rule's own
		// span (start_date .. repeat_until) instead.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
			 WHERE ( is_recurring = 0 AND start_date <= %s AND end_date >= %s )
			    OR ( is_recurring = 1 AND start_date <= %s AND ( repeat_until IS NULL OR repeat_until = '0000-00-00' OR repeat_until >= %s ) )
			 ORDER BY start_date ASC",
				array( $table, $end_date, $start_date, $end_date, $start_date )
			),
			ARRAY_A
		) ?: array();
	}
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY start_date ASC', $table ), ARRAY_A );
}

/**
 * Normalize the weekly-recurrence fields of a blocked-time payload.
 *
 * A weekly rule is one weekday, so end_date is pinned to start_date: the row's
 * own span must stay a single day or every expansion site would have to decide
 * what a multi-day span crossed with a weekday rule means.
 *
 * @param array $data Raw blocked-time payload.
 * @return array{is_recurring:int,repeat_weekday:string,repeat_until:?string,end_date:string}
 */
function mankai_cal_normalize_blocked_recurrence( array $data ) {
	$start     = sanitize_text_field( $data['start_date'] ?? '' );
	$recurring = ! empty( $data['is_recurring'] ) ? 1 : 0;
	if ( ! $recurring ) {
		return array(
			'is_recurring'   => 0,
			'repeat_weekday' => '',
			'repeat_until'   => null,
			'end_date'       => sanitize_text_field( $data['end_date'] ?? $start ),
		);
	}
	$until = sanitize_text_field( $data['repeat_until'] ?? '' );
	if ( ! mankai_cal_is_civil_ymd( $until ) || ( mankai_cal_is_civil_ymd( $start ) && $until < $start ) ) {
		$until = '';
	}
	return array(
		'is_recurring'   => 1,
		'repeat_weekday' => mankai_cal_weekday_name_for_date( $start ),
		'repeat_until'   => '' === $until ? null : $until,
		'end_date'       => $start,
	);
}

/**
 * Inserts one blocked-time row.
 *
 * @param array $data Blocked-time fields to store.
 * @return int The new row ID.
 */
function mankai_cal_add_blocked_time( array $data ) {
	global $wpdb;
	$table = mankai_cal_get_blocked_table();
	$rec   = mankai_cal_normalize_blocked_recurrence( $data );
	$wpdb->insert(
		$table,
		array(
			'title'          => sanitize_text_field( $data['title'] ?? 'Blocked' ),
			'start_date'     => sanitize_text_field( $data['start_date'] ?? '' ),
			'end_date'       => $rec['end_date'],
			'start_time'     => sanitize_text_field( $data['start_time'] ?? '00:00' ),
			'end_time'       => sanitize_text_field( $data['end_time'] ?? '23:59' ),
			'all_day'        => absint( $data['all_day'] ?? 1 ),
			'is_recurring'   => $rec['is_recurring'],
			'repeat_weekday' => $rec['repeat_weekday'],
			'repeat_until'   => $rec['repeat_until'],
			'reason'         => sanitize_textarea_field( $data['reason'] ?? '' ),
		)
	);
	return $wpdb->insert_id;
}

/**
 * Deletes one blocked-time row.
 *
 * @param int $id Blocked-time row ID.
 * @return int|false Number of rows removed, or false when the delete fails.
 */
function mankai_cal_delete_blocked_time( int $id ) {
	global $wpdb;
	$table = mankai_cal_get_blocked_table();
	return $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
}

// ─────────────────────────────────────────────────────────────
// CALENDAR EVENT QUERIES
// ─────────────────────────────────────────────────────────────

/**
 * Parse multiline "HH:MM Label" schedule text into timeline rows for the calendar UI.
 *
 * @param string $text          Raw textarea from session_day_timeline (or lead dev_appointment_timeline).
 * @param string $fallback_time Session/appointment start time (H:i).
 * @param int    $duration_mins Used to add an "End" row when no custom lines exist.
 * @return array<int, array{time:string, label:string}>
 */
function mankai_cal_parse_day_schedule_text( $text, $fallback_time = '', $duration_mins = 60 ) {
	$out  = array();
	$text = trim( (string) $text );
	if ( '' !== $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(\d{1,2}:\d{2})\s+(.+)$/u', $line, $m ) ) {
				$parts = explode( ':', $m[1], 2 );
				$h     = isset( $parts[0] ) ? (int) $parts[0] : 0;
				$i     = isset( $parts[1] ) ? (int) $parts[1] : 0;
				$out[] = array(
					'time'  => sprintf( '%02d:%02d', max( 0, min( 23, $h ) ), max( 0, min( 59, $i ) ) ),
					'label' => sanitize_text_field( $m[2] ),
				);
			}
		}
	}

	if ( ! empty( $out ) ) {
		return $out;
	}

	$ft    = preg_match( '/^\d{1,2}:\d{2}$/', (string) $fallback_time ) ? $fallback_time : '09:00';
	$out[] = array(
		'time'  => $ft,
		'label' => __( 'Session start', 'mankai-crm' ),
	);
	$dur   = max( 0, absint( $duration_mins ) );
	if ( $dur > 0 ) {
		$tp         = explode( ':', $ft );
		$start_mins = (int) ( $tp[0] ?? 9 ) * 60 + (int) ( $tp[1] ?? 0 );
		$end_mins   = $start_mins + $dur;
		$end_h      = intdiv( $end_mins, 60 ) % 24;
		$end_i      = $end_mins % 60;
		$end_time   = str_pad( (string) $end_h, 2, '0', STR_PAD_LEFT ) . ':' . str_pad( (string) $end_i, 2, '0', STR_PAD_LEFT );
		$out[]      = array(
			'time'  => $end_time,
			'label' => __( 'Session end', 'mankai-crm' ),
		);
	}

	return $out;
}

/**
 * Human-readable session type label from portal foundation settings (option blob).
 *
 * @param string $type_key Stored session_type meta.
 */
function mankai_cal_session_type_label( $type_key ) {
	$key = sanitize_key( (string) $type_key );
	if ( ! $key ) {
		return __( 'Session', 'mankai-crm' );
	}
	return function_exists( 'mankai_get_session_type_label' )
		? mankai_get_session_type_label( $key )
		: ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) );
}

/**
 * Admin URL to edit a calendar entity (session or lead) for deep links.
 *
 * @param string $which 'session'|'lead'.
 * @param int    $id    Post ID.
 */
function mankai_cal_entity_edit_url( $which, $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return '';
	}
	if ( 'session' === $which && defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => $id ) );
	}
	if ( 'lead' === $which && defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		/* Calendar / deep links: open the appointment editor, not the lead profile view. */
		return mankai_cal_lead_appointment_edit_url( $id );
	}
	return '';
}

/**
 * Portal URL to open a session in its read-only view page (not the editor).
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_cal_session_view_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return '';
	}
	return mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) );
}

/**
 * Resolve the WordPress user ID for a lead (client_user_id meta, else user matching client email).
 *
 * @param int|array $lead_or_id Lead post ID or row from mankai_fb_get_lead().
 * @return int User ID or 0.
 */
function mankai_cal_resolve_portal_user_id_for_lead( $lead_or_id ) {
	if ( is_array( $lead_or_id ) ) {
		$lead = $lead_or_id;
	} else {
		$lid = absint( $lead_or_id );
		if ( ! $lid || ! function_exists( 'mankai_fb_get_lead' ) ) {
			return 0;
		}
		$lead = mankai_fb_get_lead( $lid );
	}
	if ( ! is_array( $lead ) ) {
		return 0;
	}
	$uid = absint( $lead['client_user_id'] ?? 0 );
	if ( $uid ) {
		return $uid;
	}
	$em = sanitize_email( $lead['client_email'] ?? '' );
	if ( $em ) {
		$user = get_user_by( 'email', $em );
		if ( $user ) {
			return (int) $user->ID;
		}
	}
	return 0;
}

/**
 * Admin URL to open the lead / client profile in the admin portal (/mkportal), not wp-admin Users.
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_cal_lead_view_client_url( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return '';
	}
	$uid = mankai_cal_resolve_portal_user_id_for_lead( $lead_id );
	if ( $uid ) {
		return mankai_admin_portal_url( 'users', array( 'cp_user_id' => $uid ) );
	}
	// No WP user yet: open the lead detail screen (not the appointment editor - deep links should not imply dev-only UI).
	return mankai_admin_portal_url( 'leads', array( 'cp_view_lead' => $lead_id ) );
}

/**
 * Admin URL to edit calendar appointment fields (date, time, duration) for a lead.
 *
 * @param int $lead_id Post ID.
 * @return string
 */
function mankai_cal_lead_appointment_edit_url( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return '';
	}
	return mankai_admin_portal_url(
		'leads',
		array(
			'cp_edit_appointment' => $lead_id,
		)
	);
}

/**
 * Plain meeting outcome for a lead (canonical meta + legacy dev_ key).
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_cal_lead_appointment_outcome_raw( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return '';
	}
	$key = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY' ) ? MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY : 'mankai_appointment_outcome';
	$v   = trim( (string) get_post_meta( $lead_id, $key, true ) );
	if ( '' === $v ) {
		$v = trim( (string) get_post_meta( $lead_id, 'mankai_dev_appointment_outcome', true ) );
	}
	return $v;
}

/**
 * Optional reference URL saved on the lead appointment.
 *
 * @param int $lead_id Lead post ID.
 * @return string Escaped URL or empty.
 */
function mankai_cal_lead_appointment_reference_url( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return '';
	}
	$key = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY' ) ? MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY : 'mankai_appointment_reference_url';
	$url = esc_url_raw( (string) get_post_meta( $lead_id, $key, true ) );
	return $url ? $url : '';
}

/**
 * Converts an H:i clock time to minutes from midnight.
 *
 * @param string $hhmm H:i or empty.
 * @return int Minutes from midnight, clamped.
 */
function mankai_cal_time_to_minutes( $hhmm ) {
	$hhmm = trim( (string) $hhmm );
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', $hhmm, $m ) ) {
		return 0;
	}
	$h = max( 0, min( 23, (int) $m[1] ) );
	$i = max( 0, min( 59, (int) $m[2] ) );
	return $h * 60 + $i;
}

/**
 * Buffer minutes from CRM Settings session type + optional per-session override meta.
 *
 * @param string $type_key session_type meta.
 * @param int    $post_id  Session post ID for overrides.
 * @return array{before:int,after:int}
 */
function mankai_cal_resolve_session_buffers( $type_key, $post_id = 0 ) {
	$post_id = absint( $post_id );
	$before  = 0;
	$after   = 0;
	$key     = sanitize_key( (string) $type_key );
	if ( $key && function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
		foreach ( $types as $st ) {
			if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $key ) {
				continue;
			}
			$before = max( 0, absint( $st['buffer_before'] ?? 0 ) );
			$after  = max( 0, absint( $st['buffer_after'] ?? 0 ) );
			break;
		}
	}
	if ( $post_id ) {
		$ob = get_post_meta( $post_id, 'mankai_session_buffer_before', true );
		$oa = get_post_meta( $post_id, 'mankai_session_buffer_after', true );
		if ( '' !== $ob && null !== $ob ) {
			$before = max( 0, absint( $ob ) );
		}
		if ( '' !== $oa && null !== $oa ) {
			$after = max( 0, absint( $oa ) );
		}
	}
	return array(
		'before' => $before,
		'after'  => $after,
	);
}

/**
 * Default duration (minutes) from session type key.
 *
 * @param string $type_key Session type key.
 * @return int Minutes from the type, or 60 when none is set.
 */
function mankai_cal_session_type_default_duration( $type_key ) {
	$key = sanitize_key( (string) $type_key );
	if ( ! $key || ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return 60;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key ) {
			$d = absint( $st['default_duration'] ?? 60 );
			return $d > 0 ? $d : 60;
		}
	}
	return 60;
}

/**
 * Optional lat/lng for golden hour / sunset line (filter or options).
 * Prefers CRM Settings "studio / home" coordinates, then legacy sun options.
 *
 * @return array{lat:float,lng:float}|null
 */
function mankai_cal_get_sun_coordinates() {
	$lat = (float) get_option( 'mankai_cal_home_lat', 0 );
	$lng = (float) get_option( 'mankai_cal_home_lng', 0 );
	if ( abs( $lat ) < 0.0001 && abs( $lng ) < 0.0001 ) {
		$lat = (float) get_option( 'mankai_cal_sun_lat', 0 );
		$lng = (float) get_option( 'mankai_cal_sun_lng', 0 );
	}
	$out = array(
		'lat' => $lat,
		'lng' => $lng,
	);
	$out = apply_filters( 'mankai_cal_sun_coordinates', $out );
	if ( ! is_array( $out ) ) {
		return null;
	}
	$lat = isset( $out['lat'] ) ? (float) $out['lat'] : 0.0;
	$lng = isset( $out['lng'] ) ? (float) $out['lng'] : 0.0;
	if ( abs( $lat ) < 0.0001 && abs( $lng ) < 0.0001 ) {
		return null;
	}
	if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
		return null;
	}
	return array(
		'lat' => $lat,
		'lng' => $lng,
	);
}

/**
 * Display label for studio / home (fallback when session has no location).
 */
function mankai_cal_get_studio_home_label() {
	$l = get_option( 'mankai_cal_home_label', '' );
	$l = is_string( $l ) ? trim( $l ) : '';
	if ( '' === $l ) {
		return __( 'Studio', 'mankai-crm' );
	}
	return sanitize_text_field( $l );
}

/**
 * Coordinates for sun/golden-hour: session_location (geocoded) or studio/home.
 *
 * @param int $session_id Session post ID.
 * @return array{lat:float,lng:float,source:string,label:string,geocode_fallback:bool}|null
 */
function mankai_cal_resolve_session_coordinates( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! mankai_cal_sun_times_enabled() ) {
		return null;
	}
	$studio = mankai_cal_get_sun_coordinates();
	$label  = mankai_cal_get_studio_home_label();
	$loc    = trim( (string) get_post_meta( $session_id, 'mankai_session_location', true ) );
	if ( '' !== $loc ) {
		$g = mankai_cal_geocode_address( $loc );
		if ( $g ) {
			return array(
				'lat'              => $g['lat'],
				'lng'              => $g['lng'],
				'source'           => 'session',
				'label'            => $loc,
				'geocode_fallback' => false,
			);
		}
		if ( ! $studio ) {
			return null;
		}
		return array(
			'lat'              => $studio['lat'],
			'lng'              => $studio['lng'],
			'source'           => 'studio',
			'label'            => $label,
			'geocode_fallback' => true,
		);
	}
	if ( ! $studio ) {
		return null;
	}
	return array(
		'lat'              => $studio['lat'],
		'lng'              => $studio['lng'],
		'source'           => 'studio',
		'label'            => $label,
		'geocode_fallback' => false,
	);
}

/**
 * Normalize H:i or HH:MM for DateTime parsing.
 *
 * @param string $t Raw time string.
 * @return string Time as HH:MM, or 09:00 when it does not match.
 */
function mankai_cal_normalize_hi_time( $t ) {
	$t = trim( (string) $t );
	if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $t, $m ) ) {
		$h = max( 0, min( 23, (int) $m[1] ) );
		$i = max( 0, min( 59, (int) $m[2] ) );
		return sprintf( '%02d:%02d', $h, $i );
	}
	return '09:00';
}

/**
 * Session [start, end) in site timezone.
 *
 * @param string       $date_ymd      Session date as Y-m-d.
 * @param string       $start_time    Start time as H:i.
 * @param int          $duration_mins Length in minutes.
 * @param DateTimeZone $tz            Timezone for the start and end.
 * @return array{0:DateTimeImmutable,1:DateTimeImmutable}
 */
function mankai_cal_session_local_bounds( $date_ymd, $start_time, $duration_mins, DateTimeZone $tz ) {
	$start_hi = mankai_cal_normalize_hi_time( $start_time );
	$start    = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date_ymd . ' ' . $start_hi . ':00', $tz );
	if ( ! $start ) {
		$start = new DateTimeImmutable( $date_ymd . ' 09:00:00', $tz );
	}
	$dur = max( 1, absint( $duration_mins ) );
	$end = $start->modify( '+' . $dur . ' minutes' );
	return array( $start, $end );
}

/**
 * Whether two half-open or closed intervals overlap (inclusive touch counts).
 *
 * @param DateTimeImmutable $a_start Start of the first interval.
 * @param DateTimeImmutable $a_end   End of the first interval.
 * @param DateTimeImmutable $b_start Start of the second interval.
 * @param DateTimeImmutable $b_end   End of the second interval.
 * @return bool True when the intervals overlap.
 */
function mankai_cal_ranges_overlap( DateTimeImmutable $a_start, DateTimeImmutable $a_end, DateTimeImmutable $b_start, DateTimeImmutable $b_end ) {
	return $a_start < $b_end && $b_start < $a_end;
}

/**
 * Whether a session's scheduled window overlaps golden hour at its location.
 *
 * @param int    $session_id Session post ID.
 * @param string $date_ymd   Date as Y-m-d, or empty to use the stored session date.
 * @return array{available:bool,within:bool,period:string,label:string}|null
 */
function mankai_cal_session_golden_hour_fit( $session_id, $date_ymd = '' ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return null;
	}

	$date = (string) $date_ymd;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		$date = sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_date', true ) );
		if ( function_exists( 'mankai_cal_normalize_stored_date_ymd' ) ) {
			$date = (string) mankai_cal_normalize_stored_date_ymd( $date );
		}
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return null;
	}

	$start_time = get_post_meta( $session_id, 'mankai_session_time', true );
	if ( '' === trim( (string) $start_time ) ) {
		return null;
	}
	$duration = (int) get_post_meta( $session_id, 'mankai_session_duration', true );
	if ( $duration <= 0 ) {
		$duration = 60;
	}

	if ( ! function_exists( 'mankai_cal_resolve_session_coordinates' ) ) {
		return null;
	}
	$resolved = mankai_cal_resolve_session_coordinates( $session_id );
	if ( ! $resolved || ! isset( $resolved['lat'], $resolved['lng'] ) ) {
		return null;
	}

	$payload = mankai_cal_get_cached_golden_hour_payload( $date, $resolved['lat'], $resolved['lng'] );
	if ( is_wp_error( $payload ) || empty( $payload['available'] ) ) {
		return null;
	}

	$tz                                  = wp_timezone();
	list( $session_start, $session_end ) = mankai_cal_session_local_bounds( $date, $start_time, $duration, $tz );
	$morning_start                       = ( new DateTimeImmutable( '@' . (int) ( $payload['morning_start_ts'] ?? 0 ) ) )->setTimezone( $tz );
	$morning_end                         = ( new DateTimeImmutable( '@' . (int) ( $payload['morning_end_ts'] ?? 0 ) ) )->setTimezone( $tz );
	$evening_start                       = ( new DateTimeImmutable( '@' . (int) ( $payload['evening_start_ts'] ?? 0 ) ) )->setTimezone( $tz );
	$evening_end                         = ( new DateTimeImmutable( '@' . (int) ( $payload['evening_end_ts'] ?? 0 ) ) )->setTimezone( $tz );

	$within = false;
	$period = '';
	if ( (int) ( $payload['morning_start_ts'] ?? 0 ) > 0 && mankai_cal_ranges_overlap( $session_start, $session_end, $morning_start, $morning_end ) ) {
		$within = true;
		$period = 'morning';
	}
	if ( (int) ( $payload['evening_start_ts'] ?? 0 ) > 0 && mankai_cal_ranges_overlap( $session_start, $session_end, $evening_start, $evening_end ) ) {
		$within = true;
		$period = ( 'morning' === $period ) ? 'both' : 'evening';
	}

	return array(
		'available' => true,
		'within'    => $within,
		'period'    => $period,
		'label'     => $within
			? __( 'In golden hour', 'mankai-crm' )
			: __( 'Not in golden hour', 'mankai-crm' ),
	);
}

/**
 * Public subset of a golden-hour payload (internal timestamp keys stripped), as returned by
 * mankai_cal_golden_hour_data_for_date() and the mankai_cal_golden_hour_session AJAX endpoint.
 *
 * @param array $payload Golden-hour payload including internal timestamp keys.
 * @return array Public fields copied from the payload.
 */
function mankai_cal_golden_hour_public_fields( array $payload ) {
	$keys = array(
		'available',
		'sunrise',
		'sunset',
		'golden_hour_morning',
		'golden_hour_evening',
		'blue_hour_morning',
		'blue_hour_evening',
	);
	$out  = array();
	foreach ( $keys as $k ) {
		if ( array_key_exists( $k, $payload ) ) {
			$out[ $k ] = $payload[ $k ];
		}
	}
	return $out;
}

/**
 * Today’s golden-hour windows at studio/home. Empty when Sessions is off,
 * coordinates are missing, or sun data cannot be loaded.
 *
 * @return array{morning?: string, evening?: string}
 */
function mankai_cal_today_golden_hour_windows() {
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		return array();
	}
	$coord = mankai_cal_get_sun_coordinates();
	if ( ! $coord ) {
		return array();
	}
	$date = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$data = mankai_cal_get_cached_golden_hour_payload( $date, $coord['lat'], $coord['lng'] );
	if ( is_wp_error( $data ) || empty( $data['available'] ) ) {
		return array();
	}
	$out     = array();
	$morning = trim( (string) ( $data['golden_hour_morning'] ?? '' ) );
	$evening = trim( (string) ( $data['golden_hour_evening'] ?? '' ) );
	if ( '' !== $morning ) {
		$out['morning'] = $morning;
	}
	if ( '' !== $evening ) {
		$out['evening'] = $evening;
	}
	return $out;
}

/**
 * Strips meridiem markers and extra spaces from a sun-time range so a labeled
 * Morning line such as "Morning 6:22-7:22" can stay on one row.
 *
 * Any dash between the two times (hyphen, en dash, em dash or minus sign)
 * becomes a plain hyphen with no spaces around it.
 *
 * @param string $range Sun-time range, for example "6:22 am - 7:22 am".
 * @return string Compact range such as "6:22-7:22", or an empty string when the range is empty.
 */
function mankai_cal_compact_sun_range( $range ) {
	$range = trim( (string) $range );
	if ( '' === $range ) {
		return '';
	}
	$range = preg_replace( '/\s*(?:a\.?\s*m\.?|p\.?\s*m\.?)/iu', '', $range );
	$range = is_string( $range ) ? $range : '';
	$range = preg_replace( '/\s*[–—−-]\s*/u', '-', $range );
	$range = is_string( $range ) ? trim( preg_replace( '/\s+/', ' ', $range ) ) : '';
	return $range;
}

/**
 * Compact Morning / Afternoon ranges for the mobile home header.
 *
 * @return array{morning?: string, evening?: string}
 */
function mankai_cal_today_golden_hour_parts() {
	$windows = mankai_cal_today_golden_hour_windows();
	$out     = array();
	if ( ! empty( $windows['morning'] ) ) {
		$compact = mankai_cal_compact_sun_range( $windows['morning'] );
		if ( '' !== $compact ) {
			$out['morning'] = $compact;
		}
	}
	if ( ! empty( $windows['evening'] ) ) {
		$compact = mankai_cal_compact_sun_range( $windows['evening'] );
		if ( '' !== $compact ) {
			$out['evening'] = $compact;
		}
	}
	return $out;
}

/**
 * Secret token for read-only ICS subscribe URL (never logged-in admin).
 * The full subscribe URL is bearer access to the calendar feed: treat it like a password; regenerate if leaked.
 */
function mankai_cal_get_ics_subscribe_token() {
	$t = get_option( 'mankai_cal_ics_subscribe_token', '' );
	if ( ! is_string( $t ) || strlen( $t ) < 16 ) {
		$t = wp_generate_password( 48, false, false );
		update_option( 'mankai_cal_ics_subscribe_token', $t, false );
	}
	return $t;
}

/**
 * Secret ICS feed URL (optional date range for Google Calendar “From URL”).
 * Anyone with this URL can fetch the feed; there is no per-user scope-rotate the token on compromise.
 *
 * @param string $start_date Y-m-d or empty.
 * @param string $end_date   Y-m-d or empty.
 */
function mankai_cal_get_ics_subscribe_feed_url( $start_date = '', $end_date = '' ) {
	$args = array(
		'action' => 'mankai_cal_ics_feed',
		'token'  => mankai_cal_get_ics_subscribe_token(),
	);
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $start_date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $end_date ) ) {
		$args['start'] = $start_date;
		$args['end']   = $end_date;
	}
	return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
}

/**
 * Whether ICS exports should hide client/title details (SUMMARY "Busy", minimal DESCRIPTION).
 */
function mankai_cal_ics_busy_only_enabled() {
	return (bool) get_option( 'mankai_cal_ics_busy_only', false );
}

/**
 * Milestone rows for developer lead appointments (pipeline + optional custom lines).
 *
 * @param string $status   lead_status.
 * @param string $override Multiline same format as session day timeline.
 * @return array<int, array{time:string, label:string, state:string}>
 */
function mankai_cal_lead_milestone_rows( $status, $override = '' ) {
	$override = trim( (string) $override );
	if ( '' !== $override ) {
		$parsed = mankai_cal_parse_day_schedule_text( $override, '09:00', 0 );
		$rows   = array();
		foreach ( $parsed as $p ) {
			$rows[] = array(
				'time'  => $p['time'],
				'label' => $p['label'],
				'state' => 'neutral',
			);
		}
		return $rows;
	}

	$status = sanitize_key( (string) $status );
	$phases = array(
		array(
			'id'    => 'discovery',
			'label' => __( 'Discovery', 'mankai-crm' ),
			'match' => 'new',
		),
		array(
			'id'    => 'design',
			'label' => __( 'Design', 'mankai-crm' ),
			'match' => 'contacted',
		),
		array(
			'id'    => 'dev',
			'label' => __( 'Development', 'mankai-crm' ),
			'match' => 'qualified',
		),
		array(
			'id'    => 'review',
			'label' => __( 'Review', 'mankai-crm' ),
			'match' => 'quoted',
		),
		array(
			'id'    => 'launch',
			'label' => __( 'Launch', 'mankai-crm' ),
			'match' => 'converted',
		),
	);
	$order  = array( 'new', 'contacted', 'qualified', 'quoted', 'converted', 'archived' );
	$idx    = array_search( $status, $order, true );
	if ( false === $idx ) {
		$idx = 0;
	}
	if ( 'archived' === $status ) {
		$idx = count( $phases );
	}

	$rows = array();
	foreach ( $phases as $i => $ph ) {
		$midx  = array_search( $ph['match'], $order, true );
		$state = 'upcoming';
		if ( false !== $midx && $idx > $midx ) {
			$state = 'done';
		} elseif ( false !== $midx && $idx === $midx ) {
			$state = 'active';
		}
		$rows[] = array(
			'time'  => str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ),
			'label' => $ph['label'],
			'state' => $state,
		);
	}
	return $rows;
}

/**
 * Optional resource links for a lead (undocumented meta - can be set via code or future UI).
 *
 * @param int $lead_id Lead post ID.
 * @return array<int, array{label:string, url:string}>
 */
function mankai_cal_lead_resource_links( $lead_id ) {
	$lead_id = absint( $lead_id );
	$out     = array();
	if ( ! $lead_id ) {
		return $out;
	}
	$json = get_post_meta( $lead_id, 'mankai_dev_resource_links', true );
	if ( is_string( $json ) && '' !== $json ) {
		$arr = json_decode( $json, true );
		if ( is_array( $arr ) ) {
			foreach ( $arr as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$url = esc_url_raw( (string) ( $row['url'] ?? '' ) );
				if ( ! $url ) {
					continue;
				}
				$out[] = array(
					'label' => sanitize_text_field( (string) ( $row['label'] ?? __( 'Link', 'mankai-crm' ) ) ),
					'url'   => $url,
				);
			}
		}
	}
	$figma = esc_url_raw( (string) get_post_meta( $lead_id, 'mankai_dev_figma_url', true ) );
	if ( $figma ) {
		$out[] = array(
			'label' => __( 'Figma', 'mankai-crm' ),
			'url'   => $figma,
		);
	}
	$repo = esc_url_raw( (string) get_post_meta( $lead_id, 'mankai_dev_repo_url', true ) );
	if ( $repo ) {
		$out[] = array(
			'label' => __( 'Repository', 'mankai-crm' ),
			'url'   => $repo,
		);
	}
	return $out;
}

/**
 * Compact people list for calendar quick-add (clients + leads; same pool as quote picker).
 *
 * @return array<int, array{user_id:int, lead_id:int, name:string, email:string, type_label:string, sort_key:string}>
 */
function mankai_cal_collect_quick_person_candidates() {
	if ( ! function_exists( 'mankai_admin_portal_classify_users' ) ) {
		$users_helper = __DIR__ . '/../clients/users-page.php';
		if ( is_readable( $users_helper ) ) {
			require_once $users_helper;
		}
	}
	if ( ! function_exists( 'mankai_admin_portal_classify_users' ) ) {
		return array();
	}
	$classified = mankai_admin_portal_classify_users( true );
	if ( function_exists( 'mankai_admin_portal_append_email_only_leads' ) ) {
		$classified = mankai_admin_portal_append_email_only_leads( $classified );
	}

	$rows = array();
	foreach ( $classified as $row ) {
		if ( ! empty( $row['is_email_only_lead'] ) ) {
			$lid   = absint( $row['lead_id'] ?? 0 );
			$name  = isset( $row['lead_name'] ) ? (string) $row['lead_name'] : '';
			$email = isset( $row['lead_email'] ) ? sanitize_email( (string) $row['lead_email'] ) : '';
			if ( $lid < 1 || ! is_email( $email ) ) {
				continue;
			}
			$rows[] = array(
				'sort_key'   => strtolower( $name . ' ' . $email ),
				'name'       => $name,
				'email'      => $email,
				'kind'       => 'lead',
				'type_label' => __( 'Email-only lead', 'mankai-crm' ),
				'user_id'    => 0,
				'lead_id'    => $lid,
			);
			continue;
		}

		$user = $row['user'] ?? null;
		if ( ! $user instanceof WP_User ) {
			continue;
		}
		$uid     = (int) $user->ID;
		$fn      = (string) get_user_meta( $uid, 'first_name', true );
		$ln      = (string) get_user_meta( $uid, 'last_name', true );
		$display = trim( $fn . ' ' . $ln );
		if ( '' === $display ) {
			$display = (string) $user->display_name;
		}
		$email      = (string) $user->user_email;
		$type       = isset( $row['type'] ) ? (string) $row['type'] : 'Lead';
		$type_label = ( 'Client' === $type )
			? __( 'Client', 'mankai-crm' )
			: __( 'Lead', 'mankai-crm' );
		$rows[]     = array(
			'sort_key'   => strtolower( $display . ' ' . $email ),
			'name'       => $display,
			'email'      => $email,
			'kind'       => ( 'Client' === $type ) ? 'client' : 'lead',
			'type_label' => $type_label,
			'user_id'    => $uid,
			'lead_id'    => 0,
		);
	}

	usort(
		$rows,
		static function ( $a, $b ) {
			return strcmp( $a['sort_key'], $b['sort_key'] );
		}
	);

	return $rows;
}

/**
 * Portal (or wp-admin) URL for a client user profile.
 *
 * @param int $user_id WP user ID.
 * @return string
 */
function mankai_cal_client_profile_url( $user_id ) {
	if ( function_exists( 'mankai_portal_client_profile_url' ) ) {
		return mankai_portal_client_profile_url( $user_id );
	}
	$user_id = absint( $user_id );
	if ( ! $user_id || ! get_userdata( $user_id ) ) {
		return '';
	}
	return mankai_admin_portal_url( 'users', array( 'cp_user_id' => $user_id ) );
}

/**
 * Normalize legacy session/appointment date meta to Y-m-d (site timezone).
 *
 * @param mixed $raw Post meta value.
 * @return string Empty string or Y-m-d.
 */
function mankai_cal_normalize_stored_date_ymd( $raw ) {
	if ( function_exists( 'mankai_portal_normalize_stored_civil_ymd' ) ) {
		return mankai_portal_normalize_stored_civil_ymd( $raw );
	}
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $raw, $m ) ) {
		return $m[1];
	}
	$ts = strtotime( $raw );
	if ( $ts ) {
		return wp_date( 'Y-m-d', $ts );
	}
	return '';
}

/**
 * WP_Query args for one page of sessions in a date range.
 *
 * The stored session_date holds Y-m-d, or "Y-m-d H:i[:s]" on legacy rows: a CHAR BETWEEN
 * with an end-of-day upper bound matches both. Ordering by date then ID keeps
 * paging stable when many sessions share a date. Same shape as
 * mankai_cal_lead_range_query_args().
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @param int    $paged      1-based page.
 * @param int    $per_page   Page size.
 * @return array<string, mixed>
 */
function mankai_cal_session_range_query_args( $start_date, $end_date, $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'      => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $per_page ),
		'paged'          => max( 1, (int) $paged ),
		'no_found_rows'  => true,
		'meta_query'     => array(
			'cp_cal_session_date' => array(
				'key'     => 'mankai_session_date',
				'value'   => array( (string) $start_date, (string) $end_date . ' 23:59:59' ),
				'compare' => 'BETWEEN',
				'type'    => 'CHAR',
			),
		),
		'orderby'        => array(
			'cp_cal_session_date' => 'ASC',
			'ID'                  => 'ASC',
		),
	);
}

/**
 * WP_Query args for one page of sessions whose session_date has some other shape
 * ("T" separator, stray whitespace, a hand-edited value).
 *
 * Those are the only rows the CHAR range can miss, so only they are read and
 * range-checked in PHP (same pattern as mankai_cal_lead_odd_date_query_args()).
 *
 * @param int $paged    1-based page.
 * @param int $per_page Page size.
 * @return array<string, mixed>
 */
function mankai_cal_session_odd_date_query_args( $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'      => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $per_page ),
		'paged'          => max( 1, (int) $paged ),
		'no_found_rows'  => true,
		'meta_query'     => array(
			array(
				'key'     => 'mankai_session_date',
				'value'   => '^([0-9]{4}-[0-9]{2}-[0-9]{2}( [0-9]{2}:[0-9]{2}(:[0-9]{2})?)?)?$',
				'compare' => 'NOT REGEXP',
			),
		),
		'orderby'        => 'ID',
		'order'          => 'ASC',
	);
}

/**
 * Every published session dated inside a range.
 *
 * The staff calendar, its conflict warnings, the mobile calendar and the PDF
 * export all read this, so nothing is capped: the old query stopped at 200 rows,
 * and its 500-post fallback only ran when the range came back empty. Both scans
 * page until they run dry; the page ceiling in mankai_bf_collect_paged_ids() is only
 * a last resort (10,000 rows per scan).
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @return array<int, WP_Post> Range matches by date, then odd-shaped matches by ID.
 */
function mankai_cal_query_session_posts_for_range( $start_date, $end_date ) {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_bf_collect_paged_ids' ) ) {
		require_once __DIR__ . '/booking-occupancy.php';
	}
	$start_date = (string) $start_date;
	$end_date   = (string) $end_date;
	$per_page   = 200;
	$posts      = array();
	$fetch      = static function ( array $args ) use ( &$posts ) {
		$query = new WP_Query( $args );
		$ids   = array();
		foreach ( (array) $query->posts as $post ) {
			$posts[ (int) $post->ID ] = $post;
			$ids[]                    = (int) $post->ID;
		}
		return $ids;
	};

	$out      = array();
	$in_range = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $fetch, $start_date, $end_date, $per_page ) {
			return $fetch( mankai_cal_session_range_query_args( $start_date, $end_date, $page, $per_page ) );
		},
		$per_page
	);
	foreach ( $in_range as $id ) {
		$out[ $id ] = $posts[ $id ];
	}

	$odd = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $fetch, $per_page ) {
			return $fetch( mankai_cal_session_odd_date_query_args( $page, $per_page ) );
		},
		$per_page
	);
	foreach ( $odd as $id ) {
		if ( isset( $out[ $id ] ) ) {
			continue;
		}
		$norm = mankai_cal_normalize_stored_date_ymd( get_post_meta( $id, 'mankai_session_date', true ) );
		if ( '' !== $norm && $norm >= $start_date && $norm <= $end_date ) {
			$out[ $id ] = $posts[ $id ];
		}
	}
	return array_values( $out );
}

/**
 * Builds calendar event rows for published sessions in a date range.
 *
 * @param string $start_date Range start as Y-m-d.
 * @param string $end_date   Range end as Y-m-d.
 * @return array Session event rows.
 */
function mankai_cal_get_session_events( $start_date, $end_date ) {
	$posts  = mankai_cal_query_session_posts_for_range( $start_date, $end_date );
	$events = array();
	foreach ( $posts as $post ) {
		$sid      = $post->ID;
		$date_raw = get_post_meta( $sid, 'mankai_session_date', true );
		$date     = mankai_cal_normalize_stored_date_ymd( $date_raw );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			continue;
		}
		$time = function_exists( 'mankai_portal_normalize_stored_civil_hi' )
			? mankai_portal_normalize_stored_civil_hi( $date_raw, get_post_meta( $sid, 'mankai_session_time', true ) )
			: (string) get_post_meta( $sid, 'mankai_session_time', true );
		if ( '' === $time ) {
			$time = '09:00';
		}
		$duration     = (int) get_post_meta( $sid, 'mankai_session_duration', true ) ? (int) get_post_meta( $sid, 'mankai_session_duration', true ) : 60;
		$type         = get_post_meta( $sid, 'mankai_session_type', true );
		$client_id    = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
		$client       = get_userdata( $client_id );
		$client_name  = '';
		$client_email = '';
		$client_phone = '';
		if ( $client ) {
			$client_name  = trim( (string) $client->display_name );
			$client_email = (string) $client->user_email;
			$client_phone = mankai_portal_user_phone( $client_id );
			if ( '' === $client_name ) {
				$fn          = trim( (string) get_user_meta( $client_id, 'first_name', true ) );
				$ln          = trim( (string) get_user_meta( $client_id, 'last_name', true ) );
				$client_name = trim( $fn . ' ' . $ln );
			}
			if ( '' === $client_name && $client->user_login ) {
				$client_name = (string) $client->user_login;
			}
		}
		if ( '' === $client_name ) {
			$pt = trim( (string) $post->post_title );
			if ( '' !== $pt ) {
				$client_name = $pt;
			}
		}
		$status           = get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked';
		$session_currency = (string) get_post_meta( $sid, 'mankai_currency', true ) ? (string) get_post_meta( $sid, 'mankai_currency', true ) : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' );
		$retainer_paid    = (bool) get_post_meta( $sid, 'mankai_retainer_paid', true );
		$total            = function_exists( 'mankai_portal_get_billable_total_amount' )
			? (float) mankai_portal_get_billable_total_amount( $sid )
			: (float) get_post_meta( $sid, 'mankai_total_amount', true );
		$paid             = function_exists( 'mankai_portal_calc_paid_to_date' )
			? (float) mankai_portal_calc_paid_to_date( $sid )
			: mankai_cal_session_paid_for_display( $sid );
		$remaining        = function_exists( 'mankai_portal_calc_remaining' )
			? (float) mankai_portal_calc_remaining( $sid )
			: max( 0, $total - $paid );

		$time_parts = explode( ':', $time );
		$start_mins = (int) ( $time_parts[0] ?? 9 ) * 60 + (int) ( $time_parts[1] ?? 0 );
		$end_mins   = $start_mins + $duration;
		$end_mins   = $end_mins % ( 24 * 60 );
		$end_time   = str_pad( (string) intdiv( $end_mins, 60 ), 2, '0', STR_PAD_LEFT ) . ':' . str_pad( (string) ( $end_mins % 60 ), 2, '0', STR_PAD_LEFT );

		$location       = (string) get_post_meta( $sid, 'mankai_session_location', true );
		$notes_raw      = (string) get_post_meta( $sid, 'mankai_session_notes', true );
		$notes_plain    = wp_strip_all_tags( $notes_raw );
		$q_done         = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
			? mankai_portal_is_session_questionnaire_done_for_ui( $sid )
			: (bool) get_post_meta( $sid, 'mankai_questionnaire_completed', true );
		$gallery_id     = absint( get_post_meta( $sid, 'mankai_gallery_id', true ) );
		$gallery_status = '';
		if ( $gallery_id && function_exists( 'mankai_portal_get_gallery' ) ) {
			$g = mankai_portal_get_gallery( $gallery_id );
			if ( is_array( $g ) ) {
				$gallery_status = sanitize_key( (string) ( $g['gallery_status'] ?? '' ) );
			}
		}
		$gallery_sent = $gallery_id && in_array( $gallery_status, array( 'published', 'delivered' ), true );
		$gallery_url  = '';
		if ( $gallery_id ) {
			$gallery_url = mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gallery_id ) );
		}
		$timeline_text = (string) get_post_meta( $sid, 'mankai_session_day_timeline', true );
		$day_timeline  = mankai_cal_parse_day_schedule_text( $timeline_text, $time, $duration );
		$payment_state = 'na';
		if ( $total > 0.009 ) {
			$payment_state = ( $remaining < 0.01 ) ? 'paid' : ( ( $paid > 0.009 ) ? 'partial' : 'unpaid' );
		}

		$buffers       = mankai_cal_resolve_session_buffers( $type, $sid );
		$travel_note   = sanitize_text_field( (string) get_post_meta( $sid, 'mankai_session_travel_note', true ) );
		$status_labels = array(
			'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
			'booked'          => __( 'Booked', 'mankai-crm' ),
			'confirmed'       => __( 'Confirmed', 'mankai-crm' ),
			'completed'       => __( 'Completed', 'mankai-crm' ),
			'delivered'       => __( 'Delivered', 'mankai-crm' ),
			'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
			'canceled'        => __( 'Canceled', 'mankai-crm' ),
			'no_show'         => __( 'No-show', 'mankai-crm' ),
		);
		$status_label  = $status_labels[ $status ] ?? ucfirst( (string) $status );

		$events[] = array(
			'id'                 => $sid,
			'type'               => 'session',
			'title'              => $post->post_title,
			'date'               => $date,
			'start_time'         => $time,
			'end_time'           => $end_time,
			'duration'           => $duration,
			'session_type'       => $type,
			'session_type_label' => mankai_cal_session_type_label( $type ),
			'session_location'   => $location,
			'session_notes'      => $notes_plain,
			'status'             => $status,
			'status_label'       => $status_label,
			'buffer_before'      => (int) $buffers['before'],
			'buffer_after'       => (int) $buffers['after'],
			'travel_note'        => $travel_note,
			'client_id'          => $client_id,
			'client_name'        => $client_name,
			'client_email'       => $client_email,
			'client_phone'       => $client_phone,
			'retainer_paid'      => $retainer_paid,
			'currency'           => $session_currency,
			'total'              => $total,
			'paid'               => $paid,
			'remaining'          => $remaining,
			'payment_state'      => $payment_state,
			'questionnaire_ok'   => $q_done,
			'gallery_id'         => $gallery_id,
			'gallery_status'     => $gallery_status,
			'gallery_sent'       => $gallery_sent,
			'gallery_url'        => $gallery_url,
			'day_timeline'       => $day_timeline,
			'color'              => mankai_cal_get_session_type_color( $type ),
			'client_profile_url' => $client_id ? mankai_cal_client_profile_url( $client_id ) : '',
			'forms_billing'      => mankai_cal_forms_billing_hints_for_session( $sid, $q_done ),
		);
	}
	return $events;
}

/**
 * WP_Query args for one page of lead appointments in a date range.
 *
 * The stored appointment_date holds Y-m-d, or "Y-m-d H:i" on legacy rows: a CHAR BETWEEN
 * with an end-of-day upper bound matches both (a bare end date dropped legacy
 * rows on the last day, which is all of them in a single-day query). Ordering by
 * date then ID keeps paging stable when many appointments share a date.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @param int    $paged      1-based page.
 * @param int    $per_page   Page size.
 * @return array<string, mixed>
 */
function mankai_cal_lead_range_query_args( $start_date, $end_date, $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'      => defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : '',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $per_page ),
		'paged'          => max( 1, (int) $paged ),
		'no_found_rows'  => true,
		'meta_query'     => array(
			'cp_cal_lead_appt_date' => array(
				'key'     => 'mankai_appointment_date',
				'value'   => array( (string) $start_date, (string) $end_date . ' 23:59:59' ),
				'compare' => 'BETWEEN',
				'type'    => 'CHAR',
			),
		),
		'orderby'        => array(
			'cp_cal_lead_appt_date' => 'ASC',
			'ID'                    => 'ASC',
		),
	);
}

/**
 * WP_Query args for one page of leads whose appointment_date has some other shape
 * ("T" separator, stray whitespace, a hand-edited value).
 *
 * Those are the only rows the CHAR range can miss, so only they are read and
 * range-checked in PHP. Well-formed and empty dates never reach this scan, which
 * is why it can run on every call instead of only when the range came back empty.
 *
 * @param int $paged    1-based page.
 * @param int $per_page Page size.
 * @return array<string, mixed>
 */
function mankai_cal_lead_odd_date_query_args( $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'      => defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : '',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $per_page ),
		'paged'          => max( 1, (int) $paged ),
		'no_found_rows'  => true,
		'meta_query'     => array(
			array(
				'key'     => 'mankai_appointment_date',
				'value'   => '^([0-9]{4}-[0-9]{2}-[0-9]{2}( [0-9]{2}:[0-9]{2}(:[0-9]{2})?)?)?$',
				'compare' => 'NOT REGEXP',
			),
		),
		'orderby'        => 'ID',
		'order'          => 'ASC',
	);
}

/**
 * Every lead appointment dated inside a range.
 *
 * Staff conflicts, admin quick slots and public booking all read this as studio
 * occupancy, so nothing is capped: a short list silently frees the time of every
 * appointment it drops. Both scans page until they run dry; the page ceiling in
 * mankai_bf_collect_paged_ids() is only a last resort (10,000 rows per scan).
 *
 * Cancelled appointments stay in because the staff calendar renders them.
 * Occupancy callers skip dead statuses themselves.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @return array<int, WP_Post> Range matches by date, then odd-shaped matches by ID.
 */
function mankai_cal_query_lead_posts_for_range( $start_date, $end_date ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_bf_collect_paged_ids' ) ) {
		require_once __DIR__ . '/booking-occupancy.php';
	}
	$start_date = (string) $start_date;
	$end_date   = (string) $end_date;
	$per_page   = 200;
	$posts      = array();
	$fetch      = static function ( array $args ) use ( &$posts ) {
		$query = new WP_Query( $args );
		$ids   = array();
		foreach ( (array) $query->posts as $post ) {
			$posts[ (int) $post->ID ] = $post;
			$ids[]                    = (int) $post->ID;
		}
		return $ids;
	};

	$out      = array();
	$in_range = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $fetch, $start_date, $end_date, $per_page ) {
			return $fetch( mankai_cal_lead_range_query_args( $start_date, $end_date, $page, $per_page ) );
		},
		$per_page
	);
	foreach ( $in_range as $id ) {
		$out[ $id ] = $posts[ $id ];
	}

	$odd = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $fetch, $per_page ) {
			return $fetch( mankai_cal_lead_odd_date_query_args( $page, $per_page ) );
		},
		$per_page
	);
	foreach ( $odd as $id ) {
		if ( isset( $out[ $id ] ) ) {
			continue;
		}
		$norm = mankai_cal_normalize_stored_date_ymd( get_post_meta( $id, 'mankai_appointment_date', true ) );
		if ( '' !== $norm && $norm >= $start_date && $norm <= $end_date ) {
			$out[ $id ] = $posts[ $id ];
		}
	}
	return array_values( $out );
}

/**
 * Builds calendar event rows for lead appointments in a date range.
 *
 * @param string $start_date Range start as Y-m-d.
 * @param string $end_date   Range end as Y-m-d.
 * @return array Lead appointment event rows.
 */
function mankai_cal_get_lead_events( $start_date, $end_date ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return array();
	}
	$posts  = mankai_cal_query_lead_posts_for_range( $start_date, $end_date );
	$events = array();
	foreach ( $posts as $post ) {
		$lid  = $post->ID;
		$date = mankai_cal_normalize_stored_date_ymd( get_post_meta( $lid, 'mankai_appointment_date', true ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			continue;
		}
		$lead_email_meta = sanitize_email( (string) get_post_meta( $lid, 'mankai_client_email', true ) );
		if ( ! is_email( $lead_email_meta ) ) {
			$lead_email_meta = sanitize_email( (string) get_post_meta( $lid, 'mankai_email', true ) );
		}
		$client_id = (int) get_post_meta( $lid, 'mankai_client_user_id', true );
		$client    = get_userdata( $client_id );
		$status    = get_post_meta( $lid, 'mankai_lead_status', true ) ? get_post_meta( $lid, 'mankai_lead_status', true ) : 'new';
		$time      = (string) get_post_meta( $lid, 'mankai_appointment_time', true );
		if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
			$time = '09:00';
		}
		$tp         = explode( ':', $time );
		$start_mins = (int) ( $tp[0] ?? 9 ) * 60 + (int) ( $tp[1] ?? 0 );
		$duration   = absint( get_post_meta( $lid, 'mankai_appointment_duration', true ) );
		if ( $duration < 1 ) {
			$duration = 60;
		}
		$end_mins = $start_mins + $duration;
		$end_time = sprintf( '%02d:%02d', intdiv( $end_mins, 60 ) % 24, $end_mins % 60 );

		$buf_before = 0;
		$buf_after  = 0;
		if ( defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) ) {
			$buf_before = max( 0, absint( get_post_meta( $lid, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, true ) ) );
			$buf_after  = max( 0, absint( get_post_meta( $lid, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, true ) ) );
		}

		$client_name  = $client ? $client->display_name : (string) get_post_meta( $lid, 'mankai_client_name', true );
		$client_email = $client ? $client->user_email : $lead_email_meta;
		$client_phone = $client ? mankai_portal_user_phone( $client_id ) : '';

		$notes_plain         = wp_strip_all_tags( (string) get_post_meta( $lid, 'mankai_notes', true ) );
		$appointment_outcome = function_exists( 'mankai_cal_lead_appointment_outcome_raw' ) ? mankai_cal_lead_appointment_outcome_raw( $lid ) : '';
		$appointment_ref_url = function_exists( 'mankai_cal_lead_appointment_reference_url' ) ? mankai_cal_lead_appointment_reference_url( $lid ) : '';
		$pay_id              = absint( get_post_meta( $lid, 'mankai_payment_id', true ) );
		$pay_state           = 'na';
		if ( $pay_id && defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && get_post_type( $pay_id ) === MANKAI_PORTAL_PAYMENT_CPT ) {
			$ps        = sanitize_key( (string) get_post_meta( $pay_id, 'mankai_payment_status', true ) );
			$pay_state = in_array( $ps, array( 'paid', 'completed', 'approved', 'captured' ), true ) ? 'paid' : 'unpaid';
		}

		$timeline_override  = (string) get_post_meta( $lid, 'mankai_dev_appointment_timeline', true );
		$milestones         = mankai_cal_lead_milestone_rows( $status, $timeline_override );
		$resource_links     = mankai_cal_lead_resource_links( $lid );
		$lead_status_labels = array(
			'new'       => __( 'New', 'mankai-crm' ),
			'contacted' => __( 'Contacted', 'mankai-crm' ),
			'qualified' => __( 'Qualified', 'mankai-crm' ),
			'quoted'    => __( 'Quoted', 'mankai-crm' ),
			'converted' => __( 'Converted', 'mankai-crm' ),
			'archived'  => __( 'Archived', 'mankai-crm' ),
		);
		$status_label       = $lead_status_labels[ $status ] ?? ucfirst( $status );
		$modified_ts        = get_post_modified_time( 'U', true, $post );
		$last_activity      = $modified_ts ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $modified_ts ) : '';

		$appt_status_raw   = sanitize_key( (string) get_post_meta( $lid, 'mankai_appointment_status', true ) );
		$appt_status_raw   = $appt_status_raw ?: 'scheduled';
		$appt_status_label = function_exists( 'mankai_get_appointment_status_label' )
			? mankai_get_appointment_status_label( $appt_status_raw )
			: ucwords( str_replace( '_', ' ', $appt_status_raw ) );

		$events[] = array(
			'id'                        => $lid,
			'type'                      => 'lead',
			'title'                     => $post->post_title,
			'date'                      => $date,
			'start_time'                => $time,
			'end_time'                  => $end_time,
			'duration'                  => $duration,
			'buffer_before'             => (int) $buf_before,
			'buffer_after'              => (int) $buf_after,
			'status'                    => $status,
			'status_label'              => $status_label,
			'appointment_status'        => $appt_status_raw,
			'appointment_status_label'  => $appt_status_label,
			'client_id'                 => $client_id,
			'client_name'               => $client_name,
			'client_email'              => $client_email,
			'client_phone'              => $client_phone,
			'lead_notes'                => $notes_plain,
			'appointment_outcome'       => $appointment_outcome,
			'appointment_reference_url' => $appointment_ref_url,
			'payment_state'             => $pay_state,
			'last_activity'             => $last_activity,
			'client_profile_url'        => $client_id ? mankai_cal_client_profile_url( $client_id ) : '',
			'view_client_url'           => mankai_cal_lead_view_client_url( $lid ),
			'appointment_edit_url'      => mankai_cal_lead_appointment_edit_url( $lid ),
			'milestones'                => $milestones,
			'resource_links'            => $resource_links,
			'source'                    => (string) get_post_meta( $lid, 'mankai_source', true ),
			'color'                     => '#6366f1',
			'forms_billing'             => mankai_cal_forms_billing_hints_for_lead( $lid ),
		);
	}
	return $events;
}

require_once __DIR__ . '/event-merge.php';

/**
 * Builds get_posts() args for one page of sessions carrying a migrated_from_lead_id pointer.
 *
 * @param int $paged    1-based page.
 * @param int $per_page Page size.
 * @return array<string, mixed>
 */
function mankai_cal_migrated_session_query_args( $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'              => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
		'post_status'            => array( 'publish', 'private' ),
		'posts_per_page'         => max( 1, (int) $per_page ),
		'paged'                  => max( 1, (int) $paged ),
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
		'meta_query'             => array(
			array(
				'key'     => 'mankai_migrated_from_lead_id',
				'compare' => 'EXISTS',
			),
		),
		'orderby'                => 'ID',
		'order'                  => 'ASC',
	);
}

/**
 * Lead IDs already copied onto a session (Prompt 14 writes migrated_from_lead_id).
 *
 * Not capped: a lead missing from this list reappears on the staff calendar
 * beside the session it became. Pages walk in ID order until they run dry; the
 * page ceiling in mankai_bf_collect_paged_ids() is only a last resort (10,000 sessions).
 *
 * @return array<int, int>
 */
function mankai_cal_migrated_from_lead_ids() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || ! function_exists( 'get_posts' ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_bf_collect_paged_ids' ) ) {
		require_once __DIR__ . '/booking-occupancy.php';
	}
	$per_page = 200;
	$sids     = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $per_page ) {
			return get_posts( mankai_cal_migrated_session_query_args( $page, $per_page ) );
		},
		$per_page
	);
	$ids      = array();
	foreach ( array_chunk( $sids, $per_page ) as $chunk ) {
		if ( function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $chunk );
		}
		foreach ( $chunk as $sid ) {
			$lid = absint( get_post_meta( (int) $sid, 'mankai_migrated_from_lead_id', true ) );
			if ( $lid > 0 ) {
				$ids[] = $lid;
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Session events plus leftover dated-lead appointments (no blocked time).
 *
 * Always queries sessions even if the sessions module is off.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @return array<int, array<string, mixed>>
 */
function mankai_cal_get_session_and_unmigrated_lead_events( $start_date, $end_date ) {
	return mankai_cal_union_session_and_lead_events(
		mankai_cal_get_session_events( $start_date, $end_date ),
		mankai_cal_get_lead_events( $start_date, $end_date ),
		array(),
		mankai_cal_migrated_from_lead_ids()
	);
}

/**
 * Shape one blocked-time row as a calendar event.
 *
 * @param array  $b    Blocked-time row.
 * @param string $date Occurrence date, or '' to keep the row's stored span.
 * @return array<string, mixed>
 */
function mankai_cal_blocked_row_to_event( array $b, $date = '' ) {
	$date      = mankai_cal_is_civil_ymd( $date ) ? trim( (string) $date ) : '';
	$recurring = mankai_cal_blocked_row_is_recurring( $b );
	return array(
		'id'             => (int) ( $b['id'] ?? 0 ),
		'type'           => 'blocked',
		'title'          => ( $b['title'] ?? '' ) ?: 'Blocked',
		'date'           => '' !== $date ? $date : (string) ( $b['start_date'] ?? '' ),
		'end_date'       => '' !== $date ? $date : (string) ( $b['end_date'] ?? '' ),
		'start_time'     => (string) ( $b['start_time'] ?? '' ),
		'end_time'       => (string) ( $b['end_time'] ?? '' ),
		'all_day'        => ! empty( $b['all_day'] ),
		'is_recurring'   => $recurring,
		'repeat_weekday' => $recurring ? mankai_cal_blocked_row_weekday( $b ) : '',
		'repeat_until'   => $recurring ? mankai_cal_blocked_row_repeat_until( $b ) : '',
		'reason'         => $b['reason'] ?? '',
		'color'          => '#525252',
	);
}

/**
 * Blocked-time rows in a range, shaped as events and left unexpanded so the ICS
 * writer can emit one recurring VEVENT instead of a copy per occurrence.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d.
 * @return array<int, array<string, mixed>>
 */
function mankai_cal_blocked_events_for_ics( $start_date, $end_date ) {
	$out = array();
	foreach ( mankai_cal_get_blocked_times( $start_date, $end_date ) as $b ) {
		if ( is_array( $b ) ) {
			$out[] = mankai_cal_blocked_row_to_event( $b );
		}
	}
	return $out;
}

/**
 * Minutes a one-off timed blocked row spanning several dates takes on each of
 * those dates inside a window, for the staff calendar display.
 *
 * The calendar gets such a row as one event (date..end_date with its stored
 * start and end times), so on its own it would draw that clock window on every
 * day. This map lets it draw what conflict detection and public booking read
 * (mankai_cal_blocked_row_minutes_on_date()). Rows that take the same window on
 * every date they cover (all-day, single-day, weekly) get an empty map.
 *
 * @param array<string, mixed> $b           Blocked-time row.
 * @param string               $range_start Y-m-d window start.
 * @param string               $range_end   Y-m-d window end.
 * @return array<string, array{0:int,1:int}|null> Per covered date; null where the row leaves that date open.
 */
function mankai_cal_blocked_row_day_windows( array $b, $range_start, $range_end ) {
	if ( ! empty( $b['all_day'] ) || mankai_cal_blocked_row_is_recurring( $b ) ) {
		return array();
	}
	$first = trim( (string) ( $b['start_date'] ?? '' ) );
	$last  = trim( (string) ( $b['end_date'] ?? '' ) );
	if ( ! mankai_cal_is_civil_ymd( $first ) || ! mankai_cal_is_civil_ymd( $last ) || $last <= $first ) {
		return array();
	}
	$out = array();
	foreach ( mankai_cal_expand_blocked_row_dates( $b, $range_start, $range_end ) as $ymd ) {
		$out[ $ymd ] = mankai_cal_blocked_row_minutes_on_date( $b, $ymd );
	}
	return $out;
}

/**
 * Returns sessions, leftover lead appointments, and blocked time for a date range.
 *
 * @param string $start_date Range start as Y-m-d.
 * @param string $end_date   Range end as Y-m-d.
 * @return array Calendar event rows, with scheduling conflicts attached.
 */
function mankai_cal_get_all_events( $start_date, $end_date ) {
	$events = mankai_cal_get_session_and_unmigrated_lead_events( $start_date, $end_date );

	$blocked = mankai_cal_get_blocked_times( $start_date, $end_date );
	foreach ( $blocked as $b ) {
		if ( ! mankai_cal_blocked_row_is_recurring( $b ) ) {
			$ev      = mankai_cal_blocked_row_to_event( $b );
			$windows = mankai_cal_blocked_row_day_windows( $b, $start_date, $end_date );
			if ( $windows ) {
				$ev['day_windows'] = $windows;
			}
			$events[] = $ev;
			continue;
		}
		// One event per occurrence: the calendar UI reads a blocked event as the
		// single span date..end_date, so a weekly rule has to arrive pre-expanded.
		foreach ( mankai_cal_expand_blocked_row_dates( $b, $start_date, $end_date ) as $occurrence ) {
			$events[] = mankai_cal_blocked_row_to_event( $b, $occurrence );
		}
	}

	mankai_cal_attach_scheduling_conflicts( $events, $blocked );

	return $events;
}

/**
 * Whether two half-open minute intervals [a0,a1) and [b0,b1) overlap.
 *
 * @param int $a0 Start minute of the first interval.
 * @param int $a1 End minute of the first interval.
 * @param int $b0 Start minute of the second interval.
 * @param int $b1 End minute of the second interval.
 * @return bool True when the intervals overlap.
 */
function mankai_cal_minute_ranges_overlap( $a0, $a1, $b0, $b1 ) {
	return $a0 < $b1 && $b0 < $a1;
}

/**
 * Minutes a blocked-time row takes on one date it covers, or null for none.
 *
 * Reads a row the way public booking does (mankai_bf_blocked_occupancy_from_rows()),
 * so a staff conflict warning and a refused public slot never disagree. A one-off
 * timed row spanning several dates is one continuous stretch, as the ICS export
 * writes it: the first day runs from its start time to midnight, days in between
 * are closed, and the last day runs from midnight to its end time (an end of
 * 00:00 leaves the last day open). A single-day row and each weekly occurrence
 * keep their own start..end window.
 *
 * @param array<string, mixed> $b    Blocked-time row.
 * @param string               $date Y-m-d the row covers (mankai_cal_blocked_row_covers_date()).
 * @return array{0:int,1:int}|null Start and end minutes from midnight.
 */
function mankai_cal_blocked_row_minutes_on_date( array $b, $date ) {
	$day_end = 24 * 60;
	if ( ! empty( $b['all_day'] ) ) {
		return array( 0, $day_end );
	}
	$s     = mankai_cal_time_to_minutes( (string) ( $b['start_time'] ?? '00:00' ) );
	$e     = mankai_cal_time_to_minutes( (string) ( $b['end_time'] ?? '23:59' ) );
	$date  = trim( (string) $date );
	$first = trim( (string) ( $b['start_date'] ?? '' ) );
	$last  = trim( (string) ( $b['end_date'] ?? '' ) );
	if ( ! mankai_cal_blocked_row_is_recurring( $b ) && mankai_cal_is_civil_ymd( $first ) && mankai_cal_is_civil_ymd( $last ) && $last > $first ) {
		if ( $date === $first ) {
			return array( $s, $day_end );
		}
		if ( $date === $last ) {
			return $e < 1 ? null : array( 0, $e );
		}
		return array( 0, $day_end );
	}
	if ( $e <= $s ) {
		$e = min( $day_end, $s + 1 );
	}
	return array( $s, $e );
}

/**
 * Blocked minute intervals that apply on a single date (local calendar day).
 *
 * @param string $date         Civil date as Y-m-d.
 * @param array  $blocked_rows Blocked-time rows to test against that date.
 * @return array<int, array{s:int,e:int,title:string,start_time:string,end_time:string,all_day:bool,when:string}> `when` is the block in words ("11:00 AM to 12:00 PM", "all day", "every Tuesday, …": mankai_cal_slot_block_when()).
 */
function mankai_cal_blocked_intervals_for_date( $date, array $blocked_rows ) {
	$out = array();
	foreach ( $blocked_rows as $b ) {
		if ( ! is_array( $b ) || ! mankai_cal_blocked_row_covers_date( $b, $date ) ) {
			continue;
		}
		$mins = mankai_cal_blocked_row_minutes_on_date( $b, $date );
		if ( null === $mins ) {
			continue;
		}
		$title = trim( (string) ( $b['title'] ?? '' ) );
		if ( '' === $title ) {
			$title = __( 'Blocked time', 'mankai-crm' );
		}
		// All-day rows, and the closed middle days of a timed span, read as all day.
		$full  = 0 === $mins[0] && $mins[1] >= 24 * 60;
		$out[] = array(
			's'          => $mins[0],
			'e'          => $mins[1],
			'title'      => $title,
			'start_time' => $full ? '' : (string) ( $b['start_time'] ?? '' ),
			'end_time'   => $full ? '' : (string) ( $b['end_time'] ?? '' ),
			'all_day'    => $full,
			'when'       => mankai_cal_slot_block_when( $b ),
		);
	}
	return $out;
}

/**
 * Staff-facing calendar label for a session, lead, or blocked row.
 *
 * @param array $ev Event payload.
 */
function mankai_cal_event_conflict_label( array $ev ) {
	$t = (string) ( $ev['type'] ?? '' );
	if ( 'session' === $t ) {
		$stl = trim( (string) ( $ev['session_type_label'] ?? $ev['session_type'] ?? '' ) );
		$cn  = trim( (string) ( $ev['client_name'] ?? '' ) );
		if ( $stl && $cn ) {
			return $stl . ' · ' . $cn;
		}
		if ( $stl ) {
			return $stl;
		}
		if ( $cn ) {
			return $cn;
		}
	}
	$title = trim( (string) ( $ev['title'] ?? '' ) );
	if ( '' !== $title ) {
		return $title;
	}
	if ( 'lead' === $t ) {
		$cn = trim( (string) ( $ev['client_name'] ?? '' ) );
		if ( '' !== $cn ) {
			return $cn;
		}
	}
	return __( 'another booking', 'mankai-crm' );
}

/**
 * Whether a session or lead event still holds its time, for conflict detection.
 *
 * Uses the rules public booking and admin quick slots use, so staff never see a
 * conflict caused by an item booking would book over: a lead appointment that is
 * cancelled or no-show, or whose lead is archived (mankai_bf_lead_appointment_holds_slot()),
 * and a cancelled or no-show session (mankai_bf_session_holds_slot()). The calendar
 * still renders those events.
 *
 * @param array<string, mixed> $ev Session or lead event.
 */
function mankai_cal_event_holds_time( array $ev ) {
	if ( ! function_exists( 'mankai_bf_lead_appointment_holds_slot' ) || ! function_exists( 'mankai_bf_session_holds_slot' ) ) {
		require_once __DIR__ . '/booking-occupancy.php';
	}
	$t = (string) ( $ev['type'] ?? '' );
	if ( 'lead' === $t ) {
		return mankai_bf_lead_appointment_holds_slot( $ev['status'] ?? '', $ev['appointment_status'] ?? '' );
	}
	if ( 'session' === $t ) {
		return mankai_bf_session_holds_slot( $ev['status'] ?? '' );
	}
	return true;
}

/**
 * Add conflict_codes to session/lead events: "overlap" (another session or appointment, each with
 * its buffers) and "blocked" (a time block the owner made with Block time).
 *
 * Those two are the only conflicts. The weekly hours are not one: they say when clients may book,
 * and staff schedule outside them on purpose (a wedding on a day the studio is closed, a studio
 * that keeps every weekday closed and books another way). A session on a closed day or outside the
 * hours was once flagged here ("off_day", "outside_hours"), which on such a studio flagged every
 * session; the hours are no longer read.
 *
 * An event that no longer holds its time (mankai_cal_event_holds_time()) gets empty
 * conflict lists and is left out of every other event's overlap check.
 *
 * @param array $events       All calendar events (mutated).
 * @param array $blocked_rows Raw blocked rows from DB.
 */
function mankai_cal_attach_scheduling_conflicts( array &$events, array $blocked_rows ) {
	$by_date = array();
	foreach ( $events as $idx => $ev ) {
		$t = $ev['type'] ?? '';
		if ( 'session' !== $t && 'lead' !== $t ) {
			continue;
		}
		if ( ! mankai_cal_event_holds_time( $ev ) ) {
			$events[ $idx ]['conflict_codes']   = array();
			$events[ $idx ]['conflict_details'] = array();
			continue;
		}
		$d = (string) ( $ev['date'] ?? '' );
		if ( ! $d ) {
			continue;
		}
		$st = mankai_cal_time_to_minutes( (string) ( $ev['start_time'] ?? '09:00' ) );
		$et = mankai_cal_time_to_minutes( (string) ( $ev['end_time'] ?? '10:00' ) );
		if ( $et <= $st ) {
			$et = min( 24 * 60, $st + max( 1, (int) ( $ev['duration'] ?? 60 ) ) );
		}
		$bb = (int) ( $ev['buffer_before'] ?? 0 );
		$ba = (int) ( $ev['buffer_after'] ?? 0 );
		if ( $bb > 0 ) {
			$st = max( 0, $st - $bb );
		}
		if ( $ba > 0 ) {
			$et = min( 24 * 60, $et + $ba );
		}
		$events[ $idx ]['conflict_codes']   = array();
		$events[ $idx ]['conflict_details'] = array();
		$events[ $idx ]['_win_s']           = $st;
		$events[ $idx ]['_win_e']           = $et;
		if ( ! isset( $by_date[ $d ] ) ) {
			$by_date[ $d ] = array();
		}
		$by_date[ $d ][] = $idx;
	}

	foreach ( $by_date as $date => $indices ) {
		$blocked_ivs = mankai_cal_blocked_intervals_for_date( $date, $blocked_rows );

		$n = count( $indices );
		for ( $a = 0; $a < $n; $a++ ) {
			$ia = $indices[ $a ];
			$s1 = $events[ $ia ]['_win_s'];
			$e1 = $events[ $ia ]['_win_e'];

			for ( $bi = 0; $bi < count( $blocked_ivs ); $bi++ ) {
				$blk = $blocked_ivs[ $bi ];
				$b0  = isset( $blk['s'] ) ? (int) $blk['s'] : (int) ( $blk[0] ?? 0 );
				$b1  = isset( $blk['e'] ) ? (int) $blk['e'] : (int) ( $blk[1] ?? 0 );
				if ( mankai_cal_minute_ranges_overlap( $s1, $e1, $b0, $b1 ) ) {
					$events[ $ia ]['conflict_codes'][]   = 'blocked';
					$events[ $ia ]['conflict_details'][] = array(
						'code'       => 'blocked',
						'title'      => (string) ( $blk['title'] ?? __( 'Blocked time', 'mankai-crm' ) ),
						'start_time' => (string) ( $blk['start_time'] ?? '' ),
						'end_time'   => (string) ( $blk['end_time'] ?? '' ),
						'all_day'    => ! empty( $blk['all_day'] ),
						'when'       => (string) ( $blk['when'] ?? '' ),
					);
					break;
				}
			}

			for ( $b = $a + 1; $b < $n; $b++ ) {
				$ib = $indices[ $b ];
				$s2 = $events[ $ib ]['_win_s'];
				$e2 = $events[ $ib ]['_win_e'];
				if ( mankai_cal_minute_ranges_overlap( $s1, $e1, $s2, $e2 ) ) {
					if ( ! in_array( 'overlap', $events[ $ia ]['conflict_codes'], true ) ) {
						$events[ $ia ]['conflict_codes'][] = 'overlap';
					}
					if ( ! in_array( 'overlap', $events[ $ib ]['conflict_codes'], true ) ) {
						$events[ $ib ]['conflict_codes'][] = 'overlap';
					}
					// Each names the other, with where staff open it (slot-conflicts.php).
					$events[ $ia ]['conflict_details'][] = mankai_cal_overlap_detail( $events[ $ib ] );
					$events[ $ib ]['conflict_details'][] = mankai_cal_overlap_detail( $events[ $ia ] );
				}
			}
		}
	}

	foreach ( $events as $k => $ev ) {
		if ( isset( $events[ $k ]['_win_s'] ) ) {
			unset( $events[ $k ]['_win_s'], $events[ $k ]['_win_e'] );
		}
		if ( isset( $events[ $k ]['conflict_codes'] ) ) {
			$events[ $k ]['conflict_codes'] = array_values( array_unique( $events[ $k ]['conflict_codes'] ) );
		}
	}
}

/**
 * RRULE line for a weekly blocked-time rule (RFC 5545), or '' when one-off.
 *
 * UNTIL is an inclusive instant, and RFC 5545 compares it against instance
 * start times in UTC - hence end-of-day on the last repeat date, not midnight.
 *
 * @param array        $ev Blocked event from mankai_cal_blocked_row_to_event().
 * @param DateTimeZone $tz Site timezone.
 */
function mankai_cal_ics_blocked_rrule( array $ev, DateTimeZone $tz ) {
	if ( ! mankai_cal_blocked_row_is_recurring( $ev ) ) {
		return '';
	}
	$byday = array(
		'monday'    => 'MO',
		'tuesday'   => 'TU',
		'wednesday' => 'WE',
		'thursday'  => 'TH',
		'friday'    => 'FR',
		'saturday'  => 'SA',
		'sunday'    => 'SU',
	);
	$dow   = mankai_cal_blocked_row_weekday( $ev );
	if ( '' === $dow ) {
		$dow = mankai_cal_weekday_name_for_date( $ev['date'] ?? '' );
	}
	if ( ! isset( $byday[ $dow ] ) ) {
		return '';
	}
	$rule  = 'RRULE:FREQ=WEEKLY;BYDAY=' . $byday[ $dow ];
	$until = mankai_cal_blocked_row_repeat_until( $ev );
	if ( '' === $until ) {
		return $rule;
	}
	try {
		$dt = new DateTimeImmutable( $until . ' 23:59:59', $tz );
	} catch ( Exception $e ) {
		return $rule;
	}
	return $rule . ';UNTIL=' . $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
}

/**
 * VEVENT lines for one blocked-time event, with an RRULE when it repeats weekly.
 *
 * @param array        $ev     Blocked event from mankai_cal_blocked_row_to_event().
 * @param DateTimeZone $tz     Site timezone.
 * @param string       $stamp  Shared DTSTAMP.
 * @param string       $domain UID domain.
 * @return array<int, string>
 */
function mankai_cal_ics_blocked_vevent( array $ev, DateTimeZone $tz, $stamp, $domain ) {
	$date = (string) ( $ev['date'] ?? '' );
	if ( ! mankai_cal_is_civil_ymd( $date ) ) {
		return array();
	}
	$span_end = (string) ( $ev['end_date'] ?? '' );
	if ( ! mankai_cal_is_civil_ymd( $span_end ) || $span_end < $date ) {
		$span_end = $date;
	}
	$all_day = ! empty( $ev['all_day'] );
	try {
		if ( $all_day ) {
			$dt_start = new DateTimeImmutable( $date . ' 00:00:00', $tz );
			$dt_end   = ( new DateTimeImmutable( $span_end . ' 00:00:00', $tz ) )->modify( '+1 day' );
		} else {
			$dt_start = new DateTimeImmutable( $date . ' ' . ( (string) ( $ev['start_time'] ?? '' ) ?: '00:00' ), $tz );
			$dt_end   = new DateTimeImmutable( $span_end . ' ' . ( (string) ( $ev['end_time'] ?? '' ) ?: '23:59' ), $tz );
		}
	} catch ( Exception $e ) {
		return array();
	}
	if ( $dt_end <= $dt_start ) {
		$dt_end = $dt_start->modify( '+1 hour' );
	}
	$utc        = new DateTimeZone( 'UTC' );
	$block_name = trim( (string) ( $ev['title'] ?? '' ) );
	$sum        = mankai_cal_ics_busy_only_enabled() ? __( 'Busy', 'mankai-crm' ) : ( $block_name ? $block_name : __( 'Blocked time', 'mankai-crm' ) );

	$out   = array();
	$out[] = 'BEGIN:VEVENT';
	$out[] = 'UID:' . mankai_cal_ics_escape_text( 'cp-block-' . (int) ( $ev['id'] ?? 0 ) . '@' . $domain );
	$out[] = 'DTSTAMP:' . $stamp;
	$out[] = 'DTSTART:' . $dt_start->setTimezone( $utc )->format( 'Ymd\THis\Z' );
	$out[] = 'DTEND:' . $dt_end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
	$rrule = mankai_cal_ics_blocked_rrule( $ev, $tz );
	if ( '' !== $rrule ) {
		$out[] = $rrule;
	}
	$out[] = 'SUMMARY:' . mankai_cal_ics_escape_text( $sum );
	$out[] = 'END:VEVENT';
	return $out;
}

/**
 * Build iCalendar file body (sessions + leads in range, plus any blocked rows passed in).
 *
 * @param array  $events         From mankai_cal_get_session_events / lead merge.
 * @param string $calendar_name Calendar title.
 * @param string $context       Pass `ics_subscribe` for token-based feed; enables `mankai_cal_ics_feed_include_event_details` filter on DESCRIPTION.
 */
function mankai_cal_build_ics_calendar( array $events, $calendar_name = '', $context = '' ) {
	$calendar_name = $calendar_name ? sanitize_text_field( $calendar_name ) : get_bloginfo( 'name' );
	$tz            = wp_timezone();
	$now           = new DateTimeImmutable( 'now', $tz );
	$stamp         = $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	$domain        = wp_parse_url( home_url(), PHP_URL_HOST );
	$domain        = $domain ? preg_replace( '/[^\w\.\-]/', '', $domain ) : 'calendar';

	$lines   = array();
	$lines[] = 'BEGIN:VCALENDAR';
	$lines[] = 'VERSION:2.0';
	$lines[] = 'PRODID:-//Mankai CRM//Calendar//EN';
	$lines[] = 'CALSCALE:GREGORIAN';
	$lines[] = 'X-WR-CALNAME:' . mankai_cal_ics_escape_text( $calendar_name );
	$lines[] = 'METHOD:PUBLISH';

	foreach ( $events as $ev ) {
		$t = $ev['type'] ?? '';
		if ( 'blocked' === $t ) {
			foreach ( mankai_cal_ics_blocked_vevent( $ev, $tz, $stamp, (string) $domain ) as $blocked_line ) {
				$lines[] = $blocked_line;
			}
			continue;
		}
		if ( 'session' !== $t && 'lead' !== $t ) {
			continue;
		}
		$date = (string) ( $ev['date'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			continue;
		}
		$st = (string) ( $ev['start_time'] ?? '09:00' );
		$et = (string) ( $ev['end_time'] ?? '10:00' );
		try {
			$dt_start = new DateTimeImmutable( $date . ' ' . $st, $tz );
			$dt_end   = new DateTimeImmutable( $date . ' ' . $et, $tz );
		} catch ( Exception $e ) {
			continue;
		}
		if ( $dt_end <= $dt_start ) {
			$dt_end = $dt_start->modify( '+' . max( 1, (int) ( $ev['duration'] ?? 60 ) ) . ' minutes' );
		}
		$uid = ( 'session' === $t ? 'cp-sess-' : 'cp-lead-' ) . (int) ( $ev['id'] ?? 0 ) . '@' . $domain;
		if ( mankai_cal_ics_busy_only_enabled() ) {
			$sum         = __( 'Busy', 'mankai-crm' );
			$description = '';
		} else {
			$sum       = 'session' === $t
				? ( ! empty( $ev['client_name'] ) ? (string) $ev['client_name'] : (string) ( $ev['title'] ?? 'Session' ) )
				: (string) ( $ev['title'] ?? 'Appointment' );
			$desc_bits = array();
			if ( ! empty( $ev['session_type_label'] ) ) {
				$desc_bits[] = (string) $ev['session_type_label'];
			}
			if ( ! empty( $ev['status_label'] ) ) {
				$desc_bits[] = (string) $ev['status_label'];
			} elseif ( ! empty( $ev['status'] ) ) {
				$desc_bits[] = (string) $ev['status'];
			}
			if ( ! empty( $ev['session_location'] ) ) {
				$desc_bits[] = (string) $ev['session_location'];
			}
			$description = implode( ' · ', array_filter( $desc_bits ) );
			if ( 'ics_subscribe' === $context && ! apply_filters( 'mankai_cal_ics_feed_include_event_details', true, $ev, $context ) ) {
				$description = '';
			}
		}

		$lines[] = 'BEGIN:VEVENT';
		$lines[] = 'UID:' . mankai_cal_ics_escape_text( $uid );
		$lines[] = 'DTSTAMP:' . $stamp;
		$lines[] = 'DTSTART:' . $dt_start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
		$lines[] = 'DTEND:' . $dt_end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
		$lines[] = 'SUMMARY:' . mankai_cal_ics_escape_text( $sum );
		if ( '' !== $description ) {
			$lines[] = 'DESCRIPTION:' . mankai_cal_ics_escape_text( $description );
		}
		$lines[] = 'END:VEVENT';
	}

	$lines[] = 'END:VCALENDAR';

	$folded = array();
	foreach ( $lines as $line ) {
		$folded[] = mankai_cal_ics_fold_line( $line );
	}
	return implode( "\r\n", $folded ) . "\r\n";
}

/**
 * Escapes characters that are special in an iCalendar text value.
 *
 * @param string $text Raw text for ICS.
 * @return string Escaped iCalendar text.
 */
function mankai_cal_ics_escape_text( $text ) {
	$text = str_replace( array( '\\', ',', ';', "\n", "\r" ), array( '\\\\', '\\,', '\\;', '\\n', '' ), (string) $text );
	return $text;
}

/**
 * Fold long iCalendar lines (RFC 5545).
 *
 * @param string $line Unfolded iCalendar line.
 * @return string The line folded at 75 characters.
 */
function mankai_cal_ics_fold_line( $line ) {
	$line = str_replace( array( "\r\n", "\n", "\r" ), ' ', (string) $line );
	$max  = 75;
	if ( strlen( $line ) <= $max ) {
		return $line;
	}
	$out = '';
	while ( strlen( $line ) > $max ) {
		$out .= substr( $line, 0, $max ) . "\r\n ";
		$line = substr( $line, $max );
	}
	return $out . $line;
}

/*
 * Removed (audit B4-07), each superseded and unreachable:
 *  - cp_cal_handle_admin_ics_event() (admin_post_cp_cal_ics_event) and its only
 *    helper cp_cal_build_ics_single_event(). The shared 'mankai_cal_ics' nonce is minted
 *    only into the mankai_cal_ics_download URL below; nothing built an ics_event URL.
 *  - cp_cal_ajax_sun_times() (wp_ajax_cp_cal_sun_times), superseded by the live
 *    mankai_cal_golden_hour and mankai_cal_golden_hour_session endpoints.
 *  - cp_cal_handle_save_ics_options() and cp_cal_handle_save_home_location(): their
 *    nonces were minted nowhere, and mankai_cal_handle_save_calendar_settings() is the
 *    live save for the same options.
 * Each action name appeared only in its own add_action; no .js file, test,
 * lazy-staff-map entry or string callback referenced any of these symbols.
 */
add_action( 'admin_post_mankai_cal_ics_download', 'mankai_cal_handle_admin_ics_download' );
/**
 * Streams an ICS file of calendar events for a staff date range.
 *
 * @return void
 */
function mankai_cal_handle_admin_ics_download() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_cal_ics', 'cp_cal_ics_nonce' );
	$start = sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) );
	$end   = sanitize_text_field( wp_unslash( $_GET['end'] ?? '' ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
		wp_die( esc_html__( 'Invalid range.', 'mankai-crm' ) );
	}
	$evs   = array_merge(
		mankai_cal_get_session_and_unmigrated_lead_events( $start, $end ),
		mankai_cal_blocked_events_for_ics( $start, $end )
	);
	$body  = mankai_cal_build_ics_calendar( $evs );
	$fname = 'mankai-calendar-' . $start . '-to-' . $end . '.ics';
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $fname . '"' );
	header( 'Cache-Control: no-store' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

add_action( 'admin_post_mankai_cal_regenerate_ics_token', 'mankai_cal_handle_regenerate_ics_token' );
/**
 * Replaces the ICS subscribe token and redirects back to settings.
 *
 * @return void
 */
function mankai_cal_handle_regenerate_ics_token() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_cal_regenerate_ics_token', 'cp_cal_regenerate_ics_token_nonce' );
	$t = wp_generate_password( 48, false, false );
	update_option( 'mankai_cal_ics_subscribe_token', $t, false );
	$return = isset( $_POST['cp_cal_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['cp_cal_return_url'] ) ) : '';
	if ( $return && wp_validate_redirect( $return, false ) ) {
		wp_safe_redirect( add_query_arg( 'cp_cal_ics_regen', '1', $return ) );
		exit;
	}
	wp_safe_redirect(
		add_query_arg(
			array(
				'page'             => 'cp-ledger-portal-portal-foundation',
				'cp_pf_tab'        => 'calendar',
				'cp_cal_ics_regen' => '1',
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

add_action( 'wp_ajax_nopriv_mankai_cal_ics_feed', 'mankai_cal_ajax_ics_feed' );
add_action( 'wp_ajax_mankai_cal_ics_feed', 'mankai_cal_ajax_ics_feed' );

/**
 * Public ICS subscribe endpoint (admin-ajax). Valid `token` grants full read of events in range-no per-user binding.
 * Rate-limited per IP after successful auth (see filters). Use {@see mankai_cal_get_ics_subscribe_feed_url()} only in admin UI;
 * treat the URL as password-equivalent and regenerate on compromise.
 */
function mankai_cal_ajax_ics_feed() {
	$token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public calendar feed: the secret subscribe token is compared with hash_equals() before anything is returned.
	$good  = (string) get_option( 'mankai_cal_ics_subscribe_token', '' );
	if ( '' === $good || ! hash_equals( $good, $token ) ) {
		status_header( 403 );
		echo 'Forbidden';
		exit;
	}

	$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	if ( apply_filters( 'mankai_cal_ics_feed_rate_limit_enabled', true ) ) {
		$window = max( 1, (int) apply_filters( 'mankai_cal_ics_feed_rate_limit_window_seconds', 60 ) );
		$max    = max( 1, (int) apply_filters( 'mankai_cal_ics_feed_rate_limit_per_window', 60 ) );
		$key    = 'mankai_cal_ics_rl_' . md5( $ip ? $ip : 'unknown' );
		$hits   = (int) get_transient( $key );
		if ( $hits >= $max ) {
			status_header( 429 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Too many requests';
			exit;
		}
		set_transient( $key, $hits + 1, $window );
	}

	$start = sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- date range of the token-protected feed; checked against a strict Y-m-d pattern just below.
	$end   = sanitize_text_field( wp_unslash( $_GET['end'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- date range of the token-protected feed; checked against a strict Y-m-d pattern just below.
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
		$start = current_time( 'Y-m-d' );
		$end   = function_exists( 'mankai_portal_local_ymd_plus_days' )
			? mankai_portal_local_ymd_plus_days( 60 )
			: wp_date( 'Y-m-d', strtotime( '+60 days', current_time( 'timestamp' ) ) );
	}
	$evs  = array_merge(
		mankai_cal_get_session_and_unmigrated_lead_events( $start, $end ),
		mankai_cal_blocked_events_for_ics( $start, $end )
	);
	$body = mankai_cal_build_ics_calendar( $evs, '', 'ics_subscribe' );
	nocache_headers();
	// SEC-008: the subscribe token rides in the URL; keep it out of Referer headers and
	// shared caches.
	if ( ! headers_sent() ) {
		header( 'Referrer-Policy: no-referrer' );
		header( 'Cache-Control: private, no-store, max-age=0' );
	}
	header( 'Content-Type: text/calendar; charset=utf-8' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

/**
 * A session's card colour on the calendar: its type's colour, else the app's blue (never black).
 *
 * @param string $type_key Session type key.
 * @return string Hex colour.
 */
function mankai_cal_get_session_type_color( $type_key ) {
	$hex = function_exists( 'mankai_portal_session_type_color_hex' ) ? mankai_portal_session_type_color_hex( $type_key ) : '';
	return '' !== $hex ? $hex : '#2563eb';
}

/**
 * Whether a payment post status counts as received for session totals.
 *
 * @param string $status Raw payment_status meta.
 */
function mankai_cal_payment_status_cleared( $status ) {
	$s = sanitize_key( (string) $status );
	return in_array( $s, array( 'paid', 'completed', 'approved', 'captured' ), true );
}

/**
 * Sum cleared payment amounts tied to a session (project_id = session ID).
 *
 * @param int $session_id Session post ID.
 * @return float
 */
function mankai_cal_session_sum_cleared_payments( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0.0;
	}
	$pq = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 300,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'mankai_project_id',
					'value'   => $session_id,
					'compare' => '=',
				),
			),
		)
	);
	if ( ! $pq ) {
		return 0.0;
	}
	$paid = 0.0;
	foreach ( $pq as $pid ) {
		$ps = sanitize_key( (string) get_post_meta( $pid, 'mankai_payment_status', true ) );
		if ( mankai_cal_payment_status_cleared( $ps ) ) {
			$paid += mankai_portal_payment_get_net_applied_amount( $pid );
		}
	}
	return $paid;
}

/**
 * Cleared payment total for a session, with legacy session paid_amount meta only when no payment posts exist.
 * Prevents stale paid_amount from overriding a zero net after refunds when payment rows are present.
 *
 * @param int $session_id Session post ID.
 * @return float
 */
function mankai_cal_session_paid_for_display( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return 0.0;
	}

	$paid = mankai_cal_session_sum_cleared_payments( $session_id );
	if ( $paid > 0.0001 ) {
		return $paid;
	}

	$paid_meta = (float) get_post_meta( $session_id, 'mankai_paid_amount', true );
	if ( $paid_meta <= 0 ) {
		return 0.0;
	}

	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return $paid_meta;
	}

	$has_payments = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'mankai_project_id',
					'value'   => $session_id,
					'compare' => '=',
				),
			),
		)
	);

	if ( ! empty( $has_payments ) ) {
		return 0.0;
	}

	return $paid_meta;
}

/**
 * Questionnaire Q&A rows for calendar slide-out layer.
 *
 * @param int    $session_id   Session post ID.
 * @param string $session_type Session type key.
 * @return array<int, array{label:string, value:string, html?:string}>
 */
function mankai_cal_slideout_questionnaire_rows( $session_id, $session_type ) {
	$session_id = absint( $session_id );
	$rows       = array();
	if ( ! $session_id || ! function_exists( 'mankai_fb_get_questionnaire_answers' ) ) {
		return $rows;
	}
	$answers = mankai_fb_get_questionnaire_answers( $session_id );
	if ( empty( $answers ) || ! is_array( $answers ) ) {
		return $rows;
	}
	$field_map = array();
	$form      = null;
	$stype     = sanitize_key( (string) $session_type );
	if ( '' === $stype ) {
		$stype = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	}
	if ( $stype && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$form = mankai_fb_get_session_type_form( $stype );
	}
	if ( ( ! is_array( $form ) || empty( $form['steps'] ) ) && function_exists( 'mankai_fb_get_form_for_post' ) ) {
		$form = mankai_fb_get_form_for_post( $session_id );
	}
	if ( is_array( $form ) ) {
		$fields = function_exists( 'mankai_fb_flatten_form_fields' )
			? mankai_fb_flatten_form_fields( $form )
			: array();
		if ( empty( $fields ) && ! empty( $form['steps'] ) ) {
			foreach ( $form['steps'] as $step ) {
				foreach ( ( $step['fields'] ?? array() ) as $f ) {
					$fields[] = $f;
				}
			}
		}
		foreach ( $fields as $f ) {
			if ( is_array( $f ) && ! empty( $f['id'] ) ) {
				$field_map[ $f['id'] ] = $f;
			}
		}
	}
	$can_format = function_exists( 'mankai_fb_format_answer_value' );
	foreach ( $answers as $fid => $val ) {
		$fid_s = (string) $fid;
		$field = isset( $field_map[ $fid_s ] ) && is_array( $field_map[ $fid_s ] ) ? $field_map[ $fid_s ] : null;
		$label = is_array( $field )
			? sanitize_text_field( (string) ( $field['label'] ?? $fid_s ) )
			: $fid_s;
		$html  = '';
		$text  = '';
		if ( $can_format && is_array( $field ) ) {
			$html = (string) mankai_fb_format_answer_value( $val, $field, 'html' );
			$text = trim( (string) mankai_fb_format_answer_value( $val, $field, 'text' ) );
			if ( '' === $text ) {
				$text = trim( wp_strip_all_tags( $html ) );
			}
		} else {
			$disp = is_array( $val ) ? implode( ', ', array_map( 'strval', $val ) ) : (string) $val;
			$text = trim( wp_strip_all_tags( $disp ) );
		}
		if ( '' === $text && '' === trim( $html ) ) {
			continue;
		}
		$row = array(
			'label' => $label,
			'value' => $text,
		);
		if ( '' !== $html && false !== strpos( $html, '<' ) ) {
			$row['html'] = $html;
		}
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Plain label/value list (money + contract facts). No nested card.
 *
 * @param array<int, array{label:string, value:string, mod?:string}> $rows Rows.
 * @return string
 */
function mankai_cal_slideout_plain_list_html( $rows ) {
	$html = '<div class="cp-cal-layer-list">';
	foreach ( (array) $rows as $r ) {
		$label = (string) ( $r['label'] ?? '' );
		$value = (string) ( $r['value'] ?? '' );
		if ( '' === $label && '' === $value ) {
			continue;
		}
		$mod = sanitize_key( (string) ( $r['mod'] ?? '' ) );
		$cls = 'cp-cal-layer-row';
		if ( '' !== $mod ) {
			$cls .= ' cp-cal-layer-row--' . $mod;
		}
		$html .= '<div class="' . esc_attr( $cls ) . '"><span class="cp-cal-layer-row__k">' . esc_html( $label ) . '</span><span class="cp-cal-layer-row__v">' . esc_html( $value ) . '</span></div>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Render questionnaire rows as a sessions-page Q&A list (no nested cards).
 *
 * @param array<int, array{label:string, value:string, html?:string}> $rows Rows from mankai_cal_slideout_questionnaire_rows().
 * @return string
 */
function mankai_cal_slideout_questionnaire_stack_html( $rows ) {
	$html = '<div class="cp-qv-list">';
	foreach ( (array) $rows as $r ) {
		$rich = isset( $r['html'] ) && is_string( $r['html'] ) ? $r['html'] : '';
		if ( empty( $r['label'] ) && empty( $r['value'] ) && '' === $rich ) {
			continue;
		}
		$inner = ( '' !== $rich )
			? $rich
			: esc_html( (string) ( $r['value'] ?? '' ) );
		$html .= '<div class="cp-qv-item"><div class="cp-qv-item__label">' . esc_html( (string) ( $r['label'] ?? '' ) ) . '</div><div class="cp-qv-item__value">' . $inner . '</div></div>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Renders questionnaire answers as HTML for the calendar slide-out.
 *
 * @param int    $session_id   Session or lead post ID.
 * @param string $session_type Session type key, or empty for a lead.
 * @return string Questionnaire HTML.
 */
function mankai_cal_slideout_questionnaire_html( $session_id, $session_type ) {
	$session_id = absint( $session_id );
	if ( $session_id && function_exists( 'mankai_fb_render_questionnaire_view' ) ) {
		return mankai_fb_render_questionnaire_view( $session_id, true );
	}
	$rows = mankai_cal_slideout_questionnaire_rows( $session_id, $session_type );
	if ( empty( $rows ) ) {
		return '<p class="cp-cal-layer-empty">' . esc_html__( 'No questionnaire responses on file for this session.', 'mankai-crm' ) . '</p>';
	}
	return mankai_cal_slideout_questionnaire_stack_html( $rows );
}

/**
 * HTML block: contract status, signing meta, signed copy, document instances.
 *
 * @param int    $session_id   Session ID.
 * @param string $session_type Session type (for session-type contract flag).
 */
function mankai_cal_slideout_contract_html( $session_id, $session_type ) {
	$session_id = absint( $session_id );

	$signed_meta     = ! empty( get_post_meta( $session_id, 'mankai_contract_signed', true ) );
	$sig             = (string) get_post_meta( $session_id, '_mankai_contract_signature', true );
	$at              = (string) get_post_meta( $session_id, '_mankai_contract_signed_at', true );
	$sc              = get_post_meta( $session_id, '_mankai_signed_contract', true );
	$has_signed_copy = is_array( $sc ) && ( ! empty( $sc['body_html'] ) || ! empty( $sc['body'] ) || ! empty( $sc['signed_by'] ) );

	$current = null;
	if ( function_exists( 'mankai_portal_doc_list_signed_contracts' ) ) {
		foreach ( (array) mankai_portal_doc_list_signed_contracts( $session_id ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! $current ) {
				$current = $row;
				continue;
			}
			$cur_ts = strtotime( (string) ( $current['signed_at'] ?? '' ) );
			$new_ts = strtotime( (string) ( $row['signed_at'] ?? '' ) );
			if ( $new_ts && (int) $new_ts >= (int) $cur_ts ) {
				$current = $row;
			}
		}
	}

	$is_signed = $signed_meta || '' !== $sig || '' !== $at || $has_signed_copy || ! empty( $current );
	$rows      = array(
		array(
			'label' => __( 'Status', 'mankai-crm' ),
			'value' => $is_signed ? __( 'Signed', 'mankai-crm' ) : __( 'Not signed', 'mankai-crm' ),
		),
	);

	if ( is_array( $current ) && '' !== (string) ( $current['title'] ?? '' ) ) {
		$rows[] = array(
			'label' => __( 'Contract', 'mankai-crm' ),
			'value' => (string) $current['title'],
		);
	}

	$signer = $sig;
	if ( '' === $signer && is_array( $sc ) && ! empty( $sc['signed_by'] ) ) {
		$signer = (string) $sc['signed_by'];
	}
	if ( '' !== $signer ) {
		$rows[] = array(
			'label' => __( 'Signed as', 'mankai-crm' ),
			'value' => $signer,
		);
	}

	$when = $at;
	if ( '' === $when && is_array( $current ) && ! empty( $current['signed_at'] ) ) {
		$when = (string) $current['signed_at'];
	}
	if ( '' === $when && is_array( $sc ) && ! empty( $sc['signed_at'] ) ) {
		$when = (string) $sc['signed_at'];
	}
	if ( '' !== $when ) {
		$ts     = strtotime( $when );
		$disp   = $ts ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : $when;
		$rows[] = array(
			'label' => __( 'Signed at', 'mankai-crm' ),
			'value' => $disp,
		);
	}

	$html = mankai_cal_slideout_plain_list_html( $rows );

	if ( ! $is_signed && mankai_cal_session_type_requires_contract( $session_type ) ) {
		$html .= '<p class="cp-cal-layer-note">' . esc_html__( 'This session type expects a contract; nothing is stored on the session yet.', 'mankai-crm' ) . '</p>';
	}

	return $html;
}

/**
 * Payment rows for session (newest first).
 *
 * @param int    $session_id Session ID.
 * @param string $currency   Default currency code.
 * @return array<int, array{date:string, amount:float, currency:string, status:string, type:string, method:string, note:string, is_retainer:bool}>
 */
function mankai_cal_slideout_payment_rows( $session_id, $currency = '' ) {
	$session_id = absint( $session_id );
	$currency   = $currency ?: mankai_portal_get_default_currency();
	$out        = array();
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return $out;
	}
	$q = new WP_Query(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'mankai_project_id',
					'value'   => $session_id,
					'compare' => '=',
				),
			),
		)
	);
	foreach ( $q->posts as $pay ) {
		$pid     = (int) $pay->ID;
		$pamt    = mankai_portal_payment_get_net_applied_amount( $pid );
		$pcur    = (string) get_post_meta( $pid, 'mankai_currency', true ) ? (string) get_post_meta( $pid, 'mankai_currency', true ) : $currency;
		$pdate   = (string) get_post_meta( $pid, 'mankai_paid_at', true );
		$pstatus = sanitize_key( (string) get_post_meta( $pid, 'mankai_payment_status', true ) );
		$ptype   = sanitize_key( (string) get_post_meta( $pid, 'mankai_payment_type', true ) );
		$pmeth   = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_method', true ) );
		// Audit B2-09: redact any gift-card code before this reaches a surface.
		$pnote = mankai_gc_redact_codes_in_text( wp_strip_all_tags( (string) get_post_meta( $pid, 'mankai_payment_note', true ) ) );
		$dfmt  = $pdate ? date_i18n( get_option( 'date_format' ), strtotime( $pdate ) ) : date_i18n( get_option( 'date_format' ), strtotime( $pay->post_date ) );
		$out[] = array(
			'date'        => $dfmt,
			'amount'      => $pamt,
			'currency'    => $pcur,
			'status'      => $pstatus,
			'type'        => $ptype,
			'type_label'  => function_exists( 'mankai_portal_payment_kind_label' ) ? mankai_portal_payment_kind_label( $pid, $ptype ) : mankai_get_payment_type_label( $ptype ),
			'method'      => $pmeth,
			'note'        => $pnote,
			'is_retainer' => ( 'retainer' === $ptype ),
			'cleared'     => mankai_cal_payment_status_cleared( $pstatus ),
		);
	}
	return $out;
}

/**
 * Staff Finance payment records URL filtered to payments for this invoice account (session or lead - payment meta `project_id`).
 *
 * @param int $entity_id Session or lead post ID.
 * @return string
 */
function mankai_cal_slideout_transactions_url( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_get_admin_payment_records_page_url' ) ) {
		return '';
	}
	return mankai_portal_get_admin_payment_records_page_url( array( 'cp_pr_entity' => $entity_id ) );
}

/**
 * The row under the amounts: "Looking for payment history?" and a button to this entity's payments
 * in the Finance list.
 *
 * @param int $entity_id Session or lead post ID.
 * @return string
 */
function mankai_cal_slideout_transactions_cta_html( $entity_id ) {
	$url = mankai_cal_slideout_transactions_url( $entity_id );
	if ( '' === $url ) {
		return '';
	}
	$icon = '<svg class="cp-cal-layer-cta__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18" aria-hidden="true" focusable="false"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';
	return '<div class="cp-cal-layer-cta">'
		. '<p class="cp-cal-layer-cta__text">' . esc_html__( 'Looking for payment history?', 'mankai-crm' ) . '</p>'
		. '<a class="crm-btn crm-btn--secondary crm-btn--sm cp-cal-layer-cta__btn" href="' . esc_url( $url ) . '">' . $icon . '<span class="cp-cal-layer-cta__label">' . esc_html__( 'View transactions', 'mankai-crm' ) . '</span></a>'
		. '</div>';
}

/**
 * HTML: retainer KPIs + CTA to Finance (retainer payment table removed).
 *
 * @param int    $session_id              Session or lead post ID.
 * @param string $currency                Currency code.
 * @param float  $retainer_amount         Required retainer from session meta.
 * @param bool   $appointment_fee_labels  Developer/appointments: say “appointment fee”, not “retainer”.
 * @param bool   $include_cta             Add the payment history button (the phone leaves it out).
 * @return string
 */
function mankai_cal_slideout_retainer_html( $session_id, $currency, $retainer_amount, $appointment_fee_labels = false, $include_cta = true ) {
	$session_id      = absint( $session_id );
	$retainer_amount = (float) $retainer_amount;

	// Retainer with sales tax, less the coupon that reduced it at booking: the amount the event
	// pane's Retainer row shows (paperwork-rows.php).
	$retainer_display = mankai_cal_session_retainer_due( $session_id, $retainer_amount );
	$ret_paid         = mankai_cal_retainer_paid_from_rows( mankai_cal_slideout_payment_rows( $session_id, $currency ), $retainer_display );
	$outstanding      = max( 0, $retainer_display - $ret_paid );

	if ( $appointment_fee_labels ) {
		$l_req = __( 'Appointment fee (required)', 'mankai-crm' );
		$l_clr = __( 'Cleared (fee payments)', 'mankai-crm' );
		$l_out = __( 'Fee outstanding', 'mankai-crm' );
	} else {
		$l_req = __( 'Retainer required', 'mankai-crm' );
		$l_clr = __( 'Cleared (retainer payments)', 'mankai-crm' );
		$l_out = __( 'Retainer outstanding', 'mankai-crm' );
	}

	$html = mankai_cal_slideout_plain_list_html(
		array(
			array(
				'label' => $l_req,
				'value' => mankai_cal_money( $retainer_display, $currency ),
			),
			array(
				'label' => $l_clr,
				'value' => mankai_cal_money( $ret_paid, $currency ),
			),
			array(
				'label' => $l_out,
				'value' => mankai_cal_money( $outstanding, $currency ),
				'mod'   => ( $outstanding > 0.009 ? 'warn' : 'ok' ),
			),
		)
	);

	if ( $include_cta ) {
		$html .= mankai_cal_slideout_transactions_cta_html( $session_id );
	}

	return $html;
}

/**
 * HTML: balance KPIs + CTA to Finance payment records for this entity (per-payment table removed).
 *
 * @param int    $session_id  Session post ID.
 * @param string $currency    Currency.
 * @param float  $total       Session total.
 * @param float  $paid        Cleared payments sum.
 * @param string $context     Unused; kept for positional callers.
 * @param bool   $include_cta Add the payment history button (the phone leaves it out).
 * @return string
 */
function mankai_cal_slideout_balance_html( $session_id, $currency, $total, $paid, $context = 'session', $include_cta = true ) {
	$session_id = absint( $session_id );
	$total      = (float) $total;
	$paid       = (float) $paid;
	$remaining  = max( 0, $total - $paid );
	$owes       = ( $total > 0.009 && $remaining > 0.009 );

	// The price, coupon, sales tax and fee that add up to the total (sessions/value-summary.php), then what was paid and is left.
	$rows   = mankai_portal_session_balance_sheet_rows( $session_id, $total, $currency );
	$rows[] = array(
		'label' => __( 'Paid (cleared)', 'mankai-crm' ),
		'value' => mankai_cal_money( $paid, $currency ),
	);
	$rows[] = array(
		'label' => __( 'Remaining', 'mankai-crm' ),
		'value' => mankai_cal_money( $remaining, $currency ),
		'mod'   => ( $owes ? 'warn' : 'ok' ),
	);
	$html   = mankai_cal_slideout_plain_list_html( $rows );

	if ( $include_cta ) {
		$html .= mankai_cal_slideout_transactions_cta_html( $session_id );
	}

	return $html;
}

/**
 * Whether the post has evidence of a signed contract (admin flag, booking signature, stored copy, or signed doc instance).
 *
 * @param int    $post_id      Session or lead ID.
 * @param string $session_type Session type key (sessions only).
 */
function mankai_cal_post_has_signed_contract_evidence( $post_id, $session_type = '' ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	if ( ! empty( get_post_meta( $post_id, 'mankai_contract_signed', true ) ) ) {
		return true;
	}
	if ( (string) get_post_meta( $post_id, '_mankai_contract_signature', true ) !== '' ) {
		return true;
	}
	$sc = get_post_meta( $post_id, '_mankai_signed_contract', true );
	if ( is_array( $sc ) && ( ! empty( $sc['body_html'] ) || ! empty( $sc['body'] ) || ! empty( $sc['signed_by'] ) ) ) {
		return true;
	}
	if ( function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		$insts = mankai_portal_doc_get_project_instances( $post_id );
		foreach ( (array) $insts as $inst ) {
			if ( ! is_array( $inst ) ) {
				continue;
			}
			if ( ! empty( $inst['signed'] ) || ! empty( $inst['signed_at'] ) || ! empty( $inst['signature'] ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The contract facts, and for a signed session contract where to read it: the full session (staff
 * no longer open a signed contract's own page).
 *
 * @param int    $post_id      Post ID.
 * @param string $session_type Session type (sessions only).
 */
function mankai_cal_slideout_contract_html_with_note( $post_id, $session_type = '' ) {
	$html       = mankai_cal_slideout_contract_html( $post_id, $session_type );
	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && get_post_type( $post_id ) === MANKAI_PORTAL_SESSION_CPT;
	if ( ! $is_session || ! mankai_cal_post_has_signed_contract_evidence( $post_id, $session_type ) ) {
		return $html;
	}
	return $html . '<p class="cp-cal-layer-note">' . esc_html__( 'Open the full session to see the signed contract.', 'mankai-crm' ) . '</p>';
}

/**
 * Sum cleared retainer-tagged payments from slide-out payment rows.
 *
 * @param array<int, array<string, mixed>> $rows From mankai_cal_slideout_payment_rows().
 */
function mankai_cal_retainer_cleared_sum_from_rows( array $rows ) {
	$sum = 0.0;
	foreach ( $rows as $r ) {
		if ( ! empty( $r['cleared'] ) ) {
			$sum += (float) ( $r['amount'] ?? 0 );
		}
	}
	return $sum;
}

/**
 * Clean paperwork sheet HTML for mobile session detail (flat KPIs, no admin links/CTAs).
 *
 * @param int $session_id Session post ID.
 * @return array<string, string>
 */
function mankai_cal_mobile_session_paperwork_sheet_payload( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $session_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		return array();
	}

	$session_type    = (string) get_post_meta( $session_id, 'mankai_session_type', true );
	$currency        = (string) get_post_meta( $session_id, 'mankai_currency', true ) ? (string) get_post_meta( $session_id, 'mankai_currency', true ) : mankai_portal_get_default_currency();
	$total           = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $session_id )
		: (float) get_post_meta( $session_id, 'mankai_total_amount', true );
	$retainer_amount = (float) get_post_meta( $session_id, 'mankai_retainer_amount', true );
	$paid            = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $session_id )
		: mankai_cal_session_paid_for_display( $session_id );

	$q_rows = mankai_cal_slideout_questionnaire_rows( $session_id, $session_type );
	$q_html = ! empty( $q_rows )
		? mankai_cal_slideout_questionnaire_stack_html( $q_rows )
		: '<p class="cp-cal-layer-empty">' . esc_html__( 'No questionnaire responses on file for this session.', 'mankai-crm' ) . '</p>';

	return array(
		'questionnaire_html' => $q_html,
		'contract_html'      => mankai_cal_slideout_contract_html( $session_id, $session_type ),
		'retainer_html'      => mankai_cal_slideout_retainer_html( $session_id, $currency, $retainer_amount, false, false ),
		'balance_html'       => mankai_cal_slideout_balance_html( $session_id, $currency, $total, $paid, 'session', false ),
	);
}

/**
 * Calendar list-row hints for developer lead appointment.
 *
 * @param int $lead_id Lead post ID.
 * @return array{q:array,c:array,r:array,b:array}
 */
function mankai_cal_forms_billing_hints_for_lead( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return array();
	}
	/* Lead events only load on the appointments (developer/designer) calendar. */
	$dev_calendar = function_exists( 'mankai_portal_module_enabled' ) && ! mankai_portal_module_enabled( 'sessions' );

	$currency = mankai_portal_get_default_currency();
	$pay_id   = absint( get_post_meta( $lead_id, 'mankai_payment_id', true ) );
	if ( $pay_id && defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && get_post_type( $pay_id ) === MANKAI_PORTAL_PAYMENT_CPT ) {
		$currency = (string) get_post_meta( $pay_id, 'mankai_currency', true ) ? (string) get_post_meta( $pay_id, 'mankai_currency', true ) : $currency;
	}
	$pay_rows        = mankai_cal_slideout_payment_rows( $lead_id, $currency );
	$rows_l          = mankai_cal_slideout_questionnaire_rows( $lead_id, '' );
	$q_open          = ! empty( $rows_l );
	$q_label         = $q_open
		? sprintf( /* translators: %d: number of questionnaire responses. */
			__( 'See questionnaire responses (%d)', 'mankai-crm' ),
			count( $rows_l )
		)
		: __( 'No questionnaire connected to this appointment', 'mankai-crm' );
	$c_open          = mankai_cal_post_has_signed_contract_evidence( $lead_id, '' );
	$c_label         = $c_open
		? __( 'See signed contract & signing details', 'mankai-crm' )
		: __( 'No contract signed yet', 'mankai-crm' );
	$retainer_amount = function_exists( 'mankai_portal_lead_appointment_fee_from_type' )
		? mankai_portal_lead_appointment_fee_from_type( $lead_id )
		: 0.0;
	$ret_cleared     = mankai_cal_retainer_cleared_sum_from_rows( $pay_rows );
	$has_ret_pay     = false;
	$_ret_types      = array( 'retainer', 'deposit', 'pay_in_full', 'manual', 'session_payment' );
	foreach ( $pay_rows as $pr ) {
		if ( ! empty( $pr['is_retainer'] ) || in_array( $pr['type'] ?? '', $_ret_types, true ) ) {
			$has_ret_pay = true;
			break;
		}
	}
	$r_open = ( $retainer_amount > 0.009 ) || $has_ret_pay;
	if ( $r_open ) {
		if ( $retainer_amount > 0.009 ) {
			$r_label = sprintf(
				/* translators: 1: currency code, 2: formatted fee amount. */
				__( 'See fee of %1$s %2$s', 'mankai-crm' ),
				$currency,
				number_format( $retainer_amount, 2 )
			);
		} else {
			$r_label = sprintf(
				/* translators: 1: currency code, 2: cleared fee amount. */
				__( 'See fee payments (%1$s %2$s cleared)', 'mankai-crm' ),
				$currency,
				number_format( $ret_cleared, 2 )
			);
		}
	} else {
		$r_label = $dev_calendar
			? __( 'No appointment fee on this appointment', 'mankai-crm' )
			: __( 'No fee or retainer on this appointment', 'mankai-crm' );
	}
	$b_open = ( $pay_id && defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && get_post_type( $pay_id ) === MANKAI_PORTAL_PAYMENT_CPT );
	if ( $b_open ) {
		$amount  = mankai_portal_payment_get_net_applied_amount( $pay_id );
		$b_label = sprintf(
			/* translators: 1: currency code, 2: payment amount. */
			__( 'See balance & payments (%1$s %2$s)', 'mankai-crm' ),
			(string) get_post_meta( $pay_id, 'mankai_currency', true ) ? (string) get_post_meta( $pay_id, 'mankai_currency', true ) : $currency,
			number_format( $amount, 2 )
		);
	} else {
		$b_label = __( 'No payments on file for this appointment', 'mankai-crm' );
	}

	$out = array(
		'q' => array(
			'open'  => $q_open,
			'label' => $q_label,
		),
		'c' => array(
			'open'  => $c_open,
			'label' => $c_label,
		),
		'r' => array(
			'open'  => $r_open,
			'label' => $r_label,
		),
	);
	if ( ! $dev_calendar ) {
		$out['b'] = array(
			'open'  => $b_open,
			'label' => $b_label,
		);
	}
	return $out;
}

/**
 * Build slide-out layer payload for photographer session detail.
 *
 * @param int $session_id Session post ID.
 * @return array<string, string>
 */
function mankai_cal_build_session_slideout_payload( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $session_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		return array();
	}
	$session_type    = (string) get_post_meta( $session_id, 'mankai_session_type', true );
	$currency        = (string) get_post_meta( $session_id, 'mankai_currency', true );
	$currency        = '' !== $currency ? $currency : mankai_portal_get_default_currency();
	$total           = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $session_id )
		: (float) get_post_meta( $session_id, 'mankai_total_amount', true );
	$retainer_amount = (float) get_post_meta( $session_id, 'mankai_retainer_amount', true );
	$paid            = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $session_id )
		: mankai_cal_session_paid_for_display( $session_id );

	return array(
		'questionnaire_html' => mankai_cal_slideout_questionnaire_html( $session_id, $session_type ),
		'contract_html'      => mankai_cal_slideout_contract_html_with_note( $session_id, $session_type ),
		'retainer_html'      => mankai_cal_slideout_retainer_html( $session_id, $currency, $retainer_amount ),
		'balance_html'       => mankai_cal_slideout_balance_html( $session_id, $currency, $total, $paid ),
	);
}

/**
 * Balance slide-out for a lead before a session exists (appointment fee on lead payment only).
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_cal_slideout_lead_balance_html( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return '<p class="cp-cal-layer-note">' . esc_html__( 'No billing is attached yet. After this lead converts to a session, ledger and balance appear here.', 'mankai-crm' ) . '</p>';
	}
	$pay_id = absint( get_post_meta( $lead_id, 'mankai_payment_id', true ) );
	if ( ! $pay_id || get_post_type( $pay_id ) !== MANKAI_PORTAL_PAYMENT_CPT ) {
		return '<p class="cp-cal-layer-note">' . esc_html__( 'No payment on file for this appointment. Session billing appears after conversion.', 'mankai-crm' ) . '</p>';
	}
	$currency = (string) get_post_meta( $pay_id, 'mankai_currency', true );
	$currency = '' !== $currency ? $currency : mankai_portal_get_default_currency();
	$amount   = mankai_portal_payment_get_net_applied_amount( $pay_id );
	$status   = sanitize_key( (string) get_post_meta( $pay_id, 'mankai_payment_status', true ) );
	$cleared  = mankai_cal_payment_status_cleared( $status );

	$html  = mankai_cal_slideout_plain_list_html(
		array(
			array(
				'label' => __( 'Appointment payment', 'mankai-crm' ),
				'value' => mankai_cal_money( $amount, $currency ),
				'mod'   => ( $cleared ? 'ok' : 'warn' ),
			),
			array(
				'label' => __( 'Status', 'mankai-crm' ),
				'value' => $status ? ucfirst( $status ) : '-',
			),
		)
	);
	$html .= mankai_cal_slideout_transactions_cta_html( $lead_id );

	return $html;
}

/**
 * Developer lead appointment: questionnaire, contract and billing from the lead.
 *
 * @param int $lead_id Lead post ID.
 * @return array<string, string>
 */
function mankai_cal_build_lead_slideout_payload( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || get_post_type( $lead_id ) !== MANKAI_PORTAL_LEAD_CPT ) {
		return array();
	}
	/* Appointments calendar (developer/designer): hide the balance slide-out. */
	$hide_balance_slide = function_exists( 'mankai_portal_module_enabled' ) && ! mankai_portal_module_enabled( 'sessions' );

	$currency = mankai_portal_get_default_currency();
	$pay_id   = absint( get_post_meta( $lead_id, 'mankai_payment_id', true ) );
	if ( $pay_id && defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && get_post_type( $pay_id ) === MANKAI_PORTAL_PAYMENT_CPT ) {
		$pay_currency = (string) get_post_meta( $pay_id, 'mankai_currency', true );
		$currency     = '' !== $pay_currency ? $pay_currency : $currency;
	}
	$fee_required = function_exists( 'mankai_portal_lead_appointment_fee_from_type' )
		? mankai_portal_lead_appointment_fee_from_type( $lead_id )
		: 0.0;

	return array(
		'questionnaire_html' => mankai_cal_slideout_questionnaire_html( $lead_id, '' ),
		'contract_html'      => mankai_cal_slideout_contract_html_with_note( $lead_id, '' ),
		'retainer_html'      => mankai_cal_slideout_retainer_html( $lead_id, $currency, $fee_required, true ),
		'balance_html'       => $hide_balance_slide ? '' : mankai_cal_slideout_lead_balance_html( $lead_id ),
	);
}

// ─────────────────────────────────────────────────────────────
// AJAX: shared nonce (third arg false avoids wp_die(-1) breaking fetch().json()).
// ─────────────────────────────────────────────────────────────

/**
 * Stops the request with a JSON error when the calendar nonce is missing or invalid.
 *
 * @return void
 */
function mankai_cal_ajax_require_nonce_json() {
	if ( ! check_ajax_referer( 'mankai_cal_nonce', 'nonce', false ) ) {
		if ( function_exists( 'ob_get_level' ) && ob_get_level() > 0 ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Security check failed. Please reload the page.', 'mankai-crm' ),
			),
			403
		);
	}
}

// ─────────────────────────────────────────────────────────────
// AJAX ENDPOINTS
// ─────────────────────────────────────────────────────────────

add_action( 'wp_ajax_mankai_cal_session_slideout', 'mankai_cal_ajax_session_slideout' );
/**
 * The event pane's sub-panes for a session (questionnaire, contract, retainer, balance). Staff only.
 *
 * @return void
 */
function mankai_cal_ajax_session_slideout() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$session_id = absint( $_POST['session_id'] ?? 0 );
	$payload    = mankai_cal_build_session_slideout_payload( $session_id );
	if ( empty( $payload ) ) {
		wp_send_json_error( array( 'message' => __( 'Session not found.', 'mankai-crm' ) ) );
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_cal_lead_slideout', 'mankai_cal_ajax_lead_slideout' );
/**
 * The event pane's sub-panes for an appointment. Staff only.
 *
 * @return void
 */
function mankai_cal_ajax_lead_slideout() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$lead_id = absint( $_POST['lead_id'] ?? 0 );
	$payload = mankai_cal_build_lead_slideout_payload( $lead_id );
	if ( empty( $payload ) ) {
		wp_send_json_error( array( 'message' => __( 'Appointment not found.', 'mankai-crm' ) ) );
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_cal_get_events', 'mankai_cal_ajax_get_events' );
/**
 * Returns calendar events, availability, and download links for a date range as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_get_events() {
	// Capture any notices/warnings from this request so the response body is valid JSON only (fixes "invalid JSON" in fetch).
	if ( function_exists( 'ob_get_level' ) && ob_get_level() < 50 ) {
		ob_start();
	}
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'You do not have permission to load the calendar.', 'mankai-crm' ),
			),
			403
		);
	}
	mankai_cal_maybe_create_tables();
	// wp_date()/current_time(), not date() — date() runs in the server's
	// timezone (WordPress forces PHP's default to UTC), so near a month
	// boundary at night the default visible month would be wrong.
	$start             = sanitize_text_field( wp_unslash( $_REQUEST['start'] ?? wp_date( 'Y-m-01' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce (mankai_cal_ajax_require_nonce_json(), first check in this function) and manage_options are verified before this line; the value is a date range for reading events.
	$end               = sanitize_text_field( wp_unslash( $_REQUEST['end'] ?? wp_date( 'Y-m-t' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce (mankai_cal_ajax_require_nonce_json(), first check in this function) and manage_options are verified before this line; the value is a date range for reading events.
	$ics_dl            = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'mankai_cal_ics_download',
				'start'  => $start,
				'end'    => $end,
			),
			admin_url( 'admin-post.php' )
		),
		'mankai_cal_ics',
		'cp_cal_ics_nonce'
	);
	$pdf_dl            = function_exists( 'mankai_cal_pdf_download_url' ) ? mankai_cal_pdf_download_url( $start, $end ) : '';
	$events_payload    = array();
	$availability      = array();
	$blocked_rows      = array();
	$sun_coords        = null;
	$session_types_out = array();
	try {
		$events_payload    = mankai_cal_get_all_events( $start, $end );
		$availability      = mankai_cal_get_availability();
		$blocked_rows      = mankai_cal_get_blocked_times( $start, $end );
		$sun_coords        = mankai_cal_get_sun_coordinates();
		$session_types_out = mankai_cal_ajax_session_types_payload();
	} catch ( Throwable $e ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Calendar could not load events. Check the PHP error log or contact support.', 'mankai-crm' ),
			),
			500
		);
	}

	$payload = array(
		'events'           => $events_payload,
		'availability'     => $availability,
		'blocked'          => $blocked_rows,
		'sun'              => $sun_coords,
		'ics_download_url' => $ics_dl,
		'pdf_download_url' => $pdf_dl,
		'session_types'    => $session_types_out,
		'_cal_build'       => array(
			'events_n' => count( $events_payload ),
			'mode'     => 'photographer',
			'range'    => array( $start, $end ),
			'is_ssl'   => is_ssl(),
		),
	);

	// Replace invalid UTF-8 in strings so wp_send_json never outputs broken JSON (old DB rows, pasted titles).
	if ( function_exists( 'wp_json_encode' ) && defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
		$encoded = wp_json_encode( $payload, JSON_INVALID_UTF8_SUBSTITUTE );
		if ( false !== $encoded ) {
			$decoded = json_decode( $encoded, true );
			if ( is_array( $decoded ) ) {
				$payload = $decoded;
			}
		}
	}

	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_cal_golden_hour', 'mankai_cal_ajax_golden_hour' );
/**
 * Build golden hour / sun payload for a Y-m-d date at studio/home coordinates (photography mode).
 * Used by admin calendar AJAX and public booking form (with nonce).
 *
 * @param string $date Y-m-d.
 * @return array<string,mixed>|WP_Error Success shape includes `ok` true/false; WP_Error on invalid date or API failure.
 */
function mankai_cal_golden_hour_data_for_date( $date ) {
	$date = sanitize_text_field( (string) $date );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return new WP_Error( 'invalid_date', __( 'Invalid date.', 'mankai-crm' ) );
	}
	$date_label = $date;
	try {
		$dt         = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		$date_label = wp_date( get_option( 'date_format' ), $dt->getTimestamp() );
	} catch ( Exception $e ) {
		$date_label = $date;
	}

	if ( ! mankai_cal_sun_times_enabled() ) {
		return array(
			'ok'             => false,
			'error'          => 'sun_times_off',
			'message'        => mankai_cal_location_off_message( 'sun_times' ),
			'location_label' => mankai_cal_get_studio_home_label(),
			'date'           => $date,
			'date_label'     => $date_label,
		);
	}

	$coord = mankai_cal_get_sun_coordinates();
	if ( ! $coord ) {
		return array(
			'ok'             => false,
			'error'          => 'no_location',
			'message'        => __( 'Set your studio or home coordinates under CRM Settings → Calendar so we can predict golden hour.', 'mankai-crm' ),
			'location_label' => mankai_cal_get_studio_home_label(),
			'date'           => $date,
			'date_label'     => $date_label,
		);
	}

	$payload = mankai_cal_get_cached_golden_hour_payload( $date, $coord['lat'], $coord['lng'] );
	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	return array(
		'ok'             => true,
		'date'           => $date,
		'date_label'     => $date_label,
		'location_label' => mankai_cal_get_studio_home_label(),
		'lat'            => $coord['lat'],
		'lng'            => $coord['lng'],
		'golden'         => mankai_cal_golden_hour_public_fields( $payload ),
	);
}

/**
 * Golden hour / sun times for a date at studio/home coordinates (photography mode calendar).
 */
function mankai_cal_ajax_golden_hour() {
	if ( function_exists( 'ob_get_level' ) && ob_get_level() < 50 ) {
		ob_start();
	}
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'You do not have permission.', 'mankai-crm' ),
			),
			403
		);
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Golden hour is only available when Sessions is on.', 'mankai-crm' ),
			),
			400
		);
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$date = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
	$data = mankai_cal_golden_hour_data_for_date( $date );
	if ( is_wp_error( $data ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		$err_code = ( 'invalid_date' === $data->get_error_code() ) ? 400 : 500;
		wp_send_json_error(
			array(
				'message' => $data->get_error_message(),
			),
			$err_code
		);
	}
	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_success( $data );
}

/**
 * Session type keys/labels for quick-add (photographer mode).
 *
 * @return array<int, array{key:string,label:string,default_duration:int}>
 */
function mankai_cal_ajax_session_types_payload() {
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		return array();
	}
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	$out      = array();
	foreach ( $types as $st ) {
		$k = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( ! $k ) {
			continue;
		}
		// Only "pick a type for a NEW session" controls read this (calendar quick-add, the sessions quick hub), so
		// archived rows are out; existing events resolve their type through mankai_cal_session_type_label().
		if ( is_array( $st ) && ! empty( $st['archived'] ) ) {
			continue;
		}
		$lab   = sanitize_text_field( (string) ( $st['label'] ?? $k ) );
		$out[] = array(
			'key'              => $k,
			'label'            => '' !== $lab ? $lab : $k,
			'default_duration' => mankai_cal_session_type_default_duration( $k ),
			'duration_label'   => mankai_portal_duration_words( mankai_cal_session_type_default_duration( $k ) ),
		);
	}
	return $out;
}

add_action( 'wp_ajax_mankai_cal_quick_session', 'mankai_cal_ajax_quick_session' );
/**
 * Creates a session from the calendar quick-add form and returns its ID as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_quick_session() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	mankai_cal_maybe_create_tables();
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sessions are not enabled.', 'mankai-crm' ) ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$date     = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
	$time     = sanitize_text_field( wp_unslash( $_POST['time'] ?? '09:00' ) );
	$type     = sanitize_key( wp_unslash( $_POST['session_type'] ?? '' ) );
	$pick_uid = absint( wp_unslash( $_POST['pick_user_id'] ?? 0 ) );
	$pick_lid = absint( wp_unslash( $_POST['pick_lead_id'] ?? 0 ) );
	$email    = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) );
	$first    = sanitize_text_field( wp_unslash( $_POST['client_first_name'] ?? '' ) );
	$last     = sanitize_text_field( wp_unslash( $_POST['client_last_name'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( $pick_lid > 0 ) {
		if ( ! function_exists( 'mankai_fb_get_lead' ) ) {
			wp_send_json_error( array( 'message' => __( 'Lead details are not available.', 'mankai-crm' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $pick_lid ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied for this lead.', 'mankai-crm' ) ) );
		}
		$lr = mankai_fb_get_lead( $pick_lid );
		if ( ! $lr ) {
			wp_send_json_error( array( 'message' => __( 'Lead not found.', 'mankai-crm' ) ) );
		}
		$email = sanitize_email( (string) ( $lr['client_email'] ?? '' ) );
		if ( '' === trim( $first ) && '' === trim( $last ) ) {
			$cn = trim( (string) ( $lr['client_name'] ?? '' ) );
			if ( '' !== $cn ) {
				$parts = preg_split( '/\s+/', $cn, 2 );
				$first = isset( $parts[0] ) ? sanitize_text_field( (string) $parts[0] ) : '';
				$last  = isset( $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : '';
			}
		}
	} elseif ( $pick_uid > 0 ) {
		$user = get_userdata( $pick_uid );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Client user not found.', 'mankai-crm' ) ) );
		}
		$email = sanitize_email( $user->user_email );
		if ( '' === trim( $first ) && '' === trim( $last ) ) {
			$first = sanitize_text_field( (string) get_user_meta( $pick_uid, 'first_name', true ) );
			$last  = sanitize_text_field( (string) get_user_meta( $pick_uid, 'last_name', true ) );
			if ( '' === trim( $first . ' ' . $last ) ) {
				$dn = trim( (string) $user->display_name );
				if ( '' !== $dn ) {
					$parts = preg_split( '/\s+/', $dn, 2 );
					$first = isset( $parts[0] ) ? sanitize_text_field( (string) $parts[0] ) : '';
					$last  = isset( $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : '';
				}
			}
		}
	}

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'A valid client email is required to match or create a lead.', 'mankai-crm' ) ) );
	}
	if ( function_exists( 'mankai_comm_is_auto_lead_email_blocked' ) && mankai_comm_is_auto_lead_email_blocked( $email, false ) ) {
		wp_send_json_error( array( 'message' => __( 'This email address cannot be used for clients.', 'mankai-crm' ) ) );
	}

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid date.', 'mankai-crm' ) ) );
	}
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$time = '09:00';
	}

	// A time another session holds is refused before a client or a lead is made for it (sessions/schedule-guard.php).
	// A session booked from a lead may take the time that lead's appointment holds.
	$slot  = mankai_cal_quick_session_slot( $date, $time, $type, $pick_lid );
	$taken = mankai_portal_session_slot_conflict( mankai_portal_session_slot_next( 0, $slot ), array( 'reason' => 'new' ) );
	if ( null !== $taken ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $taken ) );
	}
	// Only other sessions and blocked time are refused: staff may pick a time outside the studio's hours (quick-chosen-time.php).
	if ( $date < (string) current_time( 'Y-m-d' ) ) {
		wp_send_json_error( array( 'message' => __( 'Choose today or a future date.', 'mankai-crm' ) ) );
	}

	$full_name = trim( $first . ' ' . $last );
	if ( '' === $full_name && function_exists( 'mankai_comm_guess_lead_name_from_email' ) ) {
		$full_name = mankai_comm_guess_lead_name_from_email( $email );
	}
	if ( '' === $full_name ) {
		$full_name = __( 'Client', 'mankai-crm' );
	}

	$session_title = sprintf(
		/* translators: %s: client name */
		__( 'Session - %s', 'mankai-crm' ),
		$full_name
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$custom_title = sanitize_text_field( wp_unslash( $_POST['session_title'] ?? '' ) );
	if ( '' !== $custom_title ) {
		$session_title = $custom_title;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$session_location = sanitize_text_field( wp_unslash( $_POST['session_location'] ?? '' ) );

	$client_uid = 0;
	$lead_id    = 0;

	if ( $pick_lid > 0 ) {
		$lead_id = $pick_lid;
	} elseif ( function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$lead_id = (int) mankai_contact_find_unique_lead_id_by_email_ci( $email );
	}

	if ( $lead_id && function_exists( 'mankai_fb_get_lead' ) && function_exists( 'mankai_fb_update_lead' ) ) {
		$lead_updates = array( 'client_email' => $email );
		if ( '' !== $first || '' !== $last ) {
			$lead_updates['client_name'] = $full_name;
		}
		mankai_fb_update_lead( $lead_id, $lead_updates );

		$lead_row   = mankai_fb_get_lead( $lead_id );
		$client_uid = isset( $lead_row['client_user_id'] ) ? absint( $lead_row['client_user_id'] ) : 0;

		if ( ! $client_uid && function_exists( 'mankai_portal_get_or_create_client_user' ) ) {
			$created = mankai_portal_get_or_create_client_user( $email, $full_name );
			if ( is_wp_error( $created ) ) {
				wp_send_json_error( array( 'message' => $created->get_error_message() ) );
			}
			$client_uid = (int) $created;
			mankai_fb_update_lead( $lead_id, array( 'client_user_id' => $client_uid ) );
		}
	} elseif ( function_exists( 'mankai_portal_get_or_create_client_user' ) ) {
		// No lead is made here: a lead is somebody who asked about the studio's work, and staff booking a session did not hear from anyone.
		$created = mankai_portal_get_or_create_client_user( $email, $full_name );
		if ( is_wp_error( $created ) ) {
			wp_send_json_error( array( 'message' => $created->get_error_message() ) );
		}
		$client_uid = (int) $created;
	} else {
		wp_send_json_error( array( 'message' => __( 'Client account helper is not available.', 'mankai-crm' ) ) );
	}

	// Written under the day's lock, where the time is checked once more (quick-session-create.php).
	$post_id = mankai_cal_quick_session_insert( $slot, $session_title, $session_location, $client_uid );
	if ( is_wp_error( $post_id ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $post_id ) );
	}

	mankai_cal_quick_session_created( $post_id );

	wp_send_json_success(
		array(
			'id'       => $post_id,
			'edit_url' => mankai_cal_session_view_url( $post_id ), // The new session's page, with no panel open.
		)
	);
}

add_action( 'wp_ajax_mankai_cal_quick_lead', 'mankai_cal_ajax_quick_lead' );
/**
 * Creates a lead appointment from the calendar quick-add form and returns its ID as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_quick_lead() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	mankai_cal_maybe_create_tables();
	if ( ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) || ! function_exists( 'mankai_fb_create_lead' ) ) {
		wp_send_json_error( array( 'message' => __( 'Appointments are only available when Sessions is off. Create a session instead.', 'mankai-crm' ) ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$date     = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
	$time     = sanitize_text_field( wp_unslash( $_POST['time'] ?? '09:00' ) );
	$pick_uid = absint( wp_unslash( $_POST['pick_user_id'] ?? 0 ) );
	$pick_lid = absint( wp_unslash( $_POST['pick_lead_id'] ?? 0 ) );
	$email    = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) );
	$first    = sanitize_text_field( wp_unslash( $_POST['client_first_name'] ?? '' ) );
	$last     = sanitize_text_field( wp_unslash( $_POST['client_last_name'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	$configured_types    = function_exists( 'mankai_portal_get_appointment_types' ) ? mankai_portal_get_appointment_types() : array();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$appointment_type_id = sanitize_key( (string) wp_unslash( $_POST['appointment_type_id'] ?? '' ) );
	$resolved_type       = null;
	$duration            = absint( wp_unslash( $_POST['appointment_duration'] ?? 60 ) );
	$duration            = max( 15, min( 24 * 60, $duration ) );
	$subject             = sanitize_text_field( wp_unslash( $_POST['appointment_subject'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( ! empty( $configured_types ) ) {
		if ( '' === $appointment_type_id ) {
			wp_send_json_error( array( 'message' => __( 'Select an appointment type.', 'mankai-crm' ) ) );
		}
		$resolved_type = mankai_portal_get_appointment_type_by_id( $appointment_type_id );
		if ( ! $resolved_type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid appointment type.', 'mankai-crm' ) ) );
		}
		$duration = max( 15, min( 24 * 60, absint( $resolved_type['duration_minutes'] ?? 60 ) ) );
		$subject  = sanitize_text_field( (string) ( $resolved_type['subject'] ?? '' ) );
	}

	if ( $pick_lid > 0 ) {
		if ( ! function_exists( 'mankai_fb_get_lead' ) ) {
			wp_send_json_error( array( 'message' => __( 'Lead details are not available.', 'mankai-crm' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $pick_lid ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied for this lead.', 'mankai-crm' ) ) );
		}
		$lr = mankai_fb_get_lead( $pick_lid );
		if ( ! $lr ) {
			wp_send_json_error( array( 'message' => __( 'Lead not found.', 'mankai-crm' ) ) );
		}
		$email = sanitize_email( (string) ( $lr['client_email'] ?? '' ) );
		if ( '' === trim( $first ) && '' === trim( $last ) ) {
			$cn = trim( (string) ( $lr['client_name'] ?? '' ) );
			if ( '' !== $cn ) {
				$parts = preg_split( '/\s+/', $cn, 2 );
				$first = isset( $parts[0] ) ? sanitize_text_field( (string) $parts[0] ) : '';
				$last  = isset( $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : '';
			}
		}
	} elseif ( $pick_uid > 0 ) {
		$user = get_userdata( $pick_uid );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Client user not found.', 'mankai-crm' ) ) );
		}
		$email = sanitize_email( $user->user_email );
		if ( '' === trim( $first ) && '' === trim( $last ) ) {
			$first = sanitize_text_field( (string) get_user_meta( $pick_uid, 'first_name', true ) );
			$last  = sanitize_text_field( (string) get_user_meta( $pick_uid, 'last_name', true ) );
			if ( '' === trim( $first . ' ' . $last ) ) {
				$dn = trim( (string) $user->display_name );
				if ( '' !== $dn ) {
					$parts = preg_split( '/\s+/', $dn, 2 );
					$first = isset( $parts[0] ) ? sanitize_text_field( (string) $parts[0] ) : '';
					$last  = isset( $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : '';
				}
			}
		}
	}

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'A valid client email is required for appointments.', 'mankai-crm' ) ) );
	}
	if ( function_exists( 'mankai_comm_is_auto_lead_email_blocked' ) && mankai_comm_is_auto_lead_email_blocked( $email, false ) ) {
		wp_send_json_error( array( 'message' => __( 'This email address cannot be used for clients.', 'mankai-crm' ) ) );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid date.', 'mankai-crm' ) ) );
	}
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$time = '09:00';
	}

	if ( function_exists( 'mankai_cal_quick_validate_appointment_slot' ) ) {
		$has_types = ! empty( $configured_types );
		if ( ! $has_types || '' !== $appointment_type_id ) {
			if ( ! mankai_cal_quick_validate_appointment_slot( $date, $time, $appointment_type_id, $duration, $pick_lid, $has_types ) ) {
				wp_send_json_error( array( 'message' => __( 'That time is not available. Pick another slot.', 'mankai-crm' ) ) );
			}
		}
	}

	$full_name = trim( $first . ' ' . $last );
	if ( '' === $full_name && function_exists( 'mankai_comm_guess_lead_name_from_email' ) ) {
		$full_name = mankai_comm_guess_lead_name_from_email( $email );
	}
	if ( '' === $full_name ) {
		$full_name = __( 'Client', 'mankai-crm' );
	}

	$lead_title = '' !== $subject ? $subject : $full_name;

	/*
	 * Multiple appointments per client: each calendar booking is its own lead row.
	 * Only merge into an existing lead when the admin explicitly picked that lead (pick_lid).
	 * Do not reuse a lead found by email or by client_user_id - that overwrote the previous appointment.
	 */
	$lead_id = 0;
	if ( $pick_lid > 0 ) {
		if ( ! current_user_can( 'edit_post', $pick_lid ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied for this lead.', 'mankai-crm' ) ) );
		}
		$upd = mankai_fb_update_lead(
			$pick_lid,
			array(
				'post_title'       => $lead_title,
				'client_name'      => $full_name,
				'client_email'     => $email,
				'appointment_date' => $date,
			)
		);
		if ( is_wp_error( $upd ) ) {
			wp_send_json_error( array( 'message' => $upd->get_error_message() ) );
		}
		$lead_id = $pick_lid;
		if ( $pick_uid > 0 ) {
			mankai_fb_update_lead( $lead_id, array( 'client_user_id' => $pick_uid ) );
		}
	} else {
		$create = array(
			'post_title'       => $lead_title,
			'client_name'      => $full_name,
			'client_email'     => $email,
			'appointment_date' => $date,
			'lead_status'      => 'new',
		);
		if ( $pick_uid > 0 ) {
			$create['client_user_id'] = $pick_uid;
		}
		$lead_id = mankai_fb_create_lead( $create );
		if ( is_wp_error( $lead_id ) ) {
			wp_send_json_error( array( 'message' => $lead_id->get_error_message() ) );
		}
	}
	update_post_meta( $lead_id, 'mankai_appointment_time', $time );
	update_post_meta( $lead_id, 'mankai_appointment_duration', $duration );
	if ( $resolved_type && ! empty( $resolved_type['id'] ) && defined( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY' ) ) {
		update_post_meta( $lead_id, MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY, sanitize_key( (string) $resolved_type['id'] ) );
	}

	$buf_before = 0;
	$buf_after  = 0;
	if ( $resolved_type ) {
		$buf_before = isset( $resolved_type['buffer_before_minutes'] ) ? absint( $resolved_type['buffer_before_minutes'] ) : 0;
		$buf_after  = isset( $resolved_type['buffer_after_minutes'] ) ? absint( $resolved_type['buffer_after_minutes'] ) : 0;
		$buf_before = max( 0, min( 24 * 60, $buf_before ) );
		$buf_after  = max( 0, min( 24 * 60, $buf_after ) );
	}
	if ( defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) ) {
		update_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, $buf_before );
		update_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, $buf_after );
	}

	if ( function_exists( 'mankai_lead_ensure_client_user_for_appointment' ) ) {
		$ensured = mankai_lead_ensure_client_user_for_appointment( $lead_id, array( 'send_appointment_email' => true ) );
		if ( is_wp_error( $ensured ) ) {
			wp_send_json_error( array( 'message' => $ensured->get_error_message() ) );
		}
	}

	$invoice_notice = '';
	$wants_charge   = false;
	$charge_amt     = 0.0;
	if ( ! empty( $configured_types ) && $resolved_type ) {
		$wants_charge = ! empty( $resolved_type['charge'] );
		$charge_amt   = $wants_charge && function_exists( 'mankai_portal_to_float' )
			? mankai_portal_to_float( $resolved_type['price'] ?? 0 )
			: (float) ( $resolved_type['price'] ?? 0 );
		$charge_amt   = max( 0.0, $charge_amt );
	} else {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
		$wants_charge = ! empty( $_POST['charge_appointment'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
		$charge_raw   = isset( $_POST['appointment_charge_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['appointment_charge_amount'] ) ) : '0';
		$charge_amt   = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( $charge_raw ) : (float) $charge_raw;
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;

	// Billable: always create an independent appointment invoice (mankai_crm_invoice).
	if ( $wants_charge && $charge_amt > $tol && function_exists( 'mankai_portal_create_appointment_invoice_account_for_lead' ) ) {
		$line_label_for_inv = '' !== trim( (string) $subject ) ? (string) $subject : (string) $lead_title;
		$cur                = mankai_portal_get_default_currency();
		$standalone_inv     = mankai_portal_create_appointment_invoice_account_for_lead(
			$lead_id,
			$charge_amt,
			$line_label_for_inv,
			array(
				'currency' => $cur,
				'due_days' => 7,
			)
		);
		if ( ! is_wp_error( $standalone_inv ) ) {
			$standalone_invoice_id = (int) $standalone_inv;
			$lead_inv_meta         = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_INVOICE_ACCOUNT_META_KEY' ) ? MANKAI_PORTAL_LEAD_APPOINTMENT_INVOICE_ACCOUNT_META_KEY : 'mankai_appointment_invoice_account_id';
			update_post_meta( $lead_id, $lead_inv_meta, $standalone_invoice_id );
			$invoice_notice = __( 'Appointment fee invoice added (due in 7 days).', 'mankai-crm' );
		} else {
			$err            = $standalone_inv->get_error_message();
			$invoice_notice = '' !== $invoice_notice ? $invoice_notice . ' ' . $err : $err;
		}
	}

	$success_payload = array(
		'id'                   => $lead_id,
		'edit_url'             => mankai_cal_entity_edit_url( 'lead', $lead_id ),
		'appointment_edit_url' => mankai_cal_lead_appointment_edit_url( $lead_id ),
		'view_client_url'      => mankai_cal_lead_view_client_url( $lead_id ),
	);
	if ( '' !== $invoice_notice ) {
		$success_payload['invoice_notice'] = $invoice_notice;
	}

	wp_send_json_success( $success_payload );
}

add_action( 'wp_ajax_mankai_cal_golden_hour_session', 'mankai_cal_ajax_golden_hour_session' );
/**
 * The event pane's golden hour row for a session: the day's sun times and the session page's
 * verdict ("fit": within, partial or outside, and the window it overlaps). Staff only.
 *
 * @return void
 */
function mankai_cal_ajax_golden_hour_session() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error();
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not available when Sessions is off.', 'mankai-crm' ) ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$session_id = absint( wp_unslash( $_GET['session_id'] ?? $_POST['session_id'] ?? 0 ) );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $session_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		wp_send_json_error( array( 'message' => __( 'Invalid session.', 'mankai-crm' ) ) );
	}
	$date   = sanitize_text_field( wp_unslash( get_post_meta( $session_id, 'mankai_session_date', true ) ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$date_q = sanitize_text_field( wp_unslash( $_GET['date'] ?? $_POST['date'] ?? '' ) );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_q ) ) {
		$date = $date_q;
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid session date.', 'mankai-crm' ) ) );
	}
	$start_time = get_post_meta( $session_id, 'mankai_session_time', true );
	$duration   = (int) get_post_meta( $session_id, 'mankai_session_duration', true );
	if ( $duration <= 0 ) {
		$duration = 60;
	}

	if ( ! mankai_cal_sun_times_enabled() ) {
		wp_send_json_success(
			array(
				'available' => false,
				'reason'    => 'sun_times_off',
				'message'   => mankai_cal_location_off_message( 'sun_times' ),
			)
		);
	}

	$resolved = mankai_cal_resolve_session_coordinates( $session_id );
	if ( ! $resolved ) {
		wp_send_json_success(
			array(
				'available' => false,
				'reason'    => 'no_coordinates',
				'message'   => __( 'Set studio / home latitude and longitude under CRM Settings → Calendar.', 'mankai-crm' ),
			)
		);
	}

	$payload = mankai_cal_get_cached_golden_hour_payload( $date, $resolved['lat'], $resolved['lng'] );
	if ( is_wp_error( $payload ) ) {
		wp_send_json_error( array( 'message' => $payload->get_error_message() ) );
	}
	if ( empty( $payload['available'] ) ) {
		wp_send_json_success( array( 'available' => false ) );
	}

	// The session page's verdict (within, partial or outside golden hour, and the window it
	// overlaps), so the event pane and the session page always agree (features/sessions/golden-hour.php).
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/sessions/golden-hour.php' );
	}
	$out                    = mankai_cal_golden_hour_public_fields( $payload );
	$out['location_source'] = $resolved['source'];
	$out['location_label']  = $resolved['label'];
	$out['fit']             = function_exists( 'mankai_portal_session_golden_hour' ) ? mankai_portal_session_golden_hour( $session_id, $date, (string) $start_time, $duration ) : null;
	if ( ! empty( $resolved['geocode_fallback'] ) ) {
		$out['location_note'] = mankai_cal_address_lookup_enabled()
			? __( 'Session address could not be geocoded; using studio / home coordinates.', 'mankai-crm' )
			: __( 'Address lookups are off; using studio / home coordinates.', 'mankai-crm' );
	}

	wp_send_json_success( $out );
}

add_action( 'admin_post_mankai_cal_save_calendar_settings', 'mankai_cal_handle_save_calendar_settings' );
/**
 * Saves the ICS privacy option and the studio home location posted from Settings, then redirects.
 *
 * Each panel is saved only when its form posted its marker field
 * (cp_cal_ics_options_present for the ICS panel, cp_cal_home_present for the home location).
 * A post with neither marker saves both panels.
 *
 * @return void
 */
function mankai_cal_handle_save_calendar_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_cal_save_calendar_settings', 'cp_cal_save_calendar_settings_nonce' );

	/*
	 * This handler used to serve one form that carried both panels, so "field
	 * absent" safely meant "checkbox unticked" / "field cleared". Calendar sync
	 * has since moved to Settings → Integrations and the home-location fields to
	 * Settings → Calendar → Golden hour tracker, so a POST now usually carries one
	 * panel and not the other — and absence can no longer mean "cleared" or the
	 * surviving form would wipe the panel it does not render.
	 *
	 * Each half is therefore gated on the marker its form posts. A POST with no
	 * marker at all is a legacy full-form submit and still processes both.
	 */
	$has_ics_panel  = ! empty( $_POST['cp_cal_ics_options_present'] );
	$has_home_panel = ! empty( $_POST['cp_cal_home_present'] );
	if ( ! $has_ics_panel && ! $has_home_panel ) {
		$has_ics_panel  = true;
		$has_home_panel = true;
	}

	if ( $has_ics_panel ) {
		if ( ! empty( $_POST['mankai_cal_ics_busy_only'] ) ) {
			update_option( 'mankai_cal_ics_busy_only', '1', false );
		} else {
			delete_option( 'mankai_cal_ics_busy_only' );
		}
	}

	if ( $has_home_panel ) {
		mankai_cal_save_location_switches();
		mankai_cal_save_home_location( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized in mankai_cal_save_home_location(); the nonce is verified above.
	}

	$return = isset( $_POST['cp_cal_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['cp_cal_return_url'] ) ) : '';
	if ( $return && wp_validate_redirect( $return, false ) ) {
		wp_safe_redirect( add_query_arg( 'cp_cal_settings_saved', '1', $return ) );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'cp_cal_settings_saved', '1', mankai_admin_portal_get_settings_tab_url( 'cal-location' ) ) );
	exit;
}

add_action( 'wp_ajax_mankai_cal_save_availability', 'mankai_cal_ajax_save_availability' );
/**
 * Saves weekly availability from the calendar and returns the stored rows as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_save_availability() {
	if ( function_exists( 'ob_get_level' ) && ob_get_level() < 50 ) {
		ob_start();
	}
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'You do not have permission to save availability.', 'mankai-crm' ),
			),
			403
		);
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	if ( ! isset( $_POST['days'] ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Missing availability information. Please reload the page and try again.', 'mankai-crm' ),
			),
			400
		);
	}
	$raw_days = wp_unslash( $_POST['days'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON, decoded below; mankai_cal_save_availability() whitelists each day_of_week, normalizes each time to HH:MM and absint()s is_available; the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function
	if ( is_array( $raw_days ) ) {
		$raw_days = wp_json_encode( $raw_days );
	}
	if ( ! is_string( $raw_days ) || '' === $raw_days ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Missing availability information. Please reload the page and try again.', 'mankai-crm' ),
			),
			400
		);
	}
	$days = json_decode( $raw_days, true );
	// Do not use json_last_error() alone: other code may leave a stale JSON error in the same request.
	if ( ! is_array( $days ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			array(
				'message' => __( 'Invalid availability information.', 'mankai-crm' ),
			),
			400
		);
	}
	$saved = mankai_cal_save_availability_request( $days );
	if ( ! $saved['ok'] ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error(
			500 === $saved['status'] ? array(
				'message' => $saved['message'],
				'detail'  => $saved['detail'],
			) : array( 'message' => $saved['message'] ),
			$saved['status']
		);
	}
	$payload = array(
		'message'      => $saved['message'],
		'availability' => $saved['availability'],
	);
	if ( function_exists( 'wp_json_encode' ) && defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
		$encoded = wp_json_encode( $payload, JSON_INVALID_UTF8_SUBSTITUTE );
		if ( false !== $encoded ) {
			$decoded = json_decode( $encoded, true );
			if ( is_array( $decoded ) ) {
				$payload = $decoded;
			}
		}
	}
	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_cal_add_blocked', 'mankai_cal_ajax_add_blocked' );
/**
 * Adds a blocked-time row from the calendar and returns its ID as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_add_blocked() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
	mankai_cal_maybe_create_tables();
	$data = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON: start_date is checked below and mankai_cal_add_blocked_time() sanitizes every field it stores; the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function
	if ( ! is_array( $data ) || empty( $data['start_date'] ) ) wp_send_json_error( array( 'message' => 'Invalid data.' ) );
	$problem = mankai_cal_block_dates_problem( $data, function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' ) );
	if ( '' !== $problem ) {
		wp_send_json_error( array( 'message' => $problem ) );
	}
	// Refused when it would cover a session: the answer names it (slot-blocks.php).
	$id = mankai_cal_add_blocked_time_guarded( $data );
	if ( is_wp_error( $id ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $id ) );
	}
	wp_send_json_success(
		array(
			'id'      => $id,
			'message' => 'Time blocked.',
		)
	);
}

add_action( 'wp_ajax_mankai_cal_delete_blocked', 'mankai_cal_ajax_delete_blocked' );
/**
 * Deletes a blocked-time row from the calendar.
 *
 * @return void
 */
function mankai_cal_ajax_delete_blocked() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
	mankai_cal_maybe_create_tables();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$id = absint( $_POST['id'] ?? 0 );
	if ( ! $id ) wp_send_json_error();
	wp_send_json_success( mankai_cal_blocked_delete_with_undo( $id, ! empty( $_POST['undo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified above; removes the block and keeps its row for Undo where the desktop calendar asks (calendar/blocked-undo.php).
}

add_action( 'wp_ajax_mankai_cal_save_notes', 'mankai_cal_ajax_save_notes' );
/**
 * Saves notes on a session or lead from the calendar.
 *
 * @return void
 */
function mankai_cal_ajax_save_notes() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$type  = sanitize_key( wp_unslash( $_POST['entity_type'] ?? '' ) );
	$id    = absint( $_POST['post_id'] ?? 0 );
	$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Missing post.', 'mankai-crm' ) ) );
	}
	if ( 'lead' === $type ) {
		if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || get_post_type( $id ) !== MANKAI_PORTAL_LEAD_CPT ) {
			wp_send_json_error( array( 'message' => __( 'Invalid lead.', 'mankai-crm' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
		}
		if ( ! function_exists( 'mankai_fb_update_lead' ) ) {
			wp_send_json_error( array( 'message' => __( 'Lead storage is not available.', 'mankai-crm' ) ) );
		}
		$res = mankai_fb_update_lead( $id, array( 'notes' => $notes ) );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
	} elseif ( 'session' === $type ) {
		if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $id ) !== MANKAI_PORTAL_SESSION_CPT ) {
			wp_send_json_error( array( 'message' => __( 'Invalid session.', 'mankai-crm' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
		}
		update_post_meta( $id, 'mankai_session_notes', $notes );
	} else {
		wp_send_json_error( array( 'message' => __( 'Invalid type.', 'mankai-crm' ) ) );
	}
	wp_send_json_success( array( 'message' => __( 'Notes saved.', 'mankai-crm' ) ) );
}

add_action( 'wp_ajax_mankai_cal_save_lead_appointment_followup', 'mankai_cal_ajax_save_lead_appointment_followup' );
/**
 * Save optional meeting outcome + reference URL for a lead appointment (calendar panel only).
 */
function mankai_cal_ajax_save_lead_appointment_followup() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$lead_id = absint( wp_unslash( $_POST['lead_id'] ?? 0 ) );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || get_post_type( $lead_id ) !== MANKAI_PORTAL_LEAD_CPT ) {
		wp_send_json_error( array( 'message' => __( 'Invalid appointment.', 'mankai-crm' ) ) );
	}
	if ( ! current_user_can( 'edit_post', $lead_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	$outcome_key = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY' ) ? MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY : 'mankai_appointment_outcome';
	$ref_key     = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY' ) ? MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY : 'mankai_appointment_reference_url';

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$outcome_in = isset( $_POST['appointment_outcome'] ) ? sanitize_textarea_field( wp_unslash( $_POST['appointment_outcome'] ) ) : null;
	$url_in     = isset( $_POST['appointment_reference_url'] ) ? trim( (string) wp_unslash( $_POST['appointment_reference_url'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- URL: only compared with '' here, then esc_url_raw() below before it is stored (sanitize_text_field would strip %xx from valid URLs); the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function

	if ( null !== $outcome_in ) {
		if ( '' === trim( $outcome_in ) ) {
			delete_post_meta( $lead_id, $outcome_key );
		} else {
			update_post_meta( $lead_id, $outcome_key, $outcome_in );
		}
	}
	if ( null !== $url_in ) {
		if ( '' === $url_in ) {
			delete_post_meta( $lead_id, $ref_key );
		} else {
			$clean = esc_url_raw( $url_in );
			if ( ! $clean ) {
				wp_send_json_error( array( 'message' => __( 'Enter a valid URL or leave the field empty.', 'mankai-crm' ) ) );
			}
			update_post_meta( $lead_id, $ref_key, $clean );
		}
	}

	wp_send_json_success(
		array(
			'appointment_outcome'       => function_exists( 'mankai_cal_lead_appointment_outcome_raw' ) ? mankai_cal_lead_appointment_outcome_raw( $lead_id ) : '',
			'appointment_reference_url' => function_exists( 'mankai_cal_lead_appointment_reference_url' ) ? mankai_cal_lead_appointment_reference_url( $lead_id ) : '',
			'message'                   => __( 'Saved.', 'mankai-crm' ),
		)
	);
}

add_action( 'wp_ajax_mankai_cal_reschedule', 'mankai_cal_ajax_reschedule' );
/**
 * Moves a session or lead appointment to a new date and time.
 *
 * @return void
 */
function mankai_cal_ajax_reschedule() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$post_id  = absint( $_POST['post_id'] ?? 0 );
	$new_date = sanitize_text_field( wp_unslash( $_POST['new_date'] ?? '' ) );
	$new_time = sanitize_text_field( wp_unslash( $_POST['new_time'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! $post_id || ! $new_date ) wp_send_json_error( array( 'message' => 'Missing data.' ) );

	$post_type = get_post_type( $post_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		// Refused when the new time collides with another session. Otherwise writes the date (and time) and any add-ons
		// posted with the move, marks the session booked and announces both (sessions/schedule-guard-saves.php).
		$moved = mankai_portal_session_guarded_move( $post_id, $new_date, $new_time, 'calendar' );
		if ( is_wp_error( $moved ) ) {
			wp_send_json_error( mankai_portal_session_slot_error_payload( $moved ) );
		}
	} elseif ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === $post_type ) {
		update_post_meta( $post_id, 'mankai_appointment_date', $new_date );
		if ( $new_time ) {
			update_post_meta( $post_id, 'mankai_appointment_time', $new_time );
		}
		update_post_meta( $post_id, 'mankai_appointment_status', 'rescheduled' );
		do_action( 'mankai_appointment_status_changed', $post_id, 'rescheduled' );
		if ( function_exists( 'mankai_lead_ensure_client_user_for_appointment' ) ) {
			$ensured = mankai_lead_ensure_client_user_for_appointment( $post_id, array( 'send_appointment_email' => true ) );
			if ( is_wp_error( $ensured ) ) {
				wp_send_json_error( array( 'message' => $ensured->get_error_message() ) );
			}
		}
	} else {
		// Audit A6-38: both branches used to be skippable - a bad ID, a wrong
		// post type or a deleted post fell straight through to the success
		// response below, so the UI reported "Appointment updated" having
		// written no meta at all. A no-op must not read as a save.
		wp_send_json_error( array( 'message' => __( 'That appointment could not be found. Refresh the calendar and try again.', 'mankai-crm' ) ) );
	}

	wp_send_json_success( array( 'message' => __( 'Appointment updated.', 'mankai-crm' ) ) );
}
