<?php
/**
 * Message context: where its chip and disclosure stylesheet loads.
 *
 * Staff threads (wp-admin, page=mankai) and the client portal print the chips, so the sheet loads on the CRM
 * screens and the portal pages, and nowhere else: not on another wp-admin screen, not on a public theme page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chip / disclosure stylesheet for portal and staff threads.
 *
 * @return void
 */
function mankai_conv_context_enqueue_assets() {
	if ( ! function_exists( 'wp_enqueue_style' ) || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	$url = function_exists( 'plugins_url' )
		? plugins_url( 'assets/css/cp-conv-context.css', MANKAI_PORTAL_FILE )
		: '/assets/css/cp-conv-context.css';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = (string) mankai_portal_get_asset_version( 'assets/css/cp-conv-context.css', $ver );
	}
	wp_enqueue_style( 'mankai-conv-context', $url, array(), $ver );
}

/**
 * Front-end hook wrapper for the context stylesheet.
 *
 * Audit A2-01. mankai_conv_context_enqueue_assets() has no context guard, and it was
 * hooked to wp_enqueue_scripts directly at priority 10001 - a priority chosen to
 * sit after the portal's theme-stripper at 9999, which has no meaning on a
 * non-portal page. Both of its own conditions are trivially true on every
 * request, so cp-conv-context.css was served on the blog index, every post,
 * search, date archives, the 404 page and the theme home page. Blog styling
 * belongs entirely to the theme.
 *
 * The guard goes on the HOOKS, not inside the function: staff-workspace.php calls
 * mankai_conv_context_enqueue_assets() directly as part of its own fallback enqueue.
 *
 * Every selector in that stylesheet is a cp-conv-* class emitted by
 * portal-components.php (the client portal Messages surface) or by
 * staff-workspace.php, both of which satisfy this predicate or run on a CRM
 * screen, so nothing that legitimately needs the sheet loses it.
 *
 * @return void
 */
function mankai_conv_context_enqueue_assets_frontend() {
	if ( function_exists( 'mankai_portal_should_enqueue_frontend_assets' )
		&& ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}
	mankai_conv_context_enqueue_assets();
}

/**
 * Admin hook wrapper for the context stylesheet.
 *
 * The hook ran on every wp-admin screen (Pages, Media, Users, Settings, Plugins ...), which have no
 * message chips. It now loads on the CRM screens and the leftover ledger pages only.
 *
 * @return void
 */
function mankai_conv_context_enqueue_assets_admin() {
	if ( function_exists( 'mankai_admin_portal_is_plugin_screen' ) && ! mankai_admin_portal_is_plugin_screen() ) {
		return;
	}
	mankai_conv_context_enqueue_assets();
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_enqueue_scripts', 'mankai_conv_context_enqueue_assets_frontend', 10001 );
	add_action( 'admin_enqueue_scripts', 'mankai_conv_context_enqueue_assets_admin' );
}
