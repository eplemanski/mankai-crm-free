<?php
/**
 * Workflow triggers fired by Messages.
 *
 * Messages (src/features/conversations/) replaced the old communication
 * threads, and nothing fired the two workflow triggers built on them any more.
 * Saved workflows store the trigger keys, so the keys stay and this file fires
 * them:
 *
 * - `comm_reply_received` ("Client Message Received"): every message a client
 *   sends, the first one included.
 * - `comm_thread_created` ("Conversation Started by Client"): the client's
 *   first message in a conversation the client started: its origin is one of
 *   mankai_portal_wf_messages_client_origins() and nobody wrote in it before.
 *   Conversations the studio starts (origin `manual`: staff compose, and every
 *   system writer: reminders, reschedule notes, action requests) never fire it.
 *   A website chat nobody can be identified in has no record to run against at
 *   its first message; it fires when the chat gets its contact
 *   (`mankai_conversation_identified`, claims.php), for that first message. Either
 *   way it fires once per conversation: a `wf_started` conversation event marks it.
 *
 * What a client message is gets decided once, in
 * mankai_portal_wf_messages_on_message_received(), which announces
 * `mankai_conversation_client_message`. MiniBrain's auto-resolve listens to that
 * event too.
 *
 * The triggers run when the request ends (`shutdown`), after the message is
 * saved, so everything the request writes (a form's lead link, the
 * participants) is in place before the conversation is mapped to a record.
 * Which record: mankai_portal_wf_messages_context().
 * Loop guard: mankai_portal_wf_messages_queue().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'mankai_conversation_message_received', 'mankai_portal_wf_messages_on_message_received', 20, 3 );
add_action( 'mankai_conversation_client_message', 'mankai_portal_wf_messages_queue', 10, 3 );
add_action( 'mankai_conversation_identified', 'mankai_portal_wf_messages_queue_identified', 10, 1 );
add_action( 'shutdown', 'mankai_portal_wf_messages_flush', 5 );

/**
 * Conversation origins on the client's side: website chat, client portal,
 * contact form and booking form. `manual` is the studio's.
 *
 * @return string[]
 */
function mankai_portal_wf_messages_client_origins() {
	return array( 'widget', 'portal', 'form', 'booking' );
}

/**
 * Announce a client-authored message as `mankai_conversation_client_message`.
 *
 * Only a `message` row written by the client counts. Staff, system, automation
 * and assistant rows, notes, action cards, nudges and events never do.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $message_id      Message ID.
 * @param int $seq             Sequence number (unused: the row carries it).
 * @return void
 */
