<?php
/**
 * Conversation lifecycle: how a thread ends, and how it comes back.
 *
 * One rule decides everything. A thread with no known email (identity_state
 * 'anonymous') is a guest chat: ending it ARCHIVES it, it can never be reopened,
 * and the guest starts a fresh chat instead. A thread with an email, verified or
 * not, belongs to a lead or client: ending it CLOSES it, staff can reopen it,
 * and it is never archived. The rule is read at the moment the thread ends, so a
 * guest who typed their email mid-chat is already treated as a lead.
 *
 * Closed and archived threads are read-only. That is enforced inside
 * mankai_conv_post_message(), not only in the UI.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- queries
// interpolate only table names built from $wpdb->prefix; values use prepare().

/** A guest chat with no activity for this long is archived automatically. */
if ( ! defined( 'MANKAI_CONV_ABANDON_AFTER' ) ) {
	define( 'MANKAI_CONV_ABANDON_AFTER', defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
}

/**
 * Whether a conversation is a guest chat (no email on file).
 *
 * @param array<string,mixed>|null $conv Conversation row.
 * @return bool
 */
function mankai_conv_is_guest_chat( $conv ) {
	return is_array( $conv ) && 'anonymous' === (string) ( $conv['identity_state'] ?? '' );
}

/**
 * The status a conversation takes when it ends.
 *
 * @param array<string,mixed> $conv Conversation row.
 * @return string archived|closed
 */
function mankai_conv_end_status_for( array $conv ) {
	return mankai_conv_is_guest_chat( $conv ) ? 'archived' : 'closed';
}

/**
 * End an open conversation: archive a guest chat, close anything else.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $actor_type      staff|client|system.
 * @param int    $actor_id        Acting user; 0 for visitors and the system.
 * @return string The new status, or '' when nothing changed.
 */
function mankai_conv_end( $conversation_id, $actor_type = 'staff', $actor_id = 0 ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) || ! function_exists( 'mankai_conv_set_status' ) ) {
		return '';
	}

	$conv = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conv ) ) {
		return '';
	}

	$current = (string) ( $conv['status'] ?? '' );
	$target  = mankai_conv_end_status_for( $conv );

	/*
	 * An open thread ends normally. A guest chat sitting in 'closed' may also end:
	 * guests are never meant to be closed, but a thread closed by the
	 * pre-lifecycle code can still be, and leaving it there let the guest reopen
	 * an old chat instead of getting a fresh one.
	 */
	$ends_open         = 'open' === $current;
	$heals_guest_close = 'closed' === $current && 'archived' === $target;
	if ( ! $ends_open && ! $heals_guest_close ) {
		return '';
	}
	if ( ! mankai_conv_set_status( $conversation_id, $target, absint( $actor_id ) ) ) {
		return '';
	}

	$wpdb->update(
		mankai_conv_table(),
		// A healed closed guest chat keeps the time it actually ended.
		array( 'ended_at' => ( $heals_guest_close && ! empty( $conv['ended_at'] ) ) ? (string) $conv['ended_at'] : gmdate( 'Y-m-d H:i:s' ) ),
		array( 'id' => $conversation_id ),
		array( '%s' ),
		array( '%d' )
	);

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'conversation_ended',
			array(
				'status' => $target,
				'by'     => sanitize_key( (string) $actor_type ),
			),
			array(
				'actor_type' => (string) $actor_type,
				'actor_id'   => absint( $actor_id ),
			)
		);
	}

	return $target;
}

/**
 * Reopen a closed conversation. Archived guest chats cannot be reopened.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $actor_type      staff|client|system.
 * @param int    $actor_id        Acting user; 0 for visitors.
 * @return bool True when the thread is now open.
 */
function mankai_conv_reopen( $conversation_id, $actor_type = 'staff', $actor_id = 0 ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) || ! function_exists( 'mankai_conv_set_status' ) ) {
		return false;
	}

	$conv = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conv ) || 'closed' !== (string) ( $conv['status'] ?? '' ) ) {
		return false;
	}
	// Guest chats never come back; a guest who wants to talk again gets a new chat.
	if ( mankai_conv_is_guest_chat( $conv ) ) {
		return false;
	}

	if ( ! mankai_conv_set_status( $conversation_id, 'open', absint( $actor_id ) ) ) {
		return false;
	}

	$wpdb->update(
		mankai_conv_table(),
		array( 'ended_at' => null ),
		array( 'id' => $conversation_id ),
		array( '%s' ),
		array( '%d' )
	);

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'conversation_reopened',
			array( 'by' => sanitize_key( (string) $actor_type ) ),
			array(
				'actor_type' => (string) $actor_type,
				'actor_id'   => absint( $actor_id ),
			)
		);
	}

	return true;
}

/**
 * Free an archived guest chat's visitor id so that guest can start a new chat.
 *
 * The visitor_uuid column is UNIQUE, so while the old thread holds it the guest cannot have
 * another. It is released only when they ask for a new chat, never at archive
 * time: that is what lets a returning guest still see the chat that ended.
 * Written as SQL NULL, never '', the same way merge tombstones do it.
 *
 * @param int $conversation_id Conversation ID.
 * @return bool True when the thread was an archived guest chat.
 */
function mankai_conv_release_visitor( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) ) {
		return false;
	}

	$conv = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conv ) || 'archived' !== (string) ( $conv['status'] ?? '' ) ) {
		return false;
	}

	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET visitor_uuid = NULL, updated_at = %s WHERE id = %d AND status = 'archived'",
			gmdate( 'Y-m-d H:i:s' ),
			$conversation_id
		)
	);

	return true;
}

/**
 * Archive guest chats that went quiet without anyone ending them.
 *
 * Measured from the last message by either side, so a staff reply still gets a
 * full day to be seen before the chat is filed away. Also sweeps up any guest
 * chat left 'closed' by older code, whatever its age.
 *
 * @param int $limit Most chats to archive in one pass.
 * @return int Chats archived.
 */
function mankai_conv_auto_archive_abandoned( $limit = 50 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$limit  = max( 1, min( 500, absint( $limit ) ) );
	$table  = mankai_conv_table();
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - (int) MANKAI_CONV_ABANDON_AFTER );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE identity_state = 'anonymous'
			   AND merged_into_conversation_id = 0 AND deleted_at IS NULL
			   AND (
				status = 'closed'
				OR ( status = 'open' AND last_message_at IS NOT NULL AND last_message_at <= %s )
			   )
			 ORDER BY last_message_at ASC
			 LIMIT %d",
			$cutoff,
			$limit
		)
	);

	$archived = 0;
	foreach ( (array) $ids as $id ) {
		if ( 'archived' === mankai_conv_end( absint( $id ), 'system', 0 ) ) {
			++$archived;
		}
	}

	return $archived;
}
