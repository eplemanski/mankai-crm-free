<?php
/**
 * PayPal server-side order binding + verified capture (PAY-001, PAY-006).
 *
 * Every accepted capture must satisfy invariant I1: COMPLETED status, exact
 * ISO currency match, amount within tolerance, and (for server-created
 * checkouts) a server-stored binding context matching the consuming request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Money tolerance shared with the rest of the ledger. */
if ( ! defined( 'MANKAI_PI_AMOUNT_TOLERANCE' ) ) {
	define( 'MANKAI_PI_AMOUNT_TOLERANCE', 0.02 );
}

/** Binding context lifetime (PayPal orders stay approvable well past this). */
if ( ! defined( 'MANKAI_PI_PP_CTX_TTL' ) ) {
	define( 'MANKAI_PI_PP_CTX_TTL', defined( 'DAY_IN_SECONDS' ) ? ( 3 * DAY_IN_SECONDS ) : 259200 );
}

/**
 * Durable option name for a PayPal order binding (survives object-cache flushes).
 *
 * @param string $order_id PayPal order id.
 * @return string
 */
function mankai_pi_paypal_order_ctx_option_name( $order_id ) {
	$order_id = trim( (string) $order_id );
	if ( '' === $order_id ) {
		return '';
	}
	return 'mankai_ppc_' . md5( $order_id );
}

/**
 * Store the server-side context for a server-created PayPal order.
 *
 * @param string $order_id PayPal order id.
 * @param array  $ctx      Context: purpose, amount, currency, scope, plus flow extras.
 * @return bool
 */
function mankai_pi_paypal_order_ctx_store( $order_id, array $ctx ) {
	$order_id = trim( (string) $order_id );
	if ( '' === $order_id ) {
		return false;
	}
	$name = mankai_pi_paypal_order_ctx_option_name( $order_id );
	$prev = $name ? get_option( $name, false ) : false;
	if ( is_array( $prev ) ) {
		$ctx = array_merge( $prev, $ctx );
	}
	$ctx['v']       = 1;
	$ctx['order']   = $order_id;
	$ctx['created'] = isset( $ctx['created'] ) ? (int) $ctx['created'] : time();
	$ctx['updated'] = time();
	$ok             = true;
	if ( '' !== $name ) {
		$ok = (bool) update_option( $name, $ctx, false );
	}
	set_transient( 'mankai_pi_pp_ctx_' . md5( $order_id ), $ctx, MANKAI_PI_PP_CTX_TTL );
	return $ok;
}

/**
 * Returns the stored server-side context for a PayPal order.
 *
 * @param string $order_id PayPal order id.
 * @return array|null Context or null when the order was not created by this server (or expired).
 */
function mankai_pi_paypal_order_ctx_get( $order_id ) {
	$order_id = trim( (string) $order_id );
	if ( '' === $order_id ) {
		return null;
	}
	$name = mankai_pi_paypal_order_ctx_option_name( $order_id );
	$row  = ( '' !== $name ) ? get_option( $name, false ) : false;
	if ( ! is_array( $row ) ) {
		$row = get_transient( 'mankai_pi_pp_ctx_' . md5( $order_id ) );
	}
	if ( ! is_array( $row ) || ! hash_equals( (string) ( $row['order'] ?? '' ), $order_id ) ) {
		return null;
	}
	return $row;
}

/**
 * Deletes the stored server-side context for a PayPal order.
 *
 * @param string $order_id PayPal order id.
 */
function mankai_pi_paypal_order_ctx_delete( $order_id ) {
	$order_id = trim( (string) $order_id );
	if ( '' === $order_id ) {
		return;
	}
	$name = mankai_pi_paypal_order_ctx_option_name( $order_id );
	if ( '' !== $name ) {
		delete_option( $name );
	}
	delete_transient( 'mankai_pi_pp_ctx_' . md5( $order_id ) );
}

// ─── Pure verification core (unit tested without HTTP) ───────

/**
 * Extract the capture leg from a PayPal order/capture response body.
 *
 * @param array $body Decoded JSON of GET order / POST capture.
 * @return array|null array{id:string, amount:float, currency:string, status:string} or null.
 */
