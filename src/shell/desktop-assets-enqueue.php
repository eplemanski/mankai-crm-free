<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff CSS enqueue map (wp-admin ledger + mkportal both use these handles):
 *
 *   Dashicons
 *   → cp-google-font-montserrat  (Google Fonts; dependency of cp-portal-shared)
 *   → cp-portal-shared     assets/css/shared.css   (--cpa-* / --crm-* tokens)
 *   → cp-portal-admin      assets/css/admin.css     (layout, .crm-*, tables, …)
 *   → cp-staff-base … cp-staff-content  assets/css/shell/staff-*.css  (the shell base sheets, in order)
 *   → cp-admin-portal-shell  (no file: the anchor every later staff sheet depends on; the all-in-one stylesheet is gone)
 *   cp-popups-dialog       assets/css/popups/dialog.css     (deps: cp-portal-admin) [P4.40 rename]
 *   cp-popups-toast        assets/css/popups/toast.css      (deps: cp-portal-admin; with toast JS) [P4.40 rename]
 *   cp-wp-modal-z-index    assets/css/cp-wp-modal-z-index.css (PS-30; after media-views / with CRM shell)
 *
 * Frontend mkportal: cp-portal-frontend-style (portal.css) loads before shared; enhanced-nav chains after shell.
 */

/**
 * PERF-001: canonical staff desktop CSS map + route chunks.
 *
 * Single source of truth for the desktop cascade lives in
 * assets/css/staff-css-bundles.json and is shared by:
 *  - the mkportal frontend renderer (route-scoped bundles or legacy cascade),
 *  - the wp-admin ledger enqueue (legacy full cascade),
 *  - the offline bundler (assets/build/bundle-staff-css.mjs -> assets/css/dist/).
 *
 * @return array{files:array<string,string>,core_handles:string[],overlay_handles:string[],routes:array<string,string[]>}|null
 */
function mankai_portal_get_staff_css_bundle_config() {
	static $config = null;
	static $loaded = false;
	if ( $loaded ) {
		return $config;
	}
	$loaded = true;
	$path   = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/staff-css-bundles.json';
	if ( ! file_exists( $path ) ) {
		return null;
	}
	$raw  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$data = $raw ? json_decode( $raw, true ) : null;
	if ( ! is_array( $data ) || empty( $data['files'] ) || ! is_array( $data['files'] ) ) {
		return null;
	}
	$config = $data;
	return $config;
}

/**
 * Full ordered desktop style map (handle => plugin-relative path).
 *
 * @return array<string, string>
 */
function mankai_portal_get_desktop_style_map() {
	$config = mankai_portal_get_staff_css_bundle_config();
	return ( $config && is_array( $config['files'] ?? null ) ) ? $config['files'] : array();
}

/**
 * Prebuilt bundle manifest (assets/css/dist/manifest.json) or null.
 *
 * @return array<string, mixed>|null
 */
function mankai_portal_get_staff_css_dist_manifest() {
	static $manifest = null;
	static $loaded   = false;
	if ( $loaded ) {
		return $manifest;
	}
	$loaded = true;
	$path   = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/dist/manifest.json';
	if ( ! file_exists( $path ) ) {
		return null;
	}
	$raw  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$data = $raw ? json_decode( $raw, true ) : null;
	if ( is_array( $data ) && ! empty( $data['core']['file'] ) && ! empty( $data['overlays']['file'] ) ) {
		$manifest = $data;
	}
	return $manifest;
}

/**
 * Whether route-scoped staff CSS bundles are enabled for this install.
 *
 * Rollback path (one release candidate): define the option
 * `mankai_portal_disable_css_bundles` (any truthy value) or return false from the
 * `mankai_portal_staff_css_bundles` filter, or delete assets/css/dist/ - all three
 * restore the legacy full per-file cascade with no other change.
 *
 * @return bool
 */
function mankai_portal_staff_css_bundles_enabled() {
	if ( get_option( 'mankai_portal_disable_css_bundles' ) ) {
		return false;
	}
	// A release zip ships no assets/css/dist/: the bundles are then built on the site (src/shell/staff-css-runtime-bundles.php).
	$runtime = function_exists( 'mankai_portal_staff_css_runtime_available' ) && mankai_portal_staff_css_runtime_available();
	if ( ! mankai_portal_get_staff_css_dist_manifest() && ! $runtime ) {
		return false;
	}
	/**
	 * Filters whether the staff shell uses prebuilt route-scoped CSS bundles.
	 *
	 * @param bool $enabled Default true when dist bundles exist.
	 */
	return (bool) apply_filters( 'mankai_portal_staff_css_bundles', true );
}

