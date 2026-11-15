<?php
/**
 * What a payment was: a deposit, a partial payment, the final payment, or one payment that paid it all.
 *
 * A payment's payment_type used to copy its invoice's payment mode, so on a pay-in-full invoice every
 * payment said "Pay in full", the $100 check that left $159.80 owing as much as the $159.80 that paid it
 * off. Two halves fix that:
 *
 * - Storing (mankai_portal_pay_in_full_payment_type(), called by mankai_portal_calc_payment_type()):
 *   on a pay-in-full session or invoice a payment that leaves money owing is an `installment`, the one
 *   that clears it after earlier ones is a `payoff`, and only a single payment that clears it all is
 *   `pay_in_full`. The ledger counts those three the same (count_installments), so no total moves.
 * - Showing (mankai_portal_payment_kind_label()): old payments keep the `pay_in_full` they were saved
 *   with, so on a pay-in-full invoice the label is worked out from where the payment sits among the
 *   invoice's payments, whatever type it was saved with. Nothing already saved is rewritten.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The payment_type for a payment on a pay-in-full session or invoice, by what it does to the balance.
 *
 * Most callers read the ledger before the payment is saved; a booking reads it just after, when the
 * payment already counts and nothing is left owing, so that case is told apart by what was paid
 * besides this payment.
 *
 * @param float $paid      Paid to date, as the ledger read it.
 * @param float $remaining Still owed, as the ledger read it.
 * @param float $amount    This payment.
 * @return string installment (leaves money owing) | payoff (clears it after earlier payments) | pay_in_full (clears it in one go).
 */
function mankai_portal_pay_in_full_payment_type( $paid, $remaining, $amount ) {
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) $remaining <= $tol ) {
		return (float) $paid - (float) $amount > $tol ? 'payoff' : 'pay_in_full';
	}
	if ( (float) $remaining - (float) $amount > $tol ) {
		return 'installment';
	}
	return (float) $paid > $tol ? 'payoff' : 'pay_in_full';
}

/**
 * The label for a payment saved as `pay_in_full`, from where it sits among its invoice's payments.
 *
 * @param float $before What the invoice's earlier payments came to.
 * @param float $amount This payment.
 * @param float $total  What the invoice bills.
 * @return string
 */
function mankai_portal_payment_kind_label_from_position( $before, $amount, $total ) {
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) $before + (float) $amount < (float) $total - $tol ) {
		return __( 'Partial payment', 'mankai-crm' );
	}
	return (float) $before > $tol ? __( 'Final payment', 'mankai-crm' ) : __( 'Paid in full', 'mankai-crm' );
}

/**
 * What a session's or invoice's earlier payments came to before one payment: completed payments that
 * count toward its balance, in the order they were paid (paid date, then ID).
 *
 * @param int $entity_id  Session or invoice post ID.
 * @param int $payment_id The payment.
 * @return float
 */
function mankai_portal_payment_paid_before( $entity_id, $payment_id ) {
	static $rows = array();
	$entity_id   = absint( $entity_id );
	if ( ! isset( $rows[ $entity_id ] ) ) {
		$rows[ $entity_id ] = array();
		$ids                = get_posts(
			array(
				'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => 'mankai_project_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one invoice's payments, once per request.
				'meta_value'  => (string) $entity_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
			)
		);
		foreach ( (array) $ids as $id ) {
			$counts = 'completed' === (string) get_post_meta( $id, 'mankai_payment_status', true ) && in_array( (string) get_post_meta( $id, 'mankai_applies_to_project_balance', true ), array( '', '1' ), true );
			if ( $counts ) {
				$rows[ $entity_id ][] = array( (string) get_post_meta( $id, 'mankai_paid_at', true ) . '|' . str_pad( (string) $id, 12, '0', STR_PAD_LEFT ), (int) $id );
			}
		}
		sort( $rows[ $entity_id ] );
	}
	$before     = 0.0;
	$payment_id = absint( $payment_id );
	foreach ( $rows[ $entity_id ] as $row ) {
		if ( $payment_id === (int) $row[1] ) {
			break;
		}
		$before += (float) mankai_portal_payment_get_net_applied_amount( (int) $row[1] );
	}
	return $before;
}

/**
 * The label a payment shows on the invoice, its PDF, Payment Records and the client's payments list.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $type       Its payment_type (read when null).
 * @return string '' when the payment has no type.
 */
function mankai_portal_payment_kind_label( $payment_id, $type = null ) {
	$payment_id = absint( $payment_id );
	$type       = sanitize_key( null === $type ? (string) get_post_meta( $payment_id, 'mankai_payment_type', true ) : (string) $type );
	$entity_id  = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	if ( 'retainer' === sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) ) && in_array( $type, array( '', 'pay_in_full', 'installment', 'payoff' ), true ) ) {
		return __( 'Retainer', 'mankai-crm' ); // A booked or staff-recorded retainer: the category is what it paid.
	}
	$plan = $entity_id && 'deposit_and_plan' === mankai_portal_get_payment_mode( $entity_id );
	if ( $plan && in_array( $type, array( 'installment', 'payoff' ), true ) ) {
		return 'payoff' === $type ? __( 'Final payment', 'mankai-crm' ) : __( 'Installment', 'mankai-crm' );
	}
	if ( in_array( $type, array( 'pay_in_full', 'installment', 'payoff' ), true ) && $entity_id ) {
		$total = (float) mankai_portal_calc_paid_to_date( $entity_id ) + (float) mankai_portal_calc_remaining( $entity_id );
		return mankai_portal_payment_kind_label_from_position( mankai_portal_payment_paid_before( $entity_id, $payment_id ), (float) mankai_portal_payment_get_net_applied_amount( $payment_id ), $total );
	}
	if ( 'payoff' === $type ) {
		return __( 'Final payment', 'mankai-crm' );
	}
	return '' === $type ? '' : mankai_get_payment_type_label( $type );
}
