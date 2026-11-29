<?php
/**
 * Installable client portal PWA (Ava). Separate from /mkportal staff PWA.
 *
 * Not gated on the staff mobile PWA option. Manifest + SW live under the portal base slug
 * (default account/). Staff helpers in src/shell/pwa.php stay staff-only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Portal base slug used as the install scope (default account).
 *
 * @return string
 */
function mankai_portal_pwa_install_base_slug() {
	$slug = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : 'account';
	$slug = sanitize_title( (string) $slug );
	if ( '' === $slug ) {
		$slug = 'account';
	}
	$staff = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? sanitize_title( (string) MANKAI_ADMIN_PORTAL_SLUG ) : 'mkportal';
	if ( $slug === $staff ) {
		return 'account';
	}
	return $slug;
}

/**
 * Absolute scope URL (trailing slash).
 *
 * @return string
 */
function mankai_portal_pwa_install_scope_url() {
	$slug = mankai_portal_pwa_install_base_slug();
	if ( function_exists( 'home_url' ) ) {
		return trailingslashit( home_url( '/' . $slug . '/' ) );
	}
	return '/' . $slug . '/';
}

/**
 * Portal home URL used as the manifest start_url.
 *
 * @return string
 */
function mankai_portal_pwa_install_start_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'dashboard' );
		if ( '' !== $url ) {
			return $url;
		}
	}
	return mankai_portal_pwa_install_scope_url();
}

/**
 * Manifest URL under the client scope.
 *
 * @return string
 */
function mankai_portal_pwa_install_manifest_url() {
	return trailingslashit( mankai_portal_pwa_install_scope_url() ) . 'manifest.webmanifest';
}

/**
 * Service worker URL under the client scope.
 *
 * @return string
 */
function mankai_portal_pwa_install_sw_url() {
	return trailingslashit( mankai_portal_pwa_install_scope_url() ) . 'sw.js';
}

/**
 * Bundled 512×512 PNG (same file as staff).
 *
 * @return string Empty if missing.
 */
function mankai_portal_pwa_bundled_icon_url() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return '';
	}
	$rel  = 'assets/pwa/icon-512.png';
	$path = plugin_dir_path( MANKAI_PORTAL_FILE ) . $rel;
	if ( ! is_readable( $path ) ) {
		return '';
	}
	return plugins_url( $rel, MANKAI_PORTAL_FILE );
}

/**
 * Studio logo attachment ID when the shell logo is a WP media file.
 *
 * @return int
 */
function mankai_portal_pwa_studio_logo_attachment_id() {
	$url = '';
	if ( function_exists( 'mankai_portal_get_logo_for_background' ) ) {
		$url = (string) mankai_portal_get_logo_for_background( 'light' );
	}
	if ( '' === $url || ! function_exists( 'attachment_url_to_postid' ) ) {
		return 0;
	}
	return absint( attachment_url_to_postid( $url ) );
}

/**
 * Studio logo dimensions [ width, height ] or null.
 *
 * @return int[]|null
 */
function mankai_portal_pwa_studio_logo_dimensions() {
	$id = mankai_portal_pwa_studio_logo_attachment_id();
	if ( $id < 1 || ! function_exists( 'wp_get_attachment_metadata' ) ) {
		return null;
	}
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return null;
	}
	return array( (int) $meta['width'], (int) $meta['height'] );
}

/**
 * MIME type for the studio logo attachment.
 *
 * @return string
 */
function mankai_portal_pwa_studio_logo_mime() {
	$id = mankai_portal_pwa_studio_logo_attachment_id();
	if ( $id < 1 || ! function_exists( 'get_post_mime_type' ) ) {
		return 'image/png';
	}
	$mime = get_post_mime_type( $id );
	if ( is_string( $mime ) && 0 === strpos( $mime, 'image/' ) ) {
		return $mime;
	}
	return 'image/png';
}

