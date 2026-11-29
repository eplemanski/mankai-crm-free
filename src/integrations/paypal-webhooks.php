<?php
/**
 * PayPal REST webhooks: PAYMENT.CAPTURE.COMPLETED → payment post (deduped by capture id).
 *
 * Configure in PayPal Developer Dashboard → Webhooks → URL:
 * {site}/wp-json/mankai-crm/v1/paypal-webhook
 * Subscribe to: PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.REFUNDED
 * Store the Webhook ID in settings option MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID (same PayPal app as Client ID/Secret).
 *
 * After capture, this endpoint fulfills booking, gift cards, selection extras,
 * print orders, unified carts, and bill-pay. It does not depend on the browser returning.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/paypal-webhook-purposes.php';

add_action( 'rest_api_init', 'mankai_portal_paypal_webhooks_register_rest_route' );
/**
 * Registers the public REST route that receives PayPal webhooks.
 *
 * @return void
 */
function mankai_portal_paypal_webhooks_register_rest_route() {
	register_rest_route(
		'mankai-crm/v1',
		'/paypal-webhook',
		array(
			'methods'             => 'POST',
			// Public route: PayPal calls it, so the callback verifies the caller itself. It rate limits each address, then accepts an event only when PayPal's verify-webhook-signature call confirms the signature headers against the configured webhook id (mankai_portal_paypal_webhook_verify_signature()).
			'permission_callback' => '__return_true',
			'callback'            => 'mankai_portal_paypal_webhook_rest_callback',
		)
	);
}

/**
 * Verifies a PayPal webhook and records the capture or refund.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_portal_paypal_webhook_rest_callback( WP_REST_Request $request ) {
	// Audit A7-21: permission_callback is __return_true, and a well-formed body
	// with plausible paypal-* headers forces an OAuth token fetch plus a verify
	// call to PayPal, each with a 30s timeout - cheap amplification that burns
	// PHP workers and the merchant's API budget. The budget is deliberately
	// generous: genuine webhook traffic arrives from a small set of gateway IPs
	// at low volume, and PayPal retries, so a brief 429 loses nothing.
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		$limited = mankai_pi_rate_limit( 'paypal_webhook', array( mankai_pi_client_ip() ), 120, 60 );
		if ( is_wp_error( $limited ) ) {
			return new WP_REST_Response( array( 'error' => 'rate_limited' ), 429 );
		}
	}

	$raw = $request->get_body();
	if ( '' === $raw ) {
		return new WP_REST_Response( array( 'error' => 'empty_body' ), 400 );
	}

	$event = json_decode( $raw, true );
	if ( ! is_array( $event ) ) {
		return new WP_REST_Response( array( 'error' => 'invalid_json' ), 400 );
	}

	$webhook_id = '';
	if ( defined( 'MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID' ) ) {
		$webhook_id = (string) mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID, '' );
	}
	$webhook_id = trim( $webhook_id );
	if ( '' === $webhook_id ) {
		return new WP_REST_Response( array( 'error' => 'webhook_id_not_configured' ), 503 );
	}

	if ( ! mankai_portal_paypal_webhook_verify_signature( $request, $event, $webhook_id, $raw ) ) {
		return new WP_REST_Response( array( 'error' => 'invalid_signature' ), 401 );
	}

	$event_type = (string) ( $event['event_type'] ?? '' );

	if ( 'PAYMENT.CAPTURE.REFUNDED' === $event_type ) {
		$result = mankai_portal_paypal_webhook_handle_capture_refunded( $event );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( 'duplicate' === $code || 'skipped' === $code ) {
				return new WP_REST_Response(
					array(
						'received' => true,
						$code      => true,
					),
					200
				);
			}
			return new WP_REST_Response( array( 'error' => $result->get_error_message() ), 500 );
		}
		return new WP_REST_Response(
			array(
				'received'        => true,
				'refund_recorded' => true,
			),
			200
		);
	}

	if ( 'PAYMENT.CAPTURE.COMPLETED' !== $event_type ) {
		return new WP_REST_Response(
			array(
				'received' => true,
				'ignored'  => true,
			),
			200
		);
	}

	$result = mankai_portal_paypal_webhook_handle_capture_completed( $event );
	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( 'duplicate' === $code || 'skipped' === $code ) {
			return new WP_REST_Response(
				array(
					'received' => true,
					$code      => true,
				),
				200
			);
		}
		return new WP_REST_Response(
			array( 'error' => $result->get_error_message() ),
			500
		);
	}

	return new WP_REST_Response(
		array(
			'received'   => true,
			'payment_id' => (int) $result,
		),
		200
	);
}

/**
 * Verify PayPal webhook signature via REST API.
 *
 * @param WP_REST_Request $request Request (headers + body).
 * @param array           $webhook_event Decoded JSON event (same as raw body).
 * @param string          $webhook_id PayPal webhook ID (WH-…).
 * @param string          $raw_body Request body exactly as PayPal sent it; PayPal signs those bytes, not a re-encoded copy.
 * @return bool
 */
