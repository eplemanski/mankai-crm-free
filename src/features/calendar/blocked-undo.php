<?php
/**
 * Removing a block of time from the calendar, and taking it back (src/shared/undo-delete.php).
 *
 * A block is one row in the blocked-time table. Delete removes it at once, as it always did: from that moment the
 * calendar, the booking page, the quick-slot lists and every availability check no longer see it, so the time is free
 * (the delete is meant to free it). The row, with its id and its created time, is kept in the undo record. Undo writes it
 * back as it was, through the same overlap check a new block goes through (mankai_cal_add_blocked_time_guarded(), under
 * the booking page's lock for the days it covers): if a session was booked in that time meanwhile, Undo refuses and says
 * which one, and the block stays removed. Nothing is sent to anyone by a block delete or its Undo.
 *
 * Only asked for by the desktop calendar (it sends `undo=1`); the phone app removes a block the way it always did.
 *
 * Needs the permission the delete needed (manage_options).
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_cal_blocked_undo_kinds' );

/**
 * Add the blocked-time kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_cal_blocked_undo_kinds( $kinds ) {
	$kinds['blocked_time'] = array( 'restore' => 'mankai_cal_blocked_undo_restore' );
	return $kinds;
}

/**
 * Remove a block for staff and, where asked and where undo works, keep it for an Undo.
 *
 * @param int  $id        Blocked-time row ID.
 * @param bool $with_undo Whether the caller can offer Undo.
 * @return array{message:string,undo:array<string,mixed>|null} The answer: the message and the Undo offer (null: the row was already gone, undo was not asked for, or the site keeps no trash).
 */
function mankai_cal_blocked_delete_with_undo( $id, $with_undo ) {
	global $wpdb;
	$id  = absint( $id );
	$row = $with_undo && mankai_undo_available() ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', mankai_cal_get_blocked_table(), $id ), ARRAY_A ) : null;
	mankai_cal_delete_blocked_time( $id );
	return array(
		'message' => __( 'Block removed.', 'mankai-crm' ),
		'undo'    => is_array( $row ) ? mankai_undo_register( 'blocked_time', array( $id ), $row, __( 'Block removed', 'mankai-crm' ) ) : null,
	);
}

/**
 * Put a removed block back as it was, unless a session now sits in its time.
 *
 * @param array<string,mixed> $record The undo record: ids (the block's) and snapshot (its row).
 * @return array<string,mixed>|WP_Error
 */
function mankai_cal_blocked_undo_restore( array $record ) {
	$row = (array) $record['snapshot'];
	if ( empty( $row['id'] ) || empty( $row['start_date'] ) ) {
		return new WP_Error( 'undo_missing', __( 'This can’t be undone anymore.', 'mankai-crm' ) );
	}
	$write = static function () use ( $row ) {
		return mankai_cal_blocked_undo_insert( $row );
	};
	$saved = mankai_cal_add_blocked_time_guarded( $row, $write );
	if ( is_wp_error( $saved ) ) {
		/* translators: %s: why the block cannot come back, e.g. which session is booked in that time. */
		return new WP_Error( 'undo_blocked', sprintf( __( 'Can’t undo. %s', 'mankai-crm' ), $saved->get_error_message() ), array( 'code' => (string) $saved->get_error_code() ) );
	}
	if ( ! $saved ) {
		return new WP_Error( 'undo_failed', __( 'Couldn’t restore it. Nothing was changed.', 'mankai-crm' ) );
	}
	return array( 'message' => __( 'Block restored.', 'mankai-crm' ) );
}

/**
 * Write a removed block's row back with its own id and created time.
 *
 * @param array<string,mixed> $row The row as it was stored.
 * @return int|false The block's id, or false when a row with that id exists or the insert failed.
 */
function mankai_cal_blocked_undo_insert( array $row ) {
	global $wpdb;
	$table = mankai_cal_get_blocked_table();
	if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $table, (int) $row['id'] ) ) ) {
		return false;
	}
	$done = $wpdb->insert( $table, $row );
	return $done ? (int) $row['id'] : false;
}
