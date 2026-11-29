<?php
/**
 * The call to Stripe's REST API, and the checks on an address or an id before it goes into one.
 *
 * A Checkout Session id comes back to the site in the browser's address (cp_stripe_session) and is
 * put into the path of a request that carries the studio's secret key. Nothing from an address
 * may reach that path unchecked: a "../" or a "?" in it would steer the request to another Stripe
 * endpoint. mankai_portal_stripe_checkout_session_id() takes the id from the address, and
 * mankai_portal_stripe_api_request() refuses any endpoint that isn't plain path segments (a query
 * string after "?" is allowed, a fragment is not).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Checkout Session id as Stripe writes it (cs_test_..., cs_live_...), or '' for anything else.
 *
 * @param mixed $raw Text from an address or a stored value.
 * @return string
 */
function mankai_portal_stripe_checkout_session_id( $raw ) {
	$id = is_string( $raw ) ? trim( $raw ) : '';
	return preg_match( '/^cs_[A-Za-z0-9_]{1,250}$/', $id ) ? $id : '';
}

/**
 * Whether an endpoint is plain path segments under /v1/, optionally followed by a query string.
 *
 * @param string $endpoint Relative path, e.g. checkout/sessions/cs_test_x or refunds?payment_intent=pi_x.
 * @return bool
 */
function mankai_portal_stripe_endpoint_is_safe( $endpoint ) {
	$parts = explode( '?', ltrim( (string) $endpoint, '/' ), 2 );
	if ( ! preg_match( '#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#', $parts[0] ) ) {
		return false;
	}
	return ! isset( $parts[1] ) || ! preg_match( '/[#\s\x5c]/', $parts[1] );
}

/**
 * Call Stripe REST API (server-side only; secret key never logged).
 *
 * @param string               $endpoint      Relative path under https://api.stripe.com/v1/.
 * @param array<string,string> $body          Form body (application/x-www-form-urlencoded).
 * @param string               $method        HTTP method.
 * @param array<string,string> $extra_headers Optional headers (e.g. Idempotency-Key for refunds).
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_stripe_api_request( $endpoint, $body = array(), $method = 'POST', $extra_headers = array() ) {
	if ( ! mankai_portal_stripe_endpoint_is_safe( $endpoint ) ) {
		return new WP_Error( 'stripe_bad_endpoint', __( 'Invalid Stripe request.', 'mankai-crm' ) );
	}

	$sk = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_SK );
	if ( ! $sk ) {
		return new WP_Error( 'stripe_no_key', __( 'Stripe secret key is not configured.', 'mankai-crm' ) );
	}

	$headers = array(
		'Authorization' => 'Bearer ' . $sk,
		'Content-Type'  => 'application/x-www-form-urlencoded',
	);
	if ( is_array( $extra_headers ) && isset( $extra_headers['Idempotency-Key'] ) && '' !== (string) $extra_headers['Idempotency-Key'] ) {
		$headers['Idempotency-Key'] = sanitize_text_field( (string) $extra_headers['Idempotency-Key'] );
	}

	$args = array(
		'method'  => $method,
		'headers' => $headers,
		'timeout' => 30,
	);

	if ( 'POST' === $method && ! empty( $body ) ) {
		$args['body'] = $body;
	}

	$response = wp_remote_request( 'https://api.stripe.com/v1/' . ltrim( $endpoint, '/' ), $args );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( $code >= 400 ) {
		$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( /* translators: %d: the HTTP status code Stripe answered with */ __( 'Stripe API error (HTTP %d)', 'mankai-crm' ), $code );
		return new WP_Error( 'stripe_api_error', $msg, $data );
	}

	return $data;
}
