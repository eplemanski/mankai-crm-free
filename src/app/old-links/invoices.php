<?php
/**
 * Invoices: the old record links go to the invoice's own address in the list the browser draws, before anything is printed.
 *
 * `cp_invoice_account=<id>` (a session account or an invoice), `cp_edit_invoice=<id>` (what a conversation's invoice link
 * wants) and `cp_edit_general_invoice=<id>` named a record to show: the workspace opened it beside the list, which is
 * `cp_invoice_id=<id>` on the route now; so did the path forms `/invoices/account/<id>` and `/invoices/<id>`. (A `cp_edit_general_invoice` that names an invoice is sent to its editor before this
 * runs: mankai_portal_invoice_editor_maybe_redirect(), invoices/editor.php.) The record is named only when the workspace
 * shows it (mankai_workspace_invoices_validate_record(): it is there, and an invoice or a session account) and the person may see
 * it, by the same per-record rule the screen's operations use; otherwise the address is the list (the PHP page printed an
 * explanation card with a Back to Invoices button for a record that is not there).
 *
 * A person the finance check refuses is sent on like anyone (nothing of the record is read for them): the screen at the
 * new address draws their refusal, as at any other address of the route.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_invoices', 6 );

/**
 * Whether the address carries one of the old record links.
 *
 * @return bool
 */
function mankai_app_old_link_invoices_has_old_key() {
	foreach ( array( 'cp_invoice_account', 'cp_edit_invoice', 'cp_edit_general_invoice' ) as $key ) {
		if ( mankai_request_has_get( $key ) ) { // Only whether the address names an old link.
			return true;
		}
	}
	return false;
}

/**
 * The record the path of an old address names (`invoices/account/<id>`, `invoices/<id>`).
 *
 * @param string $route The route asked for.
 * @return int Record ID; 0 when the path names none.
 */
function mankai_app_old_link_invoices_path_record( $route ) {
	$parts = explode( '/', $route );
	if ( 'invoices' !== $parts[0] ) {
		return 0;
	}
	if ( 3 === count( $parts ) && 'account' === $parts[1] && ctype_digit( $parts[2] ) ) {
		return absint( $parts[2] );
	}
	return 2 === count( $parts ) && ctype_digit( $parts[1] ) ? absint( $parts[1] ) : 0;
}

/**
 * The record an old link names, as the PHP page picked it: the edit links first (the page copied a general-invoice link into
 * the edit one), then the record the address already names, then the account.
 *
 * @param string $route The route asked for (the path may name the record).
 * @return int Record ID; 0 when the links name none.
 */
function mankai_app_old_link_invoices_record( $route ) {
	foreach ( array( 'cp_edit_invoice', 'cp_edit_general_invoice', 'cp_invoice_id', 'cp_invoice_account' ) as $key ) {
		$id = mankai_request_get_int( $key );
		if ( $id > 0 ) {
			return $id;
		}
	}
	return mankai_app_old_link_invoices_path_record( $route );
}

/**
 * Whether this person may see one billing record: the per-invoice staff check for an invoice, the per-entity one for a
 * session account (as the screen's operations ask).
 *
 * @param int $user_id User ID.
 * @param int $id      Record ID.
 * @return bool
 */
function mankai_app_old_link_invoices_may_see( $user_id, $id ) {
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $id ) ) {
		return mankai_portal_user_can_staff_access_invoice( $user_id, $id );
	}
	return mankai_portal_user_can_staff_access_entity( $user_id, $id );
}

/**
 * The query of the address an old link goes to: the record when the workspace shows it and this person may see it, and
 * the list view the link carried.
 *
 * @param int $user_id User ID.
 * @param int $id      The record the link names (0 for none).
 * @return array<string,string>
 */
function mankai_app_old_link_invoices_args( $user_id, $id ) {
	$args = mankai_app_old_link_carry( array( 'cp_view', 'cp_filter_status', 'cp_filter_action', 'cp_search' ) );
	if ( $id > 0 && mankai_workspace_invoices_validate_record( $id ) && mankai_app_old_link_invoices_may_see( $user_id, $id ) ) {
		$args['cp_invoice_id'] = (string) $id;
	}
	return $args;
}

/**
 * Early action: an old invoice record link goes to the list with that record selected.
 *
 * @return void
 */
function mankai_app_old_link_invoices() {
	$route = mankai_app_old_link_route();
	if ( 'invoices' !== explode( '/', $route )[0] ) {
		return;
	}
	$id = mankai_app_old_link_invoices_record( $route );
	if ( ( ! mankai_app_old_link_invoices_has_old_key() && ! mankai_app_old_link_invoices_path_record( $route ) ) || ! mankai_app_old_link_goes_to( 'invoices' ) ) {
		return;
	}
	mankai_app_old_link_go( 'invoices', mankai_app_old_link_invoices_args( get_current_user_id(), $id ) );
}
