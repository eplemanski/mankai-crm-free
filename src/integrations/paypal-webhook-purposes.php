<?php
/**
 * PayPal webhook: what a completed capture pays for, by the order's purpose.
 *
 * The capture handler, mankai_portal_paypal_webhook_handle_capture_completed()
 * (paypal-webhooks.php), reads the capture, then hands a server-created order to the
 * fulfiller for its purpose here (booking, gift card, selection extras, print order,
 * unified cart, bill pay). A capture with no bound order goes through the entity
 * currency check and the payment recorder at the end of this file.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finishes a paid booking from a PayPal capture.
 *
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @return int|true|WP_Error Booking post ID or true, or an error (skipped, or retry).
 */
function mankai_portal_paypal_webhook_fulfill_booking( $order_id, $dedup_key ) {
	if ( ! mankai_portal_paypal_webhook_load_booking_completer() ) {
		return new WP_Error( 'retry', __( 'Booking completer unavailable.', 'mankai-crm' ) );
	}
	$fin = mankai_bf_complete_paid_paypal_booking( $order_id );
	if ( is_wp_error( $fin ) ) {
		$code = $fin->get_error_code();
		if ( 'skipped' === $code ) {
			return $fin;
		}
		return new WP_Error( 'retry', $fin->get_error_message(), array( 'code' => $code ) );
	}
	set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
	return ! empty( $fin['post_id'] ) ? (int) $fin['post_id'] : true;
}

/**
 * Fulfils a gift card bought through PayPal.
 *
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @return true|WP_Error True when fulfilled, or an error (skipped, or retry).
 */
function mankai_portal_paypal_webhook_fulfill_gift_card( $order_id, $dedup_key ) {
	if ( ! function_exists( 'mankai_gc_paypal_fulfill_paid_order' ) ) {
		return new WP_Error( 'retry', __( 'Gift-card fulfiller unavailable.', 'mankai-crm' ) );
	}
	$fin = mankai_gc_paypal_fulfill_paid_order( $order_id );
	if ( is_wp_error( $fin ) ) {
		$code = $fin->get_error_code();
		if ( 'skipped' === $code ) {
			return $fin;
		}
		return new WP_Error( 'retry', $fin->get_error_message(), array( 'code' => $code ) );
	}
	set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
	return true;
}

/**
 * Records the payment for gallery selection extras bought through PayPal.
 *
 * @param array  $pp_ctx    Server-side context stored with the PayPal order.
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @return int|true|WP_Error|null Payment post ID or true, a retry error, or null when the
 *                                selection finalizer is not available (the caller carries on).
 */
function mankai_portal_paypal_webhook_fulfill_selection_extras( $pp_ctx, $order_id, $dedup_key ) {
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/gallery-view.php' );
	}
	if ( ! function_exists( 'mankai_portal_sel_extras_paypal_finalize_verified' ) ) {
		return null;
	}
	$gid = absint( $pp_ctx['gallery_id'] ?? 0 );
	$uid = absint( $pp_ctx['user_id'] ?? 0 );
	if ( $gid && $uid ) {
		$fin = mankai_portal_sel_extras_paypal_finalize_verified( $order_id, $gid, $uid );
		if ( ! empty( $fin['success'] ) ) {
			set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
			return ! empty( $fin['payment_id'] ) ? (int) $fin['payment_id'] : true;
		}
	}
	mankai_log( 'Mankai CRM: PayPal webhook selection extras not finalized. order=' . $order_id );
	return new WP_Error( 'retry', __( 'Selection extras not recorded.', 'mankai-crm' ) );
}

/**
 * Records a gallery print order paid through PayPal, running the browser return as the buyer.
 *
 * @param array  $pp_ctx    Server-side context stored with the PayPal order.
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @return int|WP_Error Print order or payment post ID, or a retry error.
 */
function mankai_portal_paypal_webhook_fulfill_print_order( $pp_ctx, $order_id, $dedup_key ) {
	$user_id    = absint( $pp_ctx['user_id'] ?? 0 );
	$gallery_id = absint( $pp_ctx['gallery_id'] ?? 0 );
	if ( $user_id && $gallery_id && function_exists( 'mankai_portal_maybe_capture_print_order_return' ) ) {
		mankai_portal_paypal_invoke_return_as_user(
			$user_id,
			array(
				'cp_pp_capture'     => '1',
				'cp_pp_print_order' => '1',
				'cp_pp_gallery'     => $gallery_id,
				'token'             => $order_id,
			),
			'mankai_portal_maybe_capture_print_order_return'
		);
	}
	if ( function_exists( 'mankai_portal_print_order_find_pending' ) ) {
		$po_id = mankai_portal_print_order_find_pending( $order_id );
		if ( $po_id && 'completed' === (string) get_post_meta( $po_id, 'mankai_payment_status', true ) ) {
			set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
			return (int) $po_id;
		}
	}
	if ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) ) {
		$existing = mankai_portal_find_payment_id_by_paypal_order_id( $order_id );
		if ( $existing ) {
			set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
			return (int) $existing;
		}
	}
	return new WP_Error( 'retry', __( 'Print order not recorded.', 'mankai-crm' ) );
}

