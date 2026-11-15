<?php
/**
 * A time staff choose themselves, outside the studio's hours.
 *
 * The staff pickers list the times inside the studio's hours that are free
 * (quick-slots.php). A photographer also works when the studio is "closed" for
 * booking: a wedding on a Sunday, an evening after hours. So under its list
 * every picker offers "Choose a time anyway" with a start-time field
 * (assets/js/session-slot-check.js). Only another session or a time block
 * stops such a time; the weekly hours, the notice days, a type's own dates
 * and its sessions-a-day limit do not.
 *
 * Here: what a day says when it lists no times, each reason in its own words
 * (mankai_cal_staff_day_note()), and whether a time can still be chosen on it
 * (mankai_cal_staff_day_answer()); whether a day has room for the
 * session at all, which the month answer grays days by
 * (mankai_cal_staff_day_has_room()); and the check of a typed time (admin-ajax
 * mankai_cal_quick_time), which answers with the save's own refusal when a
 * session or a block is in the way.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a day has any start time a session could take: one that collides with no booking and no
 * time block, whatever the studio's hours are.
 *
 * Each booking and each block rules out a stretch of start times (the collision rule of
 * slot-conflicts.php, turned around); the day has room when those stretches leave a minute of it open.
 *
 * @param array<string,mixed> $want mankai_cal_staff_session_want(): date, duration, buffers, what to ignore.
 * @return bool
 */
function mankai_cal_staff_day_has_room( array $want ) {
	$day = mankai_cal_slot_day_number( (string) ( $want['date'] ?? '' ) );
	if ( null === $day ) {
		return false;
	}
	$from   = mankai_cal_slot_minute_parts( $day * 1440 - 1440 )['date'];
	$to     = mankai_cal_slot_minute_parts( $day * 1440 + 2880 )['date'];
	$length = max( 1, (int) ( $want['duration'] ?? 0 ) );
	$before = max( 0, (int) ( $want['buffer_before'] ?? 0 ) );
	$after  = max( 0, (int) ( $want['buffer_after'] ?? 0 ) );
	$closed = array();
	foreach ( mankai_cal_slot_occupants( $from, $to ) as $row ) {
		if ( ! mankai_cal_slot_row_is_skipped( $row, $want ) ) {
			$closed[] = array(
				(int) $row['start'] - max( (int) $row['buffer_before'], $before ) - $length - $after + 1,
				(int) $row['end'] + max( (int) $row['buffer_after'], $after ) + $before - 1,
			);
		}
	}
	foreach ( mankai_cal_slot_blocks( $from, $to ) as $row ) {
		$closed[] = array( (int) $row['start'] - $length - $after + 1, (int) $row['end'] + $before - 1 );
	}
	sort( $closed );
	$at = $day * 1440;
	foreach ( $closed as $stretch ) {
		if ( $stretch[0] > $at ) {
			break;
		}
		$at = max( $at, $stretch[1] + 1 );
	}
	return $at < ( $day + 1 ) * 1440;
}

/**
 * Whether the studio's hours list any time for this session on a day when nothing is booked or
 * blocked: false on a day it is closed, inside the notice days, or outside the type's own dates.
 *
 * @param string $date             Y-m-d.
 * @param string $session_type_key Session type key (may be empty).
 * @param int    $duration         Minutes the session takes (0 = the type's own length).
 * @return bool
 */
function mankai_cal_staff_day_is_open( $date, $session_type_key, $duration = 0 ) {
	$nothing = array(
		'mankai_cal_pre_quick_booked_data' => static function () {
			return array(
				'dates' => array(),
				'slots' => array(),
			);
		},
		'mankai_bf_pre_blocked_occupancy'  => static function () {
			return array(
				'dates'     => array(),
				'intervals' => array(),
			);
		},
	);
	foreach ( $nothing as $hook => $empty ) {
		add_filter( $hook, $empty, 99 );
	}
	try {
		return array() !== mankai_cal_compute_quick_slots_session( $date, $session_type_key, $duration );
	} finally {
		foreach ( $nothing as $hook => $empty ) {
			remove_filter( $hook, $empty, 99 );
		}
	}
}

/**
 * What a day's list of times comes with: why it is empty, in words, and whether staff may still
 * choose a time on that day themselves.
 *
 * @param string $date               Y-m-d.
 * @param string $session_type_key   Session type key (may be empty).
 * @param int    $duration           Minutes the session takes (0 = the type's own length).
 * @param int    $exclude_session_id The session being moved.
 * @param int    $exclude_lead_id    The lead a session is being made from.
 * @param bool   $has_times          Whether the list has any time.
 * @return array{anyway:bool,closed:bool,note:string}
 */
