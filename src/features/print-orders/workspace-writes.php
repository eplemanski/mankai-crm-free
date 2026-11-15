<?php
/**
 * Print Shop workspace - the writes its admin-ajax handlers and the browser-drawn screen share: a fulfillment flag
 * (rush, problem, archived), a side panel's fields (tracking, shipping address, problem note) and the order's
 * internal notes. Each handler checks its nonce and the person, then calls these; the browser-drawn screen's writes
 * (src/app/resources/print-orders.php) call the same functions with the fields it was sent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The print order view's questions and messages, as cp-workspace.js gets them (its i18n) and the browser-drawn
 * screen gets them (its `strings`).
 *
 * @return array<string,string>
 */
function mankai_workspace_porders_script_strings() {
	return array(
		/* translators: %s: status the print order was moved to. */
		'porderStaged'       => __( 'Order moved to %s.', 'mankai-crm' ),
		'porderCancelTitle'  => __( 'Cancel order', 'mankai-crm' ),
		'porderCancelMsg'    => __( 'Cancel this print order? The payment record is kept; refunds are handled in your payment gateway.', 'mankai-crm' ),
		'porderCancel'       => __( 'Cancel order', 'mankai-crm' ),
		'porderProblemTitle' => __( 'Flag a problem', 'mankai-crm' ),
		'porderProblemMsg'   => __( 'What went wrong with this order?', 'mankai-crm' ),
		'porderProblemPh'    => __( 'Reprint needed, damaged in transit…', 'mankai-crm' ),
		'porderProblemSave'  => __( 'Flag order', 'mankai-crm' ),
	);
}

/**
 * The side panels' save messages, as print-order-panels.js gets them and the browser-drawn screen gets them.
 *
 * @return array<string,string>
 */
function mankai_portal_print_order_panel_words() {
	return array(
		'saved'   => __( 'Saved', 'mankai-crm' ),
		'updated' => __( 'Order updated.', 'mankai-crm' ),
		'failed'  => __( 'Save failed.', 'mankai-crm' ),
		'error'   => __( 'Error', 'mankai-crm' ),
		'network' => __( 'Network error.', 'mankai-crm' ),
	);
}

/**
 * The fields each side panel saves, by panel.
 *
 * @return array<string,string[]>
 */
function mankai_workspace_porders_panel_fields() {
	return array(
		'tracking' => array( 'cp_pof_tracking_url', 'cp_pof_tracking_note' ),
		'shipping' => array( 'cp_pof_addr_line1', 'cp_pof_addr_line2', 'cp_pof_addr_city', 'cp_pof_addr_state', 'cp_pof_addr_zip', 'cp_pof_addr_country' ),
		'problem'  => array( 'cp_pof_problem_note' ),
	);
}

/**
 * A side panel's fields from the request its form posted (the caller verified the nonce). The tracking value is
 * unslashed only: mankai_workspace_porders_persist_tracking() keeps an http(s) link through esc_url_raw() and
 * anything else through sanitize_text_field().
 *
 * @param string $panel tracking | shipping | problem.
 * @return array<string,string>
 */
function mankai_workspace_porders_panel_post( $panel ) {
	$out = array();
	foreach ( mankai_workspace_porders_panel_fields()[ $panel ] ?? array() as $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- panel AJAX / workspace save verified the nonce.
		if ( 'cp_pof_tracking_url' === $field ) {
			$out[ $field ] = isset( $_POST[ $field ] ) ? trim( (string) wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized where it is saved: esc_url_raw() for an http(s) link, else sanitize_text_field().
		} else {
			$out[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		}
		// phpcs:enable
	}
	return $out;
}

/**
 * Turns a fulfillment flag on or off, logs it and drops the list's cached counts and rows. Turning the problem flag
 * on keeps a note when one is given; turning it off removes the note.
 *
 * @param int    $pid  Order ID.
 * @param string $flag rush | problem | archived.
 * @param bool   $on   On.
 * @param string $note The problem note (problem only).
 * @return array{flag:string,value:int}|WP_Error
 */
function mankai_workspace_porders_set_flag( $pid, $flag, $on, $note = '' ) {
	$pid  = absint( $pid );
	$flag = sanitize_key( (string) $flag );
	$note = sanitize_text_field( (string) $note );
	if ( ! $pid || ! mankai_workspace_porders_validate_record( $pid ) ) {
		return new WP_Error( 'not_found', __( 'Invalid order.', 'mankai-crm' ) );
	}

	$map = array(
		'rush'     => MANKAI_PRINT_ORDER_RUSH_META,
		'problem'  => MANKAI_PRINT_ORDER_PROBLEM_META,
		'archived' => MANKAI_PRINT_ORDER_ARCHIVED_META,
	);
	if ( ! isset( $map[ $flag ] ) ) {
		return new WP_Error( 'invalid', __( 'Invalid flag.', 'mankai-crm' ) );
	}

	if ( $on ) {
		update_post_meta( $pid, $map[ $flag ], 1 );
	} else {
		delete_post_meta( $pid, $map[ $flag ] );
	}

	if ( 'problem' === $flag ) {
		if ( $on && '' !== $note ) {
			update_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_NOTE_META, $note );
		} elseif ( ! $on ) {
			delete_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_NOTE_META );
		}
	}

	$log_details = array(
		'rush'     => $on ? __( 'Marked rush', 'mankai-crm' ) : __( 'Rush cleared', 'mankai-crm' ),
		'problem'  => $on ? ( '' !== $note ? $note : __( 'Flagged as problem', 'mankai-crm' ) ) : __( 'Problem resolved', 'mankai-crm' ),
		'archived' => $on ? __( 'Archived', 'mankai-crm' ) : __( 'Unarchived', 'mankai-crm' ),
	);
	mankai_portal_print_order_log_activity( $pid, $flag, $log_details[ $flag ] );

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}

	return array(
		'flag'  => $flag,
		'value' => $on ? 1 : 0,
	);
}

/**
 * Saves a print order's internal notes (deleted when empty) and logs "Notes updated" when the text changed.
 *
 * @param int    $pid   Order ID (the caller checked it is a print order).
 * @param string $notes The notes, unslashed.
 * @return void
 */
function mankai_portal_print_order_save_notes( $pid, $notes ) {
	$pid      = absint( $pid );
	$po_notes = sanitize_textarea_field( (string) $notes );
	$prev     = trim( (string) get_post_meta( $pid, MANKAI_PRINT_ORDER_NOTES_META, true ) );
	if ( '' === trim( $po_notes ) ) {
		delete_post_meta( $pid, MANKAI_PRINT_ORDER_NOTES_META );
	} else {
		update_post_meta( $pid, MANKAI_PRINT_ORDER_NOTES_META, wp_slash( $po_notes ) );
	}
	if ( trim( $po_notes ) !== $prev && function_exists( 'mankai_portal_print_order_log_activity' ) ) {
		mankai_portal_print_order_log_activity( $pid, 'note', __( 'Notes updated', 'mankai-crm' ) );
	}
}
