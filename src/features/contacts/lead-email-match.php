<?php
/**
 * Lead lookup by email that refuses to guess.
 *
 * When several leads share an address (a family using one inbox, a re-imported client),
 * mankai_contact_find_lead_id_by_email_ci() takes the oldest. Code that writes into the lead it finds (the public contact
 * form, quote send and approval, the staff quick-book) must not pick one of several people's records,
 * so it uses this lookup: the one lead with exactly this address, or nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The only published lead whose client_email is this address (case-insensitive, no plus-stripping).
 *
 * @param string $email Email address.
 * @return int Lead ID, or 0 when none or more than one lead matches.
 */
function mankai_contact_find_unique_lead_id_by_email_ci( $email ) {
	global $wpdb;

	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return 0;
	}
	$email = strtolower( trim( (string) sanitize_email( $email ) ) );
	if ( ! is_email( $email ) ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$ids = (array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'mankai_client_email'
			WHERE p.post_type = %s AND p.post_status = 'publish'
			AND LOWER(TRIM(pm.meta_value)) = %s
			ORDER BY p.ID ASC
			LIMIT 2",
			MANKAI_PORTAL_LEAD_CPT,
			$email
		)
	);

	return 1 === count( $ids ) ? (int) $ids[0] : 0;
}
