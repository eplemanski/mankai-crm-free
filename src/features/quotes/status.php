<?php
/**
 * Where a quote stands, and the staff and client moments that move it.
 *
 * Stored statuses (`quote_status`): draft, sent, changes_requested, declined,
 * approved (shown as "Accepted") and archived. Two more are worked out on
 * read for display: `expired` (sent, past its valid-until day) and `viewed`
 * (sent and opened by the client).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every status a quote can show, stored and worked out, with its label.
 *
 * @return array<string,string>
 */
function mankai_quote_status_labels() {
	return array(
		'draft'             => __( 'Draft', 'mankai-crm' ),
		'sent'              => __( 'Sent', 'mankai-crm' ),
		'viewed'            => __( 'Viewed', 'mankai-crm' ),
		'expired'           => __( 'Expired', 'mankai-crm' ),
		'changes_requested' => __( 'Changes requested', 'mankai-crm' ),
		'approved'          => __( 'Accepted', 'mankai-crm' ),
		'declined'          => __( 'Declined', 'mankai-crm' ),
		'archived'          => __( 'Archived', 'mankai-crm' ),
	);
}

/**
 * One status's label.
 *
 * @param string $status Status key.
 * @return string
 */
function mankai_quote_status_label( $status ) {
	$labels = mankai_quote_status_labels();
	$status = sanitize_key( (string) $status );
	return $labels[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) );
}

/**
 * The stored status, or draft when it's missing or unknown.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_stored_status( array $quote ) {
	$status = sanitize_key( (string) ( $quote['quote_status'] ?? '' ) );
	return defined( 'MANKAI_QUOTE_STATUSES' ) && isset( MANKAI_QUOTE_STATUSES[ $status ] ) ? $status : 'draft';
}

/**
 * The status to show: a sent quote reads Expired once it has run out, and
 * Viewed once the client has opened it.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param int|null            $now   Unix time (default: now).
 * @return string
 */
function mankai_quote_display_status( array $quote, $now = null ) {
	$status = mankai_quote_stored_status( $quote );
	if ( 'sent' !== $status ) {
		return $status;
	}
	if ( mankai_quote_is_expired( $quote, $now ) ) {
		return 'expired';
	}
	return '' !== trim( (string) ( $quote['viewed_at'] ?? '' ) ) ? 'viewed' : 'sent';
}

/**
 * Whether staff can still change a quote. Accepted, declined and archived
 * quotes are a record of what was offered: Duplicate reuses them.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return bool
 */
function mankai_quote_is_editable( array $quote ) {
	return in_array( mankai_quote_stored_status( $quote ), array( 'draft', 'sent', 'changes_requested' ), true );
}

/**
 * Whether staff can record the client's answer (accepted or declined): the
 * quote is out with the client, expired or not.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return bool
 */
function mankai_quote_awaits_answer( array $quote ) {
	return in_array( mankai_quote_stored_status( $quote ), array( 'sent', 'changes_requested' ), true );
}

/**
 * Whether a quote is one its client can see: sent at some point, and not
 * replaced by a newer one. A draft is staff work in progress.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return bool
 */
function mankai_quote_client_can_see( array $quote ) {
	return ! in_array( mankai_quote_stored_status( $quote ), array( 'draft', 'archived' ), true );
}

/**
 * Record that the client opened their quote. Staff opening it (to preview the
 * client page) never counts, nor does a refresh within half an hour.
 *
 * @param int $quote_id  Quote post ID.
 * @param int $viewer_id The logged-in user viewing it.
 * @return bool True when the view was recorded.
 */
