<?php
/**
 * The installable staff app: the Web App Manifest and the service worker (served through admin-ajax by pwa.php),
 * and the head tags and worker registration printed on CRM pages. Icon helpers, addresses and the old front-end
 * leftovers are in pwa.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address an installed staff app opens: the phone app on a phone, the CRM itself in a desktop window
 * (the phone app would fill a wide window with a phone screen). The page asks for the desktop one with
 * cp_app=desktop (mankai_admin_portal_pwa_ajax_manifest_url()).
 *
 * @return string
 */
function mankai_admin_portal_pwa_manifest_start_url() {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the manifest is public; this only picks which address it names.
	$desktop = isset( $_GET['cp_app'] ) && is_string( $_GET['cp_app'] ) && 'desktop' === sanitize_key( wp_unslash( $_GET['cp_app'] ) );
	$args    = array( 'mankai_pwa' => '1' );
	if ( ! $desktop ) {
		$args['cp_surface'] = 'mobile';
	}
	return mankai_admin_portal_url( '', $args );
}

/**
 * The name under the installed app's icon: the site title cut to 12 characters at a word, not through one
 * ("Wildflower & Pine Photography" would read "Wildflower &" cut flat; here it reads "Wildflower").
 *
 * @param string $title Site title, decoded.
 * @return string
 */
function mankai_admin_portal_pwa_short_name( $title ) {
	$title = trim( (string) $title );
	if ( '' === $title ) {
		return __( 'CRM', 'mankai-crm' );
	}
	$multibyte = function_exists( 'mb_substr' );
	$cut       = $multibyte ? mb_substr( $title, 0, 12 ) : substr( $title, 0, 12 );
	if ( $cut === $title ) {
		return $cut;
	}
	$next = $multibyte ? mb_substr( $title, 12, 1 ) : substr( $title, 12, 1 );
	$gap  = strrpos( $cut, ' ' );
	if ( '' !== trim( $next ) && false !== $gap ) {
		$cut = substr( $cut, 0, $gap );
	}
	$words = rtrim( $cut, " \t&-,.:;|/+" );
	return '' !== $words ? $words : $cut;
}

/**
 * Serve the Web App Manifest. Admin.php file scope (D-23).
 *
 * @return void
 */