function mankai_pi_paypal_extract_capture( array $body ) {
	$capture = $body['purchase_units'][0]['payments']['captures'][0] ?? null;
	if ( ! is_array( $capture ) ) {
		return null;
	}
	return array(
		'id'       => sanitize_text_field( (string) ( $capture['id'] ?? '' ) ),
		'amount'   => (float) ( $capture['amount']['value'] ?? 0 ),
		'currency' => strtoupper( sanitize_text_field( (string) ( $capture['amount']['currency_code'] ?? '' ) ) ),
		'status'   => strtoupper( sanitize_text_field( (string) ( $capture['status'] ?? '' ) ) ),
	);
}

/**
 * Decide whether a PayPal order/capture body satisfies invariant I1. Pure.
 *
 * @param array $body     Decoded order or capture-response JSON.
 * @param array $expected array{currency:string, amount:float, tolerance?:float}.
 * @return array|WP_Error array{txn_id, amount, currency} on success.
 */
function mankai_pi_paypal_evaluate_capture( array $body, array $expected ) {
	$order_status = strtoupper( sanitize_text_field( (string) ( $body['status'] ?? '' ) ) );
	if ( 'COMPLETED' !== $order_status ) {
		return new WP_Error(
			'cp_pi_pp_not_completed',
			sprintf( /* translators: %s: PayPal status. */ __( 'Payment was not completed. Status: %s', 'mankai-crm' ), $order_status ? $order_status : 'UNKNOWN' )
		);
	}

	$capture = mankai_pi_paypal_extract_capture( $body );
	if ( ! $capture || '' === $capture['id'] ) {
		return new WP_Error( 'cp_pi_pp_no_capture', __( 'Payment capture details were missing. Please contact us if you were charged.', 'mankai-crm' ) );
	}
	if ( 'REFUNDED' === $capture['status'] ) {
		// Given back in full (the browser's submit refunded it, or the studio did): there is nothing left to verify.
		// A PARTIALLY_REFUNDED capture still holds money: it stays a capture-state refusal below, never "refunded".
		return new WP_Error( 'cp_pi_pp_capture_refunded', __( 'This payment has already been refunded.', 'mankai-crm' ) );
	}
	if ( '' !== $capture['status'] && 'COMPLETED' !== $capture['status'] ) {
		return new WP_Error(
			'cp_pi_pp_capture_state',
			sprintf( /* translators: %s: capture status. */ __( 'Payment capture is not complete (status: %s).', 'mankai-crm' ), $capture['status'] )
		);
	}

	$exp_currency = strtoupper( trim( (string) ( $expected['currency'] ?? '' ) ) );
	if ( '' === $exp_currency || $capture['currency'] !== $exp_currency ) {
		return new WP_Error(
			'cp_pi_pp_currency_mismatch',
			sprintf(
				/* translators: 1: expected currency, 2: received currency. */
				__( 'Payment currency mismatch. We expected %1$s but the gateway reported %2$s.', 'mankai-crm' ),
				$exp_currency ?: '-',
				$capture['currency'] ?: '-'
			)
		);
	}

	$exp_amount = (float) ( $expected['amount'] ?? -1 );
	$tolerance  = isset( $expected['tolerance'] ) ? (float) $expected['tolerance'] : MANKAI_PI_AMOUNT_TOLERANCE;
	if ( $exp_amount < 0 || $capture['amount'] <= 0 || abs( $capture['amount'] - $exp_amount ) > $tolerance ) {
		return new WP_Error(
			'cp_pi_pp_amount_mismatch',
			sprintf(
				/* translators: 1: expected amount, 2: received amount. */
				__( 'Payment amount mismatch. We expected %1$s but the gateway reported %2$s. Please contact us if you were charged.', 'mankai-crm' ),
				number_format( max( 0, $exp_amount ), 2 ),
				number_format( $capture['amount'], 2 )
			)
		);
	}

	return array(
		'txn_id'   => $capture['id'],
		'amount'   => $capture['amount'],
		'currency' => $capture['currency'],
	);
}

// ─── HTTP layer ──────────────────────────────────────────────

/**
 * OAuth context: base_url + access token. Reuses the bill-pay helper when loaded.
 *
 * @return array{base_url:string, access_token:string}|WP_Error
 */
