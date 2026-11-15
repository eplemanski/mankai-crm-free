<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ============================================================
// Print order tracking - orders placed from gallery carts
// ============================================================

/**
 * Renders the print shop page for a logged-in client when the print module is enabled.
 *
 * @return string Print shop markup, or an empty string.
 */
function mankai_portal_shortcode_print_shop() {
	mankai_portal_set_active_route_hint( 'print_shop' );
	if ( ! is_user_logged_in() ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'print' ) ) {
		return '';
	}
	return mankai_portal_render_print_shop_page( get_current_user_id() );
}

/**
 * Renders the print orders page inside the portal shell.
 *
 * @param int $user_id Client user ID.
 * @return string Portal markup, or the orders markup when the shell wrapper is missing.
 */
function mankai_portal_render_print_shop_page( $user_id ) {
	$html = function_exists( 'mankai_portal_render_print_orders_page' )
		? mankai_portal_render_print_orders_page( $user_id )
		: '';
	return function_exists( 'mankai_portal_wrap_portal' )
		? mankai_portal_wrap_portal( $html, 0, 'print_shop' )
		: $html;
}
