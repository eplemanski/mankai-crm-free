<?php
/**
 * Staff notification preferences for web push.
 *
 * Stored in user meta. Missing keys stay at the default. An explicit false
 * stays off. Unknown events notify nobody. The test event is always allowed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta key for push preferences.
 *
 * @return string
 */
function mankai_portal_pro_push_prefs_key() {
	return 'mankai_portal_push_prefs';
}

/**
 * Boolean preference names.
 *
 * @return string[]
 */
function mankai_portal_pro_push_pref_flags() {
	return array(
		'messages',
		'chat_requests',
		'bookings',
		'payments',
		'paperwork',
		'galleries',
		'leads',
		'reminders_evening',
		'reminders_before',
		'show_names',
	);
}

/**
 * Default preferences. Every group is on. Quiet hours lead is 2 hours.
 *
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_default_prefs() {
	$prefs = array(
		'reminder_lead_hours' => 2,
	);
	foreach ( mankai_portal_pro_push_pref_flags() as $key ) {
		$prefs[ $key ] = true;
	}
	return $prefs;
}

/**
 * Coerce one stored flag. Real booleans stay. The number 0 is false and any
 * other number is true. The strings 1, true, yes, and on are true.
 *
 * @param mixed $value Stored value.
 * @return bool
 */
function mankai_portal_pro_push_pref_flag( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}
	if ( is_int( $value ) || is_float( $value ) ) {
		return 0 !== (int) $value;
	}
	if ( is_string( $value ) ) {
		$flag = strtolower( trim( $value ) );
		return in_array( $flag, array( '1', 'true', 'yes', 'on' ), true );
	}
	return false;
}

/**
 * Lead time in hours. Only 1, 2, 3, and 6 are kept. Anything else is 2.
 *
 * @param mixed $value Stored value.
 * @return int
 */
function mankai_portal_pro_push_lead_hours( $value ) {
	if ( is_bool( $value ) || ! is_numeric( $value ) ) {
		return 2;
	}
	$hours = (int) $value;
	return in_array( $hours, array( 1, 2, 3, 6 ), true ) ? $hours : 2;
}

/**
 * Keep known keys only.
 *
 * @param array $raw Stored or submitted preferences.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_sanitize_prefs( array $raw ) {
	$clean = array();
	foreach ( mankai_portal_pro_push_pref_flags() as $key ) {
		if ( ! array_key_exists( $key, $raw ) ) {
			continue;
		}
		$clean[ $key ] = mankai_portal_pro_push_pref_flag( $raw[ $key ] );
	}
	if ( array_key_exists( 'reminder_lead_hours', $raw ) ) {
		$clean['reminder_lead_hours'] = mankai_portal_pro_push_lead_hours( $raw['reminder_lead_hours'] );
	}
	return $clean;
}

/**
 * Preferences for one user, defaults under the sanitized stored values.
 *
 * @param int $user_id User ID.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_get_prefs( $user_id ) {
	$defaults = mankai_portal_pro_push_default_prefs();
	if ( ! function_exists( 'get_user_meta' ) ) {
		return $defaults;
	}
	$stored = get_user_meta( (int) $user_id, mankai_portal_pro_push_prefs_key(), true );
	if ( ! is_array( $stored ) ) {
		return $defaults;
	}
	return array_merge( $defaults, mankai_portal_pro_push_sanitize_prefs( $stored ) );
}

/**
 * Event name to preference group.
 *
 * @return array<string,string>
 */
function mankai_portal_pro_push_event_map() {
	return array(
		'message.client'           => 'messages',
		'card.completed'           => 'messages',
		'chat.request'             => 'chat_requests',
		'booking.new'              => 'bookings',
		'appointment.new'          => 'bookings',
		'session.created_by_staff' => 'bookings',
		'session.rescheduled'      => 'bookings',
		'session.cancelled'        => 'bookings',
		'appointment.changed'      => 'bookings',
		'payment.received'         => 'payments',
		'print.order'              => 'payments',
		'invoice.overdue'          => 'payments',
		'questionnaire.done'       => 'paperwork',
		'contract.signed'          => 'paperwork',
		'quote.accepted'           => 'paperwork',
		'quote.declined'           => 'paperwork',
		'quote.changes'            => 'paperwork',
		'gallery.selections'       => 'galleries',
		'gallery.expiring'         => 'galleries',
		'lead.new'                 => 'leads',
		'reminder.evening'         => 'reminders_evening',
		'reminder.before'          => 'reminders_before',
	);
}

/**
 * Preference group for an event. The test event is always allowed. Unknown
 * events return null so notify sends nobody.
 *
 * @param mixed $event Event name.
 * @return string|null Group name, empty string for the test event, or null.
 */
function mankai_portal_pro_push_event_group( $event ) {
	if ( ! is_string( $event ) ) {
		return null;
	}
	if ( 'test' === $event ) {
		return '';
	}
	$map = mankai_portal_pro_push_event_map();
	return array_key_exists( $event, $map ) ? $map[ $event ] : null;
}
