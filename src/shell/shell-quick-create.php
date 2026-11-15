<?php
/**
 * The shell's quick-create dialogs (opened from the header New menu), printed at the end of the shell by
 * mankai_admin_portal_wrap(). Each is left out on the route that prints its own copy inside `<main>` (the expenses
 * page, the clients workspace's older views, the owner routes of the registered modules).
 *
 * A page the browser draws prints nothing of its own inside `<main>`, so the shell prints every dialog there; a screen
 * that draws its own copy owns it, and the router takes the shell's copy out while that screen is shown
 * (CONTRACT.md section 5c, "Dialogs a screen owns"). With the route off the page is exactly as before.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The route whose own dialogs the shell leaves out: the active route, or none on a page the browser draws.
 *
 * @param string $active_route The route the shell is drawn for.
 * @return string
 */
function mankai_admin_portal_quick_create_owner_route( $active_route ) {
	if ( function_exists( 'mankai_app_mounted_route' ) && '' !== mankai_app_mounted_route() ) {
		return '';
	}
	return (string) $active_route;
}

/**
 * The quick-create dialogs the shell prints for a route.
 *
 * @param string $active_route    The route the shell is drawn for.
 * @param bool   $is_photographer Sessions module enabled (the New session dialog).
 * @return string Markup, escaped by each dialog's own renderer.
 */
function mankai_admin_portal_shell_quick_create_html( $active_route, $is_photographer ) {
	$owner = mankai_admin_portal_quick_create_owner_route( $active_route );
	ob_start();
	if ( ! ( function_exists( 'mankai_portal_quick_create_client_owned_by' ) ? mankai_portal_quick_create_client_owned_by( $owner ) : 'users' === $owner ) && function_exists( 'mankai_render_quick_create_client_modal' ) ) {
		mankai_render_quick_create_client_modal();
	}
	if ( 'expenses' !== $owner && function_exists( 'mankai_render_quick_create_expense_modal' ) ) {
		mankai_render_quick_create_expense_modal();
	}
	if ( function_exists( 'mankai_render_quick_create_payment_modal' ) ) {
		mankai_render_quick_create_payment_modal();
	}
	// Permanent quick-create modules (quick-create-modules-registry.php): owner routes print their own page-bound copy.
	if ( function_exists( 'mankai_portal_shell_print_fallback_quick_create_modules' ) ) {
		mankai_portal_shell_print_fallback_quick_create_modules( (string) strtok( $owner, '/' ), $is_photographer );
	}
	return (string) ob_get_clean();
}
