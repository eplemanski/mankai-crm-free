<?php
/**
 * System Health - live integration connectivity tests.
 *
 * These are the ONLY place the plugin makes an outbound integration call on
 * demand (explicit "Test connection" button on the System Health page). Page
 * loads never call these - see renderer.php (button-gated AJAX only).
 *
 * Every test is wrapped so a connection error / timeout / auth failure becomes a
 * structured ['ok' => bool, 'message' => string] result, never a fatal. Pairs
 * with the graceful transports (Stripe/PayPal use wp_remote_*, SMTP try/catch,
 * SMTP) so portal actions degrade instead of white-screening.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrations that expose a live "Test connection" affordance.
 *
 * Keys match the integration check ids in health.php (stripe|paypal|smtp).
 *
 * @return array<string,string> key => human label.
 */
function mankai_portal_health_testable_integrations() {
	return array(
		'stripe' => __( 'Stripe', 'mankai-crm' ),
		'paypal' => __( 'PayPal', 'mankai-crm' ),
		'smtp'   => __( 'Email sending (SMTP)', 'mankai-crm' ),
	);
}

/**
 * Run a single live connectivity test.
 *
 * Makes exactly one outbound call for the requested integration and reports the
 * outcome. Any thrown error is caught and returned as a failed result.
 *
 * @param string $which stripe|paypal|smtp.
 * @return array{ok:bool,message:string}
 */
function mankai_portal_health_test_connection( $which ) {
	$which = sanitize_key( (string) $which );

	try {
		switch ( $which ) {
			case 'stripe':
				return mankai_portal_health_test_stripe();
			case 'paypal':
				return mankai_portal_health_test_paypal();
			case 'smtp':
				return mankai_portal_health_test_smtp();
			default:
				return array(
					'ok'      => false,
					'message' => __( 'Unknown integration.', 'mankai-crm' ),
				);
		}
	} catch ( \Throwable $e ) {
		return array(
			'ok'      => false,
			'message' => sprintf(
				/* translators: %s: exception message */
				__( 'Test failed: %s', 'mankai-crm' ),
				$e->getMessage()
			),
		);
	}
}

/**
 * Stripe: ping the balance endpoint with the stored secret key.
 *
 * @return array{ok:bool,message:string}
 */
function mankai_portal_health_test_stripe() {
	if ( ! function_exists( 'mankai_portal_stripe_is_configured' ) || ! mankai_portal_stripe_is_configured() ) {
		return array(
			'ok'      => false,
			'message' => __( "Stripe isn't connected - add your keys in Settings.", 'mankai-crm' ),
		);
	}

	$resp = mankai_portal_stripe_api_request( 'balance', array(), 'GET' );

	if ( is_wp_error( $resp ) ) {
		return array(
			'ok'      => false,
			'message' => $resp->get_error_message(),
		);
	}

	if ( ! is_array( $resp ) || ( $resp['object'] ?? '' ) !== 'balance' ) {
		return array(
			'ok'      => false,
			'message' => __( 'Unexpected response from Stripe.', 'mankai-crm' ),
		);
	}

	return array(
		'ok'      => true,
		'message' => __( 'Connected. Live balance retrieved.', 'mankai-crm' ),
	);
}

/**
 * PayPal: request an OAuth token with the stored client credentials.
 *
 * @return array{ok:bool,message:string}
 */
