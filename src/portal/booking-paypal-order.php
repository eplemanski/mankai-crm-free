<?php
/**
 * The steps of the server-created PayPal booking order, split out of mankai_bf_ajax_pp_create_order() (booking-form.php):
 * the request guard, the checkout and currency check, the slot hold, the gift card reservation, the stored
 * answers, and the order itself.
 *
 * Each step sends its own JSON error and ends the request, as the handler did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

/**
 * Guards the PayPal order request: security token, rate limit, honeypot, and an email for a visitor.
 *
 * @return int The signed-in user id, 0 for a visitor.
 */
function mankai_bf_pp_order_guard() {
	mankai_bf_ajax_output_guard();
	if ( ! mankai_bf_request_nonce_valid( 'nonce' ) ) {
		mankai_bf_send_nonce_error();
	}

	$rl = mankai_pi_rate_limit( 'bf_pp_order', array( mankai_pi_client_ip() ), 20, 600 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}
	if ( mankai_pi_honeypot_tripped( 'cp_bf_hp' ) ) {
		wp_send_json_error( array( 'message' => __( 'Submission could not be processed.', 'mankai-crm' ) ), 400 );
	}

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	// Guests may book with an email that already has an account. Bound gift
	// cards still require login (checkout runs with user_id 0 until commit).
	if ( ! $user_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_bf_request_nonce_valid() earlier in this function.
		$email = mankai_bf_post_field( 'client_email', 'email' );
		if ( ! $email ) {
			wp_send_json_error( array( 'message' => __( 'Email is required.', 'mankai-crm' ) ) );
		}
		mankai_bf_guest_require_attachable_email( $email );
	}
	return $user_id;
}

/**
 * Reads the checkout fields of the PayPal order request.
 *
 * @return array<string,mixed> mode, session_type_key, form_post_id, booking_addons, coupon_code and gc_id.
 */
function mankai_bf_pp_order_request() {
	$req = array(
		'mode'             => mankai_bf_post_field( 'mode', 'key', 'developer' ),
		'session_type_key' => mankai_bf_post_field( 'session_type_key', 'key' ),
		'form_post_id'     => mankai_bf_post_field( 'form_post_id', 'int', 0 ),
		'booking_addons'   => mankai_bf_post_field( 'booking_addons' ),
		'coupon_code'      => mankai_bf_post_field( 'coupon_code' ),
		'gc_id'            => mankai_bf_post_field( 'gc_id' ),
	);
	if ( function_exists( 'mankai_bf_is_session_catalog_booking' ) && mankai_bf_is_session_catalog_booking( $req['session_type_key'] ) ) {
		$req['mode'] = 'photographer';
	}
	return $req;
}

/**
 * Computes the charge and the PayPal currency for the order, or ends the request with the reason it cannot go on.
 *
 * @param array<string,mixed> $req     Checkout fields from mankai_bf_pp_order_request().
 * @param int                 $user_id Signed-in user id, 0 for a visitor.
 * @return array{0:array<string,mixed>,1:string} The checkout from mankai_bf_compute_public_checkout() and the PayPal currency code.
 */
function mankai_bf_pp_order_checkout( array $req, $user_id ) {
	$checkout = mankai_bf_compute_public_checkout( $req, $user_id );
	if ( is_wp_error( $checkout ) ) {
		wp_send_json_error( array( 'message' => $checkout->get_error_message() ) );
	}
	if ( $checkout['amount'] <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'No payment is required after discounts. Please submit the booking directly.', 'mankai-crm' ) ) );
	}

	$currency = mankai_portal_gateway_paypal_currency_code( $checkout['currency'] );

	// PayPal refuses the order outright for a currency it doesn't transact in;
	// say so before a slot hold or gift-card reservation is taken for nothing.
	if ( ! mankai_portal_gateway_paypal_currency_supported( $currency ) ) {
		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %s: ISO currency code */
					__( 'PayPal cannot take payments in %s. Please contact the studio to pay another way.', 'mankai-crm' ),
					strtoupper( (string) $currency )
				),
				'code'    => 'cp_bf_pp_currency',
			)
		);
	}
	return array( $checkout, $currency );
}

