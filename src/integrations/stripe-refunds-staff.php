<?php
/**
 * A staff refund's safety net (mankai_portal_stripe_refunds_process(), stripe-refunds.php).
 *
 * - Every staff refund names its payment row in metadata[cp_payment_id], so the
 *   refund.created webhook books it on that row even when one PaymentIntent paid
 *   two rows (a balance and its tip; stripe-refunds-split.php).
 * - Its Idempotency-Key is built from the payment, the amount and the form's own
 *   token: pressing Refund again on the same form can't make a second refund.
 * - Before a new refund, Stripe is asked for the refunds this row already has:
 *   one that never reached the books (the reply timed out and the webhook hasn't
 *   come) goes on file first, and if it is for the same amount it is the answer,
 *   instead of a second refund. A refund of the same amount booked on this row
 *   in the last 10 minutes stops a new one too (a retry after a reload).
 * - A refund id already on file on any row of the PaymentIntent is never booked again.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Idempotency-Key for a staff refund: the same payment, amount and form
 * token always give the same key, so Stripe replays the first refund.
 *
 * @param int    $payment_id   Payment post ID.
 * @param int    $amount_cents Refund, minor units.
 * @param string $token        The refund form's token.
 * @return string
 */
function mankai_portal_stripe_refunds_idempotency_key( $payment_id, $amount_cents, $token ) {
	return 'cp-refund-' . absint( $payment_id ) . '-' . absint( $amount_cents ) . '-' . sanitize_text_field( (string) $token );
}

/**
 * The payment row of a PaymentIntent that already carries a Stripe refund, 0 when none does.
 *
 * @param string $pi_id     PaymentIntent ID.
 * @param string $refund_id Stripe refund ID (re_...).
 * @return int
 */
function mankai_portal_stripe_refund_on_file( $pi_id, $refund_id ) {
	foreach ( mankai_portal_stripe_refund_payment_ids( $pi_id ) as $pid ) {
		if ( mankai_portal_stripe_refunds_log_has_refund_id( $pid, $refund_id ) ) {
			return (int) $pid;
		}
	}
	return 0;
}

/**
 * Ask Stripe for the refund, naming the row it is for.
 *
 * @param int    $payment_id   Payment post ID.
 * @param string $pi_id        PaymentIntent ID.
 * @param int    $amount_cents Refund, minor units.
 * @param string $token        The refund form's token.
 * @return string|WP_Error Stripe refund ID.
 */
function mankai_portal_stripe_refunds_create_remote( $payment_id, $pi_id, $amount_cents, $token ) {
	if ( ! function_exists( 'mankai_portal_stripe_api_request' ) ) {
		return new WP_Error( 'cp_refund_stripe', __( 'Stripe integration is not available.', 'mankai-crm' ) );
	}
	$result = mankai_portal_stripe_api_request(
		'refunds',
		array(
			'payment_intent'          => $pi_id,
			'amount'                  => (string) absint( $amount_cents ),
			'metadata[cp_payment_id]' => (string) absint( $payment_id ),
		),
		'POST',
		array( 'Idempotency-Key' => mankai_portal_stripe_refunds_idempotency_key( $payment_id, $amount_cents, $token ) )
	);
	if ( is_wp_error( $result ) ) {
		// No answer is not "no refund": Stripe may have made it. Say so, and the next try finds it (see below).
		return 'http_request_failed' === $result->get_error_code()
			? new WP_Error( 'cp_refund_no_answer', __( 'Stripe did not answer, so this refund may or may not have gone through. Reload the payment and check its refunds before trying again.', 'mankai-crm' ) )
			: $result;
	}
	$refund_id = isset( $result['id'] ) ? sanitize_text_field( (string) $result['id'] ) : '';
	if ( '' === $refund_id ) {
		return new WP_Error( 'cp_refund_response', __( 'Stripe did not return a refund reference.', 'mankai-crm' ) );
	}
	if ( in_array( sanitize_key( (string) ( $result['status'] ?? 'succeeded' ) ), array( 'failed', 'canceled', 'cancelled' ), true ) ) {
		return new WP_Error( 'cp_refund_failed', __( 'Stripe did not complete this refund.', 'mankai-crm' ) );
	}
	return $refund_id;
}

