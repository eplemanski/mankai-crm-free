<?php
/**
 * Staff-screen predicate: "we are in MkPortal chrome".
 *
 * WordPress is_admin() is false on the front staff host and true on page=mankai.
 * Do not use ! is_admin() to mean MkPortal.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure request-shape test (PHPUnit). No WordPress globals.
 *
 * @param bool   $is_admin          WordPress is_admin().
 * @param string $page              Sanitized $_GET['page'] or empty.
 * @param bool   $doing_ajax        wp_doing_ajax() / admin-ajax.
 * @param mixed  $portal_query_var  get_query_var( 'mankai_admin_portal' ).
 * @return bool
 */
function mankai_admin_portal_request_is_staff_screen( $is_admin, $page, $doing_ajax, $portal_query_var ) {
	if ( $doing_ajax ) {
		return false;
	}
	if ( $portal_query_var ) {
		return true;
	}
	if ( $is_admin && 'mankai' === (string) $page ) {
		return true;
	}
	return false;
}

/**
 * True on the staff CRM host: front query var or admin.php?page=mankai.
 * False on ajax, admin-post, cron, REST, leftover ledger slugs, client portal.
 *
 * @return bool
 */
function mankai_admin_portal_is_staff_screen() {
	if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
		return false;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return false;
	}
	if ( function_exists( 'wp_doing_rest' ) && wp_doing_rest() ) {
		return false;
	}

	$doing_ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
	if ( isset( $GLOBALS['pagenow'] ) && in_array( (string) $GLOBALS['pagenow'], array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		$doing_ajax = true;
	}

	$is_admin = function_exists( 'is_admin' ) && is_admin();
	$page     = '';
	if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen identity, not a form action.
		$raw = $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unslashed and sanitize_key()ed just below (guarded, so the helper runs without WordPress in tests).
		if ( function_exists( 'wp_unslash' ) ) {
			$raw = wp_unslash( $raw );
		}
		$page = function_exists( 'sanitize_key' )
			? sanitize_key( $raw )
			: (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $raw ) );
	}

	$portal_qv = function_exists( 'get_query_var' ) ? get_query_var( 'mankai_admin_portal' ) : '';

	return mankai_admin_portal_request_is_staff_screen( $is_admin, $page, $doing_ajax, $portal_qv );
}

/**
 * Current `page` query (sanitized). Empty when absent.
 *
 * @return string
 */
function mankai_admin_portal_request_page_slug() {
	if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen identity.
		return '';
	}
	$raw = $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unslashed and sanitize_key()ed just below (guarded, so the helper runs without WordPress in tests).
	if ( function_exists( 'wp_unslash' ) ) {
		$raw = wp_unslash( $raw );
	}
	return function_exists( 'sanitize_key' )
		? sanitize_key( $raw )
		: (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $raw ) );
}

/**
 * True on leftover ledger `page` slugs, or staff-screen + matching route base.
 *
 * @param string|string[] $legacy_pages Ledger page slugs still accepted.
 * @param string|string[] $route_bases  Staff route bases (first path segment).
 * @return bool
 */
function mankai_admin_portal_is_legacy_page_or_staff_route( $legacy_pages, $route_bases ) {
	$legacy_pages = array_map( 'strval', (array) $legacy_pages );
	$route_bases  = array_map( 'strval', (array) $route_bases );
	$page         = function_exists( 'mankai_admin_portal_request_page_slug' ) ? mankai_admin_portal_request_page_slug() : '';
	if ( in_array( $page, $legacy_pages, true ) ) {
		return true;
	}
	if ( ! mankai_admin_portal_is_staff_screen() ) {
		return false;
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] )
		? trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' )
		: '';
	$base  = '' === $route ? '' : strtolower( (string) explode( '/', $route )[0] );
	return in_array( $base, $route_bases, true );
}

/**
 * Screen id is the Mankai door or a leftover ledger screen (S27).
 *
 * @param string $screen_id get_current_screen()->id.
 * @return bool
 */
function mankai_admin_portal_screen_id_is_staff( $screen_id ) {
	$id = (string) $screen_id;
	return ( false !== strpos( $id, 'mankai' ) || false !== strpos( $id, 'cp-ledger-portal' ) );
}

/**
 * Pure request-shape test (PHPUnit): the plugin owns a screen when it is the CRM host or one of its leftover
 * ledger pages. No WordPress globals.
 *
 * @param bool   $is_staff_screen Result of mankai_admin_portal_is_staff_screen().
 * @param bool   $is_admin        WordPress is_admin().
 * @param string $page            Sanitized $_GET['page'] or empty.
 * @return bool
 */
function mankai_admin_portal_request_is_plugin_screen( $is_staff_screen, $is_admin, $page ) {
	return $is_staff_screen || ( $is_admin && 0 === strpos( (string) $page, 'cp-ledger-portal' ) );
}

/**
 * True on a screen the plugin owns: the CRM host (admin.php?page=mankai or the front staff host) and the
 * leftover ledger pages (admin.php?page=cp-ledger-portal*). False on every other wp-admin screen and on the
 * whole public site, where the plugin keeps its scripts, styles and markup off.
 *
 * @return bool
 */
function mankai_admin_portal_is_plugin_screen() {
	return mankai_admin_portal_request_is_plugin_screen(
		mankai_admin_portal_is_staff_screen(),
		function_exists( 'is_admin' ) && is_admin(),
		mankai_admin_portal_request_page_slug()
	);
}

/**
 * Slows WordPress's own heartbeat on CRM screens to its slowest allowed beat (every 2 minutes instead of every
 * minute). The CRM does not use it for anything but WordPress's own login-expired check, and each beat boots the
 * whole site, which counts on a small host.
 *
 * @param array<string,mixed> $settings Heartbeat settings.
 * @return array<string,mixed>
 */
function mankai_admin_portal_slow_heartbeat( $settings ) {
	if ( function_exists( 'mankai_admin_portal_is_plugin_screen' ) && mankai_admin_portal_is_plugin_screen() ) {
		$settings['interval'] = 120;
	}
	return $settings;
}
add_filter( 'heartbeat_settings', 'mankai_admin_portal_slow_heartbeat' );
