<?php
/**
 * A session type's own availability in booking: each function answers one of the booking filters for a type saved
 * with weekly hours or limited dates. A type on the studio calendar is left exactly as the booking code found it.
 *
 * Free on purpose (2026-11-12): what a studio already set keeps working without the Pro plugin, and the safe
 * direction is fewer bookable times, never more. Only choosing and editing the modes is Pro (src/pro/availability/).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a type with limited dates is offered on a date (filter `mankai_bf_date_allowed_by_offering_window`).
 *
 * @param bool                 $allowed Whether the studio calendar offers the date.
 * @param string               $date    Y-m-d.
 * @param array<string, mixed> $st      Session type row as booking reads it.
 * @return bool
 */
function mankai_portal_availability_date_allowed( $allowed, $date, $st ) {
	return mankai_bf_offering_window_allows_date( $date, is_array( $st ) ? $st : array() );
}

/**
 * The weekday => hours map of a type with weekly hours or limited dates (filter
 * `mankai_cal_quick_session_native_avail_map`): its own weekdays at its own start and end times.
 *
 * @param array<string, array{start:string,end:string}> $native The studio calendar's map.
 * @param array<string, mixed>                          $st     Session type row as booking reads it.
 * @return array<string, array{start:string,end:string}>
 */
function mankai_portal_availability_native_avail_map( $native, $st ) {
	$st = is_array( $st ) ? $st : array();
	if ( 'global' === mankai_bf_resolve_availability_source( $st ) ) {
		return $native;
	}
	$days = $st['available_days'] ?? array();
	if ( empty( $days ) || ! is_array( $days ) ) {
		$days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' );
	}
	$c_start = mankai_cal_normalize_time_hhmm( $st['available_start_time'] ?? '09:00', '09:00' );
	$c_end   = mankai_cal_normalize_time_hhmm( $st['available_end_time'] ?? '17:00', '17:00' );
	$map     = array();
	foreach ( $days as $d ) {
		$d = sanitize_key( (string) $d );
		if ( $d ) {
			$map[ $d ] = array(
				'start' => $c_start,
				'end'   => $c_end,
			);
		}
	}
	return $map;
}

/**
 * Whether the staff calendar books a type on a weekday (filter `mankai_cal_quick_session_day_open`). Limited
 * dates skip the weekday check, since the date list is the window; weekly hours use the type's ticked
 * weekdays, or the studio's when none are ticked.
 *
 * @param bool                 $open     Whether the studio is open that weekday.
 * @param string               $day_name Lowercase weekday name.
 * @param array<string, mixed> $st       Session type row as booking reads it.
 * @return bool
 */
function mankai_portal_availability_quick_day_open( $open, $day_name, $st ) {
	$st   = is_array( $st ) ? $st : array();
	$mode = mankai_bf_resolve_availability_source( $st );
	if ( 'global' === $mode ) {
		return $open;
	}
	if ( 'limited' === $mode ) {
		return true;
	}
	if ( ! empty( $st['available_days'] ) && is_array( $st['available_days'] ) ) {
		return in_array( $day_name, $st['available_days'], true );
	}
	$studio_days = function_exists( 'mankai_cal_get_available_days' ) ? mankai_cal_get_available_days() : array();
	return empty( $studio_days ) || in_array( $day_name, $studio_days, true );
}

/**
 * The hours of a limited-dates type on a weekday its day map leaves closed (filter
 * `mankai_cal_quick_session_closed_day_hours`): every offered date has hours, so the type's start and end times
 * stand in.
 *
 * @param array<string, string> $hours    Empty: the day stays closed.
 * @param string                $day_name Lowercase weekday name.
 * @param array<string, mixed>  $st       Session type row as booking reads it.
 * @return array<string, string>
 */
function mankai_portal_availability_closed_day_hours( $hours, $day_name, $st ) {
	$st = is_array( $st ) ? $st : array();
	if ( 'limited' !== mankai_bf_resolve_availability_source( $st ) ) {
		return $hours;
	}
	return array(
		'start' => mankai_cal_normalize_time_hhmm( $st['available_start_time'] ?? '09:00', '09:00' ),
		'end'   => mankai_cal_normalize_time_hhmm( $st['available_end_time'] ?? '17:00', '17:00' ),
	);
}

