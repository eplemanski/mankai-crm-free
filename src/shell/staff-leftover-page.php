<?php
/**
 * The leftover wp-admin pages (`admin.php?page=cp-ledger-portal-sessions` and the rest) answer through the door.
 *
 * A GET to one of these addresses is redirected into the CRM before the page starts
 * (mankai_admin_portal_maybe_302_leftover_ledger_slug()). Only a request that is not a GET reaches the page callback,
 * and the callback of every one of them is the door, mankai_admin_portal_render_wp_admin_page(), so the page a leftover
 * address shows comes from the route map and from nowhere else: the route's own page when the browser does not draw
 * the route, a link to the CRM address when it does. No registration names a route's page function.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The route a leftover wp-admin page stands for: its `page` slug looked up in the slug map.
 *
 * @return string|null The route ('' is the Overview), or null when the request is not for a leftover page (the CRM's
 *                     own `page=mankai`, a page the map does not name).
 */
function mankai_admin_portal_leftover_page_route() {
	$page = function_exists( 'mankai_admin_portal_request_page_slug' ) ? mankai_admin_portal_request_page_slug() : '';
	if ( '' === $page || 'mankai' === $page || ! function_exists( 'mankai_admin_portal_get_slug_route_map' ) ) {
		return null;
	}
	$map = mankai_admin_portal_get_slug_route_map();
	return isset( $map[ $page ] ) && is_string( $map[ $page ] ) ? $map[ $page ] : null;
}

/**
 * Prints a leftover page: the route's own page through the route map, or a link into the CRM.
 *
 * The browser-drawn screen cannot start on a leftover address (its data and scripts are queued for the CRM's own
 * page), so a route the browser draws prints the link a GET would have been redirected to, and the page that follows
 * it (assets/js/admin-page-redirect.js) is the CRM's. A route the browser does not draw prints its PHP page, as before.
 *
 * The route's own page checks who may see it (the door's staff check is not repeated: the Documents page is open to the
 * document-templates capability too).
 *
 * @param string $route_slug Route.
 * @return void
 */
function mankai_admin_portal_render_leftover_route( $route_slug ) {
	$route_slug = (string) $route_slug;
	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( $route_slug );
	}
	$route    = function_exists( 'mankai_admin_portal_resolve_route' ) ? mankai_admin_portal_resolve_route( $route_slug ) : null;
	$callback = is_array( $route ) ? ( $route['callback'] ?? null ) : null;
	$drawn    = function_exists( 'mankai_app_route_draws' ) && mankai_app_route_draws( $route_slug );
	if ( ! $drawn && is_callable( $callback ) ) {
		call_user_func( $callback );
		return;
	}
	mankai_admin_portal_print_leftover_link( $route_slug );
}

/**
 * Prints the "Redirecting to" link of a leftover page, to the address a GET to it is redirected to.
 *
 * @param string $route_slug Route, for the fallback when the page's slug is not in the map.
 * @return void
 */
function mankai_admin_portal_print_leftover_link( $route_slug ) {
	$page = function_exists( 'mankai_admin_portal_request_page_slug' ) ? mankai_admin_portal_request_page_slug() : '';
	$get  = array();
	foreach ( mankai_request_get_names() as $key ) {
		$value = mankai_request_get_scalar( $key );
		if ( null !== $value ) {
			$get[ $key ] = $value;
		}
	}
	$url = mankai_admin_portal_map_leftover_admin_get(
		'GET',
		$page,
		$get,
		(string) home_url( '/' ),
		(string) admin_url( 'admin.php?page=mankai' ),
		mankai_admin_portal_get_slug_route_map()
	);
	if ( ! is_string( $url ) || '' === $url ) {
		$url = mankai_admin_portal_url( (string) $route_slug );
	}
	echo '<p>' . esc_html__( 'Redirecting to', 'mankai-crm' ) . ' <a data-cp-page-redirect href="' . esc_url( $url ) . '">' . esc_html__( 'the CRM', 'mankai-crm' ) . '</a>&hellip;</p>';
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}
