<?php
/**
 * Admin-only PayPal refunds (captures). Uses mankai_portal_paypal_get_oauth_context() from bill-pay.php.
 *
 * Meta keys (payment post):
 * - MANKAI_PORTAL_PAYPAL_REFUNDS_LOG_META: rows (amount, date, paypal_refund_id, user_id, request_id).
 * - MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META: cumulative refunded amount (ledger).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/paypal-refunds-process.php';

/**
 * Returns a tag-stripped admin message for a refund error.
 *
 * @param mixed $err Error object or message text.
 * @return string    Safe message with paths and extra whitespace removed.
 */
function mankai_portal_paypal_refunds_safe_admin_message( $err ) {
	if ( function_exists( 'mankai_portal_stripe_refunds_safe_admin_message' ) ) {
		return mankai_portal_stripe_refunds_safe_admin_message( $err );
	}
	$msg = is_wp_error( $err ) ? $err->get_error_message() : (string) $err;
	$msg = wp_strip_all_tags( $msg );
	$msg = preg_replace( '#(?:/|[\\\\])[a-zA-Z]:?[\\\\/][^\s]+#', '', $msg );
	$msg = preg_replace( '#\s+#', ' ', $msg );
	$msg = trim( $msg );
	return '' !== $msg ? $msg : __( 'Refund could not be processed.', 'mankai-crm' );
}

/**
 * Returns the post meta keys for the refund log and the refund total.
 *
 * @return array{log:string,total:string}
 */
function mankai_portal_paypal_refunds_meta_keys() {
	return array(
		'log'   => defined( 'MANKAI_PORTAL_PAYPAL_REFUNDS_LOG_META' ) ? MANKAI_PORTAL_PAYPAL_REFUNDS_LOG_META : 'mankai_paypal_refunds',
		'total' => defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total',
	);
}

/**
 * The currency this payment was actually captured in - the ONE place refund code
 * reads it, with no fallback. Mirrors mankai_portal_stripe_refunds_get_payment_currency().
 *
 * Multi-currency audit phase 2. PayPal will only refund a capture in the
 * currency of that capture, so substituting mankai_portal_get_default_currency()
 * here (the live site setting, changeable long after the capture) sent
 * `currency_code` PayPal rejects, and the admin got a bare gateway error with
 * nothing to act on. The same guess also scaled the refundable cap.
 *
 * {@see mankai_portal_currency_backfill_post()} has already pinned a currency onto
 * every money-bearing legacy row, so '' means a real gap, not routine data.
 *
 * @param int $payment_id Payment post ID.
 * @return string Uppercase ISO code, or '' when the payment has no recorded currency.
 */
function mankai_portal_paypal_refunds_get_payment_currency( $payment_id ) {
	$meta_key = defined( 'MANKAI_PORTAL_CURRENCY_META_KEY' ) ? MANKAI_PORTAL_CURRENCY_META_KEY : 'mankai_currency';
	return strtoupper( sanitize_text_field( (string) get_post_meta( absint( $payment_id ), $meta_key, true ) ) );
}

/**
 * Returns the payment gross converted to minor units.
 *
 * @param int $payment_id Payment post ID.
 * @return int Charge amount in minor units (same gross basis as ledger / Stripe refunds).
 */
function mankai_portal_paypal_refunds_get_charge_cents( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! function_exists( 'mankai_portal_payment_get_ledger_gross_amount' ) ) {
		return 0;
	}
	$base = mankai_portal_payment_get_ledger_gross_amount( $payment_id );
	if ( $base <= 0 ) {
		return 0;
	}
	$currency = mankai_portal_paypal_refunds_get_payment_currency( $payment_id );
	if ( '' === $currency ) {
		// Fail closed: with no recorded currency there is no known decimal scale,
		// so there is no honest refundable cap. Zero hides the refund form and
		// mankai_portal_paypal_refunds_process() turns the same gap into a specific
		// admin-facing error.
		return 0;
	}
	$mult = pow( 10, mankai_portal_paypal_refunds_minor_decimals( $currency ) );
	return (int) max( 1, (int) round( (float) $base * $mult ) );
}

