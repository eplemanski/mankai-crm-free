<?php
/**
 * Conversation domain: creation, the seq allocator, messages, status.
 *
 * **Creation is always explicit** (Correction 2). No read path in this file
 * creates a row — opening a widget must not write to the database. The only
 * functions that insert are `mankai_conv_create()` and
 * `mankai_conv_get_or_create_for_contact()`, and both say so in their names.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Allowed conversation statuses (DATA_MODEL.md §3).
 *
 * @return string[]
 */
function mankai_conv_statuses() {
	return array( 'open', 'closed', 'archived', 'spam' );
}

/**
 * Allowed identity states.
 *
 * @return string[]
 */
function mankai_conv_identity_states() {
	return array( 'anonymous', 'asserted', 'claim_pending', 'ambiguous', 'verified', 'staff_linked' );
}

/**
 * Allowed conversation origins (DATA_MODEL.md).
 *
 * `widget` is the public chat. `form` / `booking` are inbound enquiries.
 * `portal` is a logged-in client thread. `manual` is staff-started.
 *
 * @return string[]
 */
function mankai_conv_origins() {
	return array( 'widget', 'portal', 'form', 'manual', 'booking' );
}

/**
 * Allocate the next gapless sequence number for a conversation.
 *
 * **This is the poll cursor, and it must not be `AUTO_INCREMENT id`.** Under
 * concurrent inserts InnoDB can commit id=105 before id=104, so a poller sitting
 * at `id > 105` would skip 104 permanently and the client would silently lose a
 * message. The connection-local `LAST_INSERT_ID(expr)` idiom increments and reads
 * back atomically, with contention scoped to the single conversation row and no
 * transaction required.
 *
 * @param int $conversation_id Conversation ID.
 * @return int The allocated seq, or 0 on failure.
 */
function mankai_conv_allocate_seq( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET last_seq = LAST_INSERT_ID(last_seq + 1) WHERE id = %d",
			$conversation_id
		)
	);
	if ( ! $updated ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
}

/**
 * Create a conversation. Explicit call only.
 *
 * @param array<string,mixed> $args contact_id, visitor_uuid, identity_state, subject, origin, status.
 * @return int New conversation ID, or 0.
 */