function mankai_portal_paypal_webhook_verify_signature( WP_REST_Request $request, array $webhook_event, $webhook_id, $raw_body = '' ) {
	$transmission_id   = sanitize_text_field( (string) $request->get_header( 'paypal-transmission-id' ) );
	$transmission_time = sanitize_text_field( (string) $request->get_header( 'paypal-transmission-time' ) );
	$cert_url          = esc_url_raw( (string) $request->get_header( 'paypal-cert-url' ) );
	$auth_algo         = sanitize_text_field( (string) $request->get_header( 'paypal-auth-algo' ) );
	$transmission_sig  = sanitize_text_field( (string) $request->get_header( 'paypal-transmission-sig' ) );

	if ( ! $transmission_id || ! $transmission_time || ! $cert_url || ! $auth_algo || ! $transmission_sig ) {
		return false;
	}

	if ( ! function_exists( 'mankai_portal_paypal_get_oauth_context' ) ) {
		return false;
	}

	$oauth = mankai_portal_paypal_get_oauth_context();
	if ( is_wp_error( $oauth ) ) {
		return false;
	}

	$payload      = array(
		'transmission_id'   => $transmission_id,
		'transmission_time' => $transmission_time,
		'cert_url'          => $cert_url,
		'auth_algo'         => $auth_algo,
		'transmission_sig'  => $transmission_sig,
		'webhook_id'        => $webhook_id,
	);
	$payload_json = wp_json_encode( $payload );
	if ( ! is_string( $payload_json ) ) {
		return false;
	}
	// The event goes in as the raw body; a decoded and re-encoded copy can differ byte for byte from what was signed.
	$event_json   = '' !== (string) $raw_body ? (string) $raw_body : wp_json_encode( $webhook_event );
	$payload_json = substr( $payload_json, 0, -1 ) . ',"webhook_event":' . $event_json . '}';

	$resp = wp_remote_post(
		$oauth['base_url'] . '/v1/notifications/verify-webhook-signature',
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $oauth['access_token'],
				'Content-Type'  => 'application/json',
			),
			'body'    => $payload_json,
			'timeout' => 30,
		)
	);

	if ( is_wp_error( $resp ) ) {
		return false;
	}

	$body = json_decode( wp_remote_retrieve_body( $resp ), true );
	return is_array( $body ) && isset( $body['verification_status'] ) && 'SUCCESS' === $body['verification_status'];
}

/**
 * Run a return-URL capture callback as a given user (webhook path).
 *
 * @param int    $user_id  User id.
 * @param array  $get      Query args to merge into $_GET.
 * @param string $callback Function name.
 * @return void
 */
function mankai_portal_paypal_invoke_return_as_user( $user_id, array $get, $callback ) {
	if ( function_exists( 'mankai_portal_stripe_invoke_return_as_user' ) ) {
		mankai_portal_stripe_invoke_return_as_user( $user_id, $get, $callback );
		return;
	}
	if ( ! is_callable( $callback ) ) {
		return;
	}
	$prev_user                                = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	$GLOBALS['mankai_stripe_webhook_fulfill'] = true;
	$GLOBALS['mankai_paypal_webhook_fulfill'] = true;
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
		unset( $GLOBALS['mankai_stripe_webhook_fulfill'], $GLOBALS['mankai_paypal_webhook_fulfill'] );
	}
}

/**
 * Load the booking module so a webhook can finish a paid booking, the way
 * Stripe's webhook does (mankai_portal_stripe_require_booking_form()).
 *
 * The booking code loads lazily, for the booking page and its AJAX only
 * (src/portal/booking-form-register.php). A webhook is neither, so a PayPal
 * booking capture found no completer and asked PayPal to retry, forever.
 *
 * @return bool Whether mankai_bf_complete_paid_paypal_booking() is available.
 */
