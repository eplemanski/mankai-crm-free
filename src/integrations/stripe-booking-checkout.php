<?php
/**
 * The steps of starting a Stripe Checkout for a booking.
 *
 * The AJAX handler, mankai_portal_stripe_booking_checkout() (stripe.php), answers the booking
 * form's call: it checks the request, works the price out on the server, holds the slot and
 * earmarks the gift card, keeps the booking answers until Stripe confirms the payment, and
 * sends the client to Stripe. Each step either ends the request with a JSON error or hands on
 * to the next one.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/portal/booking-request.php';

/**
 * Ends the request when the booking form's security check is missing or expired.
 *
 * JSON with a fresh token: the open page retries once without losing answers.
 *
 * @return void
 */
function mankai_portal_stripe_booking_checkout_nonce_failure() {
	wp_send_json_error(
		array(
			'message' => __( 'This page was open for a while, so its security check expired. Please try again.', 'mankai-crm' ),
			'code'    => 'cp_bf_nonce',
			'nonce'   => wp_create_nonce( 'mankai_bf_submit' ),
		),
		403
	);
}

/**
 * Reads what the booking form sent, through the booking request reader (src/portal/booking-request.php), which
 * takes the booking token as `nonce` or `_nonce` and checks it once per request.
 *
 * The request is read here and handed to the steps below as an array, so no step reads the request on its own.
 * The answers kept for the replay are the ones the PayPal order keeps (mankai_bf_checkout_post_data()).
 *
 * @return array<string,mixed> client_email, mode, session_type_key, form_post_id, booking_addons,
 *                             coupon_code, gc_id, book_date, book_time, appt_date, appt_slot,
 *                             return_page and post_data (the sanitized answers kept for later).
 */
function mankai_portal_stripe_booking_checkout_request() {
	return array(
		'client_email'     => mankai_bf_post_field( 'client_email', 'email' ),
		'mode'             => mankai_bf_post_field( 'mode', 'key', 'developer' ),
		'session_type_key' => mankai_bf_post_field( 'session_type_key', 'key' ),
		'form_post_id'     => mankai_bf_post_field( 'form_post_id', 'int', 0 ),
		'booking_addons'   => mankai_bf_post_field( 'booking_addons' ),
		'coupon_code'      => mankai_bf_post_field( 'coupon_code' ),
		'gc_id'            => mankai_bf_post_field( 'gc_id' ),
		'book_date'        => mankai_bf_post_field( '_cp_bf_book_date' ),
		'book_time'        => mankai_bf_post_field( '_cp_bf_book_time' ),
		'appt_date'        => mankai_bf_post_field( 'appt_date' ),
		'appt_slot'        => mankai_bf_post_field( 'appt_slot' ),
		'return_page'      => mankai_bf_post_field( 'return_page', 'url' ),
		'post_data'        => mankai_bf_checkout_post_data(),
	);
}

/**
 * The admin-ajax entry of mankai_portal_stripe_booking_checkout(): its work runs in an output buffer of its own, so stray
 * output cannot corrupt the JSON. The buffer helper is in the lazy booking-form module, loaded first.
 *
 * @return void
 */
function mankai_portal_stripe_booking_checkout_buffered() {
	if ( function_exists( 'mankai_portal_stripe_require_booking_form' ) ) {
		mankai_portal_stripe_require_booking_form();
	}
	if ( function_exists( 'mankai_bf_ajax_buffered' ) ) {
		mankai_bf_ajax_buffered( 'mankai_portal_stripe_booking_checkout' );
		return;
	}
	mankai_portal_stripe_booking_checkout();
}

/**
 * Checks the request is one the booking form sent, within its budget, and that Stripe is set up.
 *
 * Stripe checkout AJAX is eager; booking math lives in the lazy booking-form module.
 *
 * @return void
 */
