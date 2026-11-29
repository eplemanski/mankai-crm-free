<?php
/**
 * The steps of Stripe's return after the client pays for photos beyond the package, run by
 * mankai_portal_maybe_capture_selection_extras_stripe_return() (gallery-view.php).
 *
 * The return, the webhook and the pending-row sweep all end here. The session is fetched from
 * Stripe and trusted, not the URL: it must be paid, be this client's for this gallery and have
 * charged what it was created for before a payment is recorded and the picks unlock.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finishes a return whose payment is already on file: marks it done and sends the client back to the gallery.
 *
 * @param int    $gallery_id   Gallery post ID.
 * @param int    $user_id      Current client.
 * @param string $extras_token Pending-row token (gallery id _ client id).
 * @param int    $payment_id   The payment record found for the PaymentIntent.
 * @return void
 */
function mankai_portal_sel_extras_stripe_return_known_payment( $gallery_id, $user_id, $extras_token, $payment_id ) {
	if ( function_exists( 'mankai_pi_stripe_done_set' ) ) {
		mankai_pi_stripe_done_set( 'sel_extras', $extras_token, (int) $payment_id );
	}
	// A6-31: one reader for a payment's worth; `payment_amount` is a legacy mirror.
	$amt = function_exists( 'mankai_portal_payment_get_display_gross_amount' )
		? (float) mankai_portal_payment_get_display_gross_amount( $payment_id )
		: (float) get_post_meta( $payment_id, 'mankai_amount', true );
	mankai_portal_selection_extras_stripe_redirect_after_capture(
		$gallery_id,
		$user_id,
		array(
			'amount'   => $amt,
			'currency' => (string) get_post_meta( $payment_id, 'mankai_currency', true ),
			'count'    => 0,
		)
	);
}

/**
 * Logs a paid session that did not charge the extras price and gives the money back (or queues it).
 *
 * Money moved but does not match the extra-photo price: give it back (or queue
 * durable reconciliation) instead of unlocking selections at a price
 * nobody agreed to. Same handling as the print-order return gate.
 *
 * @param array<string,mixed> $session_resp      The Checkout Session from Stripe.
 * @param string              $cs_id             Checkout Session id.
 * @param int                 $gallery_id        Gallery post ID.
 * @param string              $pi_id             PaymentIntent id, or ''.
 * @param float               $expected_cost     Price the session was created with.
 * @param string              $expected_currency Currency the session was created with (upper case).
 * @return void
 */
function mankai_portal_sel_extras_stripe_return_refuse_mismatch( $session_resp, $cs_id, $gallery_id, $pi_id, $expected_cost, $expected_currency ) {
	$got_currency = strtoupper( sanitize_text_field( (string) ( $session_resp['currency'] ?? '' ) ) );
	$got_currency = '' !== $got_currency ? $got_currency : $expected_currency;
	mankai_log(
		sprintf(
			'Mankai CRM: Stripe selection extras return verification failed. cs=%s gallery=%d expected=%.2f %s got=%d minor %s',
			$cs_id,
			$gallery_id,
			$expected_cost,
			$expected_currency,
			(int) ( $session_resp['amount_total'] ?? 0 ),
			$got_currency
		)
	);
	if ( function_exists( 'mankai_bf_refund_or_reconcile' ) && $pi_id ) {
		mankai_bf_refund_or_reconcile(
			'stripe',
			$pi_id,
			mankai_portal_stripe_minor_units_to_amount( (int) ( $session_resp['amount_total'] ?? 0 ), $got_currency ),
			$got_currency,
			'Stripe selection extras verification mismatch (cs ' . $cs_id . ')'
		);
	}
}

/**
 * Writes the payment row for a verified Stripe selection-extras payment.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param int                 $user_id    Current client.
 * @param array<string,mixed> $data       What the session bought (mankai_portal_sel_extras_stripe_paid_for()).
 * @param string              $pi_id      PaymentIntent id, or ''.
 * @param float               $rounded    Amount paid, rounded to cents.
 * @return int|false The new payment's post ID, or a falsy value when the row could not be saved.
 */