function mankai_pi_paypal_oauth() {
	if ( function_exists( 'mankai_portal_paypal_get_oauth_context' ) ) {
		$ctx = mankai_portal_paypal_get_oauth_context();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		return array(
			'base_url'     => (string) ( $ctx['base_url'] ?? '' ),
			'access_token' => (string) ( $ctx['access_token'] ?? '' ),
		);
	}

	$client_id = get_option( 'mankai_portal_paypal_client_id', '' );
	$secret    = mankai_portal_gateway_secret_get( 'mankai_portal_paypal_secret' );
	$mode      = get_option( 'mankai_portal_paypal_mode', 'sandbox' );
	if ( ! $client_id || ! $secret ) {
		return new WP_Error( 'cp_pi_pp_not_configured', __( 'Payment gateway is not configured.', 'mankai-crm' ) );
	}
	$base_url = ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';

	$resp = wp_remote_post(
		$base_url . '/v1/oauth2/token',
		array(
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => 'grant_type=client_credentials',
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'cp_pi_pp_connect', __( 'Could not connect to the payment gateway.', 'mankai-crm' ) );
	}
	$body  = json_decode( wp_remote_retrieve_body( $resp ), true );
	$token = is_array( $body ) ? (string) ( $body['access_token'] ?? '' ) : '';
	if ( '' === $token ) {
		return new WP_Error( 'cp_pi_pp_auth', __( 'Payment gateway authentication failed.', 'mankai-crm' ) );
	}
	return array(
		'base_url'     => $base_url,
		'access_token' => $token,
	);
}

/**
 * Decimal places PayPal accepts in a money `value` for $currency.
 *
 * PayPal's zero-decimal set is NOT Stripe's, and the shared `decimals` column in
 * {@see mankai_portal_get_all_known_currencies()} is deliberately the currency's own
 * ISO scale rather than any one gateway's - its docblock records this exact gap
 * and asks the PayPal amount builders to carry the gateway-scoped override. This
 * is that override: PayPal refuses any fractional part for HUF, JPY and TWD, so
 * those three are pinned to 0 here whatever the shared table says (HUF and TWD
 * are genuinely two-decimal currencies, and are correctly recorded as such for
 * Stripe, which does accept two-decimal charges in both).
 *
 * Every other code takes the shared scale, so this can only ever narrow a value,
 * never widen one: a currency the shared table calls zero-decimal is still sent
 * without decimals.
 *
 * @param string $currency ISO currency code (case-insensitive).
 * @return int 0 or 2 for every currency PayPal transacts in.
 */
function mankai_pi_paypal_currency_decimals( $currency ) {
	$code = is_scalar( $currency ) ? strtoupper( trim( (string) $currency ) ) : '';
	// PayPal Orders v2: `value` "is an integer for currencies like JPY that are
	// not typically fractional"; HUF, JPY and TWD are the codes it documents as
	// rejecting a decimal part outright.
	if ( in_array( $code, array( 'HUF', 'JPY', 'TWD' ), true ) ) {
		return 0;
	}
	return function_exists( 'mankai_portal_get_currency_decimals' ) ? (int) mankai_portal_get_currency_decimals( $code ) : 2;
}

/**
 * Build the PayPal Orders v2 create payload (pure; unit-tested).
 *
 * Optional $options (redirect / application context) — all omitted by default so
 * existing JS-SDK / Buttons callers keep the same payload shape:
 * - return_url (string)
 * - cancel_url (string)
 * - reference_id (string) — purchase_unit.reference_id
 * - brand_name (string)
 * - user_action (string) default PAY_NOW when return/cancel present
 * - landing_page (string) default LOGIN when return/cancel present
 * - shipping_preference (string) default NO_SHIPPING when return/cancel present
 *
 * @param float  $amount   Major units (already validated by caller).
 * @param string $currency Upper-case ISO.
 * @param string $label    Purchase unit description.
 * @param array  $options  Optional redirect/reference fields (see above).
 * @return array Payload for POST /v2/checkout/orders.
 */
