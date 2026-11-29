<?php
/**
 * Addresses of the plugin's own CSS and JS for scripts that load them themselves, and the one removal of the copies of
 * them that versions before 1.2.1 could keep in uploads.
 *
 * Every CSS and JS file loads from the plugin's own folder, with `?ver=` on its address. Versions before 1.2.1 could
 * also serve copies of them from uploads (uploads/mankai-crm-static/, later uploads/mankai-crm/static/), for hosts
 * whose cache ignores `?ver=`. The plugin no longer writes any copy of its code; a site that had copies has them
 * removed once, with their state and their background job.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of a plugin CSS or JS file for scripts that load it themselves: the file in the plugin's folder.
 *
 * @param string $rel Path from the plugin root, e.g. 'assets/js/cp-guided-chat.js'.
 * @param string $ver Version for `?ver=`; none when empty.
 * @return string
 */
function mankai_static_url( $rel, $ver = '' ) {
	$url = trailingslashit( defined( 'MANKAI_PORTAL_URL' ) ? (string) MANKAI_PORTAL_URL : '' ) . ltrim( (string) $rel, '/' );
	if ( '' !== (string) $ver ) {
		$url = add_query_arg( 'ver', rawurlencode( (string) $ver ), $url );
	}
	return $url;
}

/**
 * Once, on a site an earlier version made copies on (its state option is still there): the copies' folders in uploads,
 * their state and their background job are removed.
 *
 * @return void
 */
function mankai_static_copies_remove() {
	if ( false === get_option( 'mankai_static_mirror', false ) ) {
		return;
	}
	delete_option( 'mankai_static_mirror' );
	if ( function_exists( 'wp_unschedule_hook' ) ) {
		wp_unschedule_hook( 'mankai_static_mirror_check' );
	}
	$uploads = wp_get_upload_dir();
	if ( empty( $uploads['basedir'] ) || ! empty( $uploads['error'] ) || ! function_exists( 'mankai_portal_uninstall_remove_tree' ) ) {
		return;
	}
	$base = untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) );
	foreach ( array( $base . '/mankai-crm-static', $base . '/mankai-crm/static' ) as $dir ) {
		if ( is_dir( $dir ) ) {
			mankai_portal_uninstall_remove_tree( $dir );
		}
	}
}
add_action( 'init', 'mankai_static_copies_remove' );