/**
 * Returns the recorded refund total converted to minor units.
 *
 * @param int $payment_id Payment post ID.
 * @return int
 */
function mankai_portal_paypal_refunds_get_recorded_refunded_cents( $payment_id ) {
	$keys = mankai_portal_paypal_refunds_meta_keys();
	$tot  = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_id, $keys['total'], true ) ) : 0.0;
	if ( $tot <= 0 ) {
		return 0;
	}
	$currency = mankai_portal_paypal_refunds_get_payment_currency( $payment_id );
	if ( '' === $currency ) {
		// Same fail-closed rule as the charge side, so the two halves of the cap
		// can never be scaled by two different currencies.
		return 0;
	}
	$mult = pow( 10, mankai_portal_paypal_refunds_minor_decimals( $currency ) );
	return (int) max( 0, (int) round( (float) $tot * $mult ) );
}

/**
 * Returns the remaining refundable amount in minor units.
 *
 * @param int $payment_id Payment post ID.
 * @return int
 */
function mankai_portal_paypal_refunds_get_refundable_cents( $payment_id ) {
	$charge   = mankai_portal_paypal_refunds_get_charge_cents( $payment_id );
	$refunded = mankai_portal_paypal_refunds_get_recorded_refunded_cents( $payment_id );
	return max( 0, $charge - $refunded );
}

/**
 * If payment was captured with mankai_paypal_api_mode stored, it must match current PayPal mode option.
 *
 * @param int $payment_id Payment post ID.
 * @return true|WP_Error
 */
function mankai_portal_paypal_refunds_verify_stored_mode( $payment_id ) {
	$meta_key = defined( 'MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META' ) ? MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META : 'mankai_paypal_api_mode';
	$stored   = sanitize_key( (string) get_post_meta( $payment_id, $meta_key, true ) );
	if ( '' === $stored ) {
		return true;
	}
	$current = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
	$current = in_array( $current, array( 'live', 'sandbox' ), true ) ? $current : 'sandbox';
	if ( $stored !== $current ) {
		return new WP_Error(
			'cp_paypal_mode_mismatch',
			__( 'This payment was captured in a different PayPal environment than your current settings. Switch PayPal mode (sandbox/live) to match before refunding.', 'mankai-crm' )
		);
	}
	return true;
}

/**
 * Returns the stored PayPal refund rows for a payment.
 *
 * @param int $payment_id Payment post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_paypal_refunds_get_log( $payment_id ) {
	$keys = mankai_portal_paypal_refunds_meta_keys();
	$raw  = get_post_meta( $payment_id, $keys['log'], true );
	if ( empty( $raw ) || ! is_array( $raw ) ) {
		return array();
	}
	return $raw;
}

/**
 * Checks whether a PayPal refund id is already in the payment's refund log.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $refund_id  PayPal refund id.
 * @return bool
 */
function mankai_portal_paypal_refunds_log_has_refund_id( $payment_id, $refund_id ) {
	$refund_id = sanitize_text_field( (string) $refund_id );
	if ( '' === $refund_id ) {
		return false;
	}
	foreach ( mankai_portal_paypal_refunds_get_log( $payment_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['paypal_refund_id'] ) && (string) $row['paypal_refund_id'] === $refund_id ) {
			return true;
		}
	}
	return false;
}

/**
 * Persist a PayPal refund to local meta (admin flow or PayPal Dashboard via webhook).
 * Idempotent by PayPal refund id. Holds the same lock as the webhook writer.
 *
 * @param int    $payment_id       Payment post ID.
 * @param float  $amount           Refund amount in major units.
 * @param string $paypal_refund_id PayPal refund id.
 * @param int    $actor_user_id    WordPress user id (0 for webhook).
 * @param string $request_id       PayPal-Request-Id or webhook:id.
 * @param string $currency         ISO code the amount is denominated in.
 * @return true|WP_Error True if a new row was recorded. Codes: duplicate, busy, invalid.
 */
