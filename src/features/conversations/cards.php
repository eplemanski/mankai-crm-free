<?php
/**
 * Action cards: create, state machine, reminders, expire.
 *
 * A card is a row in `mankai_conversation_action_cards` plus one `kind='action_card'`
 * anchor message. Every reminder (staff or automatic) posts the whole card again
 * via `mankai_conv_card_repost()`, never a second card; older `kind='nudge'` rows
 * render as the card too (card-markup.php). Markup lives in card-markup.php.
 * State only moves along the graph in `mankai_conv_card_transitions()`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table
// names are prefix helpers; values go through $wpdb->prepare().
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- mankai_conv_ is the conversations prefix.

/**
 * Card types from DATA_MODEL.md / Correction 4.
 *
 * @return string[]
 */
function mankai_conv_card_action_types() {
	return array(
		'sign_contract',
		'pay_retainer',
		'pay_invoice',
		'pay_balance',
		'approve_quote',
		'complete_questionnaire',
		'choose_date',
		'finish_booking',
		'select_photos',
		'custom',
	);
}

/**
 * States that still wait on the recipient.
 *
 * @return string[]
 */
function mankai_conv_card_open_states() {
	return array( 'pending', 'viewed', 'in_progress' );
}

/**
 * Allowed from → to edges. Anything else is refused.
 *
 * Terminal states have no outbound edges. Optional intermediates (viewed,
 * in_progress) may be skipped — finishing work from `pending` is not a jump.
 * A jump is leaving the graph: backwards, sideways, or into an unknown name.
 *
 * @return array<string, string[]>
 */
function mankai_conv_card_transitions() {
	$open_to_end = array( 'completed', 'expired', 'cancelled', 'superseded' );
	return array(
		'pending'     => array_merge( array( 'viewed', 'in_progress' ), $open_to_end ),
		'viewed'      => array_merge( array( 'in_progress' ), $open_to_end ),
		'in_progress' => $open_to_end,
		'completed'   => array(),
		'expired'     => array(),
		'cancelled'   => array(),
		'superseded'  => array(),
	);
}

/**
 * Request-scoped card rows, keyed by id.
 *
 * @return array<int, array<string,mixed>|null>
 */
function &mankai_conv_card_request_cache() {
	static $cache = array();
	return $cache;
}

/**
 * Drop a card from the request cache after a write.
 *
 * @param int $card_id Card ID.
 * @return void
 */
function mankai_conv_card_forget( $card_id ) {
	$cache = &mankai_conv_card_request_cache();
	unset( $cache[ absint( $card_id ) ] );
}

/**
 * Load many cards in one query so thread render is not N+1.
 *
 * @param int[] $card_ids Card IDs.
 * @return void
 */
function mankai_conv_card_prime( array $card_ids ) {
	global $wpdb;

	$card_ids = array_values( array_unique( array_filter( array_map( 'absint', $card_ids ) ) ) );
	if ( ! $card_ids || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return;
	}

	$cache   = &mankai_conv_card_request_cache();
	$missing = array();
	foreach ( $card_ids as $card_id ) {
		if ( ! array_key_exists( $card_id, $cache ) ) {
			$missing[] = $card_id;
		}
	}
	if ( ! $missing ) {
		return;
	}

	$table = mankai_conv_cards_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows  = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ')', $missing ),
		ARRAY_A
	);
	$found = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = absint( $row['id'] ?? 0 );
		if ( $id ) {
			$cache[ $id ] = $row;
			$found[ $id ] = true;
		}
	}
	foreach ( $missing as $card_id ) {
		if ( empty( $found[ $card_id ] ) ) {
			$cache[ $card_id ] = null;
		}
	}
}

/**
 * Load one card.
 *
 * @param int $card_id Card ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_card_get( $card_id ) {
	global $wpdb;

	$card_id = absint( $card_id );
	if ( ! $card_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}

	$cache = &mankai_conv_card_request_cache();
	if ( array_key_exists( $card_id, $cache ) ) {
		return $cache[ $card_id ];
	}

	$table = mankai_conv_cards_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row               = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $card_id ),
		ARRAY_A
	);
	$cache[ $card_id ] = is_array( $row ) ? $row : null;
	return $cache[ $card_id ];
}

/**
 * Create a card and its anchor message, or nudge the open duplicate.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            action_type, title, body, object_*,
 *                                             project_id, session_id, contact_id,
 *                                             cta_*, auth_required, notify, due_at,
 *                                             expires_at, created_by_*, meta.
 * @return int Card ID, or 0.
 */
function mankai_conv_card_create( $conversation_id, array $args = array() ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( null === $conversation ) {
		return 0;
	}

	$action_type = sanitize_key( (string) ( $args['action_type'] ?? '' ) );
	if ( ! in_array( $action_type, mankai_conv_card_action_types(), true ) ) {
		return 0;
	}

	$object_type = sanitize_key( (string) ( $args['object_type'] ?? '' ) );
	$object_id   = absint( $args['object_id'] ?? 0 );
	$existing    = ( 'custom' === $action_type )
		? 0
		: mankai_conv_card_find_open( $conversation_id, $action_type, $object_type, $object_id );
	if ( $existing ) {
		// Asked again for an open task: post the whole card again as a reminder.
		mankai_conv_card_repost( $existing, absint( $args['created_by_id'] ?? 0 ), (string) ( $args['created_by_type'] ?? 'staff' ) );
		return $existing;
	}

	$created_by_type = mankai_conv_card_actor_type( (string) ( $args['created_by_type'] ?? 'staff' ) );
	$auth            = sanitize_key( (string) ( $args['auth_required'] ?? 'wp_login' ) );
	if ( ! in_array( $auth, array( 'none', 'token', 'wp_login' ), true ) ) {
		$auth = 'wp_login';
	}

	$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
	if ( '' === $title && function_exists( 'mankai_conv_card_cta_label' ) ) {
		$title = sanitize_text_field( (string) mankai_conv_card_cta_label( array( 'action_type' => $action_type ) ) );
	}
	if ( '' === $title ) {
		$title = ucwords( str_replace( '_', ' ', $action_type ) );
	}

	$cta_url = '';
	if ( 'custom' === $action_type ) {
		$cta_url = mankai_conv_card_sanitize_cta_url( (string) ( $args['cta_url'] ?? '' ) );
	}

	$now  = gmdate( 'Y-m-d H:i:s' );
	$meta = $args['meta'] ?? null;
	if ( is_array( $meta ) ) {
		$meta = wp_json_encode( $meta );
	} elseif ( null !== $meta ) {
		$meta = (string) $meta;
	}

	$ok = $wpdb->insert(
		mankai_conv_cards_table(),
		array(
			'conversation_id'   => $conversation_id,
			'message_id'        => 0,
			'contact_id'        => absint( $args['contact_id'] ?? ( $conversation['contact_id'] ?? 0 ) ),
			'action_type'       => $action_type,
			'object_type'       => $object_type,
			'object_id'         => $object_id,
			'project_id'        => absint( $args['project_id'] ?? 0 ),
			'session_id'        => absint( $args['session_id'] ?? 0 ),
			'title'             => substr( $title, 0, 255 ),
			'body'              => isset( $args['body'] ) ? (string) $args['body'] : null,
			'cta_label'         => substr( sanitize_text_field( (string) ( $args['cta_label'] ?? '' ) ), 0, 64 ),
			'cta_url_builder'   => substr( sanitize_key( (string) ( $args['cta_url_builder'] ?? '' ) ), 0, 64 ),
			'cta_url'           => substr( $cta_url, 0, 512 ),
			'auth_required'     => $auth,
			'state'             => 'pending',
			'created_by_type'   => $created_by_type,
			'created_by_id'     => absint( $args['created_by_id'] ?? 0 ),
			'notify'            => empty( $args['notify'] ) && array_key_exists( 'notify', $args ) ? 0 : 1,
			'due_at'            => mankai_conv_card_datetime( $args['due_at'] ?? null ),
			'expires_at'        => mankai_conv_card_datetime( $args['expires_at'] ?? null ),
			'created_at'        => $now,
			'completion_source' => '',
			'nudge_count'       => 0,
			'meta'              => $meta,
		)
	);
	if ( ! $ok ) {
		return 0;
	}
	$card_id = (int) $wpdb->insert_id;
	if ( ! $card_id ) {
		return 0;
	}
	mankai_conv_card_forget( $card_id );

	$message_id = function_exists( 'mankai_conv_post_message' )
		? mankai_conv_post_message(
			$conversation_id,
			array(
				'kind'            => 'action_card',
				'author_type'     => mankai_conv_card_author_type( $created_by_type ),
				'author_user_id'  => absint( $args['created_by_id'] ?? 0 ),
				'action_card_id'  => $card_id,
				'body_text'       => $title,
				'ctx_object_type' => $object_type,
				'ctx_object_id'   => $object_id,
				'ctx_project_id'  => absint( $args['project_id'] ?? 0 ),
				'ctx_session_id'  => absint( $args['session_id'] ?? 0 ),
				'ctx_entry'       => 'staff' === $created_by_type ? 'staff' : 'workflow',
				'ctx_auth'        => 'staff',
			)
		)
		: 0;

	if ( ! $message_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', mankai_conv_cards_table(), $card_id ) );
		mankai_conv_card_forget( $card_id );
		return 0;
	}

	$wpdb->update(
		mankai_conv_cards_table(),
		array( 'message_id' => $message_id ),
		array( 'id' => $card_id ),
		array( '%d' ),
		array( '%d' )
	);
	mankai_conv_card_forget( $card_id );

	mankai_conv_card_bump_version( $conversation_id, $now );
	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'card_created',
			array(
				'card_id'     => $card_id,
				'action_type' => $action_type,
			),
			array(
				'actor_type' => $created_by_type,
				'actor_id'   => absint( $args['created_by_id'] ?? 0 ),
			)
		);
	}

	$notify = empty( $args['notify'] ) && array_key_exists( 'notify', $args ) ? 0 : 1;
	if ( $notify ) {
		mankai_conv_card_queue_notify( $conversation_id, $card_id, 'card' );
	}
	mankai_conv_card_announce_post( $card_id, $message_id, false, $created_by_type );

	return $card_id;
}