/**
 * Manifest icons: large studio logo when possible, else bundled PNG.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_pwa_manifest_icons() {
	$bundled = mankai_portal_pwa_bundled_icon_url();
	$dims    = mankai_portal_pwa_studio_logo_dimensions();
	$w       = $dims[0] ?? 0;
	$h       = $dims[1] ?? 0;
	$logo_id = mankai_portal_pwa_studio_logo_attachment_id();
	$use_192 = ( $logo_id > 0 && $w >= 192 && $h >= 192 && function_exists( 'wp_get_attachment_image_url' ) );
	$use_512 = ( $logo_id > 0 && $w >= 512 && $h >= 512 && function_exists( 'wp_get_attachment_image_url' ) );

	if ( $use_192 && $use_512 ) {
		$mime   = mankai_portal_pwa_studio_logo_mime();
		$src192 = (string) wp_get_attachment_image_url( $logo_id, array( 192, 192 ) );
		$src512 = (string) wp_get_attachment_image_url( $logo_id, array( 512, 512 ) );
		if ( '' !== $src192 && '' !== $src512 ) {
			return array(
				array(
					'src'     => $src192,
					'sizes'   => '192x192',
					'type'    => $mime,
					'purpose' => 'any',
				),
				array(
					'src'     => $src512,
					'sizes'   => '512x512',
					'type'    => $mime,
					'purpose' => 'any',
				),
				array(
					'src'     => $src512,
					'sizes'   => '512x512',
					'type'    => $mime,
					'purpose' => 'maskable',
				),
			);
		}
	}

	if ( $use_192 && $bundled ) {
		$mime   = mankai_portal_pwa_studio_logo_mime();
		$src192 = (string) wp_get_attachment_image_url( $logo_id, array( 192, 192 ) );
		if ( '' !== $src192 ) {
			return array(
				array(
					'src'     => $src192,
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
					'src'     => $bundled,
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			);
		}
	}

	if ( $bundled ) {
		return array(
			array(
				'src'     => $bundled,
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
				'src'     => $bundled,
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			),
		);
	}

	return array();
}

/**
 * Icon URL for apple-touch-icon.
 *
 * @param int $size Requested size hint.
 * @return string
 */
function mankai_portal_pwa_icon_url( $size = 192 ) {
	unset( $size );
	$bundled = mankai_portal_pwa_bundled_icon_url();
	if ( '' !== $bundled ) {
		return $bundled;
	}
	$icons = mankai_portal_pwa_manifest_icons();
	if ( ! empty( $icons[0]['src'] ) ) {
		return (string) $icons[0]['src'];
	}
	return '';
}

/**
 * Normalized front-end request path (leading slash, no query).
 *
 * @return string
 */
function mankai_portal_pwa_normalized_request_path() {
	$uri  = mankai_request_server_uri();
	$path = '/';
	if ( function_exists( 'wp_parse_url' ) ) {
		$parsed = wp_parse_url( $uri, PHP_URL_PATH );
		if ( is_string( $parsed ) && '' !== $parsed ) {
			$path = $parsed;
		}
	}
	$home_path = '/';
	if ( function_exists( 'home_url' ) && function_exists( 'wp_parse_url' ) ) {
		$raw       = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = is_string( $raw ) ? $raw : '/';
	}
	$home_path = '/' . trim( (string) $home_path, '/' );
	if ( '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
		$path = substr( $path, strlen( $home_path ) );
		if ( '' === $path ) {
			$path = '/';
		}
	}
	return '/' . trim( (string) $path, '/' );
}

/**
 * Whether this request is the staff /mkportal surface (or its PWA assets).
 *
 * @return bool
 */
function mankai_portal_pwa_is_mkportal_request() {
	if ( ! empty( $GLOBALS['mankai_admin_portal_isolate_assets'] ) ) {
		return true;
	}
	if ( function_exists( 'get_query_var' ) ) {
		if ( get_query_var( 'mankai_admin_portal' ) || get_query_var( 'mankai_mkportal_pwa_manifest' ) || get_query_var( 'mankai_mkportal_pwa_sw' ) ) {
			return true;
		}
	}
	$slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? sanitize_title( (string) MANKAI_ADMIN_PORTAL_SLUG ) : 'mkportal';
	if ( '' === $slug ) {
		$slug = 'mkportal';
	}
	$path = mankai_portal_pwa_normalized_request_path();
	return ( '/' . $slug === $path || 0 === strpos( $path, '/' . $slug . '/' ) );
}

