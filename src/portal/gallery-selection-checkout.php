<?php
/**
 * Sending the picks: the steps of the client's "Submit selections" call.
 *
 * The AJAX handler, mankai_portal_ajax_gallery_submit_selections() (gallery-view.php), checks the
 * client, prices the extra picks on the server (gallery-upsell.php) and then either starts a
 * Stripe or PayPal payment for them or, when nothing is owed, freezes the picks for staff. With no
 * payment processor connected the extras are kept for the studio to bill later instead.
 * The functions here are those steps; each ends the request with a JSON answer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the gallery for a "Submit selections" call and checks the client may act on it, or ends the request.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $user_id    Current client.
 * @return array<string,mixed> The gallery record.
 */
function mankai_portal_gallery_submit_open_gallery( $gallery_id, $user_id ) {
	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : array();

	if ( empty( $gallery ) ) {
		wp_send_json_error( __( 'We couldn’t find this gallery. It may have been removed.', 'mankai-crm' ) );
	}
	$can_act = function_exists( 'mankai_portal_gallery_user_can_act_as_client' )
		? mankai_portal_gallery_user_can_act_as_client( $gallery, $user_id )
		: ( (int) ( $gallery['client_user_id'] ?? 0 ) === $user_id );
	if ( ! $can_act ) {
		wp_send_json_error( __( 'You don’t have access to this gallery.', 'mankai-crm' ) );
	}
	return $gallery;
}

/**
 * The form body for Stripe's checkout-session call for photos beyond the package.
 *
 * @param int                 $gallery_id  Gallery post ID.
 * @param int                 $user_id     Current client.
 * @param string              $gallery_url The gallery's page, where Stripe sends the client back.
 * @param string              $currency    Currency of the session's price.
 * @param array<string,mixed> $quote       From mankai_portal_gallery_upsell_quote(): mode, extras, cost and picks.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_extras_stripe_session_data( $gallery_id, $user_id, $gallery_url, $currency, array $quote ) {
	$upsell_mode  = $quote['mode'];
	$extras_count = $quote['extras'];
	$extras_cost  = $quote['cost'];

	$return_url = add_query_arg(
		array(
			'cp_sel_stripe_capture' => '1',
			'cp_sel_gallery'        => $gallery_id,
			'cp_stripe_session'     => '{CHECKOUT_SESSION_ID}',
		),
		$gallery_url
	);
	$return_url = str_replace( '%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $return_url );
	$cancel_url = add_query_arg( 'cp_sel_cancelled', '1', $gallery_url );

	$amount_cents = mankai_portal_sel_extras_stripe_minor_units( $extras_cost, $currency );
	$stripe_data  = array(
		'mode'                                          => 'payment',
		'success_url'                                   => $return_url,
		'cancel_url'                                    => $cancel_url,
		'line_items[0][price_data][currency]'           => function_exists( 'mankai_portal_gateway_stripe_currency_lower' )
			? mankai_portal_gateway_stripe_currency_lower( $currency )
			: ( '' !== (string) $currency ? strtolower( $currency ) : 'usd' ),
		'line_items[0][price_data][product_data][name]' => mankai_portal_sel_extras_item_name( $gallery_id, $upsell_mode ),
		'line_items[0][price_data][unit_amount]'        => $amount_cents,
		'line_items[0][quantity]'                       => 1,
		'metadata[gallery_id]'                          => $gallery_id,
		'metadata[user_id]'                             => $user_id,
		'metadata[type]'                                => 'selection_extras',
		'metadata[upsell_mode]'                         => $upsell_mode,
		'metadata[extras_count]'                        => (string) $extras_count,
		'metadata[extras_cost]'                         => number_format( (float) $extras_cost, 2, '.', '' ),
		'metadata[currency]'                            => $currency,
	);
	$user         = get_userdata( $user_id );
	if ( $user && $user->user_email ) {
		$stripe_data['customer_email'] = $user->user_email;
	}
	return $stripe_data;
}

/**
 * Starts a Stripe checkout for photos beyond the package and answers with the payment URL.
 *
 * @param int                 $gallery_id  Gallery post ID.
 * @param int                 $user_id     Current client.
 * @param string              $gallery_url The gallery's page, where Stripe sends the client back.
 * @param string              $currency    Currency of the session's price.
 * @param array<string,mixed> $quote       From mankai_portal_gallery_upsell_quote(): mode, extras, cost and picks.
 * @return void
 */
