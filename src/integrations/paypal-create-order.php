<?php
/**
 * Bill pay: the steps behind mankai_portal_paypal_create_order() (jetformbuilder.php).
 *
 * The AJAX handler signs the request in and finds the bill; the steps here check the amount
 * against what the client may pay, pick the order's currency, build the PayPal return and cancel
 * links, and work out the link the payer approves the order at.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a JSON error unless the amount is within what the client may pay toward a bill.
 *
 * @param int   $project_id Billing entity (session or invoice).
 * @param float $amount     Amount the client wants to pay.
 * @return void
 */
function mankai_portal_paypal_create_order_check_amount( $project_id, $amount ) {
	$min_due   = mankai_portal_calc_min_due( $project_id );
	$remaining = mankai_portal_calc_remaining( $project_id );

	if ( $amount < ( $min_due - MANKAI_PORTAL_TOLERANCE ) ) {
		wp_send_json_error( sprintf( /* translators: %s: the smallest payment allowed, as money */ __( 'Payment must be at least %s.', 'mankai-crm' ), mankai_portal_format_money( $min_due, mankai_portal_get_currency( $project_id ) ) ) );
	}
	if ( $amount > ( $remaining + MANKAI_PORTAL_TOLERANCE ) ) {
		wp_send_json_error( __( 'Payment cannot exceed remaining balance.', 'mankai-crm' ) );
	}
}

/**
 * Returns the currency code a bill's PayPal order is created in.
 *
 * @param int $project_id Billing entity (session or invoice).
 * @return string
 */
function mankai_portal_paypal_create_order_currency( $project_id ) {
	$currency = function_exists( 'mankai_portal_gateway_paypal_currency_code' )
		? mankai_portal_gateway_paypal_currency_code( mankai_portal_get_currency( $project_id ) )
		: strtoupper( (string) mankai_portal_get_currency( $project_id ) );
	if ( '' === $currency && function_exists( 'mankai_portal_get_default_currency' ) ) {
		$currency = mankai_portal_get_default_currency();
	}
	return $currency;
}

/**
 * Returns the links PayPal sends the payer back to after approving or cancelling.
 *
 * @param int $project_id Billing entity (session or invoice).
 * @return string[] The return URL, then the cancel URL.
 */
function mankai_portal_paypal_create_order_urls( $project_id ) {
	$billing_url = mankai_portal_get_portal_route_url( 'billing' );
	$return_url  = add_query_arg(
		array(
			'cp_pp_capture' => '1',
			'cp_pp_project' => $project_id,
		),
		$billing_url
	);
	$cancel_url  = add_query_arg(
		array(
			'cp_pp_cancelled' => '1',
			'cp_bill_project' => $project_id,
		),
		$billing_url
	);
	return array( $return_url, $cancel_url );
}

/**
 * Returns the link the payer approves a PayPal order at.
 *
 * @param array  $result   Bound order from mankai_pi_paypal_create_bound_order().
 * @param string $order_id PayPal order id.
 * @return string The approve link PayPal sent, or the checkout link built from the order id.
 */
function mankai_portal_paypal_create_order_approve_url( $result, $order_id ) {
	$approve_url = isset( $result['approve_url'] ) ? (string) $result['approve_url'] : '';
	if ( '' === $approve_url ) {
		$mode        = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
		$pp_base     = ( 'live' === $mode ) ? 'https://www.paypal.com' : 'https://www.sandbox.paypal.com';
		$approve_url = $pp_base . '/checkoutnow?token=' . rawurlencode( $order_id );
	}
	return $approve_url;
}
