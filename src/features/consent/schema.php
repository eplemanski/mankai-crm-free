<?php
/**
 * The two consent tables: the consent log and the suppression list.
 *
 * `mankai_consent` is append-only: one row each time a person gives, confirms or withdraws their consent to marketing
 * email, with the words they saw and where it happened. `mankai_suppression` is one row per address and stream
 * (`marketing` or `all`): the addresses Mankai sends nothing on that stream to, and why (an unsubscribe, a complaint,
 * a bounce, a studio decision).
 *
 * Both are created on demand, the first time something is written (mankai_consent_schema_ready()). A read on a site
 * that never wrote anything asks nothing of the database beyond the version option (mankai_consent_schema_known()), so
 * a studio that does not use any of this sends its email exactly as before. The installer copies
 * src/features/contacts/schema.php: the version option plus a physical `SHOW TABLES LIKE` check, so a clone or a
 * partial restore heals itself. Times are UTC (gmdate()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_CONSENT_DB_VERSION' ) ) {
	define( 'MANKAI_CONSENT_DB_VERSION', '1' );
}

/**
 * Fully-qualified consent log table name.
 *
 * @return string
 */
function mankai_consent_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_consent';
}

/**
 * Fully-qualified suppression list table name.
 *
 * @return string
 */
function mankai_suppression_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_suppression';
}

/**
 * Create or upgrade both tables. Verifies physical existence, not just the version option.
 *
 * Idempotent: with both tables present and the version option set it returns at once.
 *
 * @return bool True when both tables exist after the call.
 */
function mankai_consent_schema_install() {
	global $wpdb;

	$consent     = mankai_consent_table();
	$suppression = mankai_suppression_table();

	if ( get_option( 'mankai_consent_db_version' ) === MANKAI_CONSENT_DB_VERSION
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $consent ) ) === $consent // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $suppression ) ) === $suppression ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();

	$sql_consent = "CREATE TABLE {$consent} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		email VARCHAR(191) NOT NULL DEFAULT '',
		email_hash CHAR(64) NOT NULL DEFAULT '',
		contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		lead_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		first_name VARCHAR(100) NOT NULL DEFAULT '',
		action VARCHAR(12) NOT NULL DEFAULT 'given',
		basis VARCHAR(24) NOT NULL DEFAULT '',
		source VARCHAR(40) NOT NULL DEFAULT '',
		wording TEXT NOT NULL,
		wording_version VARCHAR(40) NOT NULL DEFAULT '',
		optout_offered TINYINT(1) NOT NULL DEFAULT 0,
		topics VARCHAR(191) NOT NULL DEFAULT '',
		country CHAR(2) NOT NULL DEFAULT '',
		ip_hash CHAR(64) NOT NULL DEFAULT '',
		via VARCHAR(64) NOT NULL DEFAULT '',
		by_user BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY email_hash (email_hash),
		KEY lead_id (lead_id),
		KEY user_id (user_id),
		KEY created_at (created_at)
	) {$charset_collate};";

	$sql_suppression = "CREATE TABLE {$suppression} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		email VARCHAR(191) NOT NULL DEFAULT '',
		email_hash CHAR(64) NOT NULL DEFAULT '',
		stream VARCHAR(12) NOT NULL DEFAULT 'marketing',
		reason VARCHAR(20) NOT NULL DEFAULT '',
		source VARCHAR(40) NOT NULL DEFAULT '',
		detail VARCHAR(191) NOT NULL DEFAULT '',
		via VARCHAR(64) NOT NULL DEFAULT '',
		by_user BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY email_stream (email_hash, stream),
		KEY created_at (created_at)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql_consent );
	dbDelta( $sql_suppression );

	$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $consent ) ) === $consent ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $suppression ) ) === $suppression ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $exists ) {
		update_option( 'mankai_consent_db_version', MANKAI_CONSENT_DB_VERSION, false );
	}
	return $exists;
}

/**
 * Cheap once-per-request physical self-heal guard, for writes: creates the tables when they are missing.
 *
 * @return bool Tables usable.
 */
function mankai_consent_schema_ready() {
	static $ready = null;
	if ( true === $ready ) {
		return true;
	}
	global $wpdb;
	$consent     = mankai_consent_table();
	$suppression = mankai_suppression_table();
	$ready       = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $consent ) ) === $consent ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $suppression ) ) === $suppression ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $ready ) {
		$ready = mankai_consent_schema_install();
	}
	return $ready;
}

/**
 * Whether the tables were ever made, for reads: a site that never recorded a consent or a suppression has nothing to
 * read, so a read (every email Mankai sends asks the suppression list) costs no table query and creates nothing.
 *
 * @return bool
 */
function mankai_consent_schema_known() {
	return MANKAI_CONSENT_DB_VERSION === get_option( 'mankai_consent_db_version' );
}
