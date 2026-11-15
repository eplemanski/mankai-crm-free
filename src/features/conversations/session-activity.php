<?php
/**
 * Session Activity entries for Messages tasks: a task sent, a reminder, done or
 * cancelled, and automatic emails about a session. Only the session the task or
 * email belongs to gets the entry; a task with no session logs to none.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which session (if any) a task card or logged email belongs to.
 *
 * Trusts only the entry's own direct links: its session_id, a project_id or
 * object_id that is itself a session post, or - for a payment task whose
 * object is a separate invoice record - that invoice's one reliable link
 * back to a session. Never falls back to "the client's other sessions": a
 * task with no direct link logs with no session, on purpose.
 *
 * @param array<string,mixed> $entry Card row (mankai_conv_card_get() shape) or a
 *                                   mankai_conv_email_logged entry. Both carry
 *                                   session_id, project_id, object_type and
 *                                   object_id.
 * @return int Session post ID, or 0.
 */
function mankai_conv_session_activity_resolve_session_id( array $entry ) {
	$session_id = absint( $entry['session_id'] ?? 0 );
	if ( $session_id > 0 ) {
		return $session_id;
	}

	if ( ! function_exists( 'mankai_portal_activity_entity_to_scope' ) ) {
		return 0;
	}

	foreach ( array( 'project_id', 'object_id' ) as $key ) {
		$candidate = absint( $entry[ $key ] ?? 0 );
		if ( $candidate < 1 ) {
			continue;
		}
		$scope = mankai_portal_activity_entity_to_scope( $candidate );
		if ( ! empty( $scope['session_id'] ) ) {
			return (int) $scope['session_id'];
		}
	}

	// A payment task's object is sometimes a standalone invoice record
	// (milestone billing) rather than the session itself; follow its one
	// reliable link instead of guessing.
	$object_type = sanitize_key( (string) ( $entry['object_type'] ?? '' ) );
	$object_id   = absint( $entry['object_id'] ?? 0 );
	if ( $object_id > 0 && 'invoice' === $object_type && function_exists( 'mankai_portal_home_invoice_attached_session_id' ) ) {
		$linked = absint( mankai_portal_home_invoice_attached_session_id( $object_id ) );
		if ( $linked > 0 ) {
			return $linked;
		}
	}

	return 0;
}

/**
 * True the first time a key is seen this request; marks it seen either way.
 * Guards against the same hook firing twice for the same card/message in one
 * request logging the same Activity row twice.
 *
 * @param string $key Unique key for this event occurrence.
 * @return bool
 */
function mankai_conv_session_activity_seen( $key ) {
	static $seen = array();
	$key         = (string) $key;
	if ( isset( $seen[ $key ] ) ) {
		return true;
	}
	$seen[ $key ] = true;
	return false;
}

/**
 * A card's title, falling back to its button label the same way mankai_conv_card_repost() does.
 *
 * @param array<string,mixed> $card Card row.
 * @return string
 */
function mankai_conv_session_activity_card_title( array $card ) {
	$title = sanitize_text_field( (string) ( $card['title'] ?? '' ) );
	if ( '' !== $title ) {
		return $title;
	}
	if ( function_exists( 'mankai_conv_card_cta_label' ) ) {
		$title = sanitize_text_field( (string) mankai_conv_card_cta_label( $card ) );
	}
	return '' !== $title ? $title : __( 'Task', 'mankai-crm' );
}

/**
 * A task card was posted: created, or an open task's card reminder repost.
 *
 * @param array<string,mixed> $card        Card row (session_id is the session it belongs to, 0 for none).
 * @param int                 $message_id  Thread message that shows it.
 * @param bool                $is_reminder True for a reminder (the card posted again).
 * @param string              $actor_type  staff|workflow|system|assistant - not used here: the actor
 *                                         resolves from the current request (mankai_portal_activity_resolve_actor()),
 *                                         which already tells staff, client and cron/system apart correctly.
 * @return void
 */