/**
 * Before a new staff refund: put on file the refunds Stripe already made for this
 * row that the books don't have yet, and stop a refund that repeats one.
 *
 * @param int    $payment_id    Payment post ID.
 * @param string $pi_id         PaymentIntent ID.
 * @param int    $amount_cents  The refund asked for, minor units.
 * @param int    $actor_user_id Staff user.
 * @param string $currency      The payment's currency (lower case).
 * @return array<string,mixed>|WP_Error|null The earlier refund (duplicate) when this is a retry of it,
 *                                           a WP_Error to stop, or null to go ahead.
 */
function mankai_portal_stripe_refunds_check_before_create( $payment_id, $pi_id, $amount_cents, $actor_user_id, $currency ) {
	$list = function_exists( 'mankai_portal_stripe_api_request' )
		? mankai_portal_stripe_api_request( 'refunds?payment_intent=' . rawurlencode( $pi_id ) . '&limit=100', array(), 'GET' )
		: null;
	if ( ! is_array( $list ) || ! is_array( $list['data'] ?? null ) ) {
		return new WP_Error( 'cp_refund_live', __( 'Could not check this payment\'s refunds in Stripe. Try again in a moment.', 'mankai-crm' ) );
	}
	$retried = null;
	foreach ( $list['data'] as $ref ) {
		$re_id = is_array( $ref ) ? sanitize_text_field( (string) ( $ref['id'] ?? '' ) ) : '';
		$named = is_array( $ref['metadata'] ?? null ) ? absint( $ref['metadata']['cp_payment_id'] ?? 0 ) : 0;
		$ok    = in_array( sanitize_key( (string) ( $ref['status'] ?? '' ) ), array( 'succeeded', 'pending', 'requires_action' ), true );
		if ( '' === $re_id || (int) $payment_id !== $named || ! $ok || mankai_portal_stripe_refund_on_file( $pi_id, $re_id ) ) {
			continue;
		}
		$cents  = absint( $ref['amount'] ?? 0 );
		$booked = mankai_portal_stripe_refunds_record_local( $payment_id, $cents, $re_id, $actor_user_id, 'reconcile:' . $re_id, strtolower( (string) ( $ref['currency'] ?? $currency ) ) );
		if ( true === $booked && null === $retried && (int) $amount_cents === $cents ) {
			$retried = array(
				'stripe_refund_id' => $re_id,
				'amount_cents'     => $cents,
				'duplicate'        => true,
			);
		}
	}
	return null !== $retried ? $retried : mankai_portal_stripe_refunds_recent_repeat( $payment_id, $amount_cents, $currency );
}

/**
 * A refund of the same amount booked on this row in the last 10 minutes: most
 * likely this one, retried after a reload. Stops it with the reason.
 *
 * @param int    $payment_id   Payment post ID.
 * @param int    $amount_cents The refund asked for, minor units.
 * @param string $currency     The payment's currency.
 * @return WP_Error|null
 */
function mankai_portal_stripe_refunds_recent_repeat( $payment_id, $amount_cents, $currency ) {
	$now = (int) strtotime( (string) current_time( 'mysql' ) );
	foreach ( array_reverse( mankai_portal_stripe_refunds_get_log( $payment_id ) ) as $row ) {
		$when = is_array( $row ) ? (int) strtotime( (string) ( $row['date'] ?? '' ) ) : 0;
		if ( $when <= 0 || $now - $when > 10 * MINUTE_IN_SECONDS ) {
			continue;
		}
		if ( mankai_portal_stripe_amount_to_minor_units( (float) ( $row['amount'] ?? 0 ), $currency ) === (int) $amount_cents ) {
			$amount = function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( (float) $row['amount'], strtoupper( $currency ) ) : number_format( (float) $row['amount'], 2 );
			return new WP_Error(
				'cp_refund_repeat',
				/* translators: 1: refund amount, 2: time it went through */
				sprintf( __( 'A refund of %1$s on this payment went through at %2$s. To refund the same amount again, wait 10 minutes; a different amount works now.', 'mankai-crm' ), $amount, (string) mysql2date( (string) get_option( 'time_format', 'g:i a' ), (string) $row['date'] ) )
			);
		}
	}
	return null;
}
