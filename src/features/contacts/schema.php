<?php
/**
 * Canonical contact identity tables.
 *
 * `mankai_contacts` is the identity. Email is a lookup and notification attribute,
 * never the identity key: every email index here is NON-unique except the
 * per-contact uniqueness on `mankai_contact_emails (contact_id, email_hash)`, which
 * only stops the same address being attached to the same contact twice.
 *
 * Two different contacts legitimately share an address (spouses, duplicate
 * leads, a lead later given an account). A global unique index would turn that
 * into a fatal database error and, worse, would encourage silently merging a
 * stranger into an existing client's record.
 *
 * Installer copies src/core/jobs.php: version option PLUS a physical
 * `SHOW TABLES LIKE` check, so clones and partial restores self-heal (DATA-003).
 * All timestamps are UTC via gmdate().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_CONTACTS_DB_VERSION' ) ) {
	define( 'MANKAI_CONTACTS_DB_VERSION', '1' );
}

/**
 * Fully-qualified canonical contacts table name.
 *
 * @return string
 */
function mankai_contacts_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_contacts';
}

/**
 * Fully-qualified contact emails table name.
 *
 * @return string
 */
function mankai_contact_emails_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_contact_emails';
}

/**
 * Create/upgrade both contact tables. Verifies PHYSICAL existence, not just the
 * version option.
 *
 * Idempotent: a second call with both tables present and the version option set
 * returns immediately without touching the schema.
 *
 * @return bool True when both tables exist after the call.
 */
function mankai_contact_schema_install() {
	global $wpdb;

	$contacts = mankai_contacts_table();
	$emails   = mankai_contact_emails_table();

	if ( get_option( 'mankai_contacts_db_version' ) === MANKAI_CONTACTS_DB_VERSION
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $contacts ) ) === $contacts // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $emails ) ) === $emails ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();

	$sql_contacts = "CREATE TABLE {$contacts} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		wp_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		lead_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		display_name VARCHAR(191) NOT NULL DEFAULT '',
		primary_email VARCHAR(191) NOT NULL DEFAULT '',
		primary_email_hash CHAR(64) NOT NULL DEFAULT '',
		merged_into_contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY email_hash (primary_email_hash),
		KEY wp_user (wp_user_id),
		KEY `lead` (lead_id),
		KEY merged (merged_into_contact_id)
	) {$charset_collate};";

	$sql_emails = "CREATE TABLE {$emails} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		contact_id BIGINT UNSIGNED NOT NULL,
		email VARCHAR(191) NOT NULL,
		email_hash CHAR(64) NOT NULL,
		is_primary TINYINT(1) NOT NULL DEFAULT 0,
		verified_at DATETIME DEFAULT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY contact_email (contact_id, email_hash),
		KEY email_hash (email_hash),
		KEY contact (contact_id, is_primary)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		$upgrade_php = ABSPATH . 'wp-admin/includes/upgrade.php';
		if ( ! file_exists( $upgrade_php ) ) {
			return false;
		}
		require_once $upgrade_php;
	}
	dbDelta( $sql_contacts );
	dbDelta( $sql_emails );

	$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $contacts ) ) === $contacts ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $emails ) ) === $emails ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $exists ) {
		update_option( 'mankai_contacts_db_version', MANKAI_CONTACTS_DB_VERSION, false );
	}
	return $exists;
}

/**
 * Cheap once-per-request physical self-heal guard.
 *
 * @return bool Tables usable.
 */
function mankai_contact_schema_ready() {
	static $ready = null;
	if ( null !== $ready ) {
		return $ready;
	}
	global $wpdb;
	$contacts = mankai_contacts_table();
	$emails   = mankai_contact_emails_table();
	$ready    = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $contacts ) ) === $contacts ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $emails ) ) === $emails ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $ready ) {
		$ready = mankai_contact_schema_install();
	}
	return $ready;
}