function mankai_portal_wf_messages_on_message_received( $conversation_id, $message_id, $seq = 0 ) {
	unset( $seq );
	$conversation_id = absint( $conversation_id );
	$message         = mankai_portal_wf_messages_load_message( $message_id );
	if ( ! $message || absint( $message['conversation_id'] ?? 0 ) !== $conversation_id ) {
		return;
	}
	if ( 'client' !== (string) ( $message['author_type'] ?? '' ) || 'message' !== (string) ( $message['kind'] ?? '' ) ) {
		return;
	}

	/**
	 * Fires once for every message a client sends in Messages.
	 *
	 * @param int                 $conversation_id Conversation ID.
	 * @param int                 $message_id      Message ID.
	 * @param array<string,mixed> $message         id, conversation_id, seq, kind, author_type,
	 *                                             ctx_object_type, ctx_object_id, ctx_session_id.
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- joins the Messages hook family (mankai_conversation_started, mankai_conversation_message_received); the prefix rename is one planned pass.
	do_action( 'mankai_conversation_client_message', $conversation_id, absint( $message['id'] ), $message );
}

/**
 * The columns this file reads from one live message row.
 *
 * @param int $message_id Message ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_wf_messages_load_message( $message_id ) {
	global $wpdb;

	$message_id = absint( $message_id );
	if ( ! $message_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT id, conversation_id, seq, kind, author_type, ctx_object_type, ctx_object_id, ctx_session_id FROM %i WHERE id = %d AND deleted_at IS NULL',
			mankai_conv_messages_table(),
			$message_id
		),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Queue a client message for the two triggers, to run at `shutdown`.
 *
 * Loop guard. Nothing the studio side writes reaches here: only a client's
 * `message` row is announced, and no workflow action, email event or system
 * process writes one. "Request from client" posts a staff-authored card,
 * status changes and payments post system events, and email events no longer
 * open threads (the mail log only records a conversation id). On top of that,
 * a message written while a workflow runs (the engine sets
 * `$GLOBALS['mankai_portal_current_workflow_id']`) or while this queue is being
 * dispatched is dropped, so a workflow reacting to these triggers can never
 * trigger itself, whatever an action writes. The engine's own dedupe (same
 * trigger and record within two minutes) sits behind both.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $message_id      Message ID.
 * @param array<string,mixed> $message         Message row.
 * @return void
 */
function mankai_portal_wf_messages_queue( $conversation_id, $message_id, $message = array() ) {
	if ( ! empty( $GLOBALS['mankai_portal_current_workflow_id'] ) || ! empty( $GLOBALS['mankai_portal_wf_messages_flushing'] ) ) {
		return;
	}
	$message_id = absint( $message_id );
	if ( ! $message_id || ! is_array( $message ) ) {
		return;
	}
	$GLOBALS['mankai_portal_wf_messages_pending'][ $message_id ] = array(
		'conversation_id' => absint( $conversation_id ),
		'message'         => $message,
	);
}

/**
 * Queue a conversation that just got its contact, to run at `shutdown`, with
 * the same loop guard as mankai_portal_wf_messages_queue().
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_portal_wf_messages_queue_identified( $conversation_id ) {
	if ( ! empty( $GLOBALS['mankai_portal_current_workflow_id'] ) || ! empty( $GLOBALS['mankai_portal_wf_messages_flushing'] ) ) {
		return;
	}
	$conversation_id = absint( $conversation_id );
	if ( $conversation_id ) {
		$GLOBALS['mankai_portal_wf_messages_identified'][ $conversation_id ] = true;
	}
}

/**
 * Dispatch every queued client message, then every identified conversation.
 * Runs at `shutdown`.
 *
 * @return void
 */
function mankai_portal_wf_messages_flush() {
	$pending    = mankai_portal_wf_messages_take( $GLOBALS['mankai_portal_wf_messages_pending'] );
	$identified = mankai_portal_wf_messages_take( $GLOBALS['mankai_portal_wf_messages_identified'] );
	if ( ! $pending && ! $identified ) {
		return;
	}

	$GLOBALS['mankai_portal_wf_messages_flushing'] = true;
	try {
		foreach ( $pending as $item ) {
			mankai_portal_wf_messages_attempt( 'mankai_portal_wf_messages_dispatch', $item['conversation_id'], $item['message'] );
		}
		foreach ( array_keys( $identified ) as $conversation_id ) {
			mankai_portal_wf_messages_attempt( 'mankai_portal_wf_messages_dispatch_identified', $conversation_id );
		}
	} finally {
		$GLOBALS['mankai_portal_wf_messages_flushing'] = false;
	}
}

/**
 * Empty one of this file's request queues and return what it held.
 *
 * @param mixed $queue The queue (a global), emptied in place.
 * @return array<int|string, mixed>
 */
function mankai_portal_wf_messages_take( &$queue ) {
	$items = is_array( $queue ) ? $queue : array();
	$queue = array();
	return $items;
}

/**
 * Run one queued dispatch; a failing lookup must not stop the others.
 *
 * @param callable $callback Dispatcher.
 * @param mixed    ...$args  Its arguments.
 * @return void
 */
function mankai_portal_wf_messages_attempt( $callback, ...$args ) {
	try {
		call_user_func_array( $callback, $args );
	} catch ( \Throwable $e ) {
		mankai_log( 'Mankai CRM: Messages workflow triggers failed: ' . $e->getMessage() );
	}
}

/**
 * Fire the triggers one client message earns.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $message         Message row.
 * @return string[] Trigger keys dispatched.
 */
function mankai_portal_wf_messages_dispatch( $conversation_id, array $message ) {
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( absint( $conversation_id ) ) : null;
	if ( ! is_array( $conversation ) || 'spam' === (string) ( $conversation['status'] ?? '' ) ) {
		return array();
	}

	$events = array();
	if ( mankai_portal_wf_messages_starts_conversation( $conversation, $message ) ) {
		$events[] = 'comm_thread_created';
	}
	$events[] = 'comm_reply_received';
	$events   = array_values( array_filter( $events, 'mankai_portal_wf_messages_event_in_use' ) );
	// Started once: a first message that was deleted doesn't let the next one start it again.
	if ( in_array( 'comm_thread_created', $events, true ) && mankai_portal_wf_messages_started( absint( $conversation['id'] ?? 0 ) ) ) {
		$events = array_values( array_diff( $events, array( 'comm_thread_created' ) ) );
	}
	if ( ! $events ) {
		return array();
	}

	$context = mankai_portal_wf_messages_context( $conversation, $message );
	if ( ! $context ) {
		return array();
	}
	foreach ( $events as $event ) {
		mankai_portal_automation_dispatch( $event, $context );
	}
	if ( in_array( 'comm_thread_created', $events, true ) ) {
		mankai_portal_wf_messages_mark_started( absint( $conversation['id'] ?? 0 ), absint( $message['id'] ?? 0 ) );
	}
	return $events;
}

/**
 * Fire "Conversation Started by Client" for a conversation that just got its
 * contact, for the client's first message: a website chat that had no record
 * to run against when that message came in. Only when the client started the
 * conversation (mankai_portal_wf_messages_starts_conversation()), nobody but the
 * client wrote since (an acknowledgement after the studio's answer would read
 * backwards), and it hasn't started: no `wf_started` mark, and its first
 * message had no record of its own (a form's lead, the session it came from),
 * as a chat handled before the marks existed did. Not "Client Message
 * Received": no message came in.
 *
 * @param int $conversation_id Conversation ID.
 * @return bool Whether it fired.
 */
function mankai_portal_wf_messages_dispatch_identified( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_portal_wf_messages_event_in_use( 'comm_thread_created' ) ) {
		return false;
	}
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $conversation ) || 'spam' === (string) ( $conversation['status'] ?? '' ) ) {
		return false;
	}
	$first = mankai_portal_wf_messages_first_client_message( $conversation_id );
	if ( ! $first || ! mankai_portal_wf_messages_starts_conversation( $conversation, $first ) || mankai_portal_wf_messages_studio_answered( $conversation_id, $first ) || mankai_portal_wf_messages_started( $conversation_id ) ) {
		return false;
	}
	// It could run at its first message without the contact: it started then.
	if ( mankai_portal_wf_messages_context( array_merge( $conversation, array( 'contact_id' => 0 ) ), $first ) ) {
		return false;
	}
	$context = mankai_portal_wf_messages_context( $conversation, $first );
	if ( ! $context ) {
		return false;
	}
	mankai_portal_automation_dispatch( 'comm_thread_created', $context );
	mankai_portal_wf_messages_mark_started( $conversation_id, absint( $first['id'] ?? 0 ) );
	return true;
}