/**
 * Base route key used by staff CSS chunks (`_dashboard` when empty).
 *
 * @param string $route_slug Current route slug (may contain slashes).
 * @return string
 */
function mankai_portal_staff_css_route_key( $route_slug ) {
	$base = strtok( trim( strtolower( (string) $route_slug ), '/' ), '/' );
	// The Overview answers to the empty route and to route=dashboard; the map keys it as _dashboard.
	return ( false === $base || '' === $base || 'dashboard' === $base ) ? '_dashboard' : $base;
}

/**
 * Handles the dist chunk for THIS request already carries.
 *
 * Audit B3-12: several modules guarded a defensive enqueue with
 * wp_style_is( $handle, 'enqueued' ), which is FALSE for a handle that ships
 * inside a dist bundle rather than being separately enqueued. The guard
 * therefore never fired in bundled mode, the stylesheet was downloaded twice,
 * and the second copy landed after the bundle and won the cascade. Membership
 * of the route chunk is what actually decides, and the lookup was open-coded in
 * two places with slightly different route resolution.
 *
 * Recorded by the enqueue pass, so a late-rendering module can ask what is
 * already on the page without having to re-resolve the route slug itself -
 * the open-coded lookups this replaces each did that slightly differently.
 *
 * @param array|null $set Internal: called once by the enqueue pass.
 * @return array<int,string> Handles in the chunk ( empty when unbundled ).
 */
function mankai_portal_staff_css_route_chunk_handles( $set = null ) {
	static $handles = array();
	if ( null !== $set ) {
		$handles = array_values( (array) $set );
	}

	return $handles;
}

/**
 * Checks whether built CSS bundles exist for a staff route.
 *
 * Unknown routes and rollback (`mankai_portal_disable_css_bundles`, missing dist,
 * or the `mankai_portal_staff_css_bundles` filter) stay on the legacy per-file
 * cascade and must keep the real admin.css file.
 *
 * @param string $route_slug Staff route slug.
 * @return bool Whether the core, route, and overlay bundle files exist.
 */
function mankai_portal_staff_css_will_use_dist_bundles( $route_slug ) {
	if ( ! mankai_portal_staff_css_bundles_enabled() ) {
		return false;
	}
	return null !== mankai_portal_staff_css_bundle_sources( $route_slug, '' );
}

/**
 * The three bundles of a route with their addresses and versions: the shipped assets/css/dist/ files, or, when the
 * release ships none, the bundles built on the site (mankai_portal_staff_css_runtime_bundles()).
 *
 * @param string $route_slug Staff route slug.
 * @param string $version    Base cache-buster.
 * @return array<string,array{src:string,ver:string}>|null Style handle => bundle in load order, or null.
 */
function mankai_portal_staff_css_bundle_sources( $route_slug, $version ) {
	$manifest = mankai_portal_get_staff_css_dist_manifest();
	if ( ! $manifest ) {
		$runtime = function_exists( 'mankai_portal_staff_css_runtime_bundles' ) ? mankai_portal_staff_css_runtime_bundles( $route_slug ) : null;
		if ( null === $runtime ) {
			return null;
		}
		foreach ( $runtime as $handle => $bundle ) {
			$runtime[ $handle ] = array(
				'src' => $bundle['src'],
				'ver' => $version . '.' . $bundle['hash'],
			);
		}
		return $runtime;
	}
	$key    = mankai_portal_staff_css_route_key( $route_slug );
	$routes = ( isset( $manifest['routes'] ) && is_array( $manifest['routes'] ) ) ? $manifest['routes'] : array();
	if ( empty( $routes[ $key ]['file'] ) ) {
		return null;
	}
	$dir     = trailingslashit( MANKAI_PORTAL_DIR );
	$bundles = array(
		'mankai-staff-core'     => $manifest['core'],
		'mankai-staff-route'    => $routes[ $key ],
		'mankai-staff-overlays' => $manifest['overlays'],
	);
	foreach ( $bundles as $handle => $bundle ) {
		$rel  = (string) ( $bundle['file'] ?? '' );
		$path = $dir . $rel;
		if ( '' === $rel || ! file_exists( $path ) ) {
			return null;
		}
		$bundle_hash = (string) ( $bundle['hash'] ?? '' );

		$bundles[ $handle ] = array(
			'src' => trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			'ver' => $version . '.' . ( '' !== $bundle_hash ? $bundle_hash . '.' : '' ) . (string) filemtime( $path ),
		);
	}
	return $bundles;
}

/**
 * The shell's base sheets, in print order: they load on every staff page and on the phone app, after
 * `cp-portal-admin` and ahead of the anchor `cp-admin-portal-shell` (each depends on the one before).
 *
 * @return array<string, string> Style handle => path relative to the plugin folder.
 */
