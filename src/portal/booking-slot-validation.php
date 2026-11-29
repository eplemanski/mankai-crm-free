<?php
/**
 * The checks behind the public booking slot check, split out of mankai_bf_validate_booking_slot() (booking-form.php):
 * the date window, the weekday, the notice period, blocked days, the daily limit, the hours the day is open, and
 * the time conflicts.
 *
 * Each check returns its result and the caller returns at the first failure, so the order of the checks (and of
 * the calendar reads behind them) is the order mankai_bf_validate_booking_slot() calls them in.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks that a booking date is not past, not beyond the booking horizon, and not an hour that already passed.
 *
 * @param string $sel_ymd Civil date, Y-m-d.
 * @param string $time    H:i or empty.
 * @return WP_Error|null The error for the first rule the date breaks, or null when it passes.
 */
function mankai_bf_slot_date_window_error( $sel_ymd, $time ) {
	$wp_today = wp_date( 'Y-m-d' );
	if ( strcmp( $sel_ymd, $wp_today ) < 0 ) {
		return new WP_Error( 'invalid_date', __( 'The selected date is in the past.', 'mankai-crm' ) );
	}
	// Availability data (sessions, blocked time) only reaches the booking horizon,
	// so dates past it cannot be checked for conflicts and are not bookable online.
	$bf_horizon = mankai_bf_booking_horizon_ymd();
	if ( ! empty( $bf_horizon[1] ) && strcmp( $sel_ymd, (string) $bf_horizon[1] ) > 0 ) {
		return new WP_Error( 'beyond_horizon', __( 'That date is too far ahead to book online. Please choose an earlier date or contact the studio.', 'mankai-crm' ) );
	}
	// Same-day bookings: a start time that has already passed (studio time) is gone.
	if ( $sel_ymd === $wp_today && preg_match( '/^(\d{1,2}):(\d{2})$/', (string) $time, $bf_tm ) ) {
		$bf_now_minutes = (int) wp_date( 'G' ) * 60 + (int) wp_date( 'i' );
		if ( (int) $bf_tm[1] * 60 + (int) $bf_tm[2] <= $bf_now_minutes ) {
			return new WP_Error( 'time_passed', __( 'That time has already passed today. Please choose a later time.', 'mankai-crm' ) );
		}
	}
	return null;
}

/**
 * Returns the lowercase weekday name of a booking date in the studio's time zone.
 *
 * @param string $sel_ymd Civil date, Y-m-d.
 * @return string Weekday name such as "monday".
 */