function mankai_conv_create( array $args = array() ) {
	global $wpdb;

	if ( ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$now            = gmdate( 'Y-m-d H:i:s' );
	$identity_state = (string) ( $args['identity_state'] ?? 'anonymous' );
	if ( ! in_array( $identity_state, mankai_conv_identity_states(), true ) ) {
		$identity_state = 'anonymous';
	}
	$status = (string) ( $args['status'] ?? 'open' );
	if ( ! in_array( $status, mankai_conv_statuses(), true ) ) {
		$status = 'open';
	}

	// Must be NULL, never '': the UNIQUE key permits many NULLs but only one ''.
	$visitor = isset( $args['visitor_uuid'] ) ? trim( (string) $args['visitor_uuid'] ) : '';
	$visitor = '' === $visitor ? null : substr( $visitor, 0, 36 );

	$ok = $wpdb->insert(
		mankai_conv_table(),
		array(
			'contact_id'     => absint( $args['contact_id'] ?? 0 ),
			'visitor_uuid'   => $visitor,
			'identity_state' => $identity_state,
			'status'         => $status,
			'handling'       => 'human',
			'subject'        => substr( sanitize_text_field( (string) ( $args['subject'] ?? '' ) ), 0, 255 ),
			'last_seq'       => 0,
			'origin'         => substr( sanitize_key( (string) ( $args['origin'] ?? 'widget' ) ), 0, 24 ),
			'secret_version' => 1,
			'created_at'     => $now,
			'updated_at'     => $now,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
	);
	if ( ! $ok ) {
		return 0;
	}

	$id = (int) $wpdb->insert_id;
	mankai_conv_log_event( $id, 'conversation_promoted' === $identity_state ? 'conversation_promoted' : 'message_sent', array( 'created' => true ), array( 'actor_type' => 'system' ) );

	/**
	 * Fires when a conversation row is created.
	 *
	 * @param int                 $id   Conversation ID.
	 * @param array<string,mixed> $args Creation args.
	 */
	do_action( 'mankai_conversation_started', $id, $args );

	return $id;
}

/**
 * Load a conversation, excluding merged tombstones.
 *
 * @param int $id Conversation ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_get( $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return null;
	}
	$map = mankai_conv_get_many( array( $id ) );
	return isset( $map[ $id ] ) ? $map[ $id ] : null;
}

/**
 * Load conversations by id in one query. Keys are conversation ids; omitted
 * ids were missing, merged, or deleted.
 *
 * @param int[] $ids Conversation IDs.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_get_many( array $ids ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( ! $ids || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND merged_into_conversation_id = 0 AND deleted_at IS NULL',
			$ids
		),
		ARRAY_A
	);
	$by_id = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$cid = absint( $row['id'] ?? 0 );
		if ( $cid ) {
			$by_id[ $cid ] = $row;
		}
	}
	$out = array();
	foreach ( $ids as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			$out[ $id ] = $by_id[ $id ];
		}
	}
	return $out;
}

/**
 * The canonical conversation for a contact, or 0. **Read-only** — never creates.
 *
 * @param int $contact_id Contact ID.
 * @return int
 */
function mankai_conv_get_for_contact( $contact_id ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	if ( ! $contact_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_table();
	// Prefer a thread the client can still write: open, then closed
	// (client messages reopen), never an archived row when a live one exists.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE contact_id = %d AND merged_into_conversation_id = 0 AND deleted_at IS NULL
			 ORDER BY CASE status WHEN 'open' THEN 0 WHEN 'closed' THEN 1 ELSE 2 END, id ASC
			 LIMIT 1",
			$contact_id
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Follow a merged tombstone to the live conversation, or 0.
 *
 * @param int $conversation_id Conversation ID, possibly a tombstone.
 * @return int
 */
function mankai_conv_resolve_live_conversation_id( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return 0;
	}

	$seen = array();
	while ( $conversation_id && empty( $seen[ $conversation_id ] ) ) {
		$seen[ $conversation_id ] = true;
		$live                     = mankai_conv_get( $conversation_id );
		if ( is_array( $live ) ) {
			return $conversation_id;
		}
		$row = function_exists( 'mankai_conv_merge_load' ) ? mankai_conv_merge_load( $conversation_id ) : null;
		if ( ! is_array( $row ) ) {
			return 0;
		}
		$conversation_id = absint( $row['merged_into_conversation_id'] ?? 0 );
	}

	return 0;
}

/**
 * The conversation for a browser visitor uuid, or 0. **Read-only.**
 *
 * @param string $visitor_uuid Visitor uuid.
 * @return int
 */
function mankai_conv_get_for_visitor( $visitor_uuid ) {
	global $wpdb;

	$visitor_uuid = trim( (string) $visitor_uuid );
	if ( '' === $visitor_uuid || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE visitor_uuid = %s AND merged_into_conversation_id = 0 AND deleted_at IS NULL LIMIT 1",
			$visitor_uuid
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Find or create the one conversation for a contact.
 *
 * Guarded by the repo's lock idiom (`src/features/coupons/domain.php:131-157`).
 * "One conversation per contact" is an application invariant, not a unique key:
 * a duplicate must be a **reportable anomaly**, never a fatal insert, so if the
 * lock is unavailable this still returns a usable conversation and records the
 * anomaly for System Health.
 *
 * @param int                 $contact_id Contact ID.
 * @param array<string,mixed> $args       Passed to mankai_conv_create() on first call.
 * @return int Conversation ID, or 0.
 */
function mankai_conv_get_or_create_for_contact( $contact_id, array $args = array() ) {
	$contact_id = absint( $contact_id );
	if ( ! $contact_id ) {
		return 0;
	}

	$existing = mankai_conv_get_for_contact( $contact_id );
	if ( $existing ) {
		return mankai_conv_ensure_writable_contact_thread( $existing );
	}

	$lock_key = 'conv:contact:' . $contact_id;
	$locked   = mankai_conv_acquire_lock( $lock_key );

	try {
		// Re-read inside the critical section: another request may have won.
		$existing = mankai_conv_get_for_contact( $contact_id );
		if ( $existing ) {
			return mankai_conv_ensure_writable_contact_thread( $existing );
		}

		$args['contact_id']     = $contact_id;
		$args['identity_state'] = (string) ( $args['identity_state'] ?? 'verified' );
		$id                     = mankai_conv_create( $args );
	} finally {
		if ( $locked ) {
			mankai_conv_release_lock( $lock_key );
		}
	}

	if ( ! $locked && $id ) {
		// We created without holding the lock, so a duplicate is possible.
		// Surface it rather than failing the request.
		$dupes = mankai_conv_count_for_contact( $contact_id );
		if ( $dupes > 1 ) {
			mankai_conv_log_event(
				$id,
				'conversation_merged',
				array(
					'anomaly'    => 'duplicate_conversation_for_contact',
					'contact_id' => $contact_id,
					'count'      => $dupes,
				)
			);
		}
	}

	return (int) $id;
}

/**
 * Reopen an archived contact thread so staff and the client can write again.
 *
 * Guest archives stay archived: a new chat is the restart path there.
 *
 * @param int $conversation_id Conversation ID.
 * @return int
 */
function mankai_conv_ensure_writable_contact_thread( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return 0;
	}
	$row = mankai_conv_get( $conversation_id );
	if ( ! is_array( $row ) ) {
		return 0;
	}
	if ( 'archived' !== (string) ( $row['status'] ?? '' ) ) {
		return $conversation_id;
	}
	if ( function_exists( 'mankai_conv_is_guest_chat' ) && mankai_conv_is_guest_chat( $row ) ) {
		return $conversation_id;
	}
	if ( function_exists( 'mankai_conv_set_status' ) ) {
		mankai_conv_set_status( $conversation_id, 'open' );
	}
	return $conversation_id;
}

/**
 * How many live conversations a contact has. Used to detect the duplicate anomaly.
 *
 * @param int $contact_id Contact ID.
 * @return int
 */
function mankai_conv_count_for_contact( $contact_id ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	if ( ! $contact_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE contact_id = %d AND merged_into_conversation_id = 0 AND deleted_at IS NULL",
			$contact_id
		)
	);
}

/**
 * Critical-section lock, mirroring src/features/coupons/domain.php:131-157.
 *
 * @param string $key Discriminator.
 * @return bool
 */
function mankai_conv_acquire_lock( $key ) {
	$lock_id = md5( (string) $key );
	$use_oc  = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' );
	$retries = 5;
	while ( $retries-- > 0 ) {
		if ( $use_oc ) {
			if ( wp_cache_add( $lock_id, 1, 'mankai_conv_lock', 10 ) ) {
				return true;
			}
		} elseif ( add_option( 'mankai_conv_lock_' . $lock_id, microtime( true ), '', false ) ) {
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Release a lock taken with mankai_conv_acquire_lock().
 *
 * @param string $key Same discriminator.
 * @return void
 */
function mankai_conv_release_lock( $key ) {
	$lock_id = md5( (string) $key );
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $lock_id, 'mankai_conv_lock' );
	} else {
		delete_option( 'mankai_conv_lock_' . $lock_id );
	}
}

/**
 * Append a message.
 *
 * Allocates `seq`, inserts, advances the conversation's activity columns, reopens
 * a closed conversation on a client message, marks the author's own read cursor,
 * clears any composing flag, logs, and fires the hook.
 *
 * Client-authored bodies are stored in `body_text` **only**; `body_html` stays
 * NULL for `author_type='client'` (SEC-5). `wp_kses_post()` is never applied to
 * client input.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            kind, author_type, author_user_id,
 *                                             author_participant_id, author_label,
 *                                             body_text, body_html, event_type,
 *                                             event_ref_id, action_card_id,
 *                                             client_msg_uuid, ctx_* fields.
 * @return int Message ID, or 0.
 */
function mankai_conv_post_message( $conversation_id, array $args = array() ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( null === $conversation ) {
		return 0;
	}

	$kind = (string) ( $args['kind'] ?? 'message' );
	if ( ! in_array( $kind, array( 'message', 'note', 'action_card', 'nudge', 'event' ), true ) ) {
		$kind = 'message';
	}
	$author_type = (string) ( $args['author_type'] ?? 'client' );
	if ( ! in_array( $author_type, array( 'staff', 'client', 'system', 'automation', 'assistant' ), true ) ) {
		$author_type = 'client';
	}

	/*
	 * Lifecycle guard. Closed and archived threads are read-only, and this is
	 * the one place that makes it true: hiding the reply box alone still let a
	 * write through, which queued an email to someone who could not answer it.
	 * Event rows (payment recorded, card completed) are bookkeeping that never
	 * notifies, so they still land. A client message into a CLOSED thread is the
	 * single exception: a lead or client can always restart their own thread.
	 */
	$current_status = (string) ( $conversation['status'] ?? 'open' );
	if ( 'event' !== $kind ) {
		if ( 'archived' === $current_status ) {
			return 0;
		}
		if ( 'closed' === $current_status && 'client' !== $author_type ) {
			return 0;
		}
	}

	// UNIQUE (conversation_id, client_msg_uuid) with DEFAULT '' allows only ONE
	// empty-uuid row per conversation, so every insert needs its own uuid.
	$uuid = trim( (string) ( $args['client_msg_uuid'] ?? '' ) );
	if ( '' === $uuid ) {
		$uuid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : sprintf( '%s-%s', uniqid( '', true ), wp_rand( 1000, 9999 ) );
	}

	$body_text = isset( $args['body_text'] ) ? (string) $args['body_text'] : null;
	if ( is_string( $body_text ) && function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body_text = mankai_portal_replace_em_dashes( $body_text );
	}
	// SEC-5: client input is plain text, always. Tags are stripped at write so
	// they cannot be stored even if a caller skipped REST sanitization.
	if ( 'client' === $author_type && is_string( $body_text ) ) {
		$body_text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $body_text );
		$body_text = wp_strip_all_tags( $body_text );
		$body_text = trim( $body_text );
	}
	$body_html = ( 'client' === $author_type ) ? null : ( isset( $args['body_html'] ) ? (string) $args['body_html'] : null );

	$seq = mankai_conv_allocate_seq( $conversation_id );
	if ( ! $seq ) {
		return 0;
	}

	$attachments = array();
	if ( ! empty( $args['attachments'] ) && is_array( $args['attachments'] ) && function_exists( 'mankai_conv_attachment_rows_from_ids' ) ) {
		$ids = array();
		foreach ( $args['attachments'] as $item ) {
			$ids[] = is_array( $item ) ? absint( $item['id'] ?? 0 ) : absint( $item );
		}
		$resolved = mankai_conv_attachment_rows_from_ids( $conversation_id, $ids );
		if ( empty( $resolved['ok'] ) ) {
			return 0;
		}
		$attachments = $resolved['items'];
	} elseif ( ! empty( $args['ctx_extra'] ) && is_array( $args['ctx_extra'] ) && function_exists( 'mankai_conv_attachment_normalize_record' ) ) {
		foreach ( (array) ( $args['ctx_extra']['attachments'] ?? array() ) as $item ) {
			$norm = mankai_conv_attachment_normalize_record( $item );
			if ( $norm ) {
				$attachments[] = $norm;
			}
		}
	}
	$ctx_extra = null;
	if ( $attachments ) {
		$ctx_extra = wp_json_encode( array( 'attachments' => $attachments ) );
	}

	$now = gmdate( 'Y-m-d H:i:s' );
	$ok  = $wpdb->insert(
		mankai_conv_messages_table(),
		array(
			'conversation_id'       => $conversation_id,
			'seq'                   => $seq,
			'kind'                  => $kind,
			'author_type'           => $author_type,
			'author_user_id'        => absint( $args['author_user_id'] ?? 0 ),
			'author_participant_id' => absint( $args['author_participant_id'] ?? 0 ),
			'author_label'          => substr( sanitize_text_field( (string) ( $args['author_label'] ?? '' ) ), 0, 64 ),
			'body_text'             => $body_text,
			'body_html'             => $body_html,
			'event_type'            => substr( sanitize_key( (string) ( $args['event_type'] ?? '' ) ), 0, 48 ),
			'event_ref_id'          => absint( $args['event_ref_id'] ?? 0 ),
			'action_card_id'        => absint( $args['action_card_id'] ?? 0 ),
			'client_msg_uuid'       => substr( $uuid, 0, 36 ),
			'attachment_count'      => count( $attachments ),
			'ctx_extra'             => $ctx_extra,
			'ctx_surface'           => substr( sanitize_key( (string) ( $args['ctx_surface'] ?? '' ) ), 0, 32 ),
			'ctx_object_type'       => substr( sanitize_key( (string) ( $args['ctx_object_type'] ?? '' ) ), 0, 32 ),
			'ctx_object_id'         => absint( $args['ctx_object_id'] ?? 0 ),
			'ctx_project_id'        => absint( $args['ctx_project_id'] ?? 0 ),
			'ctx_session_id'        => absint( $args['ctx_session_id'] ?? 0 ),
			'ctx_route'             => substr( sanitize_key( (string) ( $args['ctx_route'] ?? '' ) ), 0, 64 ),
			'ctx_path'              => function_exists( 'mankai_conv_context_sanitize_path' )
				? mankai_conv_context_sanitize_path( (string) ( $args['ctx_path'] ?? '' ) )
				: substr( (string) ( $args['ctx_path'] ?? '' ), 0, 255 ),
			'ctx_title'             => substr( sanitize_text_field( (string) ( $args['ctx_title'] ?? '' ) ), 0, 255 ),
			'ctx_referrer_host'     => substr( (string) ( $args['ctx_referrer_host'] ?? '' ), 0, 191 ),
			'ctx_entry'             => substr( sanitize_key( (string) ( $args['ctx_entry'] ?? '' ) ), 0, 16 ),
			'ctx_auth'              => substr( sanitize_key( (string) ( $args['ctx_auth'] ?? '' ) ), 0, 16 ),
			'ctx_visitor_uuid'      => substr( (string) ( $args['ctx_visitor_uuid'] ?? '' ), 0, 36 ),
			'ip_hash'               => mankai_conv_hash_ip( $args['ip'] ?? null ),
			'ua_hash'               => isset( $_SERVER['HTTP_USER_AGENT'] ) ? hash( 'sha256', sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '',
			'created_at'            => $now,
		),
		array( '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);
	if ( ! $ok ) {
		return 0;
	}
	$message_id = (int) $wpdb->insert_id;

	// Advance the conversation's activity columns.
	$update = array(
		'last_message_at' => $now,
		'updated_at'      => $now,
		'composing_by'    => 0,
		'composing_at'    => null,
	);
	$format = array( '%s', '%s', '%d', '%s' );
	if ( 'client' === $author_type ) {
		$update['last_client_at'] = $now;
		$format[]                 = '%s';
		// A client reply reopens a closed conversation — they are still talking.
		// Archived threads never reach here: the lifecycle guard refused them.
		if ( 'closed' === (string) $conversation['status'] ) {
			$update['status']   = 'open';
			$format[]           = '%s';
			$update['ended_at'] = null;
			$format[]           = '%s';
		}
	} elseif ( 'staff' === $author_type ) {
		$update['last_staff_at'] = $now;
		$format[]                = '%s';
	}
	$wpdb->update( mankai_conv_table(), $update, array( 'id' => $conversation_id ), $format, array( '%d' ) );

	// The author has, by definition, read their own message.
	$participant_id = absint( $args['author_participant_id'] ?? 0 );
	if ( $participant_id && function_exists( 'mankai_conv_mark_read' ) ) {
		mankai_conv_mark_read( $participant_id, $seq );
	}

	mankai_conv_log_event(
		$conversation_id,
		'message_sent',
		array(
			'seq'         => $seq,
			'kind'        => $kind,
			'author_type' => $author_type,
		),
		array(
			'actor_type' => $author_type,
			'actor_id'   => absint( $args['author_user_id'] ?? 0 ),
		)
	);

	/**
	 * Fires after a message is appended.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $message_id      Message ID.
	 * @param int $seq             Allocated sequence number.
	 */
	do_action( 'mankai_conversation_message_received', $conversation_id, $message_id, $seq );

	return $message_id;
}

/**
 * Read messages with a cursor.
 *
 * **Audience is explicit and defaults to the restrictive case.** Internal notes
 * (`kind='note'`) are staff-only and are never returned to a client audience —
 * getting this wrong leaks private staff commentary to the client.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            audience ('client'|'staff'), after_seq, limit.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_get_messages( $conversation_id, array $args = array() ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return array();
	}

	$audience  = ( isset( $args['audience'] ) && 'staff' === $args['audience'] ) ? 'staff' : 'client';
	$after_seq = absint( $args['after_seq'] ?? 0 );
	$limit     = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
	$table     = mankai_conv_messages_table();

	$where  = 'conversation_id = %d AND seq > %d AND deleted_at IS NULL';
	$params = array( $conversation_id, $after_seq );

	if ( 'staff' !== $audience ) {
		$where .= " AND kind <> 'note'";
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE {$where} ORDER BY seq ASC LIMIT %d",
			array_merge( $params, array( $limit ) )
		),
		ARRAY_A
	);

	if ( ! is_array( $rows ) || ! $rows ) {
		return array();
	}

	if ( function_exists( 'mankai_conv_card_prime' ) ) {
		$card_ids = array();
		foreach ( $rows as $row ) {
			$card_id = absint( is_array( $row ) ? ( $row['action_card_id'] ?? 0 ) : 0 );
			if ( $card_id ) {
				$card_ids[] = $card_id;
			}
		}
		if ( $card_ids ) {
			mankai_conv_card_prime( $card_ids );
		}
	}

	return $rows;
}

/**
 * Change a conversation's status.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $status          One of mankai_conv_statuses().
 * @param int    $actor_id        Staff user making the change.
 * @return bool
 */
function mankai_conv_set_status( $conversation_id, $status, $actor_id = 0 ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$status          = (string) $status;
	if ( ! $conversation_id || ! in_array( $status, mankai_conv_statuses(), true ) || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$before = mankai_conv_get( $conversation_id );
	if ( null === $before ) {
		return false;
	}

	$updated = $wpdb->update(
		mankai_conv_table(),
		array(
			'status'     => $status,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $conversation_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		return false;
	}

	mankai_conv_log_event(
		$conversation_id,
		'message_sent',
		array(
			'status_from' => $before['status'],
			'status_to'   => $status,
		),
		array(
			'actor_type' => 'staff',
			'actor_id'   => $actor_id,
		)
	);

	/**
	 * Fires when a conversation's status changes.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $status          New status.
	 * @param string $previous        Previous status.
	 */
	do_action( 'mankai_conversation_status_changed', $conversation_id, $status, (string) $before['status'] );

	return true;
}

/**
 * Total unread messages for staff across open conversations.
 *
 * Counts messages newer than each staff participant's read cursor. Client-authored
 * rows only — staff do not have unread counts for their own replies.
 *
 * @param int $staff_user_id Optional staff user; 0 means "any staff participant".
 * @return int
 */
function mankai_conv_unread_count( $staff_user_id = 0 ) {
	global $wpdb;

	if ( ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$msgs  = mankai_conv_messages_table();
	$parts = mankai_conv_participants_table();
	$convs = mankai_conv_table();

	$sql = "SELECT COUNT(*) FROM {$msgs} m
			INNER JOIN {$convs} c ON c.id = m.conversation_id
				AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			INNER JOIN {$parts} p ON p.conversation_id = m.conversation_id
				AND p.party_type = 'staff' AND p.revoked_at IS NULL
			WHERE m.author_type = 'client' AND m.deleted_at IS NULL AND m.seq > p.last_read_seq";

	if ( $staff_user_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql above is fixed text plus the three table helpers; the user id is a %d placeholder.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql . ' AND p.user_id = %d', absint( $staff_user_id ) ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- no values: $sql above is fixed text plus the three table helpers.
	return (int) $wpdb->get_var( $sql );
}

/**
 * Recent conversations for a contact, newest activity first.
 *
 * @param int $contact_id Contact ID.
 * @param int $limit      Max rows (capped at 20).
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_recent_for_contact( $contact_id, $limit = 5 ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	if ( ! $contact_id || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$limit = max( 1, min( 20, absint( $limit ) ) );
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table}
			 WHERE contact_id = %d AND merged_into_conversation_id = 0 AND deleted_at IS NULL
			 ORDER BY last_message_at DESC, id DESC LIMIT %d",
			$contact_id,
			$limit
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Collapse a message body to a one-line preview.
 *
 * @param string $body   Raw body.
 * @param int    $length Max characters.
 * @return string
 */
function mankai_conv_format_preview_text( $body, $length = 120 ) {
	$body = (string) $body;
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body = mankai_portal_replace_em_dashes( $body );
	}
	$body   = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) );
	$length = max( 20, absint( $length ) );
	if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strlen' ) ) {
		return mb_strlen( $body ) > $length ? mb_substr( $body, 0, $length - 1 ) . '…' : $body;
	}
	return strlen( $body ) > $length ? substr( $body, 0, $length - 1 ) . '…' : $body;
}

/**
 * Newest visible preview for many conversations, one grouped query.
 *
 * @param int[]  $ids      Conversation IDs.
 * @param string $audience 'client' (default) or 'staff'.
 * @param int    $length   Max characters.
 * @return array<int, string>
 */
function mankai_conv_last_previews( array $ids, $audience = 'client', $length = 120 ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = '';
	}
	if ( ! $ids || ! mankai_conv_schema_ready() ) {
		return $out;
	}

	$table    = mankai_conv_messages_table();
	$kind_sql = ( 'staff' === $audience ) ? " AND author_type <> 'assistant'" : " AND kind <> 'note'"; // Staff read the visitor's words in the list, not the assistant's automatic reply.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.conversation_id, m.body_text, m.kind, m.event_type, m.ctx_surface, m.author_type
			 FROM {$table} m
			 INNER JOIN (
				SELECT conversation_id, MAX(seq) AS max_seq
				FROM {$table}
				WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND deleted_at IS NULL{$kind_sql}
				GROUP BY conversation_id
			 ) latest ON latest.conversation_id = m.conversation_id AND latest.max_seq = m.seq
			 WHERE m.deleted_at IS NULL",
			$ids
		),
		ARRAY_A
	);

	foreach ( (array) $rows as $row ) {
		$cid = absint( $row['conversation_id'] ?? 0 );
		if ( ! $cid ) {
			continue;
		}
		$out[ $cid ] = mankai_conv_format_preview_text( function_exists( 'mankai_conv_stored_message_text' ) ? mankai_conv_stored_message_text( $row ) : (string) ( $row['body_text'] ?? '' ), $length ); // A task's finish and an inquiry's labels in the reader's language.
	}
	return $out;
}

/**
 * Transient key for a staff member's unread total.
 *
 * @param int $staff_user_id Staff user ID (0 = any-staff aggregate).
 * @return string
 */
function mankai_conv_unread_transient_key( $staff_user_id ) {
	return 'mankai_conv_unread_' . absint( $staff_user_id );
}

/**
 * Staff unread total, cached 60 seconds per user.
 *
 * The old inbox counted with three uncached WP_Query calls per page load.
 * Callers that paint a badge must use this, not {@see mankai_conv_unread_count()}
 * directly.
 *
 * @param int $staff_user_id Staff user ID. 0 uses the current user when available.
 * @return int
 */
function mankai_conv_unread_count_cached( $staff_user_id = 0 ) {
	$staff_user_id = absint( $staff_user_id );
	if ( ! $staff_user_id && function_exists( 'get_current_user_id' ) ) {
		$staff_user_id = absint( get_current_user_id() );
	}

	$key = mankai_conv_unread_transient_key( $staff_user_id );
	$hit = get_transient( $key );
	if ( false !== $hit && is_numeric( $hit ) ) {
		return absint( $hit );
	}

	$count = mankai_conv_unread_count( $staff_user_id );
	set_transient( $key, $count, 60 );
	return $count;
}

/**
 * Drop one staff unread transient.
 *
 * @param int $staff_user_id Staff user ID.
 * @return void
 */
function mankai_conv_unread_count_bust( $staff_user_id = 0 ) {
	delete_transient( mankai_conv_unread_transient_key( absint( $staff_user_id ) ) );
}

/**
 * Drop unread transients for every staff participant on a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_unread_count_bust_conversation( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	mankai_conv_unread_count_bust( 0 );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return;
	}
	foreach ( mankai_conv_get_participants( $conversation_id, 'staff' ) as $row ) {
		$uid = absint( $row['user_id'] ?? 0 );
		if ( $uid ) {
			mankai_conv_unread_count_bust( $uid );
		}
	}
}

/**
 * Bust unread caches after a message is appended.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_unread_count_on_message_received( $conversation_id ) {
	mankai_conv_unread_count_bust_conversation( $conversation_id );
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conversation_message_received', 'mankai_conv_unread_count_on_message_received', 5, 1 );
}

/**
 * Detach conversation messages from a deleted project or session.
 *
 * Never deletes a message. Clears only `ctx_project_id` or `ctx_session_id` so
 * the row no longer points at a dead entity.
 *
 * @param string $type      'project' or 'session'.
 * @param int    $entity_id Deleted post ID.
 * @return int Rows updated.
 */
function mankai_conv_orphan_context_for_deleted_entity( $type, $entity_id ) {
	global $wpdb;

	$entity_id = absint( $entity_id );
	$type      = sanitize_key( (string) $type );
	if ( ! $entity_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	if ( 'project' === $type ) {
		$column = 'ctx_project_id';
	} elseif ( 'session' === $type ) {
		$column = 'ctx_session_id';
	} else {
		return 0;
	}

	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET {$column} = NULL WHERE {$column} = %d",
			$entity_id
		)
	);

	return false === $updated ? 0 : (int) $updated;
}

/**
 * Recent conversations scoped to a CRM entity.
 *
 * `$type` is `session`, `contact`, or `user`. A session first looks for
 * messages tagged with `ctx_session_id`, then falls back to the session's
 * client contact so a panel still has something to show when context columns
 * were never written.
 *
 * @param string $type      session|contact|user.
 * @param int    $entity_id Session ID, contact ID, or WP user ID.
 * @param int    $limit     Max rows (1–20).
 * @return list<array<string,mixed>> Conversation rows plus preview, url, last_ts.
 */
function mankai_conv_recent_for_context( $type, $entity_id, $limit = 5 ) {
	$type      = sanitize_key( (string) $type );
	$entity_id = absint( $entity_id );
	$limit     = max( 1, min( 20, absint( $limit ) ) );
	if ( $entity_id < 1 || ! mankai_conv_schema_ready() ) {
		return array();
	}

	if ( 'contact' === $type ) {
		return mankai_conv_decorate_recent_rows( mankai_conv_recent_for_contact( $entity_id, $limit ) );
	}

	if ( 'user' === $type ) {
		if ( ! function_exists( 'mankai_contact_for_wp_user' ) ) {
			return array();
		}
		$contact_id = (int) mankai_contact_for_wp_user( $entity_id );
		return $contact_id > 0 ? mankai_conv_recent_for_context( 'contact', $contact_id, $limit ) : array();
	}

	if ( 'session' !== $type ) {
		return array();
	}

	$rows = mankai_conv_rows_for_message_context( 'ctx_session_id', $entity_id, $limit );
	if ( $rows ) {
		return mankai_conv_decorate_recent_rows( $rows );
	}

	$client_user_id = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) ) : 0;
	if ( $client_user_id > 0 ) {
		return mankai_conv_recent_for_context( 'user', $client_user_id, $limit );
	}
	return array();
}