function mankai_portal_gallery_submit_stripe_checkout( $gallery_id, $user_id, $gallery_url, $currency, array $quote ) {
	$upsell_mode  = $quote['mode'];
	$extras_count = $quote['extras'];
	$extras_cost  = $quote['cost'];

	$stripe_data = mankai_portal_gallery_extras_stripe_session_data( $gallery_id, $user_id, $gallery_url, $currency, $quote );

	// The mode is always written: the pending row merges with an earlier checkout's.
	$extras_payload = array(
		'status'       => 'pending_payment',
		'gallery_id'   => $gallery_id,
		'user_id'      => $user_id,
		'upsell_mode'  => $upsell_mode,
		'extras_count' => $extras_count,
		'extras_cost'  => $extras_cost,
		'currency'     => $currency,
		'gateway'      => 'stripe',
	);
	$extras_token   = $gallery_id . '_' . $user_id;
	if ( function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		mankai_pi_stripe_pending_put( 'sel_extras', $extras_token, $extras_payload );
	}

	$result = mankai_portal_stripe_api_request( 'checkout/sessions', $stripe_data );
	if ( ! is_wp_error( $result ) && ! empty( $result['url'] ) ) {
		if ( function_exists( 'mankai_pi_stripe_pending_bind_session' ) && ! empty( $result['id'] ) ) {
			mankai_pi_stripe_pending_bind_session( 'sel_extras', $extras_token, (string) $result['id'] );
			mankai_portal_sel_extras_stripe_keep_picks( $extras_token, (string) $result['id'], $quote['picks'] );
		}
		set_transient(
			'mankai_sel_extras_' . $gallery_id . '_' . $user_id,
			$extras_payload,
			function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : 259200
		);
		wp_send_json_success(
			array(
				'message'     => __( 'Redirecting to Stripe…', 'mankai-crm' ),
				'payment_url' => $result['url'],
			)
		);
	}
	if ( function_exists( 'mankai_pi_stripe_pending_delete' ) ) {
		mankai_pi_stripe_pending_delete( 'sel_extras', $extras_token );
	}
	wp_send_json_error( __( 'We couldn’t start Stripe checkout. Please try again in a moment.', 'mankai-crm' ) );
}

/**
 * Starts a PayPal order for photos beyond the package and answers with the approval URL.
 *
 * @param int                 $gallery_id  Gallery post ID.
 * @param int                 $user_id     Current client.
 * @param string              $gallery_url The gallery's page, where PayPal sends the client back.
 * @param string              $currency    Currency of the order.
 * @param array<string,mixed> $quote       From mankai_portal_gallery_upsell_quote(): mode, extras, cost and picks.
 * @return void
 */
