<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/bill-pay-paypal-finalize.php';

// Payment-integrity (PayPal binding + verified capture + reconciliation).
if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/features/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/features/payment-integrity/loader.php';
}

/**
 * Wrap billing HTML in the portal shell on the billing route.
 *
 * The account-wide payment history this used to append was a Projects-only
 * surface; clients reach the same rows through Transactions.
 *
 * @param string $html      Inner HTML.
 * @param int    $user_id   Current user.
 * @param int    $entity_id Entity the page is about, for the shell trail.
 * @return string
 */
function mankai_portal_wrap_bill_pay_with_client_history( $html, $user_id, $entity_id = 0 ) {
	unset( $user_id );
	$entity_id = absint( $entity_id );

	return mankai_portal_wrap_portal( $html, $entity_id, 'billing' );
}

/**
 * PayPal REST API OAuth2 + base URL (sandbox vs live). Never logs secrets.
 *
 * The secret is stored sealed (gateway-secrets.php) and must be read through
 * mankai_portal_gateway_secret_get(); a raw option read hands PayPal the ciphertext.
 *
 * @return array{base_url:string,access_token:string,mode:string}|WP_Error
 */
function mankai_portal_paypal_get_oauth_context() {
	$client_id = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
	$secret    = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_PAYPAL_SECRET );
	$mode      = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
	$mode      = in_array( $mode, array( 'live', 'sandbox' ), true ) ? $mode : 'sandbox';
	if ( '' === $client_id || '' === $secret ) {
		return new WP_Error( 'paypal_no_creds', __( 'PayPal is not configured.', 'mankai-crm' ) );
	}
	$base_url = ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';

	$token_response = wp_remote_post(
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

	if ( is_wp_error( $token_response ) ) {
		return new WP_Error( 'paypal_connect', __( 'Could not connect to PayPal.', 'mankai-crm' ) );
	}

	$token_body   = json_decode( wp_remote_retrieve_body( $token_response ), true );
	$access_token = isset( $token_body['access_token'] ) ? $token_body['access_token'] : '';
	if ( ! $access_token ) {
		return new WP_Error( 'paypal_auth', __( 'PayPal authentication failed.', 'mankai-crm' ) );
	}

	return array(
		'base_url'     => $base_url,
		'access_token' => $access_token,
		'mode'         => $mode,
	);
}

/**
 * Whether a PI PayPal order context may finalize bill-pay for this request (LB-002).
 *
 * Fail closed: missing ctx, wrong purpose, wrong entity, or wrong user.
 *
 * @param array|null $ctx        From mankai_pi_paypal_order_ctx_get().
 * @param int        $project_id URL/POST project id.
 * @param int        $user_id    Current user id.
 * @return true|WP_Error
 */
function mankai_portal_billpay_paypal_assert_ctx_for_request( $ctx, $project_id, $user_id ) {
	$project_id = absint( $project_id );
	$user_id    = absint( $user_id );
	if ( ! is_array( $ctx ) ) {
		return new WP_Error(
			'cp_billpay_pp_unbound',
			__( 'This payment could not be matched to your checkout (it may have expired). You have not been charged. Please try again from Billing.', 'mankai-crm' )
		);
	}
	if ( 'bill_pay' !== sanitize_key( (string) ( $ctx['purpose'] ?? '' ) ) ) {
		return new WP_Error(
			'cp_billpay_pp_purpose',
			__( 'This payment belongs to a different checkout. You have not been charged for this request.', 'mankai-crm' )
		);
	}
	if ( absint( $ctx['project_id'] ?? 0 ) !== $project_id || ! $project_id ) {
		return new WP_Error(
			'cp_billpay_pp_entity',
			__( 'Payment could not be matched to this billing record. Please open Billing and try again.', 'mankai-crm' )
		);
	}
	$ctx_user = absint( $ctx['user_id'] ?? 0 );
	if ( $ctx_user && $ctx_user !== $user_id ) {
		return new WP_Error(
			'cp_billpay_pp_user',
			__( 'Payment could not be matched to this billing record. Please open Billing and try again.', 'mankai-crm' )
		);
	}
	if ( (float) ( $ctx['amount'] ?? 0 ) <= 0 || '' === strtoupper( (string) ( $ctx['currency'] ?? '' ) ) ) {
		return new WP_Error(
			'cp_billpay_pp_ctx_money',
			__( 'Payment could not be verified. Please open Billing and try again.', 'mankai-crm' )
		);
	}
	return true;
}