function mankai_portal_stripe_booking_checkout_guard() {
	if ( function_exists( 'mankai_portal_stripe_require_booking_form' ) ) {
		mankai_portal_stripe_require_booking_form();
	}
	if ( ! check_ajax_referer( 'mankai_bf_submit', '_nonce', false ) ) {
		mankai_portal_stripe_booking_checkout_nonce_failure();
	}

	// SEC-003: bounded per-IP budget for external checkout creation.
	if ( function_exists( 'mankai_pi_rate_limit' ) ) {
		$rl = mankai_pi_rate_limit( 'bf_stripe_checkout', array( mankai_pi_client_ip() ), 20, 600 );
		if ( is_wp_error( $rl ) ) {
			wp_send_json_error( $rl->get_error_message() );
		}
	}

	if ( ! mankai_portal_stripe_is_configured() ) {
		wp_send_json_error( __( 'Stripe is not configured.', 'mankai-crm' ) );
	}

	if ( function_exists( 'mankai_portal_stripe_require_booking_form' ) ) {
		mankai_portal_stripe_require_booking_form();
	}

	// A guest whose typed email belongs to an account the booking may not attach to is stopped before Stripe.
	$guest_email = is_user_logged_in() ? '' : mankai_bf_post_field( 'client_email', 'email' );
	if ( '' !== $guest_email && function_exists( 'mankai_bf_guest_require_attachable_email' ) ) {
		mankai_bf_guest_require_attachable_email( $guest_email );
	}
}

/**
 * Works out what the booking costs, on the server, or ends the request.
 *
 * @param array<string,mixed> $request From mankai_portal_stripe_booking_checkout_request().
 * @param int                 $user_id Current client, 0 for a guest.
 * @return array<string,mixed> base_amount, amount, gc_deduct, gc_id, currency (lower case), desc and amount_cents.
 */
function mankai_portal_stripe_booking_checkout_plan( array $request, $user_id ) {
	// Server-side amount computation: never trust client-submitted amounts.
	// One source of truth shared with the PayPal order endpoint (PAY-001).
	if ( ! function_exists( 'mankai_bf_compute_public_checkout' ) ) {
		wp_send_json_error( __( 'Checkout is unavailable. Please contact us.', 'mankai-crm' ) );
	}
	$checkout = mankai_bf_compute_public_checkout(
		array(
			'mode'             => $request['mode'],
			'session_type_key' => $request['session_type_key'],
			'form_post_id'     => $request['form_post_id'],
			'booking_addons'   => $request['booking_addons'],
			'coupon_code'      => $request['coupon_code'],
			'gc_id'            => $request['gc_id'],
		),
		$user_id
	);
	if ( is_wp_error( $checkout ) ) {
		wp_send_json_error( $checkout->get_error_message() );
	}

	$settings    = $checkout['settings'];
	$base_amount = (float) $checkout['base_amount'];
	$amount      = (float) $checkout['amount'];
	$gc_deduct   = (float) $checkout['gc_deduct'];
	$gc_id       = $checkout['gc_card'] ? (string) $checkout['gc_card']['id'] : '';

	if ( $amount <= 0 ) {
		wp_send_json_error( __( 'No payment required after discounts.', 'mankai-crm' ) );
	}

	$currency = strtolower( $checkout['currency'] );
	if ( function_exists( 'mankai_portal_gateway_stripe_currency_lower' ) ) {
		$currency = mankai_portal_gateway_stripe_currency_lower( $currency );
	}
	$desc = sanitize_text_field( $settings['payment_label'] ?? __( 'Booking Payment', 'mankai-crm' ) );

	$amount_cents = mankai_portal_stripe_amount_to_minor_units( $amount, $currency );

	return array(
		'base_amount'  => $base_amount,
		'amount'       => $amount,
		'gc_deduct'    => $gc_deduct,
		'gc_id'        => $gc_id,
		'currency'     => $currency,
		'desc'         => $desc,
		'amount_cents' => $amount_cents,
	);
}