function mankai_portal_paypal_refunds_record_local( $payment_id, $amount, $paypal_refund_id, $actor_user_id = 0, $request_id = '', $currency = '' ) {
	$payment_id       = absint( $payment_id );
	$paypal_refund_id = sanitize_text_field( (string) $paypal_refund_id );
	$request_id       = sanitize_text_field( (string) $request_id );
	$currency         = strtoupper( sanitize_text_field( (string) $currency ) );
	if ( '' === $currency ) {
		$currency = mankai_portal_paypal_refunds_get_payment_currency( $payment_id );
	}

	$amount_float = function_exists( 'mankai_portal_round_money_for_currency' )
		? mankai_portal_round_money_for_currency( $amount, $currency )
		: ( function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( (float) $amount, 2 ) );

	if ( ! $payment_id || $amount_float <= 0 || '' === $paypal_refund_id || '' === $currency ) {
		return new WP_Error( 'invalid', __( 'Refund could not be recorded.', 'mankai-crm' ) );
	}

	$refund_lock      = 'paypal_refund:' . (int) $payment_id;
	$refund_lock_held = function_exists( 'mankai_portal_lock_acquire' )
		&& mankai_portal_lock_acquire( $refund_lock, 30 );
	if ( ! $refund_lock_held ) {
		return new WP_Error( 'busy', __( 'Another refund is being recorded for this payment.', 'mankai-crm' ) );
	}

	if ( mankai_portal_paypal_refunds_log_has_refund_id( $payment_id, $paypal_refund_id ) ) {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $refund_lock );
		}
		return new WP_Error( 'duplicate', __( 'Refund already recorded.', 'mankai-crm' ) );
	}

	$keys  = mankai_portal_paypal_refunds_meta_keys();
	$log   = mankai_portal_paypal_refunds_get_log( $payment_id );
	$log[] = array(
		'amount'           => $amount_float,
		'date'             => current_time( 'mysql' ),
		'paypal_refund_id' => $paypal_refund_id,
		'user_id'          => absint( $actor_user_id ),
		'request_id'       => $request_id,
	);
	update_post_meta( $payment_id, $keys['log'], $log );

	$prev_total = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_id, $keys['total'], true ) ) : 0.0;
	$new_total  = function_exists( 'mankai_portal_round_money_for_currency' )
		? mankai_portal_round_money_for_currency( $prev_total + $amount_float, $currency )
		: ( function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $prev_total + $amount_float ) : round( $prev_total + $amount_float, 2 ) );
	update_post_meta( $payment_id, $keys['total'], $new_total );

	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( $refund_lock );
	}

	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	if ( $entity_id && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}
	if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
		mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
	}
	do_action( 'mankai_portal_refund_recorded', $payment_id, $entity_id, $amount_float, 'paypal' );

	return true;
}

/**
 * Remaining refundable minor units from a PayPal capture payload.
 *
 * PayPal states the capture in major units, so the count is scaled to the refund path's minor
 * units ({@see mankai_portal_paypal_refunds_minor_decimals()}), the same scale as the local cap it is
 * compared with, not to the number of decimals PayPal writes the amount with.
 *
 * @param array<string,mixed> $cap Capture JSON.
 * @return int|WP_Error
 */
function mankai_portal_paypal_refunds_remaining_cents_from_capture( $cap ) {
	if ( ! is_array( $cap ) ) {
		return new WP_Error( 'cp_paypal_live', __( 'Could not read the remaining refundable amount from PayPal.', 'mankai-crm' ) );
	}
	$status = strtoupper( sanitize_key( (string) ( $cap['status'] ?? '' ) ) );
	if ( 'REFUNDED' === $status ) {
		return 0;
	}
	$currency = isset( $cap['amount']['currency_code'] ) ? strtoupper( sanitize_text_field( (string) $cap['amount']['currency_code'] ) ) : '';
	$gross    = isset( $cap['amount']['value'] ) ? (float) $cap['amount']['value'] : 0.0;
	$refunded = 0.0;
	if ( isset( $cap['seller_payable_breakdown']['total_refunded_amount']['value'] ) ) {
		$refunded = (float) $cap['seller_payable_breakdown']['total_refunded_amount']['value'];
	}
	if ( $gross <= 0 ) {
		return new WP_Error( 'cp_paypal_live', __( 'Could not read the remaining refundable amount from PayPal.', 'mankai-crm' ) );
	}
	$remaining = max( 0.0, $gross - $refunded );
	return (int) max( 0, (int) round( $remaining * pow( 10, mankai_portal_paypal_refunds_minor_decimals( $currency ) ) ) );
}