function mankai_pi_paypal_build_bound_order_payload( $amount, $currency, $label, array $options = array() ) {
	// Minor units have no fixed scale: PayPal rejects a `value` carrying decimals
	// for HUF, JPY or TWD. The scale comes from the same $currency that becomes
	// `currency_code`, so the two can never disagree.
	$decimals = mankai_pi_paypal_currency_decimals( $currency );
	$unit     = array(
		'amount'      => array(
			'currency_code' => $currency,
			'value'         => number_format( (float) $amount, $decimals, '.', '' ),
		),
		'description' => sanitize_text_field( (string) $label ),
	);

	$reference_id = isset( $options['reference_id'] ) ? sanitize_text_field( (string) $options['reference_id'] ) : '';
	if ( '' !== $reference_id ) {
		$unit['reference_id'] = $reference_id;
	}

	$payload = array(
		'intent'         => 'CAPTURE',
		'purchase_units' => array( $unit ),
	);

	$return_url = isset( $options['return_url'] ) ? esc_url_raw( (string) $options['return_url'] ) : '';
	$cancel_url = isset( $options['cancel_url'] ) ? esc_url_raw( (string) $options['cancel_url'] ) : '';
	if ( '' !== $return_url && '' !== $cancel_url ) {
		$brand = isset( $options['brand_name'] ) ? sanitize_text_field( (string) $options['brand_name'] ) : '';
		if ( '' === $brand && function_exists( 'get_bloginfo' ) ) {
			$brand = sanitize_text_field( (string) get_bloginfo( 'name' ) );
		}
		$experience = array(
			'return_url'          => $return_url,
			'cancel_url'          => $cancel_url,
			'user_action'         => sanitize_text_field( (string) ( $options['user_action'] ?? 'PAY_NOW' ) ),
			'landing_page'        => sanitize_text_field( (string) ( $options['landing_page'] ?? 'LOGIN' ) ),
			'shipping_preference' => sanitize_text_field( (string) ( $options['shipping_preference'] ?? 'NO_SHIPPING' ) ),
		);
		if ( '' !== $brand ) {
			$experience['brand_name'] = $brand;
		}
		$payload['payment_source'] = array(
			'paypal' => array(
				'experience_context' => $experience,
			),
		);
	}

	return $payload;
}

/**
 * Resolve a payer approval URL from a create-order response body (pure).
 *
 * Prefers rel=payer-action (Orders v2 + payment_source), then rel=approve.
 * Falls back to the classic checkoutnow?token= URL when links are absent.
 *
 * @param array  $body     Decoded create-order JSON.
 * @param string $base_url API base (api-m.paypal.com vs sandbox) for fallback host.
 * @return string Empty when order id missing.
 */
function mankai_pi_paypal_approve_url_from_order_body( array $body, $base_url = '' ) {
	$order_id = sanitize_text_field( (string) ( $body['id'] ?? '' ) );
	if ( '' === $order_id ) {
		return '';
	}

	$approve = '';
	foreach ( (array) ( $body['links'] ?? array() ) as $link ) {
		if ( ! is_array( $link ) ) {
			continue;
		}
		$rel  = (string) ( $link['rel'] ?? '' );
		$href = isset( $link['href'] ) ? (string) $link['href'] : '';
		if ( '' === $href ) {
			continue;
		}
		if ( 'payer-action' === $rel ) {
			return esc_url_raw( $href );
		}
		if ( 'approve' === $rel && '' === $approve ) {
			$approve = esc_url_raw( $href );
		}
	}
	if ( '' !== $approve ) {
		return $approve;
	}

	$live = ( false === stripos( (string) $base_url, 'sandbox' ) );
	$host = $live ? 'https://www.paypal.com' : 'https://www.sandbox.paypal.com';
	return $host . '/checkoutnow?token=' . rawurlencode( $order_id );
}

/**
 * Create a PayPal order server-side and bind its context (invariant I1).
 *
 * Binding context ($ctx) MUST carry trusted server values for later capture:
 * purpose, plus flow entity/user ids as needed. amount + currency are always
 * overwritten from the create arguments before storage (never client-trusted).
 *
 * @param float  $amount   Expected charge amount (major units).
 * @param string $currency Expected ISO currency.
 * @param string $label    Line description shown to the payer.
 * @param array  $ctx      Extra context persisted with the binding (purpose, scope, hold, gc, ...).
 * @param array  $options  Optional redirect/reference fields (see mankai_pi_paypal_build_bound_order_payload).
 * @return array|WP_Error array{order_id:string, approve_url?:string}.
 *                        approve_url is set when PayPal returns (or we can derive) a payer link;
 *                        JS-SDK callers may ignore it.
 */