/**
 * Reads the slot the client picked and how long and for whom it is held while they pay.
 *
 * Invariant I2: reserve the slot before the customer is sent to Stripe.
 *
 * @param array<string,mixed> $request From mankai_portal_stripe_booking_checkout_request().
 * @param string              $token   Booking checkout token.
 * @return array{date:string,time:string,ttl:int,owner:string,active:bool} The hold to take (not taken yet).
 */
function mankai_portal_stripe_booking_checkout_hold_request( array $request, $token ) {
	if ( 'photographer' === $request['mode'] ) {
		$hold_date = $request['book_date'];
		$hold_time = $request['book_time'];
	} else {
		$hold_date = $request['appt_date'];
		$hold_time = $request['appt_slot'];
	}
	// Two lifetimes: the payload must outlive webhook retries (days), while the
	// slot hold and gift-card earmark only need to outlive the Stripe session,
	// which is created to expire first - so an abandoned attempt frees the slot
	// for everyone within the hour instead of blocking it for days.
	$hold_ttl = function_exists( 'mankai_pi_slot_hold_checkout_ttl' ) ? mankai_pi_slot_hold_checkout_ttl() : 1800;
	// Owned by this browser tab, so backing out of Stripe and paying again
	// re-enters the client's own hold instead of being told the slot is taken.
	$hold_owner = function_exists( 'mankai_pi_slot_hold_owner_from_request' ) ? mankai_pi_slot_hold_owner_from_request( $token ) : $token;

	return array(
		'date'   => $hold_date,
		'time'   => $hold_time,
		'ttl'    => $hold_ttl,
		'owner'  => $hold_owner,
		'active' => false,
	);
}

/**
 * Closes this tab's earlier checkout, checks the slot is still bookable and takes the hold.
 *
 * @param array<string,mixed>                                             $request From mankai_portal_stripe_booking_checkout_request().
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold    From mankai_portal_stripe_booking_checkout_hold_request().
 * @return array{date:string,time:string,ttl:int,owner:string,active:bool} The hold, active when it was taken.
 */
function mankai_portal_stripe_booking_checkout_take_hold( array $request, array $hold ) {
	$mode             = $request['mode'];
	$session_type_key = $request['session_type_key'];
	// The same tab starting checkout again: close its earlier, still-open Stripe
	// session so one booking can never be paid twice.
	$superseded = mankai_portal_stripe_supersede_open_booking_checkout( $hold['owner'] );
	if ( is_wp_error( $superseded ) ) {
		wp_send_json_error( $superseded->get_error_message() );
	}
	if ( $hold['date'] && $hold['time'] && 'photographer' === $mode && function_exists( 'mankai_bf_validate_booking_slot_for_addons' ) ) {
		$st_data = null;
		if ( $session_type_key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
			$found   = mankai_portal_get_session_type_by_key( $session_type_key );
			$st_data = is_array( $found ) ? $found : null;
		}
		$addons_raw = $request['booking_addons'];
		$slot_check = mankai_bf_validate_booking_slot_for_addons( $hold['date'], $hold['time'], $session_type_key, is_array( $st_data ) ? $st_data : array(), $addons_raw );
		if ( is_wp_error( $slot_check ) ) {
			wp_send_json_error( $slot_check->get_error_message() );
		}
	}
	if ( $hold['date'] && $hold['time'] && function_exists( 'mankai_pi_slot_hold_acquire' ) ) {
		$acquired = mankai_pi_slot_hold_acquire( $hold['date'], $hold['time'], $hold['owner'], $hold['ttl'], mankai_pi_slot_hold_request_visitors() );
		if ( is_wp_error( $acquired ) ) {
			wp_send_json_error( $acquired->get_error_message() );
		}
		$hold['active'] = true;
	}
	return $hold;
}