/**
 * Requests a PayPal URL and returns the decoded JSON body.
 *
 * @param string $url   Full URL.
 * @param string $token Access token.
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_paypal_refunds_http_get_json( $url, $token ) {
	$res = wp_remote_get(
		$url,
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 ) {
		$msg = isset( $body['message'] ) ? (string) $body['message'] : __( 'PayPal API error.', 'mankai-crm' );
		return new WP_Error( 'paypal_api', $msg, $body );
	}
	return is_array( $body ) ? $body : array();
}

/**
 * Posts a JSON body to a PayPal URL and returns the decoded response.
 *
 * @param string              $url         Full URL.
 * @param string              $token       Access token.
 * @param array<string,mixed> $body        JSON body.
 * @param string              $request_id  PayPal-Request-Id (idempotency).
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_paypal_refunds_http_post_json( $url, $token, array $body, $request_id ) {
	$headers = array(
		'Authorization' => 'Bearer ' . $token,
		'Content-Type'  => 'application/json',
		'Accept'        => 'application/json',
	);
	if ( '' !== $request_id ) {
		$headers['PayPal-Request-Id'] = $request_id;
	}
	$res = wp_remote_post(
		$url,
		array(
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 ) {
		$msg = isset( $data['message'] ) ? (string) $data['message'] : __( 'PayPal refund failed.', 'mankai-crm' );
		return new WP_Error( 'paypal_refund_api', $msg, $data );
	}
	return is_array( $data ) ? $data : array();
}

/**
 * Collect capture ids from a Checkout order response.
 *
 * @param array<string,mixed> $order_body Order JSON.
 * @return string[]
 */
function mankai_portal_paypal_refunds_capture_ids_from_order_body( $order_body ) {
	$out = array();
	if ( ! is_array( $order_body ) ) {
		return $out;
	}
	$units = isset( $order_body['purchase_units'] ) && is_array( $order_body['purchase_units'] ) ? $order_body['purchase_units'] : array();
	foreach ( $units as $pu ) {
		if ( ! is_array( $pu ) ) {
			continue;
		}
		$caps = isset( $pu['payments']['captures'] ) && is_array( $pu['payments']['captures'] ) ? $pu['payments']['captures'] : array();
		foreach ( $caps as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$cid = isset( $c['id'] ) ? sanitize_text_field( (string) $c['id'] ) : '';
			if ( $cid ) {
				$out[] = $cid;
			}
		}
	}
	return $out;
}

/**
 * Resolve capture id and validate it belongs to the PayPal order on file (when both are present).
 *
 * @param int   $payment_id Payment post ID.
 * @param array $ctx        Result of mankai_portal_paypal_get_oauth_context().
 * @return string|WP_Error
 */