function mankai_pi_paypal_create_bound_order( $amount, $currency, $label, array $ctx, array $options = array() ) {
	$amount   = round( (float) $amount, 2 );
	$currency = strtoupper( sanitize_text_field( (string) $currency ) );
	if ( $amount <= 0 || '' === $currency ) {
		return new WP_Error( 'cp_pi_pp_bad_order', __( 'Invalid payment amount.', 'mankai-crm' ) );
	}

	$oauth = mankai_pi_paypal_oauth();
	if ( is_wp_error( $oauth ) ) {
		return $oauth;
	}

	$payload = mankai_pi_paypal_build_bound_order_payload( $amount, $currency, $label, $options );

	$resp = wp_remote_post(
		$oauth['base_url'] . '/v2/checkout/orders',
		array(
			'headers' => array(
				'Authorization'     => 'Bearer ' . $oauth['access_token'],
				'Content-Type'      => 'application/json',
				'PayPal-Request-Id' => 'cp1-' . mankai_pi_token(),
			),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'cp_pi_pp_connect', __( 'Could not create the payment order. Please try again.', 'mankai-crm' ) );
	}
	$body     = json_decode( wp_remote_retrieve_body( $resp ), true );
	$order_id = is_array( $body ) ? sanitize_text_field( (string) ( $body['id'] ?? '' ) ) : '';
	$status   = is_array( $body ) ? strtoupper( (string) ( $body['status'] ?? '' ) ) : '';
	if ( '' === $order_id || ! in_array( $status, array( 'CREATED', 'PAYER_ACTION_REQUIRED', 'APPROVED' ), true ) ) {
		$issue = is_array( $body ) ? sanitize_key( (string) ( $body['details'][0]['issue'] ?? $body['name'] ?? '' ) ) : '';
		mankai_log( sprintf( 'Mankai CRM: PayPal order creation failed (HTTP %d, %s, %s %s).', (int) wp_remote_retrieve_response_code( $resp ), $currency, $issue, (string) ( $body['details'][0]['description'] ?? '' ) ) );
		if ( 'currency_not_supported' === $issue ) {
			return new WP_Error(
				'cp_pi_pp_currency',
				sprintf(
					/* translators: %s: ISO currency code */
					__( 'PayPal cannot take payments in %s. Please contact the studio to pay another way.', 'mankai-crm' ),
					$currency
				)
			);
		}
		return new WP_Error( 'cp_pi_pp_create_failed', __( 'Could not create the payment order. Please try again.', 'mankai-crm' ) );
	}

	// Trusted money + purpose/entity fields from $ctx (callers must supply purpose).
	$ctx['amount']   = $amount;
	$ctx['currency'] = $currency;
	if ( isset( $options['reference_id'] ) && '' !== (string) $options['reference_id'] ) {
		$ctx['reference_id'] = sanitize_text_field( (string) $options['reference_id'] );
	}
	mankai_pi_paypal_order_ctx_store( $order_id, $ctx );

	$out         = array( 'order_id' => $order_id );
	$approve_url = is_array( $body )
		? mankai_pi_paypal_approve_url_from_order_body( $body, (string) ( $oauth['base_url'] ?? '' ) )
		: '';
	if ( '' !== $approve_url ) {
		$out['approve_url'] = $approve_url;
	}

	return $out;
}

/**
 * Fetch an order body. GET-first keeps capture idempotent under replays.
 *
 * @param array  $oauth    From mankai_pi_paypal_oauth().
 * @param string $order_id Order id.
 * @return array|WP_Error Decoded body.
 */
function mankai_pi_paypal_get_order( array $oauth, $order_id ) {
	$resp = wp_remote_get(
		$oauth['base_url'] . '/v2/checkout/orders/' . rawurlencode( (string) $order_id ),
		array(
			'headers' => array( 'Authorization' => 'Bearer ' . $oauth['access_token'] ),
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'cp_pi_pp_connect', __( 'Could not reach the payment gateway. Please try again.', 'mankai-crm' ) );
	}
	$body = json_decode( wp_remote_retrieve_body( $resp ), true );
	return is_array( $body ) ? $body : array();
}

/**
 * Capture + verify a PayPal order against an expected amount/currency and
 * (optionally) its server-side binding context.
 *
 * Post-capture mismatches attempt an automatic refund; when the refund also
 * fails, a durable reconciliation event is queued so money can never diverge
 * silently (invariant I7).
 *
 * @param string $order_id        PayPal order id supplied by the client.
 * @param array  $expected        array{currency:string, amount:float, purpose?:string}.
 * @param bool   $require_binding When true, orders without a server-side context are refused pre-capture.
 * @return array|WP_Error array{txn_id, amount, currency, ctx:array|null}.
 */
