<?php
/**
 * Guided chat visitor session: a signed token, rate limits and the answers a public route gives.
 *
 * The guided chat needs no cookie and creates no conversation. `bootstrap` hands the page a token (a random
 * visitor id, signed, valid a few hours); every other public route must send it back. That ties each request
 * to a page that loaded the chat, gives the rate limits and the one-hold-per-visitor rule something to count,
 * and lets the routes stay open to visitors without a login.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Seconds a visitor token stays valid. */
if ( ! defined( 'MANKAI_GCHAT_TOKEN_TTL' ) ) {
	define( 'MANKAI_GCHAT_TOKEN_TTL', 4 * HOUR_IN_SECONDS );
}

/**
 * Signs a payload: base64url(json) . '.' . hmac.
 *
 * @param array<string,mixed> $payload Payload.
 * @return string
 */
function mankai_gchat_sign( array $payload ) {
	$body = rtrim( strtr( base64_encode( (string) wp_json_encode( $payload ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe token body, not obfuscation.
	return $body . '.' . hash_hmac( 'sha256', $body, 'mankai-gchat|' . wp_salt( 'auth' ) );
}

/**
 * Opens a signed payload.
 *
 * @param string $token Token from mankai_gchat_sign().
 * @return array<string,mixed>|null Null when the signature is wrong, the token is malformed or it has expired.
 */
function mankai_gchat_unsign( $token ) {
	$parts = explode( '.', (string) $token );
	if ( 2 !== count( $parts ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $parts[0] ) ) {
		return null;
	}
	$expect = hash_hmac( 'sha256', $parts[0], 'mankai-gchat|' . wp_salt( 'auth' ) );
	if ( ! hash_equals( $expect, $parts[1] ) ) {
		return null;
	}
	$payload = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ), true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL-safe token body, not obfuscation.
	if ( ! is_array( $payload ) || (int) ( $payload['e'] ?? 0 ) < time() ) {
		return null;
	}
	return $payload;
}

/**
 * A new visitor token.
 *
 * @return string
 */
function mankai_gchat_issue_token() {
	return mankai_gchat_sign(
		array(
			's' => substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 20 ),
			'i' => time(),
			'e' => time() + MANKAI_GCHAT_TOKEN_TTL,
		)
	);
}

/**
 * Seconds since a token was handed out.
 *
 * @param string $token Token a route received.
 * @return int Zero when the token is not valid.
 */
function mankai_gchat_token_age( $token ) {
	$payload = mankai_gchat_unsign( $token );
	return is_array( $payload ) ? max( 0, time() - (int) ( $payload['i'] ?? 0 ) ) : 0;
}

/**
 * The visitor id inside a token.
 *
 * @param string $token Token a route received.
 * @return string Empty when the token is not valid.
 */
function mankai_gchat_token_sid( $token ) {
	$payload = mankai_gchat_unsign( $token );
	$sid     = is_array( $payload ) ? (string) ( $payload['s'] ?? '' ) : '';
	return preg_match( '/^[a-f0-9]{20}$/', $sid ) ? $sid : '';
}

/**
 * One request parameter, from a JSON body, a form body or the query string.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $key     Parameter name.
 * @return mixed|null
 */
function mankai_gchat_param( $request, $key ) {
	$json = $request->get_json_params();
	if ( is_array( $json ) && array_key_exists( $key, $json ) ) {
		return $json[ $key ];
	}
	return $request->get_param( $key );
}

/**
 * One request parameter as text: a string or number, or an empty string for anything else (a list or an object sent
 * where text belongs is not text, and must not reach a function that expects a string).
 *
 * @param WP_REST_Request $request Request.
 * @param string          $key     Parameter name.
 * @return string
 */
function mankai_gchat_text( $request, $key ) {
	$value = mankai_gchat_param( $request, $key );
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * The chat token a request carries: the X-Mankai-Gchat-Token header (how the chat sends it on a GET, so it stays out
 * of addresses that logs, proxies and analytics keep), else the body or query parameter older pages still send.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function mankai_gchat_request_token( $request ) {
	$header = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'x_mankai_gchat_token' ) : '';
	return '' !== $header ? $header : mankai_gchat_text( $request, 'token' );
}

/**
 * Counts one hit against a visitor budget (the address and the visitor id).
 *
 * @param string $action Budget name.
 * @param string $sid    Visitor id (may be empty).
 * @param int    $max    Hits per window.
 * @param int    $window Window in seconds.
 * @return bool True when the hit is allowed.
 */
function mankai_gchat_rate_ok( $action, $sid, $max, $window ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return true;
	}
	$keys = array( mankai_pi_client_ip() );
	if ( '' !== (string) $sid ) {
		$keys[] = (string) $sid;
	}
	return true === mankai_pi_rate_limit( 'gchat_' . $action, $keys, (int) $max, (int) $window );
}

/**
 * Transient name of an address-only budget.
 *
 * @param string $action Budget name.
 * @return string
 */
function mankai_gchat_budget_key( $action ) {
	$ip = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	return 'mankai_gchat_b_' . sanitize_key( (string) $action ) . '_' . md5( strtolower( $ip ) );
}

/**
 * Reserves one use of an address budget, counting only what the caller goes on to do: the check and the count are one
 * step under a lock, and mankai_gchat_budget_give_back() returns the use when the action did not happen (a refused
 * hold is not a hold). Unlike a request budget, a request that fails never costs anything.
 *
 * @param string $action Budget name.
 * @param int    $max    Uses allowed in the window.
 * @param int    $window Window in seconds.
 * @return bool True when the use was reserved.
 */
function mankai_gchat_budget_take( $action, $max, $window ) {
	$key  = mankai_gchat_budget_key( $action );
	$lock = 'gchat_budget|' . $key;
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, 5 ) ) {
		return false;
	}
	try {
		if ( function_exists( 'mankai_portal_option_cache_forget' ) ) {
			mankai_portal_option_cache_forget( '_transient_' . $key );
			mankai_portal_option_cache_forget( '_transient_timeout_' . $key );
		}
		$state = get_transient( $key );
		$now   = time();
		$state = ( is_array( $state ) && (int) ( $state['r'] ?? 0 ) > $now ) ? $state : array(
			'c' => 0,
			'r' => $now + (int) $window,
		);
		if ( (int) $state['c'] >= (int) $max ) {
			return false;
		}
		++$state['c'];
		set_transient( $key, $state, max( 1, (int) $state['r'] - $now ) );
		return true;
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * Returns a use reserved by mankai_gchat_budget_take().
 *
 * @param string $action Budget name.
 * @return void
 */
function mankai_gchat_budget_give_back( $action ) {
	$key   = mankai_gchat_budget_key( $action );
	$state = get_transient( $key );
	if ( is_array( $state ) && (int) ( $state['c'] ?? 0 ) > 0 ) {
		--$state['c'];
		set_transient( $key, $state, max( 1, (int) $state['r'] - time() ) );
	}
}

/**
 * The answer for a failed public request.
 *
 * @param string $code    Short code the page reacts to (rate, token, closed, invalid, taken, limit, offline).
 * @param string $message Plain words the visitor may read.
 * @param int    $status  HTTP status.
 * @param array  $extra   More fields for the page.
 * @return WP_REST_Response
 */
function mankai_gchat_fail( $code, $message, $status = 400, array $extra = array() ) {
	$response = new WP_REST_Response(
		array_merge(
			array(
				'ok'      => false,
				'code'    => $code,
				'message' => $message,
			),
			$extra
		),
		$status
	);
	// Like mankai_gchat_ok(): no cache or proxy keeps an answer to a request that carries a visitor's token.
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/**
 * The answer for a request that worked.
 *
 * @param array<string,mixed> $data Fields for the page.
 * @return WP_REST_Response
 */
function mankai_gchat_ok( array $data ) {
	$response = new WP_REST_Response( array_merge( array( 'ok' => true ), $data ), 200 );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/**
 * Checks a public request before its route runs: the chat is on, the token is good and the visitor is inside
 * their budget. A write must also come from this site.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $action  Budget name for the rate limit.
 * @param int             $max     Hits per window.
 * @param int             $window  Window in seconds.
 * @param bool            $write   True for a request that changes something.
 * @param string          $topic   The topic the route belongs to (mankai_gchat_topic_keys()); a route of a topic that is switched off, or has no data, answers nothing.
 * @return string|WP_REST_Response The visitor id, or the response that ends the request.
 */
function mankai_gchat_gate( $request, $action, $max, $window, $write = false, $topic = '' ) {
	if ( ! mankai_gchat_is_live() ) {
		return mankai_gchat_fail( 'closed', __( 'The chat is not available.', 'mankai-crm' ), 403 );
	}
	if ( '' !== $topic && ! mankai_gchat_topic_enabled( $topic ) ) {
		return mankai_gchat_fail( 'off', __( 'I cannot help with that here.', 'mankai-crm' ), 404 );
	}
	if ( $write && function_exists( 'mankai_conv_request_origin_ok' ) && ! mankai_conv_request_origin_ok() ) {
		return mankai_gchat_fail( 'origin', __( 'That request did not come from this site.', 'mankai-crm' ), 403 );
	}
	$sid = mankai_gchat_token_sid( mankai_gchat_request_token( $request ) );
	if ( '' === $sid ) {
		return mankai_gchat_fail( 'token', __( 'Please close the chat and open it again.', 'mankai-crm' ), 403 );
	}
	if ( ! mankai_gchat_rate_ok( $action, $sid, $max, $window ) ) {
		return mankai_gchat_fail( 'rate', __( 'Please wait a moment, then try again.', 'mankai-crm' ), 429 );
	}
	return $sid;
}

/**
 * Whether the public chat is on: the studio's bubble is switched on and so is the guided chat.
 *
 * @return bool
 */
function mankai_gchat_is_live() {
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	return ! empty( $settings['widget_enabled'] ) && mankai_gchat_enabled();
}
