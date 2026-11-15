<?php
/**
 * What a screen registered from outside the free source brings with it (CONTRACT.md section 5f): its chunk, found
 * in its folder's own manifest, and the stylesheets it needs beyond its route bundle.
 *
 * - mankai_app_module_chunk(): the `chunk_url` and `chunk_file` a screen registers, from `<folder>/app/dist/`, which
 *   assets/build/bundle-app.mjs writes in the same build as the free screens.
 * - A screen's `styles` (handle, src, ver, deps): a page load of its route enqueues them in the head and marks their
 *   links `data-mankai-app-sheet`; `mankaiApp.screens[route].css` is the route bundle followed by their addresses as
 *   WordPress prints them, so the router loads them before an in-place visit and takes them away after.
 *
 * Nothing here names a module or asks about a licence.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A screen's chunk from a folder's own build: `<dir>/app/dist/manifest.json` names it. The module's manifest and the
 * free one carry the id of the build that made them (assets/build/bundle-app.mjs); when the two differ, or either has
 * none, the paid chunk would import shared chunks of another build, so the screen is not offered and the route stays
 * on its PHP page.
 *
 * @param string $dir   The folder on disk (with or without a trailing slash).
 * @param string $url   The folder's address.
 * @param string $route The screen's route.
 * @return array{chunk_url?:string,chunk_file?:string} Nothing when it is not built.
 */
function mankai_app_module_chunk( $dir, $url, $route ) {
	$dist = trailingslashit( (string) $dir ) . 'app/dist/';
	$file = $dist . 'manifest.json';
	$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a plugin file on disk.
	$rel  = is_array( $data ) && is_array( $data['screens'] ?? null ) ? ( $data['screens'][ (string) $route ] ?? '' ) : '';
	$id   = is_array( $data ) ? (string) ( $data['build'] ?? '' ) : '';
	if ( ! mankai_app_safe_rel( $rel ) || ! is_file( $dist . $rel ) || '' === $id || mankai_app_manifest()['build'] !== $id ) {
		return array();
	}
	return array(
		'chunk_url'  => trailingslashit( (string) $url ) . 'app/dist/' . $rel,
		'chunk_file' => $dist . $rel,
	);
}

/**
 * A screen's stylesheets as its registration gives them, kept only when whole.
 *
 * @param mixed $raw The registration's `styles`.
 * @return array<int,array{handle:string,src:string,ver:string,deps:string[]}>
 */
function mankai_app_screen_styles_normalize( $raw ) {
	$out = array();
	foreach ( is_array( $raw ) ? $raw : array() as $style ) {
		$handle = is_array( $style ) ? sanitize_key( (string) ( $style['handle'] ?? '' ) ) : '';
		$src    = '' !== $handle ? esc_url_raw( (string) ( $style['src'] ?? '' ) ) : '';
		if ( '' !== $src ) {
			$out[] = array(
				'handle' => $handle,
				'src'    => $src,
				'ver'    => (string) ( $style['ver'] ?? '' ),
				'deps'   => array_values( array_map( 'strval', (array) ( $style['deps'] ?? array() ) ) ),
			);
		}
	}
	return $out;
}

/**
 * A stylesheet's address as WordPress prints its link (its `ver` added, then the `style_loader_src` filter).
 *
 * @param array{handle:string,src:string,ver:string} $style A screen's stylesheet.
 * @return string
 */
function mankai_app_style_url( array $style ) {
	$src = '' !== $style['ver'] ? add_query_arg( 'ver', $style['ver'], $style['src'] ) : $style['src'];
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as WP_Styles applies it.
	return (string) apply_filters( 'style_loader_src', $src, $style['handle'] );
}

/**
 * The addresses of a screen's own stylesheets, in order.
 *
 * @param array<string,mixed> $screen A screen (mankai_app_screens()).
 * @return string[]
 */
function mankai_app_screen_style_urls( array $screen ) {
	return array_map( 'mankai_app_style_url', (array) ( $screen['styles'] ?? array() ) );
}

/**
 * The CRM route this page load is for, or null on any other wp-admin page (the CRM's router sets the route; an
 * unset one is not the Overview, whose route is '').
 *
 * @return string|null
 */
function mankai_app_page_route() {
	return isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : null;
}

/**
 * On a page load of a route the browser draws, enqueue its screen's stylesheets in the head (the screen's own
 * handles, so a module that enqueues the same file itself loads it once) and note their handles for the tag.
 *
 * @return void
 */
function mankai_app_enqueue_screen_styles() {
	$route = mankai_app_page_route();
	if ( null === $route ) {
		return; // Not a CRM page: no other wp-admin page loads the app's files.
	}
	if ( ! function_exists( 'mankai_app_route_draws' ) || ! mankai_app_route_draws( $route ) ) {
		return;
	}
	$screens = mankai_app_screens();
	$screen  = $screens[ mankai_app_screen_of_route( $route ) ] ?? array();
	foreach ( (array) ( $screen['styles'] ?? array() ) as $style ) {
		wp_enqueue_style( $style['handle'], $style['src'], $style['deps'], '' !== $style['ver'] ? $style['ver'] : false );
		$GLOBALS['mankai_app_sheet_handles'][ $style['handle'] ] = true;
	}
}

/**
 * On a page load of a route the browser draws, queue in the head the small script that hands the app the fields its
 * history entry kept (assets/js/app-fields-keep.js, shell/fields.js): it must run before wp_admin_canonical_url()'s
 * head script, which replaces the entry's state with null, so it is printed with the head's scripts.
 *
 * @return void
 */
function mankai_app_enqueue_fields_keep() {
	$route = mankai_app_page_route();
	if ( null === $route ) {
		return; // Not a CRM page: no other wp-admin page loads the app's files.
	}
	if ( ! function_exists( 'mankai_app_route_draws' ) || ! mankai_app_route_draws( $route ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$file = dirname( __DIR__, 2 ) . '/assets/js/app-fields-keep.js';
	wp_enqueue_script( 'mankai-app-fields-keep', MANKAI_PORTAL_URL . 'assets/js/app-fields-keep.js', array(), is_file( $file ) ? (string) filemtime( $file ) : false, false );
}

/**
 * Mark a screen's own stylesheet links, so the router takes them away when the next screen does not name them.
 *
 * @param string $tag    The link WordPress built.
 * @param string $handle Style handle.
 * @return string
 */
function mankai_app_style_tag( $tag, $handle ) {
	if ( empty( $GLOBALS['mankai_app_sheet_handles'][ (string) $handle ] ) ) {
		return $tag;
	}
	return (string) preg_replace( '/<link\b/', '<link data-mankai-app-sheet=""', (string) $tag, 1 );
}

add_action( 'admin_enqueue_scripts', 'mankai_app_enqueue_screen_styles', 30 );
add_action( 'admin_enqueue_scripts', 'mankai_app_enqueue_fields_keep', 30 );
add_filter( 'style_loader_tag', 'mankai_app_style_tag', 10, 2 );
