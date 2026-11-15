<?php
/**
 * One send per email, per thing it is about, per request.
 *
 * Duplicate hooks and double dispatches can fire the same email twice in one
 * request, so mankai_portal_email_events_send_event() suppresses the repeat. What
 * an email is about is the record its context names
 * (mankai_portal_email_events_resolve_dedup_entity_id()), or the caller's own
 * `_dedup_key` when it is about something finer. A payment receipt is about
 * one payment: a booking paid with a gift card and a card records two payments
 * on one session in one request, and keyed on the session the second receipt
 * was dropped.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this send repeats one made earlier in the request; when not, it is
 * noted so a later repeat is caught.
 *
 * @param string              $event_key Email event key.
 * @param array<string,mixed> $context   Send context.
 * @return bool True for a repeat.
 */
function mankai_portal_email_events_request_dedup_hit( $event_key, array $context ) {
	static $seen = array();

	$about = isset( $context['_dedup_key'] ) ? sanitize_key( (string) $context['_dedup_key'] ) : '';
	if ( '' === $about ) {
		$entity = mankai_portal_email_events_resolve_dedup_entity_id( $context );
		$about  = $entity > 0 ? (string) $entity : '';
	}
	if ( '' === $about ) {
		return false;
	}

	$key = (string) $event_key . '|' . $about;
	if ( isset( $seen[ $key ] ) ) {
		return true;
	}
	$seen[ $key ] = true;
	return false;
}
