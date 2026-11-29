<?php
/**
 * The admin menu's old address, sent to the new one.
 *
 * The plugin's WordPress admin menu used to be registered under the slug `cp-ledger-portal` (sub pages
 * `cp-ledger-portal-<name>`). It is `mankai-crm-menu` (sub pages `mankai-crm-menu-<name>`) now. Bookmarks, browser
 * history, emails already sent and links saved in the database still carry the old address, so a GET request for
 * admin.php with an old `page` value is redirected to the same page under the new slug, with every other query
 * argument kept. The page the new slug lands on does the rest (the existing leftover-page redirect into the CRM).
 *
 * Permanent: the old address never stops being a link someone may have saved.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The new menu slug for an old one.
 *
 * @param string $page A `page` value from the request.
 * @return string The same page under the new slug, or an empty string when the value is not an old menu slug.
 */
function mankai_portal_menu_slug_from_old( $page ) {
	$page = strtolower( trim( (string) $page ) );
	if ( 'cp-ledger-portal' === $page ) {
		return 'mankai-crm-menu';
	}
	if ( 0 === strpos( $page, 'cp-ledger-portal-' ) && strlen( $page ) > strlen( 'cp-ledger-portal-' ) ) {
		return 'mankai-crm-menu-' . substr( $page, strlen( 'cp-ledger-portal-' ) );
	}
	return '';
}

/**
 * Where a request for an old menu address goes.
 *
 * @param string               $method     Request method.
 * @param array<string, mixed> $get        The query arguments, unslashed.
 * @param string               $admin_page The admin.php address, without a query.
 * @return string The new address with every argument kept, or an empty string when nothing is to be redirected
 *                (a POST, no `page`, or a page that is not an old menu slug).
 */
function mankai_portal_old_menu_slug_target( $method, array $get, $admin_page ) {
	if ( ! in_array( strtoupper( (string) $method ), array( 'GET', 'HEAD' ), true ) || ! isset( $get['page'] ) || ! is_string( $get['page'] ) ) {
		return '';
	}
	$new = mankai_portal_menu_slug_from_old( $get['page'] );
	if ( '' === $new ) {
		return '';
	}
	$get['page'] = $new;
	return (string) $admin_page . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * Redirects an old menu address (admin_init, before the leftover-page redirect and before WordPress checks the page).
 *
 * @return void
 */
function mankai_portal_redirect_old_menu_slug() {
	global $pagenow;
	if ( 'admin.php' !== $pagenow || ! mankai_request_has_get( 'page' ) || wp_doing_ajax() ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	$get    = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- every argument goes back out URL-encoded, to a page that checks who is asking.
	$url    = mankai_portal_old_menu_slug_target( $method, is_array( $get ) ? $get : array(), admin_url( 'admin.php' ) );
	if ( '' === $url || headers_sent() ) {
		return;
	}
	wp_safe_redirect( $url, 302 );
	exit;
}
add_action( 'admin_init', 'mankai_portal_redirect_old_menu_slug', 0 );
// wp-admin/menu.php refuses a page slug no menu registers (403) before admin_init runs, and fires this just before.
add_action( 'admin_page_access_denied', 'mankai_portal_redirect_old_menu_slug', 0 );

/**
 * A retired sub-page (mankai-crm-menu-settings, -leads, -print-products ...) has no menu entry either, so the same
 * 403 would come before the router's admin_init redirect to its screen: run that redirect here too.
 *
 * @return void
 */
function mankai_portal_redirect_retired_page_when_denied() {
	if ( function_exists( 'mankai_admin_portal_maybe_302_leftover_ledger_slug' ) ) {
		mankai_admin_portal_maybe_302_leftover_ledger_slug();
	}
}
add_action( 'admin_page_access_denied', 'mankai_portal_redirect_retired_page_when_denied', 1 );
