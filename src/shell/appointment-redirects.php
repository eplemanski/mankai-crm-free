<?php
/**
 * Leftover staff appointment URLs fold into Sessions.
 *
 * Hub PHP is redirect-only (Prompt 36). This file is redirect-only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map leftover appointment mkportal routes to Sessions destinations.
 *
 * @param string $route_base First path segment.
 * @return array{route:string,args:array<string,string>}|null
 */
function mankai_admin_portal_appointment_route_redirect_target( $route_base ) {
	$route_base = function_exists( 'sanitize_key' )
		? sanitize_key( (string) $route_base )
		: strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $route_base ) );

	if ( 'appointments' === $route_base ) {
		return array(
			'route' => 'sessions',
			'args'  => array( 'cp_view' => 'upcoming' ),
		);
	}

	if ( 'appointment-types' === $route_base ) {
		return array(
			'route' => 'session-types',
			'args'  => array(),
		);
	}

	return null;
}

/**
 * Redirect leftover appointment staff routes when a destination exists.
 *
 * No-ops (does not fatal) when the URL helper is missing so hub callbacks
 * can still render if this file is not loaded.
 *
 * @param string $route_base First path segment.
 * @return void
 */
function mankai_admin_portal_maybe_redirect_appointment_staff_route( $route_base ) {
	$target = mankai_admin_portal_appointment_route_redirect_target( $route_base );
	if ( ! is_array( $target ) || '' === (string) ( $target['route'] ?? '' ) ) {
		return;
	}
	if ( ! function_exists( 'wp_safe_redirect' ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}

	$args = isset( $target['args'] ) && is_array( $target['args'] ) ? $target['args'] : array();
	wp_safe_redirect( mankai_admin_portal_url( $target['route'], $args ) );
	exit;
}