function mankai_pi_paypal_capture_order_verified( $order_id, array $expected, $require_binding = true ) {
	$order_id = sanitize_text_field( (string) $order_id );
	if ( '' === $order_id ) {
		return new WP_Error( 'cp_pi_pp_bad_order', __( 'Missing payment reference.', 'mankai-crm' ) );
	}

	$ctx = mankai_pi_paypal_order_ctx_get( $order_id );
	if ( $require_binding && null === $ctx ) {
		return new WP_Error(
			'cp_pi_pp_unbound_order',
			__( 'This payment could not be matched to your checkout (it may have expired). You have not been charged. Please try the payment step again.', 'mankai-crm' )
		);
	}
	if ( is_array( $ctx ) ) {
		$exp_purpose = sanitize_key( (string) ( $expected['purpose'] ?? '' ) );
		$ctx_purpose = sanitize_key( (string) ( $ctx['purpose'] ?? '' ) );
		if ( '' !== $exp_purpose && $ctx_purpose !== $exp_purpose ) {
			return new WP_Error( 'cp_pi_pp_purpose_mismatch', __( 'This payment belongs to a different checkout. You have not been charged for this request.', 'mankai-crm' ) );
		}
		// The bound order was created for the server-computed amount; a drifted
		// expectation means the request changed after checkout started. Refuse
		// pre-capture (no charge happens on refusal).
		$tolerance = MANKAI_PI_AMOUNT_TOLERANCE;
		if ( abs( (float) $ctx['amount'] - (float) ( $expected['amount'] ?? -1 ) ) > $tolerance
			|| strtoupper( (string) $ctx['currency'] ) !== strtoupper( (string) ( $expected['currency'] ?? '' ) ) ) {
			return new WP_Error(
				'cp_pi_pp_ctx_mismatch',
				__( 'Your booking details changed after the payment was prepared. You have not been charged. Please retry the payment step.', 'mankai-crm' )
			);
		}
	}

	$oauth = mankai_pi_paypal_oauth();
	if ( is_wp_error( $oauth ) ) {
		return $oauth;
	}

	// GET first: an already-captured order (double click, replay, retry after
	// timeout) verifies idempotently without a second capture call.
	$body   = mankai_pi_paypal_get_order( $oauth, $order_id );
	$status = is_array( $body ) && ! is_wp_error( $body ) ? strtoupper( (string) ( $body['status'] ?? '' ) ) : '';

	if ( 'COMPLETED' !== $status ) {
		$resp = wp_remote_post(
			$oauth['base_url'] . '/v2/checkout/orders/' . rawurlencode( $order_id ) . '/capture',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $oauth['access_token'],
					'Content-Type'  => 'application/json',
				),
				'body'    => '{}',
				'timeout' => 30,
			)
		);
		if ( is_wp_error( $resp ) ) {
			return new WP_Error( 'cp_pi_pp_capture_http', __( 'Payment capture request failed. Please try again.', 'mankai-crm' ) );
		}
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		$body = is_array( $body ) ? $body : array();
		// ORDER_ALREADY_CAPTURED race (browser retry vs first request): re-read.
		if ( 'COMPLETED' !== strtoupper( (string) ( $body['status'] ?? '' ) ) ) {
			$reread = mankai_pi_paypal_get_order( $oauth, $order_id );
			if ( ! is_wp_error( $reread ) && 'COMPLETED' === strtoupper( (string) ( $reread['status'] ?? '' ) ) ) {
				$body = $reread;
			}
		}
	}

	$result = mankai_pi_paypal_evaluate_capture( is_array( $body ) ? $body : array(), $expected );
	if ( is_wp_error( $result ) ) {
		// Money may have been captured with wrong currency/amount: refund it back
		// automatically; if that fails too, queue durable reconciliation.
		$capture = mankai_pi_paypal_extract_capture( is_array( $body ) ? $body : array() );
		// A capture someone already refunded, in full or in part, is not refunded again here: the daily check for stuck
		// payments (stuck-payments.php) tells the studio about any part still held.
		if ( $capture && '' !== $capture['id'] && 'COMPLETED' === strtoupper( (string) ( $body['status'] ?? '' ) ) && ! in_array( $capture['status'], array( 'REFUNDED', 'PARTIALLY_REFUNDED' ), true ) ) {
			$refund = mankai_pi_paypal_refund_capture( $capture['id'], $capture['amount'], $capture['currency'], 'Automatic refund: verification failed (' . $result->get_error_code() . ')' );
			if ( is_wp_error( $refund ) && function_exists( 'mankai_pi_recon_enqueue' ) ) {
				mankai_pi_recon_enqueue(
					array(
						'type'     => 'refund_required',
						'gateway'  => 'paypal',
						'txn_id'   => $capture['id'],
						'amount'   => $capture['amount'],
						'currency' => $capture['currency'],
						'note'     => 'Capture verification failed: ' . $result->get_error_code(),
					)
				);
			}
		}
		return $result;
	}

	$result['ctx']      = $ctx;
	$result['order_id'] = $order_id;
	return $result;
}