/**
 * Move a card one legal edge. Refuses anything else and writes nothing.
 *
 * @param int                 $card_id Card ID.
 * @param string              $to      Target state.
 * @param array<string,mixed> $args    completion_source, actor_type, actor_id.
 * @return bool
 */
function mankai_conv_card_transition( $card_id, $to, array $args = array() ) {
	global $wpdb;

	$card = mankai_conv_card_get( $card_id );
	if ( null === $card ) {
		return false;
	}

	$from = sanitize_key( (string) ( $card['state'] ?? '' ) );
	$to   = sanitize_key( $to );
	$map  = mankai_conv_card_transitions();
	if ( ! isset( $map[ $from ] ) || ! in_array( $to, $map[ $from ], true ) ) {
		return false;
	}

	$now    = gmdate( 'Y-m-d H:i:s' );
	$update = array( 'state' => $to );
	if ( 'viewed' === $to && empty( $card['viewed_at'] ) ) {
		$update['viewed_at'] = $now;
	}
	if ( 'completed' === $to ) {
		$update['completed_at']      = $now;
		$update['completion_source'] = substr( sanitize_key( (string) ( $args['completion_source'] ?? '' ) ), 0, 48 );
	}
	if ( 'cancelled' === $to ) {
		$update['cancelled_at']      = $now;
		$update['completion_source'] = substr( sanitize_key( (string) ( $args['completion_source'] ?? '' ) ), 0, 48 );
	}

	$ok = $wpdb->update(
		mankai_conv_cards_table(),
		$update,
		array(
			'id'    => (int) $card['id'],
			'state' => $from,
		)
	);
	if ( ! $ok ) {
		return false;
	}
	mankai_conv_card_forget( (int) $card['id'] );

	$conversation_id = absint( $card['conversation_id'] ?? 0 );
	mankai_conv_card_bump_version( $conversation_id, $now );

	$event = 'card_completed';
	if ( 'expired' === $to ) {
		$event = 'card_expired';
	} elseif ( 'cancelled' === $to ) {
		$event = 'card_cancelled';
	} elseif ( 'completed' !== $to ) {
		$event = 'card_reconciled';
	}
	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			$event,
			array(
				'card_id' => (int) $card['id'],
				'from'    => $from,
				'to'      => $to,
			),
			array(
				'actor_type' => sanitize_key( (string) ( $args['actor_type'] ?? 'system' ) ),
				'actor_id'   => absint( $args['actor_id'] ?? 0 ),
			)
		);
	}

	if ( in_array( $to, array( 'completed', 'cancelled' ), true ) && function_exists( 'do_action' ) ) {
		$card_row = mankai_conv_card_get( (int) $card['id'] );
		if ( ! is_array( $card_row ) ) {
			$card_row = array_merge( $card, $update );
		}
		$source = sanitize_key( (string) ( $args['completion_source'] ?? '' ) );
		if ( 'completed' === $to ) {
			do_action( 'mankai_conv_card_completed', $card_row, $source );
		} else {
			do_action( 'mankai_conv_card_cancelled', $card_row, $source );
		}
	}

	return true;
}

/**
 * Post the whole card again for an open task: every reminder, staff or automatic.
 * The client sees the full card (title, details, button) again, never a bare line.
 *
 * @param int                  $card_id    Card ID.
 * @param int                  $actor_id   Staff user ID.
 * @param string               $actor_type staff|workflow|system|assistant.
 * @param array<string, mixed> $opts       notify, skip_interval.
 * @return array{ok:bool,card_id:int,message_id:int,state:string,reason:string}
 */
function mankai_conv_card_repost( $card_id, $actor_id, $actor_type, $opts = array() ) {
	$empty         = array(
		'ok'         => false,
		'card_id'    => absint( $card_id ),
		'message_id' => 0,
		'state'      => '',
		'reason'     => 'missing',
	);
	$opts          = is_array( $opts ) ? $opts : array();
	$notify        = ! array_key_exists( 'notify', $opts ) || ! empty( $opts['notify'] );
	$skip_interval = ! empty( $opts['skip_interval'] );

	$card = mankai_conv_card_get( $card_id );
	if ( null === $card ) {
		return $empty;
	}
	$empty['state'] = (string) ( $card['state'] ?? '' );
	if ( ! in_array( $empty['state'], mankai_conv_card_open_states(), true ) ) {
		$empty['reason'] = 'terminal';
		return $empty;
	}

	if ( ! $skip_interval ) {
		$wait = function_exists( 'mankai_conv_card_nudge_wait_seconds' ) ? mankai_conv_card_nudge_wait_seconds( $card ) : 0;
		if ( $wait > 0 ) {
			$empty['reason'] = 'nudge_interval';
			return $empty;
		}
	}

	$conversation_id = absint( $card['conversation_id'] ?? 0 );
	$actor_type      = mankai_conv_card_actor_type( $actor_type );

	$title = sanitize_text_field( (string) ( $card['title'] ?? '' ) );
	if ( '' === $title && function_exists( 'mankai_conv_card_cta_label' ) ) {
		$title = sanitize_text_field( (string) mankai_conv_card_cta_label( $card ) );
	}

	$message_id = function_exists( 'mankai_conv_post_message' )
		? mankai_conv_post_message(
			$conversation_id,
			array(
				'kind'            => 'action_card',
				'author_type'     => mankai_conv_card_author_type( $actor_type ),
				'author_user_id'  => absint( $actor_id ),
				'action_card_id'  => (int) $card['id'],
				'body_text'       => $title,
				'ctx_object_type' => sanitize_key( (string) ( $card['object_type'] ?? '' ) ),
				'ctx_object_id'   => absint( $card['object_id'] ?? 0 ),
				'ctx_project_id'  => absint( $card['project_id'] ?? 0 ),
				'ctx_session_id'  => absint( $card['session_id'] ?? 0 ),
				'ctx_entry'       => 'staff' === $actor_type ? 'staff' : 'workflow',
				'ctx_auth'        => 'staff',
			)
		)
		: 0;
	if ( ! $message_id ) {
		$empty['reason'] = 'message';
		return $empty;
	}

	$now = gmdate( 'Y-m-d H:i:s' );
	global $wpdb;
	$table = mankai_conv_cards_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET nudge_count = nudge_count + 1, last_nudged_at = %s WHERE id = %d",
			$now,
			(int) $card['id']
		)
	);
	mankai_conv_card_forget( (int) $card['id'] );

	mankai_conv_card_bump_version( $conversation_id, $now );
	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'card_reposted',
			array(
				'card_id'    => (int) $card['id'],
				'message_id' => $message_id,
			),
			array(
				'actor_type' => $actor_type,
				'actor_id'   => absint( $actor_id ),
			)
		);
	}

	if ( $notify ) {
		// The email says "Reminder: ..." rather than announcing a new task.
		mankai_conv_card_queue_notify( $conversation_id, (int) $card['id'], 'nudge' );
	}
	mankai_conv_card_announce_post( (int) $card['id'], $message_id, true, $actor_type );

	return array(
		'ok'         => true,
		'card_id'    => (int) $card['id'],
		'message_id' => $message_id,
		'state'      => $empty['state'],
		'reason'     => '',
	);
}

/**
 * Who a card action is by: staff, workflow, system or assistant.
 *
 * @param string $actor_type Raw actor type.
 * @return string
 */
function mankai_conv_card_actor_type( $actor_type ) {
	$actor_type = sanitize_key( (string) $actor_type );
	return in_array( $actor_type, array( 'staff', 'workflow', 'system', 'assistant' ), true ) ? $actor_type : 'staff';
}

/**
 * Message author type for a card actor (a workflow posts as automation).
 *
 * @param string $actor_type staff|workflow|system|assistant.
 * @return string
 */
