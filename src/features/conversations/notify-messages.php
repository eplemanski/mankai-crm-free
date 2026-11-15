<?php
/**
 * Which chat messages a notification email is about, and who it goes to.
 *
 * One definition for the new-message notice (notify.php) and the unread
 * reminder (notify-escalation.php), so the job that decides an email is due
 * and the code that writes it can never disagree about what is unread.
 *
 * Loaded by notify.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and the fixed condition from mankai_conv_notify_message_sql() only; values go through prepare().

/**
 * Automated chat messages that come with an email of their own.
 *
 * A staff reschedule posts "We've moved your session..." into the chat
 * (context.php) at the same moment the booking_rescheduled email tells the
 * client the new date. Notifying about that chat message too sent the client a
 * second email, "New message from ...", two minutes later.
 *
 * @return array<string,string> Message event_type => email event key.
 */
function mankai_conv_notify_own_email_events() {
	return array( 'session_rescheduled' => 'booking_rescheduled' );
}

/**
 * Event types of chat messages that do not notify: those whose own email is
 * switched on. When the studio turns that email off, the chat message notifies
 * like any other, so the client still hears about it.
 *
 * @return string[]
 */
function mankai_conv_notify_silent_event_types() {
	$silent = array();
	if ( ! function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		return $silent;
	}
	foreach ( mankai_conv_notify_own_email_events() as $type => $email_key ) {
		$cfg = mankai_portal_email_events_get_event_config( $email_key );
		if ( ! empty( $cfg['enabled'] ) ) {
			$silent[] = sanitize_key( $type );
		}
	}
	return $silent;
}

/**
 * SQL condition for the messages a notification email reports.
 *
 * Human messages (NOTIFICATION_RULES.md section 6), not deleted, and not one
 * that already has its own email. Action cards, notes and events never count.
 *
 * @param string $alias Table alias (e.g. 'm'), or '' for none.
 * @return string Column names and sanitize_key()'d constants only.
 */
function mankai_conv_notify_message_sql( $alias = '' ) {
	$col    = '' !== (string) $alias ? preg_replace( '/[^a-z_]/', '', (string) $alias ) . '.' : '';
	$sql    = "{$col}kind = 'message' AND {$col}deleted_at IS NULL";
	$silent = mankai_conv_notify_silent_event_types();
	if ( $silent ) {
		$sql .= " AND {$col}event_type NOT IN ('" . implode( "','", $silent ) . "')";
	}
	return $sql;
}

/**
 * Unread messages a notification reports, oldest first.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $floor           Report messages after this sequence...
 * @param int $target_seq      ...up to and including this one.
 * @return array<int,array<string,mixed>>
 */
function mankai_conv_notify_unread_rows( $conversation_id, $floor, $target_seq ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_messages_table' ) ) {
		return array();
	}
	$table = mankai_conv_messages_table();
	$where = mankai_conv_notify_message_sql();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT seq, author_label, body_text, ctx_project_id, created_at, ctx_extra
			 FROM {$table}
			 WHERE conversation_id = %d AND seq > %d AND seq <= %d AND {$where}
			 ORDER BY seq ASC",
			absint( $conversation_id ),
			absint( $floor ),
			absint( $target_seq )
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Where a participant's notifications go: their contact address, else their
 * account's.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return string Valid address, or ''.
 */
function mankai_conv_notify_recipient_email( array $participant ) {
	$to = sanitize_email( (string) ( $participant['contact_email'] ?? '' ) );
	if ( ! is_email( $to ) && absint( $participant['user_id'] ?? 0 ) && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( absint( $participant['user_id'] ) );
		$to   = $user ? sanitize_email( (string) $user->user_email ) : '';
	}
	return is_email( $to ) ? $to : '';
}

/**
 * The text an email may quote: plain, one line, 200 characters, and only when
 * the studio allows previews (Messages settings).
 *
 * @param string $text Message or card text.
 * @return string
 */
function mankai_conv_notify_preview_text( $text ) {
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	if ( empty( $settings['email_previews'] ) ) {
		return '';
	}
	// Plain text only, never client HTML.
	$body = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 200 ) : substr( $body, 0, 200 );
}

/**
 * Put the client on a conversation the studio started when staff write in it,
 * so the new-message notice has someone to go to.
 *
 * A thread the studio opens (a session's chat, New message, the automatic
 * emails logged on a session) has no client participant until the client
 * opens it, and notices are queued only for participants
 * (mankai_conv_notify_on_message()): staff replies there, from the desktop
 * or the phone, never reached the client by email. The workflow Messages
 * action and action cards add the client the same way. Only in a verified
 * client's conversation, never a guest chat whose email nobody confirmed,
 * and never over a client row that is already there or was removed.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $message_id      Message ID.
 * @return void
 */
function mankai_conv_notify_add_client_for_staff_message( $conversation_id, $message_id ) {
	global $wpdb;

	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $conversation ) || ! absint( $conversation['contact_id'] ?? 0 ) || ! in_array( (string) ( $conversation['identity_state'] ?? '' ), array( 'verified', 'staff_linked' ), true )
		|| ! function_exists( 'mankai_conv_card_ensure_client_participant_from_contact' ) ) {
		return;
	}
	$messages     = mankai_conv_messages_table();
	$participants = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$message = $wpdb->get_row( $wpdb->prepare( "SELECT kind, author_type FROM {$messages} WHERE id = %d", absint( $message_id ) ), ARRAY_A );
	if ( ! is_array( $message ) || 'message' !== (string) $message['kind'] || 'staff' !== (string) $message['author_type'] ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$clients = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$participants} WHERE conversation_id = %d AND party_type = 'client'", absint( $conversation_id ) ) );
	if ( 0 === $clients ) {
		mankai_conv_card_ensure_client_participant_from_contact( $conversation_id );
	}
}
// Before mankai_conv_notify_on_message() (priority 10) queues the notices.
add_action( 'mankai_conversation_message_received', 'mankai_conv_notify_add_client_for_staff_message', 5, 2 );
