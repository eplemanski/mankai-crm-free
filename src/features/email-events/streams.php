<?php
/**
 * Every email event's stream and opt-out (decision 40).
 *
 * - `stream`: `service` (the studio's work: invoices, receipts, quotes, bookings, contracts, login codes, messages) or
 *   `marketing` (an email that sells). mankai_mail() asks the suppression list on that stream before sending
 *   (src/core/mail-streams.php): someone who unsubscribed from marketing email still gets every service email.
 * - `optout`: `reminders` when the email carries the client's own opt-out link and skips anyone who used it, `none`
 *   otherwise. The events with an opt-out are the ones mankai_portal_email_events_unsubscribable_events() lists; a
 *   marketing event carries the link too.
 *
 * New marketing email carries the unsubscribe link of src/features/consent/unsubscribe.php, which writes a
 * suppression row. Service email with the reminder opt-out keeps the old link. Links in email sent before keep
 * working and keep writing the old opt-out list (`mankai_portal_email_optouts`, optout.php): they carry only a hash
 * of the address, so they can't write a row.
 *
 * An event this table doesn't name (a studio's custom email, one a filter adds) is service with no opt-out. A module
 * that adds an event names its stream through the `mankai_portal_email_events_stream_table` filter (the paid tips
 * module makes `tip_request` marketing).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The events that are not service with no opt-out, and the ones modules add through the filter.
 *
 * @return array<string,array{stream:string,optout:string}>
 */
function mankai_portal_email_events_stream_table() {
	$marketing = array(
		'stream' => 'marketing',
		'optout' => 'reminders',
	);
	$reminders = array(
		'stream' => 'service',
		'optout' => 'reminders',
	);
	$table     = array(
		'review_request'             => $marketing,
		'quote_follow_up'            => $marketing,
		'lead_auto_reply'            => $reminders,
		'gallery_selection_reminder' => $reminders,
		'questionnaire_reminder'     => $reminders,
	);
	/**
	 * Filters each email event's stream and opt-out.
	 *
	 * @param array<string,array{stream:string,optout:string}> $table Event key => stream and opt-out.
	 */
	$filtered = apply_filters( 'mankai_portal_email_events_stream_table', $table );
	return is_array( $filtered ) ? $filtered : $table;
}

/**
 * One event's stream and opt-out.
 *
 * @param string $event_key Event key.
 * @return array{stream:string,optout:string}
 */
function mankai_portal_email_events_stream_of( $event_key ) {
	$table = mankai_portal_email_events_stream_table();
	$key   = sanitize_key( (string) $event_key );
	return $table[ $key ] ?? array(
		'stream' => 'service',
		'optout' => 'none',
	);
}

/**
 * Put `stream` and `optout` on every event definition that doesn't set its own.
 *
 * @param array<string,array<string,mixed>> $defs Event definitions keyed by event key.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_email_events_add_streams( $defs ) {
	if ( ! is_array( $defs ) ) {
		return $defs;
	}
	foreach ( $defs as $event_key => $def ) {
		if ( is_array( $def ) ) {
			$defs[ $event_key ] = $def + mankai_portal_email_events_stream_of( (string) $event_key );
		}
	}
	return $defs;
}

/**
 * The opt-out link a new email carries. A marketing email carries the unsubscribe link, which writes a suppression
 * row and whose page says marketing email stops and booking, payment and gallery email still comes. A service email
 * with the reminder opt-out keeps the old link, whose page says these reminders stop. Without the consent module
 * every email keeps the old link.
 *
 * @param string $recipient The address the email goes to.
 * @param string $event_key Event key.
 * @return string The link, or '' when the address has none.
 */
function mankai_portal_email_events_optout_url( $recipient, $event_key ) {
	$marketing = 'marketing' === mankai_portal_email_events_stream_of( $event_key )['stream'];
	$url       = $marketing && function_exists( 'mankai_unsubscribe_url' ) ? mankai_unsubscribe_url( (string) $recipient, 'marketing' ) : '';
	return '' !== $url ? $url : mankai_portal_email_events_unsubscribe_url( $recipient );
}

if ( function_exists( 'add_filter' ) ) {
	// Late, so events that other filters add get theirs too; a definition that sets its own keeps it.
	add_filter( 'mankai_portal_email_events_definitions', 'mankai_portal_email_events_add_streams', 1000 );
	add_filter( 'mankai_portal_wp_email_events_definitions', 'mankai_portal_email_events_add_streams', 1000 );
}
