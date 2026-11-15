<?php
/**
 * Guided chat: the centered lines that say who the visitor is talking to.
 *
 * When a person accepts a live chat request, the visitor's chat says "You're now chatting with Elijah"; when that
 * person closes the chat, it says "Elijah left the chat". Each is a log line in the conversation (kind `event`,
 * which the chat bubble draws as a centered line and the staff thread as a quiet log line), so it stays in the
 * transcript and never notifies anyone. The visitor reads the line's text; staff read its short log title.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The first name staff go by in the visitor's chat.
 *
 * @param int $user_id Staff user ID.
 * @return string Empty when the user is unknown.
 */
function mankai_gchat_staff_first_name( $user_id ) {
	$user = $user_id ? get_userdata( absint( $user_id ) ) : false;
	if ( ! $user ) {
		return '';
	}
	$first = trim( (string) ( $user->first_name ?? '' ) );
	if ( '' === $first ) {
		$first = (string) strtok( trim( (string) ( $user->display_name ?? '' ) ), ' ' );
	}
	return sanitize_text_field( $first );
}

/**
 * Posts one "who you are talking to" line into a conversation.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $what            `joined` or `left`.
 * @param int    $staff_id        The person who joined or left.
 * @param string $first           Their first name.
 * @return int Message ID, or 0.
 */
function mankai_gchat_live_post_line( $conversation_id, $what, $staff_id, $first ) {
	if ( ! function_exists( 'mankai_conv_post_message' ) ) {
		return 0;
	}
	$first  = '' !== (string) $first ? (string) $first : mankai_gchat_studio_name();
	$joined = 'joined' === $what;
	return (int) mankai_conv_post_message(
		$conversation_id,
		array(
			'kind'           => 'event',
			'author_type'    => 'system',
			'author_user_id' => absint( $staff_id ),
			'author_label'   => $first,
			'event_type'     => $joined ? 'gchat_joined' : 'gchat_left',
			/* translators: %s: first name of the person from the studio who joined or left the chat. */
			'ctx_title'      => sprintf( $joined ? __( '%s joined the chat', 'mankai-crm' ) : __( '%s left the chat', 'mankai-crm' ), $first ),
			'body_text'      => mankai_gchat_say( $joined ? 'live_joined' : 'live_left', array( 'staff' => $first ) ),
			// Written by the server, not by anyone who signed in or holds a link.
			'ctx_auth'       => 'system',
		)
	);
}

/**
 * What the visitor's chat learns from a "joined" or "left" line: which of the two it is (the public message view then
 * adds the person's name and photo, so the chat's header can show whom the visitor is talking to).
 *
 * @param array<string,mixed> $out The message as the visitor gets it.
 * @param array<string,mixed> $row The stored message.
 * @return array<string,mixed>
 */
function mankai_gchat_public_event( array $out, array $row ) {
	$event = sanitize_key( (string) ( $row['event_type'] ?? '' ) );
	if ( 'system' === sanitize_key( (string) ( $row['author_type'] ?? '' ) ) && in_array( $event, array( 'gchat_joined', 'gchat_left' ), true ) ) {
		$out['event'] = 'gchat_joined' === $event ? 'joined' : 'left';
	}
	return $out;
}

/**
 * The "joined" line of a conversation that began as a live chat request, or null for any other conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,mixed>|null
 */
function mankai_gchat_live_joined_row( $conversation_id ) {
	if ( ! function_exists( 'mankai_conv_get_messages' ) ) {
		return null;
	}
	// The line is among the first few of the thread: the summary note, the assistant's line, then this one.
	foreach ( (array) mankai_conv_get_messages(
		$conversation_id,
		array(
			'audience' => 'staff',
			'limit'    => 12,
		)
	) as $row ) {
		if ( is_array( $row ) && 'gchat_joined' === (string) ( $row['event_type'] ?? '' ) ) {
			return $row;
		}
	}
	return null;
}

/**
 * When a person from the studio closes a chat that began as a live request, the visitor's chat says they left. A
 * visitor ending their own chat, or a chat that was already closed, says nothing.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $status          New status.
 * @param string $previous        Status before.
 * @return void
 */
function mankai_gchat_live_on_status( $conversation_id, $status, $previous ) {
	if ( 'open' !== (string) $previous || ! in_array( (string) $status, array( 'closed', 'archived' ), true ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_conv_user_is_staff' ) || ! is_user_logged_in() || ! mankai_conv_user_is_staff() ) {
		return;
	}
	$joined = mankai_gchat_live_joined_row( $conversation_id );
	if ( null === $joined ) {
		return;
	}
	mankai_gchat_live_post_line( $conversation_id, 'left', absint( $joined['author_user_id'] ?? 0 ), (string) ( $joined['author_label'] ?? '' ) );
}
add_action( 'mankai_conversation_status_changed', 'mankai_gchat_live_on_status', 10, 3 );