/**
 * The hours of one date: a limited-dates type's own times for that date, else the weekday's (filter
 * `mankai_cal_quick_session_day_hours`).
 *
 * @param array<string, string> $day_hours Start and end, HH:MM.
 * @param string                $date      Y-m-d.
 * @param array<string, mixed>  $st        Session type row as booking reads it.
 * @return array<string, string>
 */
function mankai_portal_availability_quick_day_hours( $day_hours, $date, $st ) {
	return mankai_bf_offering_hours_for_date( $date, is_array( $st ) ? $st : array(), $day_hours['start'], $day_hours['end'] );
}

/**
 * Why the staff calendar lists no time on a day for a type with its own availability (filter
 * `mankai_cal_staff_day_closed_note`): the type is not offered then, which is not the same as the studio being
 * closed.
 *
 * @param string               $note The studio-closed sentence.
 * @param array<string, mixed> $st   Session type row as booking reads it.
 * @return string
 */
function mankai_portal_availability_closed_note( $note, $st ) {
	if ( 'global' === mankai_bf_resolve_availability_source( is_array( $st ) ? $st : array() ) ) {
		return $note;
	}
	return __( 'This session type is not offered on this day.', 'mankai-crm' );
}

/**
 * Whether a booking is refused for its weekday (filter `mankai_bf_slot_day_rejected`): the same weekday rules the
 * staff calendar uses, so a submitted booking agrees with the slots the picker offered.
 *
 * @param bool                      $reject   Whether the studio calendar is closed that weekday.
 * @param string                    $day_name Lowercase weekday name.
 * @param array<string,mixed>|mixed $st_data  Session type row as booking reads it.
 * @return bool
 */
function mankai_portal_availability_slot_day_rejected( $reject, $day_name, $st_data ) {
	$st   = is_array( $st_data ) ? $st_data : array();
	$mode = mankai_bf_resolve_availability_source( $st );
	if ( 'global' === $mode ) {
		return $reject;
	}
	// Limited dates skip the weekday: the date list is the window.
	if ( 'limited' === $mode ) {
		return false;
	}
	if ( ! empty( $st['available_days'] ) && is_array( $st['available_days'] ) ) {
		return ! in_array( $day_name, $st['available_days'], true );
	}
	if ( function_exists( 'mankai_cal_get_available_days' ) ) {
		$avail_cal = mankai_cal_get_available_days( false );
		return ! empty( $avail_cal ) && ! in_array( $day_name, $avail_cal, true );
	}
	return false;
}

/**
 * Adds the picker's availability script to the booking form's scripts (filter `mankai_bf_script_dependencies`).
 * assets/booking-availability.js defines window.cpBfAvailability before the booking form reads it.
 *
 * @param string[] $deps Script handles.
 * @return string[]
 */
function mankai_portal_availability_booking_script( $deps ) {
	$rel = 'assets/js/booking-availability.js';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0.0';
	if ( defined( 'MANKAI_PORTAL_DIR' ) && is_readable( trailingslashit( (string) MANKAI_PORTAL_DIR ) . $rel ) ) {
		$ver .= '.' . (string) filemtime( trailingslashit( (string) MANKAI_PORTAL_DIR ) . $rel );
	}
	wp_register_script( 'mankai-bf-availability', trailingslashit( (string) MANKAI_PORTAL_URL ) . $rel, array(), $ver, true );
	$deps[] = 'mankai-bf-availability';
	return $deps;
}

add_filter( 'mankai_bf_date_allowed_by_offering_window', 'mankai_portal_availability_date_allowed', 10, 3 );
add_filter( 'mankai_bf_slot_day_rejected', 'mankai_portal_availability_slot_day_rejected', 10, 3 );
add_filter( 'mankai_cal_quick_session_native_avail_map', 'mankai_portal_availability_native_avail_map', 10, 2 );
add_filter( 'mankai_cal_quick_session_day_open', 'mankai_portal_availability_quick_day_open', 10, 3 );
add_filter( 'mankai_cal_quick_session_closed_day_hours', 'mankai_portal_availability_closed_day_hours', 10, 3 );
add_filter( 'mankai_cal_quick_session_day_hours', 'mankai_portal_availability_quick_day_hours', 10, 3 );
add_filter( 'mankai_cal_staff_day_closed_note', 'mankai_portal_availability_closed_note', 10, 2 );
add_filter( 'mankai_bf_script_dependencies', 'mankai_portal_availability_booking_script' );