/**
 * Checks the slot a PayPal order is about to hold.
 *
 * A session type booking is checked against its type and add-ons; an inquiry appointment against the buffers
 * and length the appointment picker offered.
 *
 * @param array<string,mixed> $req       Checkout fields from mankai_bf_pp_order_request().
 * @param array<string,mixed> $checkout  Checkout from mankai_bf_compute_public_checkout().
 * @param string              $hold_date Y-m-d.
 * @param string              $hold_time H:i.
 * @return true|WP_Error
 */
function mankai_bf_pp_order_validate_slot( array $req, array $checkout, $hold_date, $hold_time ) {
	$st_data = null;
	if ( 'photographer' === $req['mode'] && function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$pf_types = mankai_portal_get_portal_foundation_settings()['session_types'] ?? array();
		foreach ( (array) $pf_types as $st ) {
			if ( ( $st['key'] ?? '' ) === $req['session_type_key'] ) {
				$st_data = $st;
				break;
			}
		}
	}
	$addons_raw = mankai_bf_post_field( 'booking_addons' );
	if ( 'photographer' === $req['mode'] ) {
		$slot_check = function_exists( 'mankai_bf_validate_booking_slot_for_addons' )
			? mankai_bf_validate_booking_slot_for_addons( $hold_date, $hold_time, $req['session_type_key'], is_array( $st_data ) ? $st_data : array(), $addons_raw )
			: mankai_bf_validate_booking_slot( $hold_date, $hold_time, $req['session_type_key'], is_array( $st_data ) ? $st_data : array() );
	} else {
		// Inquiry appointment: the same buffers and length the appointment picker
		// offered, and the submit step will check.
		$appt_settings = is_array( $checkout['settings'] ?? null ) ? $checkout['settings'] : array();
		if ( function_exists( 'mankai_fb_merge_appointment_type_into_settings' ) ) {
			$appt_settings = mankai_fb_merge_appointment_type_into_settings( $appt_settings );
		}
		$slot_check = mankai_bf_validate_booking_slot(
			$hold_date,
			$hold_time,
			'',
			array(
				'buffer_before' => (int) ( $appt_settings['buffer_before'] ?? 0 ),
				'buffer_after'  => (int) ( $appt_settings['buffer_after'] ?? 0 ),
			),
			(int) ( $appt_settings['slot_duration'] ?? 0 )
		);
	}
	return $slot_check;
}

/**
 * Reserves the booked slot before the charge can start (invariant I2).
 *
 * @param array<string,mixed> $req      Checkout fields from mankai_bf_pp_order_request().
 * @param array<string,mixed> $checkout Checkout from mankai_bf_compute_public_checkout().
 * @param string              $token    The order's internal token.
 * @return array{date?:string,time?:string,owner?:string} The hold, empty when no date and time were posted.
 */
function mankai_bf_pp_order_hold_slot( array $req, array $checkout, $token ) {
	$hold      = array();
	$book_date = mankai_bf_post_field( '_cp_bf_book_date' );
	$book_time = mankai_bf_post_field( '_cp_bf_book_time' );
	$appt_date = mankai_bf_post_field( 'appt_date' );
	$appt_time = mankai_bf_post_field( 'appt_slot' );
	$hold_date = ( 'photographer' === $req['mode'] ) ? $book_date : $appt_date;
	$hold_time = ( 'photographer' === $req['mode'] ) ? $book_time : $appt_time;

	if ( $hold_date && $hold_time ) {
		$slot_check = mankai_bf_pp_order_validate_slot( $req, $checkout, $hold_date, $hold_time );
		if ( is_wp_error( $slot_check ) ) {
			wp_send_json_error( array( 'message' => $slot_check->get_error_message() ) );
		}
		// Owned by this browser tab, so closing the PayPal window and trying
		// again re-enters the same hold; it lapses within the hour if abandoned.
		$hold_owner = mankai_pi_slot_hold_owner_from_request( $token );
		$acquired   = mankai_pi_slot_hold_acquire( $hold_date, $hold_time, $hold_owner, mankai_pi_slot_hold_checkout_ttl( 'paypal' ), mankai_pi_slot_hold_request_visitors() );
		if ( is_wp_error( $acquired ) ) {
			wp_send_json_error(
				array(
					'message' => $acquired->get_error_message(),
					'code'    => 'cp_bf_slot_held',
				),
				409
			);
		}
		$hold = array(
			'date'  => $hold_date,
			'time'  => $hold_time,
			'owner' => $hold_owner,
		);
	}
	return $hold;
}

