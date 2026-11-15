<?php
/**
 * Progressive Web App support for the staff admin host: icon helpers, the admin-ajax addresses of the manifest and
 * the service worker, and the leftovers of the old front-end paths. The manifest and service worker bodies and
 * their registration on CRM pages are in pwa-registration.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL of a bundled PWA icon: a square PNG in assets/pwa/ (icon-512.png, icon-192.png, or the full-bleed
 * icon-maskable-512.png). Chrome requires real large icons - WP's default w-logo is too small for desktop
 * install. A name that is not there gets icon-512.png.
 *
 * @param string $file File name in assets/pwa/.
 * @return string Empty if no icon file is there.
 */
function mankai_admin_portal_pwa_bundled_icon_url( $file = 'icon-512.png' ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return '';
	}
	foreach ( array( basename( (string) $file ), 'icon-512.png' ) as $name ) {
		$rel = 'assets/pwa/' . $name;
		if ( is_readable( plugin_dir_path( MANKAI_PORTAL_FILE ) . $rel ) ) {
			return plugins_url( $rel, MANKAI_PORTAL_FILE );
		}
	}
	return '';
}

/**
 * Site icon attachment dimensions [ width, height ] or null.
 *
 * @return int[]|null
 */
function mankai_admin_portal_pwa_site_icon_dimensions() {
	$id = (int) get_option( 'site_icon' );
	if ( ! $id ) {
		return null;
	}
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return null;
	}
	return array( (int) $meta['width'], (int) $meta['height'] );
}

/**
 * MIME type for site icon attachment (manifest must match file for Chrome).
 *
 * @return string
 */
function mankai_admin_portal_pwa_site_icon_mime() {
	$id = (int) get_option( 'site_icon' );
	if ( ! $id ) {
		return 'image/png';
	}
	$mime = get_post_mime_type( $id );
	if ( $mime && 0 === strpos( $mime, 'image/' ) ) {
		return $mime;
	}
	return 'image/png';
}

/**
 * Build manifest icons: prefer a large enough Customizer site icon; otherwise bundled PNG.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_pwa_manifest_icons() {
	$bundled = mankai_admin_portal_pwa_bundled_icon_url();
	$dims    = mankai_admin_portal_pwa_site_icon_dimensions();
	$w       = $dims[0] ?? 0;
	$h       = $dims[1] ?? 0;

	// Chrome checks intrinsic size; both dimensions must meet minimums.
	$use_site_for_192 = ( $w >= 192 && $h >= 192 );
	$use_site_for_512 = ( $w >= 512 && $h >= 512 );

	if ( $use_site_for_192 && $use_site_for_512 && function_exists( 'get_site_icon_url' ) ) {
		$mime = mankai_admin_portal_pwa_site_icon_mime();
		return array(
			array(
				'src'     => get_site_icon_url( 192 ),
				'sizes'   => '192x192',
				'type'    => $mime,
				'purpose' => 'any',
			),
			array(
				'src'     => get_site_icon_url( 512 ),
				'sizes'   => '512x512',
				'type'    => $mime,
				'purpose' => 'any',
			),
			array(
				'src'     => get_site_icon_url( 512 ),
				'sizes'   => '512x512',
				'type'    => $mime,
				'purpose' => 'maskable',
			),
		);
	}

	if ( $use_site_for_192 && $bundled && function_exists( 'get_site_icon_url' ) ) {
		$mime = mankai_admin_portal_pwa_site_icon_mime();
		return array(
			array(
				'src'     => get_site_icon_url( 192 ),
				'sizes'   => '192x192',
				'type'    => $mime,
				'purpose' => 'any',
			),
			array(
				'src'     => $bundled,
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'any',
			),
			array(
				'src'     => mankai_admin_portal_pwa_bundled_icon_url( 'icon-maskable-512.png' ),
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			),
		);
	}

	if ( $bundled ) {
		return array(
			array(
				'src'     => mankai_admin_portal_pwa_bundled_icon_url( 'icon-192.png' ),
				'sizes'   => '192x192',
				'type'    => 'image/png',
				'purpose' => 'any',
			),
			array(
				'src'     => $bundled,
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'any',
			),
			array(
				'src'     => mankai_admin_portal_pwa_bundled_icon_url( 'icon-maskable-512.png' ),
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			),
		);
	}

	// Last resort (may fail Chrome desktop install).
	$fallback = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 192 ) : '';
	if ( ! $fallback ) {
		$fallback = includes_url( 'images/w-logo-blue.png' );
	}
	return array(
		array(
			'src'     => $fallback,
			'sizes'   => '192x192',
			'type'    => 'image/png',
			'purpose' => 'any',
		),
	);
}

/**
 * Icon URL for <link rel="apple-touch-icon"> and similar.
 *
 * @param int $size Requested size hint.
 * @return string
 */
function mankai_admin_portal_pwa_icon_url( $size = 192 ) {
	$size = (int) $size;
	if ( $size < 1 ) {
		$size = 192;
	}
	$bundled = mankai_admin_portal_pwa_bundled_icon_url();
	if ( $bundled ) {
		return $bundled;
	}
	$url = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( $size ) : '';
	if ( $url ) {
		return $url;
	}
	return includes_url( 'images/w-logo-blue.png' );
}

/**
 * Pathname of admin.php (file scope). No trailingslashit, no dirname (R56).
 *
 * @return string
 */
function mankai_admin_portal_pwa_admin_php_pathname() {
	if ( ! function_exists( 'admin_url' ) ) {
		return '';
	}
	$url  = admin_url( 'admin.php' );
	$path = wp_parse_url( $url, PHP_URL_PATH );
	return is_string( $path ) ? $path : '';
}

