<?php
/**
 * Small stylesheets and scripts that sit at one point in the page, built through the enqueue API.
 *
 * The portal and booking routes build their markup before wp_head() runs, so critical CSS and first-paint
 * scripts cannot be enqueued without moving them. Each helper attaches the code to a handle (a handle with no
 * file for inline CSS, the plugin's file for the others), prints that handle and returns the markup WordPress
 * built, for the caller to put where it was.
 * The handle is forgotten afterwards, so a render that runs more than once in a request (a page builder or
 * SEO plugin running the shortcode again) gets the markup every time, as the literal tag did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints a stylesheet as the style element WordPress builds from a handle with no file, where the call is.
 *
 * @param string $handle Style handle, e.g. 'cp-portal-critical-mobile'.
 * @param string $css    The stylesheet.
 * @return void
 */
function mankai_portal_print_inline_style( $handle, $css ) {
	wp_register_style( $handle, false, array(), MANKAI_PORTAL_VERSION );
	wp_add_inline_style( $handle, $css );
	wp_print_styles( $handle );
	wp_deregister_style( $handle );
	$styles       = wp_styles();
	$styles->done = array_values( array_diff( $styles->done, array( $handle ) ) );
}

/**
 * Returns a stylesheet as the style element WordPress builds from a handle with no file.
 *
 * @param string $handle Style handle, e.g. 'cp-portal-critical-mobile'.
 * @param string $css    The stylesheet.
 * @return string Style element markup.
 */
function mankai_portal_inline_style_markup( $handle, $css ) {
	ob_start();
	mankai_portal_print_inline_style( $handle, $css );
	return (string) ob_get_clean();
}

/**
 * Returns a stylesheet file of the plugin as the link element WordPress builds for it, for markup that must
 * carry its stylesheet at one point in the page (a standalone screen built before wp_head() runs). Nothing
 * is returned when the file is missing.
 *
 * @param string $handle Style handle, e.g. 'cp-portal-gallery-password'.
 * @param string $rel    Path from the plugin root, e.g. 'assets/css/portal-gallery-password.css'.
 * @return string Link element markup.
 */
function mankai_portal_style_file_markup( $handle, $rel ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return '';
	}
	wp_register_style( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ) );
	ob_start();
	wp_print_styles( $handle );
	$markup = (string) ob_get_clean();
	wp_deregister_style( $handle );
	$styles       = wp_styles();
	$styles->done = array_values( array_diff( $styles->done, array( $handle ) ) );
	return $markup;
}

/**
 * Prints a script file of the plugin as the script element WordPress builds for it, where the call is (see
 * mankai_portal_script_file_markup()). Nothing prints when the file is missing.
 *
 * @param string $handle Script handle, e.g. 'cp-booking-services-scheme'.
 * @param string $rel    Path from the plugin root, e.g. 'assets/js/booking-services-scheme.js'.
 * @return void
 */
function mankai_portal_print_script_file_tag( $handle, $rel ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ), true );
	wp_print_scripts( $handle );
	wp_deregister_script( $handle );
	$scripts       = wp_scripts();
	$scripts->done = array_values( array_diff( $scripts->done, array( $handle ) ) );
}

/**
 * Returns a script file of the plugin as the script element WordPress builds for it, for code that has to run
 * at one point in the page (straight after the markup it measures) and cannot wait for the footer. The tag is
 * a plain synchronous one, with no defer or async. Nothing is returned when the file is missing.
 *
 * @param string $handle Script handle, e.g. 'cp-booking-services-scheme'.
 * @param string $rel    Path from the plugin root, e.g. 'assets/js/booking-services-scheme.js'.
 * @return string Script element markup.
 */
function mankai_portal_script_file_markup( $handle, $rel ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return '';
	}
	ob_start();
	mankai_portal_print_script_file_tag( $handle, $rel );
	return (string) ob_get_clean();
}
