<?php
/**
 * Guided chat data layer: which days and times are open.
 *
 * No availability rule lives here. A day is open for a session type when the staff pickers' time list for that type
 * has a time (mankai_cal_staff_session_slots(): the booking page's hours, notice days, blocked time, daily limit,
 * buffers and the no-overlap rule, minus times clients are paying for right now) and the booking page's own check
 * (mankai_bf_validate_booking_slot()) accepts that time. A visitor is only ever told open or not open, never who
 * booked a day or why it is closed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Seconds a month of open days is remembered (short: a held or booked day must not look open for long). */
if ( ! defined( 'MANKAI_GCHAT_MONTH_CACHE' ) ) {
	define( 'MANKAI_GCHAT_MONTH_CACHE', 45 );
}

/** Most times listed for one day: every start of a whole day at the smallest step the booking page uses (15 minutes). */
if ( ! defined( 'MANKAI_GCHAT_MAX_TIMES' ) ) {
	define( 'MANKAI_GCHAT_MAX_TIMES', 96 );
}

/**
 * The days a visitor can ask about: today to the end of the public booking window.
 *
 * @return array{0:string,1:string} First and last Y-m-d, or empty strings when the window is unknown.
 */
function mankai_gchat_window() {
	mankai_gchat_load_booking_engine();
	$window = function_exists( 'mankai_bf_booking_horizon_ymd' ) ? mankai_bf_booking_horizon_ymd() : array( '', '' );
	return array( (string) ( $window[0] ?? '' ), (string) ( $window[1] ?? '' ) );
}

/**
 * Whether a string is a real date inside the booking window.
 *
 * @param string $ymd Y-m-d.
 * @return bool
 */
function mankai_gchat_date_in_window( $ymd ) {
	$ymd = (string) $ymd;
	if ( null === mankai_gchat_date_timestamp( $ymd ) ) {
		return false;
	}
	list( $first, $last ) = mankai_gchat_window();
	return '' !== $first && '' !== $last && strcmp( $ymd, $first ) >= 0 && strcmp( $ymd, $last ) <= 0;
}

/**
 * Whether a string is a month (Y-m) that has any day inside the booking window.
 *
 * @param string $month Y-m.
 * @return bool
 */
function mankai_gchat_month_in_window( $month ) {
	if ( ! preg_match( '/^(20\d{2})-(0[1-9]|1[0-2])$/', (string) $month ) ) {
		return false;
	}
	list( $first, $last ) = mankai_gchat_window();
	return '' !== $first && '' !== $last && strcmp( $month, substr( $first, 0, 7 ) ) >= 0 && strcmp( $month, substr( $last, 0, 7 ) ) <= 0;
}

/**
 * The times a session type has on a day, as the booking page would accept them.
 *
 * @param string $ymd      Y-m-d.
 * @param string $type_key Session type key.
 * @param bool   $strict   True runs the booking page's own check on each time (the list a visitor picks from); false only asks for the first free time (cheaper, for "does it fit").
 * @return array<int,array{value:string,label:string}>
 */
function mankai_gchat_type_day_slots( $ymd, $type_key, $strict = true ) {
	$st = mankai_gchat_bookable_type( $type_key );
	if ( null === $st || ! mankai_gchat_date_in_window( $ymd ) || ! function_exists( 'mankai_cal_staff_session_slots' ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) mankai_cal_staff_session_slots( $ymd, $st['key'] ) as $slot ) {
		$value = (string) ( $slot['value'] ?? '' );
		if ( '' === $value || mankai_gchat_slot_refused( $ymd, $value, $st, $strict ) ) {
			continue;
		}
		$out[] = array(
			'value' => $value,
			'label' => mankai_gchat_time_label( $value ),
		);
		if ( ! $strict || count( $out ) >= MANKAI_GCHAT_MAX_TIMES ) {
			break;
		}
	}
	return $out;
}

/**
 * Whether the booking page would refuse a time on a day.
 *
 * @param string              $ymd    Y-m-d.
 * @param string              $value  H:i.
 * @param array<string,mixed> $st     Session type row.
 * @param bool                $strict Run the full booking check, not only the clock check.
 * @return bool
 */
function mankai_gchat_slot_refused( $ymd, $value, array $st, $strict ) {
	// A start that already passed today, or a day outside the window.
	if ( function_exists( 'mankai_bf_slot_date_window_error' ) && mankai_bf_slot_date_window_error( $ymd, $value ) ) {
		return true;
	}
	if ( ! $strict || ! function_exists( 'mankai_bf_validate_booking_slot' ) ) {
		return false;
	}
	return true !== mankai_bf_validate_booking_slot( $ymd, $value, (string) $st['key'], $st );
}

