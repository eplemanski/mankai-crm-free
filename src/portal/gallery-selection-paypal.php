<?php
/**
 * Finishing a PayPal payment for photos beyond the package: the steps of
 * mankai_portal_sel_extras_paypal_finalize_verified() (gallery-view.php).
 *
 * Ordering (LB-003): the finalizer first claims the order, re-checks that nothing is committed
 * yet, verifies the order's own context, captures at PayPal, writes the payment row, and only
 * then unlocks the picks. Every function here answers with the array the finalizer returns.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks the finalize request is one this client may make, or returns the error to answer with.
 *
 * @param string $order_id   PayPal order id (return token).
 * @param int    $gallery_id Gallery id from URL.
 * @param int    $user_id    Current user.
 * @return array{error:string}|null The error, or null when the request may go on.
 */
function mankai_portal_sel_extras_paypal_finalize_refusal( $order_id, $gallery_id, $user_id ) {
	if ( ! $order_id || ! $gallery_id || ! $user_id ) {
		return array( 'error' => 'missing' );
	}

	if ( ! function_exists( 'mankai_pi_paypal_capture_order_verified' ) || ! function_exists( 'mankai_pi_paypal_order_ctx_get' ) ) {
		return array( 'error' => 'pi_missing' );
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : array();
	if ( empty( $gallery ) ) {
		return array( 'error' => 'gallery' );
	}
	if ( function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id ) ) {
		return array( 'error' => 'access' );
	}
	if ( (int) ( $gallery['client_user_id'] ?? 0 ) !== $user_id ) {
		return array( 'error' => 'access' );
	}
	return null;
}

/**
 * Reads the order's own context and checks it names this gallery and client.
 *
 * @param string $order_id   PayPal order id.
 * @param int    $gallery_id Gallery id from URL.
 * @param int    $user_id    Current user.
 * @return array{ctx?:array<string,mixed>,data?:mixed,transient_key?:string,error?:string} The context, the checkout hint
 *         transient and its key, or the error to answer with.
 */
function mankai_portal_sel_extras_paypal_order_context( $order_id, $gallery_id, $user_id ) {
	$ctx    = mankai_pi_paypal_order_ctx_get( $order_id );
	$assert = mankai_portal_sel_extras_paypal_assert_ctx_for_request( $ctx, $order_id, $gallery_id, $user_id );
	if ( is_wp_error( $assert ) ) {
		mankai_log(
			sprintf(
				'Mankai CRM: Selection-extras PayPal finalize refused (%s). order=%s gallery=%d user=%d',
				$assert->get_error_code(),
				$order_id,
				$gallery_id,
				$user_id
			)
		);
		return array( 'error' => $assert->get_error_code() );
	}

	// Optional UX transient must not contradict PI binding when present.
	$transient_key = 'mankai_sel_extras_' . $gallery_id . '_' . $user_id;
	$data          = get_transient( $transient_key );
	if ( is_array( $data ) && ! empty( $data['paypal_order'] )
		&& ! hash_equals( (string) $data['paypal_order'], $order_id ) ) {
		return array( 'error' => 'token_mismatch' );
	}

	return array(
		'ctx'           => $ctx,
		'data'          => $data,
		'transient_key' => $transient_key,
	);
}

/**
 * Captures the order at PayPal, checked against the amount and currency its context recorded.
 *
 * @param string              $order_id PayPal order id.
 * @param array<string,mixed> $ctx      The order's context.
 * @return array<string,mixed>|WP_Error The verified capture.
 */
function mankai_portal_sel_extras_paypal_verified_capture( $order_id, array $ctx ) {
	$expected_amount   = (float) $ctx['amount'];
	$expected_currency = strtoupper( (string) $ctx['currency'] );

	$expected = array(
		'currency' => $expected_currency,
		'amount'   => $expected_amount,
		'purpose'  => 'selection_extras',
	);

	/**
	 * Test seam: short-circuit verified capture. Production leaves null.
	 *
	 * @param null|array|WP_Error $preempt Preempt.
	 * @param string              $order_id Order id.
	 * @param array               $expected Expected.
	 */
	$capture = apply_filters( 'mankai_portal_sel_extras_paypal_pre_verified_capture', null, $order_id, $expected );
	if ( null === $capture ) {
		$capture = mankai_pi_paypal_capture_order_verified( $order_id, $expected, true );
	}
	return $capture;
}

/**
 * Unlocks the picks for a capture whose payment row already exists, without inserting it again.
 *
 * @param array<string,mixed> $fin      The finalize state: order_id, gallery_id, user_id, ctx, extras_count, dedup_key and transient_key.
 * @param float               $amount   Captured amount.
 * @param string              $currency Captured currency (upper case).
 * @return array<string,mixed> The finalizer's success answer.
 */
