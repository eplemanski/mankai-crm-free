<?php
/**
 * The contact that belongs to a WordPress user, remembered for the rest of the request.
 *
 * One page asks for the same user's contact a dozen times (conversations, messages, the
 * header badge). The answer only changes when a contact is created for the user, a WordPress
 * account is attached to a contact, or a contact is merged into another, and each of those
 * writes calls mankai_contact_for_wp_user_forget().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, stores or (with no key) forgets the remembered contact IDs.
 *
 * @param string   $key   Contacts table and user ID, or '' to forget everything.
 * @param int|null $value Contact ID to remember, or null to read.
 * @return int|null The remembered contact ID, or null when none is remembered.
 */
function mankai_contact_for_wp_user_memo( $key = '', $value = null ) {
	static $memo = array();
	if ( '' === $key ) {
		$memo = array();
		return null;
	}
	if ( null !== $value ) {
		$memo[ $key ] = (int) $value;
		return (int) $value;
	}
	return $memo[ $key ] ?? null;
}

/**
 * Forgets every remembered contact lookup. Call it after any write that creates a contact for a user, links a user to a contact or merges contacts.
 *
 * @return void
 */
function mankai_contact_for_wp_user_forget() {
	mankai_contact_for_wp_user_memo();
}

/**
 * The canonical contact for a WordPress user, or 0.
 *
 * @param int $user_id WP user ID.
 * @return int Contact ID or 0.
 */
function mankai_contact_for_wp_user( $user_id ) {
	global $wpdb;

	$user_id = absint( $user_id );
	if ( ! $user_id || ! mankai_contact_schema_ready() ) {
		return 0;
	}
	$table = mankai_contacts_table();
	$key   = $table . ':' . $user_id;
	$known = mankai_contact_for_wp_user_memo( $key );
	if ( null !== $known ) {
		return $known;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$id = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT id FROM %i WHERE wp_user_id = %d AND merged_into_contact_id = 0 ORDER BY id ASC LIMIT 1',
			$table,
			$user_id
		)
	);
	return mankai_contact_for_wp_user_memo( $key, $id ? (int) $id : 0 );
}