function mankai_conv_card_author_type( $actor_type ) {
	$actor_type = mankai_conv_card_actor_type( $actor_type );
	if ( 'workflow' === $actor_type ) {
		return 'automation';
	}
	return $actor_type;
}

/**
 * Tell listeners (session Activity) a task card was posted in a thread.
 *
 * @param int    $card_id     Card ID.
 * @param int    $message_id  The thread message that shows it.
 * @param bool   $is_reminder True when an open task's card is posted again.
 * @param string $actor_type  staff|workflow|system|assistant.
 * @return void
 */
function mankai_conv_card_announce_post( $card_id, $message_id, $is_reminder, $actor_type ) {
	$card = mankai_conv_card_get( $card_id );
	if ( ! is_array( $card ) || ! function_exists( 'do_action' ) ) {
		return;
	}
	/**
	 * Fires after a task card message lands in a conversation.
	 *
	 * @param array<string,mixed> $card        Card row (session_id is the session it belongs to, 0 for none).
	 * @param int                 $message_id  Message ID.
	 * @param bool                $is_reminder True for a reminder (the card posted again).
	 * @param string              $actor_type  staff|workflow|system|assistant.
	 */
	do_action( 'mankai_conv_card_posted', $card, absint( $message_id ), (bool) $is_reminder, mankai_conv_card_actor_type( $actor_type ) );
}

/**
 * Expire overdue open cards. Driven from `mankai_conv_maint_worker()`.
 *
 * @param int $card_id Specific card, or 0 to sweep.
 * @param int $limit   Sweep cap.
 * @return int Cards moved to expired.
 */
function mankai_conv_card_expire( $card_id = 0, $limit = 50 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$card_id = absint( $card_id );
	$limit   = max( 1, absint( $limit ) );
	$now     = gmdate( 'Y-m-d H:i:s' );
	$table   = mankai_conv_cards_table();
	$open    = "'" . implode( "','", mankai_conv_card_open_states() ) . "'";

	if ( $card_id ) {
		$ids = array( $card_id );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table}
				 WHERE state IN ({$open})
				   AND expires_at IS NOT NULL
				   AND expires_at <= %s
				 ORDER BY expires_at ASC
				 LIMIT %d",
				$now,
				$limit
			),
			ARRAY_A
		);
		$ids  = array_map( 'absint', array_column( is_array( $rows ) ? $rows : array(), 'id' ) );
	}

	$done = 0;
	foreach ( $ids as $id ) {
		if ( ! $id ) {
			continue;
		}
		$card = mankai_conv_card_get( $id );
		if ( null === $card || ! in_array( (string) $card['state'], mankai_conv_card_open_states(), true ) ) {
			continue;
		}
		$expires = (string) ( $card['expires_at'] ?? '' );
		if ( '' === $expires || $expires > $now ) {
			continue;
		}
		if ( mankai_conv_card_transition(
			$id,
			'expired',
			array(
				'actor_type'        => 'system',
				'completion_source' => 'expire',
			)
		) ) {
			++$done;
		}
	}
	return $done;
}

/**
 * Touch stale open cards and expire any that drifted past `expires_at`.
 *
 * Object-truth resolvers arrive with the rest of the card types. This pass is
 * the hook the maintenance worker already needs.
 *
 * @param int $limit Batch size.
 * @return int Cards visited.
 */
function mankai_conv_card_reconcile( $limit = 50 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$limit = max( 1, absint( $limit ) );
	$now   = gmdate( 'Y-m-d H:i:s' );
	$stale = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	$table = mankai_conv_cards_table();
	$open  = "'" . implode( "','", mankai_conv_card_open_states() ) . "'";

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE state IN ({$open})
			   AND ( last_reconciled_at IS NULL OR last_reconciled_at <= %s )
			 ORDER BY id ASC
			 LIMIT %d",
			$stale,
			$limit
		),
		ARRAY_A
	);
	$ids  = array_map( 'absint', array_column( is_array( $rows ) ? $rows : array(), 'id' ) );
	$n    = 0;
	foreach ( $ids as $id ) {
		if ( ! $id ) {
			continue;
		}
		$card = mankai_conv_card_get( $id );
		if ( null === $card ) {
			continue;
		}
		$expires = (string) ( $card['expires_at'] ?? '' );
		$changed = false;
		$to      = '';
		if ( '' !== $expires && $expires <= $now ) {
			$to      = 'expired';
			$changed = mankai_conv_card_transition(
				$id,
				'expired',
				array(
					'actor_type'        => 'system',
					'completion_source' => 'reconcile',
				)
			);
		} elseif ( function_exists( 'mankai_conv_card_object_is_done' ) && mankai_conv_card_object_is_done( $card ) ) {
			$to      = 'completed';
			$changed = mankai_conv_card_transition(
				$id,
				'completed',
				array(
					'actor_type'        => 'system',
					'completion_source' => 'reconcile',
				)
			);
		}
		$wpdb->update(
			$table,
			array( 'last_reconciled_at' => $now ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		mankai_conv_card_forget( $id );
		if ( $changed && function_exists( 'mankai_conv_log_event' ) ) {
			mankai_conv_log_event(
				absint( $card['conversation_id'] ?? 0 ),
				'card_reconciled',
				array(
					'card_id' => $id,
					'to'      => $to ? $to : 'expired',
				),
				array( 'actor_type' => 'system' )
			);
		}
		++$n;
	}
	return $n;
}

/**
 * Open card for the same conversation + type + object, if any.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $action_type     Card type.
 * @param string $object_type     Object type.
 * @param int    $object_id       Object ID.
 * @return int
 */
function mankai_conv_card_find_open( $conversation_id, $action_type, $object_type, $object_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_cards_table();
	$open  = "'" . implode( "','", mankai_conv_card_open_states() ) . "'";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE conversation_id = %d
			   AND action_type = %s
			   AND object_type = %s
			   AND object_id = %d
			   AND state IN ({$open})
			 ORDER BY id ASC
			 LIMIT 1",
			$conversation_id,
			$action_type,
			$object_type,
			absint( $object_id )
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Increments the conversation cards version and updated time.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $now             UTC datetime.
 * @return void
 */
function mankai_conv_card_bump_version( $conversation_id, $now ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_table' ) ) {
		return;
	}
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET cards_version = cards_version + 1, updated_at = %s WHERE id = %d",
			$now,
			$conversation_id
		)
	);
}

/**
 * Queue card or nudge mail for every live client participant.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $card_id         Card ID.
 * @param string $kind            card | nudge.
 * @return void
 */
function mankai_conv_card_queue_notify( $conversation_id, $card_id, $kind ) {
	if ( ! function_exists( 'mankai_conv_card_notify_queue' ) || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return;
	}
	$kind   = ( 'nudge' === $kind ) ? 'nudge' : 'card';
	$card   = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( absint( $card_id ) ) : null;
	$should = true;
	if ( is_array( $card ) && function_exists( 'mankai_portal_obligation_kind_from_action_type' ) ) {
		$ob = mankai_portal_obligation_kind_from_action_type( (string) ( $card['action_type'] ?? '' ) );
		if ( $ob && 'custom' !== $ob ) {
			$should = false;
		}
	}
	if ( function_exists( 'apply_filters' ) ) {
		$should = (bool) apply_filters( 'mankai_conv_card_should_queue_notify', $should, $card, $kind, absint( $conversation_id ) );
	}
	if ( ! $should ) {
		return;
	}
	$clients = mankai_conv_get_participants( $conversation_id, 'client' );
	if ( ! $clients && is_array( $card ) && 'custom' === sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ) {
		$ensured = mankai_conv_card_ensure_client_participant_from_contact( $conversation_id );
		if ( $ensured ) {
			$clients = array( array( 'id' => $ensured ) );
		}
	}
	foreach ( $clients as $row ) {
		$pid = absint( $row['id'] ?? 0 );
		if ( $pid ) {
			mankai_conv_card_notify_queue( $conversation_id, $pid, $card_id, $kind );
		}
	}
}

/**
 * Client participant for card mail, created from the conversation contact when missing.
 *
 * Session is not required. A conversation with only a contact_id still resolves.
 *
 * @param int $conversation_id Conversation ID.
 * @return int Participant ID, or 0.
 */
