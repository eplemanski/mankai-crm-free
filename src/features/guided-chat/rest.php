<?php
/**
 * Guided chat public REST routes under `mankai-crm/v1/public/guided/`.
 *
 * Open to visitors. Bootstrap, which hands out the signed visitor token, is the only open route; every other route's
 * permission callback needs the chat to be on and that token (mankai_gchat_rest_visitor_permission()), and each
 * callback then checks the rest itself (session.php): a write must come from this site, and every route has a rate limit. Answers carry
 * the studio's own data and nothing about anyone else: a day is open or it is not, with no word of who booked it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rest-live.php';

/**
 * Registers the public routes. The staff routes are in rest-live.php.
 *
 * @return void
 */
function mankai_gchat_rest_register() {
	register_rest_route(
		'mankai-crm/v1',
		'/public/guided/bootstrap',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_gchat_rest_bootstrap',
			// Public route: a visitor has nothing yet, so this is where the signed visitor token is handed out. The callback checks that the chat is on and rate limits each address (mankai_gchat_rate_ok()), and it reads only the studio's own greeting and topics.
			'permission_callback' => '__return_true',
		)
	);
	$routes = array(
		'topic'       => array( 'GET', 'mankai_gchat_rest_topic' ),
		'dates'       => array( 'GET', 'mankai_gchat_rest_dates' ),
		'day'         => array( 'GET', 'mankai_gchat_rest_day' ),
		'hold'        => array( 'POST', 'mankai_gchat_rest_hold' ),
		'hold-status' => array( 'GET', 'mankai_gchat_rest_hold_status' ),
		'message'     => array( 'POST', 'mankai_gchat_rest_message' ),
		'confirm'     => array( 'POST', 'mankai_gchat_rest_confirm' ),
		'resend'      => array( 'POST', 'mankai_gchat_rest_resend' ),
	);
	foreach ( $routes as $path => $route ) {
		register_rest_route(
			'mankai-crm/v1',
			'/public/guided/' . $path,
			array(
				'methods'             => $route[0],
				'callback'            => $route[1],
				// Needs the chat to be on and the signed visitor token bootstrap handed out (mankai_gchat_rest_visitor_permission()); the callback then checks the topic, the rate limit and, on a write, that it comes from this site (mankai_gchat_gate()).
				'permission_callback' => 'mankai_gchat_rest_visitor_permission',
			)
		);
	}
	mankai_gchat_rest_live_register();
}
add_action( 'rest_api_init', 'mankai_gchat_rest_register' );

/**
 * Permission callback for the guided chat's visitor routes: the chat must be on and the request must carry a valid
 * signed visitor token (the one bootstrap hands out, sent in the X-Mankai-Gchat-Token header). The refusals carry the
 * same codes the callbacks' own gate uses ('closed', 'token'), so the chat page reads them as before.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function mankai_gchat_rest_visitor_permission( $request ) {
	if ( ! mankai_gchat_is_live() ) {
		return new WP_Error( 'closed', __( 'The chat is not available.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( '' === mankai_gchat_token_sid( mankai_gchat_request_token( $request ) ) ) {
		return new WP_Error( 'token', __( 'Please close the chat and open it again.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Whether the visitor has a conversation to carry on (the chat bubble's own cookie points at a live one).
 *
 * @return bool
 */
function mankai_gchat_visitor_has_conversation() {
	if ( ! function_exists( 'mankai_conv_public_visitor_payload' ) || ! function_exists( 'mankai_conv_get' ) ) {
		return false;
	}
	$payload = mankai_conv_public_visitor_payload();
	$cid     = is_array( $payload ) ? absint( mankai_conv_public_resume_conversation_id( $payload ) ) : 0;
	$conv    = $cid ? mankai_conv_get( $cid ) : null;
	return is_array( $conv ) && 'archived' !== (string) ( $conv['status'] ?? '' );
}

