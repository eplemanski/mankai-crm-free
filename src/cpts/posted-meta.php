<?php
/**
 * Reads of the classic editor boxes' posted fields (src/cpts/all.php), each cleaned on the line that reads it.
 *
 * The caller has verified the box's nonce and the user's right to edit the post before it calls anything here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fields a classic editor box posted (name="group[meta_key]"), each cleaned the way its type says.
 *
 * Checks the box's nonce itself. A list posted for a field that holds one value comes back as a list of cleaned
 * strings, so mankai_portal_sanitize_admin_meta_field() can refuse it. The caller finishes each value with that
 * function.
 *
 * @param string               $group        Name of the posted group (the box).
 * @param array<string,string> $field_map    Field key => type, from the admin field map.
 * @param string               $nonce_field  Name of the box's nonce field.
 * @param string               $nonce_action The box's nonce action.
 * @return array<string,mixed> Cleaned values of the fields that were posted; empty when the nonce fails.
 */
function mankai_portal_posted_admin_meta_fields( $group, array $field_map, $nonce_field, $nonce_action ) {
	$out = array();
	if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
		return $out;
	}
	foreach ( $field_map as $meta_key => $type ) {
		if ( ! isset( $_POST[ $group ][ $meta_key ] ) ) {
			continue;
		}
		if ( is_array( $_POST[ $group ][ $meta_key ] ) ) {
			$out[ $meta_key ] = map_deep( wp_unslash( $_POST[ $group ][ $meta_key ] ), 'sanitize_textarea_field' );
			continue;
		}
		switch ( $type ) {
			case 'integer':
				$out[ $meta_key ] = absint( wp_unslash( $_POST[ $group ][ $meta_key ] ) );
				break;
			case 'html':
				$out[ $meta_key ] = wp_kses_post( wp_unslash( $_POST[ $group ][ $meta_key ] ) );
				break;
			case 'textarea':
				$out[ $meta_key ] = sanitize_textarea_field( wp_unslash( $_POST[ $group ][ $meta_key ] ) );
				break;
			default:
				$out[ $meta_key ] = sanitize_text_field( wp_unslash( $_POST[ $group ][ $meta_key ] ) );
		}
	}
	return $out;
}