function mankai_conv_card_ensure_client_participant_from_contact( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) || ! function_exists( 'mankai_conv_add_participant' ) ) {
		return 0;
	}
	$existing = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $conversation_id, 'client' ) : array();
	if ( $existing ) {
		return absint( $existing[0]['id'] ?? 0 );
	}
	$conversation = mankai_conv_get( $conversation_id );
	$contact_id   = is_array( $conversation ) ? absint( $conversation['contact_id'] ?? 0 ) : 0;
	if ( ! $contact_id ) {
		return 0;
	}
	$email   = '';
	$name    = '';
	$user_id = 0;
	if ( function_exists( 'mankai_conv_claim_contact_email' ) ) {
		$email = (string) mankai_conv_claim_contact_email( $contact_id );
	}
	if ( function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) ) {
			if ( '' === $email ) {
				$email = (string) ( $contact['primary_email'] ?? '' );
			}
			$name    = (string) ( $contact['display_name'] ?? '' );
			$user_id = absint( $contact['wp_user_id'] ?? 0 );
		}
	}
	if ( '' === $email && ! $user_id ) {
		return 0;
	}
	return (int) mankai_conv_add_participant(
		$conversation_id,
		array(
			'party_type'    => 'client',
			'contact_id'    => $contact_id,
			'contact_email' => $email,
			'display_name'  => $name,
			'user_id'       => $user_id,
		)
	);
}

/**
 * Normalizes a datetime value to Y-m-d H:i:s storage format.
 *
 * @param mixed $value Datetime string or empty.
 * @return string|null
 */
function mankai_conv_card_datetime( $value ) {
	if ( null === $value || '' === $value ) {
		return null;
	}
	$value = trim( (string) $value );
	if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
		return $value;
	}
	$ts = strtotime( $value );
	return false === $ts ? null : gmdate( 'Y-m-d H:i:s', $ts );
}

/**
 * Returns an http or https call-to-action URL.
 *
 * @param string $url Candidate URL.
 * @return string
 */
function mankai_conv_card_sanitize_cta_url( $url ) {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	if ( function_exists( 'esc_url_raw' ) ) {
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		return is_string( $clean ) ? $clean : '';
	}
	if ( 0 !== strpos( $url, 'http://' ) && 0 !== strpos( $url, 'https://' ) ) {
		return '';
	}
	return $url;
}

/**
 * Human label for a card state. Completed cards never keep the request wording.
 *
 * @param string $state       Card state.
 * @param string $action_type Card type.
 * @return string
 */
function mankai_conv_card_state_label( $state, $action_type = '' ) {
	$state       = sanitize_key( $state );
	$action_type = sanitize_key( $action_type );
	if ( 'completed' === $state ) {
		if ( 'sign_contract' === $action_type ) {
			return __( 'Signed', 'mankai-crm' );
		}
		if ( 'approve_quote' === $action_type ) {
			return __( 'Approved', 'mankai-crm' );
		}
		if ( in_array( $action_type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) ) {
			return __( 'Paid', 'mankai-crm' );
		}
		return __( 'Done', 'mankai-crm' );
	}
	$map = array(
		'pending'     => __( 'Awaiting action', 'mankai-crm' ),
		'viewed'      => __( 'Seen', 'mankai-crm' ),
		'in_progress' => __( 'In progress', 'mankai-crm' ),
		'expired'     => __( 'Expired', 'mankai-crm' ),
		'cancelled'   => __( 'Cancelled', 'mankai-crm' ),
		'superseded'  => __( 'Replaced', 'mankai-crm' ),
	);
	if ( 'pending' === $state ) {
		if ( 'sign_contract' === $action_type ) {
			return __( 'Awaiting signature', 'mankai-crm' );
		}
		if ( 'approve_quote' === $action_type ) {
			return __( 'Awaiting approval', 'mankai-crm' );
		}
		if ( in_array( $action_type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) ) {
			return __( 'Payment due', 'mankai-crm' );
		}
	}
	return $map[ $state ] ?? $state;
}

/**
 * Default button label for a card type.
 *
 * @param array<string,mixed> $card Card row.
 * @return string
 */
function mankai_conv_card_cta_label( array $card ) {
	$stored = sanitize_text_field( (string) ( $card['cta_label'] ?? '' ) );
	if ( '' !== $stored ) {
		return $stored;
	}
	$type = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
	$map  = array(
		'sign_contract'          => __( 'Sign contract', 'mankai-crm' ),
		'approve_quote'          => __( 'Approve quote', 'mankai-crm' ),
		'pay_invoice'            => __( 'Pay invoice', 'mankai-crm' ),
		'pay_retainer'           => __( 'Pay retainer', 'mankai-crm' ),
		'pay_balance'            => __( 'Pay balance', 'mankai-crm' ),
		'complete_questionnaire' => __( 'Complete questionnaire', 'mankai-crm' ),
		'choose_date'            => __( 'Choose a date', 'mankai-crm' ),
		'finish_booking'         => __( 'Finish booking', 'mankai-crm' ),
		'select_photos'          => __( 'Select photos', 'mankai-crm' ),
		'custom'                 => __( 'Mark done', 'mankai-crm' ),
	);
	return $map[ $type ] ?? __( 'Open', 'mankai-crm' );
}

/**
 * Resolve the card CTA at render time. Emails never use this URL.
 *
 * @param array<string,mixed> $card Card row.
 * @return string
 */
function mankai_conv_card_cta_url( array $card ) {
	$type = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
	$oid  = absint( $card['object_id'] ?? 0 );
	$pid  = absint( $card['project_id'] ?? 0 );
	$sid  = absint( $card['session_id'] ?? 0 );

	if ( 'custom' === $type ) {
		return mankai_conv_card_sanitize_cta_url( (string) ( $card['cta_url'] ?? '' ) );
	}

	if ( 'approve_quote' === $type && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'quote_view' );
		return $oid ? (string) add_query_arg( 'quote_id', $oid, $base ) : $base;
	}

	if ( in_array( $type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) && function_exists( 'mankai_portal_get_bill_pay_page_url' ) ) {
		$ent  = $oid ? $oid : ( $pid ? $pid : $sid );
		$kind = ( 'pay_retainer' === $type ) ? 'retainer' : '';
		if ( $ent && function_exists( 'mankai_portal_entity_pay_url' ) ) {
			$url = mankai_portal_entity_pay_url( $ent, $kind );
			if ( '' !== $url ) {
				return $url;
			}
		}
		$bill = (string) mankai_portal_get_bill_pay_page_url();
		if ( ! $ent ) {
			return $bill;
		}
		$args = array( 'cp_bill_project' => $ent );
		if ( 'retainer' === $kind ) {
			$args['cp_pay'] = 'retainer';
		}
		return (string) add_query_arg( $args, $bill );
	}

	if ( 'complete_questionnaire' === $type ) {
		$ent = $sid ? $sid : ( $pid ? $pid : $oid );
		if ( $ent && function_exists( 'mankai_portal_home_questionnaire_url' ) ) {
			$url = (string) mankai_portal_home_questionnaire_url( $ent );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
			$base = (string) mankai_portal_get_portal_route_url( 'questionnaire_fill' );
			return $ent ? (string) add_query_arg( 'id', $ent, $base ) : $base;
		}
		return '';
	}

	if ( 'select_photos' === $type && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'gallery_view' );
		return $oid ? (string) add_query_arg( 'gallery_id', $oid, $base ) : $base;
	}

	if ( in_array( $type, array( 'choose_date', 'finish_booking' ), true ) && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'session_view' );
		$sid  = $sid ? $sid : $oid;
		return $sid ? (string) add_query_arg( 'session_id', $sid, $base ) : $base;
	}

	if ( 'sign_contract' === $type && function_exists( 'mankai_portal_doc_get_view_url' ) ) {
		$meta = $card['meta'] ?? '';
		if ( is_string( $meta ) && '' !== $meta ) {
			$decoded = json_decode( $meta, true );
			$meta    = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		$instance = sanitize_key( (string) ( $meta['instance_id'] ?? '' ) );
		$project  = $pid ? $pid : $oid;
		if ( $project && '' !== $instance ) {
			return (string) mankai_portal_doc_get_view_url( $project, $instance );
		}
		$ent = $project ? $project : $sid;
		if ( $ent && function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ) {
			$inst = mankai_portal_doc_get_primary_unsigned_instance( $ent );
			if ( is_array( $inst ) && ! empty( $inst['instance_id'] ) ) {
				return (string) mankai_portal_doc_get_view_url( $ent, $inst['instance_id'] );
			}
		}
		return '';
	}

	return '';
}

/**
 * Whether the card is a payment CTA (invoice / retainer / remaining balance).
 *
 * @param string $action_type Card type.
 * @return bool
 */
function mankai_conv_card_is_pay_action( $action_type ) {
	return in_array( sanitize_key( (string) $action_type ), array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true );
}

/**
 * Active studio payment gateway for pay-card chrome.
 *
 * @return string stripe|paypal
 */
function mankai_conv_card_pay_gateway() {
	$gw = 'paypal';
	if ( function_exists( 'mankai_portal_get_active_gateway' ) ) {
		$gw = sanitize_key( (string) mankai_portal_get_active_gateway() );
	} elseif ( function_exists( 'get_option' ) && defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ) {
		$gw = sanitize_key( (string) get_option( MANKAI_PORTAL_OPT_PAYMENT_GATEWAY, 'paypal' ) );
	}
	return ( 'stripe' === $gw ) ? 'stripe' : 'paypal';
}

/**
 * Brand line shown at the top of a pay card.
 *
 * @param string $gateway stripe|paypal.
 * @return string
 */
