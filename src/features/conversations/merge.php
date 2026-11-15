<?php
/**
 * Merge two conversations that resolve to the same person.
 *
 * An anonymous widget thread can later verify to an address that already has a
 * conversation. The source row is left in place as a tombstone so old email
 * links still resolve; its messages are resequenced onto the target through
 * `mankai_conv_allocate_seq()` so the poll cursor stays gapless. Target seq values
 * are never rewritten.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table
// names are prefix helpers; values go through $wpdb->prepare() / insert().

/**
 * Merge `$source_id` into `$target_id`.
 *
 * @param int $source_id Conversation that will become a tombstone.
 * @param int $target_id Conversation that keeps the live thread.
 * @return true|WP_Error
 */
function mankai_conv_merge_into( $source_id, $target_id ) {
	$source_id = absint( $source_id );
	$target_id = absint( $target_id );

	if ( $source_id <= 0 || $target_id <= 0 ) {
		return new WP_Error( 'cp_conv_merge_ids', __( 'Both conversations are required.', 'mankai-crm' ) );
	}
	if ( $source_id === $target_id ) {
		return new WP_Error( 'cp_conv_merge_self', __( 'A conversation cannot be merged into itself.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_conv_acquire_lock' ) || ! function_exists( 'mankai_conv_release_lock' ) ) {
		return new WP_Error( 'cp_conv_merge_lock', __( 'Could not lock the conversations to merge.', 'mankai-crm' ) );
	}

	// Ascending id order so two simultaneous merges cannot deadlock.
	$first_id   = min( $source_id, $target_id );
	$second_id  = max( $source_id, $target_id );
	$key_first  = 'conv:' . $first_id;
	$key_second = 'conv:' . $second_id;

	$locked_first  = mankai_conv_acquire_lock( $key_first );
	$locked_second = false;
	if ( $locked_first ) {
		$locked_second = mankai_conv_acquire_lock( $key_second );
	}

	try {
		if ( ! $locked_first || ! $locked_second ) {
			return new WP_Error( 'cp_conv_merge_lock', __( 'Could not lock the conversations to merge.', 'mankai-crm' ) );
		}
		return mankai_conv_merge_into_locked( $source_id, $target_id );
	} finally {
		if ( $locked_second ) {
			mankai_conv_release_lock( $key_second );
		}
		if ( $locked_first ) {
			mankai_conv_release_lock( $key_first );
		}
	}
}

/**
 * Merge after both conversation locks are held.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_into_locked( $source_id, $target_id ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Conversations are not available.', 'mankai-crm' ) );
	}

	$wpdb->query( 'START TRANSACTION' );
	try {
		$result = mankai_conv_merge_run( $source_id, $target_id );
		if ( is_wp_error( $result ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $result;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	} catch ( Throwable $e ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'cp_conv_merge_failed', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
}

/**
 * Perform the merge writes. Caller holds locks and a transaction.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_run( $source_id, $target_id ) {
	$source = mankai_conv_merge_load( $source_id );
	$target = mankai_conv_merge_load( $target_id );
	if ( null === $source || null === $target ) {
		return new WP_Error( 'cp_conv_merge_missing', __( 'That conversation is not available.', 'mankai-crm' ) );
	}
	if ( absint( $source['merged_into_conversation_id'] ?? 0 ) > 0 || absint( $target['merged_into_conversation_id'] ?? 0 ) > 0 ) {
		return new WP_Error( 'cp_conv_merge_already', __( 'One of those conversations has already been merged.', 'mankai-crm' ) );
	}

	$moved = mankai_conv_merge_move_messages( $source_id, $target_id );
	if ( is_wp_error( $moved ) ) {
		return $moved;
	}

	$parts = mankai_conv_merge_move_participants( $source_id, $target_id, $moved['seq_map'] );
	if ( is_wp_error( $parts ) ) {
		return $parts;
	}

	$events = mankai_conv_merge_move_events( $source_id, $target_id );
	if ( is_wp_error( $events ) ) {
		return $events;
	}

	$cards = mankai_conv_merge_move_action_cards( $source_id, $target_id );
	if ( is_wp_error( $cards ) ) {
		return $cards;
	}

	$atts = mankai_conv_merge_repoint_attachments( $source_id, $target_id );
	if ( is_wp_error( $atts ) ) {
		return $atts;
	}

	$tokens = mankai_conv_merge_revoke_source_tokens( $source_id, $target_id );
	if ( is_wp_error( $tokens ) ) {
		return $tokens;
	}

	$marked = mankai_conv_merge_mark_source( $source_id, $target_id );
	if ( is_wp_error( $marked ) ) {
		return $marked;
	}

	$refreshed = mankai_conv_merge_refresh_target( $target_id, absint( $target['cards_version'] ?? 0 ) );
	if ( is_wp_error( $refreshed ) ) {
		return $refreshed;
	}

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$target_id,
			'conversation_merged',
			array(
				'source_id'     => $source_id,
				'target_id'     => $target_id,
				'message_count' => $moved['count'],
			),
			array( 'actor_type' => 'system' )
		);
	}

	/**
	 * Fires after two conversations have been merged.
	 *
	 * @param int $source_id Tombstone conversation ID.
	 * @param int $target_id Live conversation ID.
	 * @param int $count     Messages moved.
	 */
	do_action( 'mankai_conversation_merged', $source_id, $target_id, $moved['count'] );

	return true;
}

