<?php
/**
 * What an accepted quote became.
 *
 * An accepted quote always becomes a Session (conversion.php). Quotes accepted
 * before the Projects removal may still point at a Project post; those get no
 * link at all, never a session URL built from a project id.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 'session' when the quote's converted post is a session, otherwise ''.
 *
 * @param array<string, mixed>|null $quote        Quote row.
 * @param int                       $converted_id Converted post ID (default: the quote's `converted_to`).
 * @return string 'session' or ''.
 */
function mankai_quote_conversion_resolved_kind( $quote = null, $converted_id = 0 ) {
	$converted_id = absint( $converted_id );
	if ( $converted_id < 1 && is_array( $quote ) ) {
		$converted_id = absint( $quote['converted_to'] ?? 0 );
	}
	if ( $converted_id < 1 || ! function_exists( 'get_post_type' ) ) {
		return '';
	}
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	return get_post_type( $converted_id ) === $session_cpt ? 'session' : '';
}