/**
 * The session types that have a time on a day, and the times of the one asked about.
 *
 * @param string $ymd      Y-m-d.
 * @param string $type_key Session type key, or empty to ask about every bookable type.
 * @return array{open:bool,type:string,types:array<int,array{key:string,label:string}>,times:array<int,array{value:string,label:string}>}
 */
function mankai_gchat_day( $ymd, $type_key = '' ) {
	$type_key = sanitize_key( (string) $type_key );
	if ( '' !== $type_key ) {
		$times = mankai_gchat_type_day_slots( $ymd, $type_key );
		return array(
			'open'  => array() !== $times,
			'type'  => $type_key,
			'types' => array(),
			'times' => $times,
		);
	}
	$fits = array();
	foreach ( mankai_gchat_bookable_types() as $st ) {
		if ( array() !== mankai_gchat_type_day_slots( $ymd, $st['key'], false ) ) {
			$fits[] = array(
				'key'   => (string) $st['key'],
				'label' => sanitize_text_field( mankai_gchat_type_name( $st ) ),
			);
		}
	}
	return array(
		'open'  => array() !== $fits,
		'type'  => '',
		'types' => $fits,
		'times' => array(),
	);
}

/**
 * The open days of a month for a session type (or any bookable type), remembered for a short time.
 *
 * @param string $month    Y-m, inside the booking window.
 * @param string $type_key Session type key, or empty for any bookable type.
 * @return string[] Y-m-d, sorted.
 */
function mankai_gchat_open_days( $month, $type_key = '' ) {
	$type_key = sanitize_key( (string) $type_key );
	if ( ! mankai_gchat_month_in_window( $month ) || ! function_exists( 'mankai_cal_staff_session_month_days' ) ) {
		return array();
	}
	$cache_key = 'mankai_gchat_m_' . md5( $month . '|' . $type_key . '|' . mankai_gchat_today() );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$keys = '' !== $type_key ? array( $type_key ) : array_column( mankai_gchat_bookable_types(), 'key' );
	$open = array();
	foreach ( $keys as $key ) {
		if ( null === mankai_gchat_bookable_type( $key ) ) {
			continue;
		}
		foreach ( (array) mankai_cal_staff_session_month_days( $month, $key ) as $ymd => $state ) {
			if ( true !== $state || ! mankai_gchat_date_in_window( (string) $ymd ) ) {
				continue;
			}
			// Today's staff list still names the hours that have passed, which the booking page refuses.
			if ( mankai_gchat_today() === (string) $ymd && array() === mankai_gchat_type_day_slots( (string) $ymd, $key, false ) ) {
				continue;
			}
			$open[ (string) $ymd ] = true;
		}
	}
	$days = array_keys( $open );
	sort( $days );
	set_transient( $cache_key, $days, MANKAI_GCHAT_MONTH_CACHE );
	return $days;
}

/**
 * The open days nearest to a day that is not open, before and after it, confirmed one by one.
 *
 * @param string $ymd      Y-m-d the visitor asked about.
 * @param string $type_key Session type key, or empty for any bookable type.
 * @param int    $limit    Most days to return.
 * @return string[] Y-m-d, in date order, never the day asked about.
 */
function mankai_gchat_nearest_open_days( $ymd, $type_key = '', $limit = 4 ) {
	$ts = mankai_gchat_date_timestamp( $ymd );
	if ( null === $ts ) {
		return array();
	}
	$candidates     = array();
	$first_of_month = new DateTimeImmutable( substr( $ymd, 0, 7 ) . '-01' );
	foreach ( array( -1, 0, 1 ) as $shift ) {
		$month = $first_of_month->modify( $shift . ' month' )->format( 'Y-m' );
		foreach ( mankai_gchat_open_days( $month, $type_key ) as $day ) {
			if ( $day !== $ymd ) {
				$candidates[ $day ] = abs( ( mankai_gchat_date_timestamp( $day ) - $ts ) / DAY_IN_SECONDS );
			}
		}
	}
	asort( $candidates );
	$found = array();
	foreach ( array_keys( $candidates ) as $day ) {
		if ( count( $found ) >= $limit ) {
			break;
		}
		$answer = mankai_gchat_day( $day, $type_key );
		if ( $answer['open'] ) {
			$found[] = $day;
		}
	}
	sort( $found );
	return $found;
}
