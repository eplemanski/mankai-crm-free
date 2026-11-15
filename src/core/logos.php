<?php
/**
 * Logos: the studio's own, and the bundled Mankai marks.
 *
 * Client-facing pages (portal, invoices, quotes, contracts, emails, login,
 * galleries, messages) use mankai_portal_get_client_logo_url() and show the studio
 * name (mankai_portal_get_studio_name()) when the studio has no logo, so a studio
 * never ships Mankai's mark to its clients. Mankai's own chrome (the staff CRM,
 * the WordPress admin menu, the app icon) uses the helpers that fall back to
 * the bundled marks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin-relative path for a bundled Mankai cradle mark.
 *
 * @param string $variant 'color' (default brand), 'black', or 'white'.
 * @return string
 */
function mankai_portal_get_bundled_logo_relpath( $variant = 'color' ) {
	switch ( sanitize_key( (string) $variant ) ) {
		case 'black':
			return 'assets/branding/mankai-logo-black.svg';
		case 'white':
			return 'assets/branding/mankai-logo-white.svg';
		default:
			return 'assets/branding/mankai-logo.svg';
	}
}

/**
 * Bundled Mankai brand logo shipped with the plugin. This is the canonical
 * Mankai CRM logo used throughout the system. On client-facing, white-label
 * surfaces a custom `shell.logo_url` / `logo_url_light` may override it at
 * runtime; the WordPress admin side menu never does (see
 * {@see mankai_portal_get_brand_logo_url()}).
 *
 * @param string $variant 'color', 'black', or 'white'.
 * @return string Absolute URL or empty if plugin URL is unavailable.
 */
function mankai_portal_get_bundled_default_logo_url( $variant = 'color' ) {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return '';
	}
	$rel = function_exists( 'mankai_portal_get_bundled_logo_relpath' )
		? mankai_portal_get_bundled_logo_relpath( $variant )
		: 'assets/branding/mankai-logo.svg';
	return trailingslashit( MANKAI_PORTAL_URL ) . $rel;
}

/**
 * The Mankai CRM brand logo, always. Unlike
 * {@see mankai_portal_get_logo_for_background()}, this intentionally IGNORES any
 * client/white-label logo settings so the brand mark can be used in places that
 * must always identify Mankai CRM — notably the WordPress admin side menu and
 * admin bar. There
 * is deliberately no filter here: this logo must never be overridden.
 *
 * The WP admin sidebar is dark, so this returns the white monochrome mark.
 *
 * @return string Absolute URL or empty if the plugin URL is unavailable.
 */
function mankai_portal_get_brand_logo_url() {
	return function_exists( 'mankai_portal_get_bundled_default_logo_url' )
		? mankai_portal_get_bundled_default_logo_url( 'white' )
		: '';
}

/**
 * The studio's own logo for a background, or '' when it has none.
 *
 * `logo_url` is the logo for light backgrounds and `logo_url_light` the one for
 * dark; each stands in for the other when only one is set.
 *
 * @param string $background 'light' or 'dark'.
 * @return string Escaped URL or ''.
 */
function mankai_portal_get_client_logo_url( $background = 'light' ) {
	$settings   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell      = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$dark_logo  = esc_url( (string) ( $shell['logo_url'] ?? '' ) );
	$light_logo = esc_url( (string) ( $shell['logo_url_light'] ?? '' ) );

	return 'dark' === $background ? ( $light_logo ? $light_logo : $dark_logo ) : ( $dark_logo ? $dark_logo : $light_logo );
}

/**
 * The name to show where a studio has no logo: its brand name, else the site title.
 *
 * @return string Plain text (escape at output).
 */
function mankai_portal_get_studio_name() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	return mankai_portal_get_resolved_shell_brand_text( is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array() );
}

/**
 * The studio's logo for a background, falling back to the bundled Mankai mark.
 *
 * For Mankai's own chrome. Client-facing pages use mankai_portal_get_client_logo_url().
 *
 * @param string $background 'light' for light/white backgrounds (returns dark logo),
 *                           'dark' for dark backgrounds (returns light logo with fallback).
 * @return string Logo URL or empty string.
 */
function mankai_portal_get_logo_for_background( $background = 'light' ) {
	$pick = mankai_portal_get_client_logo_url( $background );
	if ( '' !== $pick ) {
		return $pick;
	}
	return mankai_portal_get_bundled_default_logo_url( 'dark' === $background ? 'white' : 'color' );
}
