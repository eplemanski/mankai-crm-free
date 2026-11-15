<?php
/**
 * Stripe refunds: the steps behind mankai_portal_stripe_refunds_process() (stripe-refunds.php).
 *
 * The process function takes the per-payment refund lock and asks Stripe for the refund; the
 * steps here check the request before anything is locked, and record the refund Stripe made
 * on the payment. Every exit after the lock is taken releases it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks a refund request before anything is locked or sent.
 *
 * @param int    $payment_id      Payment post ID.
 * @param int    $amount_cents    Amount to refund in cents.
 * @param string $idempotency_key Unique key for this operation (stored per refund row).
 * @param int    $actor_user_id   WordPress user performing the action.
 * @return string|WP_Error The payment's currency code, or the error that refuses the request.
 */
function mankai_portal_stripe_refunds_precheck( $payment_id, $amount_cents, $idempotency_key, $actor_user_id ) {
	if ( ! $payment_id || ! $actor_user_id ) {
		return new WP_Error( 'cp_refund_bad_request', __( 'Invalid refund request.', 'mankai-crm' ) );
	}
	if ( strlen( $idempotency_key ) < 8 || strlen( $idempotency_key ) > 120 ) {
		return new WP_Error( 'cp_refund_idempotency', __( 'Invalid idempotency key. Reload the payment details and try again.', 'mankai-crm' ) );
	}
	if ( $amount_cents < 1 ) {
		return new WP_Error( 'cp_refund_amount', __( 'Refund amount must be greater than zero.', 'mankai-crm' ) );
	}
	// Resolved once, before anything else reads a currency: the cap below and the
	// local record further down both use this value, so they cannot disagree.
	// Checked ahead of the eligibility gate on purpose - a missing currency
	// already zeroes the refundable cap, so eligibility would otherwise answer
	// with the generic "cannot be refunded via Stripe" and leave the admin no
	// idea what to fix.
	$pay_currency = mankai_portal_stripe_refunds_get_payment_currency( $payment_id );
	if ( '' === $pay_currency ) {
		return new WP_Error(
			'cp_refund_currency',
			__( 'This payment has no recorded currency, so it cannot be refunded automatically. Open the original charge in your Stripe dashboard, set the currency on this payment record to match it, then try the refund again.', 'mankai-crm' )
		);
	}
	if ( ! mankai_portal_stripe_refunds_payment_eligible( $payment_id ) ) {
		return new WP_Error( 'cp_refund_ineligible', __( 'This payment cannot be refunded via Stripe.', 'mankai-crm' ) );
	}
	return $pay_currency;
}

/**
 * Records the refund Stripe made on the payment, then releases the refund lock.
 *
 * @param int    $payment_id      Payment post ID.
 * @param string $pi_id           Stripe PaymentIntent ID.
 * @param string $refund_id       Stripe refund ID.
 * @param int    $amount_cents    Amount refunded in cents.
 * @param string $idempotency_key Unique key for this operation (stored per refund row).
 * @param int    $actor_user_id   WordPress user performing the action.
 * @param string $pay_currency    The payment's currency code.
 * @param string $lock_key        Refund lock transient key.
 * @return array<string,mixed>|WP_Error Success data or error.
 */
function mankai_portal_stripe_refunds_finish( $payment_id, $pi_id, $refund_id, $amount_cents, $idempotency_key, $actor_user_id, $pay_currency, $lock_key ) {
	// Already on file on any row of this PaymentIntent (the refund.created webhook got there first, or a replay): not again.
	if ( mankai_portal_stripe_refund_on_file( $pi_id, $refund_id ) ) {
		delete_transient( $lock_key );
		if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
			mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
		}
		return array(
			'stripe_refund_id' => $refund_id,
			'amount_cents'     => $amount_cents,
			'duplicate'        => true,
		);
	}

	// Same currency the cap was computed from (verified non-empty above), never a
	// re-read with its own fallback.
	$recorded = mankai_portal_stripe_refunds_record_local( $payment_id, $amount_cents, $refund_id, $actor_user_id, $idempotency_key, strtolower( $pay_currency ) );
	if ( is_wp_error( $recorded ) ) {
		$code = $recorded->get_error_code();
		// Webhook may have recorded the same refund id first (race with refund.created), on this row or another.
		if ( 'duplicate' === $code || mankai_portal_stripe_refund_on_file( $pi_id, $refund_id ) ) {
			delete_transient( $lock_key );
			if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
				mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
			}
			return array(
				'stripe_refund_id' => $refund_id,
				'amount_cents'     => $amount_cents,
				'duplicate'        => true,
			);
		}
		delete_transient( $lock_key );
		return new WP_Error( 'cp_refund_record', __( 'Could not save the refund on this payment.', 'mankai-crm' ) );
	}

	delete_transient( $lock_key );

	return array(
		'stripe_refund_id' => $refund_id,
		'amount_cents'     => $amount_cents,
		'duplicate'        => false,
	);
}