function mankai_conv_card_pay_brand_label( $gateway ) {
	return ( 'stripe' === $gateway )
		? __( 'Pay with Stripe', 'mankai-crm' )
		: __( 'Send to PayPal', 'mankai-crm' );
}

/**
 * Linked billable entity for a pay card.
 *
 * @param array<string,mixed> $card Card row.
 * @return int
 */
function mankai_conv_card_pay_entity_id( array $card ) {
	foreach ( array( 'object_id', 'project_id', 'session_id' ) as $key ) {
		$id = absint( $card[ $key ] ?? 0 );
		if ( $id ) {
			return $id;
		}
	}
	return 0;
}

/**
 * True when a title is just the generic pay action name, not the billable job.
 *
 * @param string $title Title or object name.
 * @return bool
 */
function mankai_conv_card_title_is_generic_pay( $title ) {
	$n = strtolower( trim( (string) $title ) );
	if ( '' === $n ) {
		return true;
	}
	return (bool) preg_match( '/^pay(\s+remaining)?(\s+the)?\s+(balance|invoice|retainer)\b/', $n );
}

/**
 * Decode card meta JSON when present.
 *
 * @param array<string,mixed> $card Card row.
 * @return array<string,mixed>
 */
function mankai_conv_card_meta_array( array $card ) {
	$meta = $card['meta'] ?? '';
	if ( is_array( $meta ) ) {
		return $meta;
	}
	if ( ! is_string( $meta ) || '' === $meta ) {
		return array();
	}
	$decoded = json_decode( $meta, true );
	return is_array( $decoded ) ? $decoded : array();
}

/**
 * Fallback "for what" line when the card has no job title.
 *
 * @param string $action_type Card type.
 * @return string
 */
function mankai_conv_card_pay_default_for( $action_type ) {
	$type = sanitize_key( (string) $action_type );
	if ( 'pay_retainer' === $type ) {
		return __( 'Retainer', 'mankai-crm' );
	}
	if ( 'pay_invoice' === $type ) {
		return __( 'Invoice', 'mankai-crm' );
	}
	return __( 'Remaining balance', 'mankai-crm' );
}

/**
 * Currency of the billable entity behind a card, or '' for the site default.
 *
 * Every money figure on a card belongs to one Session, Project or invoice, so
 * the entity decides the currency -- never the site default, which is only the
 * answer for a card with nothing linked to it. Also used by card-staff.php.
 *
 * @param int $entity_id Session, Project or invoice post ID.
 * @return string Uppercase ISO code, or '' when it cannot be resolved.
 */
function mankai_conv_card_entity_currency( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_get_currency' ) ) {
		return '';
	}
	$code = strtoupper( trim( (string) mankai_portal_get_currency( $entity_id ) ) );
	// Same choke point every other money surface uses: pins display to USD
	// while the launch lock is on, so a stale pre-lock `currency` meta cannot
	// start labelling cards in a currency the install no longer charges in.
	if ( function_exists( 'mankai_portal_admin_effective_display_currency' ) ) {
		$code = strtoupper( trim( (string) mankai_portal_admin_effective_display_currency( $code ) ) );
	}
	return preg_match( '/^[A-Z]{3}$/', $code ) ? $code : '';
}

/**
 * Currency symbols this install can recognise in rendered copy, longest first.
 *
 * Longest-first matters: without it `$` matches inside `CA$1,200` and the
 * amount comes back attributed to USD.
 *
 * @param string $currency Resolved currency code. Goes in first, so an
 *                         ambiguous symbol (`$`, `¥`, `kr`) maps back to the
 *                         card's own currency rather than to whichever entry
 *                         happens to come first in the table.
 * @return array<string,string> Symbol => uppercase ISO code.
 */
function mankai_conv_card_pay_currency_symbols( $currency = '' ) {
	$map      = array();
	$currency = strtoupper( trim( (string) $currency ) );
	if ( '' !== $currency && function_exists( 'mankai_portal_get_currency_symbol' ) ) {
		$symbol = (string) mankai_portal_get_currency_symbol( $currency );
		if ( '' !== $symbol ) {
			$map[ $symbol ] = $currency;
		}
	}
	if ( function_exists( 'mankai_portal_get_supported_currencies' ) ) {
		foreach ( (array) mankai_portal_get_supported_currencies() as $code => $row ) {
			$symbol = is_array( $row ) ? (string) ( $row['symbol'] ?? '' ) : '';
			if ( '' !== $symbol && ! isset( $map[ $symbol ] ) ) {
				$map[ $symbol ] = strtoupper( (string) $code );
			}
		}
	}
	if ( ! isset( $map['$'] ) ) {
		$map['$'] = 'USD';
	}
	// Stable in PHP 8, so equal-length symbols keep the order above and the
	// card's own currency still wins its symbol.
	uksort(
		$map,
		static function ( $a, $b ) {
			return strlen( (string) $b ) <=> strlen( (string) $a );
		}
	);
	return $map;
}

/**
 * Last-resort amount recovery from a card's already-rendered body copy.
 *
 * Only reached by pay cards that have no billable entity and no stored amount,
 * where the body text is the sole record of the figure. It is symbol-aware on
 * purpose: a `$`-only scrape found nothing in "£1,200.00" and rendered a pay
 * card with no amount at all.
 *
 * @param string $text     Card body.
 * @param string $currency Resolved currency, preferred on an ambiguous symbol.
 * @return string Formatted amount, or '' when the copy holds none.
 */
function mankai_conv_card_pay_amount_from_text( $text, $currency = '' ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return '';
	}
	$known = mankai_conv_card_pay_currency_symbols( $currency );
	$alts  = array();
	foreach ( array_keys( $known ) as $symbol ) {
		$alts[] = preg_quote( (string) $symbol, '/' );
	}
	if ( ! $alts ) {
		return '';
	}
	// Deliberately byte-literal (no /u): an invalid-UTF-8 body then cannot make
	// preg_match() bail and silently drop the amount, and UTF-8 is
	// self-synchronising, so a quoted multi-byte symbol cannot match
	// mid-character. The numeric shape is the one the `$`-only scrape used.
	if ( ! preg_match( '/(' . implode( '|', $alts ) . ')\s?([\d,]+(?:\.\d{2})?)/', $text, $money ) ) {
		return '';
	}
	$digits = preg_replace( '/[,\s]/', '', (string) $money[2] );
	if ( ! is_numeric( $digits ) ) {
		return '';
	}
	return mankai_conv_card_pay_format_amount( (float) $digits, (string) ( $known[ $money[1] ] ?? $currency ) );
}

/**
 * Format a stored or computed pay amount.
 *
 * @param mixed  $amount   Numeric amount or already-formatted label.
 * @param string $currency ISO code of the entity the amount belongs to. Empty
 *                         falls back to the site default currency.
 * @return string
 */
function mankai_conv_card_pay_format_amount( $amount, $currency = '' ) {
	$currency = strtoupper( trim( (string) $currency ) );
	if ( is_string( $amount ) ) {
		$trim = trim( $amount );
		if ( '' === $trim ) {
			return '';
		}
		if ( ! is_numeric( preg_replace( '/[$,\s]/', '', $trim ) ) || preg_match( '/[^\d.\-]/', $trim ) ) {
			return sanitize_text_field( $trim );
		}
		$amount = (float) preg_replace( '/[$,\s]/', '', $trim );
	}
	if ( ! is_numeric( $amount ) ) {
		return '';
	}
	$value = (float) $amount;
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( $value, $currency );
	}
	if ( function_exists( 'mankai_portal_format_money' ) ) {
		$html = (string) mankai_portal_format_money( $value, $currency );
		return wp_strip_all_tags( $html );
	}
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' )
		? (string) mankai_portal_get_currency_symbol( $currency )
		: '$';
	return $symbol . number_format( $value, 2 );
}

/**
 * Amount + what-for snapshot for pay cards.
 *
 * @param array<string,mixed> $card Card row.
 * @return array{is_pay:bool,gateway:string,brand_label:string,amount_label:string,for_label:string}
 */
