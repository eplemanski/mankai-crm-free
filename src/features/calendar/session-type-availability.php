<?php
/**
 * A session type's own availability: the data helpers booking reads.
 *
 * Weekly hours (the same weekdays and hours every week) and limited dates (the days a mini or pop-up is offered,
 * each with its own times) are a session type's own availability. Booking honours a saved mode in the free plugin
 * too (session-type-availability-booking.php), so it never offers a time the studio did not mean to open; choosing
 * and editing the modes is the separate Pro plugin's (src/pro/availability/).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unique sorted civil dates from a session-type offering_dates payload.
 *
 * @param mixed $raw List, object-map, or junk.
 * @return list<string> Y-m-d strings.
 */
function mankai_bf_normalize_offering_dates( $raw ) {
	if ( is_string( $raw ) ) {
		$trim = trim( $raw );
		if ( '' === $trim ) {
			$raw = array();
		} elseif ( '[' === $trim[0] ) {
			$decoded = json_decode( $trim, true );
			$raw     = is_array( $decoded ) ? $decoded : array( $trim );
		} else {
			$raw = preg_split( '/[\s,]+/', $trim );
		}
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $k => $v ) {
		$ymd = mankai_bf_normalize_civil_ymd( $v );
		if ( '' === $ymd ) {
			$ymd = mankai_bf_normalize_civil_ymd( $k );
		}
		if ( '' !== $ymd ) {
			$out[ $ymd ] = $ymd;
		}
	}
	$out = array_values( $out );
	sort( $out, SORT_STRING );
	return $out;
}

/**
 * Studio calendar, weekly hours, or limited dates.
 * Legacy "custom" is weekly hours.
 *
 * @param mixed $raw Raw availability_source.
 * @return string global|weekly|limited
 */
function mankai_bf_normalize_availability_source( $raw ) {
	$v = sanitize_key( (string) $raw );
	if ( 'custom' === $v ) {
		return 'weekly';
	}
	if ( in_array( $v, array( 'global', 'weekly', 'limited' ), true ) ) {
		return $v;
	}
	return 'global';
}

/**
 * Mode used for booking and the editor. A leftover offering_dates list
 * still means limited dates until the type is saved as studio or weekly.
 *
 * @param array<string, mixed> $st Session type row.
 * @return string global|weekly|limited
 */
function mankai_bf_resolve_availability_source( array $st ) {
	$norm = mankai_bf_normalize_availability_source( $st['availability_source'] ?? '' );
	if ( 'limited' === $norm ) {
		return 'limited';
	}
	$dates = mankai_bf_normalize_offering_dates( $st['offering_dates'] ?? array() );
	if ( $dates ) {
		return 'limited';
	}
	return $norm;
}

/**
 * Checks whether a session type is limited to offering dates.
 *
 * @param array<string, mixed> $st Session type row.
 */
function mankai_bf_availability_is_limited( array $st ) {
	return 'limited' === mankai_bf_resolve_availability_source( $st );
}

/**
 * HH:MM from a time payload. Empty when junk (no fallback).
 *
 * @param mixed $t Raw time.
 * @return string HH:MM or empty.
 */
function mankai_bf_normalize_hhmm( $t ) {
	$t = trim( (string) $t );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $t, $m ) ) {
		$h = (int) $m[1];
		$i = (int) $m[2];
		if ( $h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 ) {
			return sprintf( '%02d:%02d', $h, $i );
		}
	}
	return '';
}

/**
 * Per-day start/end map for a discrete offering_dates list.
 *
 * Keys not in $allowed_dates are dropped when that list is an array
 * (empty list clears all). Pass null to keep every valid civil key.
 *
 * @param mixed             $raw           Map, JSON object, or junk.
 * @param list<string>|null $allowed_dates Y-m-d allow-list, or null.
 * @return array<string, array{start:string,end:string}>
 */