function mankai_portal_staff_base_sheets() {
	return array(
		'mankai-staff-base'         => 'assets/css/shell/staff-base.css',
		'mankai-staff-fields'       => 'assets/css/shell/staff-fields.css',
		'mankai-staff-buttons'      => 'assets/css/shell/staff-buttons.css',
		'mankai-staff-quick-create' => 'assets/css/shell/staff-quick-create.css',
		'mankai-staff-narrow'       => 'assets/css/shell/staff-narrow.css',
		'mankai-staff-content'      => 'assets/css/shell/staff-content.css',
	);
}

/**
 * Register/enqueue `cp-portal-admin`, the shell base sheets and the anchor `cp-admin-portal-shell`.
 *
 * SLS-03: when dist bundles will load for this desktop staff request,
 * `cp-portal-admin` is an empty handle (admin.css is not downloaded).
 * The base sheets (mankai_portal_staff_base_sheets()) print after it on every
 * staff request and on the phone app. `cp-admin-portal-shell` prints no file of its
 * own since the all-in-one stylesheet was dissolved (sweep 6): it depends on the
 * last base sheet, so the bundles, the setup wizard and the phone app that list it
 * print after them. See DECISIONS.md Phase 03. Mobile, unknown routes, and
 * rollback also enqueue the real admin.css.
 *
 * @param string   $route_slug         Current route slug.
 * @param string   $version            Base cache-buster.
 * @param string[] $admin_css_deps     Deps for `cp-portal-admin`.
 * @param bool     $is_mobile_surface  Mobile staff surface (always real files).
 */
function mankai_portal_enqueue_staff_base_handles( $route_slug, $version, $admin_css_deps, $is_mobile_surface = false ) {
	$dir = trailingslashit( MANKAI_PORTAL_DIR );
	$url = trailingslashit( MANKAI_PORTAL_URL );

	$gate_admin_css = ! $is_mobile_surface && mankai_portal_staff_css_will_use_dist_bundles( $route_slug );
	if ( $gate_admin_css ) {
		wp_register_style( 'mankai-portal-admin', false, $admin_css_deps, $version );
		wp_enqueue_style( 'mankai-portal-admin' );
	} else {
		$admin_css_rel  = 'assets/css/admin.css';
		$admin_css_path = $dir . $admin_css_rel;
		if ( file_exists( $admin_css_path ) ) {
			$cache_key = ( function_exists( 'mankai_portal_get_cache_key' ) ? mankai_portal_get_cache_key() : $version ) . '.' . filemtime( $admin_css_path );
			wp_enqueue_style( 'mankai-portal-admin', $url . $admin_css_rel, $admin_css_deps, $cache_key );
		}
	}

	// The shell's base rules, files since sweep 3: printed where their inline copy was, right after
	// cp-portal-admin and ahead of the anchor, which depends on the last of them.
	$base_deps = array( 'mankai-portal-admin' );
	foreach ( mankai_portal_staff_base_sheets() as $base_handle => $base_rel ) {
		if ( file_exists( $dir . $base_rel ) ) {
			wp_enqueue_style( $base_handle, $url . $base_rel, $base_deps, $version . '.' . filemtime( $dir . $base_rel ) );
			$base_deps = array( $base_handle );
		}
	}

	mankai_portal_enqueue_staff_shell_anchor( $base_deps, $version );
}

/**
 * Register and enqueue `cp-admin-portal-shell`, the handle every later staff sheet lists as a dependency.
 * It prints no file: the all-in-one stylesheet it once stood for is gone (sweep 6); its rules live in the
 * shell base sheets before it and in the core bundle after it.
 *
 * @param string[] $deps    Handles it prints after (the last of the base sheets).
 * @param string   $version Cache-buster.
 * @return void
 */
function mankai_portal_enqueue_staff_shell_anchor( $deps, $version ) {
	wp_register_style( 'mankai-admin-portal-shell', false, $deps, $version );
	wp_enqueue_style( 'mankai-admin-portal-shell' );
}

/**
 * Whether the CURRENT request actually enqueued bundled staff CSS (set by
 * mankai_portal_enqueue_staff_desktop_styles). Lets always-on single-file
 * enqueues (e.g. MiniBrain overlay CSS) skip duplicates.
 *
 * @param bool|null $set Internal: record the decision.
 * @return bool
 */
function mankai_portal_staff_css_bundles_active( $set = null ) {
	static $active = false;
	if ( null !== $set ) {
		$active = (bool) $set;
	}
	return $active;
}

