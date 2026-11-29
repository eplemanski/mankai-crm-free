<?php
/**
 * Tips: the ledger rules that keep a recorded tip right, with or without an add-on.
 *
 * A tip is a payment post of its own next to the payment it came with:
 * payment_category and payment_type `tip`, applies_to_project_balance 0 (the
 * ledger never counts it toward an invoice's balance), the PaymentIntent in
 * cp_gateway_pi instead of gateway_transaction_id (so the bill-pay duplicate
 * sweep and the "already on file" checks leave it alone), and
 * mankai_tip_parent_payment_id when it was paid together with the balance.
 * Recording one fires mankai_portal_tip_recorded, never mankai_portal_payment_recorded,
 * so no retainer, paid-in-full, receipt or workflow logic runs for it. Its
 * sales tax is 0 (invoices/sales-tax.php).
 *
 * Asking for tips is an add-on's. Everything here is free on purpose:
 * tips already taken keep adding up, refunding and printing the same way when
 * that add-on is not active (money.md section 3).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a payment post is a tip.
 *
 * @param int $payment_id Payment post ID.
 * @return bool
 */
function mankai_portal_payment_is_tip( $payment_id ) {
	return 'tip' === sanitize_key( (string) get_post_meta( absint( $payment_id ), 'mankai_payment_category', true ) );
}

/**
 * The Stripe PaymentIntent that paid a payment: its gateway transaction ID for
 * a bill payment, cp_gateway_pi for a tip. '' when neither is a PaymentIntent.
 *
 * @param int $payment_id Payment post ID.
 * @return string
 */
function mankai_portal_payment_stripe_pi( $payment_id ) {
	$payment_id = absint( $payment_id );
	foreach ( array( 'gateway_transaction_id', 'cp_gateway_pi' ) as $key ) {
		$pi = sanitize_text_field( (string) get_post_meta( $payment_id, mankai_portal_meta_key( $key ), true ) );
		if ( 0 === strpos( $pi, 'pi_' ) ) {
			return $pi;
		}
	}
	return '';
}

/**
 * Published tip posts matching one meta value, oldest first.
 *
 * @param string $key   Meta key.
 * @param string $value Meta value.
 * @return int[]
 */
function mankai_portal_tip_payment_ids_where( $key, $value ) {
	if ( '' === (string) $value || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return array();
	}
	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 50,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_payment_category',
					'value'   => 'tip',
					'compare' => '=',
				),
				array(
					'key'     => mankai_portal_meta_key( (string) $key ),
					'value'   => (string) $value,
					'compare' => '=',
				),
			),
		)
	);
	return array_map( 'absint', (array) $q->posts );
}

/**
 * The tips a PaymentIntent paid (normally one).
 *
 * @param string $pi_id PaymentIntent ID.
 * @return int[]
 */
function mankai_portal_find_tip_payment_ids_by_pi( $pi_id ) {
	return mankai_portal_tip_payment_ids_where( 'cp_gateway_pi', sanitize_text_field( (string) $pi_id ) );
}

/**
 * The tip paid together with a payment, if any.
 *
 * @param int $payment_id Payment post ID.
 * @return int[]
 */
function mankai_portal_payment_linked_tip_ids( $payment_id ) {
	$payment_id = absint( $payment_id );
	return $payment_id ? mankai_portal_tip_payment_ids_where( 'mankai_tip_parent_payment_id', (string) $payment_id ) : array();
}

/**
 * Every tip on a session or invoice that is still completed, oldest first.
 *
 * @param int $entity_id Session or invoice ID.
 * @return int[]
 */
function mankai_portal_entity_tip_payment_ids( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return array();
	}
	$ids = mankai_portal_tip_payment_ids_where( 'project_id', (string) $entity_id );
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return 'completed' === sanitize_key( (string) get_post_meta( $id, 'mankai_payment_status', true ) );
			}
		)
	);
}

/**
 * Write a tip's payment post. Fires nothing: the caller fires
 * mankai_portal_tip_recorded once everything paid with it is on file.
 *
 * @param array<string,mixed> $args project_id, user_id, amount (major units), currency,
 *                                  method (stripe|paypal), pi_id, parent_payment_id.
 * @return int|WP_Error Tip payment post ID.
 */
function mankai_portal_record_tip_payment( array $args ) {
	$project_id = absint( $args['project_id'] ?? 0 );
	$amount     = mankai_portal_round_money( (float) ( $args['amount'] ?? 0 ) );
	$method     = sanitize_key( (string) ( $args['method'] ?? 'stripe' ) );
	if ( ! $project_id || $amount <= 0 || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return new WP_Error( 'invalid', 'Invalid tip' );
	}
	$tip_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => mankai_i18n_payment_title( 'tip', get_the_title( $project_id ) ),
		),
		true
	);
	if ( is_wp_error( $tip_id ) || ! $tip_id ) {
		return new WP_Error( 'insert', 'Could not insert tip' );
	}
	$meta = array(
		'project_id'                 => $project_id,
		'client_user_id'             => absint( $args['user_id'] ?? 0 ),
		'amount'                     => $amount,
		'payment_amount'             => $amount,
		'currency'                   => strtoupper( sanitize_text_field( (string) ( $args['currency'] ?? '' ) ) ),
		'paid_at'                    => current_time( 'mysql' ),
		'payment_status'             => 'completed',
		'payment_method'             => $method,
		'payment_type'               => 'tip',
		'payment_category'           => 'tip',
		'gateway_provider'           => $method,
		'applies_to_project_balance' => 0,
	);
	// Written only when there is one: a tip paid alone has no parent, a manual one no PaymentIntent.
	$optional = array(
		'cp_gateway_pi'            => sanitize_text_field( (string) ( $args['pi_id'] ?? '' ) ),
		'mankai_tip_parent_payment_id' => absint( $args['parent_payment_id'] ?? 0 ),
		'session_id'               => defined( 'MANKAI_PORTAL_SESSION_CPT' ) && get_post_type( $project_id ) === MANKAI_PORTAL_SESSION_CPT ? $project_id : 0,
	);
	foreach ( array_merge( $meta, array_filter( $optional ) ) as $key => $value ) {
		update_post_meta( $tip_id, mankai_portal_meta_key( $key ), $value );
	}
	return (int) $tip_id;
}

/**
 * The staff payment panel's warning row for a payment whose checkout tip was
 * not split out (mankai_tip_mismatch_flag: the tip and the balance part did not
 * add up to what Stripe charged, or the tip row could not be written), '' for
 * any other payment. A row of the panel's own list with the shared solid
 * warning pill, so it needs no styles of its own.
 *
 * @param int $payment_id Payment post ID.
 * @return string
 */
function mankai_portal_payment_tip_mismatch_row_html( $payment_id ) {
	if ( ! get_post_meta( absint( $payment_id ), 'mankai_tip_mismatch_flag', true ) ) {
		return '';
	}
	return '<dt>' . esc_html__( 'Tip', 'mankai-crm' ) . '</dt><dd class="cp-pay-detail-tip-flag">'
		. '<span class="cp-admin-status cp-admin-status--solid cp-admin-status--warning">' . esc_html__( 'Not split out', 'mankai-crm' ) . '</span> '
		. esc_html__( 'This checkout came with a tip that did not add up to what Stripe charged, so all of it was recorded on this payment and counts toward the balance.', 'mankai-crm' )
		. '</dd>';
}