function mankai_portal_paypal_webhook_load_booking_completer() {
	if ( ! function_exists( 'mankai_bf_complete_paid_paypal_booking' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
	return function_exists( 'mankai_bf_complete_paid_paypal_booking' );
}

/**
 * Record what a completed PayPal capture paid for, by the order's purpose.
 *
 * @param array $event Full webhook event.
 * @return int|WP_Error Payment post ID or error.
 */
function mankai_portal_paypal_webhook_handle_capture_completed( array $event ) {
	$resource = isset( $event['resource'] ) && is_array( $event['resource'] ) ? $event['resource'] : array();

	$capture_id = isset( $resource['id'] ) ? sanitize_text_field( (string) $resource['id'] ) : '';
	if ( '' === $capture_id ) {
		return new WP_Error( 'skipped', __( 'No capture id in event.', 'mankai-crm' ) );
	}

	// One capture is recorded once: overlapping deliveries of it wait their turn (PayPal sends it again on a 5xx).
	$lock_key = 'pp_wh_cap:' . $capture_id;
	$locked   = function_exists( 'mankai_pi_capture_lock_acquire' );
	if ( $locked && ! mankai_pi_capture_lock_acquire( $lock_key ) ) {
		return new WP_Error( 'busy', __( 'This capture is being recorded right now.', 'mankai-crm' ) );
	}

	try {
		$dedup_key = 'mankai_pp_wh_cap_' . md5( $capture_id );
		if ( get_transient( $dedup_key ) ) {
			return new WP_Error( 'duplicate', __( 'Already processed.', 'mankai-crm' ) );
		}

		if ( function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) && mankai_portal_find_payment_id_by_gateway_transaction_id( $capture_id ) ) {
			return new WP_Error( 'duplicate', __( 'Payment already recorded.', 'mankai-crm' ) );
		}

		$amount_raw = $resource['amount'] ?? array();
		$amount     = isset( $amount_raw['value'] ) ? (float) $amount_raw['value'] : 0.0;
		$currency   = isset( $amount_raw['currency_code'] ) ? strtoupper( sanitize_text_field( (string) $amount_raw['currency_code'] ) ) : '';

		if ( $amount <= 0 || '' === $currency ) {
			return new WP_Error( 'skipped', __( 'Invalid amount.', 'mankai-crm' ) );
		}

		$order_id = '';
		if ( ! empty( $resource['supplementary_data']['related_ids']['order_id'] ) ) {
			$order_id = sanitize_text_field( (string) $resource['supplementary_data']['related_ids']['order_id'] );
		}

		if ( '' === $order_id && function_exists( 'mankai_portal_paypal_get_oauth_context' ) ) {
			$oauth = mankai_portal_paypal_get_oauth_context();
			if ( ! is_wp_error( $oauth ) ) {
				$order_id = mankai_portal_paypal_webhook_find_order_id_from_capture_resource( $oauth, $capture_id );
			}
		}

		if ( '' === $order_id ) {
			mankai_log( 'Mankai CRM: PayPal webhook capture completed but no order id. capture=' . $capture_id );
			mankai_portal_paypal_webhook_flag_unrecorded_capture(
				$capture_id,
				$amount,
				$currency,
				/* translators: %s: the PayPal capture id. */
				sprintf( __( 'PayPal did not say which order capture %s belongs to. Nothing was recorded.', 'mankai-crm' ), $capture_id )
			);
			return new WP_Error( 'skipped', __( 'Could not resolve order.', 'mankai-crm' ) );
		}

		if ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) && mankai_portal_find_payment_id_by_paypal_order_id( $order_id ) ) {
			set_transient( $dedup_key, 1, HOUR_IN_SECONDS );
			return new WP_Error( 'duplicate', __( 'Payment already recorded for order.', 'mankai-crm' ) );
		}

		if ( function_exists( 'mankai_pi_paypal_order_ctx_get' ) ) {
			$pp_ctx    = mankai_pi_paypal_order_ctx_get( $order_id );
			$purpose   = is_array( $pp_ctx ) ? sanitize_key( (string) ( $pp_ctx['purpose'] ?? '' ) ) : '';
			$fulfilled = mankai_portal_paypal_webhook_fulfill_bound_order( $purpose, $pp_ctx, $order_id, $dedup_key, $amount, $currency );
			if ( null !== $fulfilled ) {
				return $fulfilled;
			}
		}

		$entity_id = mankai_portal_paypal_webhook_resolve_entity_from_checkout_order( $order_id );
		$refused   = mankai_portal_paypal_webhook_unbound_refusal( $entity_id, $order_id, $capture_id, $amount, $currency );
		if ( $refused ) {
			return $refused;
		}

		$mismatch = mankai_portal_paypal_webhook_check_entity_currency( $entity_id, $order_id, $currency, $amount );
		if ( null !== $mismatch ) {
			return $mismatch;
		}

		return mankai_portal_paypal_webhook_record_entity_payment( $entity_id, $order_id, $capture_id, $amount, $currency, $dedup_key );
	} finally {
		if ( $locked ) {
			mankai_pi_capture_lock_release( $lock_key );
		}
	}
}

