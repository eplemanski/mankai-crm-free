<?php
/**
 * PayPal refunds: the steps behind mankai_portal_paypal_refunds_process() (paypal-refunds.php).
 *
 * The process function checks the request and takes the per-payment refund lock; the steps
 * here ask PayPal for the live refundable amount, send the refund, and record it on the payment.
 * Every exit after the lock is taken releases it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decimal places of the minor unit the refund path counts in for a currency.
 *
 * Every "cents" figure on this path is in this scale: the amount the refund form posts, the
 * refundable cap, the recorded refunds, and the remaining amount read from PayPal's capture. It is
 * the shared currency table's scale, the one the refund form shows the cap in. It is not PayPal's,
 * which is narrower for HUF and TWD ({@see mankai_pi_paypal_currency_decimals()}) and only applies to the
 * amount string on the wire ({@see mankai_portal_paypal_refunds_wire_amount()}).
 *
 * @param string $currency ISO currency code.
 * @return int Decimal places; 2 when the currency table is not available.
 */
function mankai_portal_paypal_refunds_minor_decimals( $currency ) {
	return function_exists( 'mankai_portal_get_currency_decimals' ) ? max( 0, (int) mankai_portal_get_currency_decimals( $currency ) ) : 2;
}

/**
 * The amount of a refund as PayPal takes it, and as the payment records it.
 *
 * $amount_cents is in the refund path's minor units ({@see mankai_portal_paypal_refunds_minor_decimals()}).
 * PayPal takes major units with its own number of decimals: none for HUF, JPY and TWD, so HUF and
 * TWD (two decimals in the shared table) are sent as whole units. A refund PayPal cannot express
 * (1,500.50 HUF) is refused instead of being rounded to an amount the payment would not record.
 *
 * @param int    $amount_cents Refund amount in the refund path's minor units.
 * @param string $currency     The payment's currency code.
 * @return array{value:string,major:float}|WP_Error `value` is PayPal's amount string, `major` the
 *                                                  same amount in major units, as the payment records it.
 */
function mankai_portal_paypal_refunds_wire_amount( $amount_cents, $currency ) {
	$amount_cents   = (int) $amount_cents;
	$minor_decimals = mankai_portal_paypal_refunds_minor_decimals( $currency );
	$wire_decimals  = function_exists( 'mankai_pi_paypal_currency_decimals' ) ? (int) mankai_pi_paypal_currency_decimals( $currency ) : $minor_decimals;
	$unit_cents     = $wire_decimals < $minor_decimals ? (int) pow( 10, $minor_decimals - $wire_decimals ) : 1;
	if ( 0 !== $amount_cents % $unit_cents ) {
		return new WP_Error(
			'cp_paypal_whole_units',
			sprintf(
				/* translators: %s: currency code, e.g. HUF */
				__( 'PayPal refunds in %s must be a whole number of units, without a fraction.', 'mankai-crm' ),
				$currency
			)
		);
	}
	$major = round( $amount_cents / pow( 10, $minor_decimals ), $minor_decimals );
	return array(
		'value' => number_format( $major, $wire_decimals, '.', '' ),
		'major' => $major,
	);
}

/**
 * Checks a refund request before anything is locked or sent.
 *
 * @param int    $payment_id    Payment post ID.
 * @param int    $amount_cents  Refund amount in cents.
 * @param string $request_id    PayPal-Request-Id (idempotency).
 * @param int    $actor_user_id Actor.
 * @return string|WP_Error The payment's currency code, or the error that refuses the request.
 */