/**
 * GET bootstrap: the token, the greeting and the topics.
 *
 * @return WP_REST_Response
 */
function mankai_gchat_rest_bootstrap() {
	if ( ! mankai_gchat_is_live() ) {
		return mankai_gchat_fail( 'closed', __( 'The chat is not available.', 'mankai-crm' ), 403 );
	}
	if ( ! mankai_gchat_rate_ok( 'boot', '', 30, 60 ) ) {
		return mankai_gchat_fail( 'rate', __( 'Please wait a moment, then try again.', 'mankai-crm' ), 429 );
	}
	return mankai_gchat_ok(
		array(
			'token'           => mankai_gchat_issue_token(),
			'assistant_label' => mankai_gchat_assistant_name(),
			'assistant_photo' => mankai_gchat_assistant_photo_url(),
			'assistant_back'  => mankai_gchat_say( 'assistant_back' ),
			'greeting'        => mankai_gchat_say( 'greeting' ),
			'note'            => mankai_gchat_say( 'greeting_note' ),
			'anything_else'   => mankai_gchat_say( 'anything_else' ),
			'hold_ended'      => mankai_gchat_say( 'hold_ended' ),
			'topics'          => mankai_gchat_topics(),
			'conversation'    => array(
				'exists' => mankai_gchat_visitor_has_conversation(),
				'unread' => 0,
			),
			'live'            => array( 'available' => mankai_gchat_live_available() ),
			'today'           => mankai_gchat_today(),
		)
	);
}

/**
 * GET topic: the blocks a topic answers with.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_topic( $request ) {
	$sid = mankai_gchat_gate( $request, 'topic', 60, 60 );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$key    = sanitize_key( mankai_gchat_text( $request, 'key' ) );
	$blocks = mankai_gchat_topic_blocks( $key );
	if ( null === $blocks ) {
		return mankai_gchat_fail( 'invalid', __( 'I cannot help with that here.', 'mankai-crm' ), 404 );
	}
	return mankai_gchat_ok(
		array(
			'key'    => $key,
			'blocks' => $blocks,
		)
	);
}

/**
 * The session type key a request names: empty for any, or a bookable type.
 *
 * @param WP_REST_Request $request Request.
 * @return string|null Null when the key names no bookable type.
 */
function mankai_gchat_request_type( $request ) {
	$type = sanitize_key( mankai_gchat_text( $request, 'type' ) );
	return ( '' === $type || null !== mankai_gchat_bookable_type( $type ) ) ? $type : null;
}

/**
 * GET dates: the open days of a month.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_dates( $request ) {
	$sid = mankai_gchat_gate( $request, 'dates', 40, 60, false, 'dates' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$month = sanitize_text_field( mankai_gchat_text( $request, 'month' ) );
	$type  = mankai_gchat_request_type( $request );
	if ( null === $type || ! mankai_gchat_month_in_window( $month ) ) {
		return mankai_gchat_fail( 'invalid', __( 'I can only check days that can be booked online.', 'mankai-crm' ), 400 );
	}
	list( $first, $last ) = mankai_gchat_window();
	return mankai_gchat_ok(
		array(
			'month' => $month,
			'days'  => mankai_gchat_open_days( $month, $type ),
			'prev'  => strcmp( $month, substr( $first, 0, 7 ) ) > 0,
			'next'  => strcmp( $month, substr( $last, 0, 7 ) ) < 0,
			'type'  => $type,
			'today' => mankai_gchat_today(),
		)
	);
}

/**
 * GET day: whether one day is open, the sessions and times that fit, or other days to try.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_day( $request ) {
	$sid = mankai_gchat_gate( $request, 'day', 40, 60, false, 'dates' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$date = sanitize_text_field( mankai_gchat_text( $request, 'date' ) );
	$type = mankai_gchat_request_type( $request );
	if ( null === $type || ! mankai_gchat_date_in_window( $date ) ) {
		return mankai_gchat_fail( 'invalid', __( 'I can only check days that can be booked online.', 'mankai-crm' ), 400 );
	}
	$type_row = '' !== $type ? mankai_gchat_bookable_type( $type ) : null;
	$vars     = array(
		'date' => mankai_gchat_date_label( $date ),
		'type' => null !== $type_row ? mankai_gchat_type_name( $type_row ) : '',
	);
	$day      = mankai_gchat_day( $date, $type );
	// A day picked from the suggestions asks which time works, instead of the first time offering.
	$alt = (bool) absint( $request->get_param( 'alt' ) );
	return mankai_gchat_ok( $day['open'] ? mankai_gchat_day_open_answer( $date, $day, $vars, $alt ) : mankai_gchat_day_closed_answer( $date, $type, $vars ) );
}

/**
 * The answer for an open day.
 *
 * @param string              $date Y-m-d.
 * @param array<string,mixed> $day  mankai_gchat_day().
 * @param array<string,mixed> $vars Wording placeholders.
 * @param bool                $alt  The visitor picked this day from the suggested days.
 * @return array<string,mixed>
 */
