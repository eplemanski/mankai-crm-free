<?php
/**
 * Bill pay: the steps behind mankai_portal_billpay_paypal_finalize_verified() (bill-pay.php).
 *
 * Once the finalizer holds the capture lock for a PayPal order, it checks the order's bound
 * context, has payment-integrity capture and verify the order, and writes the payment post.
 * The browser return, the AJAX capture and the PayPal webhook all end up here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verifies and records a bill-pay PayPal order while the finalize lock for it is held.
 *
 * @param string $order_id          PayPal order id.
 * @param int    $project_id        Entity id from the request.
 * @param int    $user_id           Current user id.
 * @param string $dedup_capture_key Transient key that marks the order as captured.
 * @return array{success?:bool,error?:string,message?:string,txn_id?:string,project_id?:int,payment_id?:int}
 */
function mankai_portal_billpay_paypal_finalize_locked( $order_id, $project_id, $user_id, $dedup_capture_key ) {
	if ( get_transient( $dedup_capture_key ) || ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) && mankai_portal_find_payment_id_by_paypal_order_id( $order_id ) ) ) {
		return mankai_portal_billpay_paypal_already_recorded( $order_id, $project_id );
	}

	$ctx    = mankai_pi_paypal_order_ctx_get( $order_id );
	$assert = mankai_portal_billpay_paypal_assert_ctx_for_request( $ctx, $project_id, $user_id );
	if ( is_wp_error( $assert ) ) {
		mankai_log(
			sprintf(
				'Mankai CRM: Bill-pay PayPal finalize refused (%s). order=%s project=%d user=%d',
				$assert->get_error_code(),
				$order_id,
				$project_id,
				$user_id
			)
		);
		return array( 'error' => $assert->get_error_message() );
	}

	$expected_amount   = (float) $ctx['amount'];
	$expected_currency = strtoupper( (string) $ctx['currency'] );

	$expected = array(
		'currency' => $expected_currency,
		'amount'   => $expected_amount,
		'purpose'  => 'bill_pay',
	);

	/**
	 * Test/extension seam: short-circuit verified capture (array|WP_Error).
	 * Production must leave this null so PI capture runs.
	 *
	 * @param null|array|WP_Error $preempt Preempt result.
	 * @param string              $order_id Order id.
	 * @param array               $expected Expected money/purpose.
	 */
	$capture = apply_filters( 'mankai_portal_billpay_paypal_pre_verified_capture', null, $order_id, $expected );
	if ( null === $capture ) {
		$capture = mankai_pi_paypal_capture_order_verified( $order_id, $expected, true );
	}

	if ( is_wp_error( $capture ) ) {
		return array( 'error' => $capture->get_error_message() );
	}

	return mankai_portal_billpay_paypal_record_capture( $order_id, $project_id, $user_id, $capture, $dedup_capture_key );
}

/**
 * Writes the payment post for a verified bill-pay capture, or queues recovery when it cannot.
 *
 * @param string $order_id          PayPal order id.
 * @param int    $project_id        Entity id from the request.
 * @param int    $user_id           Current user id.
 * @param array  $capture           Verified capture (txn_id, amount, currency).
 * @param string $dedup_capture_key Transient key that marks the order as captured.
 * @return array{success?:bool,error?:string,message?:string,txn_id?:string,project_id?:int,payment_id?:int}
 */
function mankai_portal_billpay_paypal_record_capture( $order_id, $project_id, $user_id, $capture, $dedup_capture_key ) {
	$amount   = (float) ( $capture['amount'] ?? 0 );
	$currency = strtoupper( (string) ( $capture['currency'] ?? '' ) );
	$txn_id   = sanitize_text_field( (string) ( $capture['txn_id'] ?? '' ) );

	if ( $amount <= 0 || '' === $currency || '' === $txn_id ) {
		return array( 'error' => __( 'The payment amount could not be confirmed. Please contact us.', 'mankai-crm' ) );
	}

	if ( function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id ) ) {
		set_transient( $dedup_capture_key, 1, HOUR_IN_SECONDS );
		delete_transient( 'mankai_pp_order_' . $order_id );
		if ( function_exists( 'mankai_pi_paypal_order_ctx_delete' ) ) {
			mankai_pi_paypal_order_ctx_delete( $order_id );
		}
		if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
			mankai_portal_invalidate_ledger_cache( $project_id );
		}
		return array(
			'success'    => true,
			'message'    => __( 'This payment is already on your account.', 'mankai-crm' ),
			'project_id' => $project_id,
			'txn_id'     => $txn_id,
		);
	}

	$type = function_exists( 'mankai_portal_calc_payment_type' ) ? mankai_portal_calc_payment_type( $project_id, $amount ) : 'pay_in_full';
	// $rounded is persisted as this payment's amount alongside $currency (resolved
	// above from the PayPal capture), so it must be rounded to that currency's own
	// minor unit rather than to a presumed two decimals.
	$rounded = function_exists( 'mankai_portal_round_money_for_currency' )
	? mankai_portal_round_money_for_currency( $amount, $currency )
	: round( $amount, 2 );
	$title   = function_exists( 'get_the_title' ) ? get_the_title( $project_id ) : (string) $project_id;

	$meta = mankai_portal_billpay_paypal_payment_meta( $order_id, $project_id, $user_id, $txn_id, $rounded, $currency, $type );

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
			'post_status' => 'publish',
			'post_title'  => sprintf( /* translators: %s: project title */ __( 'Payment - %s', 'mankai-crm' ), $title ),
		),
		true
	);

	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		$recipe = array(
			'post_title' => sprintf( /* translators: %s: project title */ __( 'Payment - %s', 'mankai-crm' ), $title ),
			'meta'       => $meta,
		);
		mankai_portal_billpay_paypal_enqueue_persist_failure(
			$txn_id,
			$rounded,
			$currency,
			$recipe,
			'Bill-pay PayPal capture succeeded but payment post insert failed; order=' . $order_id
		);
		return array(
			'error' => __( 'Your payment went through, but we could not save it to your account. Please contact us with your receipt. Recovery has been queued.', 'mankai-crm' ),
		);
	}

	foreach ( $meta as $mk => $mv ) {
		update_post_meta( (int) $payment_post_id, mankai_portal_meta_key( $mk ), $mv );
	}

	return mankai_portal_billpay_paypal_commit_payment( $order_id, $project_id, $user_id, $dedup_capture_key, $payment_post_id, $rounded, $currency, $txn_id );
}

