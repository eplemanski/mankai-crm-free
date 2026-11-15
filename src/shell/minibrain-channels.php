<?php
/**
 * Today's Tasks: what a message to a client really does, said once.
 *
 * Every confirm in the deck that tells a client something builds its sentence from these, and the work that follows
 * asks the same questions, so the words and the deed cannot drift apart. There is one helper for each way a client
 * is reached:
 *
 * - the email: mankai_minibrain_email_state() answers on, switched off in Emails, held (a guest's booking waits
 *   under a placeholder account until the client confirms it, so the email to it is never sent) or no address;
 * - the Messages card or note: mankai_minibrain_card_will_post() (the client has a chat to post it in);
 * - a reminder as a whole (email and card): mankai_minibrain_reminder_plan() and its sentence, which is also what
 *   refuses a reminder that could reach nobody.
 *
 * A session being moved asks mankai_portal_session_reschedule_client_notes() (src/features/sessions/reschedule-panel.php)
 * and a session outcome asks mankai_mobile_status_confirm() (src/features/sessions/status-confirm.php): the pages
 * of the CRM that do the same thing, so the deck says what those pages say.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an email to a client will really go: on, off (switched off in Emails), held (the client has not confirmed a
 * booking yet) or none (no usable address).
 *
 * @param string      $event_key The email event.
 * @param string      $email     The address it would go to.
 * @param WP_User|int $user      The client's account, or 0.
 * @return string on, off, held or none.
 */
function mankai_minibrain_email_state( $event_key, $email, $user = 0 ) {
	$email = trim( (string) $email );
	if ( '' === $email || ! is_email( $email ) ) {
		return 'none';
	}
	if ( function_exists( 'mankai_portal_email_recipient_is_held' ) && mankai_portal_email_recipient_is_held( $user, $email, (string) $event_key ) ) {
		return 'held';
	}
	return mankai_minibrain_email_is_on( $event_key ) ? 'on' : 'off';
}

/**
 * Whether a card can be posted in the client's Messages: they have a chat there (a guest who has not confirmed a booking has none).
 *
 * @param int $user_id The client's account ID.
 * @return bool
 */
function mankai_minibrain_card_will_post( $user_id ) {
	$user_id = absint( $user_id );
	return $user_id > 0
		&& ! mankai_portal_user_is_unconfirmed_placeholder( $user_id )
		&& function_exists( 'mankai_contact_for_wp_user' )
		&& function_exists( 'mankai_conv_post_message' )
		&& mankai_contact_for_wp_user( $user_id ) > 0;
}

/**
 * What a reminder to a client would do, from the record as it is now.
 *
 * @param string $obligation Obligation kind (sign, questionnaire, pay).
 * @param int    $entity_id  The record's post ID.
 * @param string $event      The email event it sends.
 * @return array{first:string,client:bool,email:string,card:bool}
 */
function mankai_minibrain_reminder_plan( $obligation, $entity_id, $event ) {
	$to    = mankai_portal_obligation_mail_recipient( $obligation, $entity_id );
	$first = '' !== $to['name'] ? mankai_minibrain_first_name( $to['name'] ) : '';
	return array(
		'first'  => '' !== $first ? $first : __( 'The client', 'mankai-crm' ),
		'client' => $to['user_id'] > 0 || '' !== $to['email'],
		'email'  => mankai_minibrain_email_state( $event, $to['email'], $to['user_id'] ),
		'card'   => mankai_minibrain_card_will_post( $to['user_id'] ),
	);
}

/**
 * The sentence for a reminder, and whether it can reach anyone at all.
 *
 * @param array{first:string,client:bool,email:string,card:bool} $plan   mankai_minibrain_reminder_plan().
 * @param string                                                 $event  The email event.
 * @param string                                                 $email  What the client gets by email, e.g. "the Contract reminder email".
 * @param string                                                 $card   What the client gets in Messages, e.g. "a card in Messages", or '' for none.
 * @return array{text:string,reaches:bool,held:bool}
 */
