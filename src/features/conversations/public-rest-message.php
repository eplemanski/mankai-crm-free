<?php
/**
 * Steps of the public visitor message route (`POST /public/conversation/message`).
 *
 * `mankai_conv_public_rest_message()` (public-rest.php) calls these in order. A
 * helper that can end the request returns the WP_REST_Response or WP_Error the
 * inline code used to return; the caller returns any object it gets back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies the rate limit, the widget switch and the honeypot to a visitor message and returns its cleaned parts, or the response that ends the request.
 *
 * @param WP_REST_Request     $request Request.
 * @param array<string,mixed> $visitor Visitor cookie payload.
 * @return array{uuid:string,body:string,msg_uuid:string}|WP_REST_Response|WP_Error
 */
function mankai_conv_public_message_intake( $request, array $visitor ) {
	$uuid = (string) ( $visitor['visitor_uuid'] ?? '' );
	$rate = mankai_conv_public_rate_limit( 'conv_public_message', $uuid, 20, 60 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$config = mankai_conv_public_widget_config();
	if ( empty( $config['enabled'] ) ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'Messaging is not available.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}

	$raw_body = (string) mankai_conv_public_param( $request, 'body_text', '' );
	$body     = mankai_conv_public_sanitize_body( $raw_body );
	$msg_uuid = sanitize_text_field( (string) mankai_conv_public_param( $request, 'client_msg_uuid', '' ) );
	if ( '' === $msg_uuid ) {
		$msg_uuid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'pub-', true );
	}

	$honeypot = mankai_conv_public_param( $request, 'cp_conv_hp', '' );
	if ( '' === $honeypot ) {
		$honeypot = mankai_conv_public_param( $request, 'website', '' );
	}
	if ( mankai_conv_public_honeypot_tripped( $honeypot ) ) {
		return mankai_conv_public_message_decoy( $body, $msg_uuid );
	}
	return array(
		'uuid'     => $uuid,
		'body'     => $body,
		'msg_uuid' => $msg_uuid,
	);
}

/**
 * Finds the visitor's conversation and applies the ended-chat, first-message timing, empty body and hourly limits, returning the conversation ID (0 for a new chat) or the response that ends the request.
 *
 * @param array<string,mixed> $visitor  Visitor cookie payload.
 * @param string              $body     Sanitized message body.
 * @param string              $msg_uuid Client message uuid.
 * @return int|WP_REST_Response|WP_Error
 */
function mankai_conv_public_message_gate( array $visitor, $body, $msg_uuid ) {
	$existing = mankai_conv_public_resume_conversation_id( $visitor );

	// An ended guest chat takes no more messages. Answer with the thread's own
	// state (409) so the widget offers Start a new chat instead of an error.
	if ( $existing && function_exists( 'mankai_conv_get' ) ) {
		$existing_conv = mankai_conv_get( $existing );
		if ( is_array( $existing_conv ) && 'archived' === (string) ( $existing_conv['status'] ?? '' ) ) {
			return mankai_conv_public_rest_ok(
				array_merge(
					array(
						'ok'              => false,
						'code'            => 'cp_conv_rest_ended',
						'conversation_id' => $existing,
					),
					mankai_conv_public_conversation_meta( $existing_conv )
				),
				409
			);
		}
	}

	if ( ! $existing ) {
		$boot_at = absint( $visitor['boot_at'] ?? 0 );
		if ( ! $boot_at || ( ( time() - $boot_at ) * 1000 ) < MANKAI_CONV_PUBLIC_MIN_FIRST_MS ) {
			return mankai_conv_public_message_decoy( $body, $msg_uuid );
		}
	}

	if ( '' === $body ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_empty', __( 'Please enter a message.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}

	if ( $existing && mankai_conv_public_messages_last_hour( $existing ) >= MANKAI_CONV_PUBLIC_MSGS_PER_HOUR ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_rate', __( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' ), array( 'status' => 429 ) )
		);
	}

	return $existing;
}

/**
 * Starts a new guest conversation for the first message of a visit and returns its ID, or the error response that ends the request.
 *
 * @param string $uuid Visitor uuid.
 * @return int|WP_Error
 */