/**
 * Whether this request is a client install asset (manifest or SW).
 *
 * @param string $kind manifest or sw.
 * @return bool
 */
function mankai_portal_pwa_is_install_asset_request( $kind ) {
	$kind = ( 'sw' === sanitize_key( (string) $kind ) ) ? 'sw' : 'manifest';
	if ( mankai_portal_pwa_is_mkportal_request() ) {
		return false;
	}
	$qv = ( 'sw' === $kind ) ? 'mankai_portal_pwa_sw' : 'mankai_portal_pwa_manifest';
	if ( function_exists( 'get_query_var' ) && get_query_var( $qv ) ) {
		return true;
	}
	$file = ( 'sw' === $kind ) ? 'sw.js' : 'manifest.webmanifest';
	$path = mankai_portal_pwa_normalized_request_path();
	return ( '/' . mankai_portal_pwa_install_base_slug() . '/' . $file === $path );
}

/**
 * Manifest request under the client base slug.
 *
 * @return bool
 */
function mankai_portal_pwa_is_manifest_request() {
	return mankai_portal_pwa_is_install_asset_request( 'manifest' );
}

/**
 * Service worker request under the client base slug.
 *
 * @return bool
 */
function mankai_portal_pwa_is_sw_request() {
	return mankai_portal_pwa_is_install_asset_request( 'sw' );
}

/**
 * Whether to print manifest tags / register the client SW.
 *
 * Client wrap only. Never on embed, public token, or /mkportal.
 *
 * @return bool
 */
function mankai_portal_pwa_should_print_install() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return false;
	}
	if ( mankai_portal_pwa_is_mkportal_request() ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_pwa_is_embed_request' ) && mankai_portal_pwa_is_embed_request() ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_pwa_should_skip_client_chrome' ) && mankai_portal_pwa_should_skip_client_chrome() ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_pwa_is_client_wrap_request' ) ) {
		return (bool) mankai_portal_pwa_is_client_wrap_request();
	}
	return false;
}

/**
 * Web app manifest payload (no headers).
 *
 * @return array<string, mixed>
 */
function mankai_portal_pwa_get_manifest() {
	$name = '';
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) && function_exists( 'mankai_portal_get_resolved_shell_brand_text' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		$shell    = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
		$name     = (string) mankai_portal_get_resolved_shell_brand_text( $shell );
	}
	if ( '' === trim( $name ) && function_exists( 'get_bloginfo' ) ) {
		$name = (string) get_bloginfo( 'name' );
	}
	if ( '' === trim( $name ) ) {
		$name = __( 'Client Portal', 'mankai-crm' );
	}
	$short = $name;
	if ( function_exists( 'mb_substr' ) ) {
		$short = mb_substr( $short, 0, 12 );
	} else {
		$short = substr( $short, 0, 12 );
	}

	$scope = mankai_portal_pwa_install_scope_url();
	return array(
		'id'               => $scope,
		'name'             => $name,
		'short_name'       => $short,
		'start_url'        => mankai_portal_pwa_install_start_url(),
		'scope'            => $scope,
		'display'          => 'standalone',
		'orientation'      => 'any',
		'background_color' => '#ffffff',
		'theme_color'      => '#ffffff',
		'icons'            => mankai_portal_pwa_manifest_icons(),
	);
}

/**
 * The suffix of the worker's cache names. The worker is served to anyone, so it says nothing about the plugin: a
 * keyed hash of the plugin version, the revision below and the worker's code. A new plugin version or new worker
 * code still starts new caches and drops the old ones.
 *
 * @param string $script The worker's code (assets/js/portal-sw.js).
 * @return string
 */
function mankai_portal_pwa_sw_cache_key( $script ) {
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	return substr( hash_hmac( 'sha256', $version . '-c2|' . md5( (string) $script ), wp_salt( 'nonce' ) ), 0, 16 );
}

