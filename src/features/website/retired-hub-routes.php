<?php
/**
 * Bookmarks of the retired Website design hub land somewhere real.
 *
 * Staff once had a Page designs tab and a Studio details tab under the Website
 * settings. Both are gone: the host theme or the page builder owns the public
 * look, and the studio details moved to Settings > General > Business
 * information. A saved link to either lands on the Website settings page when
 * the theme provides one, otherwise on the first Website content screen.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the three bookmark aliases. They only redirect, before the page starts.
 *
 * @param array<string, array<string, mixed>> $routes          Existing map.
 * @param bool                                $is_photographer Unused historical arg.
 * @return array<string, array<string, mixed>>
 */
function mankai_website_register_retired_hub_routes( $routes, $is_photographer = false ) {
	unset( $is_photographer );
	$routes = is_array( $routes ) ? $routes : array();

	$routes['website-appearance'] = array(
		'callback' => 'mankai_website_redirect_retired_hub_alias',
		'title'    => __( 'Website', 'mankai-crm' ),
		'redirect' => true,
	);
	$routes['website-demos']      = array(
		'callback' => 'mankai_website_redirect_retired_hub_alias',
		'title'    => __( 'Website', 'mankai-crm' ),
		'redirect' => true,
	);
	$routes['website-identity']   = array(
		'callback' => 'mankai_website_redirect_retired_identity_alias',
		'title'    => __( 'Business information', 'mankai-crm' ),
		'redirect' => true,
	);
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_website_register_retired_hub_routes', 6, 2 );

/**
 * Keep the three bookmark aliases out of the command palette.
 *
 * The palette lists every titled route in the map. An alias only redirects, so a
 * row for it would point at a page that no longer exists.
 *
 * @param array<int, array<string, mixed>> $items Palette items.
 * @return array<int, array<string, mixed>>
 */
function mankai_website_palette_without_retired_hub_routes( $items ) {
	if ( ! is_array( $items ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return $items;
	}
	$retired = array();
	foreach ( array( 'website-appearance', 'website-demos', 'website-identity' ) as $slug ) {
		$retired[] = (string) mankai_admin_portal_url( $slug );
	}
	return array_values(
		array_filter(
			$items,
			static function ( $item ) use ( $retired ) {
				return ! in_array( (string) ( $item['url'] ?? '' ), $retired, true );
			}
		)
	);
}
add_filter( 'mankai_crm_ux_command_palette_items', 'mankai_website_palette_without_retired_hub_routes' );

/**
 * First Website content screen still on the map, as a staff URL.
 *
 * @return string
 */
function mankai_website_content_home_url() {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$map = is_array( $map ) ? $map : array();
	foreach ( array( 'website-blog', 'website-testimonials', 'website-public-galleries', 'website-session-offerings' ) as $route ) {
		if ( isset( $map[ $route ] ) ) {
			return (string) mankai_admin_portal_url( $route );
		}
	}
	return (string) mankai_admin_portal_url( '' );
}

/**
 * Where a retired hub bookmark goes: the theme's Website settings when it has
 * them, otherwise the first Website content screen.
 *
 * @return string
 */
function mankai_website_retired_hub_target() {
	$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	if ( is_array( $map ) && isset( $map['website'] ) && function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'website', array( 'mkws' => 'pages' ) );
	}
	return mankai_website_content_home_url();
}

/**
 * Redirect a retired Page designs bookmark.
 *
 * @return void
 */
function mankai_website_redirect_retired_hub_alias() {
	$url = mankai_website_retired_hub_target();
	if ( '' !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Redirect a retired Studio details bookmark to Settings > General.
 *
 * @return void
 */
function mankai_website_redirect_retired_identity_alias() {
	$url = function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? (string) mankai_admin_portal_get_settings_tab_url( 'general' ) : '';
	if ( '' === $url ) {
		$url = mankai_website_retired_hub_target();
	}
	if ( '' !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Catch a saved `route=website` URL on a site whose theme does not register the page.
 *
 * Without this the route falls through to the Overview with a not-found flag.
 * Only a genuinely unregistered route is caught, so a theme that registers
 * `website` keeps its own screen.
 *
 * @return void
 */
function mankai_website_redirect_unregistered_hub_route() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$route = function_exists( 'mankai_admin_portal_parse_admin_route_query' ) ? (string) mankai_admin_portal_parse_admin_route_query() : '';
	if ( 'website' !== $route ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_resolve_route' ) && null !== mankai_admin_portal_resolve_route( $route ) ) {
		return;
	}
	$url = mankai_website_content_home_url();
	if ( '' !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
add_action( 'admin_init', 'mankai_website_redirect_unregistered_hub_route', 2 );
