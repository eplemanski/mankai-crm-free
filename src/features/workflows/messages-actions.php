<?php
/**
 * The workflow action "Send a message (Messages)".
 *
 * It posts a message from the studio into the client's conversation in
 * Messages, the way the old inbox's `send_comm_reply` replied in the client's
 * thread. It writes with the staff composer's API and author type
 * (mankai_conv_post_message(), author_type `staff`), so the client sees it and is
 * notified exactly as with a staff message: mankai_conv_notify_on_message() queues
 * the email under the usual rules (opted out, muted, undeliverable, the daily
 * cap, the cooldown, presence). The author shown is the studio.
 *
 * Saved workflows: `send_comm_reply` stored the same `message` field, plus a
 * `thread_id` that pointed at the retired inbox and means nothing in Messages.
 * It reads, runs and saves as `send_message` (mankai_portal_wf_messages_upgrade_nodes(),
 * the engine's action switch, the builder's sanitizer). `move_comm_stage` moved
 * an inbox thread between pipeline stages; conversations have no stages (they
 * are open, closed or spam), so it is not mapped and still reports "Unknown
 * action type".
 *
 * Where it writes: mankai_portal_wf_messages_action_find(), else
 * mankai_portal_wf_messages_action_start(). A closed conversation is reopened first,
 * the way staff reopen one to write in it, and the run log says so; an ended
 * guest chat, which can't be reopened, is skipped. Spam is never written to.
 *
 * Merge tags: the Send Email action's, see mankai_portal_wf_messages_action_body().
 *
 * Loop guard: the Messages triggers react only to client-authored `message`
 * rows (messages-triggers.php) and this writes a staff one. On top of that the
 * engine marks the run, and anything written while a workflow runs is dropped.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A saved action's data, with the retired `send_comm_reply` read as `send_message`.
 *
 * @param array<string,mixed> $data Action node data.
 * @return array<string,mixed>
 */
function mankai_portal_wf_messages_upgrade_action( array $data ) {
	if ( 'send_comm_reply' !== ( $data['action_type'] ?? '' ) ) {
		return $data;
	}
	$data['action_type'] = 'send_message';
	unset( $data['thread_id'] );
	return $data;
}

/**
 * A workflow's nodes with every `send_comm_reply` action read as `send_message`,
 * so the builder shows the new action and saves it under the new key.
 *
 * @param mixed $nodes Stored nodes.
 * @return mixed The nodes, upgraded when they are a list.
 */
function mankai_portal_wf_messages_upgrade_nodes( $nodes ) {
	if ( ! is_array( $nodes ) ) {
		return $nodes;
	}
	foreach ( $nodes as $i => $node ) {
		if ( is_array( $node ) && 'action' === ( $node['type'] ?? '' ) && is_array( $node['data'] ?? null ) ) {
			$nodes[ $i ]['data'] = mankai_portal_wf_messages_upgrade_action( $node['data'] );
		}
	}
	return $nodes;
}

/**
 * Run "Send a message (Messages)".
 *
 * @param array<string,mixed> $action      Action config: `message`.
 * @param int                 $entity_id   The record the workflow runs against.
 * @param string              $entity_type Its entity type.
 * @param array<string,mixed> $context     Trigger context.
 * @return array<string,mixed> Run-log row: type, success, label; `skipped` and `reason` on a skip.
 */