/**
 * Tell the studio about a completed PayPal capture the webhook could not tie to anything it can record.
 *
 * The money moved, and the webhook answers 200 so PayPal does not send the event again, so nothing else would ever
 * say so (the log line is quiet by default). The capture is recorded as an unmatched capture
 * (src/features/payment-integrity/reconciliation.php): one email to the studio per capture id, however often or
 * however many times at once PayPal delivers it, and no replay, since nothing could ever match it by itself.
 *
 * @param string $capture_id PayPal capture id.
 * @param float  $amount     Captured amount.
 * @param string $currency   Captured currency.
 * @param string $note       What could not be matched (ids only).
 * @return string Option name of the new record, or '' when the capture was already recorded.
 */
function mankai_portal_paypal_webhook_flag_unrecorded_capture( $capture_id, $amount, $currency, $note ) {
	if ( ! function_exists( 'mankai_pi_recon_record_unmatched_capture' ) ) {
		return '';
	}
	return mankai_pi_recon_record_unmatched_capture(
		array(
			'gateway'  => 'paypal',
			'txn_id'   => (string) $capture_id,
			'amount'   => (float) $amount,
			'currency' => (string) $currency,
			'note'     => (string) $note,
		)
	);
}

/**
 * Why a capture whose checkout context is gone must not be recorded against the record its order's
 * reference_id names, or null when it may be.
 *
 * The reference_id (project_{id}) comes from the order, not from a context this site stored, so it is
 * only trusted for something a client can actually pay toward: a session that is not phase-billed (a
 * phase-billed parent's balance lives on its phase invoices, which would stay due) or a general invoice.
 * The money was captured either way, so a refused capture is sent to the studio to settle by hand.
 *
 * @param int    $entity_id  Record the reference_id names (0 when none).
 * @param string $order_id   PayPal order id.
 * @param string $capture_id PayPal capture id.
 * @param float  $amount     Captured amount.
 * @param string $currency   Captured currency.
 * @return WP_Error|null 'skipped' (HTTP 200: a redelivery can't change the answer), or null.
 */