function mankai_portal_sel_extras_paypal_unlock_recorded( array $fin, $amount, $currency ) {
	$ctx = $fin['ctx'];
	set_transient( $fin['dedup_key'], 1, HOUR_IN_SECONDS );
	// Durable payment already exists for this capture; unlock without inserting again.
	if ( (int) get_post_meta( $fin['gallery_id'], 'mankai_selections_extras_paid', true ) !== 1 ) {
		mankai_portal_sel_extras_unlock_after_payment( $fin['gallery_id'], $fin['user_id'], $fin['extras_count'], (string) ( $ctx['upsell_mode'] ?? '' ), $ctx['picks'] ?? null );
	}
	delete_transient( $fin['transient_key'] );
	if ( function_exists( 'mankai_pi_paypal_order_ctx_delete' ) ) {
		mankai_pi_paypal_order_ctx_delete( $fin['order_id'] );
	}
	return array(
		'success'           => true,
		'already_processed' => true,
		'amount'            => $amount,
		'currency'          => $currency,
		'extras_count'      => $fin['extras_count'],
	);
}

/**
 * The payment row's fields for a captured selection-extras PayPal payment.
 *
 * @param array<string,mixed> $fin      The finalize state (see mankai_portal_sel_extras_paypal_unlock_recorded()).
 * @param string              $txn_id   PayPal capture id.
 * @param string              $currency Captured currency (upper case).
 * @param float               $rounded  Captured amount, rounded to cents.
 * @param int                 $session_id Session the gallery belongs to, or 0.
 * @return array<string,mixed> Meta key => value.
 */
function mankai_portal_sel_extras_paypal_payment_meta( array $fin, $txn_id, $currency, $rounded, $session_id ) {
	$gallery_id   = $fin['gallery_id'];
	$extras_count = $fin['extras_count'];
	$ctx          = $fin['ctx'];

	$meta = array(
		// `amount` is the canonical money key (ledger SQL, refund caps,
		// mankai_portal_payment_get_ledger_gross_amount). This path wrote only the
		// legacy `payment_amount` mirror, so every ledger/KPI reader scored
		// these PayPal selection-extras payments at 0.00 — the exact drift
		// audit A6-31 predicted from keeping two keys for one figure.
		'amount'                     => $rounded,
		'payment_amount'             => $rounded,
		'currency'                   => $currency,
		'client_user_id'             => $fin['user_id'],
		'payment_status'             => 'completed',
		'paid_at'                    => current_time( 'mysql' ),
		'payment_method'             => 'paypal',
		'payment_type'               => 'selection_extras',
		'payment_category'           => 'selection_extras',
		'gateway_provider'           => 'paypal',
		'applies_to_project_balance' => 0,
		'gateway_transaction_id'     => $txn_id,
		'paypal_order_id'            => $fin['order_id'],
		'_mankai_sel_extras_count'       => $extras_count,
		'payment_note'               => mankai_portal_sel_extras_record_note( $gallery_id, $extras_count, (string) ( $ctx['upsell_mode'] ?? '' ) ),
	);
	if ( $session_id ) {
		$meta['project_id'] = $session_id;
	}
	return $meta;
}

/**
 * Writes the payment row for a captured selection-extras PayPal payment, or queues it for reconciliation.
 *
 * @param array<string,mixed> $fin      The finalize state (see mankai_portal_sel_extras_paypal_unlock_recorded()).
 * @param float               $amount   Captured amount.
 * @param string              $currency Captured currency (upper case).
 * @param string              $txn_id   PayPal capture id.
 * @return array{payment_id?:int,rounded?:float,session_id?:int,error?:string} The new row, or the error to answer with.
 */
function mankai_portal_sel_extras_paypal_record_payment( array $fin, $amount, $currency, $txn_id ) {
	$gallery_id = $fin['gallery_id'];
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	$rounded    = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( $amount, 2 );
	$title      = mankai_portal_sel_extras_record_title( $gallery_id, (string) ( $fin['ctx']['upsell_mode'] ?? '' ) );

	$meta = mankai_portal_sel_extras_paypal_payment_meta( $fin, $txn_id, $currency, $rounded, $session_id );

	$payment_id = wp_insert_post(
		array(
			'post_type'   => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
			'post_title'  => $title,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $payment_id ) || ! $payment_id ) {
		mankai_portal_sel_extras_paypal_enqueue_persist_failure(
			$txn_id,
			$rounded,
			$currency,
			array(
				'post_title' => $title,
				'meta'       => $meta,
			),
			'Selection-extras PayPal capture succeeded but payment insert failed; order=' . $fin['order_id'] . ' gallery=' . $gallery_id
		);
		// Do NOT unlock — charge is queued for reconciliation without fulfillment.
		return array( 'error' => 'persist_failed' );
	}

	foreach ( $meta as $mk => $mv ) {
		update_post_meta( (int) $payment_id, mankai_portal_meta_key( $mk ), $mv );
	}
	return array(
		'payment_id' => (int) $payment_id,
		'rounded'    => $rounded,
		'session_id' => $session_id,
	);
}

