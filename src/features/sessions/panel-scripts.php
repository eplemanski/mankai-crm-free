<?php
/**
 * Scripts the session side panels need (session view > Actions).
 *
 * Panels arrive over AJAX, and the workspace loads each session's view over
 * AJAX too, so these load on every sessions-route page, before any panel or
 * view does. Each script listens at the document level, sets its panel up when
 * the panel's form appears, and guards against loading twice.
 *
 * Loaded by edit-panels.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_session_panel_scripts_enqueue' );
add_action( 'mankai_app_route_assets', 'mankai_portal_session_panel_scripts_enqueue' ); // The same assets when a browser-drawn screen may show the sessions route in place (src/app/screens/sessions.php).

/**
 * On the sessions route: Session basics' client picker (src/shell/person-picker.php)
 * and its note under Type, the Edit value panel's Summary and Tax switch,
 * Record payment's amount that follows the part picked, and the status pill.
 *
 * @return void
 */
function mankai_portal_session_panel_scripts_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	if ( 'sessions' !== strtolower( (string) explode( '/', trim( $route, '/' ) )[0] ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_person_picker_enqueue' ) ) {
		mankai_admin_portal_person_picker_enqueue();
	}
	// Balance due's choice dialog (balance-choice.php).
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	$scripts = array(
		'mankai-session-basics-panel'  => 'assets/js/session-basics-panel.js',
		'mankai-session-value-panel'   => 'assets/js/session-value-panel.js',
		'mankai-session-payment-panel' => 'assets/js/session-payment-panel.js',
		// Booking details' status pill, which asks before a change the client hears about (sessions/status-confirm.php).
		'mankai-session-status-pick'   => 'assets/js/session-status-picker.js',
	);
	// The browser-drawn Sessions screen changes the status itself (the resource's `status` write): the page's script would answer the same click a second time.
	if ( function_exists( 'mankai_app_route_draws' ) && mankai_app_route_draws( 'sessions' ) ) {
		unset( $scripts['mankai-session-status-pick'] );
	}
	foreach ( $scripts as $handle => $js ) {
		wp_enqueue_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
		if ( 'mankai-session-status-pick' === $handle ) {
			wp_localize_script(
				$handle,
				'mankaiSessionStatusWords',
				array(
					'failed'  => __( 'Could not update status', 'mankai-crm' ),
					'updated' => __( 'Status updated', 'mankai-crm' ),
				)
			);
		}
	}
}
