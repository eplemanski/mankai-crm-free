<?php
/**
 * Web push: subscription storage, each staff member's notification preferences, and encrypted delivery to the
 * devices they turned notifications on for.
 *
 * Nothing is sent until a staff member taps Allow on a device: the browser then hands the device's push address
 * (a URL at the browser maker's push service) to device.php, and send.php posts each notification there,
 * encrypted for that device (crypto.php).
 *
 * Loaded by src/phone-app/bootstrap.php. The uninstall hook is registered first.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop the push subscription table when the studio opted into a full wipe.
 *
 * Runs before the main uninstall wipe so the option is still readable.
 *
 * @return void
 */
function mankai_portal_pro_push_uninstall() {
	global $wpdb;

	if ( ! function_exists( 'get_option' ) || ! get_option( 'mankai_portal_wipe_on_uninstall' ) ) {
		return;
	}
	if ( ! is_object( $wpdb ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table, dropped on a full wipe.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'mankai_portal_push_subscriptions' ) );
}

/**
 * Register the uninstall callback when Freemius is present.
 *
 * @return void
 */
function mankai_portal_pro_push_register_uninstall() {
	if ( ! function_exists( 'mankai_fs' ) ) {
		return;
	}
	$fs = mankai_fs();
	if ( is_object( $fs ) && method_exists( $fs, 'add_action' ) ) {
		$fs->add_action( 'after_uninstall', 'mankai_portal_pro_push_uninstall', 9 );
	}
}

/**
 * Load the push files.
 *
 * @return void
 */
function mankai_portal_pro_push_load_modules() {
	$files = array(
		'crypto.php',
		'store.php',
		'prefs.php',
		'send.php',
		'device.php',
		'events.php',
		'reminders.php',
		'events-guided-chat.php',
	);
	foreach ( $files as $file ) {
		require_once __DIR__ . '/' . $file;
	}
}

mankai_portal_pro_push_register_uninstall();
mankai_portal_pro_push_load_modules();