function mankai_gchat_day_open_answer( $date, array $day, array $vars, $alt = false ) {
	return array(
		'date'         => $date,
		'label'        => $vars['date'],
		'open'         => true,
		'say'          => mankai_gchat_say( 'date_open', $vars ),
		'types'        => $day['types'],
		'types_say'    => $day['types'] ? mankai_gchat_say( 'date_open_types', $vars ) : '',
		'type'         => $day['type'],
		'times'        => $day['times'],
		'times_say'    => $day['times'] ? mankai_gchat_say( $alt ? 'alt_pick_time' : 'date_pick_time', $vars ) : '',
		'alternatives' => array(),
		'alt_say'      => '',
		'book'         => array(
			'url'   => mankai_gchat_book_url( $day['type'], $date ),
			'label' => __( 'Book this date', 'mankai-crm' ),
		),
	);
}

/**
 * The answer for a day that is not open: the nearest days that are.
 *
 * @param string               $date Y-m-d.
 * @param string               $type Session type key (may be empty).
 * @param array<string,string> $vars Wording placeholders.
 * @return array<string,mixed>
 */
function mankai_gchat_day_closed_answer( $date, $type, array $vars ) {
	$near = array();
	foreach ( mankai_gchat_nearest_open_days( $date, $type, 4 ) as $day ) {
		$near[] = array(
			'date'  => $day,
			'label' => mankai_gchat_date_label( $day ),
		);
	}
	return array(
		'date'         => $date,
		'label'        => $vars['date'],
		'open'         => false,
		'say'          => mankai_gchat_say( 'date_unavailable', $vars ),
		'types'        => array(),
		'types_say'    => '',
		'type'         => $type,
		'times'        => array(),
		'times_say'    => '',
		'alternatives' => $near,
		'alt_say'      => mankai_gchat_say( $near ? 'alt_intro' : 'alt_none', $vars ),
		'book'         => null,
	);
}

