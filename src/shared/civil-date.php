<?php
/**
 * WordPress-timezone civil calendar dates. Safe to load without money/currency helpers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local calendar Y-m-d offset by whole days in the WordPress timezone.
 *
 * Do not compute this with `strtotime( '+N days', current_time( 'timestamp' ) )`.
 * `current_time( 'timestamp' )` is `time() + gmt_offset` (not a real Unix time),
 * so `wp_date()` of that result is one civil day early after local midnight
 * until `|gmt_offset|` hours have passed.
 *
 * @param int                    $days Signed whole days. 0 is today.
 * @param DateTimeInterface|null $from Instant to offset. Default now in wp_timezone().
 * @return string Y-m-d
 */
function mankai_portal_local_ymd_plus_days( $days, $from = null ) {
	$days = (int) $days;
	$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	if ( $from instanceof DateTimeInterface ) {
		$dt = DateTimeImmutable::createFromInterface( $from )->setTimezone( $tz );
	} else {
		$dt = new DateTimeImmutable( 'now', $tz );
	}
	if ( 0 !== $days ) {
		$dt = $dt->modify( ( $days > 0 ? '+' : '' ) . $days . ' days' );
	}
	return $dt->format( 'Y-m-d' );
}

/**
 * Civil Y-m-d from stored session/project date meta (Y-m-d or Y-m-d H:i:s).
 * Uses the stored calendar-date prefix so PHP UTC `strtotime` cannot shift
 * an early-morning local datetime onto the previous local day.
 *
 * @param mixed $raw Meta value.
 * @return string Y-m-d or empty.
 */
function mankai_portal_normalize_stored_civil_ymd( $raw ) {
	$raw = trim( is_scalar( $raw ) ? (string) $raw : '' );
	if ( '' === $raw ) {
		return '';
	}
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $raw, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Clock HH:MM for a Session. Prefer session_time; else the time prefix on
 * session_date datetime. Empty when the stored date is date-only.
 *
 * @param mixed $date_raw session_date meta.
 * @param mixed $time_raw session_time meta.
 * @return string HH:MM or empty.
 */
function mankai_portal_normalize_stored_civil_hi( $date_raw, $time_raw = '' ) {
	$time_raw = trim( is_scalar( $time_raw ) ? (string) $time_raw : '' );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $time_raw, $m ) ) {
		return str_pad( (string) (int) $m[1], 2, '0', STR_PAD_LEFT ) . ':' . $m[2];
	}
	$date_raw = trim( is_scalar( $date_raw ) ? (string) $date_raw : '' );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/', $date_raw, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Real Unix time for a stored site-local date or date and time.
 *
 * Stored dates (current_time( 'mysql' ), a booked day, post_date) are wall-clock
 * text in the site's timezone. Do not use strtotime() on them: PHP runs in UTC
 * under WordPress, so that gives a shifted "pseudo" time, and wp_date() or a
 * comparison with time() then lands hours or a whole day off. A bare date reads
 * as midnight in the site's timezone.
 *
 * @param mixed $local Site-local date or date and time in any format PHP reads.
 * @return int Unix time, 0 when it is not a date.
 */
function mankai_portal_local_to_unix( $local ) {
	$local = trim( is_scalar( $local ) ? (string) $local : '' );
	if ( ! preg_match( '/\d/', $local ) ) {
		return 0;
	}
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	try {
		$at = new DateTimeImmutable( $local, $tz );
	} catch ( Exception $e ) {
		return 0;
	}
	return $at->getTimestamp();
}

/**
 * A stored site-local date or date and time formatted for display.
 *
 * @param mixed  $local    Site-local date text.
 * @param string $format   A date kind of mankai_portal_client_date_format(), or a wp_date() format ('M j, Y' is written as its kind).
 * @param string $fallback Shown when the value is not a readable date.
 * @return string The fallback (empty by default) when the value is not a readable date.
 */
function mankai_portal_local_date_label( $local, $format, $fallback = '' ) {
	$ts = mankai_portal_local_to_unix( $local );
	if ( ! $ts ) {
		return $fallback;
	}
	$kind = 'M j, Y' === $format ? 'short_year' : $format;
	if ( in_array( $kind, array( 'long', 'time', 'short', 'short_year', 'long_fixed', 'datetime', 'short_year_at' ), true ) ) {
		return mankai_portal_client_date( $kind, $ts );
	}
	return (string) wp_date( $format, $ts );
}

/**
 * Whether a stored due date (a day) is before today in the site's timezone.
 *
 * Compares days as text, so a due date is not overdue until its day has passed, and the site's UTC offset
 * cannot move the answer (strtotime( 'Y-m-d' ) is UTC midnight, hours off the site's midnight).
 *
 * @param mixed       $raw   Stored due date, Y-m-d or Y-m-d H:i:s.
 * @param string|null $today Y-m-d to compare with. Default today in the site's timezone.
 * @return bool False when the value is not a date.
 */
function mankai_portal_due_ymd_is_past( $raw, $today = null ) {
	$ymd = mankai_portal_normalize_stored_civil_ymd( $raw );
	if ( '' === $ymd ) {
		return false;
	}
	return strcmp( $ymd, null === $today ? mankai_portal_local_ymd_plus_days( 0 ) : (string) $today ) < 0;
}