/**
 * Queue durable payment_record reconciliation after gateway success + local insert failure (I7).
 *
 * @param string              $txn_id   Capture id.
 * @param float               $amount   Verified amount.
 * @param string              $currency ISO currency.
 * @param array<string,mixed> $recipe   Replay recipe.
 * @param string              $note     Audit note.
 * @return string Event id or empty.
 */
function mankai_portal_billpay_paypal_enqueue_persist_failure( $txn_id, $amount, $currency, array $recipe, $note = '' ) {
	if ( ! function_exists( 'mankai_pi_recon_enqueue' ) ) {
		return '';
	}
	return (string) mankai_pi_recon_enqueue(
		array(
			'type'     => 'payment_record',
			'gateway'  => 'paypal',
			'txn_id'   => sanitize_text_field( (string) $txn_id ),
			'amount'   => (float) $amount,
			'currency' => strtoupper( sanitize_text_field( (string) $currency ) ),
			'recipe'   => $recipe,
			'note'     => (string) $note,
		)
	);
}

/**
 * Stable finalize-claim key for a bill-pay PayPal order.
 *
 * @param string $order_id PayPal order id.
 * @return string
 */
function mankai_portal_billpay_paypal_finalize_lock_key( $order_id ) {
	return 'billpay_pp:' . sanitize_text_field( (string) $order_id );
}

/**
 * Idempotent success when this PayPal order is already on the ledger.
 *
 * @param string $order_id   PayPal order id.
 * @param int    $project_id Entity id.
 * @param string $txn_id     Optional capture id.
 * @return array{success:bool,message:string,project_id:int,txn_id?:string}
 */
function mankai_portal_billpay_paypal_already_recorded( $order_id, $project_id, $txn_id = '' ) {
	$dedup_capture_key = '_mankai_paypal_capture_' . md5( sanitize_text_field( (string) $order_id ) );
	set_transient( $dedup_capture_key, 1, HOUR_IN_SECONDS );
	delete_transient( 'mankai_pp_order_' . sanitize_text_field( (string) $order_id ) );
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( (int) $project_id );
	}
	$out = array(
		'success'    => true,
		'message'    => __( 'This payment is already on your account.', 'mankai-crm' ),
		'project_id' => (int) $project_id,
	);
	if ( '' !== $txn_id ) {
		$out['txn_id'] = sanitize_text_field( (string) $txn_id );
	}
	return $out;
}

/**
 * Verified bill-pay PayPal capture + durable payment commit (LB-002).
 *
 * Shared by browser return, AJAX capture, and the PayPal webhook — no path may be weaker.
 *
 * @param string $order_id   PayPal order id.
 * @param int    $project_id Entity id from the request.
 * @param int    $user_id    Current user id.
 * @return array{success?:bool,error?:string,message?:string,txn_id?:string,project_id?:int,payment_id?:int}
 */