/**
 * Enqueue the desktop staff cascade for an mkportal route.
 *
 * Bundled mode (default when assets/css/dist/ exists): staff-core.css +
 * route-<key>.css + staff-overlays.css, concatenated in the exact legacy
 * cascade order by the bundler. Routes without a chunk definition (e.g.
 * externally registered ones) fall back to the legacy full per-file cascade.
 *
 * @param string $route_slug Current route slug (may contain slashes).
 * @param string $version    Base cache-buster version string.
 */
function mankai_portal_enqueue_staff_desktop_styles( $route_slug, $version ) {
	$config = mankai_portal_get_staff_css_bundle_config();
	if ( ! $config ) {
		return;
	}

	$key = mankai_portal_staff_css_route_key( $route_slug );

	$dir = trailingslashit( MANKAI_PORTAL_DIR );
	$url = trailingslashit( MANKAI_PORTAL_URL );

	$bundles = mankai_portal_staff_css_bundles_enabled() ? mankai_portal_staff_css_bundle_sources( $route_slug, $version ) : null;
	if ( null !== $bundles ) {
		$prev = 'mankai-admin-portal-shell';
		foreach ( $bundles as $handle => $bundle ) {
			// SLS-03: parent handles may be empty (src false). Do not require
			// a real admin.css file on disk to be the parent stylesheet.
			wp_enqueue_style(
				$handle,
				$bundle['src'],
				array( 'mankai-portal-admin', $prev ),
				$bundle['ver']
			);
			$prev = $handle;
		}
		mankai_portal_staff_css_bundles_active( true );
		// Audit B3-12: record what this route's chunk already carries, so a
		// module rendering later can test membership instead of wp_style_is(),
		// which is false for a handle that ships inside a bundle.
		$chunk_handles = ( isset( $config['routes'][ $key ] ) && is_array( $config['routes'][ $key ] ) )
			? $config['routes'][ $key ]
			: array();
		mankai_portal_staff_css_route_chunk_handles(
			array_merge(
				is_array( $config['core_handles'] ?? null ) ? $config['core_handles'] : array(),
				is_array( $config['overlay_handles'] ?? null ) ? $config['overlay_handles'] : array(),
				$chunk_handles
			)
		);
		// SLS-04: force-enqueue after the overlay split (R14). top-nav stays
		// last in overlay_handles and is still loaded last so white pills win.
		mankai_portal_enqueue_staff_top_nav_style( $version, $prev );
		return;
	}

	mankai_portal_staff_css_bundles_active( false );
	$map   = mankai_portal_get_desktop_style_map();
	$order = mankai_portal_staff_css_unbundled_handles( $config, $key );
	$prev  = 'mankai-admin-portal-shell';
	foreach ( $order as $handle ) {
		$rel = isset( $map[ $handle ] ) ? (string) $map[ $handle ] : '';
		if ( '' === $rel ) {
			continue;
		}
		$path = $dir . $rel;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		if ( wp_style_is( $handle, 'enqueued' ) ) {
			$prev = $handle;
			continue;
		}
		wp_enqueue_style(
			$handle,
			$url . $rel,
			array( 'mankai-portal-admin', $prev ),
			$version . '.' . (string) filemtime( $path )
		);
		$prev = $handle;
	}
	mankai_portal_enqueue_staff_top_nav_style( $version, $prev );
}

/**
 * Handle order for the unbundled (per-file) staff cascade.
 *
 * Audit B3-11. The unbundled path used to iterate the whole 127-entry `files`
 * map on EVERY route, including the 45 that have a chunk definition. Measured
 * on route=sessions that is 139 printed stylesheets against production's 19 —
 * 65-78 sheets production never serves. Two consequences, both of which show up
 * as override layers elsewhere in this area:
 *
 *  1. A rule authored in, say, surfaces/clients-list.css applied on the
 *     invoices route locally and vanished once bundles were on, so local CSS
 *     debugging did not describe the shipped page. ("It looked right locally.")
 *  2. The relative order differed too, not just the count: assets/css/desktop/*
 *     sits at map indices 108-122, AFTER the popups at 81-107, but those desktop
 *     handles are members of `routes[...]` while the popups are split between
 *     `routes[...]` and `overlay_handles`. Concatenating core -> route ->
 *     overlays therefore puts desktop/* BEFORE the overlay popups, which is the
 *     opposite of raw `files` order. Iterating `files` could not reproduce the
 *     shipped cascade no matter how it was filtered.
 *
 * So the unbundled path now walks exactly the lists the bundler concatenates,
 * in exactly the bundler's order (assets/build/bundle-staff-css.mjs:204-211:
 * staff-core.css = core_handles, route-<key>.css = routes[key],
 * staff-overlays.css = overlay_handles). The two modes then differ only in
 * request count, which is what the docblock above has always claimed.
 *
 * Routes with no chunk definition keep the full map, unchanged — that is the
 * documented behaviour for externally registered routes, and there is nothing
 * else to give them. The `mankai_portal_staff_css_unbundled_full_cascade` filter
 * restores the old whole-map behaviour for every route in one line, so the
 * rollback path described on mankai_portal_staff_css_bundles_enabled() still has a
 * way back to a literally complete cascade.
 *
 * @param array<string,mixed> $config Bundle config (files/core/overlays/routes).
 * @param string              $key    Base route key for this request.
 * @return array<int,string> Handles in load order (may contain no duplicates).
 */