function mankai_bf_slot_weekday_name( $sel_ymd ) {
	$day_name = strtolower( (string) date( 'l', strtotime( $sel_ymd . ' 12:00:00' ) ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- moved unchanged: the fallback weekday, overwritten below by the studio-time weekday.
	if ( class_exists( 'DateTimeImmutable' ) && function_exists( 'wp_timezone' ) ) {
		try {
			$d        = new DateTimeImmutable( $sel_ymd . ' 12:00:00', wp_timezone() );
			$day_name = strtolower( $d->format( 'l' ) );
			// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- moved unchanged: a failed parse keeps the fallback weekday.
		} catch ( Exception $e ) {
			// Keep strtotime-based weekday.
		}
	}
	return $day_name;
}

/**
 * Checks whether the session type is closed on a weekday.
 *
 * A session type follows the studio's open days. The availability add-on can give a type its own weekdays
 * or dates instead (filter `mankai_bf_slot_day_rejected`).
 *
 * @param string                    $day_name Lowercase weekday name.
 * @param array<string,mixed>|mixed $st_data  Session type row.
 * @return bool True when the weekday is not bookable.
 */
function mankai_bf_slot_day_rejected( $day_name, $st_data ) {
	$day_reject = false;
	if ( function_exists( 'mankai_cal_get_available_days' ) ) {
		$avail_cal = mankai_cal_get_available_days( false );
		if ( ! empty( $avail_cal ) && ! in_array( $day_name, $avail_cal, true ) ) {
			$day_reject = true;
		}
	}
	/**
	 * Filters whether a weekday is closed for a session type.
	 *
	 * @param bool                      $reject   True when the studio calendar is closed that weekday.
	 * @param string                    $day_name Lowercase weekday name.
	 * @param array<string,mixed>|mixed $st_data Session type row as booking reads it.
	 */
	return (bool) apply_filters( 'mankai_bf_slot_day_rejected', $day_reject, $day_name, $st_data );
}

/**
 * Checks a booking date against the session type's advance notice.
 *
 * @param string                    $sel_ymd Civil date, Y-m-d.
 * @param array<string,mixed>|mixed $st_data Session type row.
 * @return WP_Error|null The `too_soon` error, or null when the notice is met or not required.
 */
function mankai_bf_slot_notice_error( $sel_ymd, $st_data ) {
	$notice_days = (int) ( $st_data['booking_notice_days'] ?? 0 );
	if ( $notice_days > 0 ) {
		$earliest_ymd = '';
		if ( function_exists( 'wp_timezone' ) && class_exists( 'DateTimeImmutable' ) ) {
			try {
				$earliest_ymd = ( new DateTimeImmutable( 'today', wp_timezone() ) )
					->modify( '+' . $notice_days . ' days' )
					->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				$earliest_ymd = '';
			}
		}
		if ( '' === $earliest_ymd ) {
			$earliest_ymd = mankai_portal_local_ymd_plus_days( $notice_days );
		}
		if ( strcmp( $sel_ymd, $earliest_ymd ) < 0 ) {
			return new WP_Error( 'too_soon', sprintf( /* translators: %d: number of days of advance notice required. */ _n( 'Bookings require at least %d day advance notice.', 'Bookings require at least %d days advance notice.', $notice_days, 'mankai-crm' ), $notice_days ) );
		}
	}
	return null;
}

/**
 * Returns the blocked days and timed stretches the booking calendar knows about.
 *
 * @return array{dates:string[],intervals:array<int,array<string,mixed>>} Blocked occupancy.
 */
function mankai_bf_slot_blocked_occupancy() {
	return mankai_bf_get_blocked_occupancy();
}

/**
 * Checks whether a day already holds the session type's daily booking limit.
 *
 * @param string $sel_ymd          Civil date, Y-m-d.
 * @param string $session_type_key Session type key.
 * @param int    $max_per_day      The daily limit, above zero.
 * @return bool True when no more bookings fit on the day.
 */
function mankai_bf_slot_day_is_full( $sel_ymd, $session_type_key, $max_per_day ) {
	return mankai_cal_quick_session_day_is_full( $sel_ymd, (array) mankai_bf_get_booked_dates( $session_type_key ), $max_per_day );
}

/**
 * Checks a start time against blocked time and against every other booking on the calendar.
 *
 * @param string                    $sel_ymd                   Civil date, Y-m-d.
 * @param string                    $time                      H:i, not empty.
 * @param array<string,mixed>|mixed $st_data                   Session type row.
 * @param int                       $session_duration_override Occupancy minutes, or 0 for the type's length.
 * @param array<string,mixed>       $blocked_occ               Blocked occupancy from mankai_bf_slot_blocked_occupancy().
 * @return true|WP_Error True when the time is free, otherwise the `slot_blocked` or `slot_taken` error.
 */
function mankai_bf_slot_time_conflict( $sel_ymd, $time, $st_data, $session_duration_override, array $blocked_occ ) {
	$duration      = (int) ( $st_data['default_duration'] ?? 60 );
	$slot_duration = (int) ( $st_data['slot_duration'] ?? 0 );
	$dur           = $slot_duration > 0 ? $slot_duration : $duration;
	if ( (int) $session_duration_override > 0 ) {
		$dur = (int) $session_duration_override;
	}
	$bb        = (int) ( $st_data['buffer_before'] ?? 0 );
	$ba        = (int) ( $st_data['buffer_after'] ?? 0 );
	$tp        = explode( ':', $time );
	$new_start = (int) $tp[0] * 60 + (int) ( $tp[1] ?? 0 );

	$blocked_ivs = isset( $blocked_occ['intervals'] ) && is_array( $blocked_occ['intervals'] ) ? $blocked_occ['intervals'] : array();
	foreach ( $blocked_ivs as $iv ) {
		if ( ! is_array( $iv ) || ( $iv['date'] ?? '' ) !== $sel_ymd ) {
			continue;
		}
		$iv_start = (int) ( $iv['start'] ?? 0 );
		$iv_end   = (int) ( $iv['end'] ?? 0 );
		if ( mankai_bf_slot_overlaps_busy( $new_start, $dur, $bb, $ba, $iv_start, $iv_end ) ) {
			return new WP_Error( 'slot_blocked', __( 'The selected time overlaps blocked time.', 'mankai-crm' ) );
		}
	}

	// The one rule every save applies (calendar/slot-conflicts.php), read from the calendar as it is now: this
	// type's buffers on both sides of every other booking, and that booking's own buffers when they are wider.
	$bf_slot = array(
		'date'          => $sel_ymd,
		'time'          => $time,
		'duration'      => max( 1, $dur ),
		'buffer_before' => max( 0, $bb ),
		'buffer_after'  => max( 0, $ba ),
	);
	if ( mankai_cal_slot_collisions( $bf_slot, true ) ) {
		return new WP_Error( 'slot_taken', __( 'The selected time slot is already booked. Please choose a different time.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Checks a start time against the hours the booking page offers on that date.
 *
 * The page lists a session type's times from its hours that day: the studio's open hours (the type's own weekly
 * hours or limited dates when the availability add-on is loaded), cut into slots of the type's length with
 * its buffers between them. Only those starts are bookable, so a request that was not made from the page cannot
 * book 3 AM, the minutes before closing that do not fit a whole slot, or a start between two slots. The grid is
 * the one the page's times are cut from (mankai_cal_quick_session_day_grid()); sessions and blocked time are checked
 * apart from it (mankai_bf_slot_time_conflict()), read fresh under the date lock. The studio's days and hours are read
 * fresh too, so a change staff just saved applies at once.
 *
 * @param string                    $sel_ymd                   Civil date, Y-m-d.
 * @param string                    $time                      H:i, not empty.
 * @param array<string,mixed>|mixed $st_data                   Session type row as booking reads it.
 * @param int                       $session_duration_override Occupancy minutes, or 0 for the type's length.
 * @return true|WP_Error True when the time is one of the day's starts, otherwise the `slot_unavailable` error.
 */
function mankai_bf_slot_time_offered( $sel_ymd, $time, $st_data, $session_duration_override ) {
	$grid = mankai_cal_quick_session_day_grid( $sel_ymd, is_array( $st_data ) ? $st_data : array(), $session_duration_override, false );
	if ( null !== $grid && preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $time ), $tm )
		&& in_array( (int) $tm[1] * 60 + (int) $tm[2], mankai_cal_quick_session_grid_starts( $grid ), true ) ) {
		return true;
	}
	return new WP_Error( 'slot_unavailable', __( 'That time is not available. Please choose a different time.', 'mankai-crm' ) );
}

/**
 * Why a session booking's date and time cannot be booked as sent, checked before anything is locked or charged.
 *
 * The booking app always sends a calendar day (Y-m-d) and a start time (H:i) it offered, so a request without
 * them, or with something else in them, was not made by the app and is refused with a plain message.
 *
 * @param string $date Posted date.
 * @param string $time Posted start time.
 * @return string The message for the client, or '' when both are well formed.
 */
function mankai_bf_slot_request_error( $date, $time ) {
	$date = (string) $date;
	$time = (string) $time;
	if ( '' === $date || '' === $time ) {
		return __( 'Please choose a date and time for your session.', 'mankai-crm' );
	}
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d ) || ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
		return __( 'That date is not a day on the calendar. Please choose a date from the calendar.', 'mankai-crm' );
	}
	if ( ! preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $time ) ) {
		return __( 'That time is not one of the times offered. Please choose a time from the list.', 'mankai-crm' );
	}
	return '';
}

/**
 * Checks a start time: it is one the booking page offers that day, and it collides with nothing.
 *
 * @param string                    $sel_ymd                   Civil date, Y-m-d.
 * @param string                    $time                      H:i, not empty.
 * @param array<string,mixed>|mixed $st_data                   Session type row as booking reads it.
 * @param int                       $session_duration_override Occupancy minutes, or 0 for the type's length.
 * @param array<string,mixed>       $blocked_occ               Blocked occupancy from mankai_bf_slot_blocked_occupancy().
 * @return true|WP_Error True when the time can be booked, otherwise the first error: `slot_unavailable`, `slot_blocked` or `slot_taken`.
 */
function mankai_bf_slot_time_check( $sel_ymd, $time, $st_data, $session_duration_override, array $blocked_occ ) {
	$offered = mankai_bf_slot_time_offered( $sel_ymd, $time, $st_data, $session_duration_override );
	if ( is_wp_error( $offered ) ) {
		return $offered;
	}
	return mankai_bf_slot_time_conflict( $sel_ymd, $time, $st_data, $session_duration_override, $blocked_occ );
}