function mankai_admin_portal_pwa_send_manifest() {
	$start       = mankai_admin_portal_pwa_manifest_start_url();
	$scope       = function_exists( 'mankai_admin_portal_pwa_admin_php_pathname' )
		? mankai_admin_portal_pwa_admin_php_pathname()
		: '';
	$manifest_id = function_exists( 'admin_url' ) ? admin_url( 'admin.php' ) : $scope;

	$name = function_exists( 'wp_specialchars_decode' )
		? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		: get_bloginfo( 'name' );
	$name = '' !== trim( (string) $name )
		? sprintf( /* translators: %s: site title */ __( '%s - CRM', 'mankai-crm' ), $name )
		: __( 'Mankai CRM', 'mankai-crm' );

	$short = mankai_admin_portal_pwa_short_name(
		function_exists( 'wp_specialchars_decode' )
			? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			: get_bloginfo( 'name' )
	);

	$manifest = array(
		'id'               => $manifest_id,
		'name'             => $name,
		'short_name'       => $short,
		'description'      => __( 'Mankai CRM admin portal', 'mankai-crm' ),
		'start_url'        => $start,
		'scope'            => $scope,
		'display'          => 'standalone',
		'orientation'      => 'any',
		'background_color' => '#ffffff',
		'theme_color'      => '#0a0a0a',
		'icons'            => function_exists( 'mankai_admin_portal_pwa_manifest_icons' )
			? mankai_admin_portal_pwa_manifest_icons()
			: array(),
	);

	$manifest = apply_filters( 'mankai_admin_portal_pwa_manifest', $manifest );

	nocache_headers();
	header( 'Content-Type: application/manifest+json; charset=' . get_bloginfo( 'charset' ) );

	echo wp_json_encode( $manifest, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
}

/**
 * The worker's code: its parts, in the order they run.
 *
 * @return string[]
 */
function mankai_admin_portal_pwa_sw_bodies() {
	$parts  = array(
		'staff-sw-offline.js',
		'staff-sw-addresses.js',
		'staff-sw-images.js',
		'staff-sw-push.js',
		'staff-sw.js',
	);
	$bodies = array();
	foreach ( $parts as $part ) {
		$path = dirname( __DIR__, 2 ) . '/assets/js/' . $part;
		if ( ! is_readable( $path ) ) {
			continue;
		}
		$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		if ( is_string( $body ) && '' !== $body ) {
			$bodies[] = $body;
		}
	}
	return $bodies;
}

/**
 * The suffix of the worker's cache names. The worker is served to anyone, so the suffix says nothing about the
 * plugin: it is a keyed hash of the plugin version, the revision below and the worker's code. A new plugin
 * version or new worker code still starts new caches and drops the old ones.
 *
 * @param string[] $bodies The worker's code (mankai_admin_portal_pwa_sw_bodies()).
 * @return string
 */
function mankai_admin_portal_pwa_sw_cache_key( array $bodies ) {
	// PWA-002: bump the revision when the SW logic itself changes so old caches invalidate
	// even without a plugin version change; rollback = revert this revision.
	$source = (string) MANKAI_PORTAL_VERSION . '-r7|' . md5( implode( "\n", $bodies ) );
	return substr( hash_hmac( 'sha256', $source, wp_salt( 'nonce' ) ), 0, 16 );
}

/**
 * Serve the service worker JavaScript.
 * Fetch algorithm is PWA_CONTRACT §2c — not navigate-all.
 *
 * @return void
 */
function mankai_admin_portal_pwa_send_sw() {
	if ( ! defined( 'MANKAI_PORTAL_VERSION' ) ) {
		status_header( 404 );
		exit;
	}

	$bodies  = mankai_admin_portal_pwa_sw_bodies();
	$version = mankai_admin_portal_pwa_sw_cache_key( $bodies );

	nocache_headers();
	header( 'Content-Type: application/javascript; charset=utf-8' );

	$offline_url = defined( 'MANKAI_PORTAL_FILE' ) ? plugins_url( 'assets/pwa/offline.html', MANKAI_PORTAL_FILE ) : '';
	$admin_php   = function_exists( 'mankai_admin_portal_pwa_admin_php_pathname' )
		? mankai_admin_portal_pwa_admin_php_pathname()
		: '';
	$placeholder = '';
	if ( defined( 'MANKAI_PORTAL_FILE' ) && function_exists( 'plugins_url' ) ) {
		$placeholder = (string) plugins_url( 'assets/img/session-cover-placeholder.svg', MANKAI_PORTAL_FILE );
	}
	// startUrl: where a notification with no usable address of its own opens, the CRM's home. It names no
	// surface, so a phone gets the phone app and a computer the desktop CRM (each asks for its own).
	$icon_url  = function_exists( 'mankai_admin_portal_pwa_icon_url' ) ? mankai_admin_portal_pwa_icon_url( 192 ) : '';
	$start_url = '';
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$start_url = mankai_admin_portal_url( '' );
	}
	$config = array(
		'version'        => $version,
		'offlineUrl'     => (string) $offline_url,
		'adminPhpPath'   => (string) $admin_php,
		'placeholderUrl' => (string) $placeholder,
		'staticPaths'    => mankai_admin_portal_pwa_static_paths(),
		'restPath'       => mankai_portal_url_path( home_url( rest_get_url_prefix() ) ),
		'imagePaths'     => array_values( array_filter( array( mankai_portal_url_path( plugins_url() ), mankai_portal_url_path( includes_url() ) ) ) ),
		'pagesPrefix'    => 'cp-mankai-pages-',
		'iconUrl'        => (string) $icon_url,
		'startUrl'       => (string) $start_url,
		'pushTitle'      => __( 'Mankai', 'mankai-crm' ),
		'pushBody'       => __( 'You have a new update.', 'mankai-crm' ),
		'savedOffline'   => __( 'Saved for offline.', 'mankai-crm' ),
		// The filter tabs of the phone lists that have a saved page each (src/phone-app/offline/pack.php).
		'listFilters'    => function_exists( 'mankai_phone_offline_list_filters' ) ? mankai_phone_offline_list_filters() : array(),
		// The only query keys an address may carry and still be answered from a saved page (src/phone-app/offline/page-header.php).
		'savedKeys'      => function_exists( 'mankai_phone_offline_saved_keys' ) ? mankai_phone_offline_saved_keys() : array(),
	);

	echo 'self.mankaiStaffSw = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ";\n";

	foreach ( $bodies as $body ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/javascript body.
		echo $body . "\n";
	}
}