function mankai_portal_billpay_paypal_finalize_verified( $order_id, $project_id, $user_id ) {
	$order_id   = sanitize_text_field( (string) $order_id );
	$project_id = absint( $project_id );
	$user_id    = absint( $user_id );

	if ( ! $order_id || ! $project_id || ! $user_id ) {
		return array( 'error' => __( 'Something went wrong with the payment link. Please open Billing and try again.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'mankai_pi_paypal_capture_order_verified' ) || ! function_exists( 'mankai_pi_paypal_order_ctx_get' ) ) {
		return array( 'error' => __( 'Payment verification is unavailable. Please contact us.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'mankai_portal_user_can_pay_toward_entity' ) || ! mankai_portal_user_can_pay_toward_entity( $user_id, $project_id ) ) {
		return array( 'error' => __( 'You do not have access to this billing record.', 'mankai-crm' ) );
	}

	// Replay/idempotency before binding: after a successful commit the PI ctx is
	// deleted, so duplicate callbacks must short-circuit here.
	$dedup_capture_key = '_mankai_paypal_capture_' . md5( $order_id );
	if ( get_transient( $dedup_capture_key ) ) {
		delete_transient( 'mankai_pp_order_' . $order_id );
		return array(
			'success'    => true,
			'message'    => __( 'This payment is already on your account.', 'mankai-crm' ),
			'project_id' => $project_id,
		);
	}

	if ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) && mankai_portal_find_payment_id_by_paypal_order_id( $order_id ) ) {
		return mankai_portal_billpay_paypal_already_recorded( $order_id, $project_id );
	}

	$lock_key = mankai_portal_billpay_paypal_finalize_lock_key( $order_id );
	if ( ! function_exists( 'mankai_pi_capture_lock_acquire' ) || ! mankai_pi_capture_lock_acquire( $lock_key ) ) {
		if ( get_transient( $dedup_capture_key ) || ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) && mankai_portal_find_payment_id_by_paypal_order_id( $order_id ) ) ) {
			return mankai_portal_billpay_paypal_already_recorded( $order_id, $project_id );
		}
		return array(
			'error' => __( 'Payment is being finalized. Please refresh this page in a moment.', 'mankai-crm' ),
		);
	}

	try {
		return mankai_portal_billpay_paypal_finalize_locked( $order_id, $project_id, $user_id, $dedup_capture_key );
	} finally {
		if ( function_exists( 'mankai_pi_capture_lock_release' ) ) {
			mankai_pi_capture_lock_release( $lock_key );
		}
	}
}

/**
 * Captures a PayPal return when the billing query arguments are present.
 *
 * @return array|null Capture result, an error array, or null when this is not a PayPal return.
 */
