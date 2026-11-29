<?php
/**
 * Mankai's emails an add-on takes over (contract docs/SPEC-2026-11-27-reach-prereqs.md, section 7).
 *
 * Mankai sends a reply to a new inquiry (`lead_auto_reply`) and a review request after a gallery is delivered
 * (`review_request`). An add-on that sends its own version lists the key in the slot `mankai_api_email_takeover`
 * (key => the add-on's name). While it is listed, Mankai's sender (send-scope.php) does not send its own: the send
 * answers skipped, with the add-on's name, and no mail goes. The Emails list says "Sent by <add-on> now" on the row
 * (src/app/resources/email-customizer.php). Only those two keys may be taken; any other key is ignored, so quote,
 * contract, invoice, deposit and gallery reminders always stay Mankai's. Nothing is stored: removing the add-on, or its
 * filter, puts Mankai's own back at once.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The emails an add-on may take over.
 *
 * @return string[] Email event keys.
 */
function mankai_email_takeover_keys() {
	return array( 'lead_auto_reply', 'review_request' );
}

/**
 * The emails taken over now: email key => the name of the add-on that sends it. Asked fresh each time (nothing kept),
 * so an add-on that stops listing a key gives it back at once.
 *
 * @return array<string,string>
 */
function mankai_email_takeover_map() {
	/**
	 * Mankai's emails an add-on sends its own version of instead (src/api/slots.php). Only `lead_auto_reply` and
	 * `review_request` are honoured.
	 *
	 * @param array<string,string> $keys Email key => the add-on's name, as the studio knows it.
	 */
	$raw = apply_filters( 'mankai_api_email_takeover', array() );
	$out = array();
	foreach ( mankai_email_takeover_keys() as $key ) {
		$name = is_array( $raw ) && isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? sanitize_text_field( $raw[ $key ] ) : '';
		if ( '' !== $name ) {
			$out[ $key ] = $name;
		}
	}
	return $out;
}

/**
 * The add-on that sends an email now in Mankai's place.
 *
 * @param string $event_key Email event key.
 * @return string Its name, or '' when Mankai sends it.
 */
function mankai_email_takeover_by( $event_key ) {
	$map = mankai_email_takeover_map();
	$key = sanitize_key( (string) $event_key );
	return $map[ $key ] ?? '';
}

/**
 * The emails an add-on may take over, each with who sends it now: the `email.takeover-list` ability's list.
 *
 * @return array<int,array{key:string,label:string,taken_by:string}> `taken_by` is '' while Mankai sends it.
 */
function mankai_email_takeover_list() {
	$map    = mankai_email_takeover_map();
	$defs   = function_exists( 'mankai_portal_email_events_get_event_definitions' ) ? (array) mankai_portal_email_events_get_event_definitions() : array();
	$labels = array(
		'lead_auto_reply' => __( 'Inquiry Received Confirmation', 'mankai-crm' ),
		'review_request'  => __( 'Review Request', 'mankai-crm' ),
	);
	$out    = array();
	foreach ( mankai_email_takeover_keys() as $key ) {
		$label = isset( $defs[ $key ]['label'] ) && '' !== (string) $defs[ $key ]['label'] ? (string) $defs[ $key ]['label'] : $labels[ $key ];
		$out[] = array(
			'key'      => $key,
			'label'    => $label,
			'taken_by' => $map[ $key ] ?? '',
		);
	}
	return $out;
}

/**
 * What the Emails list says on a template an add-on sends now.
 *
 * @param string $event_key Email event key.
 * @return string "Sent by <add-on> now", or '' while Mankai sends it.
 */
function mankai_email_takeover_note( $event_key ) {
	$name = mankai_email_takeover_by( $event_key );
	/* translators: %s: the name of the add-on that sends this email instead of Mankai, e.g. "Mankai Reach". */
	return '' === $name ? '' : sprintf( __( 'Sent by %s now', 'mankai-crm' ), $name );
}

/**
 * The send's answer when an add-on sends this email now, so Mankai sends none: skipped, with the add-on's name, and
 * not worth trying again (the review request run marks the gallery done, so the email is not sent twice once the
 * add-on lets go). A test send (to the studio) still goes: it shows Mankai's own template.
 *
 * @param string              $event_key Email event key.
 * @param array<string,mixed> $args      The send's args (is_test, force).
 * @return array<string,mixed>|null The result, or null when Mankai sends it.
 */
function mankai_email_takeover_skip( $event_key, $args = array() ) {
	if ( ! empty( $args['is_test'] ) ) {
		return null;
	}
	$key  = sanitize_key( (string) $event_key );
	$name = mankai_email_takeover_by( $key );
	if ( '' === $name ) {
		return null;
	}
	return array(
		'ok'        => false,
		'skipped'   => true,
		'retryable' => false,
		'event_key' => $key,
		'taken_by'  => $name,
		/* translators: %s: the name of the add-on that sends this email instead of Mankai, e.g. "Mankai Reach". */
		'message'   => sprintf( __( 'Not sent by Mankai: %s sends this email now.', 'mankai-crm' ), $name ),
	);
}