/**
 * Whether anyone but the client (staff, an automation, the assistant) wrote a
 * message, a card or a nudge after the client's first message.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $first           The client's first message.
 * @return bool
 */
function mankai_portal_wf_messages_studio_answered( $conversation_id, array $first ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed count on the plugin's own messages table, read once when a chat is identified.
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE conversation_id = %d AND seq > %d AND deleted_at IS NULL AND kind IN ('message','action_card','nudge') AND author_type <> 'client'",
			mankai_conv_messages_table(),
			absint( $conversation_id ),
			absint( $first['seq'] ?? 0 )
		)
	);
	return $count > 0;
}

/**
 * The conversation's first message from the client.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,mixed>|null The row, with the columns mankai_portal_wf_messages_load_message() reads.
 */
function mankai_portal_wf_messages_first_client_message( $conversation_id ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one row from the plugin's own messages table, read once when a chat is identified; no cache holds it.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, conversation_id, seq, kind, author_type, ctx_object_type, ctx_object_id, ctx_session_id FROM %i WHERE conversation_id = %d AND kind = 'message' AND author_type = 'client' AND deleted_at IS NULL ORDER BY seq ASC LIMIT 1",
			mankai_conv_messages_table(),
			absint( $conversation_id )
		),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Whether "Conversation Started by Client" already fired for a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return bool
 */
function mankai_portal_wf_messages_started( $conversation_id ) {
	global $wpdb;

	if ( ! $conversation_id || ! function_exists( 'mankai_conv_events_table' ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed count on the plugin's own conversation events, only when a conversation would start.
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE conversation_id = %d AND event = %s',
			mankai_conv_events_table(),
			absint( $conversation_id ),
			'wf_started'
		)
	);
	return $count > 0;
}