function mankai_minibrain_reminder_words( array $plan, $event, $email, $card ) {
	$first = $plan['first'];
	if ( ! $plan['client'] ) {
		return array(
			'text'    => __( 'This record has no client, so nobody can be reminded. Nothing will be sent.', 'mankai-crm' ),
			'reaches' => false,
			'held'    => false,
		);
	}
	if ( 'held' === $plan['email'] ) {
		return array(
			/* translators: %s: the client's first name */
			'text'    => sprintf( __( '%s has not confirmed this booking yet, so a reminder cannot reach them: no email goes out and they have no chat in Messages. Nothing will be sent.', 'mankai-crm' ), $first ),
			'reaches' => false,
			'held'    => true,
		);
	}
	$posts = $plan['card'] && '' !== $card;
	if ( 'on' === $plan['email'] ) {
		/* translators: 1: the email a client gets, 2: the card they get in Messages */
		$gets = $posts ? sprintf( __( '%1$s and %2$s', 'mankai-crm' ), $email, $card ) : $email;
		return array(
			/* translators: 1: the client's first name, 2: what they get, e.g. "the Contract reminder email and a card in Messages" */
			'text'    => sprintf( __( '%1$s gets %2$s.', 'mankai-crm' ), $first, $gets ),
			'reaches' => true,
			'held'    => false,
		);
	}
	$why = 'off' === $plan['email']
		/* translators: 1: the client's first name, 2: the email's name */
		? sprintf( __( '%1$s will not be emailed: the %2$s email is switched off in Emails.', 'mankai-crm' ), $first, mankai_minibrain_email_label( $event ) )
		/* translators: %s: the client's first name */
		: sprintf( __( '%s has no email address on file, so no email goes out.', 'mankai-crm' ), $first );
	if ( $posts ) {
		return array(
			/* translators: %s: what is posted in Messages, e.g. "a card in Messages" */
			'text'    => $why . ' ' . sprintf( __( 'They still get %s.', 'mankai-crm' ), $card ),
			'reaches' => true,
			'held'    => false,
		);
	}
	return array(
		'text'    => $why . ' ' . __( 'They have no chat in Messages either, so nothing will be sent.', 'mankai-crm' ),
		'reaches' => false,
		'held'    => false,
	);
}

/**
 * The error that refuses a reminder nobody would receive, in the words the confirm would have used.
 *
 * @param string $obligation Obligation kind.
 * @param int    $entity_id  The record's post ID.
 * @param string $event      The email event it sends.
 * @param string $card       What the client gets in Messages, or '' for none.
 * @return WP_Error|null Null when the reminder reaches the client.
 */
function mankai_minibrain_reminder_blocker( $obligation, $entity_id, $event, $card ) {
	$plan  = mankai_minibrain_reminder_plan( $obligation, $entity_id, $event );
	$words = mankai_minibrain_reminder_words( $plan, $event, '', $card );
	return $words['reaches'] ? null : new WP_Error( $words['held'] ? 'held' : 'unreachable', $words['text'] );
}

/**
 * Said in a toast when a send that was asked for failed with the send's own reason: a held email is never shown as
 * the send's raw "Held: ..." line.
 *
 * @param string $message The send's message.
 * @param string $fallback What to say when it has none.
 * @return string
 */
function mankai_minibrain_send_reason( $message, $fallback ) {
	$message = trim( (string) $message );
	if ( '' === $message ) {
		return $fallback;
	}
	if ( 0 === stripos( $message, 'Held' ) ) {
		return __( 'This client has not confirmed their booking yet, so no email can go to them. Nothing was sent.', 'mankai-crm' );
	}
	return $message;
}

/**
 * Whether a client participant of a conversation can be written to: not revoked, with an address or an account.
 *
 * @param array<string,mixed> $row A participant row.
 * @return bool
 */
function mankai_minibrain_participant_reachable( array $row ) {
	return empty( $row['revoked_at'] ) && ( absint( $row['user_id'] ?? 0 ) > 0 || is_email( (string) ( $row['contact_email'] ?? '' ) ) );
}

/**
 * Whether a quick reply written on a card would reach the client, and where it would go: the card's own conversation,
 * else the one with the contact it is about, which the send opens when there is none.
 *
 * It reaches them when the conversation has a client who can be written to, or the contact has an address or an
 * account to make that client from (mankai_conv_card_ensure_client_participant_from_contact()). A conversation with
 * only the studio in it reaches nobody.
 *
 * @param string $kind      Source key.
 * @param int    $entity_id The record's post or conversation ID.
 * @return array{conversation_id:int,contact_id:int,reaches:bool}
 */
function mankai_minibrain_reply_reach( $kind, $entity_id ) {
	$target  = mankai_minibrain_message_target( $kind, $entity_id );
	$cid     = absint( $target['conversation_id'] );
	$contact = absint( $target['contact_id'] );
	if ( ! $cid && $contact && function_exists( 'mankai_conv_get_for_contact' ) ) {
		$cid = absint( mankai_conv_get_for_contact( $contact ) );
	}
	if ( $cid && ! $contact && function_exists( 'mankai_conv_get' ) ) {
		$row     = mankai_conv_get( $cid );
		$contact = is_array( $row ) ? absint( $row['contact_id'] ?? 0 ) : 0;
	}
	$reaches = false;
	if ( $cid && function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( (array) mankai_conv_get_participants( $cid, 'client' ) as $row ) {
			$reaches = $reaches || mankai_minibrain_participant_reachable( (array) $row );
		}
	}
	if ( ! $reaches && $contact && function_exists( 'mankai_contact_get' ) ) {
		$record  = mankai_contact_get( $contact );
		$reaches = is_array( $record ) && ( is_email( (string) ( $record['primary_email'] ?? '' ) ) || absint( $record['wp_user_id'] ?? 0 ) > 0 );
	}
	return array(
		'conversation_id' => $cid,
		'contact_id'      => $contact,
		'reaches'         => $reaches,
	);
}