function mankai_conv_card_pay_snapshot( array $card ) {
	$gateway   = mankai_conv_card_pay_gateway();
	$entity    = mankai_conv_card_pay_entity_id( $card );
	$currency  = mankai_conv_card_entity_currency( $entity );
	$meta      = mankai_conv_card_meta_array( $card );
	$amount    = '';
	$for       = '';
	$from_body = false;

	if ( $entity && function_exists( 'mankai_portal_calc_remaining' ) ) {
		$due = (float) mankai_portal_calc_remaining( $entity );
		if ( 'pay_retainer' === sanitize_key( (string) ( $card['action_type'] ?? '' ) )
			&& function_exists( 'mankai_portal_unpaid_retainer_amount' ) ) {
			$ret_due = (float) mankai_portal_unpaid_retainer_amount( $entity );
			if ( $ret_due > 0.009 ) {
				$due = $ret_due;
			}
		}
		$amount = mankai_conv_card_pay_format_amount( $due, $currency );
	}
	if ( '' === $amount && isset( $meta['amount_label'] ) ) {
		$amount = sanitize_text_field( (string) $meta['amount_label'] );
	}
	if ( '' === $amount && isset( $meta['amount'] ) ) {
		$amount = mankai_conv_card_pay_format_amount( $meta['amount'], $currency );
	}

	$title = sanitize_text_field( (string) ( $card['title'] ?? '' ) );
	$body  = sanitize_text_field( (string) ( $card['body'] ?? '' ) );
	if ( '' === $amount && '' !== $body ) {
		$scraped = mankai_conv_card_pay_amount_from_text( $body, $currency );
		if ( '' !== $scraped ) {
			$amount    = $scraped;
			$from_body = true;
		}
	}

	if ( $entity && function_exists( 'get_the_title' ) ) {
		$for = sanitize_text_field( (string) get_the_title( $entity ) );
	}

	if ( '' === $for || mankai_conv_card_title_is_generic_pay( $for ) ) {
		if ( '' !== $body && ! $from_body ) {
			$for = $body;
		} elseif ( '' !== $title && ! mankai_conv_card_title_is_generic_pay( $title ) ) {
			$for = $title;
		} elseif ( $entity ) {
			$for = sprintf(
				/* translators: %d: invoice or project id */
				__( 'Invoice #%d', 'mankai-crm' ),
				$entity
			);
		} else {
			$for = mankai_conv_card_pay_default_for( (string) ( $card['action_type'] ?? '' ) );
		}
	}

	return array(
		'is_pay'       => true,
		'gateway'      => $gateway,
		'brand_label'  => mankai_conv_card_pay_brand_label( $gateway ),
		'amount_label' => $amount,
		'for_label'    => $for,
	);
}

/**
 * Public view-model for a card (REST + JS). No HTML.
 *
 * @param array<string,mixed> $card     Card row.
 * @param string              $audience client|staff.
 * @return array<string,mixed>
 */
function mankai_conv_card_view_model( array $card, $audience = 'client' ) {
	$audience    = ( 'staff' === $audience ) ? 'staff' : 'client';
	$state       = sanitize_key( (string) ( $card['state'] ?? 'pending' ) );
	$action_type = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
	$open        = in_array( $state, mankai_conv_card_open_states(), true );
	$due         = (string) ( $card['due_at'] ?? '' );
	$due_label   = '';
	if ( $open && '' !== $due ) {
		$ts = strtotime( $due . ' UTC' );
		if ( $ts ) {
			$fmt       = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'M j, Y' ) : 'M j, Y';
			$due_label = function_exists( 'wp_date' ) ? (string) wp_date( $fmt, $ts ) : gmdate( $fmt, $ts );
		}
	}
	if ( $open && '' === $due_label && mankai_conv_card_is_pay_action( $action_type ) ) {
		$entity = mankai_conv_card_pay_entity_id( $card );
		if ( $entity && function_exists( 'mankai_portal_invoice_document_format_due' ) ) {
			$inv_due = (string) mankai_portal_invoice_document_format_due( $entity );
			if ( '' !== $inv_due && '-' !== $inv_due ) {
				$due_label = $inv_due;
			}
		}
	}

	$needs_login = ( 'client' === $audience && 'wp_login' === (string) ( $card['auth_required'] ?? 'wp_login' )
		&& function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() );

	$dest    = mankai_conv_card_cta_url( $card );
	$cta_url = ( $open && ! $needs_login ) ? $dest : '';
	$login   = '';
	if ( $needs_login && function_exists( 'wp_login_url' ) ) {
		$fallback = function_exists( 'home_url' ) ? home_url( '/' ) : '/';
		$login    = (string) wp_login_url( $dest ? $dest : $fallback );
	}

	$view = array(
		'id'           => absint( $card['id'] ?? 0 ),
		'action_type'  => $action_type,
		'state'        => $state,
		'state_label'  => mankai_conv_card_state_label( $state, $action_type ),
		'title'        => sanitize_text_field( (string) ( $card['title'] ?? '' ) ),
		'body'         => sanitize_text_field( (string) ( $card['body'] ?? '' ) ),
		'cta_label'    => $open ? mankai_conv_card_cta_label( $card ) : '',
		'cta_url'      => $cta_url,
		'login_url'    => $login,
		'due_at'       => $due,
		'due_label'    => $due_label,
		'open'         => $open,
		'needs_login'  => $needs_login,
		'can_act'      => $open && ! $needs_login && 'client' === $audience && in_array( $action_type, array( 'approve_quote', 'custom' ), true ),
		'is_pay'       => false,
		'kind'         => '',
		'heading'      => '',
		'gateway'      => '',
		'brand_label'  => '',
		'amount_label' => '',
		'for_label'    => '',
	);
	if ( mankai_conv_card_is_pay_action( $action_type ) ) {
		$view         = array_merge( $view, mankai_conv_card_pay_snapshot( $card ) );
		$view['kind'] = 'pay';
		return $view;
	}
	$kind                = mankai_conv_card_kind_meta( $action_type, $open );
	$view['kind']        = (string) ( $kind['kind'] ?? 'custom' );
	$view['brand_label'] = (string) ( $kind['brand_label'] ?? '' );
	$view['heading']     = mankai_conv_card_heading( $card, $action_type );
	$view['for_label']   = mankai_conv_card_object_title( $card );
	return $view;
}

/**
 * Kind chrome for a non-pay action card.
 *
 * @param string $action_type Card type.
 * @param bool   $open        Whether the card is still open.
 * @return array{kind:string,brand_label:string}
 */
function mankai_conv_card_kind_meta( $action_type, $open = true ) {
	$type = sanitize_key( (string) $action_type );
	$map  = array(
		'sign_contract'          => array(
			'kind'        => 'sign',
			'brand_label' => __( 'Needs your signature', 'mankai-crm' ),
			'done_label'  => __( 'Contract', 'mankai-crm' ),
		),
		'approve_quote'          => array(
			'kind'        => 'quote',
			'brand_label' => __( 'Needs your approval', 'mankai-crm' ),
			'done_label'  => __( 'Quote', 'mankai-crm' ),
		),
		'complete_questionnaire' => array(
			'kind'        => 'form',
			'brand_label' => __( 'A few questions', 'mankai-crm' ),
			'done_label'  => __( 'Questionnaire', 'mankai-crm' ),
		),
		'choose_date'            => array(
			'kind'        => 'date',
			'brand_label' => __( 'Pick a date', 'mankai-crm' ),
			'done_label'  => __( 'Date', 'mankai-crm' ),
		),
		'finish_booking'         => array(
			'kind'        => 'book',
			'brand_label' => __( 'Finish booking', 'mankai-crm' ),
			'done_label'  => __( 'Booking', 'mankai-crm' ),
		),
		'select_photos'          => array(
			'kind'        => 'photos',
			'brand_label' => __( 'Choose photos', 'mankai-crm' ),
			'done_label'  => __( 'Gallery', 'mankai-crm' ),
		),
		'custom'                 => array(
			'kind'        => 'custom',
			'brand_label' => __( 'Action', 'mankai-crm' ),
			'done_label'  => __( 'Action', 'mankai-crm' ),
		),
	);
	$meta = $map[ $type ] ?? $map['custom'];
	if ( ! $open && '' !== (string) ( $meta['done_label'] ?? '' ) ) {
		$meta['brand_label'] = (string) $meta['done_label'];
	}
	return $meta;
}

/**
 * Linked object name when the card title is just the action name.
 *
 * @param array<string,mixed> $card Card row.
 * @return string
 */
function mankai_conv_card_object_title( array $card ) {
	$oid = absint( $card['object_id'] ?? 0 );
	if ( ! $oid ) {
		return '';
	}
	$type = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
	if ( 'approve_quote' === $type && function_exists( 'mankai_quote_get' ) ) {
		$quote = mankai_quote_get( $oid );
		if ( is_array( $quote ) ) {
			return sanitize_text_field( (string) ( $quote['title'] ?? '' ) );
		}
	}
	if ( function_exists( 'get_the_title' ) ) {
		return sanitize_text_field( (string) get_the_title( $oid ) );
	}
	return '';
}

/**
 * Whether a title is just the stock action name.
 *
 * @param string $title       Card title.
 * @param string $action_type Card type.
 * @return bool
 */
function mankai_conv_card_title_is_generic_action( $title, $action_type ) {
	if ( mankai_conv_card_is_pay_action( $action_type ) ) {
		return mankai_conv_card_title_is_generic_pay( $title );
	}
	$n = strtolower( trim( (string) $title ) );
	if ( '' === $n ) {
		return true;
	}
	return in_array(
		$n,
		array(
			'sign contract',
			'approve quote',
			'complete questionnaire',
			'choose a date',
			'finish booking',
			'select photos',
			'open',
			'custom action',
		),
		true
	);
}