/**
 * Mark "Conversation Started by Client" as fired (a conversation event, which
 * follows the conversation when it is merged).
 *
 * @param int $conversation_id Conversation ID.
 * @param int $message_id      The client's first message.
 * @return void
 */
function mankai_portal_wf_messages_mark_started( $conversation_id, $message_id ) {
	if ( $conversation_id && function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event( $conversation_id, 'wf_started', array( 'message_id' => absint( $message_id ) ), array( 'actor_type' => 'automation' ) );
	}
}

/**
 * Whether any enabled workflow listens for a trigger. Skips the record lookup
 * on the many sites where none does.
 *
 * @param string $event Trigger key.
 * @return bool
 */
function mankai_portal_wf_messages_event_in_use( $event ) {
	static $in_use = array();

	$event = sanitize_key( (string) $event );
	if ( ! isset( $in_use[ $event ] ) ) {
		$in_use[ $event ] = function_exists( 'mankai_portal_automation_match_workflows' )
			&& array() !== (array) mankai_portal_automation_match_workflows( $event );
	}
	return $in_use[ $event ];
}

/**
 * Whether this client message starts the conversation: the client opened it
 * from their side and nobody (client, staff or automation) wrote in it before.
 * Notes and event rows don't count; the client never sees notes, and events
 * are bookkeeping.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param array<string,mixed> $message      Message row.
 * @return bool
 */
function mankai_portal_wf_messages_starts_conversation( array $conversation, array $message ) {
	global $wpdb;

	if ( ! in_array( (string) ( $conversation['origin'] ?? '' ), mankai_portal_wf_messages_client_origins(), true ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$earlier = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE conversation_id = %d AND seq < %d AND deleted_at IS NULL AND kind IN ('message','action_card','nudge')",
			mankai_conv_messages_table(),
			absint( $conversation['id'] ?? 0 ),
			absint( $message['seq'] ?? 0 )
		)
	);
	return 0 === $earlier;
}

/**
 * The dispatch context for a client message, or an empty array when the
 * conversation belongs to no record a workflow can run against.
 *
 * A workflow runs against a post (its conditions read the post's meta, its
 * actions write it), so the conversation is mapped to one, in this order:
 *
 * 1. Its session, when it is tied to one: the message was sent from the
 *    session or from something of it (an invoice, a quote, a gallery), else
 *    the newest session the conversation's messages were about, else the
 *    session of its newest action card (open cards first). A session that
 *    belongs to another client is never used.
 * 2. Otherwise the client's own record, their lead: the lead the message came
 *    from (a contact or booking form), the contact's linked lead, a lead the
 *    conversation was about, or the lead that matches the contact's account or
 *    email. contact_form_submitted runs against the same record.
 * 3. A client with an account but no lead (one the studio added by hand) has
 *    no client record of their own, so their newest session stands in for it
 *    and their workflows still run.
 * 4. Otherwise nothing runs: an anonymous website chat, or an unverified one
 *    no form tied to a lead, has no record to run against. Once it gets its
 *    contact, its first message starts it (mankai_portal_wf_messages_dispatch_identified()).
 *
 * `entity_type` is 'session' either way, as it always was for these two
 * triggers and is for contact_form_submitted's lead; steps that need a
 * session skip a lead (mankai_portal_wf_action_record_skip()).
 *
 * The client (`user_id`, `client_user_id`, `client_email`) is the
 * conversation's contact resolved to its WordPress user (the reverse of
 * mankai_conv_portal_contact_id_for_user()), else the record's own client. An
 * unverified chat has no contact, so its only client is the lead its form made.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param array<string,mixed> $message      Message row.
 * @return array<string,mixed>
 */
