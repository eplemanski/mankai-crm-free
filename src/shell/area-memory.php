<?php
/**
 * Each person's last page in each area (areas.php), so switching back to an area opens where they were, and the area
 * they were last in, which a global page (Settings, Account) keeps.
 *
 * User meta `mankai_area_pages` (area => array( 'route', 'args' )) and `mankai_area_current`. Saved on a staff page
 * load and through the app's `areas.remember` operation (src/app/resources/areas.php) for a page the browser draws
 * in place. Only a page of the route map with a few plain arguments is kept: never an address, a nonce or anything
 * that could send someone elsewhere when it is opened again. Written only when it changed.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_area_remember_page_load' );
add_filter( 'mankai_app_resources', 'mankai_admin_portal_area_app_resource' );

/**
 * The area the person was last in, when it is listed; Studio otherwise.
 *
 * @return string Area id.
 */
function mankai_admin_portal_area_remembered_current() {
	$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	$area = $user > 0 ? get_user_meta( $user, 'mankai_area_current', true ) : '';
	$area = is_string( $area ) ? sanitize_key( $area ) : '';
	return '' !== $area && mankai_admin_portal_area_is_listed( $area ) ? $area : 'studio';
}

/**
 * A page as it may be kept, or null when it may not: its route must be on the route map (itself or its first
 * segment), and its arguments at most 8, 200 characters in all, plain words with no nonce and no address. The
 * address's own `page` and `route` are not arguments.
 *
 * @param mixed $route Route slug.
 * @param mixed $args  Query arguments.
 * @return array{route:string,args:array<string,string>}|null
 */
function mankai_admin_portal_area_clean_page( $route, $args ) {
	$route = is_string( $route ) ? strtolower( trim( $route, '/' ) ) : null;
	if ( null === $route || 1 !== preg_match( '#^(?:[a-z0-9_-]+(?:/[a-z0-9_-]+)*)?$#', $route ) ) {
		return null;
	}
	$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	if ( ! isset( $map[ 'dashboard' === $route ? '' : $route ] ) && ! isset( $map[ explode( '/', $route )[0] ] ) ) {
		return null;
	}
	$args = is_array( $args ) ? $args : array();
	unset( $args['page'], $args['route'] );
	if ( count( $args ) > 8 ) {
		return null;
	}
	$clean = array();
	$size  = 0;
	foreach ( $args as $key => $value ) {
		$key = (string) $key;
		if ( ! is_scalar( $value ) || mankai_admin_portal_area_arg_is_refused( $key, (string) $value ) ) {
			return null;
		}
		$size += strlen( $key ) + strlen( (string) $value );
		$name  = sanitize_key( $key );
		if ( '' !== $name ) {
			$clean[ $name ] = sanitize_text_field( (string) $value );
		}
	}
	return $size > 200 ? null : array(
		'route' => $route,
		'args'  => $clean,
	);
}

/**
 * Whether an argument makes a page one never to keep: a nonce (its name ends in `nonce`, `_wpnonce`, `_ajax_nonce`)
 * or a value that is an address (`http`, `//`, `javascript:`).
 *
 * @param string $key   Argument name as sent.
 * @param string $value Its value as sent.
 * @return bool
 */
function mankai_admin_portal_area_arg_is_refused( $key, $value ) {
	if ( 1 === preg_match( '/nonce$/i', $key ) || in_array( $key, array( '_wpnonce', '_ajax_nonce' ), true ) ) {
		return true;
	}
	return 1 === preg_match( '#^\s*(?:http|//|javascript:)#i', $value );
}

/**
 * Remember a page in its own area, and that area as the current one. A global page (Settings) is not kept and
 * changes nothing. Each meta is written only when it changed.
 *
 * @param int    $user_id Person.
 * @param string $route   Route slug.
 * @param mixed  $args    Query arguments.
 * @return array{area:string,saved:bool}|null Null when the page may not be kept.
 */
function mankai_admin_portal_area_remember( $user_id, $route, $args ) {
	$user_id = (int) $user_id;
	$page    = mankai_admin_portal_area_clean_page( $route, $args );
	if ( $user_id < 1 || null === $page ) {
		return null;
	}
	$area = mankai_admin_portal_area_of_route( $page['route'] );
	if ( '' === $area ) {
		return array(
			'area'  => mankai_admin_portal_area_remembered_current(),
			'saved' => false,
		);
	}
	$area  = mankai_admin_portal_area_is_listed( $area ) ? $area : 'studio';
	$pages = get_user_meta( $user_id, 'mankai_area_pages', true );
	$pages = is_array( $pages ) ? $pages : array();
	$saved = false;
	if ( ( $pages[ $area ] ?? null ) !== $page ) {
		$pages[ $area ] = $page;
		update_user_meta( $user_id, 'mankai_area_pages', $pages );
		$saved = true;
	}
	if ( get_user_meta( $user_id, 'mankai_area_current', true ) !== $area ) {
		update_user_meta( $user_id, 'mankai_area_current', $area );
		$saved = true;
	}
	return array(
		'area'  => $area,
		'saved' => $saved,
	);
}

/**
 * On a staff CRM page load, remember its page. Not on another wp-admin page, not for someone without manage_options.
 *
 * @return void
 */
function mankai_admin_portal_area_remember_page_load() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || ! isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		return;
	}
	// A page load: it is only the person's own last page, so there is no change to protect with a nonce. Every value
	// is sanitized as it is read; mankai_admin_portal_area_clean_page() still checks each argument before it is kept.
	$args = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page load, read only to remember the person's own last page.
	mankai_admin_portal_area_remember( get_current_user_id(), (string) $GLOBALS['mankai_admin_portal_current_route'], $args );
}

/**
 * The app's `areas` resource: `remember`, a write, for a page the browser draws in place.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_admin_portal_area_app_resource( $resources ) {
	$resources          = is_array( $resources ) ? $resources : array();
	$resources['areas'] = array(
		'file' => dirname( __DIR__ ) . '/app/resources/areas.php',
		'ops'  => array(
			'remember' => array(
				'callback'   => 'mankai_app_areas_op_remember',
				'permission' => 'mankai_app_areas_may_remember',
				'args'       => array(
					'route' => array(
						'type'     => 'text',
						'required' => true,
						'max'      => 200,
					),
					'args'  => 'data',
				),
				'write'      => true,
			),
		),
	);
	return $resources;
}