/**
 * Earmarks the gift card portion of the checkout for this order (invariant I6).
 *
 * @param array<string,mixed> $checkout Checkout from mankai_bf_compute_public_checkout().
 * @param string              $token    The order's internal token.
 * @param int                 $user_id  Signed-in user id, 0 for a visitor.
 * @param array<string,mixed> $hold     The slot hold from mankai_bf_pp_order_hold_slot(), released if the card cannot be reserved.
 * @return array{id?:string,amount?:float} The reservation, empty when no gift card is used.
 */
function mankai_bf_pp_order_reserve_gift_card( array $checkout, $token, $user_id, array $hold ) {
	$gc_ctx = array();
	if ( $checkout['gc_card'] && $checkout['gc_deduct'] > 0 ) {
		$gc_id    = (string) $checkout['gc_card']['id'];
		$reserved = mankai_gc_reserve_for_stripe_booking( $gc_id, (float) $checkout['gc_deduct'], $token, (int) $user_id, mankai_pi_slot_hold_checkout_ttl() );
		if ( is_wp_error( $reserved ) ) {
			if ( $hold ) {
				mankai_pi_slot_hold_release( $hold['date'], $hold['time'], $hold['owner'] ?? $token );
			}
			wp_send_json_error( array( 'message' => $reserved->get_error_message() ) );
		}
		$gc_ctx = array(
			'id'     => $gc_id,
			'amount' => (float) $checkout['gc_deduct'],
		);
	}
	return $gc_ctx;
}

/**
 * Collects the posted booking answers the order keeps for the replayed submit.
 *
 * The same list the Stripe Checkout start keeps (mankai_bf_checkout_post_data()).
 *
 * @return array<string,mixed> The posted fields on the allow-list, sanitized (the answers JSON is the cleaned answers, encoded the same way every time).
 */
function mankai_bf_pp_order_post_data() {
	return mankai_bf_checkout_post_data();
}

/**
 * Creates the PayPal order bound to the slot hold, the gift card reservation and the posted answers.
 *
 * Releases the hold and the reservation and ends the request when PayPal cannot create the order.
 *
 * @param array<string,mixed> $checkout      Checkout from mankai_bf_compute_public_checkout().
 * @param string              $currency      PayPal currency code.
 * @param array<string,mixed> $req           Checkout fields from mankai_bf_pp_order_request().
 * @param string              $token         The order's internal token.
 * @param array<string,mixed> $hold          The slot hold.
 * @param array<string,mixed> $gc_ctx        The gift card reservation.
 * @param int                 $user_id       Signed-in user id, 0 for a visitor.
 * @param array<string,mixed> $all_post_data Posted answers from mankai_bf_pp_order_post_data().
 * @return array<string,mixed> The created order, with its order_id.
 */
function mankai_bf_pp_order_create( array $checkout, $currency, array $req, $token, array $hold, array $gc_ctx, $user_id, array $all_post_data ) {
	$label  = sanitize_text_field( (string) ( $checkout['settings']['payment_label'] ?? __( 'Booking Payment', 'mankai-crm' ) ) );
	$result = mankai_pi_paypal_create_bound_order(
		(float) $checkout['amount'],
		$currency,
		$label,
		array(
			'purpose'          => 'booking',
			'mode'             => $req['mode'],
			'session_type_key' => $req['session_type_key'],
			'form_post_id'     => $req['form_post_id'],
			'token'            => $token,
			'hold'             => $hold,
			'gc'               => $gc_ctx,
			'user_id'          => (int) $user_id,
			'post_data'        => mankai_portal_doc_signer_stash( $all_post_data ),
			'status'           => 'pending_payment',
		)
	);

	if ( is_wp_error( $result ) ) {
		if ( $hold ) {
			mankai_pi_slot_hold_release( $hold['date'], $hold['time'], $hold['owner'] ?? $token );
		}
		if ( $gc_ctx ) {
			mankai_gc_release_stripe_booking_reservation( $token );
		}
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	return $result;
}