/**
 * Client-facing heading: specific title, else the job name.
 *
 * @param array<string,mixed> $card        Card row.
 * @param string              $action_type Card type.
 * @return string
 */
function mankai_conv_card_heading( array $card, $action_type ) {
	$title  = sanitize_text_field( (string) ( $card['title'] ?? '' ) );
	$body   = sanitize_text_field( (string) ( $card['body'] ?? '' ) );
	$object = mankai_conv_card_object_title( $card );
	if ( '' !== $title && ! mankai_conv_card_title_is_generic_action( $title, $action_type ) ) {
		return $title;
	}
	if ( '' !== $object ) {
		return $object;
	}
	if ( '' !== $body ) {
		return $body;
	}
	return $title;
}

/**
 * Whether an action-card message is a reminder: the task's card posted again,
 * rather than the message that first created it.
 *
 * @param array<string,mixed> $row  Message row.
 * @param array<string,mixed> $card Card row.
 * @return bool
 */
function mankai_conv_card_message_is_reminder( array $row, array $card ) {
	if ( 'action_card' !== sanitize_key( (string) ( $row['kind'] ?? '' ) ) ) {
		return false;
	}
	$anchor = absint( $card['message_id'] ?? 0 );
	$mid    = absint( $row['id'] ?? 0 );
	return $anchor > 0 && $mid > 0 && $mid !== $anchor;
}

/**
 * Run the existing domain action for a card. Never completes the card itself.
 *
 * @param int $card_id Card ID.
 * @param int $user_id Acting WP user.
 * @return array{ok:bool,error:string,redirect:string,card:array<string,mixed>|null}
 */
function mankai_conv_card_act( $card_id, $user_id = 0 ) {
	$result = array(
		'ok'       => false,
		'error'    => '',
		'redirect' => '',
		'card'     => null,
	);
	$card   = mankai_conv_card_get( $card_id );
	if ( ! is_array( $card ) ) {
		$result['error'] = __( 'That action is no longer available.', 'mankai-crm' );
		return $result;
	}
	$result['card'] = $card;
	if ( ! in_array( (string) ( $card['state'] ?? '' ), mankai_conv_card_open_states(), true ) ) {
		$result['error'] = __( 'This action is already finished.', 'mankai-crm' );
		return $result;
	}

	$type    = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
	$user_id = absint( $user_id );

	if ( 'custom' === $type ) {
		if ( ! mankai_conv_card_client_may_act( $card, $user_id ) ) {
			$result['error'] = __( 'You are not allowed to complete this task.', 'mankai-crm' );
			return $result;
		}
		$done = function_exists( 'mankai_conv_card_complete_manual' )
			? mankai_conv_card_complete_manual( $card_id, 'client' )
			: new WP_Error( 'not_manual', __( 'That task cannot be completed by hand.', 'mankai-crm' ) );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $done ) ) {
			$result['error'] = $done->get_error_message();
			return $result;
		}
		$result['ok']   = true;
		$result['card'] = mankai_conv_card_get( $card_id );
		return $result;
	}

	if ( 'approve_quote' === $type ) {
		$quote_id = absint( $card['object_id'] ?? 0 );
		if ( ! $quote_id || ! function_exists( 'mankai_quote_approve' ) || ! function_exists( 'mankai_quote_get' ) ) {
			$result['error'] = __( 'Quotes are not available right now.', 'mankai-crm' );
			return $result;
		}
		$quote = mankai_quote_get( $quote_id );
		if ( ! is_array( $quote ) ) {
			$result['error'] = __( 'We could not find that quote.', 'mankai-crm' );
			return $result;
		}
		$owner = absint( $quote['client_user_id'] ?? 0 );
		$staff = mankai_conv_user_is_staff();
		if ( ! $staff && ( ! $user_id || ! $owner || $user_id !== $owner ) ) {
			$result['error'] = __( 'You are not allowed to approve this quote.', 'mankai-crm' );
			return $result;
		}
		$approved = mankai_quote_approve( $quote_id );
		if ( empty( $approved['ok'] ) ) {
			$result['error'] = (string) ( $approved['error'] ?? __( 'Approval could not be completed.', 'mankai-crm' ) );
			return $result;
		}
		$result['ok']   = true;
		$result['card'] = mankai_conv_card_get( $card_id );
		return $result;
	}

	$url = mankai_conv_card_cta_url( $card );
	if ( '' === $url ) {
		$result['error'] = __( 'That action has no destination yet.', 'mankai-crm' );
		return $result;
	}
	$result['ok']       = true;
	$result['redirect'] = $url;
	return $result;
}

/**
 * Whether a logged-in client may act on this card's conversation.
 *
 * Authorisation for staff entry points lives elsewhere. Anonymous is refused.
 *
 * @param array<string,mixed> $card    Card row.
 * @param int                 $user_id WP user ID.
 * @return bool
 */
function mankai_conv_card_client_may_act( $card, $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! is_array( $card ) ) {
		return false;
	}
	$conversation_id = absint( $card['conversation_id'] ?? 0 );
	if ( ! $conversation_id ) {
		return false;
	}
	if ( function_exists( 'mankai_conv_participant_id_for_wp_user' ) && mankai_conv_participant_id_for_wp_user( $conversation_id, $user_id ) ) {
		return true;
	}
	if ( function_exists( 'mankai_conv_rest_participant_id_for_user' ) && mankai_conv_rest_participant_id_for_user( $conversation_id, $user_id ) ) {
		return true;
	}
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	$contact_id   = is_array( $conversation ) ? absint( $conversation['contact_id'] ?? 0 ) : 0;
	$user_contact = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	return ( $contact_id > 0 && $user_contact > 0 && $contact_id === $user_contact );
}

/**
 * Post the system event message a card writes when it completes or cancels.
 *
 * @param int    $card_id    Card ID.
 * @param string $event_type card_completed|card_cancelled.
 * @return int Message ID, or 0.
 */
function mankai_conv_card_post_lifecycle_event( $card_id, $event_type ) {
	$card_id    = absint( $card_id );
	$event_type = sanitize_key( $event_type );
	if ( ! $card_id || ! in_array( $event_type, array( 'card_completed', 'card_cancelled' ), true ) ) {
		return 0;
	}
	$card = mankai_conv_card_get( $card_id );
	if ( ! is_array( $card ) ) {
		return 0;
	}
	$cid = absint( $card['conversation_id'] ?? 0 );
	if ( ! $cid || ! function_exists( 'mankai_conv_post_message' ) ) {
		return 0;
	}
	$state = ( 'card_completed' === $event_type ) ? 'completed' : 'cancelled';
	$label = function_exists( 'mankai_conv_card_state_label' )
		? mankai_conv_card_state_label( $state, (string) ( $card['action_type'] ?? '' ) )
		: '';
	$title = (string) ( $card['title'] ?? '' );
	return (int) mankai_conv_post_message(
		$cid,
		array(
			'kind'           => 'event',
			'author_type'    => 'system',
			'event_type'     => $event_type,
			'action_card_id' => $card_id,
			'body_text'      => trim( $title . ': ' . $label, ': ' ),
			'ctx_auth'       => 'staff',
		)
	);
}

/**
 * Resolve a custom open card for a manual complete/cancel.
 *
 * Authorisation is not done here (that is B02, at the entry points).
 *
 * @param int    $card_id Card ID.
 * @param string $source  client|staff.
 * @return array<string,mixed>|WP_Error
 */
function mankai_conv_card_require_manual( $card_id, $source ) {
	$source = sanitize_key( (string) $source );
	if ( ! in_array( $source, array( 'client', 'staff' ), true ) ) {
		return new WP_Error( 'invalid_source', __( 'That completion source is not allowed.', 'mankai-crm' ) );
	}
	$card = mankai_conv_card_get( $card_id );
	if ( ! is_array( $card ) ) {
		return new WP_Error( 'missing', __( 'That task is not available.', 'mankai-crm' ) );
	}
	if ( 'custom' !== sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ) {
		return new WP_Error( 'not_manual', __( 'That task cannot be completed by hand.', 'mankai-crm' ) );
	}
	if ( ! in_array( sanitize_key( (string) ( $card['state'] ?? '' ) ), mankai_conv_card_open_states(), true ) ) {
		return new WP_Error( 'not_open', __( 'That task is already finished.', 'mankai-crm' ) );
	}
	return $card;
}

/**
 * Mark a custom task card completed.
 *
 * Authorisation is not done here (that is B02, at the entry points).
 *
 * @param int    $card_id Card ID.
 * @param string $source  client|staff.
 * @return true|WP_Error
 */
function mankai_conv_card_complete_manual( $card_id, $source ) {
	$card = mankai_conv_card_require_manual( $card_id, $source );
	if ( function_exists( 'is_wp_error' ) && is_wp_error( $card ) ) {
		return $card;
	}
	$source = sanitize_key( (string) $source );
	$id     = absint( $card['id'] ?? 0 );
	if ( ! mankai_conv_card_transition(
		$id,
		'completed',
		array(
			'completion_source' => $source,
			'actor_type'        => $source,
		)
	) ) {
		return new WP_Error( 'not_open', __( 'That task is already finished.', 'mankai-crm' ) );
	}
	mankai_conv_card_post_lifecycle_event( $id, 'card_completed' );
	return true;
}