function mankai_portal_sel_extras_stripe_return_insert_payment( $gallery_id, $user_id, array $data, $pi_id, $rounded ) {
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	$payment_id = wp_insert_post(
		array(
			'post_type'   => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
			'post_title'  => mankai_portal_sel_extras_record_title( $gallery_id, (string) ( $data['upsell_mode'] ?? '' ) ),
			'post_status' => 'publish',
		)
	);

	if ( $payment_id && ! is_wp_error( $payment_id ) ) {
		update_post_meta( $payment_id, 'mankai_payment_amount', $rounded );
		update_post_meta( $payment_id, 'mankai_amount', $rounded );
		update_post_meta( $payment_id, 'mankai_currency', $data['currency'] ?? mankai_portal_get_default_currency() );
		update_post_meta( $payment_id, 'mankai_client_user_id', $user_id );
		update_post_meta( $payment_id, 'mankai_payment_status', 'completed' );
		update_post_meta( $payment_id, 'mankai_paid_at', current_time( 'mysql' ) );
		update_post_meta( $payment_id, 'mankai_payment_method', 'stripe' );
		update_post_meta( $payment_id, 'mankai_payment_type', 'selection_extras' );
		update_post_meta( $payment_id, 'mankai_payment_category', 'selection_extras' );
		update_post_meta( $payment_id, 'mankai_gateway_provider', 'stripe' );
		update_post_meta( $payment_id, 'mankai_applies_to_project_balance', 0 );
		if ( $pi_id ) {
			update_post_meta( $payment_id, 'mankai_gateway_transaction_id', $pi_id );
		}
		if ( $session_id ) {
			update_post_meta( $payment_id, 'mankai_project_id', $session_id );
		}
		update_post_meta( $payment_id, 'mankai_payment_note', mankai_portal_sel_extras_record_note( $gallery_id, (int) $data['extras_count'], (string) ( $data['upsell_mode'] ?? '' ) ) );
		do_action( 'mankai_portal_payment_recorded', $payment_id, $session_id, $user_id );
		return $payment_id;
	}
	return false;
}

/**
 * Reads which gallery, session and client a Stripe selection-extras return is for.
 *
 * @return array{0:int,1:string,2:int,3:string}|null The gallery id, Checkout Session id, client id and
 *         pending-row token (gallery id _ client id), or null when this is not such a return.
 */
function mankai_portal_sel_extras_stripe_return_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a gateway return, checked against Stripe's own session.
	if ( ! mankai_request_get_filled( 'cp_sel_stripe_capture' ) || ! mankai_request_get_filled( 'cp_sel_gallery' ) || ! mankai_request_get_filled( 'cp_stripe_session' ) ) {
		return null;
	}
	if ( ! is_user_logged_in() || ! function_exists( 'mankai_portal_stripe_api_request' ) ) {
		return null;
	}

	$gallery_id = mankai_request_get_int( 'cp_sel_gallery' );
	$cs_id      = mankai_portal_stripe_checkout_session_id( mankai_request_get_text( 'cp_stripe_session' ) );
	if ( '' === $cs_id ) {
		return null; // Not a Checkout Session id: nothing to ask Stripe about.
	}
	$user_id      = get_current_user_id();
	$extras_token = $gallery_id . '_' . $user_id;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return array( $gallery_id, $cs_id, $user_id, $extras_token );
}

/**
 * Marks the gallery's pending row paid, with the session that paid it.
 *
 * @param string              $extras_token Pending-row token (gallery id _ client id).
 * @param array<string,mixed> $data         What the session bought (mankai_portal_sel_extras_stripe_paid_for()).
 * @param string              $cs_id        Checkout Session id.
 * @param int                 $gallery_id   Gallery post ID.
 * @param int                 $user_id      Current client.
 * @return void
 */
function mankai_portal_sel_extras_stripe_return_mark_paid( $extras_token, array $data, $cs_id, $gallery_id, $user_id ) {
	if ( function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		mankai_pi_stripe_pending_put(
			'sel_extras',
			$extras_token,
			array_merge(
				$data,
				array(
					'status'     => 'paid',
					'cs_id'      => $cs_id,
					'gallery_id' => $gallery_id,
					'user_id'    => $user_id,
				)
			)
		);
	}
}

/**
 * Unlocks the picks for a recorded payment and sends the client back to the gallery.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param int                 $user_id    Current client.
 * @param array<string,mixed> $data       What the session bought (mankai_portal_sel_extras_stripe_paid_for()).
 * @return void
 */
function mankai_portal_sel_extras_stripe_return_unlock_and_redirect( $gallery_id, $user_id, array $data ) {
	// The picks become what was paid for (every photo, or the ones picked at checkout), then freeze. Delivery stays a staff action.
	mankai_portal_sel_extras_unlock_after_payment( $gallery_id, $user_id, (int) ( $data['extras_count'] ?? 0 ), (string) ( $data['upsell_mode'] ?? '' ), $data['picks'] ?? null );

	mankai_portal_selection_extras_stripe_redirect_after_capture(
		$gallery_id,
		$user_id,
		array(
			'amount'   => $data['extras_cost'] ?? 0,
			'currency' => $data['currency'] ?? mankai_portal_get_default_currency(),
			'count'    => $data['extras_count'] ?? 0,
		)
	);
}