/**
 * Refund a PayPal capture directly (used for automatic compensation before a
 * payment post exists). Idempotent via PayPal-Request-Id.
 *
 * @param string $capture_id Capture id (txn id).
 * @param float  $amount     Amount to refund (major units); 0 = full refund.
 * @param string $currency   ISO currency of the capture.
 * @param string $note       Note to payer / audit note (no secrets, no PII).
 * @return array|WP_Error array{refund_id:string}.
 */
function mankai_pi_paypal_refund_capture( $capture_id, $amount, $currency, $note = '' ) {
	$capture_id = sanitize_text_field( (string) $capture_id );
	if ( '' === $capture_id ) {
		return new WP_Error( 'cp_pi_pp_bad_capture', __( 'Missing capture reference.', 'mankai-crm' ) );
	}
	$oauth = mankai_pi_paypal_oauth();
	if ( is_wp_error( $oauth ) ) {
		return $oauth;
	}

	$payload = array();
	$amount  = round( (float) $amount, 2 );
	// Minor units have no fixed scale: a capture in HUF, JPY or TWD must carry no
	// decimals or PayPal refuses the refund outright. One currency resolution
	// feeds both the wire value and the idempotency key below, so a refund can
	// never be sent at one scale and deduplicated at another.
	$code     = strtoupper( sanitize_text_field( (string) $currency ) );
	$decimals = mankai_pi_paypal_currency_decimals( $code );
	$partial  = ( $amount > 0 && '' !== (string) $currency );
	// A full refund sends no amount at all, so its key keeps hashing the same
	// fixed 2-decimal placeholder it always has: a zero-decimal full refund did
	// work before this change (no `amount` ever reached PayPal), and must not be
	// handed a new key that would refund twice on a retry straddling a deploy.
	$value_scale = $partial ? $decimals : 2;
	$value_str   = number_format( $amount, $value_scale, '.', '' );
	if ( $partial ) {
		$payload['amount'] = array(
			'value'         => $value_str,
			'currency_code' => $code,
		);
	}
	if ( '' !== $note ) {
		$payload['note_to_payer'] = substr( sanitize_text_field( $note ), 0, 255 );
	}

	$resp = wp_remote_post(
		$oauth['base_url'] . '/v2/payments/captures/' . rawurlencode( $capture_id ) . '/refund',
		array(
			'headers' => array(
				'Authorization'     => 'Bearer ' . $oauth['access_token'],
				'Content-Type'      => 'application/json',
				// Hashes exactly the value string that goes on the wire, so key
				// identity means request identity in both directions: a retry of
				// the same refund reuses its key (PayPal returns the original
				// rather than issuing a second) and two different amounts can never
				// share one. Byte-identical to the pre-fix key for every 2-decimal
				// currency and for every full refund, so nothing in flight loses
				// its dedupe across this change.
				'PayPal-Request-Id' => 'cp1r-' . md5( $capture_id . '|' . $value_str ),
			),
			'body'    => wp_json_encode( $payload ? $payload : new stdClass() ),
			'timeout' => 30,
		)
	);
	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'cp_pi_pp_refund_http', __( 'Refund request failed.', 'mankai-crm' ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = json_decode( wp_remote_retrieve_body( $resp ), true );
	$rid  = is_array( $body ) ? sanitize_text_field( (string) ( $body['id'] ?? '' ) ) : '';
	if ( $code >= 400 || '' === $rid ) {
		return new WP_Error( 'cp_pi_pp_refund_failed', __( 'The gateway refused the refund.', 'mankai-crm' ) );
	}
	return array( 'refund_id' => $rid );
}
