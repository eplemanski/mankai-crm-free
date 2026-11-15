<?php
/**
 * Cancelling an invoice, and taking it back (src/shared/undo-delete.php).
 *
 * Cancel only freezes collection: the invoice keeps its lines, its payments and its history, and gets the
 * status "canceled" and a time (workspace-ajax.php). Undo puts the status it had back and removes the time, so
 * the invoice is exactly as it was before. If a payment was recorded in the few seconds between, the status
 * is worked out from the ledger instead, as Reopen does, so it never claims an unpaid balance that was paid.
 * Nothing is sent to the client by a cancel, so there is nothing to hold back. It is money: the finances
 * permission, the same as the cancel.
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_invoice_cancel_undo_kinds' );

/**
 * Add the invoice cancel kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_invoice_cancel_undo_kinds( $kinds ) {
	$kinds['invoice_cancel'] = array(
		'can'     => static function () {
			return mankai_portal_user_can_manage_finance();
		},
		'restore' => 'mankai_invoice_cancel_undo_restore',
	);
	return $kinds;
}

/**
 * Offer Undo for an invoice just cancelled.
 *
 * @param int    $invoice_id  Invoice post ID.
 * @param string $prev_status The status it had before the cancel ('' when it had none).
 * @return array{token:string,label:string,seconds:int}|null
 */
function mankai_invoice_cancel_undo_offer( $invoice_id, $prev_status ) {
	$paid = mankai_portal_entity_has_completed_payments( $invoice_id );
	return mankai_undo_register(
		'invoice_cancel',
		array( (int) $invoice_id ),
		array(
			'status' => (string) $prev_status,
			'paid'   => $paid,
		),
		__( 'Invoice cancelled', 'mankai-crm' )
	);
}

/**
 * Put a cancelled invoice back as it was.
 *
 * @param array<string,mixed> $record The undo record.
 * @return array<string,mixed>|WP_Error
 */
function mankai_invoice_cancel_undo_restore( array $record ) {
	$invoice_id = (int) reset( $record['ids'] );
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return new WP_Error( 'undo_missing', __( 'This can’t be undone anymore.', 'mankai-crm' ) );
	}
	if ( 'canceled' === (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) ) {
		$prev = (string) ( $record['snapshot']['status'] ?? '' );
		$paid = mankai_portal_entity_has_completed_payments( $invoice_id );
		if ( $paid && empty( $record['snapshot']['paid'] ) ) {
			$prev = (string) mankai_portal_compute_invoice_billing_status( $invoice_id ); // A payment came in meanwhile: the ledger decides.
		}
		if ( '' === $prev ) {
			delete_post_meta( $invoice_id, 'mankai_invoice_status' );
		} else {
			update_post_meta( $invoice_id, 'mankai_invoice_status', $prev );
		}
		delete_post_meta( $invoice_id, 'mankai_invoice_canceled_at' );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'invoice' );
	}
	return array( 'message' => __( 'Invoice reopened.', 'mankai-crm' ) );
}
