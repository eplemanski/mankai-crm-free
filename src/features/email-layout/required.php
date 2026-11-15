<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email layout builder — required content blocks, per event.
 *
 * [ELB-A] SCHEMA.md "Required blocks": the content block types an event cannot
 * render without. A template's editor refuses to remove one of its required
 * blocks (mankai_portal_email_layout_required_blocks(), in the Pro editor module, feeds the editor).
 *
 * Derivation, from the live registry rather than a hand-kept list:
 *
 *   cta   when the event's `cta_url_default` is non-empty
 *   rows  when the event's `data_rows_default` holds a row ("[]" holds none)
 *
 * except a type the event writes for itself (the conversation emails' generated blocks).
 *
 * Both registries are read — the 38 studio events from
 * mankai_portal_email_events_get_event_definitions() and the 5 `wp_*` account and
 * security templates from mankai_portal_wp_email_events_get_event_definitions().
 * The `wp_*` five never use the studio layout (SCHEMA.md "Never touch"):
 * mankai_portal_email_layout_event_bypasses() says so, and the renderer hands them
 * the default layout whatever is stored.
 */

/**
 * The live registry for one event key, from whichever registry owns it.
 *
 * @param string $event_key Event key.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_event_definition( $event_key ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	if ( '' === $event_key ) {
		return array();
	}
	if ( function_exists( 'mankai_portal_email_events_get_event_definitions' ) ) {
		$defs = mankai_portal_email_events_get_event_definitions();
		if ( isset( $defs[ $event_key ] ) && is_array( $defs[ $event_key ] ) ) {
			return $defs[ $event_key ];
		}
	}
	if ( function_exists( 'mankai_portal_wp_email_events_get_event_definitions' ) ) {
		$defs = mankai_portal_wp_email_events_get_event_definitions();
		if ( isset( $defs[ $event_key ] ) && is_array( $defs[ $event_key ] ) ) {
			return $defs[ $event_key ];
		}
	}
	return array();
}

/**
 * Whether an event bypasses the studio layout entirely.
 *
 * The five `wp_*` account and security templates keep today's fixed rendering.
 *
 * @param string $event_key Event key.
 * @return bool
 */
function mankai_portal_email_layout_event_bypasses( $event_key ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	if ( '' === $event_key ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_wp_email_events_get_event_definitions' ) ) {
		$defs = mankai_portal_wp_email_events_get_event_definitions();
		return isset( $defs[ $event_key ] );
	}
	return 0 === strpos( $event_key, 'wp_' );
}
