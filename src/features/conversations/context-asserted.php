<?php
/**
 * The page context a browser sends with a chat message (the `ctx` request parameter), cleaned as it is decoded.
 *
 * The JSON is decoded by mankai_conv_context_asserted_from_raw() (conversations/context.php) and handed straight to
 * mankai_conv_context_clean_asserted(), so no decoded request value is kept before it is cleaned. Then
 * mankai_conv_context_resolve() checks what is left against what the viewer may see.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts of an asserted context the resolver reads, each sanitized for its type; anything else is dropped.
 *
 * @param mixed $value The decoded `ctx` parameter (an array, or anything json_decode() gave).
 * @return array<string, int|string> Only the keys that were sent: route, path, object_type, title, object_id.
 */
function mankai_conv_context_clean_asserted( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}
	$out = array();
	foreach ( array( 'route', 'object_type' ) as $key ) {
		if ( isset( $value[ $key ] ) && is_scalar( $value[ $key ] ) ) {
			$out[ $key ] = sanitize_key( (string) $value[ $key ] );
		}
	}
	if ( isset( $value['path'] ) && is_scalar( $value['path'] ) ) {
		$out['path'] = mankai_conv_context_sanitize_path( (string) $value['path'] );
	}
	if ( isset( $value['title'] ) && is_scalar( $value['title'] ) ) {
		$out['title'] = sanitize_text_field( (string) $value['title'] );
	}
	if ( isset( $value['object_id'] ) && is_scalar( $value['object_id'] ) ) {
		$out['object_id'] = absint( $value['object_id'] );
	}
	return $out;
}
