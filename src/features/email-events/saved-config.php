<?php
/**
 * Saved email settings for events that are not registered right now.
 *
 * Saving the email settings rebuilds the email events option from the
 * defaults of the events registered at that moment
 * (mankai_portal_email_events_sanitize_posted_config(), mankai-crm-email-events.php).
 * An event added by a Pro module is not registered while its licence has
 * lapsed, so a save then would drop the studio's wording and on/off choice
 * for it. This keeps those rows as they were saved, for when the event is
 * back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The defaults a save starts from, plus the saved row of every event that is
 * not registered now, untouched (it was cleaned when it was saved).
 *
 * @param array<string,mixed>               $defaults mankai_portal_email_events_get_default_option().
 * @param array<string,array<string,mixed>> $defs     mankai_portal_email_events_get_event_definitions().
 * @return array<string,mixed>
 */
function mankai_portal_email_events_keep_unregistered( array $defaults, array $defs ) {
	$opt_key = defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
	$saved   = get_option( $opt_key, array() );
	$rows    = is_array( $saved ) && is_array( $saved['events'] ?? null ) ? $saved['events'] : array();
	foreach ( $rows as $key => $row ) {
		if ( is_string( $key ) && '' !== $key && ! isset( $defs[ $key ] ) && is_array( $row ) ) {
			$defaults['events'][ $key ] = $row;
		}
	}
	return $defaults;
}