function mankai_portal_gallery_submit_paypal_checkout( $gallery_id, $user_id, $gallery_url, $currency, array $quote ) {
	$upsell_mode  = $quote['mode'];
	$extras_count = $quote['extras'];
	$extras_cost  = $quote['cost'];

	$return_url = add_query_arg(
		array(
			'cp_sel_capture' => '1',
			'cp_sel_gallery' => $gallery_id,
		),
		$gallery_url
	);
	$cancel_url = add_query_arg( 'cp_sel_cancelled', '1', $gallery_url );

	if ( ! function_exists( 'mankai_pi_paypal_create_bound_order' ) ) {
		wp_send_json_error( __( 'Payment module unavailable. Please try again later.', 'mankai-crm' ) );
	}

	$extras_cost = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $extras_cost ) : round( (float) $extras_cost, 2 );
	$label       = mankai_portal_sel_extras_item_name( $gallery_id, $upsell_mode );

	$paypal_result = mankai_pi_paypal_create_bound_order(
		$extras_cost,
		$currency,
		$label,
		array(
			'purpose'      => 'selection_extras',
			'gallery_id'   => $gallery_id,
			'user_id'      => $user_id,
			'upsell_mode'  => $upsell_mode,
			'extras_count' => $extras_count,
			'extras_cost'  => $extras_cost,
			'picks'        => $quote['picks'],
		),
		array(
			'return_url'   => $return_url,
			'cancel_url'   => $cancel_url,
			'reference_id' => 'gallery_' . $gallery_id,
			'brand_name'   => get_bloginfo( 'name' ),
		)
	);

	if ( is_wp_error( $paypal_result ) ) {
		wp_send_json_error( $paypal_result->get_error_message() );
	}

	$order_id    = sanitize_text_field( (string) ( $paypal_result['order_id'] ?? '' ) );
	$approve_url = isset( $paypal_result['approve_url'] ) ? (string) $paypal_result['approve_url'] : '';
	if ( '' === $order_id || '' === $approve_url ) {
		wp_send_json_error( __( 'We couldn’t start payment. Please try again in a moment.', 'mankai-crm' ) );
	}

	// UX aid only — PI order context is authoritative at capture.
	set_transient(
		'mankai_sel_extras_' . $gallery_id . '_' . $user_id,
		array(
			'gallery_id'   => $gallery_id,
			'upsell_mode'  => $upsell_mode,
			'extras_count' => $extras_count,
			'extras_cost'  => $extras_cost,
			'currency'     => $currency,
			'paypal_order' => $order_id,
			'gateway'      => 'paypal',
		),
		function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : 259200
	);
	wp_send_json_success(
		array(
			'message'     => __( 'Redirecting to PayPal…', 'mankai-crm' ),
			'payment_url' => $approve_url,
		)
	);
}

/**
 * No payment processor to pay with: the picks go in like any other, and the extra photos are kept
 * on the gallery for the studio to bill later (mankai_portal_gallery_extras_billed_later()): how
 * many, the price the client was shown and when. They are kept before the picks are marked sent,
 * so nothing is owed when the gallery decides whether to freeze them.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param int                 $user_id    Current client.
 * @param array<string,mixed> $quote      From mankai_portal_gallery_upsell_quote(): extras and cost.
 * @param string              $currency   Currency of the price.
 * @return void
 */
function mankai_portal_gallery_submit_billed_later( $gallery_id, $user_id, array $quote, $currency ) {
	update_post_meta(
		$gallery_id,
		'_mankai_sel_extras_bill_later',
		array(
			'count'    => (int) $quote['extras'],
			'amount'   => function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $quote['cost'] ) : round( (float) $quote['cost'], 2 ),
			'currency' => (string) $currency,
			'at'       => current_time( 'mysql' ),
		)
	);
	mankai_portal_gallery_submit_without_payment( $gallery_id, $user_id );
}

/**
 * Freezes the picks and hands the gallery back to staff when no extras are owed.
 *
 * No extras owed - freeze the picks and hand the gallery back to staff.
 * Submitting never delivers: staff edit the chosen files, then deliver.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $user_id    Current client.
 * @return void
 */
function mankai_portal_gallery_submit_without_payment( $gallery_id, $user_id ) {
	if ( function_exists( 'mankai_portal_gallery_mark_selections_submitted' ) ) {
		mankai_portal_gallery_mark_selections_submitted( $gallery_id, $user_id );
	} else {
		update_post_meta( $gallery_id, 'mankai_selections_submitted', 1 );
		update_post_meta( $gallery_id, 'mankai_selections_submitted_at', current_time( 'mysql' ) );
		do_action( 'mankai_portal_gallery_selections_submitted', $gallery_id, $user_id );
	}

	wp_send_json_success(
		array(
			'message' => mankai_portal_gallery_selections_thanks_message( $gallery_id ),
			'reload'  => true,
		)
	);
}
