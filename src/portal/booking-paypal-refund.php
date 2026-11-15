<?php
/**
 * What happens to a PayPal booking payment that can never become a booking.
 *
 * The PayPal webhook finishes a paid booking through mankai_bf_complete_paid_paypal_booking() (booking-form.php).
 * When that booking is refused for a reason that will not go away (the time was taken while the client paid, the
 * form changed), asking PayPal to send the capture again helps nobody and the client has paid for nothing. This
 * file gives the money back, as the Stripe branch does (mankai_bf_refund_unbookable_stripe_payment()), and tells the
 * studio. A refusal that may pass on its own (another booking being finished right now) is still retried.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this checkout's payment was already given back because its booking could not be made.
 *
 * @param string $token Booking checkout token ('' when the order has none).
 * @return bool
 */
function mankai_bf_paypal_booking_refunded( $token ) {
	if ( '' === (string) $token ) {
		return false;
	}
	$row = mankai_pi_stripe_booking_row( $token );
	return is_array( $row ) && 'refunded' === (string) ( $row['status'] ?? '' );
}

/**
 * Mark a booking checkout's payment as given back, so a later delivery of it does nothing and the daily check for
 * stuck payments (src/features/payment-integrity/stuck-payments.php) leaves it alone.
 *
 * @param string $token  Booking checkout token ('' when the order has none).
 * @param string $reason Why it was given back.
 * @return void
 */
function mankai_bf_paypal_booking_mark_refunded( $token, $reason ) {
	if ( '' === (string) $token ) {
		return;
	}
	mankai_pi_stripe_pending_put(
		'booking',
		$token,
		array(
			'status'         => 'refunded',
			'payment_status' => 'refunded',
			'refund_reason'  => sanitize_text_field( (string) $reason ),
			'refunded_at'    => time(),
		)
	);
}

/**
 * The completed capture PayPal holds for an order.
 *
 * @param string $order_id PayPal order id.
 * @return array{id:string,amount:float,currency:string,status:string}|null Null when PayPal cannot be asked, or has no completed capture.
 */
function mankai_bf_paypal_order_capture( $order_id ) {
	$oauth = mankai_pi_paypal_oauth();
	if ( is_wp_error( $oauth ) ) {
		return null;
	}
	$body = mankai_pi_paypal_get_order( $oauth, $order_id );
	if ( ! is_array( $body ) || 'COMPLETED' !== strtoupper( (string) ( $body['status'] ?? '' ) ) ) {
		return null;
	}
	$capture = mankai_pi_paypal_extract_capture( $body );
	return ( $capture && '' !== $capture['id'] ) ? $capture : null;
}

/**
 * Tell the studio a client's PayPal payment was sent back because the booking could not be made.
 *
 * @param array<string,mixed> $capture Capture from mankai_bf_paypal_order_capture().
 * @param string              $client  Client email, or ''.
 * @param string              $reason  Why the booking was refused.
 * @param bool                $done    Whether PayPal accepted the refund.
 * @return void
 */
function mankai_bf_paypal_refund_notify_studio( array $capture, $client, $reason, $done ) {
	$studio = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : get_option( 'admin_email' );
	if ( ! is_email( $studio ) ) {
		return;
	}
	wp_mail(
		$studio,
		__( 'A paid booking could not be created and was refunded', 'mankai-crm' ),
		implode(
			"\n",
			array(
				__( 'A client paid on PayPal, but the booking could not be saved, so the payment was sent back automatically.', 'mankai-crm' ),
				'',
				/* translators: %s: reason. */
				sprintf( __( 'Reason: %s', 'mankai-crm' ), '' !== $reason ? $reason : '-' ),
				/* translators: %s: client email. */
				sprintf( __( 'Client email: %s', 'mankai-crm' ), '' !== $client ? $client : '-' ),
				/* translators: 1: amount, 2: currency. */
				sprintf( __( 'Amount: %1$s %2$s', 'mankai-crm' ), number_format( (float) $capture['amount'], 2 ), strtoupper( (string) $capture['currency'] ) ),
				/* translators: %s: PayPal capture id. */
				sprintf( __( 'PayPal payment: %s', 'mankai-crm' ), $capture['id'] ),
				$done ? __( 'Refund status: accepted by PayPal.', 'mankai-crm' ) : __( 'Refund status: PayPal did not accept the refund yet - it has been queued for reconciliation. Please check the payment in PayPal.', 'mankai-crm' ),
			)
		)
	);
}

/**
 * The client paid on PayPal but the booking can never be created: give the money back, free the slot and the gift
 * card earmark, mark the checkout refunded so a repeated delivery does nothing, and tell the studio.
 *
 * @param string              $order_id PayPal order id.
 * @param string              $token    Booking checkout token ('' when none).
 * @param array<string,mixed> $ctx      The order's server-side context.
 * @param string              $reason   Why the booking was refused.
 * @return WP_Error 'skipped' once the payment is given back (PayPal stops redelivering), 'retry' when the capture cannot be found yet.
 */
