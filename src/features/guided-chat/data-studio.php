<?php
/**
 * Guided chat data layer: the studio itself (name, reply time, hours, place).
 *
 * Plain functions that return plain data, no output and no request handling, so the chat topics, the tests and
 * anything that wants to answer from the studio's real setup (an assistant that calls these as tools, later) share
 * one source. Nothing here is a second copy of a setting: hours come from the calendar's weekday rows, the place
 * from the session types and the calendar's home label.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The studio's name as visitors know it.
 *
 * @return string
 */
function mankai_gchat_studio_name() {
	$name = '';
	if ( function_exists( 'mankai_portal_get_studio_name' ) ) {
		$name = trim( (string) mankai_portal_get_studio_name() );
	}
	if ( '' === $name ) {
		$name = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}
	return '' !== $name ? $name : __( 'The studio', 'mankai-crm' );
}

/**
 * Today's date in the studio's time zone.
 *
 * @return string Y-m-d.
 */
function mankai_gchat_today() {
	return (string) wp_date( 'Y-m-d' );
}

/**
 * A date as a visitor reads it: "Saturday, November 21".
 *
 * @param string $ymd Y-m-d.
 * @return string Empty when the date is not a date.
 */
function mankai_gchat_date_label( $ymd ) {
	$ts = mankai_gchat_date_timestamp( $ymd );
	if ( null === $ts ) {
		return '';
	}
	$same_year = wp_date( 'Y', $ts ) === wp_date( 'Y' );
	// translators: date format for a day in the guided chat, with the year only when it is not this year.
	$format = $same_year ? _x( 'l, F j', 'guided chat date', 'mankai-crm' ) : _x( 'l, F j, Y', 'guided chat date with year', 'mankai-crm' );
	return (string) wp_date( $format, $ts );
}

/**
 * A clock time as a visitor reads it: "9:00 AM".
 *
 * @param string $hhmm H:i.
 * @return string
 */
function mankai_gchat_time_label( $hhmm ) {
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', (string) $hhmm, $m ) ) {
		return '';
	}
	$ts = gmmktime( (int) $m[1], (int) $m[2], 0, 1, 1, 2000 );
	return mankai_portal_client_date_wall( 'time', $ts );
}

/**
 * A day and a time on one short line, for the "Held" card: "Thu, Nov 13 at 12:00 pm" (the year only when it is not this year).
 *
 * @param string $ymd  Y-m-d.
 * @param string $hhmm H:i.
 * @return string Empty when either is not a date or a time.
 */
function mankai_gchat_when_label( $ymd, $hhmm ) {
	$ts   = mankai_gchat_date_timestamp( $ymd );
	$time = mankai_gchat_time_label( $hhmm );
	if ( null === $ts || '' === $time ) {
		return '';
	}
	$same_year = wp_date( 'Y', $ts ) === wp_date( 'Y' );
	// translators: short date format for a day in the guided chat's "Held" card, with the year only when it is not this year.
	$format = $same_year ? _x( 'D, M j', 'guided chat short date', 'mankai-crm' ) : _x( 'D, M j, Y', 'guided chat short date with year', 'mankai-crm' );
	/* translators: 1: a short date such as "Thu, Nov 13", 2: a time such as "12:00 pm". */
	return sprintf( __( '%1$s at %2$s', 'mankai-crm' ), wp_date( $format, $ts ), $time );
}

/**
 * Noon of a civil date, as a timestamp that formats to that same date in the studio's time zone.
 *
 * @param string $ymd Y-m-d.
 * @return int|null Null when the string is not a real date.
 */
function mankai_gchat_date_timestamp( $ymd ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	try {
		$date = new DateTimeImmutable( $ymd . ' 12:00:00', wp_timezone() );
	} catch ( Exception $e ) {
		return null;
	}
	return $date->getTimestamp();
}

