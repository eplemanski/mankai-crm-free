<?php
/**
 * A fresh calendar nonce for a Calendar left open long, through WordPress's own Heartbeat, the way the browser-drawn
 * app gets its own (src/app/doors.php, mankai_app_refresh_nonces()): WordPress runs `wp_refresh_nonces` once the
 * page's nonces are in the second half of their life, and the calendar takes `mankai_cal.nonce` from the tick
 * (assets/js/cp-cal-page-host.js). Every calendar request checks this nonce (mankai_cal_ajax_require_nonce_json())
 * and the person's permission, as before.
 *
 * Loaded on every admin request: Heartbeat asks through admin-ajax.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the calendar's nonce to Heartbeat's fresh nonces, for whoever may use the calendar.
 *
 * A tab running an old build gets no nonce but the stale answer (mankai_app_heartbeat_is_stale(), from the
 * update-safety work; nothing changes until it is there).
 *
 * @param mixed               $response The Heartbeat answer so far.
 * @param array<string,mixed> $data     The beat's data.
 * @return array<string,mixed>
 */
function mankai_cal_refresh_nonces( $response, $data = array() ) {
	$response = is_array( $response ) ? $response : array();
	if ( function_exists( 'mankai_app_heartbeat_is_stale' ) && mankai_app_heartbeat_is_stale( $data ) ) {
		return mankai_app_heartbeat_stale( $response );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$response['mankai_cal'] = array( 'nonce' => wp_create_nonce( 'mankai_cal_nonce' ) );
	}
	return $response;
}
add_filter( 'wp_refresh_nonces', 'mankai_cal_refresh_nonces', 10, 2 );