function mankai_portal_wf_messages_context( array $conversation, array $message ) {
	$conversation_id = absint( $conversation['id'] ?? 0 );
	$client          = mankai_portal_wf_messages_client( $conversation );
	$tagged          = mankai_portal_wf_messages_tagged_rows( $conversation_id );

	$session_id = mankai_portal_wf_messages_session_for( $conversation_id, $message, $tagged, $client );
	$lead_id    = $session_id ? 0 : mankai_portal_wf_messages_lead_for( $message, $tagged, $client );
	if ( ! $session_id && ! $lead_id ) {
		$session_id = mankai_portal_wf_messages_newest_session( $client['user_id'] );
	}
	$entity_id = $session_id ? $session_id : $lead_id;
	if ( ! $entity_id ) {
		return array();
	}

	$user_id = $client['user_id'] ? $client['user_id'] : absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
	$email   = $client['email'];
	if ( ! is_email( $email ) && $lead_id ) {
		$email = sanitize_email( (string) get_post_meta( $lead_id, 'mankai_client_email', true ) );
	}

	$context = array(
		'entity_id'       => $entity_id,
		'entity_type'     => 'session',
		'user_id'         => $user_id,
		'conversation_id' => $conversation_id,
		'message_id'      => absint( $message['id'] ?? 0 ),
		'contact_id'      => $client['contact_id'],
		'origin'          => sanitize_key( (string) ( $conversation['origin'] ?? '' ) ),
	);
	if ( $session_id ) {
		$context['session_id'] = $session_id;
	} else {
		$context['lead_id'] = $lead_id;
	}
	if ( $user_id ) {
		$context['client_user_id'] = $user_id;
	}
	if ( is_email( $email ) ) {
		$context['client_email'] = $email;
	}
	return $context;
}

/**
 * The conversation's client from its contact: contact ID, WordPress user,
 * linked lead and email. Empty for a conversation with no contact yet.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @return array<string,mixed> contact_id, user_id, lead_id (ints) and email.
 */
function mankai_portal_wf_messages_client( array $conversation ) {
	$client = array(
		'contact_id' => 0,
		'user_id'    => 0,
		'lead_id'    => 0,
		'email'      => '',
	);

	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	$contact    = ( $contact_id && function_exists( 'mankai_contact_get' ) ) ? mankai_contact_get( $contact_id ) : null;
	if ( ! is_array( $contact ) ) {
		return $client;
	}

	$client['contact_id'] = $contact_id;
	$client['user_id']    = absint( $contact['wp_user_id'] ?? 0 );
	$client['lead_id']    = absint( $contact['lead_id'] ?? 0 );
	$client['email']      = sanitize_email( (string) ( $contact['primary_email'] ?? '' ) );
	if ( ! $client['user_id'] && $client['lead_id'] && function_exists( 'mankai_contact_lead_client_user_id' ) ) {
		$client['user_id'] = absint( mankai_contact_lead_client_user_id( $client['lead_id'] ) );
	}
	return $client;
}

/**
 * The conversation's newest messages that were about a session or a lead.
 *
 * @param int $conversation_id Conversation ID.
 * @return array[] Rows of ctx_object_type, ctx_object_id, ctx_session_id; newest first.
 */
function mankai_portal_wf_messages_tagged_rows( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ctx_object_type, ctx_object_id, ctx_session_id FROM %i WHERE conversation_id = %d AND deleted_at IS NULL AND ( ctx_session_id > 0 OR ctx_object_type IN ('session','booking','lead') ) ORDER BY seq DESC LIMIT 20",
			mankai_conv_messages_table(),
			$conversation_id
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * The session a message row points at: its session column, or the session it
 * was sent from.
 *
 * @param array<string,mixed> $row Message row.
 * @return int
 */
function mankai_portal_wf_messages_row_session( array $row ) {
	$session_id = absint( $row['ctx_session_id'] ?? 0 );
	if ( ! $session_id && in_array( (string) ( $row['ctx_object_type'] ?? '' ), array( 'session', 'booking' ), true ) ) {
		$session_id = absint( $row['ctx_object_id'] ?? 0 );
	}
	return $session_id;
}

/**
 * The session the conversation is tied to, or 0. Order: the message itself,
 * the conversation's newest session-tagged message, its newest action card
 * (open cards first).
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $message         Message row.
 * @param array[]             $tagged          mankai_portal_wf_messages_tagged_rows().
 * @param array<string,mixed> $client          mankai_portal_wf_messages_client().
 * @return int
 */
function mankai_portal_wf_messages_session_for( $conversation_id, array $message, array $tagged, array $client ) {
	$candidates = array( mankai_portal_wf_messages_row_session( $message ) );
	foreach ( $tagged as $row ) {
		$candidates[] = mankai_portal_wf_messages_row_session( $row );
	}
	foreach ( $candidates as $session_id ) {
		if ( mankai_portal_wf_messages_is_client_session( $session_id, $client ) ) {
			return $session_id;
		}
	}
	foreach ( mankai_portal_wf_messages_card_sessions( $conversation_id ) as $session_id ) {
		if ( mankai_portal_wf_messages_is_client_session( $session_id, $client ) ) {
			return $session_id;
		}
	}
	return 0;
}

/**
 * Sessions of the conversation's action cards: open cards first, newest first.
 *
 * @param int $conversation_id Conversation ID.
 * @return int[]
 */
function mankai_portal_wf_messages_card_sessions( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_cards_table' ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT session_id, state FROM %i WHERE conversation_id = %d AND session_id > 0 ORDER BY id DESC LIMIT 20',
			mankai_conv_cards_table(),
			$conversation_id
		),
		ARRAY_A
	);

	$open  = function_exists( 'mankai_conv_card_open_states' ) ? mankai_conv_card_open_states() : array( 'pending', 'viewed', 'in_progress' );
	$first = array();
	$rest  = array();
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		if ( in_array( (string) ( $row['state'] ?? '' ), $open, true ) ) {
			$first[] = absint( $row['session_id'] ?? 0 );
		} else {
			$rest[] = absint( $row['session_id'] ?? 0 );
		}
	}
	return array_values( array_unique( array_filter( array_merge( $first, $rest ) ) ) );
}