/**
 * Records a unified cart (prints) paid through PayPal, running the browser return as the buyer.
 *
 * @param array  $pp_ctx    Server-side context stored with the PayPal order.
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @return true|WP_Error True when the cart payment is on file, or a retry error.
 */
function mankai_portal_paypal_webhook_fulfill_unified_print_order( $pp_ctx, $order_id, $dedup_key ) {
	$user_id    = absint( $pp_ctx['user_id'] ?? 0 );
	$gallery_id = absint( $pp_ctx['gallery_id'] ?? 0 );
	if ( $user_id && $gallery_id && function_exists( 'mankai_portal_maybe_capture_unified_paypal_return' ) ) {
		mankai_portal_paypal_invoke_return_as_user(
			$user_id,
			array(
				'cp_uc_pp_capture'  => '1',
				'cp_uc_print_order' => '1',
				'cp_uc_gallery'     => $gallery_id,
				'token'             => $order_id,
			),
			'mankai_portal_maybe_capture_unified_paypal_return'
		);
	}
	// This order's record, not an earlier order from the same gallery.
	if ( $user_id && $gallery_id && function_exists( 'mankai_portal_ucart_payment_is_recorded' ) && mankai_portal_ucart_payment_is_recorded( 'paypal', $order_id ) ) {
		set_transient( $dedup_key, 1, function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
		return true;
	}
	return new WP_Error( 'retry', __( 'Unified print order not recorded.', 'mankai-crm' ) );
}

/**
 * Records a bill-pay capture, after checking it against the amount and currency the checkout bound.
 *
 * @param array  $pp_ctx    Server-side context stored with the PayPal order.
 * @param string $order_id  PayPal order id.
 * @param string $dedup_key Transient key that marks the capture as handled.
 * @param float  $amount    Captured amount.
 * @param string $currency  Captured currency code.
 * @return int|WP_Error Payment post ID, or an error (skipped, duplicate, or retry).
 */
function mankai_portal_paypal_webhook_fulfill_bill_pay( $pp_ctx, $order_id, $dedup_key, $amount, $currency ) {
	$project_id = absint( $pp_ctx['project_id'] ?? 0 );
	$user_id    = absint( $pp_ctx['user_id'] ?? 0 );
	$ctx_amount = isset( $pp_ctx['amount'] ) ? (float) $pp_ctx['amount'] : 0.0;
	$ctx_cur    = strtoupper( sanitize_text_field( (string) ( $pp_ctx['currency'] ?? '' ) ) );
	$tolerance  = defined( 'MANKAI_PI_AMOUNT_TOLERANCE' ) ? (float) MANKAI_PI_AMOUNT_TOLERANCE : 0.02;
	if ( $ctx_amount <= 0 || '' === $ctx_cur || $ctx_cur !== $currency || abs( $amount - $ctx_amount ) > $tolerance ) {
		mankai_log(
			sprintf(
				'Mankai CRM: PayPal webhook bill-pay amount/currency mismatch. order=%s expected=%.2f %s got=%.2f %s',
				$order_id,
				$ctx_amount,
				'' !== $ctx_cur ? $ctx_cur : '(empty)',
				$amount,
				$currency
			)
		);
		return new WP_Error( 'skipped', __( 'Capture does not match the checkout amount.', 'mankai-crm' ) );
	}
	if ( ! $project_id || ! $user_id || ! function_exists( 'mankai_portal_billpay_paypal_finalize_verified' ) ) {
		return new WP_Error( 'retry', __( 'Bill-pay context incomplete.', 'mankai-crm' ) );
	}
	$fin = mankai_portal_billpay_paypal_finalize_verified( $order_id, $project_id, $user_id );
	if ( ! empty( $fin['success'] ) ) {
		set_transient( $dedup_key, 1, HOUR_IN_SECONDS );
		if ( ! empty( $fin['payment_id'] ) ) {
			return (int) $fin['payment_id'];
		}
		return new WP_Error( 'duplicate', __( 'Payment already recorded.', 'mankai-crm' ) );
	}
	mankai_log( 'Mankai CRM: PayPal webhook bill-pay not finalized. order=' . $order_id );
	return new WP_Error( 'retry', __( 'Bill-pay payment not recorded.', 'mankai-crm' ) );
}

/**
 * Hands a capture whose PayPal order this server created to the fulfiller for its purpose.
 *
 * @param string     $purpose   Purpose stored with the order ('' when the order has no context).
 * @param array|null $pp_ctx    Server-side context stored with the PayPal order.
 * @param string     $order_id  PayPal order id.
 * @param string     $dedup_key Transient key that marks the capture as handled.
 * @param float      $amount    Captured amount.
 * @param string     $currency  Captured currency code.
 * @return mixed|null What the fulfiller returned, or null when no fulfiller took the capture
 *                    (an unknown purpose, or selection extras without their finalizer).
 */
function mankai_portal_paypal_webhook_fulfill_bound_order( $purpose, $pp_ctx, $order_id, $dedup_key, $amount, $currency ) {
	if ( 'booking' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_booking( $order_id, $dedup_key );
	}
	if ( 'gift_card' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_gift_card( $order_id, $dedup_key );
	}
	if ( 'selection_extras' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_selection_extras( $pp_ctx, $order_id, $dedup_key );
	}
	if ( 'print_order' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_print_order( $pp_ctx, $order_id, $dedup_key );
	}
	if ( 'unified_print_order' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_unified_print_order( $pp_ctx, $order_id, $dedup_key );
	}
	if ( 'bill_pay' === $purpose ) {
		return mankai_portal_paypal_webhook_fulfill_bill_pay( $pp_ctx, $order_id, $dedup_key, $amount, $currency );
	}
	return null;
}

/**
 * Checks that a capture is in the currency of the record it pays, when its order has no bound context.
 *
 * @param int    $entity_id Billing entity (session or invoice) the order's reference id names.
 * @param string $order_id  PayPal order id.
 * @param string $currency  Captured currency code.
 * @param float  $amount    Captured amount (for the log line).
 * @return WP_Error|null A skipped error when the currencies differ, null when they match.
 */
function mankai_portal_paypal_webhook_check_entity_currency( $entity_id, $order_id, $currency, $amount ) {
	// 2026-09 multi-currency audit: this fallthrough was the one capture-recording
	// path with no currency verification at all. It runs only when the bound order
	// context is gone (TTL expired, or already consumed by an earlier delivery),
	// resolves the entity straight from the order's reference_id, and then wrote
	// the capture's own currency_code onto the payment post as fact - so a capture
	// in one currency could be recorded against a record denominated in another,
	// where mankai_portal_calc_remaining()/mankai_portal_calc_payment_type() in
	// mankai_portal_paypal_webhook_record_entity_payment() and the ledger count it at
	// FACE VALUE. Every sibling path already checks: the bound 'bill_pay' fulfiller
	// (mankai_portal_paypal_webhook_fulfill_bill_pay()), mankai_pi_paypal_capture_order_verified() for the
	// print/selection/gift-card/booking purposes, and the Stripe equivalents.
	//
	// The expected code is resolved through mankai_portal_gateway_paypal_currency_code()
	// because that is the normaliser the CREATE side goes through
	// (cp_portal_ajax_paypal_create_order() in src/integrations/jetformbuilder.php,
	// which is also what sets the project_{id} reference_id this path reads, and
	// mankai_portal_maybe_capture_print_order_return() in features/print-orders/domain.php).
	// A capture can therefore only ever come back in the code that normaliser
	// produces; comparing raw entity meta instead would reject every legitimate
	// capture on a site running the USD-only launch lock over a legacy non-USD
	// record. A record with no `currency` meta is USD, never "whatever is
	// configured right now" - {@see mankai_portal_get_currency()}'s pinned fallback -
	// so USD-only data never starts failing a check it used to pass.
	$expected_currency = function_exists( 'mankai_portal_get_currency' )
		? (string) mankai_portal_get_currency( $entity_id )
		: '';
	if ( '' === trim( $expected_currency ) ) {
		$expected_currency = 'USD';
	}
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$expected_currency = (string) mankai_portal_gateway_paypal_currency_code( $expected_currency );
	}
	$expected_currency = strtoupper( trim( $expected_currency ) );

	if ( '' === $expected_currency || $expected_currency !== $currency ) {
		mankai_log(
			sprintf(
				'Mankai CRM: PayPal webhook capture currency mismatch. order=%s entity=%d expected=%s got=%s amount=%.2f',
				$order_id,
				$entity_id,
				'' !== $expected_currency ? $expected_currency : '(empty)',
				$currency,
				$amount
			)
		);
		// Fail closed, and with 'skipped' (HTTP 200) rather than 'retry' (500) for
		// the same reason the bound 'bill_pay' fulfiller does: a redelivery of
		// this capture carries the same currency, so retrying can never resolve it.
		// Nothing is written - no payment post, no dedup transient - so the capture
		// stays visible to reconciliation and to the admin.
		return new WP_Error( 'skipped', __( 'Capture currency does not match the record it pays.', 'mankai-crm' ) );
	}
	return null;
}