function mankai_portal_health_test_paypal() {
	$client = (string) get_option( 'mankai_portal_paypal_client_id', '' );
	$secret = (string) mankai_portal_gateway_secret_get( 'mankai_portal_paypal_secret' );
	$mode   = (string) get_option( 'mankai_portal_paypal_mode', 'sandbox' );

	if ( '' === $client || '' === $secret ) {
		return array(
			'ok'      => false,
			'message' => __( "PayPal isn't connected - add your client ID and secret in Settings.", 'mankai-crm' ),
		);
	}

	$base_url = ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';

	$resp = wp_remote_post(
		$base_url . '/v1/oauth2/token',
		array(
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $client . ':' . $secret ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => 'grant_type=client_credentials',
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $resp ) ) {
		return array(
			'ok'      => false,
			'message' => $resp->get_error_message(),
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = json_decode( wp_remote_retrieve_body( $resp ), true );

	if ( $code >= 400 || empty( $body['access_token'] ) ) {
		$detail = '';
		if ( is_array( $body ) ) {
			$detail = (string) ( $body['error_description'] ?? $body['error'] ?? '' );
		}
		return array(
			'ok'      => false,
			'message' => '' !== $detail
				? $detail
				: sprintf(
					/* translators: %d: HTTP status code */
					__( 'PayPal authentication failed (HTTP %d).', 'mankai-crm' ),
					$code
				),
		);
	}

	$site_currency = function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : '';
	if ( '' !== $site_currency
		&& function_exists( 'mankai_portal_gateway_paypal_currency_supported' )
		&& ! mankai_portal_gateway_paypal_currency_supported( $site_currency )
		&& ! ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) ) {
		return array(
			'ok'      => false,
			'message' => sprintf(
				/* translators: 1: mode label, 2: ISO currency code */
				__( 'Authenticated (%1$s), but PayPal does not accept payments in %2$s - clients will not be able to pay by PayPal. Switch the site currency to one PayPal supports or use Stripe.', 'mankai-crm' ),
				'live' === $mode ? __( 'live', 'mankai-crm' ) : __( 'sandbox', 'mankai-crm' ),
				strtoupper( $site_currency )
			),
		);
	}

	return array(
		'ok'      => true,
		'message' => sprintf(
			/* translators: %s: PayPal mode (live/sandbox) */
			__( 'Authenticated (%s). Access token issued.', 'mankai-crm' ),
			'live' === $mode ? 'live' : 'sandbox'
		),
	);
}

/**
 * SMTP: connect, optionally STARTTLS, and authenticate (no message is sent).
 *
 * @return array{ok:bool,message:string}
 */
function mankai_portal_health_test_smtp() {
	$status = mankai_mail_delivery_status();
	if ( 'plugin' === $status['mode'] ) {
		return array(
			'ok'      => true,
			/* translators: %s: mail plugin name. */
			'message' => sprintf( __( 'Email is sent by %s. Send a test email in Settings > Email delivery to check it.', 'mankai-crm' ), $status['plugin']['label'] ),
		);
	}
	if ( 'account' !== $status['mode'] ) {
		return array(
			'ok'      => false,
			'message' => __( 'No mail plugin is set up. Set up FluentSMTP: Settings > Email delivery shows how.', 'mankai-crm' ),
		);
	}
	$settings = mankai_mail_get_settings();

	$host = (string) ( $settings['smtp_host'] ?? '' );
	$user = (string) ( $settings['smtp_username'] ?? '' );
	$pass = (string) ( $settings['smtp_password'] ?? '' );
	$port = absint( $settings['smtp_port'] ?? 587 );
	$enc  = (string) ( $settings['smtp_encryption'] ?? 'tls' );

	if ( '' === $host || '' === $user || '' === $pass ) {
		return array(
			'ok'      => false,
			'message' => __( 'The CRM’s sending account is missing its username or password. Set up FluentSMTP with the same account: Settings > Email delivery shows how.', 'mankai-crm' ),
		);
	}

	if ( ! class_exists( 'PHPMailer\\PHPMailer\\SMTP' ) ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
	}

	$smtp          = new \PHPMailer\PHPMailer\SMTP();
	$smtp->Timeout = 15; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.

	$conn_host = ( 'ssl' === $enc ) ? 'ssl://' . $host : $host;
	// SEC-005: the health probe must reflect production TLS policy.
	$options = function_exists( 'mankai_mail_smtp_stream_options' )
		? mankai_mail_smtp_stream_options()
		: array(
			'ssl' => array(
				'verify_peer'       => true,
				'verify_peer_name'  => true,
				'allow_self_signed' => false,
			),
		);

	$ehlo = wp_parse_url( home_url(), PHP_URL_HOST );
	$ehlo = $ehlo ? $ehlo : 'localhost';

	try {
		if ( ! $smtp->connect( $conn_host, $port, 15, $options ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Could not connect to the SMTP server. Check host and port.', 'mankai-crm' ),
			);
		}
		if ( ! $smtp->hello( $ehlo ) ) {
			$smtp->quit();
			return array(
				'ok'      => false,
				'message' => __( 'SMTP server did not respond to greeting.', 'mankai-crm' ),
			);
		}
		if ( 'tls' === $enc ) {
			if ( ! $smtp->startTLS() ) {
				$smtp->quit();
				return array(
					'ok'      => false,
					'message' => __( 'Could not start TLS encryption.', 'mankai-crm' ),
				);
			}
			$smtp->hello( $ehlo );
		}
		if ( ! $smtp->authenticate( $user, $pass ) ) {
			$smtp->quit();
			return array(
				'ok'      => false,
				'message' => __( 'SMTP authentication failed. Check username and password.', 'mankai-crm' ),
			);
		}
		$smtp->quit();
	} catch ( \Throwable $e ) {
		return array(
			'ok'      => false,
			'message' => $e->getMessage(),
		);
	}

	return array(
		'ok'      => true,
		'message' => __( 'Connected and authenticated. Outgoing mail is ready.', 'mankai-crm' ),
	);
}


/**
 * AJAX: run a single integration test on explicit user request.
 *
 * Gated to manage_options + nonce. Returns the structured result as JSON; a
 * failed connection is still a successful AJAX response (the test "worked").
 *
 * @return void
 */
function mankai_portal_ajax_health_test_connection() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	$nonce = isset( $_POST['_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'mankai_portal_health_test' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
	}

	$which = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : '';
	if ( ! array_key_exists( $which, mankai_portal_health_testable_integrations() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unknown integration.', 'mankai-crm' ) ), 400 );
	}

	$result = mankai_portal_health_test_connection( $which );

	wp_send_json_success(
		array(
			'ok'      => ! empty( $result['ok'] ),
			'message' => (string) ( $result['message'] ?? '' ),
		)
	);
}
add_action( 'wp_ajax_mankai_portal_health_test_connection', 'mankai_portal_ajax_health_test_connection' );

// Audit B5-24: the per-job Retry handler. Required here, not from the lazy
// renderer, because admin-post.php requests never route to it.
require_once __DIR__ . '/job-retry.php';
