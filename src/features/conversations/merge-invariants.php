<?php
/**
 * Merge dry-run and attachment re-pointing (CONTRACTS.md §1.5).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from helpers.

/**
 * Project merge invariants without writing. Blockers refuse the merge.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return array{ok:bool,blocked:bool,blockers:string[],source_messages:int,target_messages:int,projected_messages:int,target_last_seq:int,projected_seq_max:int,seq_collision:bool,orphaned_attachments:int,cards:int,source_tokens:int}
 */
function mankai_conv_merge_dry_run( $source_id, $target_id ) {
	global $wpdb;

	$source_id = absint( $source_id );
	$target_id = absint( $target_id );
	$out       = array(
		'ok'                   => true,
		'blocked'              => false,
		'blockers'             => array(),
		'source_messages'      => 0,
		'target_messages'      => 0,
		'projected_messages'   => 0,
		'target_last_seq'      => 0,
		'projected_seq_max'    => 0,
		'seq_collision'        => false,
		'orphaned_attachments' => 0,
		'cards'                => 0,
		'source_tokens'        => 0,
	);

	if ( $source_id <= 0 || $target_id <= 0 || $source_id === $target_id ) {
		$out['ok']         = false;
		$out['blocked']    = true;
		$out['blockers'][] = 'invalid_ids';
		return $out;
	}

	$source = function_exists( 'mankai_conv_merge_load' ) ? mankai_conv_merge_load( $source_id ) : null;
	$target = function_exists( 'mankai_conv_merge_load' ) ? mankai_conv_merge_load( $target_id ) : null;
	if ( ! is_array( $source ) || ! is_array( $target ) ) {
		$out['ok']         = false;
		$out['blocked']    = true;
		$out['blockers'][] = 'missing_conversation';
		return $out;
	}
	if ( absint( $source['merged_into_conversation_id'] ?? 0 ) > 0 || absint( $target['merged_into_conversation_id'] ?? 0 ) > 0 ) {
		$out['ok']         = false;
		$out['blocked']    = true;
		$out['blockers'][] = 'already_merged';
		return $out;
	}

	$msgs = function_exists( 'mankai_conv_messages_table' ) ? mankai_conv_messages_table() : '';
	if ( '' === $msgs || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		$out['ok']         = false;
		$out['blocked']    = true;
		$out['blockers'][] = 'store';
		return $out;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$source_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT id, seq, attachment_count, ctx_extra FROM {$msgs} WHERE conversation_id = %d ORDER BY seq ASC, id ASC", $source_id ),
		ARRAY_A
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$target_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT id, seq, attachment_count, ctx_extra FROM {$msgs} WHERE conversation_id = %d ORDER BY seq ASC, id ASC", $target_id ),
		ARRAY_A
	);
	if ( ! is_array( $source_rows ) || ! is_array( $target_rows ) ) {
		$out['ok']         = false;
		$out['blocked']    = true;
		$out['blockers'][] = 'message_loss';
		return $out;
	}

	$out['source_messages']    = count( $source_rows );
	$out['target_messages']    = count( $target_rows );
	$out['projected_messages'] = $out['source_messages'] + $out['target_messages'];

	$target_seqs = array();
	$max_target  = 0;
	foreach ( $target_rows as $row ) {
		$seq = absint( $row['seq'] ?? 0 );
		if ( $seq ) {
			$target_seqs[ $seq ] = true;
			if ( $seq > $max_target ) {
				$max_target = $seq;
			}
		}
	}
	$last_seq                 = absint( $target['last_seq'] ?? 0 );
	$out['target_last_seq']   = max( $last_seq, $max_target );
	$out['projected_seq_max'] = $out['target_last_seq'] + $out['source_messages'];

	$cursor = $out['target_last_seq'];
	for ( $i = 0; $i < $out['source_messages']; $i++ ) {
		++$cursor;
		if ( isset( $target_seqs[ $cursor ] ) ) {
			$out['seq_collision'] = true;
		}
	}
	if ( $last_seq < $max_target ) {
		$out['seq_collision'] = true;
	}

	foreach ( $source_rows as $row ) {
		$count = absint( $row['attachment_count'] ?? 0 );
		$ids   = mankai_conv_merge_attachment_ids_from_row( $row );
		if ( $count > 0 && array() === $ids ) {
			$out['orphaned_attachments'] += $count;
		}
		foreach ( $ids as $aid ) {
			if ( function_exists( 'get_post_meta' ) ) {
				$cid = absint( get_post_meta( $aid, '_mankai_conv_conversation_id', true ) );
				if ( $cid && $cid !== $source_id && $cid !== $target_id ) {
					++$out['orphaned_attachments'];
				}
			}
		}
	}

	$cards = $wpdb->prefix . 'mankai_conversation_action_cards';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cards ) );
	if ( $exists === $cards ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['cards'] = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE conversation_id = %d", $source_id )
		);
	}

	$tokens = function_exists( 'mankai_conv_tokens_table' ) ? mankai_conv_tokens_table() : '';
	if ( '' !== $tokens ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['source_tokens'] = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$tokens} WHERE conversation_id = %d AND revoked_at IS NULL", $source_id )
		);
	}

	if ( $out['seq_collision'] ) {
		$out['blockers'][] = 'sequence_collision';
	}
	if ( $out['orphaned_attachments'] > 0 ) {
		$out['blockers'][] = 'orphaned_attachment';
	}
	if ( $out['projected_messages'] !== ( $out['source_messages'] + $out['target_messages'] ) ) {
		$out['blockers'][] = 'message_loss';
	}

	if ( $out['blockers'] ) {
		$out['ok']      = false;
		$out['blocked'] = true;
	}

	return $out;
}

/**
 * Attachment IDs recorded on a message row.
 *
 * @param array<string,mixed> $row Message row.
 * @return int[]
 */
function mankai_conv_merge_attachment_ids_from_row( array $row ) {
	$raw = $row['ctx_extra'] ?? '';
	if ( is_string( $raw ) && '' !== $raw ) {
		$decoded = json_decode( $raw, true );
		$raw     = is_array( $decoded ) ? $decoded : array();
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$ids = array();
	foreach ( (array) ( $raw['attachments'] ?? array() ) as $item ) {
		$id = is_array( $item ) ? absint( $item['id'] ?? $item['attachment_id'] ?? 0 ) : absint( $item );
		if ( $id ) {
			$ids[] = $id;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Keep source attachments authorized for the target conversation.
 *
 * Called after messages have moved, so they already sit on `$target_id`.
 *
 * @param int $source_id Source conversation ID.
 * @param int $target_id Target conversation ID.
 * @return true|WP_Error
 */
function mankai_conv_merge_repoint_attachments( $source_id, $target_id ) {
	global $wpdb;

	$source_id = absint( $source_id );
	$target_id = absint( $target_id );
	if ( ! $source_id || ! $target_id ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}

	$msgs = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT ctx_extra, attachment_count FROM {$msgs} WHERE conversation_id = %d", $target_id ),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		return new WP_Error( 'cp_conv_merge_store', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'update_post_meta' ) || ! function_exists( 'get_post_meta' ) ) {
		return true;
	}

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		foreach ( mankai_conv_merge_attachment_ids_from_row( $row ) as $aid ) {
			$cid = absint( get_post_meta( $aid, '_mankai_conv_conversation_id', true ) );
			if ( $cid === $source_id ) {
				update_post_meta( $aid, '_mankai_conv_conversation_id', $target_id );
			}
		}
	}

	return true;
}
