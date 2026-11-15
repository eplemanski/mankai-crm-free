<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Shared payment-integrity primitives (rate limits, holds, reconciliation).
if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/features/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/features/payment-integrity/loader.php';
}
// The bill-pay payment row, written the same way by the browser return and the webhook.
require_once __DIR__ . '/stripe-billpay-record.php';
// The client's browser return from a bill-pay checkout: the checks before a payment is recorded.
require_once __DIR__ . '/stripe-billpay-return.php';
// The steps of starting a Stripe Checkout for a booking: price, slot hold, pending booking, session.
require_once __DIR__ . '/stripe-booking-checkout.php';
// A paid Stripe Checkout Session, fulfilled by kind (booking, gift card, prints, photos beyond the package, bill-pay).
require_once __DIR__ . '/stripe-checkout-fulfill.php';
// The steps of the webhook endpoint: rate limit, signature, then the event's own work.
require_once __DIR__ . '/stripe-webhook-events.php';
// The call to Stripe's REST API, and the checks on an address or id before it goes into one.
require_once __DIR__ . '/stripe-api.php';

/**
 * Converts a currency amount into Stripe minor units.
 *
 * @param float  $amount   Amount in currency units.
 * @param string $currency ISO currency code.
 * @return int Amount in minor units.
 */
function mankai_portal_stripe_amount_to_minor_units( $amount, $currency = 'usd' ) {
	$currency = strtolower( trim( $currency ) );
	$decimals = function_exists( 'mankai_portal_get_currency_decimals' ) ? mankai_portal_get_currency_decimals( strtoupper( $currency ) ) : 2;
	if ( 0 === $decimals ) {
		return (int) round( (float) $amount );
	}
	return (int) round( (float) $amount * pow( 10, $decimals ) );
}

/**
 * Converts Stripe minor units into a currency amount.
 *
 * @param int    $minor_units Amount in minor units.
 * @param string $currency    ISO currency code.
 * @return float Amount in currency units.
 */
function mankai_portal_stripe_minor_units_to_amount( $minor_units, $currency = 'usd' ) {
	$currency = strtolower( trim( $currency ) );
	$decimals = function_exists( 'mankai_portal_get_currency_decimals' ) ? mankai_portal_get_currency_decimals( strtoupper( $currency ) ) : 2;
	if ( 0 === $decimals ) {
		return (float) $minor_units;
	}
	return (float) $minor_units / pow( 10, $decimals );
}

/**
 * Checks whether the Stripe publishable key and secret key are both set.
 *
 * @return bool True when both keys are non-empty.
 */
function mankai_portal_stripe_is_configured() {
	$pk = get_option( MANKAI_PORTAL_OPT_STRIPE_PK, '' );
	$sk = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_SK );
	return ! empty( $pk ) && ! empty( $sk );
}

/**
 * Normalize Checkout Session `payment_intent` (string id or expanded object from API).
 *
 * @param mixed $payment_intent Raw `payment_intent` field.
 * @return string PaymentIntent id or empty.
 */
function mankai_portal_stripe_normalize_payment_intent_id( $payment_intent ) {
	if ( empty( $payment_intent ) ) {
		return '';
	}
	if ( is_array( $payment_intent ) ) {
		return sanitize_text_field( (string) ( $payment_intent['id'] ?? '' ) );
	}
	return sanitize_text_field( (string) $payment_intent );
}

/**
 * Stable id for Stripe capture locking: prefer PaymentIntent id (authoritative for charges), else Checkout Session id.
 *
 * @param string $pi_id        PaymentIntent id (pi_...) or empty.
 * @param string $session_id   Checkout Session id (cs_...) or empty.
 * @return string Non-empty when at least one id is present.
 */
function mankai_portal_stripe_capture_lock_id( $pi_id, $session_id ) {
	$pi = is_string( $pi_id ) ? trim( $pi_id ) : '';
	if ( '' !== $pi ) {
		return $pi;
	}
	$cs = is_string( $session_id ) ? trim( $session_id ) : '';
	return $cs;
}

/**
 * How long a Stripe capture lock may be held before another request may take it.
 *
 * Audit A7-22: there used to be no TTL and no takeover on the option path, so a
 * request that crashed between acquiring and releasing wedged that payment
 * permanently - nothing could ever capture it again.
 *
 * @return int Seconds.
 */
function mankai_portal_stripe_capture_lock_ttl() {
	return (int) apply_filters( 'mankai_portal_stripe_capture_lock_ttl', 60 );
}

/**
 * Short-lived lock so browser return and webhook cannot both insert the same payment.
 *
 * Audit A7-15: this used add_option() on the stated grounds that it is "atomic
 * on MySQL". WordPress 7.1's add_option() issues INSERT ... ON DUPLICATE KEY
 * UPDATE and only fails on a query error, so both racing requests were told
 * they held the lock - and a double capture is a double charge. Delegates to
 * the INSERT IGNORE primitive in src/shared/locks.php.
 *
 * @param string $lock_id From mankai_portal_stripe_capture_lock_id().
 * @return bool True if this request holds the lock.
 */
function mankai_portal_stripe_acquire_capture_lock( $lock_id ) {
	$lock_id = sanitize_text_field( (string) $lock_id );
	if ( '' === $lock_id ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_lock_acquire' ) ) {
		// Fail closed: without the primitive we cannot promise single capture.
		return false;
	}
	return mankai_portal_lock_acquire( 'stripe_capture:' . $lock_id, mankai_portal_stripe_capture_lock_ttl() );
}

/**
 * Releases a Stripe capture lock.
 *
 * @param string $lock_id Same id passed to acquire.
 * @return void
 */
function mankai_portal_stripe_release_capture_lock( $lock_id ) {
	$lock_id = sanitize_text_field( (string) $lock_id );
	if ( '' === $lock_id ) {
		return;
	}
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'stripe_capture:' . $lock_id );
	}
}

/**
 * TTL for Stripe Checkout pending payloads (must outlast webhook retries).
 *
 * @return int
 */
function mankai_portal_stripe_checkout_ttl() {
	if ( defined( 'MANKAI_PORTAL_STRIPE_CHECKOUT_TTL' ) ) {
		return (int) MANKAI_PORTAL_STRIPE_CHECKOUT_TTL;
	}
	return defined( 'DAY_IN_SECONDS' ) ? ( 3 * DAY_IN_SECONDS ) : 259200;
}

/**
 * Classify a Stripe Checkout Session from metadata (pure; no HTTP).
 *
 * @param array<string,mixed> $session Checkout Session object.
 * @return string booking|gift_card|print_order|selection_extras|unified_print_order|tip|bill_pay|unknown
 */
function mankai_portal_stripe_checkout_kind( $session ) {
	if ( ! is_array( $session ) ) {
		return 'unknown';
	}
	$meta = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
	$key  = static function ( $v ) {
		$v = strtolower( (string) $v );
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', $v );
	};
	if ( '' !== $key( $meta['booking_token'] ?? '' ) ) {
		return 'booking';
	}
	if ( '' !== $key( $meta['gift_token'] ?? '' ) || 'gift_card' === $key( $meta['purpose'] ?? '' ) ) {
		return 'gift_card';
	}
	$type = $key( $meta['type'] ?? '' );
	if ( in_array( $type, array( 'print_order', 'selection_extras', 'unified_print_order' ), true ) ) {
		return $type;
	}
	$project_id = absint( $meta['project_id'] ?? 0 );
	$user_id    = absint( $meta['user_id'] ?? 0 );
	if ( $project_id > 0 && $user_id > 0 ) {
		return 'tip' === $type ? 'tip' : 'bill_pay'; // A tip on its own (src/pro/tips/), recorded like a bill payment.
	}
	return 'unknown';
}

/**
 * Run a browser-return capture as a specific user without following redirects (webhooks).
 *
 * @param int      $user_id  WordPress user id.
 * @param array    $get      Query vars to merge into $_GET.
 * @param callable $callback Capture function.
 * @return void
 */