function mankai_portal_paypal_refunds_resolve_capture_id( $payment_id, array $ctx ) {
	$payment_id = absint( $payment_id );
	$base_url   = $ctx['base_url'];
	$token      = $ctx['access_token'];

	$order_id = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paypal_order_id', true ) );
	$cap_meta = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );

	if ( $order_id ) {
		$order_url = $base_url . '/v2/checkout/orders/' . rawurlencode( $order_id );
		$order     = mankai_portal_paypal_refunds_http_get_json( $order_url, $token );
		if ( is_wp_error( $order ) ) {
			return new WP_Error(
				'cp_paypal_order_lookup',
				__( 'Could not load PayPal order for this payment. Check PayPal mode (sandbox vs live) matches where the payment was taken.', 'mankai-crm' )
			);
		}
		$capture_ids = mankai_portal_paypal_refunds_capture_ids_from_order_body( $order );
		if ( empty( $capture_ids ) ) {
			return new WP_Error( 'cp_paypal_no_capture', __( 'No capture found on this PayPal order.', 'mankai-crm' ) );
		}
		if ( $cap_meta ) {
			if ( ! in_array( $cap_meta, $capture_ids, true ) ) {
				return new WP_Error(
					'cp_paypal_capture_mismatch',
					__( 'Stored gateway transaction id does not match this PayPal order (details don\'t match).', 'mankai-crm' )
				);
			}
			return $cap_meta;
		}
		return $capture_ids[0];
	}

	if ( $cap_meta ) {
		$cap_url = $base_url . '/v2/payments/captures/' . rawurlencode( $cap_meta );
		$cap_res = mankai_portal_paypal_refunds_http_get_json( $cap_url, $token );
		if ( is_wp_error( $cap_res ) ) {
			return new WP_Error(
				'cp_paypal_capture_lookup',
				__( 'Could not load PayPal capture. Confirm PayPal mode matches the environment used for this payment.', 'mankai-crm' )
			);
		}
		return $cap_meta;
	}

	return new WP_Error( 'cp_paypal_ids', __( 'This payment is missing PayPal order id and capture id.', 'mankai-crm' ) );
}

/**
 * Checks whether a completed PayPal payment can still be refunded.
 *
 * @param int $payment_id Payment post ID.
 * @return bool
 */
function mankai_portal_paypal_refunds_payment_eligible( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return false;
	}
	if ( MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $payment_id ) ) {
		return false;
	}
	if ( 'completed' !== sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) ) ) {
		return false;
	}
	if ( 'paypal' !== sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) ) ) {
		return false;
	}
	$gw = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_gateway_provider', true ) );
	if ( $gw && 'paypal' !== $gw ) {
		return false;
	}
	$order_id = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paypal_order_id', true ) );
	$cap      = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );
	if ( '' === $order_id && '' === $cap ) {
		return false;
	}
	$cid = function_exists( 'mankai_portal_get_setting' ) ? mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' ) : '';
	$sec = function_exists( 'mankai_portal_gateway_secret_get' ) ? mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_PAYPAL_SECRET ) : '';
	if ( '' === $cid || '' === $sec ) {
		return false;
	}
	return mankai_portal_paypal_refunds_get_refundable_cents( $payment_id ) > 0;
}

/**
 * Refunds a PayPal capture and records the refund on the payment.
 *
 * @param int    $payment_id   Payment post ID.
 * @param int    $amount_cents Refund amount in cents.
 * @param string $request_id   PayPal-Request-Id (idempotency).
 * @param int    $actor_user_id Actor.
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_paypal_refunds_process( $payment_id, $amount_cents, $request_id, $actor_user_id ) {
	$payment_id    = absint( $payment_id );
	$amount_cents  = absint( $amount_cents );
	$actor_user_id = absint( $actor_user_id );
	$request_id    = sanitize_text_field( (string) $request_id );

	// instanceof, not is_wp_error(): this code returned its errors without that call, and is_wp_error() fires a core action.
	$currency = mankai_portal_paypal_refunds_precheck( $payment_id, $amount_cents, $request_id, $actor_user_id );
	if ( $currency instanceof WP_Error ) {
		return $currency;
	}

	$mode_check = mankai_portal_paypal_refunds_verify_stored_mode( $payment_id );
	if ( is_wp_error( $mode_check ) ) {
		return $mode_check;
	}

	$lock_key = 'mankai_paypal_refund_lock_' . $payment_id;
	if ( get_transient( $lock_key ) ) {
		return new WP_Error( 'cp_paypal_locked', __( 'Another refund is in progress for this payment. Wait a moment and try again.', 'mankai-crm' ) );
	}
	set_transient( $lock_key, 1, 60 );

	return mankai_portal_paypal_refunds_send( $payment_id, $amount_cents, $request_id, $actor_user_id, $currency, $lock_key );
}

/**
 * Returns a unique PayPal request id for refund idempotency.
 *
 * @return string
 */
