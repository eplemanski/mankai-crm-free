<?php
/**
 * Shared entity status helpers.
 *
 * Status reads and writes for any payable entity: Sessions and invoices
 * resolve through the same public names. The `project_` prefix is
 * historical -- these were written in features/projects/ first -- and is
 * frozen by ARCHITECTURE_DECISIONS.md D3, because Sessions and Invoices call
 * them under these names.
 *
 * Loaded from bootstrap before shared/ledger.php, invoices,
 * sessions, portal and payments, so callers never need function_exists.
 * src/portal/bill-pay.php depends on that: it calls into here unguarded on
 * the page clients land on to pay.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the status slug stored or computed for a payable entity.
 *
 * @param int $project_id Session, invoice, or other post ID.
 * @return string Status slug.
 */
function mankai_portal_get_project_status( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 'active';
	}

	$post_type = get_post_type( $project_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		$status = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_session_status', true ) );
		return $status ? $status : 'booked';
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post_type ) {
		$stored = sanitize_key( (string) get_post_meta( $project_id, 'mankai_invoice_status', true ) );
		if ( in_array( $stored, array( 'canceled', 'cancelled' ), true ) ) {
			return $stored;
		}
		if ( function_exists( 'mankai_portal_compute_invoice_billing_status' ) ) {
			$computed = sanitize_key( (string) mankai_portal_compute_invoice_billing_status( $project_id ) );
			if ( '' !== $computed ) {
				return $computed;
			}
		}
		return $stored ? $stored : 'open';
	}

	return 'active';
}

/**
 * Returns a readable label for a status slug.
 *
 * @param string $status Status slug.
 * @return string Human-readable status label.
 */
function mankai_portal_get_project_status_label( $status ) {
	return function_exists( 'mankai_get_project_status_label' )
		? mankai_get_project_status_label( $status )
		: ucwords( str_replace( array( '-', '_' ), ' ', strtolower( sanitize_text_field( (string) $status ) ) ?: 'active' ) );
}