function mankai_quote_record_view( $quote_id, $viewer_id ) {
	$quote     = mankai_quote_get( $quote_id );
	$viewer_id = absint( $viewer_id );
	if ( ! $quote || ! $viewer_id || absint( $quote['client_user_id'] ?? 0 ) !== $viewer_id ) {
		return false;
	}
	if ( in_array( mankai_quote_stored_status( $quote ), array( 'draft', 'archived' ), true ) ) {
		return false;
	}

	$now  = current_time( 'mysql' );
	$last = strtotime( (string) ( $quote['last_viewed_at'] ?? '' ) );
	if ( $last && strtotime( $now ) - $last < 30 * MINUTE_IN_SECONDS ) {
		return false;
	}

	$first = '' === trim( (string) ( $quote['viewed_at'] ?? '' ) );
	if ( $first ) {
		update_post_meta( (int) $quote['id'], 'mankai_viewed_at', $now );
	}
	update_post_meta( (int) $quote['id'], 'mankai_last_viewed_at', $now );
	update_post_meta( (int) $quote['id'], 'mankai_view_count', absint( $quote['view_count'] ?? 0 ) + 1 );

	if ( $first ) {
		if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
			mankai_workspace_invalidate_counts( 'quote' );
		}
		/**
		 * The client opened their quote for the first time.
		 *
		 * @param int $quote_id Quote post ID.
		 */
		do_action( 'mankai_quote_viewed', (int) $quote['id'] );
	}
	return true;
}

/**
 * Who answered a quote, for the record: `client` or `staff:<user id>`.
 *
 * @param int $staff_id Staff user ID, or 0 for the client.
 * @return string
 */
function mankai_quote_actor( $staff_id = 0 ) {
	$staff_id = absint( $staff_id );
	return $staff_id ? 'staff:' . $staff_id : 'client';
}

/**
 * Staff record that the client accepted (by phone, email, in person). The
 * session is created exactly as when the client accepts online; the quote's
 * valid-until day doesn't stop it. The caller checks the nonce and permission.
 *
 * @param int $quote_id Quote post ID.
 * @param int $staff_id The staff member recording it.
 * @return array{ok:bool,entity_id?:int,error?:string}
 */
function mankai_quote_staff_accept( $quote_id, $staff_id ) {
	$quote = mankai_quote_get( $quote_id );
	if ( ! $quote || ! mankai_quote_awaits_answer( $quote ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'Only a quote that is out with the client can be marked accepted.', 'mankai-crm' ),
		);
	}
	return mankai_quote_approve(
		(int) $quote['id'],
		array(
			'actor'         => mankai_quote_actor( $staff_id ),
			'ignore_expiry' => true,
		)
	);
}

/**
 * Staff record that the client said no. No email goes out: staff already
 * know. The caller checks the nonce and permission.
 *
 * @param int    $quote_id Quote post ID.
 * @param int    $staff_id The staff member recording it.
 * @param string $reason   Why, if the client said (optional).
 * @return bool
 */
function mankai_quote_staff_decline( $quote_id, $staff_id, $reason = '' ) {
	$quote = mankai_quote_get( $quote_id );
	if ( ! $quote || ! mankai_quote_awaits_answer( $quote ) ) {
		return false;
	}
	mankai_quote_set_declined( (int) $quote['id'], $reason, mankai_quote_actor( $staff_id ) );
	return true;
}

/**
 * Store a decline and tell the rest of the plugin (workflows, activity log,
 * the list's counts).
 *
 * @param int    $quote_id Quote post ID.
 * @param string $reason   Why (optional).
 * @param string $actor    mankai_quote_actor().
 * @return string The reason as stored.
 */
function mankai_quote_set_declined( $quote_id, $reason, $actor ) {
	$reason = is_string( $reason ) ? sanitize_textarea_field( $reason ) : '';
	update_post_meta( $quote_id, 'mankai_quote_status', 'declined' );
	update_post_meta( $quote_id, 'mankai_declined_at', current_time( 'mysql' ) );
	update_post_meta( $quote_id, 'mankai_declined_by', $actor );
	if ( '' !== $reason ) {
		update_post_meta( $quote_id, 'mankai_decline_reason', wp_slash( $reason ) );
	} else {
		delete_post_meta( $quote_id, 'mankai_decline_reason' );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}

	do_action( 'mankai_quote_declined', $quote_id, $reason );
	return $reason;
}