function mankai_portal_paypal_refunds_precheck( $payment_id, $amount_cents, $request_id, $actor_user_id ) {
	if ( ! $payment_id || ! $actor_user_id ) {
		return new WP_Error( 'cp_paypal_bad_request', __( 'Invalid refund request.', 'mankai-crm' ) );
	}
	if ( strlen( $request_id ) < 8 || strlen( $request_id ) > 120 ) {
		return new WP_Error( 'cp_paypal_request_id', __( 'Invalid request id. Reload the payment details and try again.', 'mankai-crm' ) );
	}
	if ( $amount_cents < 1 ) {
		return new WP_Error( 'cp_paypal_amount', __( 'Refund amount must be greater than zero.', 'mankai-crm' ) );
	}
	// Resolved once, before anything else reads a currency: the cap below and the
	// `currency_code` sent to PayPal both use this value, so they cannot
	// disagree. Checked ahead of the eligibility gate on purpose - a missing
	// currency already zeroes the refundable cap, so eligibility would otherwise
	// answer with the generic "cannot be refunded via PayPal" and leave the admin
	// no idea what to fix.
	$currency = mankai_portal_paypal_refunds_get_payment_currency( $payment_id );
	if ( '' === $currency ) {
		return new WP_Error(
			'cp_paypal_currency',
			__( 'This payment has no recorded currency, so it cannot be refunded automatically. PayPal only refunds a capture in the currency it was taken in. Open the original capture in your PayPal dashboard, set the currency on this payment record to match it, then try the refund again.', 'mankai-crm' )
		);
	}
	if ( ! mankai_portal_paypal_refunds_payment_eligible( $payment_id ) ) {
		return new WP_Error( 'cp_paypal_ineligible', __( 'This payment cannot be refunded via PayPal.', 'mankai-crm' ) );
	}
	return $currency;
}

/**
 * Asks PayPal what is still refundable on a capture and checks the refund fits.
 *
 * Releases the refund lock when it refuses.
 *
 * @param array<string,mixed> $oauth        Result of mankai_portal_paypal_get_oauth_context().
 * @param string              $capture_id   PayPal capture id.
 * @param int                 $refundable   Locally refundable minor units.
 * @param int                 $amount_cents Refund amount in cents.
 * @param string              $lock_key     Refund lock transient key.
 * @return true|WP_Error True when the amount fits what PayPal reports as remaining.
 */
