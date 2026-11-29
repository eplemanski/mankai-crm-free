<?php
/**
 * Stylesheets and scripts of the plugin's public widgets and pages.
 *
 * Loaded on the `/book/` services page and on a page that holds a Mankai
 * Elementor widget; never on a staff screen or in the client portal. The widget
 * handles are also what the Elementor widgets name in get_style_depends() and
 * get_script_depends(), so they are registered here for Elementor to find.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin main file used for plugins_url().
 *
 * @return string
 */
function mankai_website_plugin_file() {
	if ( defined( 'MANKAI_PORTAL_FILE' ) ) {
		return (string) MANKAI_PORTAL_FILE;
	}
	return dirname( __DIR__, 2 ) . '/mankai-crm.php';
}

/**
 * Asset cache-busting version, keyed on the shared widget stylesheet.
 *
 * @return string
 */
function mankai_website_asset_version() {
	$base = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '0';
	$path = dirname( __DIR__, 2 ) . '/assets/css/website/widgets.css';
	if ( is_readable( $path ) ) {
		return $base . '.' . (string) filemtime( $path );
	}
	return $base;
}

/**
 * Skin stylesheet slugs, in cascade order after the widget stylesheet.
 *
 * @return array<int,string>
 */
function mankai_website_skin_style_slugs() {
	return array( 'views', 'index', 'forms', 'buttons', 'edges', 'home' );
}

/**
 * Widget style handles in cascade order.
 *
 * @return array<int,string>
 */
function mankai_website_style_handles() {
	$handles = array( 'mankai-website-widgets' );
	foreach ( mankai_website_skin_style_slugs() as $slug ) {
		$handles[] = 'mankai-website-' . $slug;
	}
	return $handles;
}

/**
 * Register the widget stylesheets. Registration is cheap; enqueue is gated.
 *
 * @return void
 */
function mankai_website_register_styles() {
	$file = mankai_website_plugin_file();
	$ver  = mankai_website_asset_version();

	wp_register_style(
		'mankai-website-widgets',
		plugins_url( 'assets/css/website/widgets.css', $file ),
		array(),
		$ver
	);

	$previous = 'mankai-website-widgets';
	foreach ( mankai_website_skin_style_slugs() as $slug ) {
		$handle = 'mankai-website-' . $slug;
		wp_register_style(
			$handle,
			plugins_url( 'assets/css/website/' . $slug . '.css', $file ),
			array( $previous ),
			$ver
		);
		$previous = $handle;
	}

	wp_register_style(
		'mankai-website-shell',
		plugins_url( 'assets/css/website/shell.css', $file ),
		array( $previous ),
		$ver
	);

	wp_register_style(
		'mankai-website-motion',
		plugins_url( 'assets/css/website/motion.css', $file ),
		array(),
		$ver
	);
}

/**
 * Register the widget scripts (footer, deferred).
 *
 * @return void
 */
function mankai_website_register_scripts() {
	$file = mankai_website_plugin_file();
	$ver  = mankai_website_asset_version();

	foreach ( array( 'motion', 'nav' ) as $slug ) {
		$handle = 'mankai-website-' . $slug;
		wp_register_script(
			$handle,
			plugins_url( 'assets/js/website/' . $slug . '.js', $file ),
			array(),
			$ver,
			true
		);
		wp_script_add_data( $handle, 'strategy', 'defer' );
	}
}

/**
 * Enqueue the widget assets on the plugin's own pages and on a page with a Mankai widget.
 *
 * Staff CRM screens and the client portal never receive them.
 *
 * @return void
 */
function mankai_website_enqueue_public_assets() {
	if ( is_admin() || mankai_website_context_forbidden() ) {
		return;
	}
	if ( ! mankai_website_is_public_region_request() && ! mankai_website_public_has_crm_widget() ) {
		return;
	}

	foreach ( mankai_website_style_handles() as $handle ) {
		wp_enqueue_style( $handle );
	}
	wp_enqueue_style( 'mankai-website-shell' );
	wp_enqueue_style( 'mankai-website-motion' );
	wp_enqueue_script( 'mankai-website-motion' );
	wp_enqueue_script( 'mankai-website-nav' );
	wp_localize_script(
		'mankai-website-nav',
		'mankaiWebsiteNavWords',
		array(
			'photograph' => __( 'Photograph', 'mankai-crm' ),
			'close'      => __( 'Close', 'mankai-crm' ),
			'previous'   => __( 'Previous', 'mankai-crm' ),
			'next'       => __( 'Next', 'mankai-crm' ),
			'pause'      => __( 'Pause', 'mankai-crm' ),
			'play'       => __( 'Play', 'mankai-crm' ),
			'copyLink'   => __( 'Copy link', 'mankai-crm' ),
			'copied'     => __( 'Copied!', 'mankai-crm' ),
		)
	);
}

/**
 * Drop the widget handles if another component queued them on a portal or staff screen.
 *
 * @return void
 */
function mankai_website_dequeue_forbidden_assets() {
	if ( ! mankai_website_context_forbidden() ) {
		return;
	}
	foreach ( mankai_website_style_handles() as $handle ) {
		wp_dequeue_style( $handle );
	}
	wp_dequeue_style( 'mankai-website-shell' );
	wp_dequeue_style( 'mankai-website-motion' );
	foreach ( array( 'motion', 'nav' ) as $slug ) {
		wp_dequeue_script( 'mankai-website-' . $slug );
	}
}