function mankai_portal_staff_css_unbundled_handles( $config, $key ) {
	$files = ( is_array( $config['files'] ?? null ) ) ? $config['files'] : array();
	$all   = array_keys( $files );

	$routes = ( is_array( $config['routes'] ?? null ) ) ? $config['routes'] : array();
	$chunk  = ( isset( $routes[ $key ] ) && is_array( $routes[ $key ] ) ) ? $routes[ $key ] : null;

	/**
	 * Filters whether the unbundled staff cascade prints every file in the map.
	 *
	 * Default false: print core + this route's chunk + overlays, the same set
	 * and order the dist bundles carry. True restores the pre-B3-11 behaviour
	 * of printing all 127 files on every route.
	 *
	 * @param bool   $full  Whether to print the whole map.
	 * @param string $key   Base route key.
	 */
	if ( null === $chunk || (bool) apply_filters( 'mankai_portal_staff_css_unbundled_full_cascade', false, $key ) ) {
		return $all;
	}

	$core     = ( is_array( $config['core_handles'] ?? null ) ) ? $config['core_handles'] : array();
	$overlays = ( is_array( $config['overlay_handles'] ?? null ) ) ? $config['overlay_handles'] : array();

	$order = array();
	$seen  = array();
	foreach ( array( $core, $chunk, $overlays ) as $group ) {
		foreach ( $group as $handle ) {
			$handle = (string) $handle;
			if ( '' === $handle || isset( $seen[ $handle ] ) || ! isset( $files[ $handle ] ) ) {
				continue;
			}
			$seen[ $handle ] = true;
			$order[]         = $handle;
		}
	}

	return $order;
}

/**
 * White Studio pill bar. Always last so wp_rail never falls back to the
 * black Mankai menu strip when the overlay bundle omitted top-nav.css.
 *
 * @param string $version Base cache-buster.
 * @param string $prev    Handle to load after.
 */