/**
 * Earmarks the gift-card part of the price for this checkout token, or ends the request (the guard set by
 * mankai_portal_stripe_booking_checkout_guard_holds() gives the slot back).
 *
 * Invariant I6: earmark the gift-card portion for this checkout token.
 *
 * @param array<string,mixed>                                             $plan    From mankai_portal_stripe_booking_checkout_plan().
 * @param string                                                          $token   Booking checkout token.
 * @param int                                                             $user_id Current client, 0 for a guest.
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold    The hold taken for this checkout.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_reserve_gift_card( array $plan, $token, $user_id, array $hold ) {
	$gc_id     = $plan['gc_id'];
	$gc_deduct = $plan['gc_deduct'];
	if ( $gc_id && $gc_deduct > 0 && function_exists( 'mankai_gc_reserve_for_stripe_booking' ) ) {
		$reserved = mankai_gc_reserve_for_stripe_booking( $gc_id, $gc_deduct, $token, $user_id, $hold['ttl'] );
		if ( is_wp_error( $reserved ) ) {
			wp_send_json_error( $reserved->get_error_message() ); // The hold is released by mankai_portal_stripe_booking_checkout_guard_holds().
		}
	}
}

/**
 * Keeps the pending booking (answers, price, hold) until Stripe confirms the payment.
 *
 * @param array<string,mixed>                                             $request     From mankai_portal_stripe_booking_checkout_request().
 * @param array<string,mixed>                                             $plan        From mankai_portal_stripe_booking_checkout_plan().
 * @param string                                                          $token       Booking checkout token.
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold        The hold taken for this checkout.
 * @param int                                                             $payload_ttl Seconds the pending booking lives.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_store_pending( array $request, array $plan, $token, array $hold, $payload_ttl ) {
	$all_post_data = $request['post_data'];

	$booking_payload = array(
		'status'          => 'pending_payment',
		'post_data'       => mankai_portal_doc_signer_stash( $all_post_data ),
		'amount'          => $plan['amount'],
		'base_amount'     => $plan['base_amount'],
		'gc_deduct'       => $plan['gc_deduct'],
		'gc_id'           => $plan['gc_id'],
		'currency'        => $plan['currency'],
		// The currency this client's screen showed and is agreeing to, under its
		// own key: stashing the paid Session writes the gateway's returned value
		// over `currency`, so only this survives to be compared at submit when
		// staff change Settings -> Tax & Currency mid-checkout. Mirrors the
		// PayPal order context, whose pinned currency is what capture checks.
		'pinned_currency' => strtoupper( $plan['currency'] ),
		'user_id'         => get_current_user_id(),
		'hold'            => $hold['active'] ? array(
			'date'  => $hold['date'],
			'time'  => $hold['time'],
			'owner' => $hold['owner'],
		) : array(),
	);
	if ( function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		mankai_pi_stripe_pending_put( 'booking', $token, $booking_payload );
	}
	set_transient( 'mankai_stripe_booking_' . $token, $booking_payload, $payload_ttl );
}

/**
 * The URLs Stripe sends the client to after paying and after backing out.
 *
 * @param array<string,mixed> $request From mankai_portal_stripe_booking_checkout_request().
 * @param string              $token   Booking checkout token.
 * @return array{0:string,1:string} The return URL (with Stripe's session id placeholder) and the cancel URL.
 */