function mankai_portal_paypal_webhook_unbound_refusal( $entity_id, $order_id, $capture_id, $amount, $currency ) {
	if ( ! $entity_id ) {
		mankai_log( 'Mankai CRM: PayPal webhook could not map order to entity. order=' . $order_id );
		mankai_portal_paypal_webhook_flag_unrecorded_capture(
			$capture_id,
			$amount,
			$currency,
			/* translators: %s: the PayPal order id. */
			sprintf( __( 'PayPal order %s names no record on this site. Nothing was recorded.', 'mankai-crm' ), $order_id )
		);
		return new WP_Error( 'skipped', __( 'Could not resolve billing entity.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_portal_calc_payment_type' ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return new WP_Error( 'skipped', __( 'Payments module not available.', 'mankai-crm' ) );
	}

	$post_type = get_post_type( $entity_id );
	$session   = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type;
	$phased    = ! function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) || mankai_portal_project_entity_uses_milestone_billing( $entity_id );
	$invoice   = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post_type;
	if ( ( $session && ! $phased ) || $invoice ) {
		return null;
	}

	if ( function_exists( 'mankai_pi_recon_alert_admin' ) ) {
		mankai_pi_recon_alert_admin(
			array(
				'id'       => (string) $capture_id,
				'type'     => 'unbound_capture',
				'gateway'  => 'paypal',
				'txn_id'   => (string) $capture_id,
				'amount'   => (float) $amount,
				'currency' => (string) $currency,
				/* translators: 1: the PayPal order id, 2: the record's number. */
				'note'     => sprintf( __( 'PayPal order %1$s names record #%2$d, which cannot take a payment directly. Nothing was recorded.', 'mankai-crm' ), $order_id, (int) $entity_id ),
			),
			__( 'A PayPal payment arrived for a record that cannot be paid directly. Record it by hand.', 'mankai-crm' )
		);
	}
	return new WP_Error( 'skipped', __( 'Capture names a record that cannot be paid toward.', 'mankai-crm' ) );
}

/**
 * Resolve billing entity ID from Checkout order reference_id (project_{id}).
 *
 * @param string $order_id PayPal order id.
 * @return int 0 if not resolved.
 */
function mankai_portal_paypal_webhook_resolve_entity_from_checkout_order( $order_id ) {
	$order_id = sanitize_text_field( (string) $order_id );
	if ( '' === $order_id || ! function_exists( 'mankai_portal_paypal_get_oauth_context' ) ) {
		return 0;
	}

	$oauth = mankai_portal_paypal_get_oauth_context();
	if ( is_wp_error( $oauth ) ) {
		return 0;
	}

	$order_resp = wp_remote_get(
		$oauth['base_url'] . '/v2/checkout/orders/' . rawurlencode( $order_id ),
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $oauth['access_token'],
				'Content-Type'  => 'application/json',
			),
			'timeout' => 30,
		)
	);

	if ( is_wp_error( $order_resp ) ) {
		return 0;
	}

	$order_json = json_decode( wp_remote_retrieve_body( $order_resp ), true );
	if ( ! is_array( $order_json ) ) {
		return 0;
	}

	$ref_id = isset( $order_json['purchase_units'][0]['reference_id'] )
		? sanitize_text_field( (string) $order_json['purchase_units'][0]['reference_id'] )
		: '';

	if ( preg_match( '/^project_(\d+)$/', $ref_id, $m ) ) {
		$eid = absint( $m[1] );
		if ( ! $eid ) {
			return 0;
		}
		$pt = get_post_type( $eid );
		if ( ! $pt ) {
			return 0;
		}
		$allowed = array();
		if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
			$allowed[] = MANKAI_PORTAL_SESSION_CPT;
		}
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
			$allowed[] = MANKAI_PORTAL_INVOICE_CPT;
		}
		if ( $allowed && in_array( $pt, $allowed, true ) ) {
			return $eid;
		}
	}

	return 0;
}

/**
 * Fallback: GET /v2/payments/captures/{id} and read supplementary_data.related_ids.order_id.
 *
 * @param array  $oauth From mankai_portal_paypal_get_oauth_context().
 * @param string $capture_id Capture id.
 * @return string Order id or empty.
 */
function mankai_portal_paypal_webhook_find_order_id_from_capture_resource( array $oauth, $capture_id ) {
	$capture_id = sanitize_text_field( (string) $capture_id );
	if ( '' === $capture_id ) {
		return '';
	}

	$resp = wp_remote_get(
		$oauth['base_url'] . '/v2/payments/captures/' . rawurlencode( $capture_id ),
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $oauth['access_token'],
				'Content-Type'  => 'application/json',
			),
			'timeout' => 30,
		)
	);

	if ( is_wp_error( $resp ) ) {
		return '';
	}

	$data = json_decode( wp_remote_retrieve_body( $resp ), true );
	if ( ! is_array( $data ) ) {
		return '';
	}

	if ( ! empty( $data['supplementary_data']['related_ids']['order_id'] ) ) {
		return sanitize_text_field( (string) $data['supplementary_data']['related_ids']['order_id'] );
	}

	return '';
}

/**
 * Find the CRM payment for a PayPal refund resource (capture id, then order id).
 *
 * @param string              $capture_id Capture id if resolved.
 * @param array<string,mixed> $resource   PayPal refund resource.
 * @return int Payment post ID or 0.
 */
