<?php
/**
 * A window onto a conversation's messages, counted from the newest.
 *
 * The reader mankai_conv_get_messages() reads forward from a sequence number (the live thread polls with it), so its
 * first page of a long conversation is the OLDEST messages. A screen that opens on the newest messages and lets the
 * person page back (the phone app's thread, with its "Load older messages") needs the other end: the newest few, and
 * then the few before them. This works out which sequence numbers those are and asks mankai_conv_get_messages() for
 * them, so it adds no query of its own.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The newest messages of a conversation, or the newest before a given one, oldest first.
 *
 * A window spans at most `limit` sequence numbers, so a page is shorter when messages in that span were deleted (or,
 * for a client audience, are notes). Audience is explicit and defaults to the restrictive case, as in
 * mankai_conv_get_messages(): internal notes (`kind='note'`) are staff-only and never come back for a client audience.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            audience ('client'|'staff'), before_seq (only messages with a lower seq; 0 = from
 *                                             the newest), limit (1 to 100, default 50).
 * @return array{rows: array<int, array<string,mixed>>, has_more: bool} The rows in reading order (oldest first) and whether
 *                                             older messages remain.
 */
function mankai_conv_get_messages_window( $conversation_id, array $args = array() ) {
	$empty        = array(
		'rows'     => array(),
		'has_more' => false,
	);
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( absint( $conversation_id ) ) : null;
	if ( null === $conversation || ! function_exists( 'mankai_conv_get_messages' ) ) {
		return $empty;
	}

	$audience   = ( isset( $args['audience'] ) && 'staff' === $args['audience'] ) ? 'staff' : 'client';
	$before_seq = absint( $args['before_seq'] ?? 0 );
	$limit      = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );

	// The window is the sequence numbers in ( $lower, $upper ].
	$upper = $before_seq ? $before_seq - 1 : absint( $conversation['last_seq'] ?? 0 );
	if ( $upper < 1 ) {
		return $empty;
	}
	$lower = max( 0, $upper - $limit );

	$rows = mankai_conv_get_messages(
		absint( $conversation_id ),
		array(
			'audience'  => $audience,
			'after_seq' => $lower,
			'limit'     => 100,
		)
	);
	$rows = array_values(
		array_filter(
			is_array( $rows ) ? $rows : array(),
			static function ( $row ) use ( $upper ) {
				return is_array( $row ) && absint( $row['seq'] ?? 0 ) <= $upper;
			}
		)
	);

	// Older messages remain when the conversation's first visible message is at or below the window's lower edge.
	$has_more = false;
	if ( $lower > 0 ) {
		$first    = mankai_conv_get_messages(
			absint( $conversation_id ),
			array(
				'audience'  => $audience,
				'after_seq' => 0,
				'limit'     => 1,
			)
		);
		$has_more = ! empty( $first[0] ) && absint( $first[0]['seq'] ?? 0 ) <= $lower;
	}

	return array(
		'rows'     => $rows,
		'has_more' => $has_more,
	);
}
