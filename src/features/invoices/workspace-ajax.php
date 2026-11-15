<?php
/**
 * Invoices workspace: the admin-ajax handlers behind an invoice's Actions menu (cancel, reopen, delete).
 *
 * What each action does is mankai_invoice_staff_action() (workspace-actions.php), which the browser-drawn invoices list
 * (src/app/resources/invoices.php) also calls. Loaded when one of the actions is posted (src/core/lazy-staff-map.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Cancel, reopen and delete: the actions the handlers below run.
require_once __DIR__ . '/workspace-actions.php';

/**
 * Shared guard for invoice workspace actions: capability + nonce + a standalone
 * mankai_crm_invoice target. Sends a JSON error and exits on failure.
 *
 * @return int Invoice post ID.
 */
function mankai_workspace_invoice_ajax_guard() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_ws_invoice_action', 'nonce' );

	$invoice_id = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
	if ( ! $invoice_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid invoice.', 'mankai-crm' ) ), 400 );
	}
	return $invoice_id;
}

/**
 * Cancel or reopen a standalone invoice. Cancel freezes collection
 * (invoice_status = canceled; the ledger sync respects it); reopen recomputes
 * the billing status from the ledger.
 */
function mankai_workspace_invoice_ajax_cancel() {
	$invoice_id = mankai_workspace_invoice_ajax_guard();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_invoice_ajax_guard() earlier in this function.
	$mode = isset( $_POST['mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['mode'] ) ) : 'cancel';
	mankai_workspace_invoice_ajax_answer( mankai_invoice_staff_action( 'reopen' === $mode ? 'reopen' : 'cancel', $invoice_id ) );
}

/**
 * Permanently delete a standalone invoice. Refused once completed payments
 * exist - the ledger history must stay intact.
 */
function mankai_workspace_invoice_ajax_delete() {
	$invoice_id = mankai_workspace_invoice_ajax_guard();
	mankai_workspace_invoice_ajax_answer( mankai_invoice_staff_action( 'delete', $invoice_id ) );
}

/**
 * Send an invoice action's outcome (workspace-actions.php) as the handlers always have.
 *
 * @param array{ok:bool,message:string,data:array<string,mixed>,status:int} $outcome The outcome.
 * @return void
 */
function mankai_workspace_invoice_ajax_answer( array $outcome ) {
	if ( ! $outcome['ok'] ) {
		wp_send_json_error( array( 'message' => $outcome['message'] ), $outcome['status'] );
	}
	wp_send_json_success( $outcome['data'] );
}
