<?php
/**
 * Whether another plugin is installed, from WordPress's own list of plugins (get_plugins()), never from a guess at
 * where the plugins folder is.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a plugin's files are installed, active or not.
 *
 * @param string $plugin_file Plugin basename, e.g. fluent-smtp/fluent-smtp.php.
 * @return bool
 */
function mankai_portal_plugin_installed( $plugin_file ) {
	$plugin_file = ltrim( str_replace( chr( 92 ), '/', (string) $plugin_file ), '/' );
	if ( '' === $plugin_file || false !== strpos( $plugin_file, '..' ) ) {
		return false;
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$plugins = get_plugins();
	return is_array( $plugins ) && isset( $plugins[ $plugin_file ] );
}
