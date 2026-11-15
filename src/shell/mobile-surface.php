<?php
/**
 * The phone app's loader on the staff CRM.
 *
 * The phone app's render layer (src/mobile/) is not loaded on every request: a staff page loads it when the
 * request is on the phone surface, and the phone app's own admin-ajax requests (a view loaded in place, older
 * messages) load it before their handlers run. Every install has the phone app; a phone always gets it
 * (mankai_admin_portal_is_mobile_surface()).
 *
 * @package MankaiCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the phone app's render layer starts.
 *
 * @return string Absolute path of src/mobile/bootstrap.php.
 */
function mankai_admin_portal_mobile_bootstrap_path() {
	return dirname( __DIR__ ) . '/mobile/bootstrap.php';
}

/**
 * Whether a tablet or desktop request may choose the mobile surface: only when the phone app's files are there to
 * draw it. Without them (a damaged install), ?cp_surface=mobile or the remembered choice would give pages no
 * styles at all: the router skips the desktop CSS on the mobile surface and loads the phone CSS only for phone
 * app pages.
 *
 * @return bool
 */
function mankai_admin_portal_mobile_surface_available() {
	return is_readable( mankai_admin_portal_mobile_bootstrap_path() );
}

/**
 * Load the phone app's render layer once.
 *
 * @return bool True when it is loaded.
 */
function mankai_admin_portal_maybe_load_mobile_bootstrap() {
	static $loaded = null;
	if ( null !== $loaded ) {
		return $loaded;
	}

	$mobile_bootstrap = mankai_admin_portal_mobile_bootstrap_path();
	if ( ! is_readable( $mobile_bootstrap ) ) {
		$loaded = false;
		if ( function_exists( 'mankai_portal_bootstrap_flag_missing_module' ) ) {
			mankai_portal_bootstrap_flag_missing_module( 'mobile/bootstrap.php' );
		}
		return false;
	}

	require_once $mobile_bootstrap;
	$loaded = true;
	return true;
}

/**
 * The admin-ajax.php file never boots the mobile render layer on its own.
 * Load it in time for the phone app's own requests (src/mobile/ajax.php): the in-place view loads and "Load older
 * messages".
 *
 * @return void
 */
function mankai_mobile_ajax_maybe_boot_fragment() {
	if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) {
		return;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- action identity only.
	// This runs on init, before admin_init, so the premium build's request remap has not rewritten an old name yet:
	// a phone page cached before the 1.1.0 prefix rename still posts cp_mobile_fragment.
	if ( ! in_array( $action, array( 'mankai_mobile_fragment', 'cp_mobile_fragment', 'mankai_mobile_older_messages' ), true ) ) {
		return;
	}
	mankai_admin_portal_maybe_load_mobile_bootstrap();
}
add_action( 'init', 'mankai_mobile_ajax_maybe_boot_fragment', 1 );

/**
 * The phone app's More page (src/mobile/more-page.php) has a route of its own, known on the phone surface
 * only: the computer has its own navigation and no More. It is added here and not with the page, because a
 * request's route is looked up before the phone app's render layer loads.
 *
 * @param array<string,array<string,mixed>> $routes Route map.
 * @return array<string,array<string,mixed>>
 */
function mankai_admin_portal_mobile_more_route( $routes ) {
	$routes = is_array( $routes ) ? $routes : array();
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() && mankai_admin_portal_mobile_surface_available() ) {
		$routes['more'] = array(
			'callback' => '__return_null',
			'title'    => __( 'More', 'mankai-crm' ),
		);
	}
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_admin_portal_mobile_more_route', 40 );