/**
 * Builds the post meta of a bill-pay PayPal payment.
 *
 * @param string $order_id   PayPal order id.
 * @param int    $project_id Entity id from the request.
 * @param int    $user_id    Current user id.
 * @param string $txn_id     PayPal capture id.
 * @param float  $rounded    Amount rounded to the capture currency's minor unit.
 * @param string $currency   Capture currency code.
 * @param string $type       Payment type from the entity's balance.
 * @return array<string,mixed> Meta key => value.
 */
function mankai_portal_billpay_paypal_payment_meta( $order_id, $project_id, $user_id, $txn_id, $rounded, $currency, $type ) {
	$meta = array(
		'project_id'                 => $project_id,
		'client_user_id'             => $user_id,
		'amount'                     => $rounded,
		'payment_amount'             => $rounded,
		'currency'                   => $currency,
		'paid_at'                    => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
		'payment_status'             => 'completed',
		'payment_method'             => 'paypal',
		'payment_type'               => $type,
		'gateway_provider'           => 'paypal',
		'applies_to_project_balance' => 1,
		'gateway_transaction_id'     => $txn_id,
		'paypal_order_id'            => $order_id,
	);
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && function_exists( 'get_post_type' ) && get_post_type( $project_id ) === MANKAI_PORTAL_SESSION_CPT ) {
		$meta['session_id'] = $project_id;
	}
	$pp_mode_meta = defined( 'MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META' ) ? MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META : 'mankai_paypal_api_mode';
	if ( function_exists( 'mankai_portal_get_setting' ) && defined( 'MANKAI_PORTAL_OPT_PAYPAL_MODE' ) ) {
		$meta[ $pp_mode_meta ] = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
	}
	return $meta;
}

/**
 * Marks a bill-pay PayPal order as captured once its payment post exists, and builds the reply.
 *
 * @param string $order_id          PayPal order id.
 * @param int    $project_id        Entity id from the request.
 * @param int    $user_id           Current user id.
 * @param string $dedup_capture_key Transient key that marks the order as captured.
 * @param int    $payment_post_id   The new payment post.
 * @param float  $rounded           Amount rounded to the capture currency's minor unit.
 * @param string $currency          Capture currency code.
 * @param string $txn_id            PayPal capture id.
 * @return array{success:bool,message:string,txn_id:string,project_id:int,payment_id:int}
 */
function mankai_portal_billpay_paypal_commit_payment( $order_id, $project_id, $user_id, $dedup_capture_key, $payment_post_id, $rounded, $currency, $txn_id ) {
	set_transient( $dedup_capture_key, 1, HOUR_IN_SECONDS );
	set_transient( '_mankai_paypal_order_ajax_' . md5( $order_id ), 1, HOUR_IN_SECONDS );
	delete_transient( 'mankai_pp_order_' . $order_id );
	if ( function_exists( 'mankai_pi_paypal_order_ctx_delete' ) ) {
		mankai_pi_paypal_order_ctx_delete( $order_id );
	}

	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $project_id );
	}

	do_action( 'mankai_portal_payment_recorded', (int) $payment_post_id, $project_id, $user_id );

	$msg = function_exists( 'mankai_portal_format_money' )
	? sprintf(
		/* translators: %s: Formatted payment amount with currency. */
		__( 'Payment of %s recorded.', 'mankai-crm' ),
		wp_strip_all_tags( mankai_portal_format_money( $rounded, $currency ) )
	)
	: __( 'Payment received.', 'mankai-crm' );

	return array(
		'success'    => true,
		'message'    => $msg,
		'txn_id'     => $txn_id,
		'project_id' => $project_id,
		'payment_id' => (int) $payment_post_id,
	);
}