function mankai_portal_maybe_capture_paypal_return() {
	if ( ! mankai_request_get_filled( 'cp_pp_capture' ) || ! mankai_request_get_filled( 'token' ) || ! mankai_request_get_filled( 'cp_pp_project' ) ) {
		return null;
	}
	if ( ! is_user_logged_in() ) {
		return array( 'error' => __( 'Please sign in to complete your payment.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$project_id = mankai_request_get_int( 'cp_pp_project' );
	$order_id   = mankai_request_get_text( 'token' );

	if ( ! $project_id || ! $order_id ) {
		return array( 'error' => __( 'Something went wrong with the payment link. Please open Billing and try again.', 'mankai-crm' ) );
	}

	return mankai_portal_billpay_paypal_finalize_verified( $order_id, $project_id, $user_id );
}

/**
 * The pay panel's Pay button: queues assets/js/portal-bill-pay-gateway.js (the amount check, then a Stripe
 * checkout or a PayPal order and the redirect) with its values as window.mankaiBillPayGateway. Returns what
 * prints in place: nothing on a page load (the script prints in the footer, once), the script tags when
 * the page is rendered over AJAX or REST. Until sweep 3 this returned the same code as an inline script.
 *
 * @param string $ajax_url admin-ajax URL.
 * @param string $nonce    The pay nonce.
 * @param string $gateway  'stripe' or 'paypal'.
 * @param string $currency Currency code (symbol and decimals).
 * @return string
 */
function mankai_portal_billing_gateway_js( $ajax_url, $nonce, $gateway = 'paypal', $currency = '' ) {
	$is_stripe = ( 'stripe' === $gateway );
	// Minor-unit scale for the amount field: a zero-decimal currency must not send fractions or print a
	// bogus ".00". The per-form data attribute wins (two entities in different currencies can render on
	// one page); this is the fallback.
	$data = array(
		'ajaxUrl'              => $ajax_url,
		'nonce'                => $nonce,
		'ajaxAction'           => $is_stripe ? 'mankai_portal_stripe_create_checkout' : 'mankai_portal_paypal_create_order',
		'redirectKey'          => $is_stripe ? 'checkout_url' : 'approve_url',
		'btnLabel'             => $is_stripe ? __( 'Pay via Stripe', 'mankai-crm' ) : __( 'Pay via PayPal', 'mankai-crm' ),
		'redirectMsg'          => $is_stripe ? __( 'Redirecting to Stripe…', 'mankai-crm' ) : __( 'Redirecting to PayPal…', 'mankai-crm' ),
		'currSym'              => function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$',
		'minorDecimalsDefault' => function_exists( 'mankai_portal_money_decimals' ) ? (int) mankai_portal_money_decimals( $currency ) : 2,
		'i18n'                 => array(
			/* translators: %s: the smallest amount the client may pay, with its currency symbol. */
			'minimum'        => __( 'Minimum payment is %s', 'mankai-crm' ),
			/* translators: %s: the largest amount the client may pay, with its currency symbol. */
			'maximum'        => __( 'Maximum payment is %s', 'mankai-crm' ),
			'couldNotCreate' => __( 'Could not create order.', 'mankai-crm' ),
			'network'        => __( 'Network error.', 'mankai-crm' ),
		),
	);
	ob_start();
	mankai_portal_queue_script_file( 'mankai-bill-pay-gateway', 'assets/js/portal-bill-pay-gateway.js', array( 'mankaiBillPayGateway' => $data ) );
	return (string) ob_get_clean();
}

/**
 * Renders the billing invoice list for a client.
 *
 * @param int    $user_id     Current user ID.
 * @param string $capture_msg Optional gateway return HTML.
 * @return string Portal markup for the invoice list.
 */
function mankai_portal_shortcode_bill_pay_sessions_list( $user_id, $capture_msg = '' ) {
	$html = function_exists( 'mankai_portal_render_invoices_list' )
		? mankai_portal_render_invoices_list( $user_id, $capture_msg )
		: '';
	return function_exists( 'mankai_portal_wrap_portal' )
		? mankai_portal_wrap_portal( $html, 0, 'billing' )
		: $html;
}

/**
 * Renders the billing page for one session.
 *
 * @param int    $session_id  Session post ID.
 * @param int    $user_id     Current user ID.
 * @param string $capture_msg Optional gateway return HTML.
 * @return string Portal markup for the session, or an access message.
 */
function mankai_portal_shortcode_bill_pay_session( $session_id, $user_id, $capture_msg = '' ) {
	$session_id = absint( $session_id );

	// Access control.
	if ( ! function_exists( 'mankai_portal_user_can_access_session' ) || ! mankai_portal_user_can_access_session( $user_id, $session_id ) ) {
		return mankai_portal_wrap_portal( '<div class="cp-card"><div class="cp-muted">' . esc_html__( 'We could not find that session, or you do not have access to it.', 'mankai-crm' ) . '</div></div>' );
	}

	if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		$currency   = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $session_id ) : 'USD';
		$phase_rows = function_exists( 'mankai_portal_home_session_phase_invoice_rows' )
			? mankai_portal_home_session_phase_invoice_rows( $session_id, $currency )
			: array();
		$inner      = '<div class="cp-bill-pay-page">';
		$inner     .= '<div class="cp-hub-list cp-bp-phase-invoices" role="status">';
		$inner     .= '<h3>' . esc_html__( 'Invoices', 'mankai-crm' ) . '</h3>';
		$inner     .= '<p class="cp-bp-phase-invoices__lede">' . esc_html__( 'This session is billed by phase. There is no single session-level invoice for this job.', 'mankai-crm' ) . '</p>';
		if ( ! empty( $phase_rows ) && function_exists( 'mankai_portal_home_render_hub_row' ) ) {
			foreach ( $phase_rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$inner .= mankai_portal_home_render_hub_row(
					(string) ( $row['icon'] ?? 'dollar' ),
					(string) ( $row['tone'] ?? 'due' ),
					(string) ( $row['title'] ?? '' ),
					(string) ( $row['sub'] ?? '' ),
					(string) ( $row['cta'] ?? '' ),
					(string) ( $row['url'] ?? '' )
				);
			}
		} else {
			$inner .= '<p>' . esc_html__( 'Pay each phase invoice from your invoice list.', 'mankai-crm' ) . '</p>';
		}
		$inner .= '</div></div>';
		return mankai_portal_wrap_bill_pay_with_client_history( $capture_msg . $inner, $user_id, $session_id );
	}

	$nonce        = wp_create_nonce( 'mankai_portal_billing' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$active_gw    = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';
	$pp_client_id = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
	$stripe_ready = function_exists( 'mankai_portal_stripe_is_configured' ) && mankai_portal_stripe_is_configured();
	$pp_ready     = ( 'stripe' === $active_gw ) ? $stripe_ready : ! empty( $pp_client_id );

	$status           = mankai_portal_get_project_status( $session_id );
	$currency         = mankai_portal_get_currency( $session_id );
	$retainer         = mankai_portal_apply_retainer_coupon_relief( $session_id, (float) get_post_meta( $session_id, 'mankai_retainer_amount', true ), false );
	$remaining        = mankai_portal_calc_remaining( $session_id );
	$min_due          = mankai_portal_calc_min_due( $session_id );
	$overdue          = function_exists( 'mankai_portal_is_overdue' ) ? mankai_portal_is_overdue( $session_id ) : false;
	$sl               = strtolower( (string) $status );
	$terminal_for_pay = array( 'paused', 'canceled', 'cancelled', 'completed', 'delivered', 'paid' );
	$can_pay          = $remaining > MANKAI_PORTAL_TOLERANCE && ! in_array( $sl, $terminal_for_pay, true );

	// Back link to this session's slide on the hub.
	$back_url = function_exists( 'mankai_portal_hub_return_url' ) ? mankai_portal_hub_return_url( 'billing', $session_id ) : '';
	if ( ! $back_url && function_exists( 'mankai_portal_get_view_session_url' ) ) {
		$back_url = mankai_portal_get_view_session_url( $session_id );
	}
	$paid_full = ( $remaining <= MANKAI_PORTAL_TOLERANCE || 'paid' === $sl );
	$blocked   = '';
	if ( ! $can_pay && ! $paid_full ) {
		$blocked = esc_html__( 'Payments are not available for this session at this time.', 'mankai-crm' );
	}

	$html = function_exists( 'mankai_portal_render_invoice_view' )
		? mankai_portal_render_invoice_view(
			$session_id,
			$user_id,
			array(
				'kind'         => 'session',
				'back_url'     => $back_url,
				'can_pay'      => $can_pay,
				'paid_full'    => $paid_full,
				'blocked_html' => $blocked,
				'min_due'      => $min_due,
				'remaining'    => $remaining,
				'currency'     => $currency,
				'retainer'     => $retainer,
				'overdue'      => $overdue,
				'status'       => $status,
				'nonce'        => $nonce,
				'ajax_url'     => $ajax_url,
				'active_gw'    => $active_gw,
				'pp_ready'     => $pp_ready,
				'capture_msg'  => $capture_msg,
			)
		)
		: '';

	$html .= apply_filters( 'mankai_portal_billing_before_gift_cards', '', $user_id, $nonce, $ajax_url );

	if ( $pp_ready ) {
		$html .= mankai_portal_billing_gateway_js( $ajax_url, $nonce, $active_gw, $currency );
	}

	return mankai_portal_wrap_bill_pay_with_client_history( $html, $user_id, $session_id );
}

/**
 * Whether the user may see the invoice or session bill a billing page names. The page asks it to
 * decide between the bill and its "not available" note, and the shell header asks it so a note
 * never carries "Pay invoice" and a Download button.
 *
 * @param int $entity_id Session or invoice post ID.
 * @param int $user_id   Current user ID.
 * @return bool
 */
function mankai_portal_billing_record_is_viewable( $entity_id, $user_id ) {
	$entity_id = absint( $entity_id );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $entity_id ) ) {
		// Staff may preview a draft here; a client sees an invoice only once it is sent and until it is canceled.
		$visible = function_exists( 'mankai_portal_invoice_is_client_visible' ) && ( mankai_portal_invoice_is_client_visible( $entity_id ) || mankai_portal_user_can_staff_access_invoice( $user_id, $entity_id ) );
		return $visible && mankai_portal_user_can_access_general_invoice( $user_id, $entity_id );
	}
	return function_exists( 'mankai_portal_user_can_access_session' ) && mankai_portal_user_can_access_session( $user_id, $entity_id );
}

