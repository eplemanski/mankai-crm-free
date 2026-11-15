<?php
/**
 * Menu rows that point at one view of a page: a row may carry a `query` array (parameter => value), and it
 * only reads as the current row while the address holds those values. An empty value means the parameter
 * is absent.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the address holds the parameters a menu row asks for.
 *
 * A row with no `query` always matches, so rows that point at a whole route behave as before.
 *
 * @param array<string, mixed> $child Menu row.
 * @return bool
 */
function mankai_admin_portal_nav_child_query_matches( array $child ) {
	if ( empty( $child['query'] ) || ! is_array( $child['query'] ) ) {
		return true;
	}
	foreach ( $child['query'] as $key => $want ) {
		$key = sanitize_key( (string) $key );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the address to light a menu row; nothing is saved.
		$have = isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $key ] ) ) : '';
		if ( (string) $want !== $have ) {
			return false;
		}
	}
	return true;
}