/**
 * Load a conversation row including merged tombstones.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_merge_load( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return null;
	}
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $conversation_id ),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Move every source message onto the target with a newly allocated seq.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return array{seq_map: array<int,int>, count: int}|WP_Error
 */
function mankai_conv_merge_move_messages( $source_id, $target_id ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_allocate_seq' ) ) {
		return new WP_Error( 'cp_conv_merge_seq', __( 'Could not allocate message sequence numbers.', 'mankai-crm' ) );
	}

	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY seq ASC, id ASC",
			$source_id
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		return new WP_Error( 'cp_conv_merge_message', __( 'Could not move a message. The merge was cancelled.', 'mankai-crm' ) );
	}

	$seq_map = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'cp_conv_merge_message', __( 'Could not move a message. The merge was cancelled.', 'mankai-crm' ) );
		}
		$message_id = absint( $row['id'] ?? 0 );
		$old_seq    = absint( $row['seq'] ?? 0 );
		if ( ! $message_id ) {
			return new WP_Error( 'cp_conv_merge_message', __( 'Could not move a message. The merge was cancelled.', 'mankai-crm' ) );
		}

		$new_seq = (int) mankai_conv_allocate_seq( $target_id );
		if ( $new_seq <= 0 ) {
			return new WP_Error( 'cp_conv_merge_seq', __( 'Could not allocate message sequence numbers.', 'mankai-crm' ) );
		}

		$uuid = (string) ( $row['client_msg_uuid'] ?? '' );
		if ( mankai_conv_merge_uuid_taken( $target_id, $uuid, $message_id ) ) {
			$uuid = mankai_conv_merge_fresh_uuid( $target_id, $message_id );
			if ( '' === $uuid ) {
				return new WP_Error( 'cp_conv_merge_message', __( 'Could not move a message. The merge was cancelled.', 'mankai-crm' ) );
			}
		}

		$updated = $wpdb->update(
			$table,
			array(
				'conversation_id'        => $target_id,
				'seq'                    => $new_seq,
				'origin_conversation_id' => $source_id,
				'origin_seq'             => $old_seq,
				'client_msg_uuid'        => substr( $uuid, 0, 36 ),
			),
			array( 'id' => $message_id ),
			array( '%d', '%d', '%d', '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			return new WP_Error( 'cp_conv_merge_message', __( 'Could not move a message. The merge was cancelled.', 'mankai-crm' ) );
		}

		$seq_map[ $old_seq ] = $new_seq;
	}

	return array(
		'seq_map' => $seq_map,
		'count'   => count( $rows ),
	);
}