function mankai_cal_staff_day_answer( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id, $has_times ) {
	$room = $date >= (string) current_time( 'Y-m-d' ) && mankai_cal_staff_day_has_room( mankai_cal_staff_session_want( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id ) );
	$open = $has_times || mankai_cal_staff_day_is_open( $date, $session_type_key, $duration );
	$note = '';
	if ( ! $has_times ) {
		$note = $room ? mankai_cal_staff_day_note( $date, $session_type_key, $exclude_session_id, $open ) : __( 'Nothing is free on this day.', 'mankai-crm' );
	}
	return array(
		'anyway' => $room,
		'closed' => ! $open,
		'note'   => $note,
	);
}

/**
 * Why a day that still has room lists no times, in words for the picker.
 *
 * The hours are not the only thing that empties a list: the session's type may ask clients for
 * notice, may be offered on other days only, or may already have all the sessions it allows in a
 * day. Each is said as what it is, so "closed" is only said of a day the studio is closed. None of
 * them stops a time staff choose themselves.
 *
 * @param string $date               Y-m-d.
 * @param string $session_type_key   Session type key (may be empty).
 * @param int    $exclude_session_id The session being moved.
 * @param bool   $open               Whether the hours list a time on that day when nothing is booked.
 * @return string
 */
function mankai_cal_staff_day_note( $date, $session_type_key, $exclude_session_id, $open ) {
	$st = mankai_cal_quick_session_type_booking_settings( $session_type_key );
	if ( ! $open ) {
		return mankai_cal_staff_day_closed_note( (string) $date, $st );
	}
	$limit  = (int) ( $st['max_bookings_per_day'] ?? 0 );
	$booked = $limit > 0 ? mankai_cal_quick_booked_data( $session_type_key ) : null;
	$dates  = is_array( $booked ) ? mankai_cal_booked_data_excluding_session( $booked, $exclude_session_id )['dates'] : array();
	if ( $limit > 0 && count( array_keys( $dates, (string) $date, true ) ) >= $limit ) {
		/* translators: %d: how many sessions of this type a day may hold. */
		return sprintf( _n( 'This day already has the %d session this session type allows in a day.', 'This day already has the %d sessions this session type allows in a day.', $limit, 'mankai-crm' ), $limit );
	}
	return __( 'Every time in the studio\'s hours is taken on this day.', 'mankai-crm' );
}

/**
 * Why the hours list no time for a session on a day even with nothing booked there
 * (mankai_cal_compute_quick_slots_session() stops for each of these): the studio is closed that day or
 * the session's type is not offered on it, which is said first because it stays true; else the day
 * is inside the type's notice days; else the hours are shorter than the session.
 *
 * @param string              $date Y-m-d.
 * @param array<string,mixed> $st   The session type as booking reads it (mankai_cal_quick_session_type_booking_settings()).
 * @return string
 */
function mankai_cal_staff_day_closed_note( $date, array $st ) {
	$offered = ! function_exists( 'mankai_bf_date_allowed_by_offering_window' ) || mankai_bf_date_allowed_by_offering_window( $date, $st );
	$weekday = strtolower( gmdate( 'l', (int) strtotime( $date . ' 12:00:00 UTC' ) ) );
	// A type with its own dates has hours on each of them; any other has the hours of its weekday.
	$hours = ! empty( mankai_cal_quick_session_day_fallback_hours( $weekday, $st ) ) || ! empty( mankai_cal_quick_session_native_avail_map( $st )[ $weekday ] );
	if ( ! $offered || ! $hours ) {
		/**
		 * Filters the sentence for a day the type is not booked on. Free: the studio calendar is why.
		 *
		 * @param string               $note The sentence.
		 * @param array<string, mixed> $st   Session type as booking reads it.
		 */
		return (string) apply_filters( 'mankai_cal_staff_day_closed_note', __( 'The studio is closed for booking on this day.', 'mankai-crm' ), $st );
	}
	$notice = max( 0, (int) ( $st['booking_notice_days'] ?? 0 ) );
	if ( $notice > 0 && (int) mankai_cal_slot_day_number( $date ) < (int) mankai_cal_slot_day_number( (string) current_time( 'Y-m-d' ) ) + $notice ) {
		/* translators: %d: days of notice the session type asks clients for. */
		return sprintf( _n( 'This session type asks clients for %d day of notice, so no times are listed for this day.', 'This session type asks clients for %d days of notice, so no times are listed for this day.', $notice, 'mankai-crm' ), $notice );
	}
	return __( 'This session is longer than the booking hours of this day.', 'mankai-crm' );
}