function mankai_portal_wf_messages_action_send( $action, $entity_id, $entity_type, $context = array() ) {
	$action    = is_array( $action ) ? $action : array();
	$context   = is_array( $context ) ? $context : array();
	$entity_id = absint( $entity_id );
	$template  = trim( (string) ( $action['message'] ?? '' ) );

	if ( '' === $template ) {
		return mankai_portal_wf_messages_action_skip( 'empty', __( 'Skipped: the message is empty', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_conv_post_message' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return mankai_portal_wf_messages_action_result( false, __( 'Messages is not available', 'mankai-crm' ) );
	}

	$client       = mankai_portal_wf_messages_action_client( $entity_id, $context );
	$conversation = mankai_portal_wf_messages_action_find( $entity_id, $context, $client );
	if ( ! $conversation && ! mankai_portal_wf_messages_action_has_identity( $client ) ) {
		return mankai_portal_wf_messages_action_skip( 'no_client', __( 'Skipped: no client or contact to write to', 'mankai-crm' ) );
	}

	// Filled in before anything is created, so an empty result leaves no trace.
	$body = mankai_portal_wf_messages_action_body( $template, $entity_id, $entity_type, $context, $client, $conversation );
	if ( '' === $body ) {
		return mankai_portal_wf_messages_action_skip( 'empty', __( 'Skipped: the message is empty', 'mankai-crm' ) );
	}

	if ( ! $conversation ) {
		$conversation = mankai_portal_wf_messages_action_start( $client );
		if ( ! $conversation ) {
			return mankai_portal_wf_messages_action_skip( 'no_client', __( 'Skipped: no client or contact to write to', 'mankai-crm' ) );
		}
	}
	return mankai_portal_wf_messages_action_deliver( $conversation, $body, $entity_id );
}

/**
 * Write the message into the chosen conversation. Never into spam; a closed
 * conversation is reopened first.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param string              $body         Message text.
 * @param int                 $entity_id    The run's record.
 * @param string              $surface      Where the message was written from, as the conversation shows it.
 * @return array<string,mixed> Run-log row.
 */
function mankai_portal_wf_messages_action_deliver( array $conversation, $body, $entity_id, $surface = 'workflow' ) {
	$conversation_id = absint( $conversation['id'] ?? 0 );
	$status          = (string) ( $conversation['status'] ?? '' );

	if ( 'spam' === $status ) {
		return mankai_portal_wf_messages_action_skip( 'spam', __( 'Skipped: the conversation is marked as spam', 'mankai-crm' ) );
	}
	$reopened = false;
	if ( 'open' !== $status ) {
		$reopened = 'closed' === $status && function_exists( 'mankai_conv_reopen' ) && mankai_conv_reopen( $conversation_id, 'system', 0 );
		if ( ! $reopened ) {
			return mankai_portal_wf_messages_action_skip( 'ended', __( 'Skipped: the conversation has ended and cannot be reopened', 'mankai-crm' ) );
		}
	}

	$message_id = mankai_portal_wf_messages_action_post( $conversation, $body, $entity_id, $surface );
	$extra      = array(
		'conversation_id' => $conversation_id,
		'message_id'      => $message_id,
	);
	if ( ! $message_id ) {
		return mankai_portal_wf_messages_action_result( false, __( 'The message could not be posted', 'mankai-crm' ), $extra );
	}
	$label = $reopened
		/* translators: %d: conversation ID. */
		? sprintf( __( 'Message sent in conversation #%d (reopened)', 'mankai-crm' ), $conversation_id )
		/* translators: %d: conversation ID. */
		: sprintf( __( 'Message sent in conversation #%d', 'mankai-crm' ), $conversation_id );
	return mankai_portal_wf_messages_action_result( true, $label, $extra );
}

/**
 * Post the studio's message: a staff message, as the composer writes one, from
 * the studio.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param string              $body         Message text.
 * @param int                 $entity_id    The run's record.
 * @param string              $surface      Where the message was written from (`workflow`, or `api` for a connected app).
 * @return int Message ID, or 0.
 */
function mankai_portal_wf_messages_action_post( array $conversation, $body, $entity_id, $surface = 'workflow' ) {
	$conversation_id = absint( $conversation['id'] ?? 0 );
	$verified        = mankai_portal_wf_messages_action_is_verified( $conversation );

	// A conversation the studio started may have no client on it yet, and then
	// nobody is notified. Action cards add them the same way.
	if ( $verified && function_exists( 'mankai_conv_card_ensure_client_participant_from_contact' ) ) {
		mankai_conv_card_ensure_client_participant_from_contact( $conversation_id );
	}

	$args = array(
		'kind'         => 'message',
		'author_type'  => 'staff',
		'author_label' => mankai_portal_wf_messages_action_author(),
		'body_text'    => $body,
		'ctx_auth'     => 'staff',
		'ctx_surface'  => sanitize_key( (string) $surface ),
	);
	// About a session: tag it, as the reschedule note does. Only in a verified
	// client's conversation, so no chat is tied to a record it didn't come from.
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( $verified && $entity_id && get_post_type( $entity_id ) === $session_cpt ) {
		$args['ctx_object_type'] = 'session';
		$args['ctx_object_id']   = $entity_id;
		$args['ctx_session_id']  = $entity_id;
	}
	return absint( mankai_conv_post_message( $conversation_id, $args ) );
}

/**
 * The name the message goes out under: the studio's, as the client's Messages
 * shows it.
 *
 * @return string
 */
function mankai_portal_wf_messages_action_author() {
	$name = function_exists( 'mankai_conv_portal_studio_name' ) ? (string) mankai_conv_portal_studio_name() : '';
	if ( '' === $name ) {
		$name = (string) get_bloginfo( 'name' );
	}
	return sanitize_text_field( $name );
}

/**
 * The client the run writes to, from the trigger context and the record: their
 * WordPress user, lead, email and name, and the contacts that stand for them
 * (the user's, the lead's, those holding the email), in the order a new
 * conversation would be started for.
 *
 * @param int                 $entity_id The run's record.
 * @param array<string,mixed> $context   Trigger context.
 * @return array{user_id:int,lead_id:int,email:string,name:string,contact_ids:int[]}
 */
function mankai_portal_wf_messages_action_client( $entity_id, array $context ) {
	$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';

	$user_id = absint( $context['client_user_id'] ?? 0 );
	foreach ( array( 'client_user_id', 'quote_client_user_id' ) as $key ) {
		if ( ! $user_id && $entity_id ) {
			$user_id = absint( get_post_meta( $entity_id, mankai_portal_meta_key( $key ), true ) );
		}
	}
	$lead_id = absint( $context['lead_id'] ?? 0 );
	if ( ! $lead_id && $entity_id && get_post_type( $entity_id ) === $lead_cpt ) {
		$lead_id = $entity_id;
	}

	$user  = $user_id ? get_userdata( $user_id ) : false;
	$email = sanitize_email( (string) ( $context['client_email'] ?? '' ) );
	if ( ! is_email( $email ) && $entity_id ) {
		$email = sanitize_email( (string) get_post_meta( $entity_id, 'mankai_client_email', true ) );
	}
	if ( ! is_email( $email ) && $user ) {
		$email = sanitize_email( (string) $user->user_email );
	}
	$email = is_email( $email ) ? $email : '';
	$name  = $user ? (string) $user->display_name : (string) get_post_meta( $entity_id, 'mankai_client_name', true );

	return array(
		'user_id'     => $user_id,
		'lead_id'     => $lead_id,
		'email'       => $email,
		'name'        => sanitize_text_field( $name ),
		'contact_ids' => mankai_portal_wf_messages_action_contact_ids( $user_id, $lead_id, $email ),
	);
}

/**
 * The contacts that stand for a client: their account's, their lead's, and
 * those holding their email. Tombstones are never returned.
 *
 * @param int    $user_id WordPress user.
 * @param int    $lead_id Lead post.
 * @param string $email   Email address.
 * @return int[]
 */
function mankai_portal_wf_messages_action_contact_ids( $user_id, $lead_id, $email ) {
	$ids = array();
	if ( $user_id && function_exists( 'mankai_contact_for_wp_user' ) ) {
		$ids[] = mankai_contact_for_wp_user( $user_id );
	}
	if ( $lead_id && function_exists( 'mankai_contact_for_lead' ) ) {
		$ids[] = mankai_contact_for_lead( $lead_id );
	}
	if ( '' !== $email && function_exists( 'mankai_contact_ids_by_email' ) ) {
		$ids = array_merge( $ids, (array) mankai_contact_ids_by_email( $email ) );
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Whether the run knows anyone to write to: a contact, an account, a lead or an
 * email to start a conversation for.
 *
 * @param array<string,mixed> $client mankai_portal_wf_messages_action_client().
 * @return bool
 */
function mankai_portal_wf_messages_action_has_identity( array $client ) {
	return ! empty( $client['contact_ids'] ) || ! empty( $client['user_id'] ) || ! empty( $client['lead_id'] ) || '' !== (string) ( $client['email'] ?? '' );
}

/**
 * The records a conversation can be tied to: the run's session or lead, and
 * the ones its trigger named.
 *
 * @param int                 $entity_id The run's record.
 * @param array<string,mixed> $context   Trigger context.
 * @return array{session:int[],lead:int[]}
 */
function mankai_portal_wf_messages_action_records( $entity_id, array $context ) {
	$type = $entity_id ? (string) get_post_type( $entity_id ) : '';
	$out  = array(
		'session' => array( absint( $context['session_id'] ?? 0 ) ),
		'lead'    => array( absint( $context['lead_id'] ?? 0 ) ),
	);
	if ( ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' ) === $type ) {
		$out['session'][] = $entity_id;
	}
	if ( ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead' ) === $type ) {
		$out['lead'][] = $entity_id;
	}
	foreach ( $out as $key => $ids ) {
		$out[ $key ] = array_values( array_unique( array_filter( $ids ) ) );
	}
	return $out;
}

/**
 * The conversation to write in, found without writing anything:
 *
 * 1. The trigger's conversation (context `conversation_id`, merges followed)
 *    when it is this client's: its contact is one of theirs, or, in a chat
 *    whose sender isn't verified yet (no contact), it is tied to this record.
 *    An ended guest chat can't take a message and is passed over.
 * 2. Else the client's newest open conversation tied to this record: the
 *    session's or lead's own conversation, or one whose messages or action
 *    cards were about it.
 * 3. Else the client's newest open conversation.
 *
 * Null when there is none: mankai_portal_wf_messages_action_start() then starts
 * one. A delayed step keeps its trigger's context too (queue-context.php).
 *
 * @param int                 $entity_id The run's record.
 * @param array<string,mixed> $context   Trigger context.
 * @param array<string,mixed> $client    mankai_portal_wf_messages_action_client().
 * @return array<string,mixed>|null Conversation row.
 */
function mankai_portal_wf_messages_action_find( $entity_id, array $context, array $client ) {
	$records = mankai_portal_wf_messages_action_records( $entity_id, $context );
	$given   = mankai_portal_wf_messages_action_given( $context, $client, $records );
	if ( $given ) {
		return $given;
	}
	$open = mankai_portal_wf_messages_action_open( $client, $records );
	foreach ( $open as $row ) {
		if ( mankai_portal_wf_messages_action_is_tied( absint( $row['id'] ?? 0 ), $records ) ) {
			return $row;
		}
	}
	return $open ? $open[0] : null;
}

/**
 * The trigger's conversation, when it is this client's (see
 * mankai_portal_wf_messages_action_find()), else null.
 *
 * @param array<string,mixed> $context Trigger context.
 * @param array<string,mixed> $client  mankai_portal_wf_messages_action_client().
 * @param array<string,int[]> $records mankai_portal_wf_messages_action_records().
 * @return array<string,mixed>|null
 */
function mankai_portal_wf_messages_action_given( array $context, array $client, array $records ) {
	$conversation_id = absint( $context['conversation_id'] ?? 0 );
	if ( $conversation_id && function_exists( 'mankai_conv_resolve_live_conversation_id' ) ) {
		$conversation_id = absint( mankai_conv_resolve_live_conversation_id( $conversation_id ) );
	}
	$row = $conversation_id ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $row ) || 'archived' === (string) ( $row['status'] ?? '' ) ) {
		return null;
	}
	$contact_id = absint( $row['contact_id'] ?? 0 );
	$is_theirs  = $contact_id
		? in_array( $contact_id, $client['contact_ids'], true )
		: mankai_portal_wf_messages_action_is_tied( $conversation_id, $records );
	return $is_theirs ? $row : null;
}

/**
 * The client's open conversations, newest first: their contacts' conversations,
 * and the records' own conversations when those are the client's or have no
 * contact yet (a form or booking chat whose sender isn't verified).
 *
 * @param array<string,mixed> $client  mankai_portal_wf_messages_action_client().
 * @param array<string,int[]> $records mankai_portal_wf_messages_action_records().
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_wf_messages_action_open( array $client, array $records ) {
	$rows = array();
	foreach ( $client['contact_ids'] as $contact_id ) {
		$found = function_exists( 'mankai_conv_recent_for_contact' ) ? mankai_conv_recent_for_contact( $contact_id, 20 ) : array();
		foreach ( (array) $found as $row ) {
			$rows[ absint( $row['id'] ?? 0 ) ] = $row;
		}
	}
	foreach ( array_merge( $records['session'], $records['lead'] ) as $post_id ) {
		$row = mankai_conv_get( absint( get_post_meta( $post_id, '_mankai_conversation_id', true ) ) );
		if ( is_array( $row ) && in_array( absint( $row['contact_id'] ?? 0 ), array_merge( array( 0 ), $client['contact_ids'] ), true ) ) {
			$rows[ absint( $row['id'] ?? 0 ) ] = $row;
		}
	}

	$open = array();
	foreach ( $rows as $id => $row ) {
		if ( $id && 'open' === (string) ( $row['status'] ?? '' ) ) {
			$open[] = $row;
		}
	}
	usort(
		$open,
		static function ( $a, $b ) {
			$by_time = strcmp( (string) ( $b['last_message_at'] ?? '' ), (string) ( $a['last_message_at'] ?? '' ) );
			return 0 !== $by_time ? $by_time : absint( $b['id'] ?? 0 ) - absint( $a['id'] ?? 0 );
		}
	);
	return $open;
}

/**
 * Whether a conversation is tied to one of the run's records: it is the
 * record's own conversation, or its messages or action cards were about it.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,int[]> $records         mankai_portal_wf_messages_action_records().
 * @return bool
 */
function mankai_portal_wf_messages_action_is_tied( $conversation_id, array $records ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return false;
	}
	foreach ( array_merge( $records['session'], $records['lead'] ) as $post_id ) {
		if ( absint( get_post_meta( $post_id, '_mankai_conversation_id', true ) ) === $conversation_id ) {
			return true;
		}
	}
	foreach ( mankai_portal_wf_messages_tagged_rows( $conversation_id ) as $row ) {
		$lead_id = 'lead' === (string) ( $row['ctx_object_type'] ?? '' ) ? absint( $row['ctx_object_id'] ?? 0 ) : 0;
		if ( in_array( mankai_portal_wf_messages_row_session( $row ), $records['session'], true ) || in_array( $lead_id, $records['lead'], true ) ) {
			return true;
		}
	}
	return array() !== array_intersect( mankai_portal_wf_messages_card_sessions( $conversation_id ), $records['session'] );
}

/**
 * Start the client's conversation the way staff do from New message: the
 * contact's one conversation, created with origin `manual` when they have none
 * (mankai_conv_get_or_create_for_contact(), which also reopens an archived one). A
 * client with no contact row gets one first, as the Session view's "Message
 * client" does; never a WordPress account.
 *
 * @param array<string,mixed> $client mankai_portal_wf_messages_action_client().
 * @return array<string,mixed>|null Conversation row.
 */
function mankai_portal_wf_messages_action_start( array $client ) {
	$contact_id = absint( $client['contact_ids'][0] ?? 0 );
	if ( ! $contact_id && function_exists( 'mankai_contact_get_or_create' ) ) {
		$contact_id = absint(
			mankai_contact_get_or_create(
				array(
					'wp_user_id'   => absint( $client['user_id'] ?? 0 ),
					'lead_id'      => absint( $client['lead_id'] ?? 0 ),
					'email'        => (string) ( $client['email'] ?? '' ),
					'display_name' => (string) ( $client['name'] ?? '' ),
				)
			)
		);
	}
	if ( ! $contact_id || ! function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return null;
	}
	$conversation_id = absint( mankai_conv_get_or_create_for_contact( $contact_id, array( 'origin' => 'manual' ) ) );
	$row             = $conversation_id ? mankai_conv_get( $conversation_id ) : null;
	return is_array( $row ) ? $row : null;
}

/**
 * Whether a conversation belongs to a verified contact. Every conversation
 * with a contact does (claims bind a contact only on verification); a website
 * chat or a contact form's chat has none until its sender verifies.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @return bool
 */
function mankai_portal_wf_messages_action_is_verified( array $conversation ) {
	return absint( $conversation['contact_id'] ?? 0 ) > 0
		&& in_array( (string) ( $conversation['identity_state'] ?? '' ), array( 'verified', 'staff_linked' ), true );
}

/**
 * The message text: the template with the Send Email action's merge tags
 * filled in (mankai_portal_email_events_prepare_merge_data() and
 * mankai_portal_email_events_replace_merge_tags() on the context the engine builds
 * for that action), as plain text.
 *
 * In a chat whose sender isn't verified, the tags only use what the sender
 * told us there (their name and email) and the studio's public details, never
 * the record: a contact form reuses the lead and the account of whatever email
 * it is given, so the record's details may be someone else's.
 *
 * @param string                   $template     Message with {{tags}}.
 * @param int                      $entity_id    The run's record.
 * @param string                   $entity_type  Its entity type.
 * @param array<string,mixed>      $context      Trigger context.
 * @param array<string,mixed>      $client       mankai_portal_wf_messages_action_client().
 * @param array<string,mixed>|null $conversation The conversation found, or null for one the run starts.
 * @return string
 */
function mankai_portal_wf_messages_action_body( $template, $entity_id, $entity_type, array $context, array $client, $conversation ) {
	$text = (string) $template;
	if ( false !== strpos( $text, '{{' ) && function_exists( 'mankai_portal_email_events_prepare_merge_data' ) && function_exists( 'mankai_portal_email_events_replace_merge_tags' ) ) {
		if ( is_array( $conversation ) && ! mankai_portal_wf_messages_action_is_verified( $conversation ) ) {
			$merge = mankai_portal_wf_messages_action_sender( absint( $conversation['id'] ?? 0 ) );
		} else {
			$merge = function_exists( 'mankai_portal_automation_build_send_email_context' )
				? mankai_portal_automation_build_send_email_context( $entity_id, $entity_type, $context )
				: $context;
			if ( empty( $merge['client_name'] ) && '' !== (string) ( $client['name'] ?? '' ) ) {
				$merge['client_name'] = (string) $client['name'];
			}
		}
		$text = mankai_portal_email_events_replace_merge_tags( $text, mankai_portal_email_events_prepare_merge_data( '', $merge ) );
	}
	return trim( wp_strip_all_tags( (string) $text ) );
}

/**
 * What an unverified chat's sender told us: the name and email on its client
 * participant.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,string> client_name, client_email, contact_name, contact_email.
 */
function mankai_portal_wf_messages_action_sender( $conversation_id ) {
	$rows = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $conversation_id, 'client' ) : array();
	foreach ( (array) $rows as $row ) {
		$name  = sanitize_text_field( (string) ( $row['display_name'] ?? '' ) );
		$email = sanitize_email( (string) ( $row['contact_email'] ?? '' ) );
		$email = is_email( $email ) ? $email : '';
		if ( '' !== $name || '' !== $email ) {
			return array(
				'client_name'   => $name,
				'client_email'  => $email,
				'contact_name'  => $name,
				'contact_email' => $email,
			);
		}
	}
	return array();
}

/**
 * A run-log row for this action.
 *
 * @param bool                $success Whether the message went out.
 * @param string              $label   What the run log shows.
 * @param array<string,mixed> $extra   More keys.
 * @return array<string,mixed>
 */
function mankai_portal_wf_messages_action_result( $success, $label, array $extra = array() ) {
	return array_merge(
		array(
			'type'    => 'send_message',
			'success' => (bool) $success,
			'label'   => (string) $label,
		),
		$extra
	);
}

/**
 * A run-log row for a skip: nothing was written.
 *
 * @param string $reason Machine reason.
 * @param string $label  What the run log shows.
 * @return array<string,mixed>
 */
function mankai_portal_wf_messages_action_skip( $reason, $label ) {
	return mankai_portal_wf_messages_action_result(
		false,
		$label,
		array(
			'skipped' => true,
			'reason'  => sanitize_key( (string) $reason ),
		)
	);
}
