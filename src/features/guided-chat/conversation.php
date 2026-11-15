<?php
/**
 * Guided chat: the only two ways it creates a Messages conversation.
 *
 * Browsing topics and picking dates leaves nothing behind (no conversation, no staff noise). A conversation
 * starts when a visitor leaves a message, or when a person accepts a live chat request. Both build a normal
 * guest conversation through the same functions the chat bubble's own message route uses, so staff
 * notifications, the Messages list and the email claim work unchanged.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the visitor looked at, as one plain line for staff. Only items the engine can check are kept: a date inside
 * the booking window and a session type that is bookable.
 *
 * @param mixed $context List of {kind:'date', date:'Y-m-d', type:'key'} from the page.
 * @return string Empty when there is nothing worth saying.
 */
function mankai_gchat_summary_line( $context ) {
	if ( ! is_array( $context ) ) {
		return '';
	}
	$parts = array();
	foreach ( array_slice( $context, 0, 5 ) as $item ) {
		if ( ! is_array( $item ) || 'date' !== ( $item['kind'] ?? '' ) ) {
			continue;
		}
		$date = isset( $item['date'] ) && is_scalar( $item['date'] ) ? sanitize_text_field( (string) $item['date'] ) : '';
		if ( ! mankai_gchat_date_in_window( $date ) ) {
			continue;
		}
		$type = mankai_gchat_bookable_type( isset( $item['type'] ) && is_scalar( $item['type'] ) ? (string) $item['type'] : '' );
		$text = mankai_gchat_date_label( $date );
		if ( null !== $type ) {
			$text .= ', ' . sanitize_text_field( mankai_gchat_type_name( $type ) );
		}
		$parts[ $text ] = true;
	}
	if ( ! $parts ) {
		return '';
	}
	/* translators: %s: the days the visitor looked at in the guided chat, separated by semicolons. */
	return sprintf( __( 'Checked in the guided chat: %s', 'mankai-crm' ), implode( '; ', array_keys( $parts ) ) );
}

/**
 * Names the visitor's participant row.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $name            What the visitor typed.
 * @return int Participant ID, or 0.
 */
function mankai_gchat_add_client( $conversation_id, $name ) {
	return function_exists( 'mankai_conv_add_participant' )
		? absint(
			mankai_conv_add_participant(
				$conversation_id,
				array(
					'party_type'   => 'client',
					'display_name' => substr( sanitize_text_field( $name ), 0, 191 ),
				)
			)
		)
		: 0;
}

/**
 * Whether the address of the request in hand has started as many chats today as one address may.
 *
 * Only a visitor's own request is counted against this: a person accepting a live request is the studio, and their
 * address is not the visitor's.
 *
 * @return bool
 */
function mankai_gchat_visitor_chat_cap_reached() {
	return function_exists( 'mankai_conv_public_convos_today' ) && mankai_conv_public_convos_today() >= MANKAI_CONV_PUBLIC_CONVOS_PER_DAY;
}

/**
 * Starts a guest conversation. The daily cap on chats from one address is the caller's to apply, because only a visitor's own request counts against it.
 *
 * @param array<string,string> $args name, email, question, summary, uuid (the visitor id the conversation belongs to).
 * @return array{id:int,participant:int}|WP_Error
 */
function mankai_gchat_start_conversation( array $args ) {
	$cid = function_exists( 'mankai_conv_create' )
		? absint(
			mankai_conv_create(
				array(
					'visitor_uuid'   => $args['uuid'],
					'identity_state' => 'anonymous',
					'origin'         => 'widget',
					'contact_id'     => 0,
				)
			)
		)
		: 0;
	if ( ! $cid ) {
		return new WP_Error( 'write', __( 'Could not start the conversation.', 'mankai-crm' ) );
	}
	$pid = mankai_gchat_add_client( $cid, (string) ( $args['name'] ?? '' ) );
	if ( function_exists( 'mankai_conv_inbound_ensure_staff_participants' ) ) {
		mankai_conv_inbound_ensure_staff_participants( $cid );
	}
	$summary = (string) ( $args['summary'] ?? '' );
	if ( '' !== $summary ) {
		mankai_conv_post_message(
			$cid,
			array(
				'kind'         => 'note',
				'author_type'  => 'system',
				'author_label' => __( 'Guided chat', 'mankai-crm' ),
				'body_text'    => $summary,
				'ctx_auth'     => 'system',
			)
		);
	}
	return array(
		'id'          => $cid,
		'participant' => $pid,
	);
}

