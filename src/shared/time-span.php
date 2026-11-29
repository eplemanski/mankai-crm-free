<?php
/**
 * How long, and how long ago ("2 days", "2 days ago"), in the language of the plugin's words.
 *
 * WordPress's human_time_diff() speaks the language WordPress itself is in, and only when WordPress has that language's
 * files: a studio reading Mankai in German on an English WordPress saw "vor 2 months". These count the same way
 * human_time_diff() does (the English words are its words) and take their words from the plugin's own language files.
 * "Ago" is its own sentence per unit, because many languages change the unit's ending after their "ago" ("vor 2 Tagen",
 * "před 2 dny"), so a sentence that says when something happened takes the whole "2 days ago".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The unit and count between two moments, rounded as human_time_diff() rounds them.
 *
 * @param int $from One moment (Unix time).
 * @param int $to   The other (Unix time; 0: now).
 * @return array{0:string,1:int} Unit (second, min, hour, day, week, month, year) and count, at least 1.
 */
function mankai_portal_time_span_parts( $from, $to = 0 ) {
	$to    = (int) $to > 0 ? (int) $to : time();
	$diff  = abs( $to - (int) $from );
	$units = array(
		'min'   => array( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ),
		'hour'  => array( HOUR_IN_SECONDS, DAY_IN_SECONDS ),
		'day'   => array( DAY_IN_SECONDS, WEEK_IN_SECONDS ),
		'week'  => array( WEEK_IN_SECONDS, MONTH_IN_SECONDS ),
		'month' => array( MONTH_IN_SECONDS, YEAR_IN_SECONDS ),
		'year'  => array( YEAR_IN_SECONDS, PHP_INT_MAX ),
	);
	if ( $diff < MINUTE_IN_SECONDS ) {
		return array( 'second', max( 1, $diff ) );
	}
	foreach ( $units as $unit => $range ) {
		if ( $diff < $range[1] ) {
			return array( $unit, max( 1, (int) round( $diff / $range[0] ) ) );
		}
	}
	return array( 'year', 1 );
}

/**
 * How long between two moments: "2 days", "1 hour", "5 mins".
 *
 * @param int $from One moment (Unix time).
 * @param int $to   The other (Unix time; 0: now).
 * @return string
 */
function mankai_portal_time_span( $from, $to = 0 ) {
	list( $unit, $n ) = mankai_portal_time_span_parts( $from, $to );
	switch ( $unit ) {
		case 'second':
			/* translators: %d: number of seconds, a length of time */
			return sprintf( _nx( '%d second', '%d seconds', $n, 'time span', 'mankai-crm' ), $n );
		case 'min':
			/* translators: %d: number of minutes, a length of time ("5 mins") */
			return sprintf( _nx( '%d min', '%d mins', $n, 'time span', 'mankai-crm' ), $n );
		case 'hour':
			/* translators: %d: number of hours, a length of time */
			return sprintf( _nx( '%d hour', '%d hours', $n, 'time span', 'mankai-crm' ), $n );
		case 'day':
			/* translators: %d: number of days, a length of time */
			return sprintf( _nx( '%d day', '%d days', $n, 'time span', 'mankai-crm' ), $n );
		case 'week':
			/* translators: %d: number of weeks, a length of time */
			return sprintf( _nx( '%d week', '%d weeks', $n, 'time span', 'mankai-crm' ), $n );
		case 'month':
			/* translators: %d: number of months, a length of time */
			return sprintf( _nx( '%d month', '%d months', $n, 'time span', 'mankai-crm' ), $n );
		default:
			/* translators: %d: number of years, a length of time */
			return sprintf( _nx( '%d year', '%d years', $n, 'time span', 'mankai-crm' ), $n );
	}
}

/**
 * How long ago a moment was: "2 days ago", "1 hour ago", "5 mins ago".
 *
 * @param int $from The moment (Unix time).
 * @param int $to   Now (Unix time; 0: the clock).
 * @return string
 */
function mankai_portal_time_ago( $from, $to = 0 ) {
	list( $unit, $n ) = mankai_portal_time_span_parts( $from, $to );
	switch ( $unit ) {
		case 'second':
			/* translators: %d: number of seconds since something happened */
			return sprintf( _nx( '%d second ago', '%d seconds ago', $n, 'time ago', 'mankai-crm' ), $n );
		case 'min':
			/* translators: %d: number of minutes since something happened ("5 mins ago") */
			return sprintf( _nx( '%d min ago', '%d mins ago', $n, 'time ago', 'mankai-crm' ), $n );
		case 'hour':
			/* translators: %d: number of hours since something happened */
			return sprintf( _nx( '%d hour ago', '%d hours ago', $n, 'time ago', 'mankai-crm' ), $n );
		case 'day':
			/* translators: %d: number of days since something happened */
			return sprintf( _nx( '%d day ago', '%d days ago', $n, 'time ago', 'mankai-crm' ), $n );
		case 'week':
			/* translators: %d: number of weeks since something happened */
			return sprintf( _nx( '%d week ago', '%d weeks ago', $n, 'time ago', 'mankai-crm' ), $n );
		case 'month':
			/* translators: %d: number of months since something happened */
			return sprintf( _nx( '%d month ago', '%d months ago', $n, 'time ago', 'mankai-crm' ), $n );
		default:
			/* translators: %d: number of years since something happened */
			return sprintf( _nx( '%d year ago', '%d years ago', $n, 'time ago', 'mankai-crm' ), $n );
	}
}
