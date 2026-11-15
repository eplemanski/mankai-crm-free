<?php
/**
 * Session type colours: the hex for the colour picked on a session type, used by the calendar cards,
 * the sessions list dots and the gallery cards.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A session type's colour: the one picked on the type, else the colour the calendar has always given
 * the built-in type keys (portrait, wedding, ...), else ''.
 *
 * @param string $type_key Session type key (the session's `session_type` meta).
 * @return string Hex colour, or '' when the type has none.
 */
function mankai_portal_session_type_color_hex( $type_key ) {
	$type_key = sanitize_key( (string) $type_key );
	if ( '' === $type_key ) {
		return '';
	}

	$picked = mankai_portal_session_type_picked_color_hex( $type_key );
	if ( '' !== $picked ) {
		return $picked;
	}

	$built_in = array(
		'portrait'   => '#8b5cf6',
		'wedding'    => '#ec4899',
		'headshot'   => '#06b6d4',
		'event'      => '#f59e0b',
		'family'     => '#10b981',
		'newborn'    => '#f472b6',
		'boudoir'    => '#a855f7',
		'commercial' => '#3b82f6',
	);
	return $built_in[ $type_key ] ?? '';
}

/**
 * The hex of the colour picked on a session type in its editor.
 *
 * The type stores a palette key (mankai_portal_session_type_color_options()).
 *
 * @param string $type_key Sanitized session type key.
 * @return string Hex colour, or '' for "No color" or a type that isn't in the settings.
 */
function mankai_portal_session_type_picked_color_hex( $type_key ) {
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) || ! function_exists( 'mankai_portal_session_type_color_options' ) ) {
		return '';
	}

	$settings = mankai_portal_get_portal_foundation_settings();
	foreach ( (array) ( $settings['session_types'] ?? array() ) as $st ) {
		if ( ! is_array( $st ) || sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $type_key ) {
			continue;
		}
		$options = mankai_portal_session_type_color_options();
		$color   = mankai_portal_sanitize_session_type_color( $st['color'] ?? '' );
		return (string) ( $options[ $color ]['hex'] ?? '' );
	}
	return '';
}
