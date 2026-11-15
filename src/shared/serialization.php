<?php
/**
 * Serialization helpers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unserialize data that came straight from the database, refusing objects.
 *
 * Audit A7-29 recorded three sites reading a raw meta_value from direct SQL.
 * Re-checked against the current tree: there is exactly ONE -
 * src/shared/activity-log.php, which reads $meta_row['meta_value'] from a
 * direct query. Every other maybe_unserialize() call in src/ goes through
 * get_post_meta(), which has already unserialized the value. At that one site
 * the bytes are unserialized exactly as written.
 * WordPress's maybe_unserialize() ends in unserialize() with no allowed_classes
 * guard, and dompdf plus the Freemius SDK are both in the autoload path - which
 * makes POP gadget chains plausible. There is no attacker write primitive into
 * these keys today, so this is defence in depth, but it costs nothing: every
 * one of these payloads is an array.
 *
 * @param mixed $data Possibly serialized value.
 * @return mixed Unserialized value with object instantiation disabled.
 */
function mankai_portal_unserialize_data_only( $data ) {
	if ( ! is_string( $data ) ) {
		return $data;
	}
	$trimmed = trim( $data );
	if ( '' === $trimmed ) {
		return $data;
	}
	if ( function_exists( 'is_serialized' ) && ! is_serialized( $trimmed ) ) {
		return $data;
	}
	$value = @unserialize( $trimmed, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return ( false === $value && 'b:0;' !== $trimmed ) ? $data : $value;
}