/**
 * Service worker JavaScript (no headers).
 *
 * Navigations, admin-ajax, REST: network-only. Cache plugin CSS/JS only.
 *
 * @return string
 */
function mankai_portal_pwa_get_sw_script() {
	$sw = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/portal-sw.js' );
	return 'self.mankaiPortalSw = ' . wp_json_encode( mankai_portal_pwa_sw_config( is_string( $sw ) ? $sw : '' ) ) . ';' . "\n" . ( is_string( $sw ) ? $sw : '' );
}

/**
 * The settings line at the top of the service worker: its cache suffix, the offline page and the plugin's URL path.
 *
 * @param string $sw The worker's code (assets/js/portal-sw.js).
 * @return array<string,string>
 */
function mankai_portal_pwa_sw_config( $sw ) {
	$plugin_file = defined( 'MANKAI_PORTAL_FILE' ) ? MANKAI_PORTAL_FILE : dirname( __DIR__, 2 ) . '/mankai-crm.php';

	// The plugin's URL path comes from where WordPress says the plugin is, whatever its folder is called.
	$plugin_path = '/';
	$raw         = wp_parse_url( plugins_url( '/', $plugin_file ), PHP_URL_PATH );
	if ( is_string( $raw ) && '' !== $raw ) {
		$plugin_path = trailingslashit( $raw );
	}

	return array(
		'version'    => mankai_portal_pwa_sw_cache_key( $sw ),
		'offlineUrl' => (string) plugins_url( 'assets/pwa/offline.html', $plugin_file ),
		'pluginPath' => $plugin_path,
		'restPath'   => mankai_portal_url_path( home_url( rest_get_url_prefix() ) ),
	);
}

/**
 * Send the client web app manifest.
 *
 * @return void
 */