/**
 * POST hold: holds one time for the visitor while they book it.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_hold( $request ) {
	$sid = mankai_gchat_gate( $request, 'hold', 12, 600, true, 'dates' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$date = sanitize_text_field( mankai_gchat_text( $request, 'date' ) );
	$time = sanitize_text_field( mankai_gchat_text( $request, 'time' ) );
	$type = mankai_gchat_request_type( $request );
	if ( null === $type || '' === $type || ! mankai_gchat_date_in_window( $date ) ) {
		return mankai_gchat_fail( 'invalid', __( 'I cannot hold that time.', 'mankai-crm' ), 400 );
	}
	// A second budget on the address alone, so a script that mints visitor ids cannot hold the calendar. It counts holds
	// that were made (a first hold, a longer hold of the same time and a hold again after it ended all count), never requests that fail.
	if ( ! mankai_gchat_budget_take( 'hold_ip', 6, HOUR_IN_SECONDS ) ) {
		return mankai_gchat_fail( 'rate', mankai_gchat_say( 'hold_limit', array( 'minutes' => (string) mankai_gchat_get_settings()['hold_minutes'] ) ), 429 );
	}
	$held = mankai_gchat_hold_take( $sid, $date, $time, $type );
	if ( is_wp_error( $held ) ) {
		mankai_gchat_budget_give_back( 'hold_ip' );
		return mankai_gchat_hold_refusal( $held, $date, $type );
	}
	$vars = array(
		'date'    => mankai_gchat_date_label( $date ),
		'time'    => mankai_gchat_time_label( $held['time'] ),
		'minutes' => (string) $held['minutes'],
		'type'    => mankai_gchat_type_name( (array) mankai_gchat_bookable_type( $type ) ),
	);
	return mankai_gchat_ok(
		array(
			'say'        => mankai_gchat_say( 'hold_made', $vars ),
			'minutes'    => $held['minutes'],
			'expires_in' => $held['expires_in'],
			'when'       => mankai_gchat_when_label( $date, $held['time'] ),
			'book'       => array(
				'url'   => mankai_gchat_book_url( $type, $date, $held['time'], $held['token'] ),
				'label' => __( 'Book now', 'mankai-crm' ),
			),
		)
	);
}

/**
 * GET hold-status: whether the visitor's held time is still theirs, and for how many seconds.
 *
 * The chat bubble asks once on each page while it shows the "Held 9:25" pill (assets/js/cp-guided-chat-hold.js),
 * with the token the chat had when it took the hold. The time is no longer held once it ran out, was let go, or a
 * booking used it up, so the pill goes away then. Says nothing about anyone else's times.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_hold_status( $request ) {
	$sid = mankai_gchat_gate( $request, 'hold_status', 30, 60, false, 'dates' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	// The calendar's own hold row says how long is left: the booking page refreshes it while the visitor books.
	$hold = mankai_gchat_hold_of( $sid );
	$owns = is_array( $hold ) && mankai_pi_slot_hold_owned_by( $hold['date'], $hold['time'], mankai_gchat_hold_owner( (string) $hold['secret'] ) );
	$row  = $owns ? mankai_pi_slot_hold_get( $hold['date'], $hold['time'] ) : null;
	$left = is_array( $row ) ? max( 0, (int) ( $row['expires'] ?? 0 ) - time() ) : 0;
	return mankai_gchat_ok(
		array(
			'live'       => $left > 0,
			'expires_in' => $left,
		)
	);
}

/**
 * The answer for a hold that was refused.
 *
 * @param WP_Error $error Error from mankai_gchat_hold_take().
 * @param string   $date  Y-m-d.
 * @param string   $type  Session type key.
 * @return WP_REST_Response
 */
function mankai_gchat_hold_refusal( WP_Error $error, $date, $type ) {
	$code = $error->get_error_code();
	if ( 'limit' === $code ) {
		return mankai_gchat_fail( 'limit', mankai_gchat_say( 'hold_limit', array( 'minutes' => (string) mankai_gchat_get_settings()['hold_minutes'] ) ), 429 );
	}
	if ( 'taken' === $code ) {
		return mankai_gchat_fail( 'taken', mankai_gchat_say( 'hold_taken', array( 'date' => mankai_gchat_date_label( $date ) ) ), 409, array( 'times' => mankai_gchat_type_day_slots( $date, $type ) ) );
	}
	return mankai_gchat_fail( 'invalid', $error->get_error_message(), 400 );
}