function mankai_portal_stripe_invoke_return_as_user( $user_id, array $get, $callback ) {
	$prev_user                                = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	$GLOBALS['mankai_stripe_webhook_fulfill'] = true;
	// The merged values come from a verified webhook, not from the request; the query is put back below.
	$prev_get = mankai_request_get_swap( $get );
	if ( $user_id > 0 && function_exists( 'wp_set_current_user' ) ) {
		wp_set_current_user( $user_id );
	}
	try {
		call_user_func( $callback );
	} finally {
		mankai_request_get_restore( $prev_get );
		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( $prev_user );
		}
		unset( $GLOBALS['mankai_stripe_webhook_fulfill'] );
	}
}

/**
 * Skip wp_safe_redirect/exit when fulfilling from a Stripe webhook.
 *
 * @param string $url Redirect target.
 * @return bool True when a browser redirect was issued.
 */
function mankai_portal_stripe_browser_redirect( $url ) {
	if ( ! empty( $GLOBALS['mankai_stripe_webhook_fulfill'] ) ) {
		return false;
	}
	$url = (string) $url;
	if ( '' === $url || ! function_exists( 'wp_safe_redirect' ) || headers_sent() ) {
		return false;
	}
	wp_safe_redirect( $url );
	exit;
}

/**
 * Dedup TTL for a fulfilled Stripe Checkout Session.
 *
 * @param string $kind Checkout kind.
 * @return int
 */
function mankai_portal_stripe_session_dedup_ttl( $kind ) {
	$default = defined( 'YEAR_IN_SECONDS' ) ? YEAR_IN_SECONDS : 31536000;
	if ( function_exists( 'apply_filters' ) ) {
		return (int) apply_filters( 'mankai_portal_stripe_checkout_dedup_ttl', $default, $kind );
	}
	return (int) $default;
}

/**
 * Record a bill-pay Checkout Session on the CRM ledger (webhook path).
 *
 * @param array<string,mixed> $session Checkout Session object.
 * @return true|WP_Error
 */
function mankai_portal_stripe_webhook_fulfill_bill_pay( $session ) {
	if ( ! is_array( $session ) ) {
		return new WP_Error( 'skipped', 'Invalid checkout session' );
	}
	$cs_id      = sanitize_text_field( (string) ( $session['id'] ?? '' ) );
	$project_id = absint( $session['metadata']['project_id'] ?? 0 );
	$user_id    = absint( $session['metadata']['user_id'] ?? 0 );
	if ( '' === $cs_id || ! $project_id || ! $user_id ) {
		return new WP_Error( 'skipped', 'Missing bill-pay metadata' );
	}

	$dedup_key = '_mankai_stripe_session_' . $cs_id;
	$dedup_ttl = mankai_portal_stripe_session_dedup_ttl( 'bill_pay' );
	if ( get_transient( $dedup_key ) ) {
		return true;
	}

	if ( function_exists( 'mankai_portal_stripe_billpay_verify_checkout_currency' )
		&& ! mankai_portal_stripe_billpay_verify_checkout_currency( $session, $project_id ) ) {
		mankai_log(
			sprintf(
				'Mankai CRM: Stripe webhook bill-pay currency mismatch. checkout_session_id=%s project=%d',
				$cs_id,
				$project_id
			)
		);
		return new WP_Error( 'skipped', 'Currency mismatch' );
	}

	$currency = isset( $session['currency'] ) ? strtoupper( (string) $session['currency'] ) : mankai_portal_get_default_currency();
	$amount   = isset( $session['amount_total'] ) ? mankai_portal_stripe_minor_units_to_amount( (int) $session['amount_total'], $currency ) : 0;
	$pi_id    = mankai_portal_stripe_normalize_payment_intent_id( $session['payment_intent'] ?? null );

	if ( $amount <= 0 ) {
		return new WP_Error( 'skipped', 'Invalid amount' );
	}

	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
		set_transient( $dedup_key, 1, $dedup_ttl );
		return true;
	}

	$lock_id = mankai_portal_stripe_capture_lock_id( $pi_id, $cs_id );
	$locked  = false;
	if ( '' !== $lock_id ) {
		$locked = mankai_portal_stripe_acquire_capture_lock( $lock_id );
		if ( ! $locked ) {
			usleep( 200000 );
			if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
				set_transient( $dedup_key, 1, $dedup_ttl );
				return true;
			}
			$locked = mankai_portal_stripe_acquire_capture_lock( $lock_id );
		}
	}

	if ( ! $locked || '' === $lock_id ) {
		return new WP_Error( 'retry', 'Could not acquire capture lock' );
	}

	try {
		if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
			set_transient( $dedup_key, 1, $dedup_ttl );
			return true;
		}

		$recorded = mankai_portal_stripe_record_billpay(
			$session,
			'webhook',
			array(
				'project_id' => $project_id,
				'user_id'    => $user_id,
				'currency'   => $currency,
				'amount'     => $amount,
				'pi_id'      => $pi_id,
				'dedup_key'  => $dedup_key,
			)
		);
		return is_wp_error( $recorded ) ? new WP_Error( 'retry', 'Could not insert payment' ) : true;
	} finally {
		mankai_portal_stripe_release_capture_lock( $lock_id );
	}
}

/**
 * Fulfill a paid Stripe Checkout Session by kind (booking, gift card, prints, bill-pay).
 *
 * @param array<string,mixed> $session Checkout Session object.
 * @return true|WP_Error
 */
function mankai_portal_stripe_handle_paid_checkout_session( $session ) {
	if ( ! is_array( $session ) ) {
		return new WP_Error( 'skipped', 'Invalid checkout session' );
	}

	$pstatus = (string) ( $session['payment_status'] ?? '' );
	if ( 'paid' !== $pstatus ) {
		return new WP_Error( 'unpaid', 'Checkout is not paid yet' );
	}

	$cs_id = sanitize_text_field( (string) ( $session['id'] ?? '' ) );
	$kind  = mankai_portal_stripe_checkout_kind( $session );
	$meta  = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();

	switch ( $kind ) {
		case 'booking':
			return mankai_portal_stripe_fulfill_booking_session( $session, $meta, $cs_id );

		case 'gift_card':
			return mankai_portal_stripe_fulfill_gift_card_session( $session, $meta, $cs_id );

		case 'print_order':
			return mankai_portal_stripe_fulfill_print_order_session( $meta, $cs_id );

		case 'selection_extras':
			return mankai_portal_stripe_fulfill_selection_extras_session( $meta, $cs_id );

		case 'unified_print_order':
			return mankai_portal_stripe_fulfill_unified_print_session( $meta, $cs_id );
		case 'tip':
		case 'bill_pay':
			return mankai_portal_stripe_webhook_fulfill_bill_pay( $session );

		default:
			return mankai_portal_stripe_skip_unknown_session( $cs_id );
	}
}

/**
 * Returns the active payment gateway option.
 *
 * @return string Stored gateway value, paypal when the option is absent.
 */
function mankai_portal_get_active_gateway() {
	return get_option( MANKAI_PORTAL_OPT_PAYMENT_GATEWAY, 'paypal' );
}

/**
 * Checks whether the active payment gateway has its credentials.
 *
 * @return bool True when the active gateway's credentials are stored.
 */
function mankai_portal_gateway_is_ready() {
	$gw = mankai_portal_get_active_gateway();
	if ( 'stripe' === $gw ) {
		return mankai_portal_stripe_is_configured();
	}
	$pp_id = get_option( defined( 'MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID' ) ? MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID : 'mankai_portal_paypal_client_id', '' );
	return ! empty( $pp_id );
}

add_action( 'wp_ajax_mankai_portal_stripe_create_checkout', 'mankai_portal_stripe_create_checkout' );
/**
 * Creates a Stripe Checkout Session for a bill payment and sends the session URL as JSON.
 *
 * @return void
 */