/**
 * The weekdays the studio is generally available, with their hours.
 *
 * @return array<int,array{day:string,label:string,start:string,end:string}> Monday first; closed days are left out.
 */
function mankai_gchat_hours() {
	if ( ! function_exists( 'mankai_cal_get_availability' ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) mankai_cal_get_availability() as $row ) {
		if ( ! is_array( $row ) || empty( $row['is_available'] ) ) {
			continue;
		}
		$day = strtolower( (string) ( $row['day_of_week'] ?? '' ) );
		$ts  = strtotime( 'next ' . $day . ' 12:00:00 UTC' );
		if ( '' === $day || false === $ts ) {
			continue;
		}
		$out[] = array(
			'day'   => $day,
			'label' => mankai_portal_client_date( 'weekday_name', $ts, new DateTimeZone( 'UTC' ) ),
			'start' => mankai_gchat_time_label( substr( (string) ( $row['start_time'] ?? '' ), 0, 5 ) ),
			'end'   => mankai_gchat_time_label( substr( (string) ( $row['end_time'] ?? '' ), 0, 5 ) ),
		);
	}
	return $out;
}

/**
 * When the studio promises to reply: the Nth next day the calendar is open, as a visitor reads it.
 *
 * @param int|null $from Timestamp to count from (now when omitted).
 * @return string "tomorrow", a weekday name, or a short date.
 */
function mankai_gchat_reply_by_label( $from = null ) {
	$settings = mankai_gchat_get_settings();
	$days     = (int) $settings['reply_days'];
	$open     = function_exists( 'mankai_cal_get_available_days' ) ? array_map( 'strtolower', (array) mankai_cal_get_available_days() ) : array();
	$start    = null === $from ? time() : (int) $from;
	$ts       = $start;
	$counted  = 0;
	for ( $i = 0; $i < 21 && $counted < $days; $i++ ) {
		$ts += DAY_IN_SECONDS;
		if ( ! $open || in_array( strtolower( (string) wp_date( 'l', $ts ) ), $open, true ) ) {
			++$counted;
		}
	}
	if ( wp_date( 'Y-m-d', $ts ) === wp_date( 'Y-m-d', $start + DAY_IN_SECONDS ) ) {
		return __( 'tomorrow', 'mankai-crm' );
	}
	$within_week = ( $ts - $start ) < ( 6 * DAY_IN_SECONDS );
	return $within_week ? mankai_portal_client_date( 'weekday_name', $ts ) : mankai_portal_client_date( 'weekday_month_day', $ts );
}

/**
 * Where the studio shoots, from what it already set up: the calendar's home label and each active session type's
 * location. Types that share a location are listed once.
 *
 * @return array<int,array{label:string,note:string,types:string[]}> Empty when the studio set up no place at all.
 */
function mankai_gchat_locations() {
	$groups = array();
	foreach ( mankai_gchat_bookable_types() as $st ) {
		$kind = sanitize_key( (string) ( $st['location_type'] ?? '' ) );
		$kind = function_exists( 'mankai_fb_booking_app_faq_location_label' ) ? mankai_fb_booking_app_faq_location_label( $kind ) : '';
		$note = trim( (string) ( $st['location_notes'] ?? '' ) );
		if ( '' === $kind && '' === $note ) {
			continue;
		}
		$id = md5( strtolower( $kind . '|' . $note ) );
		if ( ! isset( $groups[ $id ] ) ) {
			$groups[ $id ] = array(
				'label' => $kind,
				'note'  => $note,
				'types' => array(),
			);
		}
		$groups[ $id ]['types'][] = mankai_gchat_type_name( $st );
	}
	$home = trim( (string) get_option( 'mankai_cal_home_label', '' ) );
	$out  = array();
	if ( '' !== $home ) {
		$out[] = array(
			'label' => sanitize_text_field( $home ),
			'note'  => '',
			'types' => array(),
		);
	}
	return array_merge( $out, array_values( $groups ) );
}