/**
 * POST message: leave a message.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_message( $request ) {
	$sid = mankai_gchat_gate( $request, 'message', 3, 600, true, 'message' );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$vars = array( 'reply_by' => mankai_gchat_reply_by_label() );
	// A filled honeypot, or a form sent a heartbeat after the chat opened, gets the same thanks and creates nothing.
	if ( '' !== trim( mankai_gchat_text( $request, 'cp_conv_hp' ) ) || mankai_gchat_token_age( mankai_gchat_request_token( $request ) ) < 3 ) {
		return mankai_gchat_ok(
			array(
				'say'          => mankai_gchat_say( 'message_thanks', $vars + array( 'name' => sanitize_text_field( mankai_gchat_text( $request, 'name' ) ) ) ),
				'confirm_say'  => '',
				'conversation' => false,
				'ask_code'     => false,
			)
		);
	}
	$sent = mankai_gchat_leave_message(
		array(
			'name'     => mankai_gchat_text( $request, 'name' ),
			'email'    => mankai_gchat_text( $request, 'email' ),
			'question' => mankai_gchat_text( $request, 'question' ),
			'context'  => mankai_gchat_param( $request, 'context' ),
		)
	);
	if ( is_wp_error( $sent ) ) {
		return mankai_gchat_fail( $sent->get_error_code(), $sent->get_error_message(), 'limit' === $sent->get_error_code() ? 429 : 400 );
	}
	return mankai_gchat_ok(
		array(
			'say'          => mankai_gchat_say( 'message_thanks', $sent ),
			'confirm_say'  => mankai_gchat_say( 'message_confirm', $sent ),
			'conversation' => true,
			'ask_code'     => true,
		)
	);
}

/**
 * The visitor's own conversation (the one leaving a message handed to this browser) and visitor id, or the refusal.
 *
 * @return array{cid:int,uuid:string}|WP_REST_Response
 */
function mankai_gchat_code_visitor() {
	$visitor = function_exists( 'mankai_conv_public_visitor_payload' ) ? mankai_conv_public_visitor_payload() : null;
	$uuid    = is_array( $visitor ) && empty( $visitor['unsigned'] ) ? (string) ( $visitor['visitor_uuid'] ?? '' ) : '';
	$cid     = '' !== $uuid ? absint( mankai_conv_public_resume_conversation_id( $visitor ) ) : 0;
	if ( ! $cid ) {
		return mankai_gchat_fail( 'invalid', __( 'There is no message to confirm. Please send your message again.', 'mankai-crm' ), 403 );
	}
	return array(
		'cid'  => $cid,
		'uuid' => $uuid,
	);
}

/**
 * POST confirm: the 6-digit code from the email, typed back after leaving a message. It works only in the browser
 * that left the message (claim-codes.php). No topic: a visitor who left a message may always finish confirming it.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_confirm( $request ) {
	$sid = mankai_gchat_gate( $request, 'confirm', 10, 600, true );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$asked = mankai_gchat_code_visitor();
	if ( ! is_array( $asked ) ) {
		return $asked;
	}
	$result = mankai_conv_confirm_email_claim_code( $asked['cid'], $asked['uuid'], mankai_gchat_text( $request, 'code' ) );
	if ( empty( $result['ok'] ) ) {
		list( $code, $words, $status ) = mankai_conv_claim_code_refusal( (string) ( $result['reason'] ?? '' ) );
		return mankai_gchat_fail( $code, $words, $status );
	}
	return mankai_gchat_ok( array( 'say' => __( 'Thanks, your email is confirmed. Replies will reach you by email too.', 'mankai-crm' ) ) );
}

/**
 * POST resend: email a new code for the message this browser left. Says the same whatever happened.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_gchat_rest_resend( $request ) {
	$sid = mankai_gchat_gate( $request, 'resend', 10, 600, true );
	if ( ! is_string( $sid ) ) {
		return $sid;
	}
	$asked = mankai_gchat_code_visitor();
	if ( ! is_array( $asked ) ) {
		return $asked;
	}
	mankai_conv_resend_email_claim_code( $asked['cid'], $asked['uuid'] );
	return mankai_gchat_ok( array( 'say' => __( 'If that email is valid, a new code is on its way.', 'mankai-crm' ) ) );
}