function mankai_portal_paypal_refunds_confirm_live( array $oauth, $capture_id, $refundable, $amount_cents, $lock_key ) {
	$cap_url = $oauth['base_url'] . '/v2/payments/captures/' . rawurlencode( $capture_id );
	$cap_res = mankai_portal_paypal_refunds_http_get_json( $cap_url, $oauth['access_token'] );
	if ( is_wp_error( $cap_res ) ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_paypal_live', __( 'Could not confirm the remaining refundable amount with PayPal.', 'mankai-crm' ) );
	}
	$live = mankai_portal_paypal_refunds_remaining_cents_from_capture( $cap_res );
	if ( is_wp_error( $live ) ) {
		delete_transient( $lock_key );
		return $live;
	}
	$refundable = min( $refundable, (int) $live );
	if ( $amount_cents > $refundable ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_paypal_exceeds', __( 'Refund amount exceeds the remaining refundable balance.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Sends a refund to PayPal, with the refund lock for the payment held, and records the answer.
 *
 * @param int    $payment_id    Payment post ID.
 * @param int    $amount_cents  Refund amount in cents.
 * @param string $request_id    PayPal-Request-Id (idempotency).
 * @param int    $actor_user_id Actor.
 * @param string $currency      The payment's currency code.
 * @param string $lock_key      Refund lock transient key (released on every exit).
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_paypal_refunds_send( $payment_id, $amount_cents, $request_id, $actor_user_id, $currency, $lock_key ) {
	$refundable = mankai_portal_paypal_refunds_get_refundable_cents( $payment_id );
	if ( $amount_cents > $refundable ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_paypal_exceeds', __( 'Refund amount exceeds the remaining refundable balance.', 'mankai-crm' ) );
	}

	// $currency is the capture's own currency, verified non-empty above - the same
	// value the cap was scaled with. PayPal rejects any other code outright. The
	// amount string is worked out before any call goes out, so a refund PayPal
	// cannot express stops here with nothing sent.
	$wire = mankai_portal_paypal_refunds_wire_amount( $amount_cents, $currency );
	if ( $wire instanceof WP_Error ) {
		delete_transient( $lock_key );
		return $wire;
	}

	$oauth = mankai_portal_paypal_get_oauth_context();
	if ( is_wp_error( $oauth ) ) {
		delete_transient( $lock_key );
		return $oauth;
	}

	$capture_id = mankai_portal_paypal_refunds_resolve_capture_id( $payment_id, $oauth );
	if ( is_wp_error( $capture_id ) ) {
		delete_transient( $lock_key );
		return $capture_id;
	}

	// instanceof, not is_wp_error(): the errors this returned before were returned without that call (it fires a core action).
	$live_ok = mankai_portal_paypal_refunds_confirm_live( $oauth, $capture_id, $refundable, $amount_cents, $lock_key );
	if ( $live_ok instanceof WP_Error ) {
		return $live_ok;
	}

	$body = array(
		'amount' => array(
			'currency_code' => $currency,
			'value'         => $wire['value'],
		),
	);

	$refund_url = $oauth['base_url'] . '/v2/payments/captures/' . rawurlencode( $capture_id ) . '/refund';
	$result     = mankai_portal_paypal_refunds_http_post_json( $refund_url, $oauth['access_token'], $body, $request_id );

	if ( is_wp_error( $result ) ) {
		delete_transient( $lock_key );
		return $result;
	}

	return mankai_portal_paypal_refunds_record_result( $result, $payment_id, $amount_cents, $request_id, $actor_user_id, $currency, $wire['major'], $lock_key );
}

/**
 * Records the refund PayPal accepted on the payment, then releases the refund lock.
 *
 * @param array<string,mixed> $result        PayPal's refund answer.
 * @param int                 $payment_id    Payment post ID.
 * @param int                 $amount_cents  Refund amount in cents.
 * @param string              $request_id    PayPal-Request-Id (idempotency).
 * @param int                 $actor_user_id Actor.
 * @param string              $currency      The payment's currency code.
 * @param float               $amount_major  The refund in major units, as sent to PayPal.
 * @param string              $lock_key      Refund lock transient key.
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_paypal_refunds_record_result( $result, $payment_id, $amount_cents, $request_id, $actor_user_id, $currency, $amount_major, $lock_key ) {
	$refund_id = isset( $result['id'] ) ? sanitize_text_field( (string) $result['id'] ) : '';
	if ( '' === $refund_id ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_paypal_refund_response', __( 'PayPal did not return a refund reference.', 'mankai-crm' ) );
	}

	if ( mankai_portal_paypal_refunds_log_has_refund_id( $payment_id, $refund_id ) ) {
		delete_transient( $lock_key );
		if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
			mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
		}
		return array(
			'paypal_refund_id' => $refund_id,
			'amount_cents'     => $amount_cents,
			'duplicate'        => true,
		);
	}

	$recorded = mankai_portal_paypal_refunds_record_local( $payment_id, $amount_major, $refund_id, $actor_user_id, $request_id, $currency );
	if ( is_wp_error( $recorded ) ) {
		$code = $recorded->get_error_code();
		if ( 'duplicate' === $code || mankai_portal_paypal_refunds_log_has_refund_id( $payment_id, $refund_id ) ) {
			delete_transient( $lock_key );
			if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
				mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
			}
			return array(
				'paypal_refund_id' => $refund_id,
				'amount_cents'     => $amount_cents,
				'duplicate'        => true,
			);
		}
		delete_transient( $lock_key );
		return new WP_Error( 'cp_paypal_record', __( 'Could not save the refund on this payment.', 'mankai-crm' ) );
	}

	delete_transient( $lock_key );

	return array(
		'paypal_refund_id' => $refund_id,
		'amount_cents'     => $amount_cents,
		'duplicate'        => false,
	);
}
