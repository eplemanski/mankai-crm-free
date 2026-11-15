<?php
/**
 * The plugin's one diagnostic log.
 *
 * Every failure note the plugin used to send straight to PHP's error log (a webhook that could not be matched, an
 * overpayment, a PDF that failed to render, a gift card that could not be charged) goes through mankai_log()
 * instead. Nothing is written on an ordinary site. A studio that wants the notes turns one of these on:
 *
 *  - WordPress's own debug log: `define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true );` in wp-config.php.
 *    This writes the failure notes (level 'error').
 *  - The plugin's switch, which does not need WP_DEBUG: `define( 'MANKAI_DEBUG_LOG', true );`. The notes then go to
 *    the PHP error log the host has set up (the web server's error log, or wp-content/debug.log when WP_DEBUG_LOG is
 *    on as well). Only this switch also writes the routine notes (level 'debug'): a wrong coupon code a visitor
 *    typed, a repeated automation event that was skipped. WordPress's debug log on its own never fills with them.
 *
 * A site that wants only the failures (level 'error') without turning all of it on can return true for them from the
 * `mankai_log_enabled` filter.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the plugin writes log lines of a level.
 *
 * @param string $level 'error' (a failure a studio may need to trace: payments, webhooks, documents) or 'debug'
 *                      (routine input and normal skips; only the plugin's own switch writes these).
 * @return bool
 */
function mankai_log_enabled( $level = 'error' ) {
	$plugin_switch = defined( 'MANKAI_DEBUG_LOG' ) && MANKAI_DEBUG_LOG;
	$wp_debug_log  = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
	$enabled       = 'debug' === $level ? $plugin_switch : ( $plugin_switch || $wp_debug_log );
	/**
	 * Filters whether a plugin log line of this level is written.
	 *
	 * @param bool   $enabled Whether the debug log constants are on.
	 * @param string $level   'error' or 'debug'.
	 */
	return (bool) apply_filters( 'mankai_log_enabled', $enabled, (string) $level );
}

/**
 * Writes a line to the PHP error log when the plugin's log is on (see the top of this file).
 *
 * @param string $message The line, as it is written.
 * @param string $level   'error' (default) or 'debug'.
 * @return void
 */
function mankai_log( $message, $level = 'error' ) {
	if ( ! mankai_log_enabled( $level ) ) {
		return;
	}
	$message = function_exists( 'mankai_private_media_mask_text' ) ? mankai_private_media_mask_text( (string) $message ) : (string) $message; // A log is pasted into support emails: no private folder name in it.
	error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the plugin's one log call; it writes only when the debug log is switched on.
}