function mankai_portal_stripe_create_checkout() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( 'Not logged in.' );
	}
	if ( ! isset( $_POST['_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ), 'mankai_portal_billing' ) ) {
		wp_send_json_error( 'Security check failed.' );
	}

	$user_id    = get_current_user_id();
	$project_id = isset( $_POST['project_id'] ) ? absint( wp_unslash( $_POST['project_id'] ) ) : 0;
	$amount     = isset( $_POST['amount'] ) ? mankai_portal_to_float( sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : 0;

	if ( ! $project_id ) {
		wp_send_json_error( 'Invalid project.' );
	}

	if ( ! function_exists( 'mankai_portal_user_can_pay_toward_entity' ) || ! mankai_portal_user_can_pay_toward_entity( $user_id, $project_id ) || ! mankai_portal_invoice_is_client_visible( $project_id ) ) {
		wp_send_json_error( 'Access denied.' );
	}

	$min_due   = mankai_portal_calc_min_due( $project_id );
	$remaining = mankai_portal_calc_remaining( $project_id );

	if ( $amount < ( $min_due - MANKAI_PORTAL_TOLERANCE ) ) {
		wp_send_json_error( 'Payment must be at least ' . mankai_portal_format_money( $min_due, mankai_portal_get_currency( $project_id ) ) . '.' );
	}
	if ( $amount > ( $remaining + MANKAI_PORTAL_TOLERANCE ) ) {
		wp_send_json_error( 'Payment cannot exceed remaining balance.' );
	}

	if ( ! mankai_portal_stripe_is_configured() ) {
		wp_send_json_error( 'Stripe is not configured.' );
	}

	$currency     = function_exists( 'mankai_portal_gateway_stripe_currency_lower' )
		? mankai_portal_gateway_stripe_currency_lower( mankai_portal_get_currency( $project_id ) )
		: strtolower( mankai_portal_get_currency( $project_id ) );
	$amount_cents = mankai_portal_stripe_amount_to_minor_units( $amount, $currency );

	$billing_url = mankai_portal_get_portal_route_url( 'billing' );
	$success_url = add_query_arg(
		array(
			'cp_stripe_success' => '1',
			'cp_stripe_project' => $project_id,
			'cp_stripe_session' => '{CHECKOUT_SESSION_ID}',
		),
		$billing_url
	);
	$success_url = str_replace( '%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $success_url );
	$cancel_url  = add_query_arg(
		array(
			'cp_pp_cancelled' => '1',
			'cp_bill_project' => $project_id,
		),
		$billing_url
	);

	$user  = get_userdata( $user_id );
	$title = get_the_title( $project_id );

	$session_data = array(
		'mode'                                          => 'payment',
		'success_url'                                   => $success_url,
		'cancel_url'                                    => $cancel_url,
		'client_reference_id'                           => 'project_' . $project_id . '_user_' . $user_id,
		'line_items[0][price_data][currency]'           => $currency ? $currency : 'usd',
		'line_items[0][price_data][product_data][name]' => 'Payment for ' . $title,
		'line_items[0][price_data][unit_amount]'        => $amount_cents,
		'line_items[0][quantity]'                       => 1,
		'metadata[project_id]'                          => $project_id,
		'metadata[user_id]'                             => $user_id,
		'metadata[amount]'                              => number_format( $amount, 2, '.', '' ),
	);

	if ( $user && $user->user_email ) {
		$session_data['customer_email'] = $user->user_email;
	}
	// Checkout parameters, last stop before Stripe: a tip line (src/pro/tips/), autopay's card set-up. Args: entity, client, amount.
	$session_data = (array) apply_filters( 'mankai_portal_stripe_billpay_session_data', $session_data, $project_id, $user_id, $amount );

	$result = mankai_portal_stripe_api_request( 'checkout/sessions', $session_data );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}

	if ( empty( $result['url'] ) ) {
		wp_send_json_error( 'Could not create Stripe checkout session.' );
	}

	wp_send_json_success(
		array(
			'checkout_url' => $result['url'],
			'session_id'   => $result['id'],
		)
	);
}

/**
 * Bill-pay browser return: Stripe Checkout Session must bind URL project + current user to the session.
 * When both metadata fields are present, they must match (mandatory equality). If either metadata id is missing,
 * binding may still pass via client_reference_id (project_{id}_user_{id}) set at checkout creation - not URL-only.
 *
 * @param array<string,mixed> $checkout   checkout.sessions.retrieve payload.
 * @param int                 $project_id Expected project from cp_stripe_project.
 * @param int                 $user_id    Current user ID.
 * @return bool
 */
function mankai_portal_stripe_verify_billpay_checkout_binding( $checkout, $project_id, $user_id ) {
	$project_id = absint( $project_id );
	$user_id    = absint( $user_id );
	if ( ! $project_id || ! $user_id || ! is_array( $checkout ) ) {
		return false;
	}

	$meta_project = absint( $checkout['metadata']['project_id'] ?? 0 );
	$meta_user    = absint( $checkout['metadata']['user_id'] ?? 0 );

	if ( $meta_project > 0 && $meta_user > 0 ) {
		return $meta_project === $project_id && $meta_user === $user_id;
	}

	$cref = isset( $checkout['client_reference_id'] ) ? (string) $checkout['client_reference_id'] : '';
	if ( '' !== $cref && preg_match( '/^project_(\d+)_user_(\d+)$/', $cref, $m ) ) {
		return absint( $m[1] ) === $project_id && absint( $m[2] ) === $user_id;
	}

	return false;
}

/**
 * Server-derived expected ISO currency for a Stripe bill-pay Checkout Session.
 *
 * Uses the same gateway normalization as Checkout creation (Stripe lower → UPPER).
 *
 * @param int $project_id Project / invoice / session entity id.
 * @return string Upper-case ISO code, or empty when unavailable.
 */
function mankai_portal_stripe_billpay_expected_currency( $project_id ) {
	$project_id = absint( $project_id );
	$currency   = function_exists( 'mankai_portal_get_currency' )
		? (string) mankai_portal_get_currency( $project_id )
		: '';
	if ( '' === $currency && function_exists( 'mankai_portal_get_default_currency' ) ) {
		$currency = (string) mankai_portal_get_default_currency();
	}
	if ( function_exists( 'mankai_portal_gateway_stripe_currency_lower' ) ) {
		return strtoupper( mankai_portal_gateway_stripe_currency_lower( $currency ) );
	}
	return strtoupper( sanitize_text_field( $currency ) );
}

/**
 * Whether a completed Checkout Session currency matches the entity currency (LB-004).
 *
 * Fail closed: missing session currency or missing expected currency never matches.
 *
 * @param array $checkout   Stripe Checkout Session body.
 * @param int   $project_id Entity id.
 * @return bool
 */
function mankai_portal_stripe_billpay_verify_checkout_currency( $checkout, $project_id ) {
	if ( ! is_array( $checkout ) ) {
		return false;
	}
	$expected = mankai_portal_stripe_billpay_expected_currency( $project_id );
	$got      = isset( $checkout['currency'] )
		? strtoupper( sanitize_text_field( (string) $checkout['currency'] ) )
		: '';
	return '' !== $expected && '' !== $got && $got === $expected;
}

/**
 * Records a bill payment when the browser returns from Stripe Checkout.
 *
 * @return array|null Success or error details, or null when this is not a Stripe return.
 */
function mankai_portal_maybe_capture_stripe_return() {
	// Stripe return for a signed-in payer: the Checkout Session is fetched from Stripe and must be paid and bound to this user and project before anything is recorded.
	if ( empty( mankai_request_get_text( 'cp_stripe_success' ) ) || empty( mankai_request_get_text( 'cp_stripe_session' ) ) || empty( mankai_request_get_text( 'cp_stripe_project' ) ) ) {
		return null;
	}
	if ( ! is_user_logged_in() ) {
		return array( 'error' => 'Not logged in.' );
	}

	$user_id    = get_current_user_id();
	$project_id = mankai_request_get_int( 'cp_stripe_project' );
	$session_id = mankai_portal_stripe_checkout_session_id( mankai_request_get_text( 'cp_stripe_session' ) );

	if ( ! $project_id || ! $session_id ) {
		return array( 'error' => 'Missing payment data.' );
	}

	$dedup_key = '_mankai_stripe_session_' . $session_id;
	if ( get_transient( $dedup_key ) ) {
		return array(
			'success'    => true,
			'message'    => 'Payment already on file.',
			'project_id' => $project_id,
		);
	}

	if ( ! function_exists( 'mankai_portal_user_can_pay_toward_entity' ) || ! mankai_portal_user_can_pay_toward_entity( $user_id, $project_id ) ) {
		return array( 'error' => 'Access denied.' );
	}

	$checkout = mankai_portal_stripe_api_request( 'checkout/sessions/' . $session_id, array(), 'GET' );

	if ( is_wp_error( $checkout ) ) {
		return array( 'error' => 'Could not verify payment: ' . $checkout->get_error_message() );
	}

	if ( 'complete' !== ( $checkout['status'] ?? '' ) || 'paid' !== ( $checkout['payment_status'] ?? '' ) ) {
		return array( 'error' => 'Payment was not completed. Status: ' . ( $checkout['status'] ?? 'unknown' ) );
	}

	if ( ! mankai_portal_stripe_verify_billpay_checkout_binding( $checkout, $project_id, $user_id ) ) {
		return mankai_portal_stripe_billpay_return_binding_error( $checkout, $session_id, $project_id, $user_id );
	}

	$verified = mankai_portal_stripe_billpay_return_currency( $checkout, $session_id, $project_id );
	if ( isset( $verified['error'] ) ) {
		return $verified;
	}

	$currency     = $verified['currency'];
	$amount_total = isset( $checkout['amount_total'] ) ? mankai_portal_stripe_minor_units_to_amount( (int) $checkout['amount_total'], $currency ) : 0;
	$pi_id        = mankai_portal_stripe_normalize_payment_intent_id( $checkout['payment_intent'] ?? null );

	if ( $amount_total <= 0 ) {
		return array( 'error' => 'Invalid payment amount.' );
	}

	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) ) {
		return mankai_portal_stripe_billpay_return_already_on_file( $dedup_key, $project_id );
	}

	$lock_id = mankai_portal_stripe_capture_lock_id( $pi_id, $session_id );
	if ( '' === $lock_id ) {
		return array( 'error' => 'Invalid payment data.' );
	}

	$taken = mankai_portal_stripe_billpay_return_take_lock( $lock_id, $pi_id, $dedup_key, $project_id );
	if ( true !== $taken ) {
		return $taken;
	}

	try {
		return mankai_portal_stripe_billpay_return_record(
			$checkout,
			array(
				'project_id' => $project_id,
				'user_id'    => $user_id,
				'currency'   => $currency,
				'amount'     => $amount_total,
				'pi_id'      => $pi_id,
				'dedup_key'  => $dedup_key,
			)
		);
	} finally {
		mankai_portal_stripe_release_capture_lock( $lock_id );
	}
}