/**
 * The URL paths whose CSS, JS, fonts and images the worker keeps in its cache: plugins and WordPress's own scripts
 * and styles. Worked out from where
 * WordPress says each folder is, so a site with its folders elsewhere still matches.
 *
 * @return string[]
 */
function mankai_admin_portal_pwa_static_paths() {
	$paths = array(
		mankai_portal_url_path( plugins_url() ),
		mankai_portal_url_path( includes_url( 'js/' ) ),
		mankai_portal_url_path( includes_url( 'css/' ) ),
		mankai_portal_url_path( admin_url( 'css/' ) ),
		mankai_portal_url_path( admin_url( 'js/' ) ),
	);
	return array_values( array_filter( $paths ) );
}

/**
 * Print PWA head tags. page=mankai only.
 *
 * @return void
 */
function mankai_admin_portal_pwa_print_head_tags() {
	if ( function_exists( 'mankai_admin_portal_pwa_should_print_on_admin_host' )
		&& ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return;
	}
	// A desktop window installs the CRM itself; a phone, and a tablet on the phone app, install the phone app.
	$app      = ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) ? '' : 'desktop';
	$manifest = function_exists( 'mankai_admin_portal_pwa_ajax_manifest_url' )
		? mankai_admin_portal_pwa_ajax_manifest_url( $app )
		: '';
	$icon     = function_exists( 'mankai_admin_portal_pwa_icon_url' )
		? mankai_admin_portal_pwa_icon_url( 180 )
		: '';

	echo '<link rel="manifest" href="' . esc_url( $manifest ) . '" />' . "\n";
	echo '<meta name="theme-color" content="#0a0a0a" />' . "\n";
	echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
	echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
	echo '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />' . "\n";
	if ( '' !== (string) $icon ) {
		echo '<link rel="apple-touch-icon" href="' . esc_url( $icon ) . '" />' . "\n";
	}
}

/**
 * Register service worker after load. File scope only.
 *
 * @return void
 */
function mankai_admin_portal_pwa_print_sw_registration() {
	if ( function_exists( 'mankai_admin_portal_pwa_should_print_on_admin_host' )
		&& ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return;
	}
	$sw_url  = function_exists( 'mankai_admin_portal_pwa_ajax_sw_url' )
		? mankai_admin_portal_pwa_ajax_sw_url()
		: '';
	$scope   = function_exists( 'mankai_admin_portal_pwa_admin_php_pathname' )
		? mankai_admin_portal_pwa_admin_php_pathname()
		: '';
	$sw_url  = apply_filters( 'mankai_admin_portal_pwa_sw_url', $sw_url );
	$scope   = apply_filters( 'mankai_admin_portal_pwa_sw_scope', $scope );
	$enabled = apply_filters( 'mankai_admin_portal_pwa_enabled', true );
	if ( ! $enabled ) {
		return;
	}
	$legacy_slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
	$allow_local = function_exists( 'mankai_admin_portal_pwa_allow_local_host' )
		&& mankai_admin_portal_pwa_allow_local_host();
	$offline_key = function_exists( 'mankai_phone_offline_user_key' )
		? (string) mankai_phone_offline_user_key()
		: '';
	$logout_path = '';
	if ( function_exists( 'wp_logout_url' ) && function_exists( 'wp_parse_url' ) ) {
		$parsed = wp_parse_url( (string) wp_logout_url(), PHP_URL_PATH );
		if ( is_string( $parsed ) ) {
			$logout_path = $parsed;
		}
	}
	$reg = array(
		'scope'      => $scope,
		'swUrl'      => $sw_url,
		'legacySlug' => $legacy_slug,
		'allowLocal' => (bool) $allow_local,
		'offlineKey' => $offline_key,
		'logoutPath' => $logout_path,
	);
	$reg = apply_filters( 'mankai_portal_pwa_registration_script_data', $reg );
	mankai_portal_print_script_file(
		'mankai-pwa-registration',
		'assets/js/pwa-registration.js',
		array(
			'mankaiPwaRegistration' => $reg,
		)
	);
}
