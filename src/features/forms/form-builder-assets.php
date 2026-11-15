<?php
/**
 * Form builder: the script files it loads, on the PHP page and on the browser-drawn page, and the scripts, styles and
 * data a paid module adds to it. The PHP page prints them in place (form-builder-page.php); the browser-drawn page
 * queues them for the footer of the page load that draws the builder (the builder is an editor, reached by a page load).
 * A paid module names what it adds on the `mankai_fb_builder_app_assets` filter; nothing here names a module.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The builder's own script files, in the order they run: its helpers, the builder, then the unsaved-changes guard.
 *
 * @return array<string,string> Handle => path from the plugin folder.
 */
function mankai_fb_builder_base_scripts() {
	return array(
		'mankai-forms-builder-parts' => 'assets/js/forms-builder-parts.js',
		'mankai-forms-builder'       => 'assets/js/forms-builder.js',
		'mankai-forms-builder-guard' => 'assets/js/forms-builder-guard.js',
	);
}

/**
 * What paid modules add to the builder, each as `script` (a path from the plugin folder), optionally `style` (the same)
 * and `data` (window property => JSON-encodable data printed just before the script), plus `media` when it needs
 * WordPress's media library. Anything that is not one of these is left out.
 *
 * @return array<string,array{script:string,style:string,data:array<string,mixed>,media:bool}> Handle suffix => piece.
 */
function mankai_fb_builder_app_assets() {
	/**
	 * Scripts, styles and data paid modules add to the form builder (handle suffix => script, style, data, media).
	 *
	 * @param array<string,array<string,mixed>> $assets What is added so far.
	 */
	$all = apply_filters( 'mankai_fb_builder_app_assets', array() );
	$out = array();
	foreach ( is_array( $all ) ? $all : array() as $name => $piece ) {
		$name   = sanitize_key( (string) $name );
		$script = is_array( $piece ) ? (string) ( $piece['script'] ?? '' ) : '';
		if ( '' === $name || '' === $script || ! mankai_fb_builder_asset_path_ok( $script ) ) {
			continue;
		}
		$style = (string) ( $piece['style'] ?? '' );
		$data  = array();
		foreach ( is_array( $piece['data'] ?? null ) ? $piece['data'] : array() as $global => $value ) {
			if ( 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $global ) ) {
				$data[ (string) $global ] = $value;
			}
		}
		$out[ $name ] = array(
			'script' => $script,
			'style'  => mankai_fb_builder_asset_path_ok( $style ) ? $style : '',
			'data'   => $data,
			'media'  => ! empty( $piece['media'] ),
		);
	}
	return $out;
}

/**
 * Whether a path from the plugin folder names a readable file inside it.
 *
 * @param string $rel Path from the plugin folder.
 * @return bool
 */
function mankai_fb_builder_asset_path_ok( $rel ) {
	$rel = (string) $rel;
	return '' !== $rel
		&& false === strpos( $rel, '..' )
		&& defined( 'MANKAI_PORTAL_DIR' )
		&& is_readable( trailingslashit( MANKAI_PORTAL_DIR ) . ltrim( $rel, '/\\' ) );
}

/**
 * Queues the builder's scripts and what paid modules add, for the footer of a page load that draws the builder: the
 * paid scripts first (they register their field types and extensions as they load, before the builder starts), with
 * their data printed just before each.
 *
 * @return void
 */
function mankai_fb_enqueue_builder_app_scripts() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'mankai_app_mounted_route' ) || 'forms-edit' !== mankai_app_mounted_route() ) {
		return; // The builder's scripts load only on the page load that draws the builder.
	}
	$dir = trailingslashit( MANKAI_PORTAL_DIR );
	$url = trailingslashit( MANKAI_PORTAL_URL );
	foreach ( mankai_fb_builder_app_assets() as $name => $piece ) {
		$handle = 'mankai-fb-builder-' . $name;
		if ( '' !== $piece['style'] ) {
			wp_enqueue_style( $handle, $url . ltrim( $piece['style'], '/\\' ), array(), (string) filemtime( $dir . ltrim( $piece['style'], '/\\' ) ) );
		}
		wp_enqueue_script( $handle, $url . ltrim( $piece['script'], '/\\' ), array(), (string) filemtime( $dir . ltrim( $piece['script'], '/\\' ) ), true );
		if ( $piece['data'] ) {
			wp_add_inline_script( $handle, mankai_portal_script_globals_js( $piece['data'] ), 'before' );
		}
		if ( $piece['media'] && function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
	}
	foreach ( mankai_fb_builder_base_scripts() as $handle => $rel ) {
		wp_enqueue_script( $handle, $url . $rel, array(), (string) filemtime( $dir . $rel ), true );
	}
}