add_action( 'init', 'mankai_portal_stripe_register_webhook_endpoint' );
/**
 * Registers the Stripe webhook rewrite rule.
 *
 * @return void
 */
function mankai_portal_stripe_register_webhook_endpoint() {
	add_rewrite_rule( '^mankai-stripe-webhook/?$', 'index.php?mankai_stripe_webhook=1', 'top' );

	if ( ! get_option( '_mankai_stripe_webhook_rule_flushed' ) ) {
		if ( defined( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED' ) ) {
			update_option( MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED, 1, false );
		}
		update_option( '_mankai_stripe_webhook_rule_flushed', 1, false );
	}
}

add_filter( 'query_vars', 'mankai_portal_stripe_query_vars' );
/**
 * Adds the Stripe webhook query variable.
 *
 * @param array $vars Public query variables.
 * @return array Query variables including the Stripe webhook flag.
 */
function mankai_portal_stripe_query_vars( $vars ) {
	$vars[] = 'mankai_stripe_webhook';
	return $vars;
}

add_action( 'template_redirect', 'mankai_portal_stripe_handle_webhook', 5 );
/**
 * Verifies a Stripe webhook and applies its checkout, refund, and dispute events.
 *
 * @return void
 */
function mankai_portal_stripe_handle_webhook() {
	if ( ! get_query_var( 'mankai_stripe_webhook' ) ) {
		return;
	}

	mankai_portal_stripe_webhook_rate_limit();

	$payload = file_get_contents( 'php://input' );
	$event   = mankai_portal_stripe_webhook_verified_event( $payload );

	mankai_portal_stripe_webhook_fulfill_paid_event( $event );
	mankai_portal_stripe_webhook_release_unpaid_event( $event );
	mankai_portal_stripe_webhook_sync_refund_event( $event );

	if ( in_array( (string) $event['type'], array( 'charge.dispute.created', 'charge.dispute.closed' ), true ) ) {
		mankai_portal_stripe_webhook_note_dispute( $event );
	}

	do_action( 'mankai_portal_stripe_webhook_event', $event ); // Every verified event, once the ones above are handled (autopay).
	status_header( 200 );
	echo wp_json_encode( array( 'received' => true ) );
	exit;
}

/**
 * Flag a Stripe dispute for operator review. Disputes are not refunds and must
 * not change ledger refund totals automatically.
 *
 * @param array<string,mixed> $event Stripe event.
 * @return void
 */
function mankai_portal_stripe_webhook_note_dispute( $event ) {
	$obj = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();
	$pi  = '';
	if ( function_exists( 'mankai_portal_stripe_normalize_payment_intent_id' ) ) {
		$pi = mankai_portal_stripe_normalize_payment_intent_id( $obj['payment_intent'] ?? '' );
	}
	$dispute_id = isset( $obj['id'] ) ? sanitize_text_field( (string) $obj['id'] ) : '';
	$amount     = isset( $obj['amount'] ) ? absint( $obj['amount'] ) : 0;
	$currency   = isset( $obj['currency'] ) ? strtoupper( sanitize_text_field( (string) $obj['currency'] ) ) : '';
	mankai_log(
		sprintf(
			'Mankai CRM: Stripe %s dispute=%s pi=%s amount=%d %s',
			sanitize_key( (string) ( $event['type'] ?? 'dispute' ) ),
			$dispute_id,
			$pi,
			$amount,
			$currency
		)
	);
	if ( function_exists( 'mankai_pi_recon_alert_admin' ) && '' !== $dispute_id ) {
		mankai_pi_recon_alert_admin(
			array(
				'id'       => $dispute_id,
				'type'     => 'dispute',
				'gateway'  => 'stripe',
				'txn_id'   => $pi ? $pi : $dispute_id,
				'amount'   => function_exists( 'mankai_portal_stripe_minor_units_to_amount' )
					? mankai_portal_stripe_minor_units_to_amount( $amount, strtolower( $currency ) )
					: ( $amount / 100 ),
				'currency' => $currency,
				'note'     => 'Stripe dispute — review in the Stripe Dashboard. CRM balances were not changed.',
			),
			__( 'A Stripe dispute needs review. This is not a refund; check the charge in Stripe.', 'mankai-crm' )
		);
	}
}

add_action( 'template_redirect', 'mankai_portal_stripe_booking_return_handler', 8 );
/**
 * Handles the browser return from a Stripe booking checkout.
 *
 * @return void
 */
function mankai_portal_stripe_booking_return_handler() {
	// Stripe booking return: the random checkout token and the paid Session are checked against the stored booking before it completes.
	if ( empty( mankai_request_get_text( 'cp_stripe_booking_success' ) ) || empty( mankai_request_get_text( 'cp_stripe_session' ) ) || empty( mankai_request_get_text( 'cp_stripe_token' ) ) ) {
		return;
	}

	$session_id = mankai_portal_stripe_checkout_session_id( mankai_request_get_text( 'cp_stripe_session' ) );
	$token      = mankai_request_get_text( 'cp_stripe_token' );

	$notice_key = 'mankai_stripe_booking_notice_' . $token;

	if ( mankai_pi_stripe_booking_completed_id( $token ) ) {
		delete_transient( $notice_key );
		return;
	}

	$result = mankai_portal_stripe_stash_and_complete_booking( $token, $session_id );
	if ( true === $result ) {
		delete_transient( $notice_key );
		return;
	}

	$stored = function_exists( 'mankai_pi_stripe_booking_row' ) ? mankai_pi_stripe_booking_row( $token ) : get_transient( 'mankai_stripe_booking_' . $token );
	$pay    = function_exists( 'mankai_pi_stripe_booking_paid_payload' ) ? mankai_pi_stripe_booking_paid_payload( $token ) : get_transient( 'mankai_stripe_booking_payment_' . $token );
	if ( ! $stored && ! $pay ) {
		set_transient(
			$notice_key,
			array(
				'type'    => 'error',
				'message' => __( 'Your checkout session expired. Please fill the form again and try payment.', 'mankai-crm' ),
			),
			10 * MINUTE_IN_SECONDS
		);
		return;
	}

	if ( is_wp_error( $result )
		&& in_array( $result->get_error_code(), array( 'cp_stripe_booking_unpaid', 'cp_stripe_booking_currency' ), true ) ) {
		set_transient(
			$notice_key,
			array(
				'type'    => 'error',
				'message' => __( 'We could not confirm your payment with Stripe. Your form data is still here-you can try Pay again. If you were charged, contact support.', 'mankai-crm' ),
			),
			10 * MINUTE_IN_SECONDS
		);
	}
}

/**
 * The booking currency pinned when the Stripe Checkout Session was created.
 *
 * This is what the client's screen showed and agreed to. It lives under its own
 * key so stashing the paid Session - which writes the gateway's returned
 * `currency` through the merging pending store - can never overwrite it, the
 * same way a PayPal order context keeps the currency capture compares against.
 *
 * Rows written before that key existed keep `currency` as their only record of
 * the attempt, so they degrade to the pre-existing comparison rather than
 * failing closed and refunding checkouts that were in flight over a deploy.
 *
 * @param array<string,mixed>|null $row Pending or paid booking row.
 * @return string Upper-case ISO code, or '' when unknown.
 */
function mankai_portal_stripe_booking_pinned_currency( $row ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$pinned = isset( $row['pinned_currency'] ) ? (string) $row['pinned_currency'] : '';
	if ( '' === trim( $pinned ) ) {
		$pinned = isset( $row['currency'] ) ? (string) $row['currency'] : '';
	}
	$pinned = strtoupper( trim( sanitize_text_field( $pinned ) ) );
	// Never normalize an empty code: mankai_portal_gateway_stripe_currency_lower()
	// answers 'usd' for one, which would invent an expectation nobody pinned.
	if ( '' === $pinned ) {
		return '';
	}
	return function_exists( 'mankai_portal_gateway_stripe_currency_lower' )
		? strtoupper( mankai_portal_gateway_stripe_currency_lower( $pinned ) )
		: $pinned;
}

/**
 * Whether two booking currency codes are the same ISO currency (LB-004 spirit).
 *
 * Fail closed: an unknown code on either side never matches, so no caller can
 * fall back to the current site default and agree with itself after staff
 * changed it mid-checkout.
 *
 * @param string $a First ISO code.
 * @param string $b Second ISO code.
 * @return bool
 */
function mankai_portal_stripe_booking_currency_matches( $a, $b ) {
	$a = strtoupper( trim( sanitize_text_field( (string) $a ) ) );
	$b = strtoupper( trim( sanitize_text_field( (string) $b ) ) );
	return '' !== $a && '' !== $b && $a === $b;
}

/**
 * Invariant I1 currency gate for a paid Stripe booking. Pure.
 *
 * All three views of the money must agree: what the client's screen pinned when
 * checkout was created, what Stripe reports it actually charged, and what the
 * form resolves to now. Comparing only the last two lets a Session that omits
 * its currency be read back as the new site default and silently agree with the
 * new expectation, which is the mismatch this gate exists to catch.
 *
 * @param string $pinned   Currency pinned at Checkout Session creation.
 * @param string $charged  Currency Stripe reported for the paid Session.
 * @param string $expected Expected currency resolved fresh at submit time.
 * @return bool
 */
function mankai_portal_stripe_booking_currency_agrees( $pinned, $charged, $expected ) {
	return mankai_portal_stripe_booking_currency_matches( $pinned, $expected )
		&& mankai_portal_stripe_booking_currency_matches( $charged, $expected );
}

/**
 * Build the paid-booking payload for a Checkout Session, or refuse. Pure.
 *
 * Keeps the whole currency decision in one testable place: fail closed when the
 * Session omits a currency, record what Stripe says it charged, and carry the
 * creation-time pinned code forward under its own key so the merging pending
 * store cannot lose it behind `currency`.
 *
 * @param array<string,mixed> $stored     Pending booking row written before the redirect.
 * @param array<string,mixed> $checkout   Paid Checkout Session body.
 * @param string              $session_id Checkout Session id (PaymentIntent fallback).
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_stripe_build_paid_booking_payload( array $stored, array $checkout, $session_id ) {
	$session_id = sanitize_text_field( (string) $session_id );
	if ( 'paid' !== (string) ( $checkout['payment_status'] ?? '' ) ) {
		return new WP_Error( 'cp_stripe_booking_unpaid', 'Checkout is not paid' );
	}

	// Fail closed (LB-004): never fall back to the site default when the Session
	// omits currency. The default may have changed since this client was sent to
	// Stripe, and reading it back here would make the charge agree with the new
	// expectation instead of with what the client's screen actually pinned.
	$currency = isset( $checkout['currency'] )
		? strtoupper( trim( sanitize_text_field( (string) $checkout['currency'] ) ) )
		: '';
	if ( '' === $currency ) {
		return new WP_Error( 'cp_stripe_booking_currency', 'Checkout Session reported no currency' );
	}

	$pi_id = mankai_portal_stripe_normalize_payment_intent_id( $checkout['payment_intent'] ?? null );
	if ( '' === $pi_id ) {
		$pi_id = $session_id;
	}

	return array(
		'status'          => 'paid',
		'payment_status'  => 'completed',
		'txn_id'          => $pi_id,
		'amount'          => isset( $checkout['amount_total'] )
			? mankai_portal_stripe_minor_units_to_amount( (int) $checkout['amount_total'], $currency )
			: 0,
		'currency'        => $currency,
		// What the client agreed to, kept beside what Stripe charged so the
		// submit-time gate compares against the screen, not against itself.
		'pinned_currency' => mankai_portal_stripe_booking_pinned_currency( $stored ),
		'post_data'       => $stored['post_data'] ?? array(),
		'gc_deduct'       => isset( $stored['gc_deduct'] ) ? (float) $stored['gc_deduct'] : 0.0,
		'gc_id'           => isset( $stored['gc_id'] ) ? (string) $stored['gc_id'] : '',
		'hold'            => isset( $stored['hold'] ) && is_array( $stored['hold'] ) ? $stored['hold'] : array(),
		'cs_id'           => $session_id,
		// Who started checkout: completion acts as this client even from a webhook.
		'user_id'         => isset( $stored['user_id'] ) ? (int) $stored['user_id'] : 0,
	);
}

/**
 * Stash a paid Stripe booking payload and create the CRM booking.
 *
 * @param string                   $token      Booking checkout token.
 * @param string                   $session_id Stripe Checkout Session id.
 * @param array<string,mixed>|null $checkout Optional session object already fetched.
 * @return true|WP_Error
 */
function mankai_portal_stripe_stash_and_complete_booking( $token, $session_id, $checkout = null ) {
	$token      = sanitize_text_field( (string) $token );
	$session_id = sanitize_text_field( (string) $session_id );
	if ( '' === $token || '' === $session_id ) {
		return new WP_Error( 'cp_stripe_booking_ids', 'Missing booking token or session id' );
	}

	if ( function_exists( 'mankai_pi_stripe_booking_completed_id' ) && mankai_pi_stripe_booking_completed_id( $token ) ) {
		return true;
	}
	if ( get_transient( 'mankai_stripe_booking_completed_' . $token ) ) {
		return true;
	}
	// Already refunded because the booking could not be created: never re-stash
	// it as paid (webhook and cron retries would otherwise loop).
	$prior = function_exists( 'mankai_pi_stripe_booking_row' ) ? mankai_pi_stripe_booking_row( $token ) : null;
	if ( is_array( $prior ) && 'refunded' === (string) ( $prior['status'] ?? '' ) ) {
		return new WP_Error( 'cp_bf_booking_refunded', 'Booking could not be completed; the payment was refunded' );
	}

	$pay = function_exists( 'mankai_pi_stripe_booking_paid_payload' ) ? mankai_pi_stripe_booking_paid_payload( $token ) : get_transient( 'mankai_stripe_booking_payment_' . $token );
	if ( ! is_array( $pay ) ) {
		$stored = function_exists( 'mankai_pi_stripe_booking_row' ) ? mankai_pi_stripe_booking_row( $token ) : get_transient( 'mankai_stripe_booking_' . $token );
		if ( ! is_array( $stored ) ) {
			return new WP_Error( 'cp_stripe_booking_expired', 'Checkout payload expired' );
		}

		if ( ! is_array( $checkout ) ) {
			$checkout = mankai_portal_stripe_api_request( 'checkout/sessions/' . $session_id, array(), 'GET' );
		}
		if ( is_wp_error( $checkout ) ) {
			return $checkout;
		}

		if ( ! mankai_pi_stripe_session_pays_booking( $checkout, $token ) ) {
			return new WP_Error( 'cp_stripe_booking_unpaid', 'Checkout is not paid, or was not made for this booking' );
		}

		$payload_ttl = function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : 259200;
		$pay         = mankai_portal_stripe_build_paid_booking_payload( $stored, is_array( $checkout ) ? $checkout : array(), $session_id );
		if ( is_wp_error( $pay ) ) {
			return $pay;
		}
		if ( function_exists( 'mankai_pi_stripe_pending_put' ) ) {
			mankai_pi_stripe_pending_put( 'booking', $token, $pay );
		}
		set_transient( 'mankai_stripe_booking_payment_' . $token, $pay, $payload_ttl );
		delete_transient( 'mankai_stripe_booking_' . $token );
		set_transient( '_mankai_stripe_booking_' . $session_id, 1, $payload_ttl );
	}

	if ( function_exists( 'mankai_portal_stripe_require_booking_form' ) ) {
		mankai_portal_stripe_require_booking_form();
	}
	if ( ! function_exists( 'mankai_bf_complete_paid_stripe_booking' ) ) {
		return new WP_Error( 'cp_stripe_booking_complete_missing', 'Booking completer unavailable' );
	}
	$completed = mankai_bf_complete_paid_stripe_booking( $token );
	if ( is_wp_error( $completed ) ) {
		return $completed;
	}
	return true;
}

/**
 * Stripe checkout AJAX is eager; booking math lives in the lazy booking-form module.
 */
function mankai_portal_stripe_require_booking_form() {
	if ( function_exists( 'mankai_bf_compute_public_checkout' ) && function_exists( 'mankai_bf_complete_paid_stripe_booking' ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
}

add_action( 'wp_ajax_mankai_portal_stripe_booking_checkout', 'mankai_portal_stripe_booking_checkout' );
add_action( 'wp_ajax_nopriv_mankai_portal_stripe_booking_checkout', 'mankai_portal_stripe_booking_checkout' );
/**
 * Creates a Stripe Checkout Session for a booking and sends the session URL as JSON.
 *
 * @return void
 */
function mankai_portal_stripe_booking_checkout() {
	mankai_portal_stripe_booking_checkout_guard();
	$request = mankai_portal_stripe_booking_checkout_request();

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	// Guests may book with an email that already has an account. Bound gift
	// cards still require login (checkout runs with user_id 0 until commit).
	if ( ! $user_id && ! $request['client_email'] ) {
		wp_send_json_error( __( 'Email is required.', 'mankai-crm' ) );
	}

	$plan  = mankai_portal_stripe_booking_checkout_plan( $request, $user_id );
	$token = wp_generate_password( 32, false );

	$payload_ttl = function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : 259200;
	$hold        = mankai_portal_stripe_booking_checkout_hold_request( $request, $token );
	$hold        = mankai_portal_stripe_booking_checkout_take_hold( $request, $hold );
	mankai_portal_stripe_booking_checkout_guard_holds( $token, $plan, $hold );
	mankai_portal_stripe_booking_checkout_reserve_gift_card( $plan, $token, $user_id, $hold );

	mankai_portal_stripe_booking_checkout_store_pending( $request, $plan, $token, $hold, $payload_ttl );

	list( $return_url, $cancel_url ) = mankai_portal_stripe_booking_return_urls( $request, $token );
	$session_data                    = mankai_portal_stripe_booking_session_data( $plan, $token, $request['session_type_key'], $return_url, $cancel_url );
	$result                          = mankai_portal_stripe_booking_create_session( $session_data );

	if ( is_wp_error( $result ) || empty( $result['url'] ) ) {
		wp_send_json_error( is_wp_error( $result ) ? $result->get_error_message() : 'Could not create Stripe checkout session.' );
	}

	mankai_portal_stripe_booking_checkout_bind_session( $result, $token, $hold );
	mankai_portal_stripe_booking_checkout_keep_holds( $token );

	wp_send_json_success(
		array(
			'checkout_url' => $result['url'],
			'session_id'   => $result['id'],
		)
	);
}

/**
 * Close this browser tab's earlier, still-open booking checkout before it
 * starts a new one, so the same booking cannot be paid twice (a client who
 * went back from Stripe keeps the first payment page open in history).
 *
 * @param string $hold_owner Per-tab hold owner ('v_…'); others are ignored.
 * @return true|WP_Error WP_Error when the earlier checkout was already paid.
 */
function mankai_portal_stripe_supersede_open_booking_checkout( $hold_owner ) {
	$hold_owner = (string) $hold_owner;
	if ( 0 !== strpos( $hold_owner, 'v_' ) ) {
		return true;
	}
	$key  = 'mankai_stripe_owner_cs_' . md5( $hold_owner );
	$prev = get_transient( $key );
	if ( ! is_array( $prev ) || empty( $prev['cs_id'] ) ) {
		return true;
	}
	$session = mankai_portal_stripe_api_request( 'checkout/sessions/' . rawurlencode( (string) $prev['cs_id'] ), array(), 'GET' );
	if ( is_wp_error( $session ) || ! is_array( $session ) ) {
		return true; // Never block a new checkout on a lookup failure; the earlier session stays on record (see above).
	}
	if ( 'paid' === (string) ( $session['payment_status'] ?? '' ) ) {
		return new WP_Error( 'cp_stripe_already_paid', __( 'You already paid for this booking a moment ago. Please check your email for the confirmation, or contact the studio.', 'mankai-crm' ) );
	}
	if ( 'open' === (string) ( $session['status'] ?? '' ) && is_wp_error( mankai_portal_stripe_api_request( 'checkout/sessions/' . rawurlencode( (string) $prev['cs_id'] ) . '/expire', array(), 'POST' ) ) ) {
		return true; // Still payable: it stays on record, so a failed retry leaves its slot held (stripe-booking-checkout.php).
	}
	if ( ! empty( $prev['token'] ) && function_exists( 'mankai_gc_release_stripe_booking_reservation' ) ) {
		mankai_gc_release_stripe_booking_reservation( (string) $prev['token'] );
	}
	delete_transient( $key );
	return true;
}

// Cancelled Stripe booking checkout: release the slot hold and gift-card
// reservation immediately instead of waiting for TTL expiry.
add_action( 'template_redirect', 'mankai_portal_stripe_booking_cancel_handler', 7 );
/**
 * Releases booking reservations when a Stripe booking checkout is cancelled.
 *
 * @return void
 */
function mankai_portal_stripe_booking_cancel_handler() {
	// Stripe cancel return: only the random 32-character checkout token, known to the booker alone, can release its own hold.
	if ( empty( mankai_request_get_text( 'cp_stripe_booking_cancelled' ) ) || empty( mankai_request_get_text( 'cp_stripe_token' ) ) ) {
		return;
	}
	$token = mankai_request_get_text( 'cp_stripe_token' );
	mankai_portal_stripe_release_booking_checkout_reservations( $token );
}

/**
 * Release slot hold + gift-card reservation for an abandoned/failed Stripe booking checkout.
 *
 * @param string $token Booking checkout token.
 * @return void
 */
function mankai_portal_stripe_release_booking_checkout_reservations( $token ) {
	$token = sanitize_text_field( (string) $token );
	if ( '' === $token ) {
		return;
	}
	if ( function_exists( 'mankai_pi_stripe_booking_completed_id' ) && mankai_pi_stripe_booking_completed_id( $token ) ) {
		return;
	}
	$stored = function_exists( 'mankai_pi_stripe_booking_row' ) ? mankai_pi_stripe_booking_row( $token ) : get_transient( 'mankai_stripe_booking_' . $token );
	if ( is_array( $stored ) && in_array( (string) ( $stored['status'] ?? '' ), array( 'paid', 'completed' ), true ) ) {
		return;
	}
	if ( is_array( $stored ) ) {
		$hold  = isset( $stored['hold'] ) && is_array( $stored['hold'] ) ? $stored['hold'] : array();
		$owner = (string) ( $hold['owner'] ?? $token );
		// A newer checkout from the same browser tab owns this hold now (the
		// client came back and paid again): leave it in place.
		$latest     = 0 === strpos( $owner, 'v_' ) ? get_transient( 'mankai_stripe_owner_cs_' . md5( $owner ) ) : false;
		$superseded = is_array( $latest ) && ! empty( $latest['token'] ) && ! hash_equals( (string) $latest['token'], $token );
		if ( ! $superseded && ! empty( $hold['date'] ) && ! empty( $hold['time'] ) && function_exists( 'mankai_pi_slot_hold_release' ) ) {
			mankai_pi_slot_hold_release( (string) $hold['date'], (string) $hold['time'], $owner );
		}
		delete_transient( 'mankai_stripe_booking_' . $token );
	}
	if ( function_exists( 'mankai_pi_stripe_pending_delete' ) ) {
		mankai_pi_stripe_pending_delete( 'booking', $token );
	}
	if ( function_exists( 'mankai_gc_release_stripe_booking_reservation' ) ) {
		mankai_gc_release_stripe_booking_reservation( $token );
	}
}

// ═══════════════════════════════════════════════════════════════
// Stripe: print order return capture (completes pending orders)
// ═══════════════════════════════════════════════════════════════

add_action( 'init', 'mankai_portal_maybe_capture_stripe_print_order_return', 5 );
/**
 * Records a print order when the browser returns from Stripe Checkout.
 *
 * @return void
 */
function mankai_portal_maybe_capture_stripe_print_order_return() {
	if ( empty( mankai_request_get_text( 'cp_stripe_print_capture' ) ) || empty( mankai_request_get_text( 'cp_pp_gallery' ) ) || empty( mankai_request_get_text( 'cp_stripe_session' ) ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}

	$gallery_id = mankai_request_get_int( 'cp_pp_gallery' );
	$cs_id      = mankai_portal_stripe_checkout_session_id( mankai_request_get_text( 'cp_stripe_session' ) );
	$user_id    = get_current_user_id();

	$dedup_ttl = apply_filters( 'mankai_portal_stripe_checkout_dedup_ttl', YEAR_IN_SECONDS, 'print_order' );

	$dedup_key = 'mankai_stripe_pcap_' . md5( $cs_id );
	if ( get_transient( $dedup_key ) ) {
		return;
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	if ( ! $gallery || (int) ( $gallery['client_user_id'] ?? 0 ) !== $user_id ) {
		return;
	}

	$session_resp = mankai_portal_stripe_api_request( 'checkout/sessions/' . $cs_id, array(), 'GET' );
	if ( is_wp_error( $session_resp ) || ( $session_resp['payment_status'] ?? '' ) !== 'paid' || ! mankai_pi_stripe_session_is_for( $session_resp, $gallery_id, $user_id, 'print_order' ) ) {
		return;
	}

	$pi_id      = mankai_portal_stripe_normalize_payment_intent_id( $session_resp['payment_intent'] ?? null );
	$amount_raw = (int) ( $session_resp['amount_total'] ?? 0 );
	// Fail closed (LB-004): never fall back to the site default when the Session
	// omits currency. Both sides of the gate below would then resolve to the same
	// default and agree with each other, verifying nothing. Empty stays empty and
	// the gate rejects it; the amount is only used for the log and the refund,
	// which refunds the whole PaymentIntent regardless of scale.
	$currency = mankai_portal_stripe_print_charged_currency( $session_resp );
	$amount   = mankai_portal_stripe_minor_units_to_amount( $amount_raw, $currency );
	// Rounded to the charged currency's own minor unit. Two decimals is only right
	// for a 2-decimal currency, and $rounded is both compared against the expected
	// total below and persisted as the paid amount. An empty $currency (the
	// fail-closed case above) still rounds to two decimals, as it did before.
	$rounded = function_exists( 'mankai_portal_round_money_for_currency' )
		? mankai_portal_round_money_for_currency( $amount, $currency )
		: round( $amount, 2 );

	$cart_key = 'mankai_pcart_' . $user_id . '_' . $gallery_id;

	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$existing_pay = mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id );
		if ( $existing_pay ) {
			set_transient( $dedup_key, 1, $dedup_ttl );
			delete_transient( $cart_key );
			// A6-31: one reader for a payment's worth; `payment_amount` is a legacy mirror.
			$exist_amt = function_exists( 'mankai_portal_payment_get_display_gross_amount' )
				? (float) mankai_portal_payment_get_display_gross_amount( $existing_pay )
				: (float) get_post_meta( $existing_pay, 'mankai_amount', true );
			set_transient(
				'mankai_print_order_success_' . $user_id,
				array(
					'payment_id' => $existing_pay,
					'amount'     => $exist_amt,
					'currency'   => (string) get_post_meta( $existing_pay, 'mankai_currency', true ),
					'txn_id'     => $pi_id,
				),
				HOUR_IN_SECONDS
			);
			return;
		}
	}

	// Atomic capture lock (invariant I8): parallel reloads cannot both insert.
	$lock_opt = 'mankai_pi_pcap_lock_' . md5( $cs_id );
	if ( ! add_option( $lock_opt, time(), '', false ) ) {
		$lock_ts = (int) get_option( $lock_opt, 0 );
		if ( ! $lock_ts || ( time() - $lock_ts ) <= 600 ) {
			return;
		}
		// Stale lock (process death mid-capture): take it over.
		delete_option( $lock_opt );
		$retaken = (bool) add_option( $lock_opt, (string) microtime( true ), '', false );
		if ( ! $retaken ) {
			return;
		}
	}

	try {
		$pending_id = function_exists( 'mankai_portal_print_order_find_pending' ) ? mankai_portal_print_order_find_pending( $cs_id ) : 0;
		$cart_raw   = get_transient( $cart_key );

		// Verify the charge against the expected totals (invariant I1): the
		// pending snapshot when available, else the legacy cart recompute.
		$expected_total    = 0.0;
		$expected_currency = '';
		if ( $pending_id ) {
			if ( (int) get_post_meta( $pending_id, 'mankai_client_user_id', true ) !== (int) $user_id ) {
				return;
			}
			$expected_total    = (float) get_post_meta( $pending_id, '_mankai_po_expected_total', true );
			$expected_currency = strtoupper( (string) get_post_meta( $pending_id, '_mankai_po_expected_currency', true ) );
		} elseif ( is_array( $cart_raw ) && ! empty( $cart_raw ) && function_exists( 'mankai_portal_get_print_products' ) ) {
			$products = mankai_portal_get_print_products( true );
			$prod_map = array();
			foreach ( $products as $p ) {
				$prod_map[ $p['id'] ] = $p;
			}
			foreach ( $cart_raw as $ci ) {
				if ( ! is_array( $ci ) ) {
					continue;
				}
				$prod_id = sanitize_text_field( (string) ( $ci['product_id'] ?? '' ) );
				$qty     = max( 1, absint( $ci['qty'] ?? 1 ) );
				if ( isset( $prod_map[ $prod_id ] ) ) {
					$expected_total += round( (float) ( $prod_map[ $prod_id ]['price'] ?? 0 ), 2 ) * $qty;
				}
			}
			$expected_total    = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $expected_total ) : round( $expected_total, 2 );
			$expected_currency = mankai_portal_stripe_print_expected_currency( $gallery );
		} else {
			return; // No snapshot and no cart: nothing verifiable to fulfill.
		}

		// An unknown code on either side never matches (same rule as
		// mankai_portal_stripe_booking_currency_matches()): empty-vs-empty must not
		// read as agreement just because both sides failed to resolve.
		//
		// The amount tolerance is scaled to the currency's minor unit. The raw 0.01
		// constant is one cent - one minor unit of a 2-decimal currency - but against
		// a zero-decimal currency it is 1/100 of the smallest unit that currency can
		// express, so an ordinary one-unit rounding difference failed this gate and
		// refunded a legitimate order.
		if ( $expected_total <= 0 || '' === $expected_currency || '' === $currency
			|| $currency !== $expected_currency
			|| ! ( function_exists( 'mankai_portal_amounts_match' )
				? mankai_portal_amounts_match( $rounded, $expected_total, $currency )
				: abs( $rounded - $expected_total ) <= ( defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.02 ) ) ) {
			mankai_log( sprintf( 'Mankai CRM: Stripe print return verification failed. cs=%s expected=%.2f %s got=%.2f %s', $cs_id, $expected_total, $expected_currency, $rounded, $currency ) );
			// Money moved but does not match the order: give it back (or queue
			// durable reconciliation) instead of fulfilling a mispriced order.
			if ( function_exists( 'mankai_bf_refund_or_reconcile' ) && $pi_id ) {
				mankai_bf_refund_or_reconcile( 'stripe', $pi_id, $rounded, $currency, 'Stripe print order verification mismatch (cs ' . $cs_id . ')' );
			}
			set_transient( $dedup_key, 1, $dedup_ttl );
			return;
		}

		$session_id = (int) ( $gallery['session_id'] ?? 0 );

		if ( $pending_id && function_exists( 'mankai_portal_print_order_complete_pending' ) ) {
			$payment_post_id = mankai_portal_print_order_complete_pending( $pending_id, $pi_id, $rounded, $currency );
			$order_items     = get_post_meta( $payment_post_id, 'mankai_print_order_items', true );
			$order_items     = is_array( $order_items ) ? $order_items : array();
		} else {
			$order_items = function_exists( 'mankai_portal_print_order_items_from_cart' )
				? mankai_portal_print_order_items_from_cart( is_array( $cart_raw ) ? $cart_raw : array() )
				: array();

			$payment_post_id = wp_insert_post(
				array(
					'post_type'   => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
					'post_status' => 'publish',
					'post_title'  => 'Print Order - ' . get_the_title( $gallery_id ),
				),
				true
			);

			if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
				// External success + local failure: durable reconciliation, and
				// the cart transient stays for support follow-up (PAY-006).
				if ( function_exists( 'mankai_pi_recon_enqueue' ) && $pi_id ) {
					mankai_pi_recon_enqueue(
						array(
							'type'     => 'payment_record',
							'gateway'  => 'stripe',
							'txn_id'   => $pi_id,
							'amount'   => $rounded,
							'currency' => $currency,
							'note'     => 'Stripe print order insert failed after payment (gallery #' . $gallery_id . ')',
							'recipe'   => array(
								'post_title' => 'Print Order - ' . get_the_title( $gallery_id ),
								'meta'       => array(
									'client_user_id'     => $user_id,
									'project_id'         => $session_id ?: 0,
									'amount'             => $rounded,
									'payment_amount'     => $rounded,
									'currency'           => $currency,
									'paid_at'            => current_time( 'mysql' ),
									'payment_status'     => 'completed',
									'payment_method'     => 'stripe',
									'payment_type'       => 'print_order',
									'payment_category'   => 'print_order',
									'gateway_provider'   => 'stripe',
									'gateway_transaction_id' => $pi_id,
									'applies_to_project_balance' => 0,
									'print_order_gallery_id' => $gallery_id,
									'print_order_items'  => $order_items,
									'print_order_status' => 'paid',
								),
							),
						)
					);
				}
				return;
			}

			update_post_meta( $payment_post_id, 'mankai_client_user_id', $user_id );
			update_post_meta( $payment_post_id, 'mankai_project_id', $session_id ? $session_id : 0 );
			update_post_meta( $payment_post_id, 'mankai_amount', $rounded );
			update_post_meta( $payment_post_id, 'mankai_payment_amount', $rounded );
			update_post_meta( $payment_post_id, 'mankai_currency', $currency );
			update_post_meta( $payment_post_id, 'mankai_paid_at', current_time( 'mysql' ) );
			update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
			update_post_meta( $payment_post_id, 'mankai_payment_method', 'stripe' );
			update_post_meta( $payment_post_id, 'mankai_payment_type', 'print_order' );
			update_post_meta( $payment_post_id, 'mankai_payment_category', 'print_order' );
			update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'stripe' );
			update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 0 );
			if ( $pi_id ) {
				update_post_meta( $payment_post_id, 'mankai_gateway_transaction_id', $pi_id );
			}
			update_post_meta( $payment_post_id, 'mankai_print_order_gallery_id', $gallery_id );
			if ( function_exists( 'mankai_print_copy_order_items' ) ) {
				$copied = mankai_print_copy_order_items( (int) $payment_post_id, $gallery_id, $order_items );
				if ( ! is_wp_error( $copied ) ) {
					$order_items = $copied;
				}
			}
			update_post_meta( $payment_post_id, 'mankai_print_order_items', $order_items );
			update_post_meta( $payment_post_id, 'mankai_print_order_status', 'paid' );
		}

		do_action( 'mankai_portal_payment_recorded', $payment_post_id, $session_id ?: 0, $user_id );
		do_action( 'mankai_portal_print_order_placed', $payment_post_id, $gallery_id, $user_id, $order_items );

		// Commit: only now do the cart and idempotency markers change (I8).
		set_transient( $dedup_key, 1, $dedup_ttl );
		delete_transient( $cart_key );

		set_transient(
			'mankai_print_order_success_' . $user_id,
			array(
				'payment_id' => $payment_post_id,
				'amount'     => $amount,
				'currency'   => $currency,
				'txn_id'     => $pi_id,
			),
			HOUR_IN_SECONDS
		);
	} finally {
		delete_option( $lock_opt );
	}
}