function mankai_bf_normalize_offering_day_times( $raw, $allowed_dates = null ) {
	if ( is_string( $raw ) ) {
		$trim = trim( $raw );
		if ( '' === $trim ) {
			$raw = array();
		} elseif ( '{' === $trim[0] || '[' === $trim[0] ) {
			$decoded = json_decode( $trim, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		} else {
			$raw = array();
		}
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$allow = null;
	if ( is_array( $allowed_dates ) ) {
		$allow = array();
		foreach ( $allowed_dates as $ymd ) {
			$ymd = mankai_bf_normalize_civil_ymd( $ymd );
			if ( '' !== $ymd ) {
				$allow[ $ymd ] = $ymd;
			}
		}
	}
	$out = array();
	foreach ( $raw as $key => $row ) {
		$ymd = mankai_bf_normalize_civil_ymd( $key );
		if ( '' === $ymd ) {
			$ymd = mankai_bf_normalize_civil_ymd( is_array( $row ) ? ( $row['date'] ?? '' ) : '' );
		}
		if ( '' === $ymd ) {
			continue;
		}
		if ( is_array( $allow ) && ! isset( $allow[ $ymd ] ) ) {
			continue;
		}
		$start = '';
		$end   = '';
		if ( is_array( $row ) ) {
			$start = mankai_bf_normalize_hhmm( $row['start'] ?? ( $row['start_time'] ?? '' ) );
			$end   = mankai_bf_normalize_hhmm( $row['end'] ?? ( $row['end_time'] ?? '' ) );
		} else {
			$start = mankai_bf_normalize_hhmm( $row );
		}
		if ( '' === $start && '' === $end ) {
			continue;
		}
		$out[ $ymd ] = array(
			'start' => $start,
			'end'   => $end,
		);
	}
	ksort( $out, SORT_STRING );
	return $out;
}

/**
 * Window for one civil date: per-day override, else the fallback hours.
 *
 * @param string               $date           Y-m-d.
 * @param array<string, mixed> $st             Session type row.
 * @param string               $fallback_start HH:MM.
 * @param string               $fallback_end   HH:MM.
 * @return array{start:string,end:string}
 */
function mankai_bf_offering_hours_for_date( $date, array $st, $fallback_start = '09:00', $fallback_end = '17:00' ) {
	$start = mankai_bf_normalize_hhmm( $fallback_start );
	$end   = mankai_bf_normalize_hhmm( $fallback_end );
	if ( '' === $start ) {
		$start = '09:00';
	}
	if ( '' === $end ) {
		$end = '17:00';
	}
	$date = mankai_bf_normalize_civil_ymd( $date );
	if ( ! mankai_bf_availability_is_limited( $st ) ) {
		return array(
			'start' => $start,
			'end'   => $end,
		);
	}
	$dates = mankai_bf_normalize_offering_dates( $st['offering_dates'] ?? array() );
	$times = mankai_bf_normalize_offering_day_times( $st['offering_day_times'] ?? array(), $dates );
	if ( $date && isset( $times[ $date ] ) ) {
		if ( '' !== $times[ $date ]['start'] ) {
			$start = $times[ $date ]['start'];
		}
		if ( '' !== $times[ $date ]['end'] ) {
			$end = $times[ $date ]['end'];
		}
	}
	return array(
		'start' => $start,
		'end'   => $end,
	);
}

/**
 * Whether a session type with its own availability is offered on a civil date.
 *
 * A first/last date pair limits the website calendar to that window.
 * A non-empty offering_dates list is the allow-list (gaps stay closed).
 * A Limited type with no dates and no window offers no day at all (#52 H1);
 * any other type is open. The offering-window label is display-only.
 *
 * @param string               $date Y-m-d.
 * @param array<string, mixed> $st   Session type row.
 */
function mankai_bf_offering_window_allows_date( $date, array $st ) {
	$date = mankai_bf_normalize_civil_ymd( $date );
	if ( '' === $date ) {
		return false;
	}
	if ( ! mankai_bf_availability_is_limited( $st ) ) {
		return true;
	}
	$picked = mankai_bf_normalize_offering_dates( $st['offering_dates'] ?? array() );
	if ( $picked ) {
		return in_array( $date, $picked, true );
	}
	$start = mankai_bf_normalize_civil_ymd( $st['offering_start'] ?? '' );
	$end   = mankai_bf_normalize_civil_ymd( $st['offering_end'] ?? '' );
	if ( '' === $start && '' === $end ) {
		return false;
	}
	if ( '' !== $start && '' !== $end && strcmp( $end, $start ) < 0 ) {
		$tmp   = $start;
		$start = $end;
		$end   = $tmp;
	}
	if ( '' !== $start && strcmp( $date, $start ) < 0 ) {
		return false;
	}
	if ( '' !== $end && strcmp( $date, $end ) > 0 ) {
		return false;
	}
	return true;
}