/**
 * Writes the payment post for a capture on its billing entity, then marks the capture handled.
 *
 * @param int    $entity_id  Billing entity (session or invoice) the payment is for.
 * @param string $order_id   PayPal order id.
 * @param string $capture_id PayPal capture id.
 * @param float  $amount     Captured amount.
 * @param string $currency   Captured currency code.
 * @param string $dedup_key  Transient key that marks the capture as handled.
 * @return int|WP_Error Payment post ID, or an error (skipped, or insert_failed).
 */
function mankai_portal_paypal_webhook_record_entity_payment( $entity_id, $order_id, $capture_id, $amount, $currency, $dedup_key ) {
	$type = mankai_portal_calc_payment_type( $entity_id, $amount );

	$client_user_id = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => 'Payment - ' . get_the_title( $entity_id ),
		),
		true
	);

	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		return new WP_Error( 'insert_failed', __( 'Could not create payment post.', 'mankai-crm' ) );
	}

	$mode = 'sandbox';
	if ( function_exists( 'mankai_portal_paypal_get_oauth_context' ) ) {
		$ctx = mankai_portal_paypal_get_oauth_context();
		if ( ! is_wp_error( $ctx ) && ! empty( $ctx['mode'] ) ) {
			$mode = (string) $ctx['mode'];
		}
	}

	$rounded = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( $amount, 2 );

	$overpaid = false;
	if ( function_exists( 'mankai_portal_calc_remaining' ) ) {
		$remaining_before = mankai_portal_calc_remaining( $entity_id );
		if ( $remaining_before >= 0 && $rounded > $remaining_before + 0.01 ) {
			$overpaid = true;
		}
	}

	update_post_meta( $payment_post_id, 'mankai_project_id', $entity_id );
	update_post_meta( $payment_post_id, 'mankai_client_user_id', $client_user_id );
	update_post_meta( $payment_post_id, 'mankai_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_payment_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_currency', $currency );
	update_post_meta( $payment_post_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_post_id, 'mankai_payment_method', 'paypal' );
	update_post_meta( $payment_post_id, 'mankai_payment_type', $type );
	update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'paypal' );
	update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 1 );
	update_post_meta( $payment_post_id, 'mankai_gateway_transaction_id', $capture_id );
	update_post_meta( $payment_post_id, 'mankai_paypal_order_id', $order_id );
	$pp_mode_meta = defined( 'MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META' ) ? MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META : 'mankai_paypal_api_mode';
	update_post_meta( $payment_post_id, $pp_mode_meta, $mode );

	if ( $overpaid ) {
		$overage = function_exists( 'mankai_portal_round_money' )
			? mankai_portal_round_money( $rounded - $remaining_before )
			: round( $rounded - $remaining_before, 2 );
		update_post_meta( $payment_post_id, 'mankai_overpayment_flag', 1 );
		update_post_meta( $payment_post_id, 'mankai_overpayment_amount', $overage );
		mankai_log( sprintf( 'Mankai CRM: PayPal webhook overpayment detected. entity=%d payment=%d amount=%.2f remaining_was=%.2f overage=%.2f', $entity_id, $payment_post_id, $rounded, $remaining_before, $overage ) );
	}

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && get_post_type( $entity_id ) === MANKAI_PORTAL_SESSION_CPT ) {
		update_post_meta( $payment_post_id, 'mankai_session_id', $entity_id );
	}

	set_transient( $dedup_key, 1, HOUR_IN_SECONDS );

	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}

	do_action( 'mankai_portal_payment_recorded', $payment_post_id, $entity_id, $client_user_id );

	return (int) $payment_post_id;
}
