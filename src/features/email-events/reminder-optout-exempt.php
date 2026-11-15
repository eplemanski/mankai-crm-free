<?php
/**
 * Reminder opt-out exemptions (gallery closing still delivers).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this unsubscribable event still sends when the recipient opted out of reminders.
 *
 * @param string $event_key Email event key.
 * @return bool
 */
function mankai_portal_email_events_is_reminder_optout_exempt( $event_key ) {
	return in_array(
		sanitize_key( (string) $event_key ),
		(array) apply_filters(
			'mankai_portal_email_events_optout_exempt',
			array( 'gallery_expiry_reminder' )
		),
		true
	);
}