/**
 * Conversations that have at least one message tagged with a session.
 *
 * @param string $col       ctx_session_id.
 * @param int    $entity_id Session post ID.
 * @param int    $limit     Max rows.
 * @return list<array<string,mixed>>
 */
function mankai_conv_rows_for_message_context( $col, $entity_id, $limit ) {
	global $wpdb;

	if ( 'ctx_session_id' !== $col || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$entity_id = absint( $entity_id );
	$limit     = max( 1, min( 20, absint( $limit ) ) );
	if ( $entity_id < 1 ) {
		return array();
	}

	$msgs  = mankai_conv_messages_table();
	$convs = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.*
			 FROM {$convs} c
			 INNER JOIN (
			 	SELECT DISTINCT conversation_id
			 	FROM {$msgs}
			 	WHERE {$col} = %d AND deleted_at IS NULL
			 ) scoped ON scoped.conversation_id = c.id
			 WHERE c.deleted_at IS NULL AND c.merged_into_conversation_id = 0
			 ORDER BY c.last_message_at DESC, c.id DESC
			 LIMIT %d",
			$entity_id,
			$limit
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Attach staff preview + deep-link fields used by the legacy message panels.
 *
 * @param list<array<string,mixed>|object> $rows Raw conversation rows.
 * @return list<array<string,mixed>>
 */
function mankai_conv_decorate_recent_rows( $rows ) {
	$normalized = array();
	$ids        = array();
	foreach ( (array) $rows as $row ) {
		if ( is_object( $row ) ) {
			$row = (array) $row;
		}
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = absint( $row['id'] ?? 0 );
		if ( $id < 1 ) {
			continue;
		}
		$normalized[] = $row;
		$ids[]        = $id;
	}

	$previews = $ids ? mankai_conv_last_previews( $ids, 'staff', 140 ) : array();
	$out      = array();
	foreach ( $normalized as $row ) {
		$id                = absint( $row['id'] ?? 0 );
		$ts                = (string) ( $row['last_message_at'] ?? '' );
		$row['id']         = $id;
		$row['contact_id'] = absint( $row['contact_id'] ?? 0 );
		$row['status']     = sanitize_key( (string) ( $row['status'] ?? '' ) );
		$row['subject']    = (string) ( $row['subject'] ?? '' );
		$row['preview']    = isset( $previews[ $id ] ) ? $previews[ $id ] : '';
		$row['url']        = function_exists( 'mankai_conv_staff_thread_url' )
			? (string) mankai_conv_staff_thread_url( $id )
			: ( function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'conversations/' . $id ) : '' );
		$row['last_ts']    = $ts;
		$out[]             = $row;
	}
	return $out;
}

require_once __DIR__ . '/inbound.php';
require_once __DIR__ . '/cards.php';