/**
 * A start time staff typed in, checked the way the save checks it: free unless another session or a
 * time block is in the way (or a client is paying for exactly that time right now).
 *
 * @param string $date               Y-m-d.
 * @param string $time               HH:MM.
 * @param string $session_type_key   Session type key (may be empty).
 * @param int    $duration           Minutes the session takes (0 = the type's own length).
 * @param int    $exclude_session_id The session being moved (0 for a new one).
 * @param int    $exclude_lead_id    The lead a session is being made from.
 * @return array{value:string,label:string}|WP_Error The time as a picker lists one, or the save's refusal.
 */
function mankai_cal_staff_chosen_time( $date, $time, $session_type_key, $duration = 0, $exclude_session_id = 0, $exclude_lead_id = 0 ) {
	$want  = mankai_cal_staff_session_want( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id );
	$start = mankai_cal_quick_time_to_minutes( $time );
	$time  = sprintf( '%02d:%02d', intdiv( $start, 60 ), $start % 60 );
	if ( $date < (string) current_time( 'Y-m-d' ) ) {
		return new WP_Error( 'past_date', __( 'Choose today or a future date.', 'mankai-crm' ) );
	}
	$taken = mankai_portal_session_slot_conflict(
		array(
			'session_id'     => absint( $exclude_session_id ),
			'date'           => (string) $date,
			'time'           => $time,
			'duration'       => (int) $want['duration'],
			'type_key'       => sanitize_key( (string) $session_type_key ),
			'status'         => 'booked',
			'lead_id'        => absint( $exclude_lead_id ),
			'client_user_id' => 0,
		),
		array( 'reason' => absint( $exclude_session_id ) > 0 ? 'move' : 'new' )
	);
	if ( null !== $taken ) {
		return $taken;
	}
	if ( mankai_cal_staff_slot_is_held( $date, $time ) ) {
		return new WP_Error( 'cp_pi_slot_held', __( 'This time slot is currently being booked by someone else. Please choose a different time or try again in a few minutes.', 'mankai-crm' ) );
	}
	$end = $start + (int) $want['duration'];
	return array(
		'value' => $time,
		'label' => mankai_cal_quick_format_ampm_range( intdiv( $start, 60 ), $start % 60, intdiv( $end, 60 ) % 24, $end % 60 ),
	);
}

/**
 * The words of "Choose a time anyway", for the script that draws it (window.mankaiSlotCheckData.i18n.anyway).
 *
 * @return array<string,string>
 */
function mankai_cal_chosen_time_words() {
	return array(
		'open'     => __( 'Choose a time anyway', 'mankai-crm' ),
		'label'    => __( 'Start time', 'mankai-crm' ),
		'use'      => __( 'Use this time', 'mankai-crm' ),
		'checking' => __( 'Checking…', 'mankai-crm' ),
		'missing'  => __( 'Enter a start time.', 'mankai-crm' ),
		'failed'   => __( 'Could not check that time. Try again.', 'mankai-crm' ),
		'hint'     => __( 'Only another session or blocked time stops it.', 'mankai-crm' ),
	);
}

add_action( 'wp_ajax_mankai_cal_quick_time', 'mankai_cal_ajax_quick_time' );

/**
 * AJAX: check a start time staff typed in. Staff only, behind the nonce and the permission of the
 * day's own list (mankai_cal_ajax_quick_slots()). Success carries the time as a picker lists one; a
 * session or a time block in the way comes back as the save's own refusal
 * (mankai_portal_session_slot_error_payload()). Nothing is written.
 *
 * @return void
 */
function mankai_cal_ajax_quick_time() {
	mankai_cal_ajax_require_nonce_json();
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$date = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
	$time = sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) );
	if ( null === mankai_cal_slot_day_number( $date ) || ! preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $time ) ) {
		wp_send_json_error( array( 'message' => __( 'Enter a start time.', 'mankai-crm' ) ), 400 );
	}
	mankai_cal_maybe_create_tables();
	$picked = mankai_cal_staff_chosen_time(
		$date,
		$time,
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
		sanitize_key( wp_unslash( $_POST['session_type'] ?? '' ) ),
		absint( wp_unslash( $_POST['session_duration'] ?? 0 ) ),
		absint( wp_unslash( $_POST['exclude_session_id'] ?? 0 ) ),
		absint( wp_unslash( $_POST['pick_lead_id'] ?? 0 ) )
	);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( is_wp_error( $picked ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $picked ) );
	}
	wp_send_json_success( $picked );
}