function mankai_portal_paypal_webhook_find_payment_for_refund( $capture_id, array $resource ) {
	$capture_id = sanitize_text_field( (string) $capture_id );
	if ( $capture_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$payment_id = mankai_portal_find_payment_id_by_gateway_transaction_id( $capture_id );
		if ( $payment_id ) {
			return $payment_id;
		}
	}

	$order_id = '';
	if ( ! empty( $resource['supplementary_data']['related_ids']['order_id'] ) ) {
		$order_id = sanitize_text_field( (string) $resource['supplementary_data']['related_ids']['order_id'] );
	}
	if ( '' === $order_id && isset( $resource['links'] ) && is_array( $resource['links'] ) ) {
		foreach ( $resource['links'] as $link ) {
			if ( ! is_array( $link ) || empty( $link['href'] ) ) {
				continue;
			}
			if ( preg_match( '#/checkout/orders/([A-Za-z0-9\-]+)#', (string) $link['href'], $m ) ) {
				$order_id = sanitize_text_field( $m[1] );
				break;
			}
		}
	}
	if ( '' !== $order_id && function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) ) {
		return (int) mankai_portal_find_payment_id_by_paypal_order_id( $order_id );
	}

	return 0;
}

/**
 * Records a PayPal capture refund on the matching payment.
 *
 * @param array $event Webhook event payload.
 * @return true|WP_Error True when the refund is recorded, or an error.
 */
function mankai_portal_paypal_webhook_handle_capture_refunded( array $event ) {
	$resource = isset( $event['resource'] ) && is_array( $event['resource'] ) ? $event['resource'] : array();

	$refund_id  = isset( $resource['id'] ) ? sanitize_text_field( (string) $resource['id'] ) : '';
	$amount_raw = $resource['amount'] ?? array();
	$amount_val = isset( $amount_raw['value'] ) ? (float) $amount_raw['value'] : 0.0;
	$currency   = isset( $amount_raw['currency_code'] ) ? strtoupper( sanitize_text_field( (string) $amount_raw['currency_code'] ) ) : '';

	if ( '' === $refund_id || $amount_val <= 0 ) {
		return new WP_Error( 'skipped', __( 'Missing refund id or amount.', 'mankai-crm' ) );
	}
	if ( '' === $currency ) {
		return new WP_Error( 'skipped', __( 'Refund is missing currency.', 'mankai-crm' ) );
	}

	$capture_id = '';
	$links      = isset( $resource['links'] ) && is_array( $resource['links'] ) ? $resource['links'] : array();
	foreach ( $links as $link ) {
		if ( isset( $link['rel'] ) && 'up' === $link['rel'] && ! empty( $link['href'] ) ) {
			if ( preg_match( '#/captures/([A-Za-z0-9\-]+)$#', $link['href'], $m ) ) {
				$capture_id = sanitize_text_field( $m[1] );
			}
			break;
		}
	}
	if ( '' === $capture_id && ! empty( $resource['supplementary_data']['related_ids']['capture_id'] ) ) {
		$capture_id = sanitize_text_field( (string) $resource['supplementary_data']['related_ids']['capture_id'] );
	}

	$payment_id = mankai_portal_paypal_webhook_find_payment_for_refund( $capture_id, $resource );
	if ( ! $payment_id && function_exists( 'mankai_gc_claw_back_purchase' ) && mankai_gc_find_purchase_by_txn_id( $capture_id ) ) {
		return mankai_gc_claw_back_purchase( $capture_id, $amount_val, $refund_id, $currency ); // A gift-card purchase has a card, not a payment record.
	}
	if ( ! $payment_id ) {
		mankai_log( 'Mankai CRM: PayPal refund webhook no matching payment. capture=' . $capture_id . ' refund=' . $refund_id );
		return new WP_Error( 'busy', __( 'No matching payment found for this refund yet.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'mankai_portal_paypal_refunds_record_local' ) ) {
		return new WP_Error( 'skipped', __( 'Payments module not available.', 'mankai-crm' ) );
	}

	$recorded = mankai_portal_paypal_refunds_record_local( $payment_id, $amount_val, $refund_id, 0, 'webhook:' . $refund_id, $currency );
	if ( true === $recorded ) {
		return true;
	}
	if ( is_wp_error( $recorded ) ) {
		if ( 'invalid' === $recorded->get_error_code() ) {
			return new WP_Error( 'skipped', $recorded->get_error_message() );
		}
		return $recorded;
	}

	return new WP_Error( 'busy', __( 'Could not save the refund on this payment.', 'mankai-crm' ) );
}
