<?php
/**
 * Session types: keeping a type's own availability through every save, and saying what it is.
 *
 * A type can have weekly hours (its own weekdays and hours) or limited dates (the days it is offered, each with
 * its own times). Booking honours the saved mode in the free plugin (features/calendar/session-type-availability*.php);
 * choosing and editing it is the availability add-on's. Without that module the editor
 * posts none of these settings, so the save paths here carry them over untouched instead of reading their absence
 * as "cleared". The editor offers the saved mode or the studio calendar: choosing the studio calendar clears the
 * mode (mankai_portal_session_type_back_to_studio_calendar()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The keys of a session type row that hold its own availability.
 *
 * @return list<string>
 */
function mankai_portal_session_type_availability_keys() {
	return array(
		'availability_source',
		'available_days',
		'available_start_time',
		'available_end_time',
		'offering_dates',
		'offering_day_times',
		'offering_start',
		'offering_end',
	);
}

/**
 * Carries a type's own availability from the stored row to the row about to be written, for the keys nothing
 * else has set (the add-on sets every one of them while it is loaded).
 *
 * @param array<string, mixed> $clean    The sanitized row.
 * @param array<string, mixed> $source   The row the settings come from (the stored row; empty for a new type).
 * @param bool                 $sanitize Whether to sanitize the carried values. Set when the source row is raw
 *                                       input to the settings sanitizer, not a row this plugin already wrote.
 * @return array<string, mixed> The row with the stored availability.
 */
function mankai_portal_session_type_carry_availability( array $clean, array $source, $sanitize = false ) {
	foreach ( mankai_portal_session_type_availability_keys() as $key ) {
		if ( array_key_exists( $key, $clean ) || ! array_key_exists( $key, $source ) ) {
			continue;
		}
		$clean[ $key ] = $sanitize ? map_deep( $source[ $key ], 'sanitize_text_field' ) : $source[ $key ];
	}
	return $clean;
}

/**
 * A type saved with weekly hours or limited dates goes back to the studio calendar when the editor posts that
 * choice and no availability module has read the form: the mode is global and its offered dates are cleared (a
 * leftover date list would still mean limited dates).
 *
 * @param array<string, mixed> $clean The clean row so far.
 * @param array<string, mixed> $raw   The form's session type fields.
 * @return array<string, mixed>
 */
function mankai_portal_session_type_back_to_studio_calendar( array $clean, array $raw ) {
	if ( array_key_exists( 'availability_source', $clean ) || 'global' !== sanitize_key( (string) ( $raw['availability_source'] ?? '' ) ) ) {
		return $clean;
	}
	$clean['availability_source'] = 'global';
	$clean['offering_dates']      = array();
	$clean['offering_day_times']  = array();
	$clean['offering_start']      = '';
	$clean['offering_end']        = '';
	return $clean;
}

/**
 * A stored weekday ("monday") as the language in force names it.
 *
 * @param string $day Stored day.
 * @return string
 */
function mankai_portal_session_type_weekday_name( $day ) {
	$order = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
	$at    = array_search( sanitize_key( $day ), $order, true );
	if ( false === $at || ! function_exists( 'mankai_portal_client_date_wall' ) ) {
		return ucfirst( sanitize_key( $day ) );
	}
	// 5 January 2026 was a Monday.
	return mankai_portal_client_date_wall( 'weekday_name', strtotime( '2026-01-05 12:00:00 UTC' ) + $at * 86400 );
}

/**
 * One plain line saying how a type is booked: the studio calendar, its weekly hours, or its limited dates.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @return string
 */
function mankai_portal_session_type_availability_summary( array $item ) {
	$mode = function_exists( 'mankai_bf_resolve_availability_source' ) ? mankai_bf_resolve_availability_source( $item ) : 'global';
	if ( 'weekly' === $mode ) {
		$days = array();
		foreach ( (array) ( $item['available_days'] ?? array() ) as $day ) {
			$days[] = mankai_portal_session_type_weekday_name( (string) $day );
		}
		/* translators: 1: weekdays, 2: start time, 3: end time */
		return sprintf( __( 'Weekly hours: %1$s, %2$s to %3$s.', 'mankai-crm' ), $days ? implode( ', ', $days ) : __( 'the studio’s weekdays', 'mankai-crm' ), (string) ( $item['available_start_time'] ?? '09:00' ), (string) ( $item['available_end_time'] ?? '17:00' ) );
	}
	if ( 'limited' === $mode ) {
		$dates = array();
		foreach ( mankai_bf_normalize_offering_dates( $item['offering_dates'] ?? array() ) as $ymd ) {
			$dates[] = mankai_portal_client_date_wall( 'long', (int) strtotime( $ymd . ' 12:00:00' ) );
		}
		/* translators: %s: the dates the session type is offered on */
		return $dates ? sprintf( __( 'Limited dates: %s.', 'mankai-crm' ), implode( ', ', $dates ) ) : __( 'Limited dates.', 'mankai-crm' );
	}
	return __( 'Studio calendar.', 'mankai-crm' );
}