function mankai_portal_pwa_send_manifest() {
	if ( function_exists( 'status_header' ) ) {
		status_header( 200 );
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	$charset = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'charset' ) : 'UTF-8';
	if ( function_exists( 'header' ) ) {
		header( 'Content-Type: application/manifest+json; charset=' . $charset );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
	}
	// The same manifest as before: the slashes are escaped and it is on one line, both of which JSON readers treat alike.
	echo wp_json_encode( mankai_portal_pwa_get_manifest(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
}

/**
 * Send the client service worker.
 *
 * @return void
 */
function mankai_portal_pwa_send_sw() {
	if ( function_exists( 'status_header' ) ) {
		status_header( 200 );
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	if ( function_exists( 'header' ) ) {
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: ' . mankai_portal_pwa_install_scope_url() );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
	}
	// The worker is its config line followed by the worker file, sent as they are (this is a JavaScript file, not a page).
	$worker_file = dirname( __DIR__, 2 ) . '/assets/js/portal-sw.js';
	$worker_code = file_get_contents( $worker_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A plugin file on disk.
	echo 'self.mankaiPortalSw = ', wp_json_encode( mankai_portal_pwa_sw_config( is_string( $worker_code ) ? $worker_code : '' ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ), ';', "\n";
	if ( is_string( $worker_code ) ) {
		readfile( $worker_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- A plugin file on disk, sent as it is.
	}
}

/**
 * Early template_redirect: client manifest / SW (before portal takeover).
 *
 * @return void
 */
function mankai_portal_pwa_template_redirect() {
	if ( mankai_portal_pwa_is_manifest_request() ) {
		mankai_portal_pwa_send_manifest();
		exit;
	}
	if ( mankai_portal_pwa_is_sw_request() ) {
		mankai_portal_pwa_send_sw();
		exit;
	}
}

/**
 * Rewrite rules for /{base}/manifest.webmanifest and /{base}/sw.js.
 *
 * @return void
 */
function mankai_portal_pwa_register_rewrite_rules() {
	if ( ! function_exists( 'add_rewrite_rule' ) ) {
		return;
	}
	$slug = preg_quote( mankai_portal_pwa_install_base_slug(), '/' );
	add_rewrite_rule(
		'^' . $slug . '/manifest\.webmanifest$',
		'index.php?mankai_portal_pwa_manifest=1',
		'top'
	);
	add_rewrite_rule(
		'^' . $slug . '/sw\.js$',
		'index.php?mankai_portal_pwa_sw=1',
		'top'
	);
}

/**
 * Query vars for the client install assets.
 *
 * @param array<int, string> $vars Query vars.
 * @return array<int, string>
 */
function mankai_portal_pwa_register_query_vars( $vars ) {
	if ( ! is_array( $vars ) ) {
		$vars = array();
	}
	$vars[] = 'mankai_portal_pwa_manifest';
	$vars[] = 'mankai_portal_pwa_sw';
	return $vars;
}

/**
 * Fallback when rewrite rules are stale (Local / nginx).
 *
 * @param object $wp WordPress request.
 * @return void
 */
function mankai_portal_pwa_parse_request_fallback( $wp ) {
	if ( ! is_object( $wp ) ) {
		return;
	}
	if ( ! isset( $wp->query_vars ) || ! is_array( $wp->query_vars ) ) {
		return;
	}
	if ( ! empty( $wp->query_vars['mankai_admin_portal'] ) || ! empty( $wp->query_vars['mankai_mkportal_pwa_manifest'] ) || ! empty( $wp->query_vars['mankai_mkportal_pwa_sw'] ) ) {
		return;
	}
	if ( mankai_portal_pwa_is_mkportal_request() ) {
		return;
	}
	if ( mankai_portal_pwa_is_manifest_request() ) {
		$wp->query_vars['mankai_portal_pwa_manifest'] = '1';
		return;
	}
	if ( mankai_portal_pwa_is_sw_request() ) {
		$wp->query_vars['mankai_portal_pwa_sw'] = '1';
	}
}

/**
 * Flush client PWA rewrites once after this module ships.
 *
 * @return void
 */
function mankai_portal_pwa_maybe_flush_rewrites() {
	if ( ! function_exists( 'flush_rewrite_rules' ) || ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return;
	}
	if ( '1' === (string) get_option( 'mankai_portal_pwa_install_rewrite', '' ) ) {
		return;
	}
	flush_rewrite_rules( false );
	update_option( 'mankai_portal_pwa_install_rewrite', '1', false );
}

/**
 * Manifest + theme-color tags on the client wrap.
 *
 * @return void
 */
function mankai_portal_pwa_print_head_tags() {
	if ( ! mankai_portal_pwa_should_print_install() ) {
		return;
	}
	$manifest = mankai_portal_pwa_install_manifest_url();
	$icon     = mankai_portal_pwa_icon_url( 180 );
	echo '<link rel="manifest" href="' . esc_url( $manifest ) . '" />' . "\n";
	echo '<meta name="theme-color" content="#ffffff" />' . "\n";
	echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
	echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
	echo '<meta name="apple-mobile-web-app-status-bar-style" content="default" />' . "\n";
	if ( '' !== $icon ) {
		echo '<link rel="apple-touch-icon" href="' . esc_url( $icon ) . '" />' . "\n";
	}
}

/**
 * Register the client service worker (scope = portal base).
 *
 * @return void
 */
function mankai_portal_pwa_print_sw_registration() {
	if ( ! mankai_portal_pwa_should_print_install() ) {
		return;
	}
	mankai_portal_print_script_file(
		'mankai-portal-sw-registration',
		'assets/js/portal-sw-registration.js',
		array(
			'mankaiPortalSw' => array(
				'swUrl' => mankai_portal_pwa_install_sw_url(),
				'scope' => mankai_portal_pwa_install_scope_url(),
			),
		)
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'mankai_portal_pwa_register_rewrite_rules', 4 );
	add_action( 'init', 'mankai_portal_pwa_maybe_flush_rewrites', 99 );
	add_action( 'parse_request', 'mankai_portal_pwa_parse_request_fallback', 1, 1 );
	add_action( 'template_redirect', 'mankai_portal_pwa_template_redirect', -5 );
	add_action( 'wp_head', 'mankai_portal_pwa_print_head_tags', 3 );
	add_action( 'wp_footer', 'mankai_portal_pwa_print_sw_registration', 20 );
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'query_vars', 'mankai_portal_pwa_register_query_vars' );
}