function mankai_portal_paypal_refunds_generate_request_id() {
	if ( function_exists( 'wp_generate_uuid4' ) ) {
		return 'cp_pp_ref_' . wp_generate_uuid4();
	}
	return 'cp_pp_ref_' . substr( bin2hex( random_bytes( 16 ) ), 0, 32 );
}

add_action( 'wp_ajax_mankai_portal_paypal_admin_refund', 'mankai_portal_paypal_ajax_admin_refund' );
/**
 * Handles the staff AJAX request that refunds a PayPal payment.
 *
 * @return void
 */
function mankai_portal_paypal_ajax_admin_refund() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error(
			array( 'message' => __( 'You do not have permission to issue refunds.', 'mankai-crm' ) ),
			403
		);
	}

	check_ajax_referer( 'mankai_portal_paypal_admin_refund', 'nonce' );

	$payment_id   = isset( $_POST['payment_id'] ) ? absint( $_POST['payment_id'] ) : 0;
	$amount_cents = isset( $_POST['amount_cents'] ) ? absint( $_POST['amount_cents'] ) : 0;
	$request_id   = isset( $_POST['request_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['request_id'] ) ) : '';

	$actor = get_current_user_id();
	$out   = mankai_portal_paypal_refunds_process( $payment_id, $amount_cents, $request_id, $actor );

	if ( is_wp_error( $out ) ) {
		wp_send_json_error(
			array( 'message' => mankai_portal_paypal_refunds_safe_admin_message( $out ) ),
			400
		);
	}

	wp_send_json_success(
		array(
			'message'          => __( 'Refund applied.', 'mankai-crm' ),
			'paypal_refund_id' => isset( $out['paypal_refund_id'] ) ? (string) $out['paypal_refund_id'] : '',
			'amount_cents'     => isset( $out['amount_cents'] ) ? (int) $out['amount_cents'] : 0,
		)
	);
}

add_action( 'rest_api_init', 'mankai_portal_paypal_refunds_register_rest_route' );
/**
 * Registers the staff REST route for PayPal refunds.
 *
 * @return void
 */
function mankai_portal_paypal_refunds_register_rest_route() {
	register_rest_route(
		'mankai-crm/v1',
		'/paypal-refund',
		array(
			'methods'             => 'POST',
			'permission_callback' => function () {
				return mankai_portal_user_can_manage_finance();
			},
			'callback'            => 'mankai_portal_paypal_refunds_rest_callback',
			'args'                => array(
				'payment_id'   => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'amount_cents' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'request_id'   => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Refunds a PayPal payment for a verified staff REST request.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_portal_paypal_refunds_rest_callback( WP_REST_Request $request ) {
	$nonce = $request->get_header( 'X-WP-Nonce' );
	if ( ! $nonce || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'wp_rest' ) ) {
		return new WP_Error(
			'cp_paypal_rest_nonce',
			__( 'Invalid or missing nonce.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}

	$payment_id   = absint( $request->get_param( 'payment_id' ) );
	$amount_cents = absint( $request->get_param( 'amount_cents' ) );
	$request_id   = sanitize_text_field( (string) $request->get_param( 'request_id' ) );
	$actor        = get_current_user_id();

	$out = mankai_portal_paypal_refunds_process( $payment_id, $amount_cents, $request_id, $actor );

	if ( is_wp_error( $out ) ) {
		return new WP_Error(
			$out->get_error_code(),
			mankai_portal_paypal_refunds_safe_admin_message( $out ),
			array( 'status' => 400 )
		);
	}

	return rest_ensure_response(
		array(
			'success'          => true,
			'paypal_refund_id' => isset( $out['paypal_refund_id'] ) ? (string) $out['paypal_refund_id'] : '',
			'amount_cents'     => isset( $out['amount_cents'] ) ? (int) $out['amount_cents'] : 0,
		)
	);
}