/**
 * Ajax URL for the staff manifest (raw JSON body, not a success wrapper).
 *
 * @param string $app 'desktop' for the manifest an installed desktop window starts from (the CRM itself);
 *                    anything else is the phone app's.
 * @return string
 */
function mankai_admin_portal_pwa_ajax_manifest_url( $app = '' ) {
	if ( ! function_exists( 'admin_url' ) ) {
		return '';
	}
	$url = admin_url( 'admin-ajax.php?action=mankai_pwa_manifest' );
	return 'desktop' === (string) $app ? $url . '&cp_app=desktop' : $url;
}

/**
 * Ajax URL for the staff service worker.
 *
 * @return string
 */
function mankai_admin_portal_pwa_ajax_sw_url() {
	if ( ! function_exists( 'admin_url' ) ) {
		return '';
	}
	return admin_url( 'admin-ajax.php?action=mankai_pwa_sw' );
}

/**
 * Whether Local host may register the staff worker (query or filter). Off by default (R53).
 *
 * @return bool
 */
function mankai_admin_portal_pwa_allow_local_host() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opt-in Local proof flag, only compared with '1'.
	$allow = isset( $_GET['cp_pwa_allow_local'] ) && is_string( $_GET['cp_pwa_allow_local'] ) && '1' === sanitize_key( wp_unslash( $_GET['cp_pwa_allow_local'] ) );
	if ( function_exists( 'apply_filters' ) ) {
		$allow = (bool) apply_filters( 'mankai_admin_portal_pwa_allow_local', $allow );
	}
	return $allow;
}

/**
 * True when head/SW registration may print (page=mankai staff screen only).
 *
 * @return bool
 */
function mankai_admin_portal_pwa_should_print_on_admin_host() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && ! mankai_admin_portal_is_staff_screen() ) {
		return false;
	}
	return true;
}

/**
 * Serve leftover front-path SW (not a live app): a kill-switch that unregisters itself only (R57).
 *
 * @return void
 */
function mankai_admin_portal_pwa_send_legacy_front_sw() {
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	if ( function_exists( 'header' ) ) {
		header( 'Content-Type: application/javascript; charset=utf-8' );
	}
	echo "self.addEventListener('install', function () { self.skipWaiting(); });\n"
		. "self.addEventListener('activate', function (e) {\n"
		. "\te.waitUntil(self.registration.unregister());\n"
		. "});\n";
}

/**
 * Serve leftover front-path manifest as display:browser (not standalone).
 *
 * @return void
 */
function mankai_admin_portal_pwa_send_legacy_front_manifest() {
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	if ( function_exists( 'header' ) ) {
		$cs = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'charset' ) : 'UTF-8';
		header( 'Content-Type: application/manifest+json; charset=' . $cs );
	}
	$payload = array(
		'name'      => 'Mankai CRM',
		'display'   => 'browser',
		'start_url' => '/',
	);
	echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
}

/**
 * Ajax: raw manifest JSON. nopriv so an update is never an HTML login (R58).
 *
 * @return void
 */
function mankai_admin_portal_pwa_ajax_manifest() {
	mankai_admin_portal_pwa_send_manifest();
	exit;
}

/**
 * Ajax: raw service worker JS. nopriv so an update is never an HTML login (R58).
 *
 * @return void
 */
function mankai_admin_portal_pwa_ajax_sw() {
	mankai_admin_portal_pwa_send_sw();
	exit;
}

add_action( 'wp_ajax_mankai_pwa_manifest', 'mankai_admin_portal_pwa_ajax_manifest', 0 );
add_action( 'wp_ajax_nopriv_mankai_pwa_manifest', 'mankai_admin_portal_pwa_ajax_manifest', 0 );
add_action( 'wp_ajax_mankai_pwa_sw', 'mankai_admin_portal_pwa_ajax_sw', 0 );
add_action( 'wp_ajax_nopriv_mankai_pwa_sw', 'mankai_admin_portal_pwa_ajax_sw', 0 );

/**
 * Early template_redirect: leftover front-path kill-switch (before portal auth).
 * Live app is ajax-only. Do not 301 these files to admin.php.
 */
function mankai_admin_portal_pwa_template_redirect() {
	if ( get_query_var( 'mankai_mkportal_pwa_manifest' ) ) {
		mankai_admin_portal_pwa_send_legacy_front_manifest();
		exit;
	}
	if ( get_query_var( 'mankai_mkportal_pwa_sw' ) ) {
		mankai_admin_portal_pwa_send_legacy_front_sw();
		exit;
	}
}

add_action( 'template_redirect', 'mankai_admin_portal_pwa_template_redirect', 0 );

/**
 * Runs on the admin_head hook on page=mankai only (gated; not plugins.php).
 *
 * @return void
 */
function mankai_admin_portal_pwa_on_staff_admin_head() {
	if ( ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return;
	}
	mankai_admin_portal_pwa_print_head_tags();
}

/**
 * Runs on the admin_footer hook on page=mankai only (gated; not a bare origin wipe).
 *
 * @return void
 */
function mankai_admin_portal_pwa_on_staff_admin_footer() {
	if ( ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return;
	}
	mankai_admin_portal_pwa_print_sw_registration();
}

add_action( 'admin_head', 'mankai_admin_portal_pwa_on_staff_admin_head', 2 );
add_action( 'admin_footer', 'mankai_admin_portal_pwa_on_staff_admin_footer', 20 );
