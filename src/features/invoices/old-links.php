<?php
/**
 * Invoices: an old bare `/invoices/account/` address (no valid account) goes to the invoices list before anything is printed.
 *
 * The record links (`cp_invoice_account`, `cp_edit_invoice`, `/invoices/account/<id>`, ...) are answered by
 * src/app/old-links/invoices.php; this is the one old address that names no record. Loaded for the invoices route
 * (src/core/lazy-staff-map.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current MkPortal path is /invoices/account/ without a valid account post ID (e.g. /mkportal/invoices/account/).
 *
 * @return bool
 */
function mankai_portal_admin_invoices_route_is_bare_account_path() {
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' ) : '';
	if ( '' === $route ) {
		return false;
	}
	$parts = array_values( array_filter( array_map( 'trim', explode( '/', strtolower( $route ) ) ) ) );
	if ( count( $parts ) < 2 || 'invoices' !== $parts[0] || 'account' !== $parts[1] ) {
		return false;
	}
	if ( ! isset( $parts[2] ) || '' === $parts[2] ) {
		return true;
	}
	if ( ! ctype_digit( (string) $parts[2] ) ) {
		return true;
	}
	$id = absint( $parts[2] );
	return $id < 1;
}

add_action( 'admin_init', 'mankai_portal_admin_invoices_redirect_bare_account_path', 1 );

/**
 * A bare /invoices/account/ path (no valid account id) goes to the invoices list before the page starts:
 * a redirect from inside the page body can't leave, and the page was cut off after the header. Runs on
 * admin_init at 1, once the staff CRM has resolved the route (at 0, which also loads this file).
 *
 * @return void
 */
function mankai_portal_admin_invoices_redirect_bare_account_path() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( ! mankai_portal_user_can_manage_finance() || ! mankai_portal_admin_invoices_route_is_bare_account_path() ) {
		return;
	}
	wp_safe_redirect( function_exists( 'mankai_portal_get_admin_invoices_page_url' ) ? mankai_portal_get_admin_invoices_page_url() : admin_url( 'admin.php?page=mankai&route=invoices' ) );
	exit;
}
