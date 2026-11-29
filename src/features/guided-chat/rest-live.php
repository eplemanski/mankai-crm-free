<?php
/**
 * Guided chat REST routes for the live chat request: the visitor's side (public, verified by the visitor token) and
 * the staff side (signed-in staff with the REST nonce).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the live chat routes.
 *
 * @return void
 */
function mankai_gchat_rest_live_register() {
	$public = array(
		'live/request' => array( 'POST', 'mankai_gchat_rest_live_request' ),
		'live/status'  => array( 'GET', 'mankai_gchat_rest_live_status' ),
		'live/cancel'  => array( 'POST', 'mankai_gchat_rest_live_cancel' ),
	);
	foreach ( $public as $path => $route ) {
		register_rest_route(
			'mankai-crm/v1',
			'/public/guided/' . $path,
			array(
				'methods'             => $route[0],
				'callback'            => $route[1],
				// Needs the chat to be on and the signed visitor token (mankai_gchat_rest_visitor_permission(), rest.php); the callback then checks the rate limit and, on a write, that it comes from this site (mankai_gchat_gate()).
				'permission_callback' => 'mankai_gchat_rest_visitor_permission',
			)
		);
	}
	register_rest_route(
		'mankai-crm/v1',
		'/guided/live/pending',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_gchat_rest_staff_pending',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/guided/live/respond',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_gchat_rest_staff_respond',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/guided/live/state',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_gchat_rest_staff_state',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
}

/**
 * POST live/request: ask someone to chat now.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_live_request( $request ) {
	$sid = mankai_gchat_gate( $request, 'live', 4, 600, true, 'live' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	// A second budget on the address alone, as holds have: a script minting chat ids cannot keep every waiting slot
	// to itself. Only requests that were made count.
	if ( ! mankai_gchat_budget_take( 'live_ip', 10, HOUR_IN_SECONDS ) ) {
		return mankai_gchat_fail( 'busy', __( 'Several people are asking to chat. Please try again in a minute.', 'mankai-crm' ), 409 );
	}
	$row = mankai_gchat_live_request(
		$sid,
		mankai_gchat_text( $request, 'name' ),
		mankai_gchat_summary_line( mankai_gchat_param( $request, 'context' ) )
	);
	if ( is_wp_error( $row ) ) {
		mankai_gchat_budget_give_back( 'live_ip' );
		$code = $row->get_error_code();
		// Nobody is online after all: the reply offers a message, so the form comes with it, as under the "nobody is online" topic.
		$extra = 'offline' === $code ? array( 'blocks' => mankai_gchat_message_form_blocks() ) : array();
		return mankai_gchat_fail( $code, 'offline' === $code ? mankai_gchat_say( 'live_offline' ) : $row->get_error_message(), 'limit' === $code ? 429 : 409, $extra );
	}
	return mankai_gchat_ok(
		array(
			'id'         => $row['id'],
			'say'        => mankai_gchat_say( 'live_waiting', array( 'seconds' => (string) MANKAI_GCHAT_LIVE_WAIT ) ),
			'expires_in' => max( 0, (int) $row['expires'] - time() ),
		)
	);
}

/**
 * GET live/status: where the visitor's request stands.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_live_status( $request ) {
	$sid = mankai_gchat_gate( $request, 'live_poll', 120, 60 );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$row = mankai_gchat_live_get( mankai_gchat_text( $request, 'id' ) );
	if ( ! $row || $row['sid'] !== $sid ) {
		return mankai_gchat_ok(
			array(
				'state'        => 'gone',
				'say'          => '',
				'blocks'       => array(),
				'expires_in'   => 0,
				'conversation' => false,
			)
		);
	}
	$state = (string) $row['state'];
	if ( 'accepted' === $state ) {
		mankai_gchat_live_hand_over( $row );
	}
	$say_for = array(
		'pending'   => array( 'live_waiting', array( 'seconds' => (string) MANKAI_GCHAT_LIVE_WAIT ) ),
		'accepted'  => array( 'live_accepted', array( 'staff' => (string) strtok( (string) $row['staff_name'], ' ' ) ) ),
		'declined'  => array( 'live_declined', array() ),
		'expired'   => array( 'live_timeout', array() ),
		'cancelled' => array( '', array() ),
	);
	$say     = $say_for[ $state ] ?? array( '', array() );
	return mankai_gchat_ok(
		array(
			'state'        => $state,
			'say'          => '' !== $say[0] ? mankai_gchat_say( $say[0], $say[1] ) : '',
			// Both replies offer a message ("leave a message"), so the form goes right under them.
			'blocks'       => in_array( $state, array( 'expired', 'declined' ), true ) ? mankai_gchat_message_form_blocks() : array(),
			'expires_in'   => 'pending' === $state ? max( 0, (int) $row['expires'] - time() ) : 0,
			'conversation' => 'accepted' === $state,
		)
	);
}

/**
 * POST live/cancel: the visitor no longer wants to wait.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_live_cancel( $request ) {
	$sid = mankai_gchat_gate( $request, 'live_poll', 120, 60, true );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	mankai_gchat_live_cancel( mankai_gchat_text( $request, 'id' ), $sid );
	return mankai_gchat_ok( array() );
}

/**
 * GET /guided/live/pending: the requests this staff member still has to answer.
 *
 * A visible CRM tab asking also counts as being online, the same signal the unread poll sends. With unread=1 the
 * answer also carries the unread summary (the listener's question), so one request serves both scripts.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_staff_pending( $request ) {
	$uid = get_current_user_id();
	if ( absint( $request->get_param( 'visible' ) ) && function_exists( 'mankai_conv_staff_mark_seen' ) ) {
		mankai_conv_staff_mark_seen( $uid, true );
	}
	$answer = array(
		'requests' => mankai_gchat_live_for_staff( $uid ),
		// The number the request beacon file should show (request-beacon.php): the screen compares the two.
		'beacon'   => mankai_gchat_beacon_seq(),
	);
	if ( absint( $request->get_param( 'unread' ) ) && function_exists( 'mankai_conv_unread_summary_payload' ) && function_exists( 'mankai_conv_rest_is_staff' ) && mankai_conv_rest_is_staff() ) {
		$answer['unread'] = mankai_conv_unread_summary_payload( $uid, $request );
	}
	return mankai_gchat_ok( $answer );
}

/**
 * The refusal for a staff member who does not get chat requests ("Who gets chat requests" in the chat settings;
 * nobody ticked there means everyone who answers Messages), or null for one who does.
 *
 * @param int $uid Staff user ID.
 * @return WP_REST_Response|null
 */
function mankai_gchat_rest_staff_not_listed( $uid ) {
	if ( in_array( absint( $uid ), mankai_gchat_live_staff_ids(), true ) ) {
		return null;
	}
	return mankai_gchat_fail( 'forbidden', __( 'Chat requests go to other people on your team.', 'mankai-crm' ), 403 );
}

/**
 * GET /guided/live/state: where one request stands for this staff member (a notification about it was tapped).
 * Only the people who get chat requests may look, as only they may answer.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_staff_state( $request ) {
	$uid     = get_current_user_id();
	$refusal = mankai_gchat_rest_staff_not_listed( $uid );
	if ( $refusal ) {
		return $refusal;
	}
	$id                  = mankai_gchat_text( $request, 'id' );
	$state               = mankai_gchat_live_state_for_staff( $id, $uid );
	$state['thread_url'] = 'yours' === $state['state'] && function_exists( 'mankai_conv_staff_thread_url' ) ? (string) mankai_conv_staff_thread_url( $state['conversation'] ) : '';
	// Whether the key of the notice that opened the page is this request's own: only then may opening it answer.
	$key = mankai_gchat_text( $request, 'key' );
	return mankai_gchat_ok(
		array(
			'request' => $state,
			'link_ok' => '' !== $key && hash_equals( mankai_gchat_live_accept_key( $id ), $key ),
		)
	);
}

/**
 * POST /guided/live/respond: accept or decline a request. Only the people who get chat requests may answer one.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_staff_respond( $request ) {
	$uid     = get_current_user_id();
	$refusal = mankai_gchat_rest_staff_not_listed( $uid );
	if ( $refusal ) {
		return $refusal;
	}
	$id     = mankai_gchat_text( $request, 'id' );
	$action = sanitize_key( mankai_gchat_text( $request, 'action' ) );
	if ( 'decline' === $action ) {
		$row = mankai_gchat_live_decline( $id, $uid );
		return is_wp_error( $row ) ? mankai_gchat_fail( 'gone', $row->get_error_message(), 404 ) : mankai_gchat_ok(
			array(
				'state'      => $row['state'],
				'thread_url' => '',
				'message'    => '',
			)
		);
	}
	if ( 'accept' !== $action ) {
		return mankai_gchat_fail( 'invalid', __( 'Unknown answer.', 'mankai-crm' ), 400 );
	}
	$row = mankai_gchat_live_accept( $id, $uid );
	if ( is_wp_error( $row ) ) {
		return mankai_gchat_fail( $row->get_error_code(), $row->get_error_message(), 'taken' === $row->get_error_code() ? 409 : 404 );
	}
	return mankai_gchat_ok(
		array(
			'state'        => 'accepted',
			'thread_url'   => function_exists( 'mankai_conv_staff_thread_url' ) ? (string) mankai_conv_staff_thread_url( (int) $row['conversation'] ) : '',
			'conversation' => (int) $row['conversation'],
			'message'      => '',
		)
	);
}
