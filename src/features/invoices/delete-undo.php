<?php
/**
 * Deleting an invoice that nobody has paid or been sent, and taking it back (src/shared/undo-delete.php).
 *
 * The invoice moves to the WordPress trash, which keeps its post, its lines, its totals and every link exactly as they
 * were, and leaves every list, count and report that reads live invoices; the cleanup that detaches payments and
 * Messages context runs only when it is deleted for good, when the Undo window closes (a hard delete, as before).
 * Undo untrashes it with the status it had.
 *
 * Only an invoice the client cannot see: a draft (a published invoice is on the client's Invoices page and has a link
 * they can open, sent by email or not, so trashing it would cut that link without asking), a standalone one (not a
 * session's phase invoice), never emailed (`_mankai_invoice_ready_sent`) and with no payment record of any status. For
 * any other invoice the delete keeps its confirm dialog and its permanent delete (and the "has payments, cancel it
 * instead" refusal). If a payment record shows up on the trashed invoice before the window closes, the finalise
 * brings the invoice back instead of deleting it: ledger history is never lost.
 *
 * Needs the finances permission, as the delete did.
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_invoice_delete_undo_kinds' );

/**
 * Add the invoice delete kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_invoice_delete_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
		return $kinds;
	}
	$kinds['invoice_delete'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_INVOICE_CPT ),
			'can'        => static function () {
				return mankai_portal_user_can_manage_finance();
			},
			'purge'      => true,
			'keep_if'    => 'mankai_invoice_delete_has_payments',
			'after'      => 'mankai_invoice_delete_undo_after',
			'url'        => 'mankai_invoice_delete_undo_url',
			'message'    => __( 'Invoice restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Whether any payment record, of any status (a pending one included), points at this invoice.
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_invoice_delete_has_payments( $invoice_id ) {
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return false;
	}
	$found = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => array_values( get_post_stati() ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_project_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the one link payments keep to an invoice, read once per delete.
			'meta_value'     => (string) absint( $invoice_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same.
		)
	);
	return ! empty( $found );
}

/**
 * Whether this invoice's delete can be taken back: undo works on the site, the invoice is a draft (the client cannot
 * see it), a standalone one (not a session's phase invoice), was never emailed, and has no payment record.
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_invoice_delete_undo_eligible( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	return $invoice_id > 0
		&& mankai_undo_available()
		&& 'draft' === get_post_status( $invoice_id )
		&& '' === (string) get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true )
		&& '' === (string) get_post_meta( $invoice_id, '_mankai_invoice_ready_sent', true )
		&& ! mankai_invoice_delete_has_payments( $invoice_id );
}

/**
 * Delete an invoice for staff: to the trash with an Undo offer where that is safe, for good as it always was
 * where it is not.
 *
 * @param int $invoice_id Invoice post ID.
 * @return array{ok:bool,undo:array<string,mixed>|null}
 */
function mankai_invoice_delete_with_undo( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! mankai_invoice_delete_undo_eligible( $invoice_id ) || 'trash' === get_post_status( $invoice_id ) ) {
		return array(
			'ok'   => (bool) wp_delete_post( $invoice_id, true ),
			'undo' => null,
		);
	}
	wp_trash_post( $invoice_id );
	$undo = 'trash' === get_post_status( $invoice_id ) ? mankai_undo_register_trashed_posts( 'invoice_delete', array( $invoice_id ), __( 'Invoice deleted', 'mankai-crm' ) ) : null;
	if ( null === $undo ) {
		// Nothing can finish it later: finish it now, as the old delete did.
		return array(
			'ok'   => (bool) wp_delete_post( $invoice_id, true ),
			'undo' => null,
		);
	}
	return array(
		'ok'   => true,
		'undo' => $undo,
	);
}

/**
 * After an invoice is back: the counts and the client's standing read it again.
 *
 * @param int $invoice_id Invoice post ID.
 * @return void
 */
function mankai_invoice_delete_undo_after( $invoice_id ) {
	clean_post_cache( (int) $invoice_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'invoice' );
		mankai_workspace_invalidate_counts( 'client' );
	}
}

/**
 * Where staff land after Undo: the invoice that came back.
 *
 * @param int[] $ids The invoice (one).
 * @return string
 */
function mankai_invoice_delete_undo_url( array $ids ) {
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'invoices', array( 'cp_invoice_id' => (int) reset( $ids ) ) ) : '';
}