/**
 * Gives the visitor's browser the existing chat cookie for a conversation, so the chat bubble's own panel can carry on with it.
 *
 * A hand-over that is given again (the chat cookie goes with every answer that says a live request was accepted) passes
 * the access it was given the first time, so asking again never makes a new one.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $participant_id  The visitor's participant.
 * @param string $uuid            Visitor id the conversation was created with.
 * @param int    $token_id        Access given at an earlier hand-over of this conversation, or 0 for a new one.
 * @return int The access token ID in the cookie.
 */
function mankai_gchat_hand_over( $conversation_id, $participant_id, $uuid, $token_id = 0 ) {
	$token_id = absint( $token_id );
	if ( $token_id && function_exists( 'mankai_conv_start_session' ) ) {
		mankai_conv_start_session(
			array(
				'ok'              => true,
				'conversation_id' => $conversation_id,
				'participant_id'  => $participant_id,
				'token_id'        => $token_id,
			)
		);
	} elseif ( ! $token_id && function_exists( 'mankai_conv_public_issue_access' ) ) {
		$token_id = absint( mankai_conv_public_issue_access( $conversation_id, $participant_id ) );
	}
	$payload = array(
		'visitor_uuid'    => $uuid,
		'conversation_id' => $conversation_id,
		'issued_at'       => time(),
		'boot_at'         => time() - 10,
		'token_id'        => $token_id,
	);
	if ( function_exists( 'mankai_conv_public_write_visitor_cookie' ) ) {
		mankai_conv_public_write_visitor_cookie( $payload );
	}
	return $token_id;
}

/**
 * Leave a message: a conversation with the question as the visitor's first message, the studio's honest automatic
 * reply, and the emailed 6-digit code the chat bubble's own email step uses, bound to this browser's visitor id.
 *
 * @param array<string,mixed> $input name, email, question, context.
 * @return array{name:string,email:string,reply_by:string}|WP_Error `invalid` for a missing field, `limit` for too many chats today.
 */
function mankai_gchat_leave_message( array $input ) {
	$name     = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
	$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
	$question = function_exists( 'mankai_conv_public_sanitize_body' ) ? mankai_conv_public_sanitize_body( (string) ( $input['question'] ?? '' ) ) : sanitize_textarea_field( (string) ( $input['question'] ?? '' ) );
	if ( '' === $name || ! is_email( $email ) || '' === $question ) {
		return new WP_Error( 'invalid', __( 'Please fill in your name, your email and your question.', 'mankai-crm' ) );
	}
	if ( mankai_gchat_visitor_chat_cap_reached() ) {
		return new WP_Error( 'limit', __( 'Too many new chats today. Please try again later.', 'mankai-crm' ) );
	}
	$uuid    = (string) wp_generate_uuid4();
	$started = mankai_gchat_start_conversation(
		array(
			'name'    => $name,
			'summary' => mankai_gchat_summary_line( $input['context'] ?? array() ),
			'uuid'    => $uuid,
		)
	);
	if ( is_wp_error( $started ) ) {
		return $started;
	}
	$cid = $started['id'];
	if ( function_exists( 'mankai_conv_public_convos_today_bump' ) ) {
		mankai_conv_public_convos_today_bump();
	}
	if ( function_exists( 'mankai_conv_public_identify_side_effects' ) ) {
		mankai_conv_public_identify_side_effects( $cid, $email, $name );
	}
	mankai_conv_post_message(
		$cid,
		array(
			'kind'                  => 'message',
			'author_type'           => 'client',
			'author_participant_id' => $started['participant'],
			'body_text'             => $question,
			'ctx_surface'           => 'widget',
			'ctx_entry'             => 'widget',
			'ctx_auth'              => 'anonymous',
			'ctx_visitor_uuid'      => $uuid,
		)
	);
	$vars = array(
		'name'  => $name,
		'email' => $email,
	);
	mankai_conv_post_message(
		$cid,
		array(
			'kind'         => 'message',
			'author_type'  => 'assistant',
			'author_label' => mankai_gchat_assistant_name(),
			'body_text'    => mankai_gchat_say( 'message_auto', $vars ),
		)
	);
	if ( function_exists( 'mankai_conv_submit_email_claim' ) ) {
		mankai_conv_submit_email_claim( $cid, $email, $uuid );
	}
	mankai_gchat_hand_over( $cid, $started['participant'], $uuid );
	return array(
		'name'     => $name,
		'email'    => $email,
		'reply_by' => mankai_gchat_reply_by_label(),
	);
}
