<?php
/**
 * Guided chat, staff side: the cards that say "Someone wants to chat live".
 *
 * A visitor who asks for a person in the chat bubble creates a request (live-handoff.php). Every open CRM screen
 * asks for the pending requests while the tab is visible (assets/js/guided-chat-staff.js) and shows one card for
 * each, with Accept and Not now. The script and the card styles load on the same screens as the unread listener
 * (features/conversations/unread-summary.php), only while live chat requests are switched on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Words the request cards use.
 *
 * @return array<string,string>
 */
function mankai_gchat_staff_request_strings() {
	return array(
		'title'       => __( 'Someone wants to chat live', 'mankai-crm' ),
		'visitor'     => __( 'A website visitor', 'mankai-crm' ),
		'accept'      => __( 'Accept', 'mankai-crm' ),
		'decline'     => __( 'Not now', 'mankai-crm' ),
		'opening'     => __( 'Opening the chat…', 'mankai-crm' ),
		'taken'       => __( 'Someone else already answered.', 'mankai-crm' ),
		'ended'       => __( 'This chat request has ended.', 'mankai-crm' ),
		'yours'       => __( 'You answered this chat.', 'mankai-crm' ),
		'open'        => __( 'Open chat', 'mankai-crm' ),
		'close'       => __( 'Close', 'mankai-crm' ),
		'error'       => __( 'That did not work. Try again.', 'mankai-crm' ),
		'secondsOne'  => __( '1 second left', 'mankai-crm' ),
		/* translators: %d: seconds the visitor will still wait. */
		'secondsMany' => __( '%d seconds left', 'mankai-crm' ),
	);
}

/**
 * Whether this request is one where the cards can help: a person at a CRM screen (the desktop CRM or the phone app),
 * with the assistant, its live chat requests and the chat bubble all switched on.
 *
 * @return bool
 */
function mankai_gchat_staff_requests_wanted() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return false;
	}
	// CRM screens only (the same test the unread listener uses).
	if ( ! function_exists( 'mankai_admin_portal_is_plugin_screen' ) || ! mankai_admin_portal_is_plugin_screen() ) {
		return false;
	}
	if ( ! ( function_exists( 'mankai_conv_rest_is_staff' ) ? mankai_conv_rest_is_staff() : mankai_conv_user_is_staff() ) ) {
		return false;
	}
	$settings = mankai_gchat_get_settings();
	if ( empty( $settings['enabled'] ) || empty( $settings['live_handoff'] ) ) {
		return false;
	}
	$chat = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	return ! array_key_exists( 'widget_enabled', $chat ) || ! empty( $chat['widget_enabled'] );
}

/**
 * Where Accept goes on a phone: the phone app's own thread screen, with %d for the conversation. A phone never opens
 * the desktop CRM, so on the desktop (and anywhere the phone app is not in use) the answer is empty and the script
 * uses the address the server sends.
 *
 * @return string
 */
function mankai_gchat_staff_phone_thread_template() {
	if ( ! function_exists( 'mankai_admin_portal_is_mobile_surface' ) || ! mankai_admin_portal_is_mobile_surface() || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	// The address mankai_mobile_communications_thread_url() builds (the phone code is not loaded yet at this point).
	$url = mankai_admin_portal_url(
		'communications',
		array(
			'conversation' => 999001,
			'cp_surface'   => 'mobile',
		)
	);
	return str_replace( '999001', '%d', $url );
}

/**
 * The waiting live chat requests a CRM page prints as the cards' first answer, or null for someone the pending route
 * would refuse (the same permission check as GET /guided/live/pending). The rows are that route's own
 * (mankai_gchat_live_for_staff()), as of the moment the page was made.
 *
 * @return array<int,array<string,mixed>>|null
 */
function mankai_gchat_staff_initial_requests() {
	if ( is_wp_error( mankai_conv_rest_staff_permission() ) ) {
		return null;
	}
	return mankai_gchat_live_for_staff( get_current_user_id() );
}

/**
 * Loads the cards' script and styles on CRM screens.
 *
 * The listener's open-thread rule does not apply: a person reading a thread still wants to hear that a visitor is
 * waiting, and this poll is a different request from the thread's own.
 *
 * @return void
 */
function mankai_gchat_enqueue_staff_requests() {
	if ( ! mankai_gchat_staff_requests_wanted() ) {
		return;
	}
	$base    = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	$version = static function ( $rel ) use ( $base ) {
		return function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, $base ) : $base;
	};
	$css     = 'assets/css/guided-chat-requests.css';
	$js      = 'assets/js/guided-chat-staff.js';
	wp_enqueue_style( 'mankai-guided-chat-requests', plugins_url( $css, MANKAI_PORTAL_FILE ), array(), $version( $css ) );
	wp_enqueue_script( 'mankai-guided-chat-staff', plugins_url( $js, MANKAI_PORTAL_FILE ), array(), $version( $js ), true );
	$config = array(
		'restRoot'  => esc_url_raw( rest_url( 'mankai-crm/v1/guided/live/' ) ),
		'nonce'     => wp_create_nonce( 'wp_rest' ),
		'threadUrl' => esc_url_raw( mankai_gchat_staff_phone_thread_template() ),
		'strings'   => mankai_gchat_staff_request_strings(),
	);
	// The first answer rides with the page, so the cards' script does not ask for it at load.
	// The beacon file that brings the poll forward when a request changes (request-beacon.php), when it can be read.
	$beacon = mankai_gchat_beacon_url();
	if ( '' !== $beacon ) {
		$config['beaconUrl'] = $beacon;
		$config['beaconSeq'] = mankai_gchat_beacon_seq();
	}
	$initial = mankai_gchat_staff_initial_requests();
	if ( null !== $initial ) {
		$config['initialRequests'] = $initial;
	}
	wp_localize_script( 'mankai-guided-chat-staff', 'mankaiGchatStaff', $config );
}
add_action( 'wp_enqueue_scripts', 'mankai_gchat_enqueue_staff_requests', 30 );
add_action( 'admin_enqueue_scripts', 'mankai_gchat_enqueue_staff_requests', 30 );
