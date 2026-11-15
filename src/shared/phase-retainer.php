<?php
/**
 * A booking retainer on a phase-billed session pays the first phase, once.
 *
 * A session type billed in phases takes its first phase as the booking retainer. The public booking
 * copies the phases onto the new session without making their invoices, then records the retainer on
 * the session itself. But a phase-billed session's balance is the sum of its phase invoices
 * (mankai_portal_project_milestone_financial_rollup()), which never counts money on the session, so the
 * first phase still read as owed: when its invoice was made, the client was asked for the retainer
 * a second time.
 *
 * So the moment a retainer is recorded on a phase-billed session (and again whenever staff save the
 * phases, for a retainer recorded before this file existed), it moves onto the first phase's invoice,
 * which is made then if it does not exist yet. Only the booking retainer moves: staff cash on the
 * session is refused elsewhere (mankai_portal_manual_payment_target_error()), and a planning fee never
 * counts toward the balance.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a payment sitting on a phase-billed session is the booking retainer for it.
 *
 * @param int $payment_id Payment post ID.
 * @param int $session_id Session post ID the payment is recorded against.
 * @return bool
 */
function mankai_portal_payment_is_phase_booking_retainer( $payment_id, $session_id ) {
	$payment_id = absint( $payment_id );
	$session_id = absint( $session_id );
	if ( ! $payment_id || ! $session_id || MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $payment_id ) ) {
		return false;
	}
	if ( absint( get_post_meta( $payment_id, 'mankai_project_id', true ) ) !== $session_id ) {
		return false;
	}
	if ( 'completed' !== sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) ) ) {
		return false;
	}
	if ( '0' === (string) get_post_meta( $payment_id, 'mankai_applies_to_project_balance', true ) ) {
		return false;
	}
	if ( 'retainer' === sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) ) ) {
		return true;
	}
	// A booking paid with a gift card records one payment for the card. It is the retainer when the
	// card covered only the checkout amount, not also some of the balance after it.
	$is_gc_booking = 'gift_card' === sanitize_key( (string) get_post_meta( $payment_id, 'mankai_gateway_provider', true ) )
		&& '_booking' === substr( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ), -8 );
	return $is_gc_booking
		&& mankai_portal_to_float( get_post_meta( $payment_id, '_mankai_gc_retainer_component', true ) ) > 0
		&& mankai_portal_to_float( get_post_meta( $payment_id, '_mankai_gc_balance_component', true ) ) <= 0;
}

/**
 * The first phase's invoice on a phase-billed session, made now if it does not exist yet.
 *
 * @param int $session_id Session post ID.
 * @return int Invoice post ID, or 0.
 */
function mankai_portal_phase_retainer_first_invoice( $session_id ) {
	foreach ( (array) mankai_portal_get_project_milestones( $session_id ) as $row ) {
		if ( ! is_array( $row ) || mankai_portal_to_float( (string) ( $row['amount'] ?? '0' ) ) <= 0 ) {
			continue;
		}
		$invoice_id = absint( $row['invoice_id'] ?? 0 );
		if ( $invoice_id < 1 || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
			$made       = mankai_portal_create_milestone_invoice_for_project(
				$session_id,
				sanitize_key( (string) ( $row['id'] ?? '' ) ),
				array(
					'require_milestone_billing' => true,
					'publish'                   => true,
				)
			);
			$invoice_id = is_array( $made ) ? absint( $made['invoice_id'] ?? 0 ) : 0;
		}
		return $invoice_id;
	}
	return 0;
}

/**
 * Moves booking retainers off a phase-billed session onto its first phase invoice.
 *
 * @param int   $session_id  Session post ID.
 * @param int[] $payment_ids Payments to consider; only booking retainers recorded on the session move.
 * @return int The first phase invoice when something moved, else 0.
 */
function mankai_portal_phase_retainer_move_to_first_invoice( $session_id, array $payment_ids ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return 0;
	}
	$move = array();
	foreach ( array_unique( array_map( 'absint', $payment_ids ) ) as $payment_id ) {
		if ( mankai_portal_payment_is_phase_booking_retainer( $payment_id, $session_id ) ) {
			$move[] = $payment_id;
		}
	}
	$invoice_id = $move ? mankai_portal_phase_retainer_first_invoice( $session_id ) : 0;
	if ( ! $invoice_id ) {
		return 0;
	}
	foreach ( $move as $payment_id ) {
		update_post_meta( $payment_id, 'mankai_project_id', $invoice_id );
		update_post_meta( $payment_id, 'mankai_session_id', $session_id );
	}
	mankai_portal_invalidate_ledger_cache( $session_id );
	mankai_portal_invalidate_ledger_cache( $invoice_id );
	mankai_portal_sync_cp_invoice_status_from_ledger( $invoice_id );
	mankai_portal_sync_paid_amount_meta_for_entity( $invoice_id );
	mankai_portal_sync_paid_amount_meta_for_entity( $session_id );
	return $invoice_id;
}

/**
 * On mankai_portal_payment_recorded: a retainer just recorded on a phase-billed session moves to phase 1.
 *
 * Runs right after the billable snapshot (priority 5) and before anything reads the balance.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Record the payment was made against.
 * @return void
 */
function mankai_portal_phase_retainer_on_payment_recorded( $payment_id, $entity_id ) {
	mankai_portal_phase_retainer_move_to_first_invoice( absint( $entity_id ), array( absint( $payment_id ) ) );
}
add_action( 'mankai_portal_payment_recorded', 'mankai_portal_phase_retainer_on_payment_recorded', 6, 2 );

/**
 * After staff save a session's phases: a booking retainer still on the session moves to phase 1.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_phase_retainer_after_phases_saved( $session_id ) {
	$ids = array();
	foreach ( array( 'retainer_payment_id', 'booking_payment_id' ) as $key ) {
		$ids[] = absint( get_post_meta( $session_id, mankai_portal_meta_key( $key ), true ) );
	}
	mankai_portal_phase_retainer_move_to_first_invoice( $session_id, array_filter( $ids ) );
}
