<?php
/**
 * The day a session type is open: its hours on one date, cut into the start times a booking can take.
 *
 * Read by the booking page's times (quick-slots.php, mankai_cal_compute_quick_slots_session()) and by the server's check of a
 * submitted booking time (portal/booking-slot-validation.php, mankai_bf_slot_time_offered()), so the two cannot disagree
 * about when a type is open. Nothing here reads a booking: sessions and blocked time are taken out of the day by the
 * callers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The hours a session type is open on one date and how they divide into start times: the studio's hours that
 * weekday (the type's own weekly hours or limited dates when the paid availability module is loaded), the length
 * of a slot (the type's, or the minutes a longer session occupies) and the step from one start to the next (a
 * slot and both buffers).
 *
 * Nothing here reads a booking, so this is the day before sessions and blocked time are taken out of it. The
 * booking page's times are cut from it (mankai_cal_compute_quick_slots_session()), and the server refuses a
 * submitted time that is not one of its starts (mankai_bf_slot_time_offered()), so the two cannot disagree.
 *
 * @param string              $date                      Y-m-d.
 * @param array<string,mixed> $st                        Session type as booking reads it.
 * @param int                 $session_duration_override Minutes the session occupies (0 = the type's slot or default length).
 * @param bool                $use_cache                 False reads the studio's days and hours fresh from the database.
 * @return array{start:int,end:int,length:int,buffer_before:int,buffer_after:int,step:int}|null Minutes after midnight, or null when the type is closed that day.
 */
function mankai_cal_quick_session_day_grid( $date, array $st, $session_duration_override = 0, $use_cache = true ) {
	try {
		$d        = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		$day_name = strtolower( $d->format( 'l' ) );
	} catch ( Exception $e ) {
		return null;
	}

	$studio_days = function_exists( 'mankai_cal_get_available_days' ) ? mankai_cal_get_available_days( $use_cache ) : array();
	/**
	 * Filters whether a weekday is one a session type books on. Free: the studio calendar's open days.
	 *
	 * @param bool                 $open     Whether the studio is open on that weekday.
	 * @param string               $day_name Lowercase weekday name.
	 * @param array<string, mixed> $st       Session type as booking reads it.
	 */
	$day_open = apply_filters( 'mankai_cal_quick_session_day_open', ! empty( $studio_days ) && in_array( $day_name, $studio_days, true ), $day_name, $st );
	if ( ! $day_open ) {
		return null;
	}

	$native = mankai_cal_quick_session_native_avail_map( $st, $use_cache );
	if ( empty( $native[ $day_name ] ) ) {
		$native[ $day_name ] = mankai_cal_quick_session_day_fallback_hours( $day_name, $st );
		if ( empty( $native[ $day_name ] ) ) {
			return null;
		}
	}

	/**
	 * Filters the hours a session type books on one date. Free: the weekday's hours.
	 *
	 * @param array<string, string> $day_hours start and end, HH:MM.
	 * @param string                $date      Y-m-d.
	 * @param array<string, mixed>  $st        Session type as booking reads it.
	 */
	$day_hours = apply_filters( 'mankai_cal_quick_session_day_hours', $native[ $day_name ], $date, $st );

	$slot_duration = (int) ( $st['slot_duration'] ?? 0 );
	$default_dur   = (int) ( $st['default_duration'] ?? 60 );
	$slot_mins     = $slot_duration > 0 ? $slot_duration : ( $default_dur > 0 ? $default_dur : 60 );
	$override      = max( 0, absint( $session_duration_override ) );
	if ( $override > 0 ) {
		$slot_mins = min( 24 * 60, max( 1, $override ) );
	}
	$buffer_before = max( 0, (int) ( $st['buffer_before'] ?? 0 ) );
	$buffer_after  = max( 0, (int) ( $st['buffer_after'] ?? 0 ) );

	return array(
		'start'         => mankai_cal_quick_time_to_minutes( $day_hours['start'] ),
		'end'           => mankai_cal_quick_time_to_minutes( $day_hours['end'] ),
		'length'        => $slot_mins,
		'buffer_before' => $buffer_before,
		'buffer_after'  => $buffer_after,
		'step'          => $slot_mins + $buffer_before + $buffer_after,
	);
}

/**
 * The start times of a day's grid, in minutes after midnight: the first when the day opens, then one every
 * step for as long as a slot still ends by closing time.
 *
 * @param array{start:int,end:int,length:int,step:int} $grid From mankai_cal_quick_session_day_grid().
 * @return int[]
 */
function mankai_cal_quick_session_grid_starts( array $grid ) {
	$starts = array();
	for ( $m = $grid['start']; $m + $grid['length'] <= $grid['end']; $m += max( 1, $grid['step'] ) ) {
		$starts[] = $m;
	}
	return $starts;
}