function mankai_conv_session_activity_on_card_posted( $card, $message_id, $is_reminder, $actor_type ) {
	unset( $actor_type );
	if ( ! is_array( $card ) || ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	$card_id    = absint( $card['id'] ?? 0 );
	$message_id = absint( $message_id );
	if ( $card_id < 1 ) {
		return;
	}
	if ( mankai_conv_session_activity_seen( 'posted:' . $card_id . ':' . $message_id ) ) {
		return;
	}

	$title = mankai_conv_session_activity_card_title( $card );

	if ( $is_reminder ) {
		$type = 'task_reminder_sent';
		/* translators: %s: task title */
		$log_title = sprintf( __( 'Reminder sent: %s', 'mankai-crm' ), $title );
	} else {
		$type = 'task_sent';
		/* translators: %s: task title */
		$log_title = sprintf( __( 'Task sent: %s', 'mankai-crm' ), $title );
	}

	mankai_portal_log_activity(
		array(
			'type'       => $type,
			'title'      => $log_title,
			'session_id' => mankai_conv_session_activity_resolve_session_id( $card ),
			'metadata'   => array(
				'card_id'    => $card_id,
				'message_id' => $message_id,
			),
		)
	);
}

/**
 * A task card finished: completed or cancelled.
 *
 * Every other card type (pay, sign contract, approve quote, questionnaire,
 * booking, gallery selection...) already gets its own specific Activity row
 * from its real business hook (payment_received, document_signed,
 * quote_approved, questionnaire_completed...), fired by the same code path
 * that completes the card. Logging here too would double every one of those
 * up, so only a plain staff-added task - which has no other record of
 * finishing - logs an entry here.
 *
 * @param array<string,mixed> $card   Card row.
 * @param string              $source completion_source - not used: see above, this only ever
 *                                     runs for a 'custom' task, which has one finishing event.
 * @param string              $to     completed|cancelled.
 * @return void
 */
function mankai_conv_session_activity_on_card_resolved( $card, $source, $to ) {
	unset( $source );
	if ( ! is_array( $card ) || ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	if ( 'custom' !== sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ) {
		return;
	}
	$card_id = absint( $card['id'] ?? 0 );
	if ( $card_id < 1 ) {
		return;
	}
	if ( mankai_conv_session_activity_seen( $to . ':' . $card_id ) ) {
		return;
	}

	$title = mankai_conv_session_activity_card_title( $card );
	if ( 'completed' === $to ) {
		$type = 'task_completed';
		/* translators: %s: task title */
		$log_title = sprintf( __( 'Task done: %s', 'mankai-crm' ), $title );
	} else {
		$type = 'task_cancelled';
		/* translators: %s: task title */
		$log_title = sprintf( __( 'Task cancelled: %s', 'mankai-crm' ), $title );
	}

	mankai_portal_log_activity(
		array(
			'type'       => $type,
			'title'      => $log_title,
			'session_id' => mankai_conv_session_activity_resolve_session_id( $card ),
			'metadata'   => array( 'card_id' => $card_id ),
		)
	);
}

/**
 * A task card was marked completed.
 *
 * @param array<string,mixed> $card   Card row.
 * @param string              $source completion_source.
 * @return void
 */
function mankai_conv_session_activity_on_card_completed( $card, $source ) {
	mankai_conv_session_activity_on_card_resolved( $card, $source, 'completed' );
}

/**
 * A task card was cancelled.
 *
 * @param array<string,mixed> $card   Card row.
 * @param string              $source completion_source.
 * @return void
 */
function mankai_conv_session_activity_on_card_cancelled( $card, $source ) {
	mankai_conv_session_activity_on_card_resolved( $card, $source, 'cancelled' );
}

/**
 * An automated client email about a record went out and was not already shown as a card.
 *
 * @param array<string,mixed> $entry Event data. Keys: event_key, label (plain text, e.g.
 *                                   "Session reminder emailed"), conversation_id (0 if the
 *                                   client has no thread), message_id, session_id (0 when
 *                                   not about a session), project_id, object_type, object_id,
 *                                   recipient.
 * @return void
 */
function mankai_conv_session_activity_on_email_logged( $entry ) {
	if ( ! is_array( $entry ) || ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	$label = sanitize_text_field( (string) ( $entry['label'] ?? '' ) );
	if ( '' === $label ) {
		return;
	}
	$event_key  = sanitize_key( (string) ( $entry['event_key'] ?? '' ) );
	$message_id = absint( $entry['message_id'] ?? 0 );
	$object_id  = absint( $entry['object_id'] ?? 0 );
	$recipient  = sanitize_email( (string) ( $entry['recipient'] ?? '' ) );

	if ( mankai_conv_session_activity_seen( 'email:' . $event_key . ':' . $object_id . ':' . $message_id . ':' . $recipient ) ) {
		return;
	}

	mankai_portal_log_activity(
		array(
			'type'       => 'email_sent',
			'title'      => $label,
			'session_id' => mankai_conv_session_activity_resolve_session_id( $entry ),
			'metadata'   => array_filter(
				array(
					'event_key'       => $event_key,
					'message_id'      => $message_id,
					'conversation_id' => absint( $entry['conversation_id'] ?? 0 ),
				)
			),
		)
	);
}

// Guarded like domain.php's own file-scope add_action() calls: this file is
// require_once'd unconditionally from cards.php, which the no-WordPress
// PHPUnit harness (ConversationSchemaTest.php's mankai_conv_foundation_exec)
// also loads - it stubs do_action()/apply_filters() but not add_action().
if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conv_card_posted', 'mankai_conv_session_activity_on_card_posted', 20, 4 );
	add_action( 'mankai_conv_card_completed', 'mankai_conv_session_activity_on_card_completed', 20, 2 );
	add_action( 'mankai_conv_card_cancelled', 'mankai_conv_session_activity_on_card_cancelled', 20, 2 );
	add_action( 'mankai_conv_email_logged', 'mankai_conv_session_activity_on_email_logged', 20, 1 );
}
