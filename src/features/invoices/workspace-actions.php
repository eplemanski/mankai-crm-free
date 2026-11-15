<?php
/**
 * What staff do to a standalone invoice from its view's Actions menu (the
 * invoices workspace, right pane): cancel it, reopen it, delete it. The menu is
 * in workspace-provider.php; on the PHP page its script is assets/js/cp-workspace.js
 * (and cp-undo.js, which cancels and deletes at once where Undo is on).
 *
 * What each action does, its rules and its words are one function,
 * mankai_invoice_staff_action(), which the admin-ajax handlers
 * (workspace-ajax.php) and the browser-drawn invoices list
 * (src/app/resources/invoices.php) both call. The caller checks the request and
 * the permission first. Every action that changed something drops the
 * workspace's cached counts.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a post is a standalone invoice (the only kind these actions apply to; session accounts are closed on
 * their session).
 *
 * @param int $invoice_id Post ID.
 * @return bool
 */
function mankai_invoice_is_standalone( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	return $invoice_id > 0 && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $invoice_id );
}

/**
 * An action's outcome.
 *
 * @param bool                $ok      Whether it was done.
 * @param string              $message What to tell staff.
 * @param array<string,mixed> $data    What else the answer carries.
 * @param int                 $status  For a refusal: 400 (a rule said no) or 500.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_invoice_action_outcome( $ok, $message, array $data = array(), $status = 0 ) {
	return array(
		'ok'      => (bool) $ok,
		'message' => (string) $message,
		'data'    => $data,
		'status'  => $ok ? 200 : (int) $status,
	);
}

/**
 * Do one staff action on a standalone invoice, by the same rules wherever it is asked from. The caller has checked
 * the nonce and that this person may change this invoice.
 *
 * @param string $action     cancel | reopen | delete.
 * @param int    $invoice_id Invoice post ID.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int} data: invoice_id, status (cancel,
 *                                                                           reopen), deleted (delete), undo.
 */
function mankai_invoice_staff_action( $action, $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! mankai_invoice_is_standalone( $invoice_id ) ) {
		return mankai_invoice_action_outcome( false, __( 'Invalid invoice.', 'mankai-crm' ), array(), 400 );
	}
	if ( 'delete' === $action ) {
		$outcome = mankai_invoice_action_delete( $invoice_id );
	} elseif ( 'reopen' === $action ) {
		$outcome = mankai_invoice_action_reopen( $invoice_id );
	} else {
		$outcome = mankai_invoice_action_cancel( $invoice_id );
	}
	if ( $outcome['ok'] && function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'invoice' );
	}
	return $outcome;
}

/**
 * Cancel: collection stops (invoice_status = canceled; the ledger sync respects it). Where Undo is on, the answer
 * carries its offer (cancel-undo.php).
 *
 * @param int $invoice_id Invoice post ID.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_invoice_action_cancel( $invoice_id ) {
	$prev_status = (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true );
	update_post_meta( $invoice_id, 'mankai_invoice_status', 'canceled' );
	update_post_meta( $invoice_id, 'mankai_invoice_canceled_at', time() );
	$undo = 'canceled' !== $prev_status ? mankai_invoice_cancel_undo_offer( $invoice_id, $prev_status ) : null;
	return mankai_invoice_action_outcome(
		true,
		__( 'Invoice cancelled.', 'mankai-crm' ),
		array(
			'invoice_id' => $invoice_id,
			'status'     => sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) ),
			'undo'       => $undo,
		)
	);
}

/**
 * Reopen: the billing status is worked out from the ledger again.
 *
 * @param int $invoice_id Invoice post ID.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_invoice_action_reopen( $invoice_id ) {
	$computed = mankai_portal_compute_invoice_billing_status( $invoice_id );
	update_post_meta( $invoice_id, 'mankai_invoice_status', $computed ? $computed : 'open' );
	delete_post_meta( $invoice_id, 'mankai_invoice_canceled_at' );
	return mankai_invoice_action_outcome(
		true,
		__( 'Invoice reopened.', 'mankai-crm' ),
		array(
			'invoice_id' => $invoice_id,
			'status'     => sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) ),
			'undo'       => null,
		)
	);
}

/**
 * Delete: refused once completed payments exist (the ledger history must stay); otherwise to the trash with an
 * Undo offer where that is safe, else for good (delete-undo.php).
 *
 * @param int $invoice_id Invoice post ID.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_invoice_action_delete( $invoice_id ) {
	if ( mankai_portal_entity_has_completed_payments( $invoice_id ) ) {
		return mankai_invoice_action_outcome( false, __( 'This invoice has payments and cannot be deleted. Cancel it instead.', 'mankai-crm' ), array(), 400 );
	}
	$result = mankai_invoice_delete_with_undo( $invoice_id );
	if ( ! $result['ok'] ) {
		return mankai_invoice_action_outcome( false, __( 'Could not delete the invoice.', 'mankai-crm' ), array(), 500 );
	}
	return mankai_invoice_action_outcome(
		true,
		__( 'Invoice deleted.', 'mankai-crm' ),
		array(
			'invoice_id' => $invoice_id,
			'deleted'    => true,
			'undo'       => $result['undo'],
		)
	);
}