/**
 * Currency Stripe reported for a paid print-order Checkout Session. Pure.
 *
 * Fail closed (LB-004): a Session that omits `currency` reads back as empty, not
 * as the site default. Substituting the default made the charge agree with an
 * expectation resolved from that same default, so the verification gate passed
 * having compared a value to itself.
 *
 * @param mixed $session Checkout Session body.
 * @return string Upper-case ISO code, or '' when the response did not say.
 */
function mankai_portal_stripe_print_charged_currency( $session ) {
	$raw = is_array( $session ) && isset( $session['currency'] ) ? $session['currency'] : '';
	if ( ! is_string( $raw ) ) {
		return '';
	}
	return strtoupper( trim( sanitize_text_field( $raw ) ) );
}

/**
 * Expected Stripe print-order currency for a gallery (legacy fallback path).
 *
 * Fail closed: a gallery whose project has no currency of its own returns '',
 * which the caller's gate rejects. It must never substitute the site default -
 * the charged side is read with no fallback either, so a default on this side
 * would be the only thing the "expected" and "actual" codes had in common.
 *
 * @param array $gallery Gallery row.
 * @return string Upper-case ISO code, or '' when it cannot be resolved.
 */
function mankai_portal_stripe_print_expected_currency( $gallery ) {
	$currency = function_exists( 'mankai_portal_get_currency' )
		? (string) mankai_portal_get_currency( (int) ( is_array( $gallery ) ? ( $gallery['session_id'] ?? 0 ) : 0 ) )
		: '';
	$currency = strtoupper( trim( sanitize_text_field( $currency ) ) );
	if ( '' === $currency ) {
		return '';
	}
	// Guarded because the gate treats '' as unresolvable, and this normalizer
	// turns '' into 'usd' - so it may only ever see a code that already resolved.
	return function_exists( 'mankai_portal_gateway_stripe_currency_lower' )
		? strtoupper( mankai_portal_gateway_stripe_currency_lower( $currency ) )
		: $currency;
}
