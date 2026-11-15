<?php
/**
 * Which days of a month still have a free time for a session.
 *
 * The staff pickers (the New session wizard's month, the Reschedule pickers on the session page and in
 * the phone app, the phone's New session sheet) ask this for every month they show, so a day says what
 * it holds before anyone clicks it. Each day is one of three things:
 *
 * - true: mankai_cal_staff_session_slots() (quick-slots.php) lists at least one time on it, the very list
 *   the picker shows for that day, so the month and the day can never disagree;
 * - ask: no time in the studio's hours (closed that day, or every one taken), but the session still
 *   fits somewhere on it, so staff may choose a time themselves (quick-chosen-time.php): gray, and
 *   still pickable;
 * - false: nothing can go there (the day has passed, or sessions and time blocks leave no room): gray,
 *   and not pickable.
 *
 * The calendar is read once for the whole month (the bookings, blocked time, the sessions and blocks the
 * collision rule compares with, the times clients are paying for) and handed back day by day.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The days of a month, and what each can give a session: true, "ask" or false (this file's header).
 *
 * @param string $month              Y-m.
 * @param string $session_type_key   Session type key (may be empty).
 * @param int    $duration           Minutes the session takes with its add-ons (0 = the type's own length).
 * @param int    $exclude_session_id The session being moved: its own time never counts against it.
 * @param int    $exclude_lead_id    The lead a session is being made from.
 * @return array<string,bool|string> Y-m-d => true, "ask" or false. Empty when the month is not one.
 */
function mankai_cal_staff_session_month_days( $month, $session_type_key, $duration = 0, $exclude_session_id = 0, $exclude_lead_id = 0 ) {
	$month = (string) $month;
	if ( ! preg_match( '/^(20\d{2})-(0[1-9]|1[0-2])$/', $month, $m ) ) {
		return array();
	}
	$last  = (int) gmdate( 't', gmmktime( 12, 0, 0, (int) $m[2], 1, (int) $m[1] ) );
	$today = (string) current_time( 'Y-m-d' );
	$read  = mankai_cal_month_read_once( $month . '-01', sprintf( '%s-%02d', $month, $last ), $session_type_key );
	$days  = array();
	try {
		for ( $d = 1; $d <= $last; $d++ ) {
			$date          = sprintf( '%s-%02d', $month, $d );
			$days[ $date ] = array() !== mankai_cal_staff_session_slots( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id, $read['held'] );
			if ( ! $days[ $date ] && $date >= $today && mankai_cal_staff_day_has_room( mankai_cal_staff_session_want( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id ) ) ) {
				$days[ $date ] = 'ask';
			}
		}
	} finally {
		foreach ( $read['memos'] as $hook => $memo ) {
			remove_filter( $hook, $memo, 10 );
		}
	}
	return $days;
}

/**
 * Reads the calendar for a stretch of days once, and hands it back to every read the slot list makes
 * until the returned memos are removed (the caller does, when its days are done).
 *
 * @param string $first_ymd        First day, Y-m-d.
 * @param string $last_ymd         Last day, Y-m-d.
 * @param string $session_type_key Session type key (may be empty).
 * @return array{memos:array<string,callable>,held:array<string,bool>|null} The filters now in place (hook => callback), and the times clients are paying for (null when they cannot be read at once).
 */
function mankai_cal_month_read_once( $first_ymd, $last_ymd, $session_type_key ) {
	$type = sanitize_key( (string) $session_type_key );
	// A day's list compares with the sessions from the day before to two days after (mankai_cal_staff_slots_still_free()).
	$from    = mankai_cal_slot_minute_parts( (int) mankai_cal_slot_day_number( $first_ymd ) * 1440 - 1440 )['date'];
	$to      = mankai_cal_slot_minute_parts( (int) mankai_cal_slot_day_number( $last_ymd ) * 1440 + 2880 )['date'];
	$booked  = mankai_cal_quick_booked_data( $type );
	$blocked = mankai_bf_get_blocked_occupancy();
	$rows    = mankai_cal_slot_occupants( $from, $to );
	$blocks  = mankai_cal_slot_blocks( $from, $to );
	$memos   = array(
		'mankai_cal_pre_quick_booked_data' => static function ( $pre, $key ) use ( $booked, $type ) {
			return $key === $type ? $booked : $pre;
		},
		'mankai_bf_pre_blocked_occupancy'  => static function () use ( $blocked ) {
			return $blocked;
		},
		// Never for a read that asks past the caches (a save under its lock), nor for days outside what was read.
		'mankai_cal_pre_slot_occupants'    => static function ( $pre, $lo, $hi, $fresh ) use ( $rows, $from, $to ) {
			return ( $fresh || $lo < $from || $hi > $to ) ? $pre : $rows;
		},
		'mankai_cal_pre_slot_blocks'       => static function ( $pre, $lo, $hi ) use ( $blocks, $from, $to ) {
			return ( $lo < $from || $hi > $to ) ? $pre : $blocks;
		},
	);
	foreach ( $memos as $hook => $memo ) {
		add_filter( $hook, $memo, 10, 4 );
	}
	return array(
		'memos' => $memos,
		'held'  => function_exists( 'mankai_pi_slot_holds_active_between' ) ? mankai_pi_slot_holds_active_between( $first_ymd, $last_ymd ) : null,
	);
}

add_action( 'wp_ajax_mankai_cal_quick_month', 'mankai_cal_ajax_quick_month' );

/**
 * AJAX: which days of a month have a free time for a session. Staff only, behind the nonce and the
 * permission of the day's own list (mankai_cal_ajax_quick_slots()), and asked with the same words: the
 * type, the length, the session being moved and the lead it comes from.
 *
 * @return void
 */
function mankai_cal_ajax_quick_month() {
	if ( function_exists( 'ob_get_level' ) && ob_get_level() < 50 ) {
		ob_start();
	}
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_cal_quick_month_refuse( __( 'Permission denied.', 'mankai-crm' ), 403 );
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		mankai_cal_quick_month_refuse( __( 'Sessions are not enabled.', 'mankai-crm' ), 400 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$month = sanitize_text_field( wp_unslash( $_POST['month'] ?? '' ) );
	if ( ! preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/', $month ) ) {
		mankai_cal_quick_month_refuse( __( 'Invalid date.', 'mankai-crm' ), 400 );
	}
	mankai_cal_maybe_create_tables();
	$days = mankai_cal_staff_session_month_days(
		$month,
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
		sanitize_key( wp_unslash( $_POST['session_type'] ?? '' ) ),
		absint( wp_unslash( $_POST['session_duration'] ?? 0 ) ),
		absint( wp_unslash( $_POST['exclude_session_id'] ?? 0 ) ),
		absint( wp_unslash( $_POST['pick_lead_id'] ?? 0 ) )
	);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_success(
		array(
			'month' => $month,
			'days'  => $days,
		)
	);
}

/**
 * Ends the month request with a message, dropping anything printed on the way.
 *
 * @param string $message Plain words.
 * @param int    $status  HTTP status.
 * @return void
 */
function mankai_cal_quick_month_refuse( $message, $status ) {
	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_error( array( 'message' => $message ), $status );
}
