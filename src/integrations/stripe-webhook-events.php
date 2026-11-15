<?php
/**
 * The steps of Stripe's webhook endpoint (mankai_portal_stripe_handle_webhook(), stripe.php).
 *
 * The endpoint is anonymous, so it rate-limits first, then checks the signature and the
 * timestamp of the payload before it trusts a single field. Each step here either ends the
 * request with the status code Stripe expects (the retry codes make Stripe send the event
 * again) or hands the verified event on to the next one.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ends the request with 429 when this client has used up the endpoint's budget.
 *
 * Audit A7-21: this endpoint is anonymous and was not rate-limited, unlike
 * the 24 other public endpoints. Stripe retries, so a brief 429 loses
 * nothing; the budget is generous enough not to trip real traffic.
 *
 * @return void
 */
function mankai_portal_stripe_webhook_rate_limit() {
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		$stripe_limited = mankai_pi_rate_limit( 'stripe_webhook', array( mankai_pi_client_ip() ), 120, 60 );
		if ( is_wp_error( $stripe_limited ) ) {
			status_header( 429 );
			echo 'Too many requests.';
			exit;
		}
	}
}

/**
 * Splits a Stripe-Signature header into its timestamp and its v1 signatures.
 *
 * Audit A7-28: during Stripe's endpoint-secret rotation the header carries
 * MULTIPLE v1= schemes, one per active secret. Assigning into a map keyed by
 * scheme name kept only the last, so an event signed with the other key was
 * rejected and the payment silently never recorded. Collect them all.
 *
 * @param string $sig The Stripe-Signature header.
 * @return array{0:string,1:array<int,string>} The timestamp ('' when missing) and every v1 signature.
 */
function mankai_portal_stripe_webhook_parse_signature( $sig ) {
	$timestamp  = '';
	$signatures = array();
	foreach ( explode( ',', $sig ) as $part ) {
		$kv = explode( '=', $part, 2 );
		if ( count( $kv ) !== 2 ) {
			continue;
		}
		$key   = trim( $kv[0] );
		$value = trim( $kv[1] );
		if ( 't' === $key && '' === $timestamp ) {
			$timestamp = $value;
		} elseif ( 'v1' === $key && '' !== $value ) {
			$signatures[] = $value;
		}
	}
	return array( $timestamp, $signatures );
}

/**
 * Checks the webhook's signature and timestamp and decodes the event, or ends the request.
 *
 * @param string|false $payload The raw request body.
 * @return array<string,mixed> The verified event.
 */
function mankai_portal_stripe_webhook_verified_event( $payload ) {
	$sig    = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ) : '';
	$secret = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET );

	if ( ! $secret ) {
		status_header( 403 );
		echo 'Webhook secret not configured.';
		exit;
	}

	if ( ! $sig ) {
		status_header( 400 );
		echo 'Missing signature.';
		exit;
	}

	list( $timestamp, $signatures ) = mankai_portal_stripe_webhook_parse_signature( $sig );

	if ( ! $timestamp || ! $signatures ) {
		status_header( 400 );
		echo 'Invalid signature format.';
		exit;
	}

	$signed   = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
	$verified = false;
	foreach ( $signatures as $candidate ) {
		// hash_equals on every candidate - no early exit, so the comparison
		// stays constant-time with respect to which scheme matched.
		if ( hash_equals( $signed, $candidate ) ) {
			$verified = true;
		}
	}
	if ( ! $verified ) {
		status_header( 400 );
		echo 'Invalid signature.';
		exit;
	}

	if ( abs( time() - (int) $timestamp ) > 300 ) {
		status_header( 400 );
		echo 'Timestamp too old.';
		exit;
	}

	$event = json_decode( $payload, true );
	if ( ! $event || empty( $event['type'] ) ) {
		status_header( 400 );
		echo 'Invalid payload.';
		exit;
	}
	return $event;
}

/**
 * Fulfills the paid Checkout Session a checkout event carries, or ends the request with a 500 so Stripe retries.
 *
 * @param array<string,mixed> $event The verified event.
 * @return void
 */
function mankai_portal_stripe_webhook_fulfill_paid_event( $event ) {
	$paid_checkout_types = array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' );
	if ( in_array( (string) $event['type'], $paid_checkout_types, true ) ) {
		$session = $event['data']['object'] ?? array();
		$cs_id   = sanitize_text_field( (string) ( $session['id'] ?? '' ) );
		if ( $cs_id && is_array( $session ) ) {
			$pstatus = (string) ( $session['payment_status'] ?? '' );
			if ( 'paid' !== $pstatus && 'checkout.session.completed' === $event['type'] ) {
				// Delayed methods: wait for checkout.session.async_payment_succeeded.
				mankai_log( 'Mankai CRM: Stripe checkout.session.completed unpaid; waiting for async payment. cs=' . $cs_id );
			} else {
				$result = mankai_portal_stripe_handle_paid_checkout_session( $session );
				if ( is_wp_error( $result ) && 'retry' === $result->get_error_code() ) {
					status_header( 500 );
					echo wp_json_encode( array( 'error' => 'fulfillment_retry' ) );
					exit;
				}
			}
		}
	}
}

/**
 * Frees the slot hold and gift-card earmark of a checkout that failed or expired unpaid.
 *
 * Failed delayed payments and checkouts that expired unpaid free their slot
 * hold and gift-card earmark right away.
 *
 * @param array<string,mixed> $event The verified event.
 * @return void
 */
function mankai_portal_stripe_webhook_release_unpaid_event( $event ) {
	if ( in_array( (string) $event['type'], array( 'checkout.session.async_payment_failed', 'checkout.session.expired' ), true ) ) {
		$session = $event['data']['object'] ?? array();
		$token   = sanitize_text_field( (string) ( $session['metadata']['booking_token'] ?? '' ) );
		if ( $token && function_exists( 'mankai_portal_stripe_release_booking_checkout_reservations' ) ) {
			mankai_portal_stripe_release_booking_checkout_reservations( $token );
		}
	}
}

/**
 * Applies a refund event to the ledger, or ends the request with a 500 so Stripe retries.
 *
 * Refunds issued in Stripe Dashboard (or other clients) - keep mankai_stripe_refund_total in sync with ledger net. Subscribe
 * this endpoint to `refund.created`, `refund.updated`, `refund.failed`, `charge.dispute.created` and the checkout types above.
 *
 * @param array<string,mixed> $event The verified event.
 * @return void
 */
function mankai_portal_stripe_webhook_sync_refund_event( $event ) {
	if ( in_array( (string) $event['type'], array( 'refund.created', 'refund.updated', 'refund.failed' ), true )
		&& function_exists( 'mankai_portal_stripe_webhook_apply_refund_object' ) ) {
		$refund_result = mankai_portal_stripe_webhook_apply_refund_object( $event );
		if ( is_wp_error( $refund_result ) ) {
			$code = $refund_result->get_error_code();
			if ( ! in_array( $code, array( 'duplicate', 'skipped' ), true ) ) {
				status_header( 500 );
				echo wp_json_encode(
					array(
						'error' => 'refund_retry',
						'code'  => $code,
					)
				);
				exit;
			}
		}
	}
}