/**
 * Whether `$uuid` already exists on the target conversation.
 *
 * @param int    $target_id  Target conversation ID.
 * @param string $uuid       Client message uuid.
 * @param int    $except_id  Message id being moved (never a match on the target yet).
 * @return bool
 */
function mankai_conv_merge_uuid_taken( $target_id, $uuid, $except_id ) {
	global $wpdb;

	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$found = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE conversation_id = %d AND client_msg_uuid = %s AND id <> %d LIMIT 1",
			absint( $target_id ),
			(string) $uuid,
			absint( $except_id )
		)
	);
	return absint( $found ) > 0;
}

/**
 * Allocate a uuid that is free on the target conversation.
 *
 * @param int $target_id Target conversation ID.
 * @param int $except_id Message id being moved.
 * @return string Empty when a free uuid could not be minted.
 */
function mankai_conv_merge_fresh_uuid( $target_id, $except_id ) {
	for ( $i = 0; $i < 8; $i++ ) {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			$uuid = wp_generate_uuid4();
		} else {
			$uuid = sprintf( '%s-%s', uniqid( '', true ), (string) wp_rand( 1000, 9999 ) );
		}
		$uuid = substr( (string) $uuid, 0, 36 );
		if ( '' !== $uuid && ! mankai_conv_merge_uuid_taken( $target_id, $uuid, $except_id ) ) {
			return $uuid;
		}
	}
	return '';
}

/**
 * Move participants, merging duplicate parties onto the target row.
 *
 * @param int            $source_id Source conversation ID.
 * @param int            $target_id Target conversation ID.
 * @param array<int,int> $seq_map   Source seq => newly allocated target seq.
 * @return true|WP_Error
 */
function mankai_conv_merge_move_participants( $source_id, $target_id, array $seq_map ) {
	global $wpdb;

	$table = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$source_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id ASC", $source_id ),
		ARRAY_A
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$target_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id ASC", $target_id ),
		ARRAY_A
	);
	if ( ! is_array( $source_rows ) || ! is_array( $target_rows ) ) {
		return new WP_Error( 'cp_conv_merge_participant', __( 'Could not move the participants.', 'mankai-crm' ) );
	}

	$target_by_key = array();
	foreach ( $target_rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$target_by_key[ mankai_conv_merge_party_key( $row ) ] = $row;
	}

	$now = gmdate( 'Y-m-d H:i:s' );
	foreach ( $source_rows as $row ) {
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'cp_conv_merge_participant', __( 'Could not move the participants.', 'mankai-crm' ) );
		}
		$key      = mankai_conv_merge_party_key( $row );
		$existing = $target_by_key[ $key ] ?? null;
		if ( ! is_array( $existing ) ) {
			$existing = mankai_conv_merge_matching_client_row( $row, $target_rows );
		}
		$translated = mankai_conv_merge_translate_read_seq( absint( $row['last_read_seq'] ?? 0 ), $seq_map );

		if ( is_array( $existing ) ) {
			$target_read = absint( $existing['last_read_seq'] ?? 0 );
			// Keep the target cursor. Translated source seqs are newly
			// allocated and would skip unread target messages if max()'d.
			$merged_read = $target_read;
			$seen        = mankai_conv_merge_later_datetime( $existing['last_seen_at'] ?? null, $row['last_seen_at'] ?? null );
			$fields      = array(
				'last_read_seq' => $merged_read,
				'last_seen_at'  => $seen,
			);
			$formats     = array( '%d', '%s' );
			if ( $merged_read > $target_read ) {
				$fields['last_read_at'] = $now;
				$formats[]              = '%s';
			}
			$updated = $wpdb->update(
				$table,
				$fields,
				array( 'id' => absint( $existing['id'] ) ),
				$formats,
				array( '%d' )
			);
			if ( false === $updated ) {
				return new WP_Error( 'cp_conv_merge_participant', __( 'Could not move the participants.', 'mankai-crm' ) );
			}

			// Leave the source row on the tombstone so author_participant_id
			// values on moved messages keep resolving. Mark it revoked.
			$revoked = $wpdb->update(
				$table,
				array( 'revoked_at' => $now ),
				array( 'id' => absint( $row['id'] ) ),
				array( '%s' ),
				array( '%d' )
			);
			if ( false === $revoked ) {
				return new WP_Error( 'cp_conv_merge_participant', __( 'Could not move the participants.', 'mankai-crm' ) );
			}
			continue;
		}

		$updated = $wpdb->update(
			$table,
			array(
				'conversation_id' => $target_id,
				'last_read_seq'   => $translated,
			),
			array( 'id' => absint( $row['id'] ) ),
			array( '%d', '%d' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			return new WP_Error( 'cp_conv_merge_participant', __( 'Could not move the participants.', 'mankai-crm' ) );
		}
	}

	return true;
}