/**
 * Whether a session exists, isn't trashed, and isn't another client's.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $client     mankai_portal_wf_messages_client().
 * @return bool
 */
function mankai_portal_wf_messages_is_client_session( $session_id, array $client ) {
	$session_id  = absint( $session_id );
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( ! $session_id || get_post_type( $session_id ) !== $session_cpt || 'trash' === get_post_status( $session_id ) ) {
		return false;
	}
	$owner   = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$user_id = absint( $client['user_id'] ?? 0 );
	return ! $owner || ! $user_id || $owner === $user_id;
}

/**
 * The client's lead, or 0. Order: the lead the message came from, the
 * contact's linked lead, the newest lead the conversation was about, then the
 * lead matching the contact's account or email.
 *
 * @param array<string,mixed> $message Message row.
 * @param array[]             $tagged  mankai_portal_wf_messages_tagged_rows().
 * @param array<string,mixed> $client  mankai_portal_wf_messages_client().
 * @return int
 */
function mankai_portal_wf_messages_lead_for( array $message, array $tagged, array $client ) {
	$candidates = array();
	if ( 'lead' === (string) ( $message['ctx_object_type'] ?? '' ) ) {
		$candidates[] = absint( $message['ctx_object_id'] ?? 0 );
	}
	$candidates[] = absint( $client['lead_id'] ?? 0 );
	foreach ( $tagged as $row ) {
		if ( 'lead' === (string) ( $row['ctx_object_type'] ?? '' ) ) {
			$candidates[] = absint( $row['ctx_object_id'] ?? 0 );
		}
	}
	foreach ( $candidates as $lead_id ) {
		if ( mankai_portal_wf_messages_is_lead( $lead_id ) ) {
			return $lead_id;
		}
	}

	// Last, and only for a known contact: the lead that matches its account or email.
	if ( empty( $client['contact_id'] ) || ! function_exists( 'mankai_contact_find_lead_for_contact' ) ) {
		return 0;
	}
	$lead_id = absint( mankai_contact_find_lead_for_contact( (string) ( $client['email'] ?? '' ), absint( $client['user_id'] ?? 0 ) ) );
	return mankai_portal_wf_messages_is_lead( $lead_id ) ? $lead_id : 0;
}

/**
 * A client's newest published session, or 0: the stand-in record for a client
 * with an account but no lead.
 *
 * @param int $user_id The client's WordPress user.
 * @return int
 */
function mankai_portal_wf_messages_newest_session( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'              => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one client's sessions, only when nothing else ties the conversation to a record.
			'meta_query'             => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
				),
			),
		)
	);
	return $ids ? absint( $ids[0] ) : 0;
}

/**
 * Whether a post is a lead that isn't trashed.
 *
 * @param int $lead_id Lead post ID.
 * @return bool
 */
function mankai_portal_wf_messages_is_lead( $lead_id ) {
	$lead_id  = absint( $lead_id );
	$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	return $lead_id && get_post_type( $lead_id ) === $lead_cpt && 'trash' !== get_post_status( $lead_id );
}
