<?php
/**
 * Abilities: payments (`payments.get`). One recorded payment as payment.received names it: how much, in which
 * currency, whose it is, what it paid for, how it came in and when. Money, so (like money.outstanding) only for a
 * person who manages the studio's finances, and for a connection only with money.read.
 *
 * Read from the payment record itself (post type mankai_crm_payment): its amount as the Payment records list shows it
 * (mankai_portal_payment_get_display_gross_amount(), before any refund), its own currency else its invoice account's,
 * and the session or invoice it was paid on (meta mankai_project_id).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the payment abilities.
 *
 * @return void
 */
function mankai_api_register_payment_abilities() {
	$text = array( 'type' => 'string' );
	$id   = array( 'type' => 'integer' );
	mankai_register_ability(
		'payments.get',
		array(
			'label'               => __( 'One payment', 'mankai-crm' ),
			'description'         => __( 'One recorded payment: the amount (in the payment\'s currency, before any refund), the currency, the client, the session or invoice it was paid on, how it came in (`gateway`: stripe, paypal, gift_card, or the method staff recorded such as cash or check) and when it was paid, in UTC. Use it to read a payment.received event. Only people who manage money may read it. It changes nothing.', 'mankai-crm' ),
			'scope'               => 'money.read',
			'risk'                => 'read',
			'permission_callback' => 'mankai_api_money_allowed',
			'input_schema'        => array(
				'required'   => array( 'payment_id' ),
				'properties' => array(
					'payment_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'payment_id', 'amount', 'currency', 'client_id', 'session_id', 'invoice_id', 'gateway', 'recorded_at' ),
				'properties' => array(
					'payment_id'  => $id,
					'amount'      => array( 'type' => 'number' ),
					'currency'    => $text,
					'client_id'   => $id,
					'session_id'  => $id,
					'invoice_id'  => $id,
					'gateway'     => $text,
					'recorded_at' => $text,
				),
			),
			'execute_callback'    => 'mankai_api_payments_get',
			'since'               => '1.1',
			'stability'           => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_payment_abilities', 5 );

/**
 * The session and the invoice a payment was paid on: its invoice account (a session, or an invoice whose own session,
 * if it has one, is given too).
 *
 * @param int $payment_id Payment post ID.
 * @return array{session_id:int,invoice_id:int}
 */
function mankai_api_payment_records_of( $payment_id ) {
	$entity  = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	$type    = $entity ? (string) get_post_type( $entity ) : '';
	$invoice = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice';
	if ( $invoice === $type ) {
		return array(
			'session_id' => absint( get_post_meta( $entity, 'mankai_invoice_source_project_id', true ) ),
			'invoice_id' => $entity,
		);
	}
	$session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	return array(
		'session_id' => $session === $type ? $entity : 0,
		'invoice_id' => 0,
	);
}

/**
 * How a payment came in: its gateway (stripe, paypal, gift_card), else the method staff recorded (cash, check, ...),
 * else `manual`.
 *
 * @param int $payment_id Payment post ID.
 * @return string
 */
function mankai_api_payment_gateway( $payment_id ) {
	foreach ( array( 'mankai_gateway_provider', 'mankai_payment_method' ) as $key ) {
		$value = sanitize_key( (string) get_post_meta( $payment_id, $key, true ) );
		if ( '' !== $value ) {
			return $value;
		}
	}
	return 'manual';
}

/**
 * The studio's currency, for a payment that names none (nor does its invoice account).
 *
 * @return string
 */
function mankai_api_payment_studio_currency() {
	return function_exists( 'mankai_portal_get_default_currency' ) ? strtoupper( (string) mankai_portal_get_default_currency() ) : 'USD';
}

/**
 * `payments.get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_payments_get( array $input ) {
	$id   = (int) $input['payment_id'];
	$post = get_post( $id );
	$type = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	if ( ! $post instanceof WP_Post || $type !== $post->post_type || 'publish' !== $post->post_status ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no payment with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$on       = mankai_api_payment_records_of( $id );
	$entity   = $on['invoice_id'] ? $on['invoice_id'] : $on['session_id'];
	$client   = absint( get_post_meta( $id, 'mankai_client_user_id', true ) );
	$client   = $client ? $client : ( $entity ? absint( get_post_meta( $entity, 'mankai_client_user_id', true ) ) : 0 );
	$currency = strtoupper( sanitize_text_field( (string) get_post_meta( $id, 'mankai_currency', true ) ) );
	$currency = '' !== $currency || ! $entity ? $currency : strtoupper( sanitize_text_field( (string) get_post_meta( $entity, 'mankai_currency', true ) ) );
	$amount   = function_exists( 'mankai_portal_payment_get_display_gross_amount' ) ? mankai_portal_payment_get_display_gross_amount( $id ) : max( 0.0, (float) get_post_meta( $id, 'mankai_amount', true ) );
	$paid     = mankai_api_local_time( (string) get_post_meta( $id, 'mankai_paid_at', true ) );
	return array(
		'payment_id'  => $id,
		'amount'      => (float) $amount,
		'currency'    => '' !== $currency ? $currency : mankai_api_payment_studio_currency(),
		'client_id'   => $client,
		'session_id'  => $on['session_id'],
		'invoice_id'  => $on['invoice_id'],
		'gateway'     => mankai_api_payment_gateway( $id ),
		'recorded_at' => '' !== $paid ? $paid : mankai_api_utc_time( (string) ( $post->post_date_gmt ?? '' ) ),
	);
}