function mankai_portal_stripe_booking_return_urls( array $request, $token ) {
	$session_type_key = $request['session_type_key'];
	$booking_base     = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? ( mankai_portal_get_portal_foundation_settings()['booking']['base_slug'] ?? 'book' )
		: 'book';
	$booking_page     = function_exists( 'mankai_fb_get_booking_page_permalink' )
		? mankai_fb_get_booking_page_permalink()
		: home_url( '/' . trim( (string) $booking_base, '/' ) . '/' );
	// Send the client back to the page they were booking on: the form may live
	// on an offering, Canvas or page-builder page rather than the booking slug.
	$return_page = $request['return_page'];
	if ( '' !== $return_page ) {
		$return_page = wp_validate_redirect( $return_page, '' );
		if ( '' !== $return_page ) {
			$booking_page = remove_query_arg( array( 'cp_stripe_booking_success', 'cp_stripe_booking_cancelled', 'cp_stripe_token', 'cp_stripe_session' ), $return_page );
		}
	}
	$form_post_id_url = $request['form_post_id'];
	$return_args      = function_exists( 'mankai_bf_stripe_booking_return_query_args' )
		? mankai_bf_stripe_booking_return_query_args( $token, $session_type_key, $form_post_id_url, false )
		: array(
			'cp_stripe_booking_success' => '1',
			'cp_stripe_token'           => $token,
			'cp_stripe_session'         => '{CHECKOUT_SESSION_ID}',
		);
	$return_url       = add_query_arg( $return_args, $booking_page );
	$return_url       = str_replace( '%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $return_url );
	$cancel_args      = function_exists( 'mankai_bf_stripe_booking_return_query_args' )
		? mankai_bf_stripe_booking_return_query_args( $token, $session_type_key, $form_post_id_url, true )
		: array(
			'cp_stripe_booking_cancelled' => '1',
			'cp_stripe_token'             => $token,
		);
	$cancel_url       = add_query_arg( $cancel_args, $booking_page );
	return array( $return_url, $cancel_url );
}

/**
 * The form body for Stripe's checkout-session call.
 *
 * @param array<string,mixed> $plan             From mankai_portal_stripe_booking_checkout_plan().
 * @param string              $token            Booking checkout token.
 * @param string              $session_type_key Session type key, or ''.
 * @param string              $return_url       Where Stripe sends the client after paying.
 * @param string              $cancel_url       Where Stripe sends the client after backing out.
 * @return array<string,mixed>
 */
function mankai_portal_stripe_booking_session_data( array $plan, $token, $session_type_key, $return_url, $cancel_url ) {
	$currency     = $plan['currency'];
	$session_data = array(
		'mode'                                          => 'payment',
		'success_url'                                   => $return_url,
		'cancel_url'                                    => $cancel_url,
		'line_items[0][price_data][currency]'           => $currency ? $currency : 'usd',
		'line_items[0][price_data][product_data][name]' => $plan['desc'],
		'line_items[0][price_data][unit_amount]'        => $plan['amount_cents'],
		'line_items[0][quantity]'                       => 1,
		'metadata[booking_token]'                       => $token,
		'metadata[amount]'                              => number_format( $plan['amount'], 2, '.', '' ),
		'metadata[type]'                                => 'booking',
		'metadata[session_type_key]'                    => $session_type_key,
	);

	$user = wp_get_current_user();
	if ( $user && $user->user_email ) {
		$session_data['customer_email'] = $user->user_email;
	}
	return $session_data;
}

/**
 * Creates the Stripe Checkout Session, expiring it before the slot hold expires.
 *
 * Expire the session before the slot hold expires, so nobody can pay for a
 * slot that has been released to other clients.
 *
 * @param array<string,mixed> $session_data From mankai_portal_stripe_booking_session_data().
 * @return array<string,mixed>|WP_Error Stripe's answer.
 */
function mankai_portal_stripe_booking_create_session( array $session_data ) {
	$with_expiry = $session_data;
	if ( defined( 'MANKAI_PI_CHECKOUT_SESSION_MINUTES' ) ) {
		$with_expiry['expires_at'] = time() + ( (int) MANKAI_PI_CHECKOUT_SESSION_MINUTES * 60 );
	}
	$result = mankai_portal_stripe_api_request( 'checkout/sessions', $with_expiry );
	if ( is_wp_error( $result ) && isset( $with_expiry['expires_at'] ) && false !== stripos( $result->get_error_message(), 'expires_at' ) ) {
		// Server clock far off from Stripe's: never fail checkout over the expiry.
		$result = mankai_portal_stripe_api_request( 'checkout/sessions', $session_data );
	}
	return $result;
}

/**
 * Undoes the reservations a checkout claimed when Stripe would not start it (invariants I2/I6).
 *
 * @param string                                                          $token Booking checkout token.
 * @param array<string,mixed>                                             $plan  From mankai_portal_stripe_booking_checkout_plan().
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold  The hold taken for this checkout.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_undo( $token, array $plan, array $hold ) {
	if ( $hold['active'] && function_exists( 'mankai_pi_slot_hold_release' ) ) {
		mankai_pi_slot_hold_release( $hold['date'], $hold['time'], $hold['owner'] );
	}
	if ( $plan['gc_id'] && $plan['gc_deduct'] > 0 && function_exists( 'mankai_gc_release_stripe_booking_reservation' ) ) {
		mankai_gc_release_stripe_booking_reservation( $token );
	}
	delete_transient( 'mankai_stripe_booking_' . $token );
	if ( function_exists( 'mankai_pi_stripe_pending_delete' ) ) {
		mankai_pi_stripe_pending_delete( 'booking', $token );
	}
}

/**
 * Binds the new Stripe session to the pending booking and to the client's tab.
 *
 * @param array<string,mixed>                                             $result Stripe's checkout session.
 * @param string                                                          $token  Booking checkout token.
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold The hold taken for this checkout.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_bind_session( $result, $token, array $hold ) {
	if ( function_exists( 'mankai_pi_stripe_pending_bind_session' ) && ! empty( $result['id'] ) ) {
		mankai_pi_stripe_pending_bind_session( 'booking', $token, (string) $result['id'] );
	}
	if ( 0 === strpos( (string) $hold['owner'], 'v_' ) && ! empty( $result['id'] ) ) {
		set_transient(
			'mankai_stripe_owner_cs_' . md5( (string) $hold['owner'] ),
			array(
				'cs_id' => (string) $result['id'],
				'token' => $token,
			),
			$hold['ttl']
		);
	}
}

/**
 * From the moment the slot is held until the client is sent to Stripe, every way the request ends gives the slot
 * hold and the gift-card earmark back (and forgets the pending booking): a refused gift card, a refused signed
 * agreement, Stripe failing, or any other error reply. A JSON reply ends the request with wp_die(), so the release
 * runs as a shutdown function; mankai_portal_stripe_booking_checkout_keep_holds() stands it down once Stripe's page
 * is ready.
 *
 * @param string                                                          $token Booking checkout token.
 * @param array<string,mixed>                                             $plan  From mankai_portal_stripe_booking_checkout_plan().
 * @param array{date:string,time:string,ttl:int,owner:string,active:bool} $hold  The hold taken for this checkout.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_guard_holds( $token, array $plan, array $hold ) {
	mankai_portal_stripe_booking_checkout_open_holds(
		(string) $token,
		array(
			'plan' => $plan,
			'hold' => $hold,
		)
	);
	register_shutdown_function( 'mankai_portal_stripe_booking_checkout_release_open_holds' );
}

/**
 * The checkout reached Stripe: its hold and earmark stay until Stripe confirms or the session expires.
 *
 * @param string $token Booking checkout token.
 * @return void
 */
function mankai_portal_stripe_booking_checkout_keep_holds( $token ) {
	mankai_portal_stripe_booking_checkout_open_holds( (string) $token, null );
}

/**
 * The checkouts of this request whose holds are still to be given back if the request ends.
 *
 * @param string|null                    $token Token to add or drop; null only reads.
 * @param array<string,mixed>|null|false $entry The plan and hold to keep, null to drop the token, false to read.
 * @return array<string,array<string,mixed>> Token => plan and hold.
 */
function mankai_portal_stripe_booking_checkout_open_holds( $token = null, $entry = false ) {
	static $open = array();
	if ( null !== $token && null === $entry ) {
		unset( $open[ $token ] );
	} elseif ( null !== $token && is_array( $entry ) ) {
		$open[ $token ] = $entry;
	}
	return $open;
}

/**
 * Shutdown: gives back the hold and earmark of every checkout this request started and did not send to Stripe.
 *
 * @return void
 */
function mankai_portal_stripe_booking_checkout_release_open_holds() {
	foreach ( mankai_portal_stripe_booking_checkout_open_holds() as $token => $entry ) {
		mankai_portal_stripe_booking_checkout_keep_holds( (string) $token );
		$hold = $entry['hold'];
		if ( mankai_portal_stripe_booking_checkout_earlier_session_open( (string) $hold['owner'], (string) $token ) ) {
			$hold['active'] = false; // The tab's earlier Stripe page can still be paid, and it pays for this slot.
		}
		mankai_portal_stripe_booking_checkout_undo( (string) $token, $entry['plan'], $hold );
	}
}

/**
 * Whether this browser tab still has an earlier Stripe Checkout session on record that was not confirmed closed:
 * mankai_portal_stripe_supersede_open_booking_checkout() (stripe.php) forgets the record only once Stripe says the
 * session is closed or expired, and keeps it when the lookup or the expiry failed. Such a session can still be paid,
 * and the tab's slot hold is shared with it (one hold per tab), so a failed retry must not give that slot away.
 *
 * @param string $owner The tab's hold owner ('v_…').
 * @param string $token This checkout's token.
 * @return bool
 */
function mankai_portal_stripe_booking_checkout_earlier_session_open( $owner, $token ) {
	if ( 0 !== strpos( (string) $owner, 'v_' ) ) {
		return false;
	}
	$prev = get_transient( 'mankai_stripe_owner_cs_' . md5( (string) $owner ) );
	return is_array( $prev ) && ! empty( $prev['cs_id'] ) && (string) ( $prev['token'] ?? '' ) !== (string) $token;
}

/**
 * Release slot hold + gift-card reservation for an abandoned/failed Stripe booking checkout (moved here from stripe.php).
 * An unpaid checkout is announced as abandoned first, while its row still exists
 * (mankai_abandoned_checkout_announce(), src/features/payment-integrity/abandoned-checkouts.php).
 *
 * @param string $token Booking checkout token.
 * @return void
 */
function mankai_portal_stripe_release_booking_checkout_reservations( $token ) {
	$token = sanitize_text_field( (string) $token );
	if ( '' === $token ) {
		return;
	}
	if ( function_exists( 'mankai_pi_stripe_booking_completed_id' ) && mankai_pi_stripe_booking_completed_id( $token ) ) {
		return;
	}
	$stored = function_exists( 'mankai_pi_stripe_booking_row' ) ? mankai_pi_stripe_booking_row( $token ) : get_transient( 'mankai_stripe_booking_' . $token );
	if ( is_array( $stored ) && in_array( (string) ( $stored['status'] ?? '' ), array( 'paid', 'completed' ), true ) ) {
		return;
	}
	if ( is_array( $stored ) ) {
		$hold  = isset( $stored['hold'] ) && is_array( $stored['hold'] ) ? $stored['hold'] : array();
		$owner = (string) ( $hold['owner'] ?? $token );
		// A newer checkout from the same browser tab owns this hold now (the
		// client came back and paid again): leave it in place.
		$latest     = 0 === strpos( $owner, 'v_' ) ? get_transient( 'mankai_stripe_owner_cs_' . md5( $owner ) ) : false;
		$superseded = is_array( $latest ) && ! empty( $latest['token'] ) && ! hash_equals( (string) $latest['token'], $token );
		// Abandoned, unless the client went on to a newer checkout from the same tab.
		if ( ! $superseded && function_exists( 'mankai_abandoned_checkout_announce' ) ) {
			mankai_abandoned_checkout_announce( $token, $stored );
		}
		if ( ! $superseded && ! empty( $hold['date'] ) && ! empty( $hold['time'] ) && function_exists( 'mankai_pi_slot_hold_release' ) ) {
			mankai_pi_slot_hold_release( (string) $hold['date'], (string) $hold['time'], $owner );
		}
		delete_transient( 'mankai_stripe_booking_' . $token );
	}
	if ( function_exists( 'mankai_pi_stripe_pending_delete' ) ) {
		mankai_pi_stripe_pending_delete( 'booking', $token );
	}
	if ( function_exists( 'mankai_gc_release_stripe_booking_reservation' ) ) {
		mankai_gc_release_stripe_booking_reservation( $token );
	}
}
