<?php
/**
 * Pinned conversations — a per-staff shortlist at the top of the workspace.
 *
 * Pins are personal triage state, so they live in user meta, not on the
 * conversation row. Pinning never changes bucket membership or ordering for
 * anyone else.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User-meta key holding the pinned conversation IDs.
 *
 * @return string
 */
function mankai_conv_pins_meta_key() {
	return 'mankai_conv_pins';
}

/**
 * Hard cap. A pin list longer than this stops being a shortlist.
 *
 * @return int
 */
function mankai_conv_pins_max() {
	return 12;
}

/**
 * Pinned conversation IDs for a staff user, newest pin first.
 *
 * @param int $user_id User ID. 0 = current user.
 * @return int[]
 */
function mankai_conv_pins_get( $user_id = 0 ) {
	$user_id = absint( $user_id );
	if ( ! $user_id && function_exists( 'get_current_user_id' ) ) {
		$user_id = absint( get_current_user_id() );
	}
	if ( ! $user_id || ! function_exists( 'get_user_meta' ) ) {
		return array();
	}
	$raw = get_user_meta( $user_id, mankai_conv_pins_meta_key(), true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $id ) {
		$id = absint( $id );
		if ( $id && ! in_array( $id, $out, true ) ) {
			$out[] = $id;
		}
	}
	return array_slice( $out, 0, mankai_conv_pins_max() );
}

/**
 * Pin or unpin a conversation for a staff user.
 *
 * @param int  $conversation_id Conversation ID.
 * @param bool $pinned          Desired state.
 * @param int  $user_id         User ID. 0 = current user.
 * @return array{ok:bool, pinned:bool, pins:int[], error?:string}
 */
function mankai_conv_pin_set( $conversation_id, $pinned, $user_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	if ( ! $user_id && function_exists( 'get_current_user_id' ) ) {
		$user_id = absint( get_current_user_id() );
	}
	$pins = mankai_conv_pins_get( $user_id );
	$fail = array(
		'ok'     => false,
		'pinned' => in_array( $conversation_id, $pins, true ),
		'pins'   => $pins,
	);
	if ( ! $conversation_id || ! $user_id || ! function_exists( 'update_user_meta' ) ) {
		$fail['error'] = 'invalid';
		return $fail;
	}
	if ( function_exists( 'mankai_conv_get' ) && ! mankai_conv_get( $conversation_id ) ) {
		$fail['error'] = 'not_found';
		return $fail;
	}

	$next = array_values( array_diff( $pins, array( $conversation_id ) ) );
	if ( $pinned ) {
		if ( count( $next ) >= mankai_conv_pins_max() ) {
			$fail['error'] = 'limit';
			return $fail;
		}
		array_unshift( $next, $conversation_id );
	}
	update_user_meta( $user_id, mankai_conv_pins_meta_key(), $next );
	return array(
		'ok'     => true,
		'pinned' => (bool) $pinned,
		'pins'   => $next,
	);
}

/**
 * Register the pin toggle route.
 *
 * @return void
 */
function mankai_conv_pins_rest_register() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/pin',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_pins_rest_toggle',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
			'args'                => array(
				'id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}

/**
 * POST /conversations/{id}/pin — body { pinned: bool }.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_pins_rest_toggle( $request ) {
	$id     = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$pinned = is_object( $request ) && method_exists( $request, 'get_param' ) ? (bool) $request->get_param( 'pinned' ) : false;
	$result = mankai_conv_pin_set( $id, $pinned );
	return new WP_REST_Response( $result, ! empty( $result['ok'] ) ? 200 : 400 );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'rest_api_init', 'mankai_conv_pins_rest_register' );
}