/**
 * Client portal: pay / view a standalone general invoice (mankai_crm_invoice).
 *
 * @param int    $invoice_id  Invoice post ID.
 * @param int    $user_id     Current user ID.
 * @param string $capture_msg Optional gateway return HTML.
 * @return string
 */
function mankai_portal_shortcode_bill_pay_general_invoice( $invoice_id, $user_id, $capture_msg = '' ) {
	$invoice_id = absint( $invoice_id );
	if ( ! mankai_portal_billing_record_is_viewable( $invoice_id, $user_id ) ) {
		return mankai_portal_wrap_portal( '<div class="cp-card"><div class="cp-muted">' . esc_html__( "This invoice isn't available.", 'mankai-crm' ) . '</div></div>' );
	}

	$nonce        = wp_create_nonce( 'mankai_portal_billing' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$active_gw    = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';
	$pp_client_id = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
	$stripe_ready = function_exists( 'mankai_portal_stripe_is_configured' ) && mankai_portal_stripe_is_configured();
	$pp_ready     = ( 'stripe' === $active_gw ) ? $stripe_ready : ! empty( $pp_client_id );

	$status    = mankai_portal_get_project_status( $invoice_id );
	$currency  = mankai_portal_get_currency( $invoice_id );
	$remaining = mankai_portal_calc_remaining( $invoice_id );
	$min_due   = mankai_portal_calc_min_due( $invoice_id );
	$overdue   = function_exists( 'mankai_portal_is_overdue' ) ? mankai_portal_is_overdue( $invoice_id ) : false;
	$sl        = strtolower( (string) $status );
	$can_pay   = $remaining > MANKAI_PORTAL_TOLERANCE && ! in_array( $sl, array( 'paid', 'canceled', 'cancelled' ), true ) && mankai_portal_invoice_is_client_visible( $invoice_id );

	$back_url  = function_exists( 'mankai_portal_hub_return_url' ) ? mankai_portal_hub_return_url( 'billing', $invoice_id ) : '';
	$paid_full = ( $remaining <= MANKAI_PORTAL_TOLERANCE || 'paid' === $sl );
	$blocked   = '';
	if ( ! $can_pay && ! $paid_full ) {
		if ( in_array( $sl, array( 'canceled', 'cancelled' ), true ) ) {
			$blocked = esc_html__( 'This invoice is canceled. Online payments are disabled.', 'mankai-crm' );
		} else {
			$blocked = esc_html__( 'Payments are not available for this invoice at this time.', 'mankai-crm' );
		}
	}

	$html = function_exists( 'mankai_portal_render_invoice_view' )
		? mankai_portal_render_invoice_view(
			$invoice_id,
			$user_id,
			array(
				'kind'         => 'invoice',
				'back_url'     => $back_url,
				'can_pay'      => $can_pay,
				'paid_full'    => $paid_full,
				'blocked_html' => $blocked,
				'min_due'      => $min_due,
				'remaining'    => $remaining,
				'currency'     => $currency,
				'overdue'      => $overdue,
				'status'       => $status,
				'nonce'        => $nonce,
				'ajax_url'     => $ajax_url,
				'active_gw'    => $active_gw,
				'pp_ready'     => $pp_ready,
				'capture_msg'  => $capture_msg,
			)
		)
		: '';

	$html .= apply_filters( 'mankai_portal_billing_before_gift_cards', '', $user_id, $nonce, $ajax_url );

	if ( $pp_ready ) {
		$html .= mankai_portal_billing_gateway_js( $ajax_url, $nonce, $active_gw, $currency );
	}

	return mankai_portal_wrap_bill_pay_with_client_history( $html, $user_id, $invoice_id );
}

/**
 * Whether a mankai_crm_invoice post may appear on a client list: sent and not canceled (mankai_portal_invoice_is_client_visible()).
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_bill_pay_wallet_invoice_post_is_listable( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return false;
	}
	return function_exists( 'mankai_portal_invoice_is_client_visible' ) && mankai_portal_invoice_is_client_visible( $invoice_id );
}

/**
 * Linked milestone invoice IDs for the user’s phase-billed sessions.
 *
 * The wallet lists each phase invoice under its session, so the same invoice
 * must not also appear as a standalone row.
 *
 * @param int        $user_id        Current user.
 * @param \WP_Post[] $project_posts  Sessions from {@see mankai_portal_get_sessions_for_user()}.
 * @return int[]
 */
function mankai_portal_bill_pay_wallet_milestone_invoice_ids_from_projects( $user_id, $project_posts ) {
	$user_id = absint( $user_id );
	$ids     = array();
	if ( $user_id < 1 || ! function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) || ! function_exists( 'mankai_portal_get_project_milestones' ) ) {
		return $ids;
	}
	foreach ( (array) $project_posts as $p ) {
		$pid = is_object( $p ) ? absint( $p->ID ?? 0 ) : absint( $p );
		if ( $pid < 1 ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_user_can_access_session' ) && ! mankai_portal_user_can_access_session( $user_id, $pid ) ) {
			continue;
		}
		if ( ! mankai_portal_project_entity_uses_milestone_billing( $pid ) ) {
			continue;
		}
		foreach ( (array) mankai_portal_get_project_milestones( $pid ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
			if ( $iid > 0 ) {
				$ids[] = $iid;
			}
		}
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Renders the client billing shortcode.
 *
 * @return string Billing markup, or an empty string when the visitor is logged out.
 */
function mankai_portal_shortcode_bill_pay() {
	mankai_portal_set_active_route_hint( 'billing' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$capture_result = function_exists( 'mankai_portal_get_and_clear_billing_capture_flash' )
		? mankai_portal_get_and_clear_billing_capture_flash()
		: null;

	// If template_redirect could not run capture (transient dropped, auth timing, etc.), process return params here.
	if ( null === $capture_result && mankai_request_get_filled( 'cp_pp_capture' ) && mankai_request_get_filled( 'token' ) && mankai_request_get_filled( 'cp_pp_project' ) ) {
		$capture_result = mankai_portal_maybe_capture_paypal_return();
	}
	if ( null === $capture_result && mankai_request_get_filled( 'cp_stripe_success' ) && mankai_request_get_filled( 'cp_stripe_session' ) && mankai_request_get_filled( 'cp_stripe_project' ) && function_exists( 'mankai_portal_maybe_capture_stripe_return' ) ) {
		$capture_result = mankai_portal_maybe_capture_stripe_return();
	}

	$capture_msg = '';
	if ( is_array( $capture_result ) ) {
		if ( ! empty( $capture_result['success'] ) ) {
			$capture_msg      = '<div class="cp-bp-msg cp-bp-msg--ok cp-bp-msg--flash">' . wp_kses_post( $capture_result['message'] ) . '</div>';
			$selected_project = absint( $capture_result['project_id'] ?? 0 );
		} elseif ( ! empty( $capture_result['error'] ) ) {
			$capture_msg = '<div class="cp-bp-msg cp-bp-msg--err cp-bp-msg--flash">' . esc_html( $capture_result['error'] ) . '</div>';
		}
	}

	if ( mankai_request_get_filled( 'cp_pp_cancelled' ) ) {
		$capture_msg = '<div class="cp-bp-msg cp-bp-msg--err cp-bp-msg--flash">' . esc_html__( 'Payment was cancelled.', 'mankai-crm' ) . '</div>';
	}

	$user_id = get_current_user_id();

	// Detect if the requested project is actually a session - if so, route to session billing.
	if ( ! isset( $selected_project ) ) {
		$selected_project = mankai_request_get_int( 'cp_bill_project' );
		if ( ! $selected_project ) {
			$selected_project = mankai_request_get_int( 'project_id' );
		}
	}
	if (
		$selected_project > 0
		&& defined( 'MANKAI_PORTAL_SESSION_CPT' )
		&& get_post_type( $selected_project ) === MANKAI_PORTAL_SESSION_CPT
	) {
		return mankai_portal_shortcode_bill_pay_session( $selected_project, $user_id, $capture_msg );
	}

	if (
		$selected_project > 0
		&& defined( 'MANKAI_PORTAL_INVOICE_CPT' )
		&& get_post_type( $selected_project ) === MANKAI_PORTAL_INVOICE_CPT
	) {
		return mankai_portal_shortcode_bill_pay_general_invoice( $selected_project, $user_id, $capture_msg );
	}

	return mankai_portal_shortcode_bill_pay_sessions_list( $user_id, $capture_msg );
}

/**
 * Returns the stored billing capture result for this user and clears it.
 *
 * @return array|null Capture payload, or null when none belongs to the current user.
 */
function mankai_portal_get_and_clear_billing_capture_flash() {
	if ( ! is_user_logged_in() ) {
		return null;
	}

	$uid = absint( get_current_user_id() );

	// Opaque token in URL survives object-cache / transient quirks better than user-keyed flashes alone.
	// Consume only when the payload is bound to this user. Leave a foreign or unbound token for the payer.
	$tid = mankai_request_get_text( 'mankai_bpay_flash' );
	if ( $tid && preg_match( '/^[A-Za-z0-9_-]{8,40}$/', $tid ) ) {
		$tkey   = 'mankai_portal_bpay_flash_' . $tid;
		$result = get_transient( $tkey );
		if ( is_array( $result ) && absint( $result['_user_id'] ?? 0 ) === $uid && $uid > 0 ) {
			delete_transient( $tkey );
			unset( $result['_user_id'] );
			return $result;
		}
	}

	$key    = 'mankai_portal_bill_capture_flash_' . $uid;
	$result = get_transient( $key );
	if ( false !== $result ) {
		delete_transient( $key );
	}
	if ( ! is_array( $result ) ) {
		return null;
	}
	if ( absint( $result['_user_id'] ?? 0 ) && absint( $result['_user_id'] ) !== $uid ) {
		return null;
	}
	unset( $result['_user_id'] );
	return $result;
}

/**
 * Process PayPal/Stripe return params once, then redirect to a clean billing URL (prevents duplicate captures on reload).
 */
function mankai_portal_handle_billing_gateway_redirects() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}

	$has_pp     = mankai_request_get_filled( 'cp_pp_capture' ) && mankai_request_get_filled( 'token' ) && mankai_request_get_filled( 'cp_pp_project' );
	$has_stripe = mankai_request_get_filled( 'cp_stripe_success' ) && mankai_request_get_filled( 'cp_stripe_session' ) && mankai_request_get_filled( 'cp_stripe_project' );
	if ( ! $has_pp && ! $has_stripe ) {
		return;
	}

	$result = null;
	if ( $has_pp ) {
		$result = mankai_portal_maybe_capture_paypal_return();
	} elseif ( $has_stripe && function_exists( 'mankai_portal_maybe_capture_stripe_return' ) ) {
		$result = mankai_portal_maybe_capture_stripe_return();
	}

	if ( ! is_array( $result ) ) {
		return;
	}

	$user_id   = get_current_user_id();
	$flash_key = 'mankai_portal_bill_capture_flash_' . $user_id;
	if ( is_array( $result ) ) {
		$result['_user_id'] = $user_id;
	}
	set_transient( $flash_key, $result, 600 );

	$flash_id = wp_generate_password( 16, false, false );
	$flash_ok = set_transient( 'mankai_portal_bpay_flash_' . $flash_id, $result, 600 );

	$billing_url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'billing' ) : '';
	if ( ! $billing_url ) {
		return;
	}

	// If the flash transient cannot be stored, keep the gateway query args so the shortcode can still resolve the payment.
	if ( false === $flash_ok ) {
		return;
	}

	$pid  = $has_pp ? mankai_request_get_int( 'cp_pp_project' ) : mankai_request_get_int( 'cp_stripe_project' );
	$args = array(
		'mankai_bpay_flash' => $flash_id,
	);
	if ( $pid ) {
		$args['cp_bill_project'] = $pid;
	}

	wp_safe_redirect( add_query_arg( $args, $billing_url ) );
	exit;
}

add_filter( 'query_vars', 'mankai_portal_bpay_register_query_vars' );
/**
 * Registers the billing flash query variable.
 *
 * @param array $vars Public query variables.
 * @return array Query variables including the billing flash key.
 */
function mankai_portal_bpay_register_query_vars( $vars ) {
	$vars[] = 'mankai_bpay_flash';
	return $vars;
}

add_action( 'template_redirect', 'mankai_portal_handle_billing_gateway_redirects', 10 );
