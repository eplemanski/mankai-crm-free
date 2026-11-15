<?php
/**
 * Staff URL factory: front slug path or admin.php?page=mankai.
 *
 * Production host is MANKAI_ADMIN_PORTAL_HOST (default admin as of Phase 09).
 * Filter `mankai_admin_portal_host` can force front for tests.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_ADMIN_PORTAL_HOST' ) ) {
	define( 'MANKAI_ADMIN_PORTAL_HOST', 'admin' );
}

/**
 * Resolved staff URL host: `front` or `admin`.
 *
 * @return string
 */
function mankai_admin_portal_resolve_host() {
	$host = defined( 'MANKAI_ADMIN_PORTAL_HOST' ) ? (string) MANKAI_ADMIN_PORTAL_HOST : 'admin';
	if ( function_exists( 'apply_filters' ) ) {
		$host = (string) apply_filters( 'mankai_admin_portal_host', $host );
	}
	return ( 'admin' === $host ) ? 'admin' : 'front';
}

/**
 * Append query args. Uses add_query_arg when WordPress is loaded.
 *
 * @param string               $url  Base URL.
 * @param array<string, mixed> $args Query args (page already stripped).
 * @return string
 */
function mankai_admin_portal_url_append_args( $url, $args ) {
	if ( empty( $args ) || ! is_array( $args ) ) {
		return (string) $url;
	}
	if ( function_exists( 'add_query_arg' ) ) {
		return (string) add_query_arg( $args, (string) $url );
	}
	$sep = ( false === strpos( (string) $url, '?' ) ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( $args );
}

/**
 * Pure builder (PHPUnit). Does not call WordPress.
 *
 * $home is the site origin (home_url('/') without a forced trailing path).
 * $admin_base is admin_url( 'admin.php?page=mankai' ).
 *
 * @param string               $host       `front` or `admin`.
 * @param string               $home       Site origin, with or without trailing slash.
 * @param string               $admin_base admin.php?page=mankai URL.
 * @param string               $route      Path tail; slashes kept (do not key-sanitize the whole string).
 * @param array<string, mixed> $args       Extra query args. `page` is stripped.
 * @return string
 */
function mankai_admin_portal_build_url( $host, $home, $admin_base, $route, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	unset( $args['page'] );
	$route = trim( (string) $route, '/' );
	$host  = ( 'admin' === (string) $host ) ? 'admin' : 'front';

	if ( 'admin' === $host ) {
		$url = (string) $admin_base;
		$q   = array();
		if ( '' !== $route ) {
			$q['route'] = $route;
		}
		if ( ! empty( $args ) ) {
			$q = array_merge( $q, $args );
		}
		return mankai_admin_portal_url_append_args( $url, $q );
	}

	$slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
	$home = rtrim( (string) $home, '/' );
	$url  = $home . '/' . $slug . '/';
	if ( '' !== $route ) {
		$url = $home . '/' . $slug . '/' . $route . '/';
	}
	return mankai_admin_portal_url_append_args( $url, $args );
}

/**
 * Staff URL factory. Default host is admin.
 *
 * @param string               $route Path tail (slashes allowed).
 * @param array<string, mixed> $args  Extra query args. `page` is stripped.
 * @return string
 */
function mankai_admin_portal_url( $route = '', $args = array() ) {
	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	return mankai_admin_portal_build_url(
		mankai_admin_portal_resolve_host(),
		$home,
		$admin_base,
		$route,
		is_array( $args ) ? $args : array()
	);
}

/**
 * Edit/create URL for a session type. Stays on the editor after save.
 *
 * @param string               $key  Type key, or `new`.
 * @param array<string, mixed> $args Extra query args.
 * @return string
 */
function mankai_portal_admin_session_type_edit_url( $key, array $args = array() ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		$key = 'new';
	}
	$args = array_merge( array( 'cp_edit_st' => $key ), $args );
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'session-types', $args );
	}
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-session-types' ),
			$args
		),
		admin_url( 'admin.php' )
	);
}
