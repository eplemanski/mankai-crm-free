<?php
/**
 * Filebase - the media usage index table ({prefix}mankai_media_refs).
 *
 * Its name, its installer, and the one check every query against it goes through. The scanners and the
 * hooks that keep the index current live in usage.php.
 *
 * The table is created when the plugin is activated (the lifecycle registry runs the installer), and again on
 * any admin request. A site where the plugin is switched on without its activation having run (a network
 * site added later, a copied database, a test site) has no table until then, so the hooks that fire on every
 * request (a deleted post, a saved post) ask `mankai_filebase_refs_table_exists()` first.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MANKAI_FILEBASE_REFS_VERSION_OPTION', 'mankai_fb_refs_schema_v' );
define( 'MANKAI_FILEBASE_REFS_BUILT_OPTION', 'mankai_fb_refs_built' );

/**
 * Refs table name.
 *
 * @return string
 */
function mankai_filebase_refs_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_media_refs';
}

/**
 * Whether the refs table is physically there. Remembered for the request once it is.
 *
 * @return bool
 */
function mankai_filebase_refs_table_exists() {
	global $wpdb;
	static $found = array();

	$table = mankai_filebase_refs_table();
	if ( empty( $found[ $table ] ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a schema check, remembered for the request once true.
		$found[ $table ] = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
	}
	return $found[ $table ];
}

/**
 * Create / upgrade the refs table. Checks the table itself, not only the version option, so a copied or
 * restored database that lost it gets it back (DATA-003).
 */
function mankai_filebase_refs_install() {
	if ( (int) get_option( MANKAI_FILEBASE_REFS_VERSION_OPTION ) >= 1 && mankai_filebase_refs_table_exists() ) {
		return;
	}
	global $wpdb;
	if ( ! function_exists( 'dbDelta' ) && file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}

	$table     = mankai_filebase_refs_table();
	$charset   = $wpdb->get_charset_collate();
	$had_table = mankai_filebase_refs_table_exists();

	dbDelta(
		"CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			attachment_id BIGINT UNSIGNED NOT NULL,
			source_type VARCHAR(20) NOT NULL,
			source_key VARCHAR(191) NOT NULL,
			source_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			context VARCHAR(64) NOT NULL DEFAULT '',
			is_url TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY att (attachment_id),
			KEY src (source_type, source_id)
		) {$charset};"
	);

	update_option( MANKAI_FILEBASE_REFS_VERSION_OPTION, 1, false );
	if ( ! $had_table ) {
		// A table made just now is empty: the index must be built again before anything trusts it.
		delete_option( MANKAI_FILEBASE_REFS_BUILT_OPTION );
	}
}
add_action( 'admin_init', 'mankai_filebase_refs_install', 5 );
