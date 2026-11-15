<?php
/**
 * The staff CSS bundles, built on the site when the plugin ships without assets/css/dist/.
 *
 * The repository keeps the bundles assets/build/bundle-staff-css.mjs writes to assets/css/dist/ (staff-core.css,
 * route-<key>.css, staff-overlays.css: each is the source files of one group of assets/css/staff-css-bundles.json,
 * concatenated in the order of its "files" map). The release zips leave that folder out, because every bundle is
 * only a copy of source files the zip already carries. Here the plugin makes the same bundles from the same files the
 * same way, the first time a staff page needs one, and keeps them in the static mirror's folder for this version
 * (src/core/static-mirror.php): uploads/mankai-crm-static/<version>/assets/css/dist/<bundle>.<hash>.css.
 *
 * - Only once the mirror's check has passed for this version (its folder can be written and is served as CSS).
 *   Until then, or when a bundle cannot be written, the page loads the same files one by one (the per-file cascade in
 *   mankai_portal_enqueue_staff_desktop_styles()), as with the rollback switches.
 * - The hash in a bundle's name changes whenever one of its files changes (path, size and modification time of each,
 *   as for every other copy in the mirror), so a cache in front of uploads never serves an old bundle; the older
 *   copy is removed when the new one is written.
 * - Relative url() addresses are made absolute (mankai_static_mirror_css()), as for the mirror's copy of a shipped
 *   bundle: fonts and images still load from the plugin folder.
 * - The bytes before that step are the bundler's bytes: tests/StaffCssRuntimeBundlesTest.php compares every bundle
 *   with assets/css/dist/manifest.json.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether bundles can be built on this site now: the static mirror is switched on and its check passed.
 *
 * @return bool
 */
function mankai_portal_staff_css_runtime_available() {
	return function_exists( 'mankai_static_mirror_active' ) && mankai_static_mirror_active();
}

/**
 * The handles of one group in bundle order: the order of the map's "files", as the bundler's orderedSubset().
 *
 * @param array<string,mixed> $config  Bundle map (assets/css/staff-css-bundles.json).
 * @param string[]            $handles The group's handles.
 * @return string[]
 */
function mankai_portal_staff_css_runtime_order( array $config, array $handles ) {
	$wanted = array_flip( array_map( 'strval', $handles ) );
	$order  = array();
	foreach ( array_keys( (array) ( $config['files'] ?? array() ) ) as $handle ) {
		if ( isset( $wanted[ (string) $handle ] ) ) {
			$order[] = (string) $handle;
		}
	}
	return $order;
}

/**
 * The three bundles a route loads, by the name the bundler gives each file, with their handles in bundle order.
 *
 * @param array<string,mixed> $config Bundle map.
 * @param string              $key    Base route key (mankai_portal_staff_css_route_key()).
 * @return array<string,string[]>|null Bundle name => handles; null when the map has no chunk for the route.
 */
function mankai_portal_staff_css_runtime_groups( array $config, $key ) {
	$routes = is_array( $config['routes'] ?? null ) ? $config['routes'] : array();
	if ( ! isset( $routes[ $key ] ) || ! is_array( $routes[ $key ] ) ) {
		return null;
	}
	return array(
		'staff-core'     => mankai_portal_staff_css_runtime_order( $config, (array) ( $config['core_handles'] ?? array() ) ),
		'route-' . ( '_dashboard' === $key ? 'dashboard' : $key ) => mankai_portal_staff_css_runtime_order( $config, $routes[ $key ] ),
		'staff-overlays' => mankai_portal_staff_css_runtime_order( $config, (array) ( $config['overlay_handles'] ?? array() ) ),
	);
}

/**
 * A bundle's CSS exactly as assets/build/bundle-staff-css.mjs writes it: per file, a marker comment, the file with its
 * byte order mark removed and Windows line endings made Unix ones, and a line break.
 *
 * @param array<string,mixed> $config  Bundle map.
 * @param string[]            $handles Handles in bundle order.
 * @return string|null Null when a mapped file is missing or cannot be read (the bundler stops there too).
 */
