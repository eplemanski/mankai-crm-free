<?php
/**
 * Retired staff routes kept for old links and bookmarks: they only redirect.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_admin_portal_run_redirect_route', 1 );
// After the Sessions code's own early redirects for an edit or payment link (priority 1), which land on a panel.
add_action( 'admin_init', 'mankai_admin_portal_redirect_empty_route_session_address', 2 );

/**
 * Sends a retired route on before WordPress starts drawing the admin page.
 *
 * A route registered with 'redirect' => true (route=communications, the old website aliases) has a
 * callback that only redirects. Page callbacks run after the admin header has printed, too late for a
 * redirect: it fails with "headers already sent" and the page stays empty. This runs at admin_init
 * priority 1, after mankai_admin_portal_admin_init() has resolved the route and the phone gate has had its
 * turn. A route the phone app draws itself (its inbox is route=communications) stays with the phone app,
 * as it does in mankai_admin_portal_prepare_page_body().
 *
 * @return void
 */
function mankai_admin_portal_run_redirect_route() {
	if ( ! mankai_admin_portal_is_mankai_admin_request() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$route = $GLOBALS['mankai_admin_portal_current_config'] ?? null;
	if ( ! is_array( $route ) || empty( $route['redirect'] ) || ! is_callable( $route['callback'] ?? null ) ) {
		return;
	}
	$ctx = mankai_admin_portal_mobile_surface_context( (string) ( $GLOBALS['mankai_admin_portal_current_route'] ?? '' ), $route );
	if ( ! empty( $ctx['mobile_renderer'] ) || ! empty( $ctx['mobile_interstitial'] ) ) {
		return;
	}
	// A callback that decides not to redirect (a permission notice) prints from the page callback as usual.
	ob_start();
	call_user_func( $route['callback'] );
	ob_end_clean();
}

/**
 * Sends an Overview address that carries one of the Sessions page's own requests (an old link, an email) to the
 * same address on the Sessions route, before the page starts. The Overview has no page of its own for them.
 *
 * Staff on the desktop CRM only, and only while Sessions is on: the phone app's dashboard answers those requests
 * itself, and with Sessions off the address is the dashboard.
 *
 * @return void
 */
function mankai_admin_portal_redirect_empty_route_session_address() {
	if ( ! mankai_admin_portal_is_mankai_admin_request() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return;
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
		return;
	}
	require_once dirname( __DIR__ ) . '/core/request-input.php';
	$get = array();
	foreach ( wp_unslash( mankai_request_get_source() ) as $name => $value ) {
		if ( is_scalar( $value ) ) {
			$get[ (string) $name ] = (string) $value;
		}
	}
	$url = mankai_admin_portal_empty_route_session_redirect_url( (string) ( $GLOBALS['mankai_admin_portal_current_route'] ?? '' ), $get );
	if ( '' !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