/**
 * Identity key matching UNIQUE `conv_party`.
 *
 * @param array<string,mixed> $row Participant row.
 * @return string
 */
function mankai_conv_merge_party_key( array $row ) {
	return (string) ( $row['party_type'] ?? '' ) . "\0" . (string) ( $row['email_hash'] ?? '' ) . "\0" . (string) absint( $row['user_id'] ?? 0 );
}

/**
 * Same person on the target under a different (hash, user_id) key.
 *
 * Anonymous widget rows (user_id=0, empty hash) must join the identified
 * client row instead of remaining a second participant.
 *
 * @param array<string,mixed>             $source_row  Source participant.
 * @param array<int, array<string,mixed>> $target_rows Target participants.
 * @return array<string,mixed>|null
 */
function mankai_conv_merge_matching_client_row( array $source_row, array $target_rows ) {
	if ( 'client' !== (string) ( $source_row['party_type'] ?? '' ) ) {
		return null;
	}
	$contact = absint( $source_row['contact_id'] ?? 0 );
	$hash    = (string) ( $source_row['email_hash'] ?? '' );
	$user_id = absint( $source_row['user_id'] ?? 0 );
	foreach ( $target_rows as $row ) {
		if ( ! is_array( $row ) || 'client' !== (string) ( $row['party_type'] ?? '' ) || ! empty( $row['revoked_at'] ) ) {
			continue;
		}
		if ( $contact && absint( $row['contact_id'] ?? 0 ) === $contact ) {
			return $row;
		}
		if ( $user_id && absint( $row['user_id'] ?? 0 ) === $user_id ) {
			return $row;
		}
		if ( $hash && (string) ( $row['email_hash'] ?? '' ) === $hash ) {
			return $row;
		}
		if ( ! $user_id && '' === $hash && ! $contact ) {
			return $row;
		}
	}
	return null;
}

/**
 * The later of two UTC datetimes. Null/empty loses.
 *
 * @param mixed $left  Datetime or null.
 * @param mixed $right Datetime or null.
 * @return string|null
 */
function mankai_conv_merge_later_datetime( $left, $right ) {
	$left  = is_string( $left ) && '' !== $left ? $left : '';
	$right = is_string( $right ) && '' !== $right ? $right : '';
	if ( '' === $left ) {
		return '' === $right ? null : $right;
	}
	if ( '' === $right ) {
		return $left;
	}
	return strcmp( $left, $right ) >= 0 ? $left : $right;
}

/**
 * Translate a source read cursor onto the newly allocated target seqs.
 *
 * @param int            $last_read_seq Source last_read_seq.
 * @param array<int,int> $seq_map       Source seq => target seq, in source order.
 * @return int
 */