function mankai_conv_public_message_start_conversation( $uuid ) {
	if ( mankai_conv_public_convos_today() >= MANKAI_CONV_PUBLIC_CONVOS_PER_DAY ) {
		// Its own code so the widget can say "daily limit" rather than the
		// misleading "wait a moment" of the per-minute limiter.
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_chat_limit', __( 'Too many new chats today. Please try again later.', 'mankai-crm' ), array( 'status' => 429 ) )
		);
	}
	$existing = function_exists( 'mankai_conv_create' )
		? absint(
			mankai_conv_create(
				array(
					'visitor_uuid'   => $uuid,
					'identity_state' => 'anonymous',
					'origin'         => 'widget',
					'contact_id'     => 0,
				)
			)
		)
		: 0;
	if ( ! $existing ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_write', __( 'Could not send that message.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}
	if ( function_exists( 'mankai_conv_add_participant' ) ) {
		mankai_conv_add_participant(
			$existing,
			array(
				'party_type'   => 'client',
				'display_name' => '',
			)
		);
	}
	if ( function_exists( 'mankai_conv_inbound_ensure_staff_participants' ) ) {
		mankai_conv_inbound_ensure_staff_participants( $existing );
	}
	mankai_conv_public_convos_today_bump();

	return $existing;
}

/**
 * Returns the success response for a message the visitor already sent (same client uuid), else null.
 *
 * @param int    $existing Conversation ID.
 * @param string $msg_uuid Client message uuid.
 * @param int    $pid      Client participant ID.
 * @return WP_REST_Response|null
 */
function mankai_conv_public_message_dup_response( $existing, $msg_uuid, $pid ) {
	if ( function_exists( 'mankai_conv_rest_message_by_uuid' ) ) {
		$dup = mankai_conv_rest_message_by_uuid( $existing, $msg_uuid );
		if ( is_array( $dup ) ) {
			return mankai_conv_public_rest_ok(
				array(
					'ok'              => true,
					'conversation_id' => $existing,
					'message'         => mankai_conv_public_message_view( $dup, $existing, $pid ),
				)
			);
		}
	}
	return null;
}

/**
 * Builds the anonymous widget context of a visitor message, stores it through mankai_conv_post_message() and returns the new message ID, or 0.
 *
 * @param WP_REST_Request $request  Request.
 * @param int             $existing Conversation ID.
 * @param int             $pid      Client participant ID.
 * @param string          $body     Sanitized message body.
 * @param string          $msg_uuid Client message uuid.
 * @param string          $uuid     Visitor uuid.
 * @return int
 */
function mankai_conv_public_message_store( $request, $existing, $pid, $body, $msg_uuid, $uuid ) {
	$asserted = function_exists( 'mankai_conv_context_asserted_from_raw' )
		? mankai_conv_context_asserted_from_raw( $request->get_param( 'ctx' ) )
		: array();
	if ( empty( $asserted['object_type'] ) ) {
		$asserted['object_type'] = 'page';
	}
	$ctx_args                     = function_exists( 'mankai_conv_context_resolve' )
		? mankai_conv_context_resolve(
			$asserted,
			array(
				'user_id'      => 0,
				'staff'        => false,
				'surface'      => 'widget',
				'entry'        => 'widget',
				'auth'         => 'anonymous',
				'visitor_uuid' => $uuid,
			)
		)
		: array();
	$ctx_args['ctx_auth']         = 'anonymous';
	$ctx_args['ctx_surface']      = 'widget';
	$ctx_args['ctx_visitor_uuid'] = $uuid;

	$mid = function_exists( 'mankai_conv_post_message' )
		? mankai_conv_post_message(
			$existing,
			array_merge(
				array(
					'kind'                  => 'message',
					'author_type'           => 'client',
					'author_participant_id' => $pid,
					'author_label'          => '',
					'body_text'             => $body,
					'client_msg_uuid'       => $msg_uuid,
				),
				$ctx_args
			)
		)
		: 0;
	return $mid;
}

/**
 * Returns the stored row of the message just sent, or a stand-in row when it cannot be read back.
 *
 * @param int    $existing Conversation ID.
 * @param int    $mid      New message ID.
 * @param string $body     Sanitized message body.
 * @param string $msg_uuid Client message uuid.
 * @return array<string,mixed>
 */
function mankai_conv_public_message_response_row( $existing, $mid, $body, $msg_uuid ) {
	$row = array(
		'id'              => $mid,
		'seq'             => 0,
		'author_type'     => 'client',
		'author_label'    => '',
		'body_text'       => $body,
		'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		'client_msg_uuid' => $msg_uuid,
	);
	if ( function_exists( 'mankai_conv_get_messages' ) ) {
		$msgs = mankai_conv_get_messages(
			$existing,
			array(
				'audience'  => 'client',
				'after_seq' => 0,
				'limit'     => 100,
			)
		);
		foreach ( $msgs as $msg ) {
			if ( is_array( $msg ) && absint( $msg['id'] ?? 0 ) === $mid ) {
				$row = $msg;
				break;
			}
		}
	}
	return $row;
}