function mankai_bf_refund_unbookable_paypal_payment( $order_id, $token, array $ctx, $reason ) {
	$reason  = sanitize_text_field( (string) $reason );
	$capture = mankai_bf_paypal_order_capture( $order_id );
	if ( ! $capture ) {
		return new WP_Error( 'retry', '' !== $reason ? $reason : 'Booking could not be completed' );
	}
	// A capture that already has a payment record paid for a booking: it is never given back here.
	if ( mankai_portal_find_payment_id_by_gateway_transaction_id( $capture['id'] ) ) {
		return new WP_Error( 'skipped', 'Payment already recorded' );
	}
	$done = mankai_bf_refund_or_reconcile( 'paypal', $capture['id'], (float) $capture['amount'], (string) $capture['currency'], 'Paid booking could not be created: ' . $reason );
	mankai_bf_paypal_booking_mark_refunded( $token, $reason );
	$hold = isset( $ctx['hold'] ) && is_array( $ctx['hold'] ) ? $ctx['hold'] : array();
	if ( ! empty( $hold['date'] ) && ! empty( $hold['time'] ) ) {
		mankai_pi_slot_hold_release( (string) $hold['date'], (string) $hold['time'], (string) ( $hold['owner'] ?? $token ) );
	}
	if ( '' !== $token ) {
		mankai_gc_release_stripe_booking_reservation( $token );
	}
	$post_data = isset( $ctx['post_data'] ) && is_array( $ctx['post_data'] ) ? $ctx['post_data'] : array();
	mankai_bf_paypal_refund_notify_studio( $capture, sanitize_email( (string) ( $post_data['client_email'] ?? '' ) ), $reason, $done );
	return new WP_Error( 'skipped', 'Booking could not be completed; the payment was refunded' );
}

/**
 * Turn a refused PayPal booking completion into the answer the webhook needs. The money is given back only for a
 * refusal known to be final (mankai_bf_paypal_booking_never_codes()); every other one is retried.
 *
 * @param string              $order_id PayPal order id.
 * @param string              $token    Booking checkout token ('' when none).
 * @param array<string,mixed> $ctx      The order's server-side context.
 * @param array<string,mixed> $decoded  The submit's decoded refusal.
 * @return WP_Error 'skipped' when there is nothing to give back, what mankai_bf_refund_unbookable_paypal_payment()
 *                  answers for a final refusal, otherwise 'retry'.
 */
function mankai_bf_paypal_booking_refused( $order_id, $token, array $ctx, array $decoded ) {
	$data = $decoded['data'] ?? null;
	$msg  = is_array( $data ) ? (string) ( $data['message'] ?? '' ) : ( is_string( $data ) ? $data : '' );
	$code = is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
	if ( 'cp_bf_payment_used' === $code ) {
		// The payment already made a booking: nothing to give back, nothing to retry.
		return new WP_Error( 'skipped', '' !== $msg ? $msg : 'Payment already used' );
	}
	if ( in_array( $code, array( 'cp_pi_pp_amount_mismatch', 'cp_pi_pp_currency_mismatch', 'cp_pi_pp_capture_refunded' ), true ) ) {
		// The capture check gave a wrong amount back itself, or the payment was given back before (the browser's
		// submit refunded it): the checkout is refunded, so later deliveries and the daily check leave it alone.
		mankai_bf_paypal_booking_mark_refunded( $token, $msg );
		return new WP_Error( 'skipped', '' !== $msg ? $msg : 'Payment already refunded' );
	}
	if ( in_array( $code, mankai_bf_paypal_booking_never_codes(), true ) ) {
		return mankai_bf_refund_unbookable_paypal_payment( $order_id, $token, $ctx, $msg );
	}
	// Anything else may pass on a later delivery (PayPal or the network slow, another booking being finished, a
	// limit that resets): the money stays and PayPal sends the capture again.
	return new WP_Error( 'retry', '' !== $msg ? $msg : 'Booking submit failed' );
}

/**
 * The refusals a paid booking can never get past, whenever PayPal delivers it again: the time is taken or was never
 * offered, the payment was made for another time, the form or session type is gone, the answers or add-ons no longer
 * fit them, the coupon has no use left, the gift card part's reservation has expired, gone or changed (the card can no
 * longer pay its part), or the order was prepared for another checkout or another price.
 *
 * @return string[] Refusal codes.
 */
function mankai_bf_paypal_booking_never_codes() {
	return array(
		'cp_bf_slot_unavailable',
		'cp_bf_invalid_slot',
		'cp_bf_payment_other_slot',
		'cp_bf_form_missing',
		'cp_bf_answers_invalid',
		'cp_bf_addons_invalid',
		'cp_coupon_exhausted',
		'cp_gc_reservation_expired',
		'cp_gc_reservation_missing',
		'cp_gc_reservation_mismatch',
		'cp_pi_pp_ctx_mismatch',
		'cp_pi_pp_purpose_mismatch',
	);
}