function mankai_conv_merge_translate_read_seq( $last_read_seq, array $seq_map ) {
	$last_read_seq = absint( $last_read_seq );
	if ( $last_read_seq <= 0 || array() === $seq_map ) {
		return 0;
	}
	$translated = 0;
	foreach ( $seq_map as $old_seq => $new_seq ) {
		if ( (int) $old_seq <= $last_read_seq ) {
			$translated = (int) $new_seq;
		}
	}
	return $translated;
}

/**
 * Repoint audit rows from the source onto the target.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_move_events( $source_id, $target_id ) {
	global $wpdb;

	$table = mankai_conv_events_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET conversation_id = %d WHERE conversation_id = %d",
			absint( $target_id ),
			absint( $source_id )
		)
	);
	if ( false === $updated ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Repoint action cards when that table exists. Attachments follow message_id.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_move_action_cards( $source_id, $target_id ) {
	global $wpdb;

	$cards = $wpdb->prefix . 'mankai_conversation_action_cards';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cards ) );
	if ( $exists !== $cards ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$cards} SET conversation_id = %d WHERE conversation_id = %d",
			absint( $target_id ),
			absint( $source_id )
		)
	);
	if ( false === $updated ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Move live source access tokens onto the target so email links still work.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Live conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_revoke_source_tokens( $source_id, $target_id = 0 ) {
	global $wpdb;

	$table     = mankai_conv_tokens_table();
	$source_id = absint( $source_id );
	$target_id = absint( $target_id );
	if ( $target_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET conversation_id = %d WHERE conversation_id = %d AND revoked_at IS NULL",
				$target_id,
				$source_id
			)
		);
	} else {
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET revoked_at = %s WHERE conversation_id = %d AND revoked_at IS NULL",
				$now,
				$source_id
			)
		);
	}
	if ( false === $updated ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Tombstone the source row. Do not delete it — old email links must resolve.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_mark_source( $source_id, $target_id ) {
	global $wpdb;

	$table = mankai_conv_table();
	$now   = gmdate( 'Y-m-d H:i:s' );
	// visitor_uuid must be SQL NULL (not '') so the UNIQUE key stays valid.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table}
			 SET merged_into_conversation_id = %d,
			     status = 'archived',
			     deleted_at = %s,
			     visitor_uuid = NULL,
			     updated_at = %s
			 WHERE id = %d",
			absint( $target_id ),
			$now,
			$now,
			absint( $source_id )
		)
	);
	if ( false === $updated ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Recompute target activity columns after the move.
 *
 * @param int $target_id     Target conversation ID.
 * @param int $cards_version Cards version before the merge.
 * @return true|WP_Error
 */
function mankai_conv_merge_refresh_target( $target_id, $cards_version ) {
	global $wpdb;

	$msgs = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT author_type, created_at FROM {$msgs} WHERE conversation_id = %d AND deleted_at IS NULL",
			absint( $target_id )
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}

	$last_message_at = null;
	$last_client_at  = null;
	$last_staff_at   = null;
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$at = (string) ( $row['created_at'] ?? '' );
		if ( '' === $at ) {
			continue;
		}
		$last_message_at = mankai_conv_merge_later_datetime( $last_message_at, $at );
		$author          = (string) ( $row['author_type'] ?? '' );
		if ( 'client' === $author ) {
			$last_client_at = mankai_conv_merge_later_datetime( $last_client_at, $at );
		} elseif ( 'staff' === $author ) {
			$last_staff_at = mankai_conv_merge_later_datetime( $last_staff_at, $at );
		}
	}

	$now     = gmdate( 'Y-m-d H:i:s' );
	$updated = $wpdb->update(
		mankai_conv_table(),
		array(
			'last_message_at' => $last_message_at,
			'last_client_at'  => $last_client_at,
			'last_staff_at'   => $last_staff_at,
			'cards_version'   => absint( $cards_version ) + 1,
			'updated_at'      => $now,
		),
		array( 'id' => absint( $target_id ) ),
		array( '%s', '%s', '%s', '%d', '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}
	return true;
}

require_once __DIR__ . '/merge-invariants.php';