/**
 * Unlocks the picks once the payment row exists and clears everything that waited for it.
 *
 * @param array<string,mixed> $fin      The finalize state (see mankai_portal_sel_extras_paypal_unlock_recorded()).
 * @param array<string,mixed> $recorded From mankai_portal_sel_extras_paypal_record_payment(): payment_id, rounded and session_id.
 * @param string              $currency Captured currency (upper case).
 * @return array<string,mixed> The finalizer's success answer.
 */
function mankai_portal_sel_extras_paypal_finish( array $fin, array $recorded, $currency ) {
	$gallery_id   = $fin['gallery_id'];
	$user_id      = $fin['user_id'];
	$extras_count = $fin['extras_count'];
	$ctx          = $fin['ctx'];
	$rounded      = $recorded['rounded'];
	$payment_id   = $recorded['payment_id'];

	// Unlock ONLY after durable payment row exists.
	mankai_portal_sel_extras_unlock_after_payment( $gallery_id, $user_id, $extras_count, (string) ( $ctx['upsell_mode'] ?? '' ), $ctx['picks'] ?? null );
	update_post_meta( $gallery_id, '_mankai_sel_extras_paid_amount', $rounded );
	update_post_meta( $gallery_id, '_mankai_sel_extras_paid_currency', $currency );
	update_post_meta( $gallery_id, '_mankai_sel_extras_paid_count', $extras_count );

	set_transient( $fin['dedup_key'], 1, HOUR_IN_SECONDS );
	delete_transient( $fin['transient_key'] );
	if ( function_exists( 'mankai_pi_paypal_order_ctx_delete' ) ) {
		mankai_pi_paypal_order_ctx_delete( $fin['order_id'] );
	}

	do_action( 'mankai_portal_payment_recorded', (int) $payment_id, $recorded['session_id'], $user_id );

	return array(
		'success'           => true,
		'already_processed' => false,
		'payment_id'        => (int) $payment_id,
		'amount'            => $rounded,
		'currency'          => $currency,
		'extras_count'      => $extras_count,
	);
}

/**
 * Captures and records the payment for an order this request has claimed.
 *
 * @param string $order_id   PayPal order id.
 * @param int    $gallery_id Gallery id.
 * @param int    $user_id    Current user.
 * @return array<string,mixed> The finalizer's answer.
 */
function mankai_portal_sel_extras_paypal_finalize_claimed( $order_id, $gallery_id, $user_id ) {
	// Re-check under claim before any gateway/business mutation.
	$committed = mankai_portal_sel_extras_paypal_find_committed( $order_id, $gallery_id, $user_id );
	if ( is_array( $committed ) ) {
		return $committed;
	}

	$order = mankai_portal_sel_extras_paypal_order_context( $order_id, $gallery_id, $user_id );
	if ( isset( $order['error'] ) ) {
		return $order;
	}
	$ctx           = $order['ctx'];
	$data          = $order['data'];
	$transient_key = $order['transient_key'];

	$extras_count = absint( $ctx['extras_count'] ?? ( is_array( $data ) ? ( $data['extras_count'] ?? 0 ) : 0 ) );
	$dedup_key    = '_mankai_sel_pp_capture_' . md5( $order_id );

	$capture = mankai_portal_sel_extras_paypal_verified_capture( $order_id, $ctx );

	if ( is_wp_error( $capture ) ) {
		return array( 'error' => $capture->get_error_code() );
	}

	$amount   = (float) ( $capture['amount'] ?? 0 );
	$currency = strtoupper( (string) ( $capture['currency'] ?? '' ) );
	$txn_id   = sanitize_text_field( (string) ( $capture['txn_id'] ?? '' ) );
	if ( $amount <= 0 || '' === $currency || '' === $txn_id ) {
		return array( 'error' => 'bad_capture' );
	}

	$fin = array(
		'order_id'      => $order_id,
		'gallery_id'    => $gallery_id,
		'user_id'       => $user_id,
		'ctx'           => $ctx,
		'extras_count'  => $extras_count,
		'dedup_key'     => $dedup_key,
		'transient_key' => $transient_key,
	);

	if ( function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' )
		&& mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id ) ) {
		return mankai_portal_sel_extras_paypal_unlock_recorded( $fin, $amount, $currency );
	}

	$recorded = mankai_portal_sel_extras_paypal_record_payment( $fin, $amount, $currency, $txn_id );
	if ( isset( $recorded['error'] ) ) {
		return $recorded;
	}

	return mankai_portal_sel_extras_paypal_finish( $fin, $recorded, $currency );
}
