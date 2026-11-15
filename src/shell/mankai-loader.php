<?php
/**
 * Staff loader markup: the loading mark (the flower that flows into a ring) and the full-page overlay around it.
 * The mark's picture is inlined as a data: address so first paint does not wait on a second request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text of one of the loading mark's picture files (assets/img/), read once per request.
 *
 * @param string $name File name without extension: mankai-spin (the flower that flows into the ring), mankai-spin-still.
 * @return string The SVG, or '' when the file cannot be read.
 */
function mankai_portal_spin_art( $name ) {
	static $cache = array();
	if ( ! isset( $cache[ $name ] ) ) {
		$dir  = defined( 'MANKAI_PORTAL_DIR' ) ? MANKAI_PORTAL_DIR : dirname( __DIR__, 2 );
		$file = rtrim( (string) $dir, '/\\' ) . '/assets/img/' . $name . '.svg';
		$text = '';
		if ( is_readable( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own picture file, not a remote address.
			$text = trim( (string) file_get_contents( $file ) );
		}
		$cache[ $name ] = $text;
	}
	return $cache[ $name ];
}

/**
 * The flower-that-flows-into-the-ring as an image address a page can show at once. An image's animation starts when the
 * image loads, not when the page has finished loading, which an inline <svg>'s does not (any engine): the loader is on
 * screen during the load, so it has to be an image. A small mark holds the flower for less time before it flows
 * (the two numbers are the start of the flow and of the ring in assets/img/mankai-spin.svg, written by
 * assets/build/make-spin-art.mjs), because the person has already waited when it appears.
 *
 * @param string $size 'lg' or 'sm'.
 * @return string A data: address, or '' without the file.
 */
function mankai_portal_spin_art_uri( $size ) {
	$svg = mankai_portal_spin_art( 'mankai-spin' );
	if ( '' === $svg ) {
		return '';
	}
	if ( 'sm' === $size ) {
		$svg = str_replace( array( "begin='1.1s'", "begin='1.85s'" ), array( "begin='0.35s'", "begin='1.1s'" ), $svg );
	}
	return 'data:image/svg+xml,' . strtr(
		$svg,
		array(
			'%' => '%25',
			'#' => '%23',
			'<' => '%3C',
			'>' => '%3E',
			'&' => '%26',
			'"' => '%22',
		)
	);
}

/**
 * The CRM's one loading mark: the Mankai flower, sharp and still at first, then each petal flows into its own arc of a
 * three-colour ring, the leaves draw in toward the stem, and the ring goes round with its arcs stretching and pulling
 * back. Its rules are in assets/css/shell/mankai-loader-boot.css (class cp-mankai-spin, its twin for the browser-drawn
 * app is assets/js/src/app/shell/spin.js).
 *
 * 'lg' is a whole page loading (the flower holds 1.1 s), 'sm' a screen taking a moment to switch (0.35 s), 'ring' only
 * the ring, for small places. The ring turns with a CSS transform on a box around the picture, so it keeps
 * turning while the page's scripts hold the main thread.
 *
 * @param string $size     'lg', 'sm' or 'ring'.
 * @param bool   $announce Whether the mark is itself a status for screen readers (false inside a box that already is one).
 * @return string Markup, '' when the picture file is missing.
 */
function mankai_portal_spin_html( $size = 'lg', $announce = true ) {
	$size  = in_array( $size, array( 'sm', 'ring' ), true ) ? $size : 'lg';
	$attrs = $announce ? ' role="status" aria-label="' . esc_attr__( 'Loading', 'mankai-crm' ) . '"' : '';
	$open  = '<span class="cp-mankai-spin cp-mankai-spin--' . $size . '"' . $attrs . '>';
	if ( 'ring' === $size ) {
		return $open . '</span>';
	}
	$uri = mankai_portal_spin_art_uri( $size );
	if ( '' === $uri ) {
		return '';
	}
	$still = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) . 'assets/img/mankai-spin-still.svg' : '';
	// Reduced motion: the flower alone, from its file (only requested then).
	$source = '' === $still ? '' : '<source media="(prefers-reduced-motion: reduce)" srcset="' . esc_url( $still ) . '">';
	// The address is the plugin's own picture with every quote, ampersand and angle bracket percent-encoded (its own single quotes stay: they are not special in a double-quoted attribute), so it is escaped already; esc_attr() would turn each single quote into six characters.
	return $open . '<span class="cp-mankai-spin__turn"><picture>' . $source . '<img class="cp-mankai-spin__art" src="' . $uri . '" alt="" decoding="sync"></picture></span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Boot overlay HTML: white field + the loading mark, centred (the mark's motion is in mankai-loader-boot.css).
 *
 * Its rules are assets/css/shell/mankai-loader-boot.css, which is in the staff core stylesheet. That sheet is
 * linked in the page head, so it has loaded before this markup is parsed; no copy of it is printed here.
 *
 * @return string
 */
function mankai_portal_render_mankai_loader_html() {
	$mark = mankai_portal_spin_html( 'lg', false );
	if ( '' === $mark ) {
		return '';
	}

	$html  = '<div id="cp-mankai-loader" class="cp-mankai-loader is-visible" role="status" aria-live="polite" aria-label="' . esc_attr__( 'Loading', 'mankai-crm' ) . '" aria-hidden="false">';
	$html .= '<div class="cp-mankai-loader__inner">';
	$html .= $mark;
	$html .= '</div></div>';
	// The time the overlay was parsed, for the loader script's minimum-visible timing.
	$html .= wp_get_inline_script_tag( 'window.cpMankaiLoaderBootAt=Date.now();' );

	return $html;
}

/**
 * Enqueue the loader on the staff door only: its script, and its stylesheet wherever staff-core (which carries it)
 * does not print. The phone app loads no staff-core, so without this the overlay's markup would show unstyled.
 *
 * Called after the stylesheet cascade is enqueued, so mankai_portal_staff_css_bundles_active() is known.
 *
 * @return void
 */
function mankai_portal_enqueue_mankai_loader() {
	mankai_portal_enqueue_mankai_loader_style();
	mankai_portal_enqueue_mankai_loader_script();
}

/**
 * The overlay's stylesheet, for a staff page whose cascade does not already print it: the phone app, and any
 * request where it was not enqueued with the per-file cascade. Staff-core (desktop bundles) already has it.
 *
 * @return void
 */
function mankai_portal_enqueue_mankai_loader_style() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_staff_css_bundles_active' ) && mankai_portal_staff_css_bundles_active() ) {
		return;
	}
	if ( wp_style_is( 'mankai-shell-mankai-loader-boot', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/css/shell/mankai-loader-boot.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';
	wp_enqueue_style(
		'mankai-shell-mankai-loader-boot',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array( 'mankai-admin-portal-shell' ),
		$version . '.' . (string) filemtime( $path )
	);
}

/**
 * Enqueue the loader API on the staff door only.
 *
 * @return void
 */
function mankai_portal_enqueue_mankai_loader_script() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$rel  = 'assets/js/cp-mankai-loader.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';
	wp_enqueue_script(
		'mankai-loader',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array(),
		$version . '.' . (string) filemtime( $path ),
		true
	);
}
