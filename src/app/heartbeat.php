<?php
/**
 * A tab left open across an update, as far as the old scripts it hosts are concerned (CONTRACT.md section 3, "A tab left
 * open across an update").
 *
 * Several screens are hosted: an old script still does the work and posts to its own handler (admin-ajax, REST), not
 * through the app's door, so the door's `stale_build` never sees those requests. This file is the one rule for them.
 *
 * - Heartbeat. The app page adds `mankai_build` ({ app, build }, the ones it was printed with) to every beat.
 *   mankai_app_heartbeat_is_stale() answers whether that tab is on an old build. A beat that names no build at all is
 *   from a page that is not the app (a PHP page with the route off, the phone app): it is never stale, and every
 *   refresh answers as it always did. A beat that names a build is judged as the door judges a request
 *   (mankai_app_client_is_stale()), and one that names it in a form that cannot be read counts as stale.
 *   Every beat of a stale tab is answered `mankai_stale: true` (heartbeat_received), and every nonce refresh answers
 *   that marker instead of a nonce (mankai_app_heartbeat_stale()).
 * - The hosted scripts' own requests. The shell adds the build headers `X-Mankai-App` and `X-Mankai-Build` to admin-ajax
 *   and Mankai REST requests made from an app page. A request that carries them from another build is refused before
 *   its handler runs (mankai_app_refuse_stale_ajax(), mankai_app_refuse_stale_rest()); one without them is not from
 *   the app and is left alone.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';

/**
 * Whether a Heartbeat beat comes from an app page of another build than the running one.
 *
 * @param mixed $data What the page sent with the beat.
 * @return bool False when the beat names no build (not an app page).
 */
function mankai_app_heartbeat_is_stale( $data ) {
	if ( ! is_array( $data ) || ! isset( $data['mankai_build'] ) ) {
		return false;
	}
	$named = $data['mankai_build'];
	if ( ! is_array( $named ) ) {
		return true;
	}
	return mankai_app_client_is_stale( $named['app'] ?? '', $named['build'] ?? '' );
}

/**
 * The answer of a nonce refresh to a stale tab: the marker, and nothing that would keep its scripts working.
 *
 * @param mixed $response The Heartbeat answer so far.
 * @return array<string,mixed>
 */
function mankai_app_heartbeat_stale( $response ) {
	$response                 = is_array( $response ) ? $response : array();
	$response['mankai_stale'] = true;
	return $response;
}

/**
 * Marks every beat of a stale tab (not only the ones in the second half of the nonces' life, which are the only ones
 * WordPress offers to wp_refresh_nonces), so the tab hears of the update within one beat.
 *
 * @param mixed $response The Heartbeat answer so far.
 * @param mixed $data     What the page sent with the beat.
 * @return array<string,mixed>
 */
function mankai_app_heartbeat_received( $response, $data = array() ) {
	if ( mankai_app_heartbeat_is_stale( $data ) ) {
		return mankai_app_heartbeat_stale( $response );
	}
	return is_array( $response ) ? $response : array();
}

/**
 * Whether a request made by a hosted script comes from an app page of another build. A request without the build
 * headers is not from the app and is never stale.
 *
 * @return bool
 */
function mankai_app_request_is_stale() {
	if ( null === mankai_request_server_scalar( 'HTTP_X_MANKAI_BUILD' ) && null === mankai_request_server_scalar( 'HTTP_X_MANKAI_APP' ) ) {
		return false;
	}
	$app   = mankai_request_server_text( 'HTTP_X_MANKAI_APP' );
	$build = mankai_request_server_text( 'HTTP_X_MANKAI_BUILD' );
	return mankai_app_client_is_stale( $app, $build );
}

/**
 * Refuses an admin-ajax request of a stale app page before its handler runs, in the shape the hosted scripts already
 * show as a failed check (HTTP 403, `success: false`, a message): the message tells the person to reload. The app's
 * own door (it judges the build itself) and Heartbeat (it answers the stale marker) are let through.
 *
 * @return void
 */
function mankai_app_refuse_stale_ajax() {
	if ( ! wp_doing_ajax() ) {
		return;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only names the action; the handler checks its own nonce.
	if ( in_array( $action, array( 'mankai_app', 'heartbeat' ), true ) || ! mankai_app_request_is_stale() ) {
		return;
	}
	nocache_headers();
	wp_send_json_error(
		array(
			'message' => mankai_app_error_messages()['stale_build'],
			'code'    => 'stale_build',
		),
		403
	);
}

/**
 * Refuses a Mankai REST request of a stale app page before its route runs (the door's own route judges the build
 * itself).
 *
 * @param mixed                 $result  The result so far.
 * @param WP_REST_Server|mixed  $server  The server.
 * @param WP_REST_Request|mixed $request The request.
 * @return mixed A WP_Error for a stale app page, otherwise the result as it was.
 */
function mankai_app_refuse_stale_rest( $result, $server, $request ) {
	unset( $server );
	if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
		return $result;
	}
	$route = untrailingslashit( (string) $request->get_route() );
	$space = '/' . mankai_app_rest_namespace();
	$door  = $space . '/app';
	if ( 0 !== strpos( $route, $space . '/' ) || $route === $door || ! mankai_app_request_is_stale() ) {
		return $result;
	}
	return new WP_Error( 'mankai_app_stale_build', mankai_app_error_messages()['stale_build'], array( 'status' => 403 ) );
}

add_filter( 'heartbeat_received', 'mankai_app_heartbeat_received', 10, 2 );
add_action( 'admin_init', 'mankai_app_refuse_stale_ajax', 1 );
add_filter( 'rest_pre_dispatch', 'mankai_app_refuse_stale_rest', 10, 3 );
