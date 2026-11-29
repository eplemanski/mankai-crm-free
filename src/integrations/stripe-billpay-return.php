<?php
/**
 * The steps of the client's browser return from a Stripe bill-pay checkout.
 *
 * The return handler, mankai_portal_maybe_capture_stripe_return() (stripe.php), runs them in order:
 * the session must be paid, belong to this billing record and client, and be charged in the
 * record's currency before anything is written. The payment row itself is written by
 * mankai_portal_stripe_record_billpay() (stripe-billpay-record.php), the same way the webhook
 * writes it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Latches a bill-pay session whose payment is already on file and answers the return with it.
 *
 * @param string $dedup_key  The session's fulfilment transient.
 * @param int    $project_id Billing record id.
 * @return array{success:bool,message:string,project_id:int}
 */
function mankai_portal_stripe_billpay_return_already_on_file( $dedup_key, $project_id ) {
	set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_session_dedup_ttl' ) ? mankai_portal_stripe_session_dedup_ttl( 'bill_pay' ) : ( defined( 'YEAR_IN_SECONDS' ) ? YEAR_IN_SECONDS : 31536000 ) );
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $project_id );
	}
	return array(
		'success'    => true,
		'message'    => __( 'Payment already on file.', 'mankai-crm' ),
		'project_id' => $project_id,
	);
}

/**
 * Logs why a returned session does not belong to the billing record and client, and answers the return.
 *
 * @param array<string,mixed> $checkout   The Checkout Session from Stripe.
 * @param string              $session_id Checkout Session id.
 * @param int                 $project_id Billing record id from the return URL.
 * @param int                 $user_id    Current client.
 * @return array{error:string}
 */
function mankai_portal_stripe_billpay_return_binding_error( $checkout, $session_id, $project_id, $user_id ) {
	$mp = absint( $checkout['metadata']['project_id'] ?? 0 );
	$mu = absint( $checkout['metadata']['user_id'] ?? 0 );
	$cr = isset( $checkout['client_reference_id'] ) ? (string) $checkout['client_reference_id'] : '';
	mankai_log(
		sprintf(
			'Mankai CRM: Stripe bill-pay return binding failed. session=%s url_project=%d user_id=%d metadata_project_id=%d metadata_user_id=%d client_reference_id=%s',
			$session_id,
			$project_id,
			$user_id,
			$mp,
			$mu,
			'' !== $cr ? $cr : '(empty)'
		)
	);
	return array(
		'error' => __( 'Payment could not be matched to this billing record. Please open Billing and try again.', 'mankai-crm' ),
	);
}

/**
 * Checks the returned session was charged in the billing record's currency.
 *
 * LB-004 / invariant I1: exact ISO currency (same class of check as print Stripe).
 * Never fall back to the entity currency when the Session omits currency - that
 * would accept a mismatched charge as if it matched the project.
 *
 * @param array<string,mixed> $checkout   The Checkout Session from Stripe.
 * @param string              $session_id Checkout Session id.
 * @param int                 $project_id Billing record id.
 * @return array{currency?:string,error?:string} The session's upper-case ISO currency, or the error to answer with.
 */
function mankai_portal_stripe_billpay_return_currency( $checkout, $session_id, $project_id ) {
	$expected_currency = mankai_portal_stripe_billpay_expected_currency( $project_id );
	$session_currency  = isset( $checkout['currency'] )
		? strtoupper( sanitize_text_field( (string) $checkout['currency'] ) )
		: '';
	if ( '' === $expected_currency || '' === $session_currency || $session_currency !== $expected_currency ) {
		mankai_log(
			sprintf(
				'Mankai CRM: Stripe bill-pay return currency mismatch. session=%s project=%d expected=%s got=%s',
				$session_id,
				$project_id,
				'' !== $expected_currency ? $expected_currency : '(empty)',
				'' !== $session_currency ? $session_currency : '(empty)'
			)
		);
		return array(
			'error' => __( 'Payment currency could not be verified for this billing record. Please contact us if you were charged.', 'mankai-crm' ),
		);
	}
	return array( 'currency' => $session_currency );
}

/**
 * Takes the capture lock for a return, waiting once for a request that holds it.
 *
 * @param string $lock_id    From mankai_portal_stripe_capture_lock_id().
 * @param string $pi_id      PaymentIntent id, or ''.
 * @param string $dedup_key  The session's fulfilment transient.
 * @param int    $project_id Billing record id.
 * @return true|array<string,mixed> True when this request holds the lock, else the answer for the return.
 */
function mankai_portal_stripe_billpay_return_take_lock( $lock_id, $pi_id, $dedup_key, $project_id ) {
	$locked = mankai_portal_stripe_acquire_capture_lock( $lock_id );
	if ( ! $locked ) {
		usleep( 200000 );
		if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
			return mankai_portal_stripe_billpay_return_already_on_file( $dedup_key, $project_id );
		}
		$locked = mankai_portal_stripe_acquire_capture_lock( $lock_id );
	}
	if ( ! $locked ) {
		return array(
			'error' => __( 'Payment is being finalized. Please refresh this page in a moment.', 'mankai-crm' ),
		);
	}
	return true;
}

/**
 * Records the verified payment while the capture lock is held, unless it is already on file.
 *
 * @param array<string,mixed> $checkout The Checkout Session from Stripe.
 * @param array<string,mixed> $ctx      Verified values for mankai_portal_stripe_record_billpay(): project_id, user_id,
 *                                      currency, amount, pi_id and dedup_key.
 * @return array<string,mixed> The answer for the return.
 */
function mankai_portal_stripe_billpay_return_record( $checkout, array $ctx ) {
	$pi_id      = $ctx['pi_id'];
	$project_id = $ctx['project_id'];
	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
		return mankai_portal_stripe_billpay_return_already_on_file( $ctx['dedup_key'], $project_id );
	}

	$recorded = mankai_portal_stripe_record_billpay( $checkout, 'return', $ctx );
	if ( is_wp_error( $recorded ) ) {
		return array( 'error' => __( 'Payment verified but could not be saved.', 'mankai-crm' ) );
	}

	return array(
		'success'    => true,
		'message'    => 'tip' === mankai_portal_stripe_checkout_kind( $checkout ) ? __( 'Thank you for the tip.', 'mankai-crm' ) : __( 'Payment received.', 'mankai-crm' ),
		'txn_id'     => $pi_id,
		'project_id' => $project_id,
	);
}
