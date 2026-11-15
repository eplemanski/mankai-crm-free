<?php
/**
 * Booking app branding: studio identity for a full-screen, theme-less page.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Studio name, logo, theme tokens and home link for the booking app shell.
 *
 * Same problem the public gallery solves in cp_portal_gallery_view(): the page
 * renders with no theme loaded, so every piece of studio identity has to come
 * out of portal foundation settings rather than the active theme.
 *
 * Side-effect free by design - see mankai_fb_booking_app_enqueue_fonts() for the
 * webfont half, which the shell has to call on an enqueue hook.
 *
 * @param string $background Surface the brand will be painted on: 'dark' for the
 *                           app's rail (the default), 'light' for the white
 *                           content column the rail-less states use instead.
 * @return array{name:string,logo_url:string,style_attr:string,home_url:string}
 */
function mankai_fb_booking_app_brand( string $background = 'dark' ): array {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$shell    = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();

	$name = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? (string) mankai_portal_get_resolved_shell_brand_text( $shell )
		: (string) get_bloginfo( 'name' );

	// mankai_portal_get_logo_for_background() never returns empty: with no studio
	// logo configured it falls back to the bundled Mankai mark. That is correct
	// for Mankai's own chrome and wrong here - a studio that has not uploaded a
	// logo should get its own name, not a vendor's logo on its booking page. So
	// the settings are checked first and the resolver is only consulted once a
	// studio logo actually exists.
	$has_studio_logo = '' !== trim( (string) ( $shell['logo_url_light'] ?? '' ) )
		|| '' !== trim( (string) ( $shell['logo_url'] ?? '' ) );

	$logo_url = ( $has_studio_logo && function_exists( 'mankai_portal_get_logo_for_background' ) )
		? (string) mankai_portal_get_logo_for_background( 'light' === $background ? 'light' : 'dark' )
		: '';

	$style_attr = function_exists( 'mankai_portal_get_shell_style_attr' )
		? (string) mankai_portal_get_shell_style_attr()
		: '';

	return array(
		'name'       => $name,
		'logo_url'   => $logo_url,
		'style_attr' => $style_attr,
		'home_url'   => esc_url_raw( home_url( '/' ) ),
	);
}

/**
 * Self-hosted Montserrat for the booking app.
 *
 * Split out of mankai_fb_booking_app_brand() so that stays a pure lookup: this one
 * enqueues and must run on an asset hook.
 *
 * mankai_portal_enqueue_montserrat_google_font() lives in
 * src/shell/desktop-assets-enqueue.php, which PERF-003 loads only for staff
 * surfaces - never on a public frontend request, which is every booking. So the
 * helper is genuinely absent here and the "no helper, no font" branch was the
 * one that always ran: the app shipped asking for Montserrat and rendering in
 * whatever the visitor's system sans happens to be. The stylesheet is enqueued
 * directly in that case, under the same handle so the two can never double up.
 *
 * @return string Style handle, or empty when the font file is missing.
 */
function mankai_fb_booking_app_enqueue_fonts(): string {
	if ( function_exists( 'mankai_portal_enqueue_montserrat_google_font' ) ) {
		return (string) mankai_portal_enqueue_montserrat_google_font();
	}

	$handle = 'mankai-google-font-montserrat';
	if ( function_exists( 'wp_style_is' ) && wp_style_is( $handle, 'enqueued' ) ) {
		return $handle;
	}

	$rel  = 'assets/css/foundation/fonts-montserrat.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return '';
	}

	wp_enqueue_style(
		$handle,
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array(),
		MANKAI_PORTAL_VERSION . '.' . (string) filemtime( $path )
	);

	return $handle;
}