/**
 * Mark a custom task card cancelled.
 *
 * Authorisation is not done here (that is B02, at the entry points).
 *
 * @param int    $card_id Card ID.
 * @param string $source  client|staff.
 * @return true|WP_Error
 */
function mankai_conv_card_cancel( $card_id, $source ) {
	$card = mankai_conv_card_require_manual( $card_id, $source );
	if ( function_exists( 'is_wp_error' ) && is_wp_error( $card ) ) {
		return $card;
	}
	$source = sanitize_key( (string) $source );
	$id     = absint( $card['id'] ?? 0 );
	if ( ! mankai_conv_card_transition(
		$id,
		'cancelled',
		array(
			'completion_source' => $source,
			'actor_type'        => $source,
		)
	) ) {
		return new WP_Error( 'not_open', __( 'That task is already finished.', 'mankai-crm' ) );
	}
	mankai_conv_card_post_lifecycle_event( $id, 'card_cancelled' );
	return true;
}

/**
 * Complete every open card for an object. Used by domain hooks only.
 *
 * @param string $action_type Card type.
 * @param string $object_type Object type, or '' to match any.
 * @param int    $object_id   Object ID.
 * @param string $source      completion_source.
 * @param int    $project_id  Optional project/session match.
 * @return int Cards completed.
 */
function mankai_conv_card_complete_for_object( $action_type, $object_type, $object_id, $source, $project_id = 0 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$action_type = sanitize_key( $action_type );
	$object_type = sanitize_key( $object_type );
	$object_id   = absint( $object_id );
	$project_id  = absint( $project_id );
	if ( ! $action_type || ( ! $object_id && ! $project_id ) ) {
		return 0;
	}

	$table = mankai_conv_cards_table();
	$open  = "'" . implode( "','", mankai_conv_card_open_states() ) . "'";
	$sql   = "SELECT id, conversation_id FROM {$table} WHERE action_type = %s AND state IN ({$open})";
	$args  = array( $action_type );
	if ( $object_id && '' !== $object_type ) {
		$sql   .= ' AND object_type = %s AND object_id = %d';
		$args[] = $object_type;
		$args[] = $object_id;
	} elseif ( $object_id && $project_id ) {
		$sql   .= ' AND ( object_id = %d OR project_id = %d OR session_id = %d )';
		$args[] = $object_id;
		$args[] = $project_id;
		$args[] = $project_id;
	} elseif ( $object_id ) {
		$sql   .= ' AND object_id = %d';
		$args[] = $object_id;
	} elseif ( $project_id ) {
		$sql   .= ' AND ( project_id = %d OR session_id = %d OR object_id = %d )';
		$args[] = $project_id;
		$args[] = $project_id;
		$args[] = $project_id;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is built above from mankai_conv_cards_table(), the fixed open-state list and %s/%d placeholders; the values are in $args.
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
	$n    = 0;
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		$id = absint( $row['id'] ?? 0 );
		if ( ! $id ) {
			continue;
		}
		if ( ! mankai_conv_card_transition(
			$id,
			'completed',
			array(
				'completion_source' => $source,
				'actor_type'        => 'system',
			)
		) ) {
			continue;
		}
		++$n;
		mankai_conv_card_post_lifecycle_event( $id, 'card_completed' );
	}
	return $n;
}

/**
 * Completes approve-quote cards for a quote.
 *
 * @param int $quote_id  Quote ID.
 * @param int $entity_id Created project/session.
 * @return void
 */
function mankai_conv_card_on_quote_approved( $quote_id, $entity_id = 0 ) {
	unset( $entity_id );
	mankai_conv_card_complete_for_object( 'approve_quote', 'quote', absint( $quote_id ), 'mankai_quote_approved' );
}

/**
 * Completes sign-contract cards for a project or session.
 *
 * @param string $instance_id Document instance key.
 * @param int    $project_id  Project or session ID.
 * @param int    $user_id     Signer.
 * @return void
 */
function mankai_conv_card_on_document_signed( $instance_id, $project_id, $user_id = 0 ) {
	unset( $instance_id, $user_id );
	mankai_conv_card_complete_for_object( 'sign_contract', '', 0, 'mankai_portal_document_signed', absint( $project_id ) );
}

/**
 * Partial payments leave pay_* cards open. Re-derive the balance.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Project, session, or invoice ID.
 * @param int $user_id    Payer.
 * @return void
 */
function mankai_conv_card_on_payment_recorded( $payment_id, $entity_id, $user_id = 0 ) {
	unset( $payment_id, $user_id );
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_calc_remaining' ) ) {
		return;
	}
	$remaining = (float) mankai_portal_calc_remaining( $entity_id );
	$ret_open  = function_exists( 'mankai_portal_unpaid_retainer_amount' )
		&& (float) mankai_portal_unpaid_retainer_amount( $entity_id ) > 0.009;
	if ( ! $ret_open ) {
		mankai_conv_card_complete_for_object( 'pay_retainer', '', $entity_id, 'mankai_portal_payment_recorded', $entity_id );
	}
	if ( $remaining > 0.009 ) {
		return;
	}
	foreach ( array( 'pay_invoice', 'pay_balance' ) as $type ) {
		mankai_conv_card_complete_for_object( $type, '', $entity_id, 'mankai_portal_payment_recorded', $entity_id );
	}
}

/**
 * Completes questionnaire cards for a submitted questionnaire.
 *
 * @param int $post_id Questionnaire post ID.
 * @param int $user_id Submitter.
 * @return void
 */
function mankai_conv_card_on_questionnaire_completed( $post_id, $user_id = 0 ) {
	unset( $user_id );
	mankai_conv_card_complete_for_object( 'complete_questionnaire', 'questionnaire', absint( $post_id ), 'mankai_portal_questionnaire_completed' );
}

/**
 * Completes booking and date cards for a session.
 *
 * @param int $session_id Session ID.
 * @return void
 */
function mankai_conv_card_on_booking_submitted( $session_id ) {
	$session_id = absint( $session_id );
	mankai_conv_card_complete_for_object( 'finish_booking', 'session', $session_id, 'mankai_portal_booking_submitted' );
	mankai_conv_card_complete_for_object( 'choose_date', 'session', $session_id, 'mankai_portal_booking_submitted' );
}

/**
 * Completes booking cards when a session is booked or confirmed.
 *
 * @param int    $session_id Session ID.
 * @param string $status     New status.
 * @return void
 */
function mankai_conv_card_on_session_status_changed( $session_id, $status ) {
	$status = sanitize_key( (string) $status );
	if ( ! in_array( $status, array( 'booked', 'confirmed' ), true ) ) {
		return;
	}
	mankai_conv_card_on_booking_submitted( $session_id );
}

/**
 * Completes date cards for a scheduled lead appointment.
 *
 * @param int $lead_id Lead ID.
 * @return void
 */
function mankai_conv_card_on_appointment_scheduled( $lead_id ) {
	mankai_conv_card_complete_for_object( 'choose_date', 'lead', absint( $lead_id ), 'mankai_portal_lead_appointment_scheduled' );
}

/**
 * Completes photo-selection cards for a gallery.
 *
 * @param int $gallery_id Gallery ID.
 * @param int $user_id    Client.
 * @return void
 */
function mankai_conv_card_on_gallery_selections_submitted( $gallery_id, $user_id = 0 ) {
	unset( $user_id );
	mankai_conv_card_complete_for_object( 'select_photos', 'gallery', absint( $gallery_id ), 'mankai_portal_gallery_selections_submitted' );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_quote_approved', 'mankai_conv_card_on_quote_approved', 20, 2 );
	add_action( 'mankai_portal_document_signed', 'mankai_conv_card_on_document_signed', 20, 3 );
	add_action( 'mankai_portal_payment_recorded', 'mankai_conv_card_on_payment_recorded', 20, 3 );
	add_action( 'mankai_portal_questionnaire_completed', 'mankai_conv_card_on_questionnaire_completed', 20, 2 );
	add_action( 'mankai_portal_booking_submitted', 'mankai_conv_card_on_booking_submitted', 20, 1 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_conv_card_on_session_status_changed', 20, 2 );
	add_action( 'mankai_portal_lead_appointment_scheduled', 'mankai_conv_card_on_appointment_scheduled', 20, 1 );
	add_action( 'mankai_portal_gallery_selections_submitted', 'mankai_conv_card_on_gallery_selections_submitted', 20, 2 );
}

require_once __DIR__ . '/card-staff.php';
require_once __DIR__ . '/card-markup.php';
require_once __DIR__ . '/session-activity.php';
require_once __DIR__ . '/timeline-log.php';
require_once __DIR__ . '/email-log.php';