function mankai_portal_staff_css_runtime_css( array $config, array $handles ) {
	$dir = trailingslashit( (string) MANKAI_PORTAL_DIR );
	$css = '';
	foreach ( $handles as $handle ) {
		$rel = (string) ( $config['files'][ $handle ] ?? '' );
		if ( '' === $rel || ! is_readable( $dir . $rel ) ) {
			return null;
		}
		$src = file_get_contents( $dir . $rel ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet in the plugin folder.
		if ( false === $src ) {
			return null;
		}
		$src  = str_replace( "\r\n", "\n", (string) preg_replace( '/^\xEF\xBB\xBF/', '', $src ) );
		$css .= '/* == ' . $handle . ' :: ' . $rel . " == */\n" . $src . "\n";
	}
	return $css;
}

/**
 * The hash in a bundle's file name: changes when the group or any of its files changes.
 *
 * @param array<string,mixed> $config  Bundle map.
 * @param string              $name    Bundle name.
 * @param string[]            $handles Handles in bundle order.
 * @return string Ten hex characters, or '' when a mapped file is missing.
 */
function mankai_portal_staff_css_runtime_hash( array $config, $name, array $handles ) {
	$dir   = trailingslashit( (string) MANKAI_PORTAL_DIR );
	$parts = array( (string) $name );
	foreach ( $handles as $handle ) {
		$rel  = (string) ( $config['files'][ $handle ] ?? '' );
		$file = $dir . $rel;
		if ( '' === $rel || ! is_file( $file ) ) {
			return '';
		}
		$parts[] = $handle . '|' . $rel . '|' . (string) filemtime( $file ) . '|' . (string) filesize( $file );
	}
	return substr( md5( implode( "\n", $parts ) ), 0, 10 );
}

/**
 * One bundle in the mirror's folder, written now if it is not there yet.
 *
 * @param array<string,mixed> $config  Bundle map.
 * @param string              $name    Bundle name (staff-core, route-<key>, staff-overlays).
 * @param string[]            $handles Handles in bundle order.
 * @return array{src:string,hash:string}|null Its address and hash, or null when it cannot be served.
 */
function mankai_portal_staff_css_runtime_bundle( array $config, $name, array $handles ) {
	static $built = array();
	$hash         = mankai_portal_staff_css_runtime_hash( $config, $name, $handles );
	$base         = mankai_static_mirror_base();
	if ( '' === $hash || array() === $handles || empty( $base['dir'] ) ) {
		return null;
	}
	$rel = mankai_static_mirror_key() . '/assets/css/dist/' . $name . '.' . $hash . '.css';
	if ( ! isset( $built[ $rel ] ) ) {
		$target        = $base['dir'] . '/' . $rel;
		$built[ $rel ] = is_file( $target );
		if ( ! $built[ $rel ] ) {
			$css           = mankai_portal_staff_css_runtime_css( $config, $handles );
			$folder        = trailingslashit( (string) MANKAI_PORTAL_URL ) . 'assets/css/dist/';
			$built[ $rel ] = null !== $css && mankai_static_mirror_put( $target, mankai_static_mirror_css( $css, $folder ) );
			if ( $built[ $rel ] ) {
				mankai_static_mirror_prune( $target );
			}
		}
	}
	return $built[ $rel ] ? array(
		'src'  => $base['url'] . '/' . $rel,
		'hash' => $hash,
	) : null;
}

/**
 * The route's three bundles from the mirror's folder, built from the sources when needed.
 *
 * @param string $route_slug Route slug (may contain slashes).
 * @return array<string,array{src:string,hash:string}>|null Style handle => bundle, in load order; null when the
 *                                                          route has no chunk, the mirror is not in use, or any of
 *                                                          the three cannot be served (the page then loads the files).
 */
function mankai_portal_staff_css_runtime_bundles( $route_slug ) {
	$config = function_exists( 'mankai_portal_get_staff_css_bundle_config' ) ? mankai_portal_get_staff_css_bundle_config() : null;
	if ( ! is_array( $config ) || ! mankai_portal_staff_css_runtime_available() ) {
		return null;
	}
	$groups = mankai_portal_staff_css_runtime_groups( $config, mankai_portal_staff_css_route_key( $route_slug ) );
	if ( null === $groups ) {
		return null;
	}
	$handles = array( 'mankai-staff-core', 'mankai-staff-route', 'mankai-staff-overlays' );
	$out     = array();
	foreach ( array_keys( $groups ) as $i => $name ) {
		$bundle = mankai_portal_staff_css_runtime_bundle( $config, $name, $groups[ $name ] );
		if ( null === $bundle ) {
			return null;
		}
		$out[ $handles[ $i ] ] = $bundle;
	}
	return $out;
}