function mankai_portal_enqueue_staff_top_nav_style( $version, $prev ) {
	if ( wp_style_is( 'mankai-shell-top-nav', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/css/shell/top-nav.css';
	$dir  = trailingslashit( MANKAI_PORTAL_DIR );
	$path = $dir . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$deps = array( 'mankai-portal-admin' );
	if ( is_string( $prev ) && '' !== $prev ) {
		$deps[] = $prev;
	}
	wp_enqueue_style(
		'mankai-shell-top-nav',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		$deps,
		$version . '.' . (string) filemtime( $path )
	);
}

/**
 * A11Y-001: shared staff accessibility layer.
 *
 * The a11y.css file carries the skip-link, global :focus-visible tokens, and inert
 * affordances; cp-shell-a11y.js is the canonical overlay focus manager
 * (trap / restore / background inert / Escape) plus the non-drag keyboard
 * reorder utility. Loaded on the mkportal frontend (both surfaces) and the
 * wp-admin ledger.
 *
 * @param string $version Base cache-buster.
 */
function mankai_portal_enqueue_staff_a11y_layer( $version ) {
	$dir      = trailingslashit( MANKAI_PORTAL_DIR );
	$url      = trailingslashit( MANKAI_PORTAL_URL );
	$css_rel  = 'assets/css/shell/a11y.css';
	$css_path = $dir . $css_rel;
	if ( file_exists( $css_path ) && ! wp_style_is( 'mankai-shell-a11y', 'enqueued' ) ) {
		wp_enqueue_style(
			'mankai-shell-a11y',
			$url . $css_rel,
			array( 'mankai-admin-portal-shell' ),
			$version . '.' . (string) filemtime( $css_path )
		);
	}
	$js_rel  = 'assets/js/cp-shell-a11y.js';
	$js_path = $dir . $js_rel;
	if ( file_exists( $js_path ) && ! wp_script_is( 'mankai-shell-a11y', 'enqueued' ) ) {
		wp_enqueue_script(
			'mankai-shell-a11y',
			$url . $js_rel,
			array(),
			$version . '.' . (string) filemtime( $js_path ),
			true
		);
	}

	$search_rel  = 'assets/js/cp-hub-expand-search.js';
	$search_path = $dir . $search_rel;
	if ( file_exists( $search_path ) && ! wp_script_is( 'mankai-hub-expand-search', 'enqueued' ) ) {
		wp_enqueue_script(
			'mankai-hub-expand-search',
			$url . $search_rel,
			array(),
			$version . '.' . (string) filemtime( $search_path ),
			true
		);
	}
}

/**
 * Montserrat for all CRM staff + client portal surfaces that load plugin CSS.
 *
 * PERF-005: self-hosted variable-font subsets (assets/fonts/montserrat/ +
 * assets/css/foundation/fonts-montserrat.css) replace the render-blocking
 * fonts.googleapis.com request. The handle name is kept for backward
 * compatibility with every existing dependency/dequeue integration. When the
 * local files are missing the UI simply uses the system font stack; no
 * external font request is ever made.
 *
 * @return string Style handle `cp-google-font-montserrat`.
 */
function mankai_portal_enqueue_montserrat_google_font() {
	if ( wp_style_is( 'mankai-google-font-montserrat', 'enqueued' ) ) {
		return 'mankai-google-font-montserrat';
	}
	$rel  = 'assets/css/foundation/fonts-montserrat.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( file_exists( $path ) ) {
		wp_enqueue_style(
			'mankai-google-font-montserrat',
			trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			array(),
			MANKAI_PORTAL_VERSION . '.' . (string) filemtime( $path )
		);
	}
	return 'mankai-google-font-montserrat';
}

/**
 * Builds a cache key from the plugin version and stylesheet hashes.
 *
 * @return string Version string with short file hashes.
 */
function mankai_portal_get_cache_key() {
	$dir   = trailingslashit( MANKAI_PORTAL_DIR );
	$parts = array();
	foreach ( array( 'assets/css/shared.css', 'assets/css/admin.css', 'assets/css/popups/toast.css' ) as $rel ) {
		$p = $dir . $rel;
		if ( file_exists( $p ) ) {
			$parts[] = substr( md5_file( $p ), 0, 10 );
		}
	}
	$hash = $parts ? implode( '-', $parts ) : '0';
	return MANKAI_PORTAL_VERSION . '.' . $hash;
}

/**
 * Enqueues the shared design-token stylesheet.
 *
 * @param string $css_ver Version string (e.g. mankai_portal_get_cache_key() output).
 * @return bool True if shared.css was enqueued.
 */
function mankai_portal_enqueue_design_tokens_style( $css_ver ) {
	$shared_rel  = 'assets/css/shared.css';
	$shared_path = trailingslashit( MANKAI_PORTAL_DIR ) . $shared_rel;
	if ( ! file_exists( $shared_path ) ) {
		return false;
	}
	// Enqueue Montserrat best-effort, but DO NOT make the core admin stylesheet
	// cascade depend on the external Google Fonts handle: some themes / SEO /
	// performance layers dequeue Google Fonts on wp_enqueue_scripts, which would
	// orphan cp-portal-shared's dependency and cause WordPress to silently drop
	// shared.css + admin.css + every dependent handle. Decouple them.
	mankai_portal_enqueue_montserrat_google_font();
	wp_enqueue_style(
		'mankai-portal-shared',
		trailingslashit( MANKAI_PORTAL_URL ) . $shared_rel,
		array( 'dashicons' ),
		$css_ver . '.' . filemtime( $shared_path )
	);
	return true;
}

/**
 * Ensures Montserrat is loaded for ledger / MkPortal screens.
 * Primary enqueue is chained from mankai_portal_enqueue_design_tokens_style() (cp-portal-shared depends on the font).
 * Call sites keep this hook for routes that inlined CSS referenced the font before shared existed.
 */
function mankai_portal_enqueue_project_view_fonts() {
	mankai_portal_enqueue_montserrat_google_font();
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_admin_assets' );
/**
 * Enqueues staff styles and scripts on ledger portal screens.
 *
 * @param string $hook Current admin page hook suffix.
 * @return void
 */
function mankai_portal_admin_assets( $hook ) {
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		$post        = get_post();
		$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
		if ( $post && $post->post_type === $session_cpt ) {
			wp_enqueue_media();
		}
	}

	if ( false === strpos( (string) $hook, 'cp-ledger-portal' ) ) {
		return;
	}

	wp_enqueue_style( 'dashicons' );

	if ( false !== strpos( (string) $hook, 'portal-foundation' ) ) {
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
	}

	wp_enqueue_media();

	$cache_key = mankai_portal_get_cache_key();
	$css_ver   = get_transient( 'mankai_portal_just_upgraded' ) ? $cache_key . '.' . time() : $cache_key;

	mankai_portal_enqueue_design_tokens_style( $css_ver );

	$shared_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/shared.css';
	$admin_deps  = file_exists( $shared_path ) ? array( 'dashicons', 'mankai-portal-shared' ) : array( 'dashicons' );

	$style_rel  = 'assets/css/admin.css';
	$style_path = trailingslashit( MANKAI_PORTAL_DIR ) . $style_rel;
	$style_url  = trailingslashit( MANKAI_PORTAL_URL ) . $style_rel;

	if ( file_exists( $style_path ) ) {
		wp_enqueue_style( 'mankai-portal-admin', $style_url, $admin_deps, $css_ver );
	} else {
		wp_register_style( 'mankai-portal-admin', false, $admin_deps, $css_ver );
		wp_enqueue_style( 'mankai-portal-admin' );
	}

	// What these pages still need of the old inline shell stylesheet, a file since sweep 3: printed where
	// that copy was, after cp-portal-admin and ahead of the anchor.
	$ledger_rel = 'assets/css/shell/ledger-base.css';
	wp_enqueue_style( 'mankai-ledger-base', trailingslashit( MANKAI_PORTAL_URL ) . $ledger_rel, array( 'mankai-portal-admin' ), $css_ver . '.' . (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . $ledger_rel ) );

	// Same anchor as /mkportal/: every later staff sheet prints after the ledger base file, so wp-admin ledger + mkportal share entity panels, expenses, finance pickers, etc.
	mankai_portal_enqueue_staff_shell_anchor( array( 'mankai-ledger-base' ), $css_ver );

	// Desktop V2 layer (.ds-*) - loaded AFTER admin + portal shell so cascade wins naturally.
	// PERF-001: the ordered handle => file map moved to assets/css/staff-css-bundles.json
	// (one source of truth shared with the mkportal route-scoped enqueue + the bundler).
	// wp-admin keeps the legacy full cascade: it is a single legacy surface and route
	// scoping applies to /mkportal only.
	$desktop_prev = 'mankai-admin-portal-shell';
	foreach ( mankai_portal_get_desktop_style_map() as $handle => $rel ) {
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		wp_enqueue_style(
			$handle,
			trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			array( 'mankai-portal-admin', $desktop_prev ),
			$css_ver . '.' . (string) filemtime( $path )
		);
		$desktop_prev = $handle;
	}
	mankai_portal_enqueue_project_view_fonts();

	// A11Y-001: focus/skip-link/overlay primitives on the wp-admin ledger too.
	mankai_portal_enqueue_staff_a11y_layer( $css_ver );

	$script_rel  = 'assets/js/admin.js';
	$script_path = trailingslashit( MANKAI_PORTAL_DIR ) . $script_rel;
	$script_url  = trailingslashit( MANKAI_PORTAL_URL ) . $script_rel;

	// Mini calendar + slots and the contact switcher print before admin.js.
	$js_ver     = $css_ver;
	$quick_deps = function_exists( 'mankai_cal_register_quick_scripts' ) ? mankai_cal_register_quick_scripts() : array();
	if ( file_exists( $script_path ) ) {
		wp_enqueue_script( 'mankai-portal-admin', $script_url, $quick_deps, $js_ver, true );
	} else {
		wp_register_script( 'mankai-portal-admin', false, $quick_deps, $js_ver, true );
		wp_enqueue_script( 'mankai-portal-admin' );
	}

	$toast_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-toast.js';
	if ( file_exists( $toast_js_path ) ) {
		// P4.40: cp-portal-toast.css MOVED to assets/css/popups/toast.css; CSS handle renamed cp-portal-toast -> cp-popups-toast.
		$toast_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/toast.css';
		if ( file_exists( $toast_css_path ) ) {
			wp_enqueue_style(
				'mankai-popups-toast',
				trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/toast.css',
				array( 'mankai-portal-admin' ),
				$css_ver . '.' . filemtime( $toast_css_path )
			);
		}
		wp_enqueue_script( 'mankai-portal-toast', trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-toast.js', array(), $cache_key, true );
	}

	// P4.40: cp-portal-dialog.css MOVED to assets/css/popups/dialog.css; CSS handle renamed cp-portal-dialog -> cp-popups-dialog. JS handle cp-portal-dialog UNCHANGED (JS file not moved).
	$dialog_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/dialog.css';
	if ( file_exists( $dialog_css_path ) ) {
		wp_enqueue_style(
			'mankai-popups-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/dialog.css',
			array( 'mankai-portal-admin' ),
			$cache_key . '.' . filemtime( $dialog_css_path )
		);
	}
	$dialog_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-dialog.js';
	if ( file_exists( $dialog_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-dialog.js',
			array(),
			$cache_key . '.' . filemtime( $dialog_js_path ),
			false
		);
	}

	$guard_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-unsaved-guard.js';
	if ( file_exists( $guard_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-unsaved-guard',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-unsaved-guard.js',
			array( 'mankai-portal-dialog' ),
			$cache_key . '.' . filemtime( $guard_js_path ),
			false
		);
	}

	if ( function_exists( 'mankai_portal_enqueue_nav_back_script' ) ) {
		mankai_portal_enqueue_nav_back_script();
	}

	if ( function_exists( 'mankai_conv_enqueue_staff_listener' ) ) {
		mankai_conv_enqueue_staff_listener();
	}
}

add_action( 'admin_head', 'mankai_portal_dialog_fallback_inline_admin', 2 );
/**
 * Prints the dialog fallback script on staff and ledger screens.
 *
 * @return void
 */
function mankai_portal_dialog_fallback_inline_admin() {
	$page_slug = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen identity.
	$staff     = function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen();
	$ledger    = false !== strpos( $page_slug, 'cp-ledger-portal' );
	if ( ! $staff && ! $ledger ) {
		return;
	}
	if ( function_exists( 'mankai_portal_dialog_fallback_script_tag' ) ) {
		echo mankai_portal_dialog_fallback_script_tag(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a script tag around the plugin's own JS file.
	}
}

add_action( 'admin_head', 'mankai_portal_upgrade_no_cache_headers', 1 );
/**
 * Prints no-cache meta tags on staff screens right after an upgrade.
 *
 * @return void
 */
function mankai_portal_upgrade_no_cache_headers() {
	$remaining = (int) get_transient( 'mankai_portal_just_upgraded' );
	if ( ! $remaining ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ( function_exists( 'mankai_admin_portal_screen_id_is_staff' )
		? ! mankai_admin_portal_screen_id_is_staff( $screen->id )
		: false === strpos( (string) $screen->id, 'cp-ledger-portal' ) ) ) {
		return;
	}
	echo '<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">' . "\n";
	echo '<meta http-equiv="Pragma" content="no-cache">' . "\n";
	echo '<meta http-equiv="Expires" content="0">' . "\n";
	if ( $remaining <= 1 ) {
		delete_transient( 'mankai_portal_just_upgraded' );
	} else {
		set_transient( 'mankai_portal_just_upgraded', $remaining - 1, 600 );
	}
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_enqueue_wp_modal_z_index_style', 1000 );
/**
 * Enqueues the stylesheet that stacks WordPress modals above CRM chrome.
 *
 * PS-30: keeps wp.media, Thickbox and wp-link above CRM chrome when both load.
 * Runs late so `media-views` is already queued when wp_enqueue_media() ran earlier on the same request.
 *
 * @return void
 */
function mankai_portal_enqueue_wp_modal_z_index_style() {
	if ( ! is_admin() ) {
		return;
	}
	// The CRM screens only: on any other screen with a media or Thickbox modal (Plugins, Themes, the page editor) no CRM chrome needs lifting.
	if ( function_exists( 'mankai_admin_portal_is_plugin_screen' ) && ! mankai_admin_portal_is_plugin_screen() ) {
		return;
	}
	$wp_styles = wp_styles();
	$queue     = ( $wp_styles && ! empty( $wp_styles->queue ) ) ? $wp_styles->queue : array();
	$need      = false;
	if ( in_array( 'media-views', $queue, true ) || in_array( 'thickbox', $queue, true ) ) {
		$need = true;
	}
	if ( wp_style_is( 'mankai-portal-admin', 'enqueued' ) || wp_style_is( 'mankai-admin-portal-shell', 'enqueued' ) ) {
		$need = true;
	}
	if ( function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) && mankai_admin_portal_is_mankai_admin_request() ) {
		$need = true;
	}
	if ( ! $need ) {
		return;
	}
	$rel  = 'assets/css/cp-wp-modal-z-index.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$url  = trailingslashit( MANKAI_PORTAL_URL ) . $rel;
	$ver  = function_exists( 'mankai_portal_get_cache_key' ) ? mankai_portal_get_cache_key() : MANKAI_PORTAL_VERSION;
	$ver  = $ver . '.' . (string) filemtime( $path );
	$deps = array();
	if ( wp_style_is( 'media-views', 'registered' ) && in_array( 'media-views', $queue, true ) ) {
		$deps[] = 'media-views';
	}
	if ( wp_style_is( 'thickbox', 'registered' ) && in_array( 'thickbox', $queue, true ) ) {
		$deps[] = 'thickbox';
	}
	wp_enqueue_style( 'mankai-wp-modal-z-index', $url, $deps, $ver );
}
