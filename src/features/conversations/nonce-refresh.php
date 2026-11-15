<?php
/**
 * Fresh Messages tokens for a Messages tab left open long, through WordPress's own Heartbeat, the way the browser-drawn
 * app gets its own (src/app/doors.php, mankai_app_refresh_nonces()): WordPress runs `wp_refresh_nonces` once the
 * page's nonces are in the second half of their life. The answer carries the REST nonce every Messages request is
 * sent with (`X-WP-Nonce`) and, for the conversation the page says is open (`mankai_conv` in the Heartbeat's data,
 * added by assets/js/cp-conv-page-host.js), the token its writes carry (`X-CP-Conv-CSRF`, mankai_conv_csrf_token()).
 * The routes check them and the person's permission as before.
 *
 * Loaded on every admin request: Heartbeat asks through admin-ajax.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the Messages tokens to Heartbeat's fresh nonces, for staff who use Messages.
 *
 * @param mixed $response The Heartbeat answer so far.
 * @param mixed $data     What the page sent with the beat.
 * @return array<string,mixed>
 */
function mankai_conv_refresh_nonces( $response, $data = array() ) {
	$response = is_array( $response ) ? $response : array();
	if ( function_exists( 'mankai_app_heartbeat_is_stale' ) && mankai_app_heartbeat_is_stale( $data ) ) {
		return mankai_app_heartbeat_stale( $response );
	}
	if ( ! function_exists( 'mankai_conv_user_is_staff' ) || ! mankai_conv_user_is_staff() ) {
		return $response;
	}
	$fresh = array( 'restNonce' => wp_create_nonce( 'wp_rest' ) );
	$open  = is_array( $data ) && isset( $data['mankai_conv'] ) && is_array( $data['mankai_conv'] ) ? absint( $data['mankai_conv']['conversation'] ?? 0 ) : 0;
	if ( $open && function_exists( 'mankai_conv_get' ) && is_array( mankai_conv_get( $open ) ) ) {
		$fresh['conversation'] = $open;
		$fresh['csrf']         = mankai_conv_csrf_token( $open );
	}
	$response['mankai_conv'] = $fresh;
	return $response;
}
add_filter( 'wp_refresh_nonces', 'mankai_conv_refresh_nonces', 10, 2 );
