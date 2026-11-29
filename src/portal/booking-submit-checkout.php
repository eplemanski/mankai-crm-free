<?php
/**
 * Booking submit, part 2: checkout. Coupon, gift card, contract, slot holds, the gateway, the account.
 *
 * Steps of mankai_bf_ajax_submit_form() (src/portal/booking-form.php) from the discount through the payment
 * capture to the deferred account creation, in invariant order (PAY-001..PAY-005, I1-I7).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

/**
 * Validate the posted coupon (its use is only counted after the booking and payment succeed).
 *
 * @param int $user_id Logged-in client, or 0.
 * @return array<string,mixed> coupon_pct, coupon_applies, coupon_data, coupon_user_id.
 */
function mankai_bf_submit_coupon( $user_id ) {
	// Coupon validation at submit (used_count increments only after successful booking + payment).
	$coupon_id      = mankai_bf_post_field( 'coupon_id' );
	$coupon_code    = mankai_bf_post_field( 'coupon_code' );
	$coupon_pct     = 0;
	$coupon_applies = '';
	$coupon_data    = null;
	$coupon_user_id = absint( $user_id );

	if ( $coupon_id ) {
		$reserve = mankai_coupon_check_and_reserve( $coupon_id, $coupon_user_id );
		if ( ! empty( $reserve['valid'] ) ) {
			$coupon_data = $reserve['coupon'];
			$coupon_pct  = (float) ( $coupon_data['discount_pct'] ?? 0 );
			// Same default as the checkout amount (mankai_bf_compute_public_checkout), so the
			// charged total and this submit agree for coupons saved without the setting.
			$coupon_applies = $coupon_data['applies_to'] ?? 'both';
		}
	}

	return array(
		'coupon_pct'     => $coupon_pct,
		'coupon_applies' => $coupon_applies,
		'coupon_data'    => $coupon_data,
		'coupon_user_id' => $coupon_user_id,
	);
}

/**
 * Checkout amount after the coupon, and the discount it gave (a coupon that does not apply to this payment mode is dropped).
 *
 * @param array      $settings       Form settings.
 * @param array|null $coupon_data    Validated coupon, if any.
 * @param float|int  $coupon_pct     Coupon percent.
 * @param string     $coupon_applies What the coupon applies to.
 * @return array<string,mixed> original_payment, effective_payment, bf_coupon_discount, bf_coupon_session_discount, coupon_data, coupon_pct, effective_payment_pre_gc.
 */
function mankai_bf_submit_discount( $settings, $coupon_data, $coupon_pct, $coupon_applies ) {
	// Calculate effective payment amount after coupon
	$original_payment  = (float) ( $settings['payment_amount'] ?? 0 );
	$effective_payment = $original_payment;
	// Audit B2-04: the realised discount in currency, captured where it is
	// decided so no later surface has to re-derive it. This is the CHECKOUT leg
	// only - the money the client did not pay at booking. The session-total leg
	// (coupons that apply to the session price) is captured separately below as
	// $bf_coupon_session_discount; the two are NOT summed, because for a
	// pay-in-full booking they are the same money seen twice.
	$bf_coupon_discount         = 0.0;
	$bf_coupon_session_discount = 0.0;
	if ( $coupon_data && $coupon_pct > 0 ) {
		$bpm_c = $settings['booking_payment_mode'] ?? 'retainer';
		$apply = false;
		if ( 'both' === $coupon_applies ) {
			$apply = true;
		} elseif ( 'retainer' === $coupon_applies && 'pay_in_full' !== $bpm_c ) {
			$apply = true;
		} elseif ( 'session' === $coupon_applies && 'pay_in_full' === $bpm_c ) {
			$apply = true;
		}
		if ( $apply ) {
			$on_price           = $original_payment > 0 && in_array( $coupon_applies, array( 'session', 'both' ), true ) ? mankai_bf_session_coupon_checkout_amount( $settings, $coupon_pct ) : null;
			$effective_payment  = null !== $on_price ? $on_price : round( $original_payment * ( 1 - $coupon_pct / 100 ), 2 );
			$bf_coupon_discount = round( $original_payment - $effective_payment, 2 );
		} else {
			$coupon_data = null;
			$coupon_pct  = 0;
		}
	}
	if ( $effective_payment < 0 ) {
		$effective_payment = 0;
	}

	$effective_payment_pre_gc = $effective_payment;

	return array(
		'original_payment'           => $original_payment,
		'effective_payment'          => $effective_payment,
		'bf_coupon_discount'         => $bf_coupon_discount,
		'bf_coupon_session_discount' => $bf_coupon_session_discount,
		'coupon_data'                => $coupon_data,
		'coupon_pct'                 => $coupon_pct,
		'effective_payment_pre_gc'   => $effective_payment_pre_gc,
	);
}

/**
 * The checkout token binding this submit to its slot hold and gift-card reservation, and whose hold it is.
 *
 * @param bool   $payment_required Whether this checkout charges.
 * @param string $payment_txn      Payment reference the page sent.
 * @param bool   $is_free_submit   Whether a coupon or gift card claims to cover the charge.
 * @param bool   $is_stripe_txn    Whether the reference is a Stripe checkout.
 * @return array<string,mixed> bf_pp_ctx, bf_checkout_token, bf_hold_owner.
 */
function mankai_bf_submit_checkout_binding( $payment_required, $payment_txn, $is_free_submit, $is_stripe_txn ) {
	// Checkout token: binds this submit to the slot hold + gift-card
	// reservation created when the external checkout started.
	// PayPal → internal token stored in the server-created order's binding
	// context; Stripe → the checkout token embedded in payment_txn.
	$bf_pp_ctx         = null;
	$bf_checkout_token = '';
	if ( $payment_required && $payment_txn && ! $is_free_submit ) {
		if ( $is_stripe_txn ) {
			$bf_checkout_token = substr( $payment_txn, 7 );
		} else {
			$bf_pp_ctx = mankai_pi_paypal_order_ctx_get( $payment_txn );
			if ( is_array( $bf_pp_ctx ) ) {
				$bf_checkout_token = (string) ( $bf_pp_ctx['token'] ?? '' );
			}
		}
	}

	// Slot-hold owner for this submit: the owner recorded when checkout started,
	// else the page's own per-tab owner (free submits), else the checkout token.
	// A client's own earlier checkout attempt must never block their booking.
	$bf_hold_owner = $bf_checkout_token;
	if ( $is_stripe_txn && '' !== $bf_checkout_token ) {
		$bf_stripe_row = mankai_pi_stripe_booking_row( $bf_checkout_token );
		if ( is_array( $bf_stripe_row ) && ! empty( $bf_stripe_row['hold']['owner'] ) ) {
			$bf_hold_owner = (string) $bf_stripe_row['hold']['owner'];
		}
	} elseif ( is_array( $bf_pp_ctx ) && ! empty( $bf_pp_ctx['hold']['owner'] ) ) {
		$bf_hold_owner = (string) $bf_pp_ctx['hold']['owner'];
	} elseif ( '' === $bf_checkout_token ) {
		$bf_hold_owner = mankai_pi_slot_hold_owner_from_request( '' );
	}

	return array(
		'bf_pp_ctx'         => $bf_pp_ctx,
		'bf_checkout_token' => $bf_checkout_token,
		'bf_hold_owner'     => $bf_hold_owner,
	);
}

/**
 * Take the gift card off the checkout amount (ownership- and reservation-aware, invariants I3 and I6).
 *
 * @param int       $user_id           Logged-in client, or 0.
 * @param string    $bf_checkout_token Checkout token (its own reservation is spendable).
 * @param float|int $effective_payment Checkout amount after the coupon.
 * @param array     $settings          Form settings.
 * @return array<string,mixed> gc_id, gc_card, effective_payment, settings.
 */
function mankai_bf_submit_gift_card( $user_id, $bf_checkout_token, $effective_payment, $settings ) {
	// Gift card: deduct from retainer, carry remainder to session price.
	// Ownership-aware (invariant I3: bound cards need login / the owning
	// account) and reservation-aware (invariant I6: only the available
	// balance — plus this checkout's own earmark — is spendable).
	$gc_id         = mankai_bf_post_field( 'gc_id' );
	$gc_deduct_amt = mankai_portal_to_float( mankai_bf_post_field( 'gc_deduct', 'text', 0 ) );
	$gc_card       = null;
	$gc_carry_over = 0;

	// Applied whenever a card is attached, exactly like the checkout amount was
	// computed - never gated on the page's own (possibly stale) deduction figure.
	if ( $gc_id ) {
		$gc_check = mankai_gc_validate_for_user_by_id( $gc_id, (int) $user_id );
		if ( is_wp_error( $gc_check ) ) {
			// Bound-card violations are hard errors (I3); other invalid cards
			// keep legacy silent-skip behavior for stale client state.
			if ( in_array( $gc_check->get_error_code(), array( 'cp_gc_login', 'cp_gc_owner' ), true ) ) {
				wp_send_json_error( array( 'message' => $gc_check->get_error_message() ) );
			}
			$gc_card = null;
		} else {
			$gc_card = $gc_check;
		}
		if ( $gc_card ) {
			$gc_available      = mankai_gc_get_available_balance( $gc_id, $bf_checkout_token );
			$retainer_deduct   = min( $gc_available, $effective_payment );
			$effective_payment = round( $effective_payment - $retainer_deduct, 2 );
			$gc_carry_over     = round( $gc_available - $retainer_deduct, 2 );
		}
	}

	if ( $effective_payment < 0 ) {
		$effective_payment = 0;
	}
	$settings['payment_amount'] = $effective_payment;

	return array(
		'gc_id'             => $gc_id,
		'gc_card'           => $gc_card,
		'effective_payment' => $effective_payment,
		'settings'          => $settings,
	);
}

/**
 * A free-submit marker (COUPON_100PCT / GC_COVERED) only counts when the server-side math leaves nothing to pay.
 *
 * @param bool      $payment_required  Whether this checkout charges.
 * @param bool      $is_free_submit    Whether a free-submit marker was sent.
 * @param float|int $effective_payment Amount still due.
 */
function mankai_bf_submit_require_coverage( $payment_required, $is_free_submit, $effective_payment ) {
	// Free-submit tokens (COUPON_100PCT / GC_COVERED) must only apply when server-side math shows $0 due.
	// Never record a completed retainer when a positive amount remains without a real gateway capture.
	if ( $payment_required && $is_free_submit && $effective_payment > 0.02 ) {
		wp_send_json_error(
			array(
				'message' => __( 'Payment is required. A valid coupon or gift card must cover the full amount, or complete checkout with PayPal or Stripe.', 'mankai-crm' ),
			)
		);
	}
}

/**
 * The coverage check, then, for a booking a gift card pays in full (GC_COVERED), a hold on the card for the
 * whole amount before the booking is made. Without it the booking was marked paid first and the card debited
 * after, so two bookings on one card could both go through with the second never paid. A card that can no
 * longer cover the amount refuses the booking; the hold is released if the booking does not complete.
 *
 * @param bool       $payment_required         Whether this checkout charges.
 * @param bool       $is_free_submit           Whether a free-submit marker was sent.
 * @param float|int  $effective_payment        Amount still due after the gift card.
 * @param array|null $gc_card                  Validated gift card, if any.
 * @param float|int  $effective_payment_pre_gc Amount due before the gift card.
 * @param string     $bf_checkout_token        Checkout token (empty for free submits).
 * @param int        $user_id                  Logged-in client, or 0.
 * @return string Token the gift-card debit spends its hold with.
 */
function mankai_bf_submit_require_coverage_and_hold_card( $payment_required, $is_free_submit, $effective_payment, $gc_card, $effective_payment_pre_gc, $bf_checkout_token, $user_id ) {
	mankai_bf_submit_require_coverage( $payment_required, $is_free_submit, $effective_payment );

	$amount = round( (float) $effective_payment_pre_gc, 2 );
	if ( ! $payment_required || ! $is_free_submit || ! $gc_card || $amount <= 0 ) {
		return (string) $bf_checkout_token;
	}

	$token = 'gcfree_' . ( mankai_pi_token() );
	$held  = mankai_gc_reserve_for_stripe_booking( (string) $gc_card['id'], $amount, $token, (int) $user_id, 15 * MINUTE_IN_SECONDS );
	if ( is_wp_error( $held ) ) {
		wp_send_json_error( array( 'message' => $held->get_error_message() ) );
	}
	mankai_bf_compensation_register(
		'gc_free_hold',
		array(
			'type'  => 'gc_release',
			'token' => $token,
		)
	);
	return $token;
}

/**
 * The checkout contract must be agreed and signed BEFORE any charge (invariant I7 ordering).
 *
 * The agreement kept as signed is the text the client's page showed: drawn again from the same answers, and
 * refused when it no longer matches what they read (mankai_bf_contract_signed_shown()).
 *
 * @param array      $settings         Form settings.
 * @param array|null $bf_submit_st_row Session type row as booked.
 * @param array|null $addon_validation Validated add-ons (the total the agreement states includes them).
 * @return array<string,mixed> contract_signed, signature, contract (the agreement as shown, or null).
 */
function mankai_bf_submit_contract( $settings, $bf_submit_st_row, $addon_validation = null ) {
	// Contract must validate BEFORE any charge: a failed check after capture
	// would strand the customer's money (invariant I7 ordering).
	$bf_submit_contract_pack = mankai_fb_prepare_booking_contract_body( $settings, $bf_submit_st_row, '', null );
	$bf_contract_at_checkout = mankai_fb_booking_contract_at_checkout( $bf_submit_st_row, $settings, $bf_submit_contract_pack );
	$contract_signed         = false;
	$signature               = '';
	$shown                   = null;
	if ( $bf_contract_at_checkout ) {
		$signature = mankai_bf_post_field( 'signature' );
		$agree     = ! empty( mankai_bf_post_field( 'contract_agree' ) );
		if ( ! $agree || mb_strlen( trim( $signature ) ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Please agree to the contract and enter your full name as your signature.', 'mankai-crm' ) ) );
		}
		$contract_signed = true;
		$shown           = mankai_bf_contract_signed_shown( (array) $settings, $bf_submit_st_row, $addon_validation );
	}

	return array(
		'contract_signed' => $contract_signed,
		'signature'       => $signature,
		'contract'        => $shown,
	);
}

/**
 * Slot availability, holds and the short date lock, all BEFORE capture (PAY-002, invariant I2).
 *
 * @param string $mode             photographer or developer.
 * @param string $session_type_key Session type key.
 * @param array  $settings         Form settings.
 * @param bool   $appt_included    Whether the intake form has an appointment step.
 * @param string $bf_hold_owner    Slot-hold owner for this submit.
 * @return array<string,mixed> bf_st_data, bf_book_date, bf_book_time, bf_slot_lock_active, bf_appt_date, bf_appt_time, bf_appt_lock_active.
 */
function mankai_bf_submit_hold_slots( $mode, $session_type_key, $settings, $appt_included, $bf_hold_owner ) {
	// ─── Slot availability + holds BEFORE capture (PAY-002, invariant I2) ───
	// Every slot decision happens pre-charge so a losing request fails without
	// money moving. The short transient lock guards the critical section from
	// here through entity insert; the long-lived hold (acquired at checkout
	// start) is verified for ownership and consumed after the entity commits.
	$bf_st_data          = null;
	$bf_book_date        = '';
	$bf_book_time        = '';
	$bf_slot_lock_active = false;
	$bf_appt_date        = '';
	$bf_appt_time        = '';
	$bf_appt_lock_active = false;

	if ( 'photographer' === $mode ) {
		list( $bf_st_data, $bf_book_date, $bf_book_time, $bf_slot_lock_active ) = mankai_bf_submit_hold_session_slot( $session_type_key, $bf_hold_owner, $bf_st_data, $bf_slot_lock_active );
	} else {
		list( $bf_appt_date, $bf_appt_time, $bf_appt_lock_active ) = mankai_bf_submit_hold_appointment_slot( $settings, $appt_included, $bf_hold_owner, $bf_appt_date, $bf_appt_time, $bf_appt_lock_active );
	}

	return array(
		'bf_st_data'          => $bf_st_data,
		'bf_book_date'        => $bf_book_date,
		'bf_book_time'        => $bf_book_time,
		'bf_slot_lock_active' => $bf_slot_lock_active,
		'bf_appt_date'        => $bf_appt_date,
		'bf_appt_time'        => $bf_appt_time,
		'bf_appt_lock_active' => $bf_appt_lock_active,
	);
}

/**
 * Photographer bookings: refuse a slot another checkout holds, take the date lock and validate the date and time.
 *
 * @param string     $session_type_key    Session type key.
 * @param string     $bf_hold_owner       Slot-hold owner for this submit.
 * @param array|null $bf_st_data          Session type row (null until found).
 * @param bool       $bf_slot_lock_active Whether the date lock is held (false until taken).
 * @return array array( session type row, date, time, whether the date lock is held ).
 */
function mankai_bf_submit_hold_session_slot( $session_type_key, $bf_hold_owner, $bf_st_data, $bf_slot_lock_active ) {
	$st_settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types       = is_array( $st_settings['session_types'] ?? null ) ? $st_settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ( $st['key'] ?? '' ) === $session_type_key ) {
			$bf_st_data = $st;
			break;
		}
	}

	$bf_book_date = mankai_bf_post_field( '_cp_bf_book_date' );
	$bf_book_time = mankai_bf_post_field( '_cp_bf_book_time' );

	// A session is never booked without a real day and start time (a crafted request could leave them out).
	$bf_slot_error = mankai_bf_slot_request_error( $bf_book_date, $bf_book_time );
	if ( '' !== $bf_slot_error ) {
		wp_send_json_error(
			array(
				'message' => $bf_slot_error,
				'code'    => 'cp_bf_invalid_slot',
			)
		);
	}
	if ( mankai_pi_slot_hold_blocked_for( $bf_book_date, $bf_book_time, $bf_hold_owner ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'This time slot is currently being booked by someone else. Please choose a different time or try again in a few minutes.', 'mankai-crm' ),
				'code'    => 'cp_bf_slot_held',
			)
		);
	}
	if ( ! mankai_bf_acquire_cal_slot_lock( $bf_book_date, $bf_book_time ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Another booking for this date is being finalized right now. Please try again in a moment.', 'mankai-crm' ),
				'code'    => 'cp_bf_slot_busy',
			)
		);
	}
	$bf_slot_lock_active                 = true;
	$GLOBALS['mankai_bf_slot_lock_held'] = array( $bf_book_date, $bf_book_time );
	register_shutdown_function( 'mankai_bf_slot_lock_shutdown_release' );
	$bf_addons_raw = mankai_bf_post_field( 'booking_addons', 'text', mankai_bf_post_field( '_cp_bf_booking_addons_json' ) );
	$slot_check    = function_exists( 'mankai_bf_validate_booking_slot_for_addons' )
		? mankai_bf_validate_booking_slot_for_addons( $bf_book_date, $bf_book_time, $session_type_key, $bf_st_data ?: array(), $bf_addons_raw ) // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged: the left side must be evaluated once.
		: mankai_bf_validate_booking_slot( $bf_book_date, $bf_book_time, $session_type_key, $bf_st_data ?: array() ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged: the left side must be evaluated once.
	if ( is_wp_error( $slot_check ) ) {
		wp_send_json_error(
			array(
				'message' => $slot_check->get_error_message(),
				'code'    => 'cp_bf_slot_unavailable', // The page draws its calendar again and asks for another time.
			)
		);
	}

	return array( $bf_st_data, $bf_book_date, $bf_book_time, $bf_slot_lock_active );
}

/**
 * Inquiry appointments: refuse a slot another checkout holds, take the date lock and validate the date and time.
 *
 * @param array  $settings            Form settings.
 * @param bool   $appt_included       Whether the intake form has an appointment step.
 * @param string $bf_hold_owner       Slot-hold owner for this submit.
 * @param string $bf_appt_date        Appointment date (empty until read).
 * @param string $bf_appt_time        Appointment time (empty until read).
 * @param bool   $bf_appt_lock_active Whether the date lock is held (false until taken).
 * @return array array( date, time, whether the date lock is held ).
 */
function mankai_bf_submit_hold_appointment_slot( $settings, $appt_included, $bf_hold_owner, $bf_appt_date, $bf_appt_time, $bf_appt_lock_active ) {
	$bf_appt_buffer_st = array(
		'buffer_before' => (int) ( $settings['buffer_before'] ?? 0 ),
		'buffer_after'  => (int) ( $settings['buffer_after'] ?? 0 ),
	);
	if ( ! empty( mankai_bf_post_field( 'appt_date' ) ) && ! empty( $appt_included ) ) {
		$bf_appt_date = mankai_bf_post_field( 'appt_date' );
		$bf_appt_time = mankai_bf_post_field( 'appt_slot' );
		if ( $bf_appt_date && $bf_appt_time ) {
			if ( mankai_pi_slot_hold_blocked_for( $bf_appt_date, $bf_appt_time, $bf_hold_owner ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'This time slot is currently being booked by someone else. Please choose a different time or try again in a few minutes.', 'mankai-crm' ),
						'code'    => 'cp_bf_slot_held',
					)
				);
			}
			if ( ! mankai_bf_acquire_cal_slot_lock( $bf_appt_date, $bf_appt_time ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Another booking for this date is being finalized right now. Please try again in a moment.', 'mankai-crm' ),
						'code'    => 'cp_bf_slot_busy',
					)
				);
			}
			$bf_appt_lock_active                 = true;
			$GLOBALS['mankai_bf_slot_lock_held'] = array( $bf_appt_date, $bf_appt_time );
			register_shutdown_function( 'mankai_bf_slot_lock_shutdown_release' );
			// Same occupancy length the appointment picker used to offer the slot.
			$appt_check = mankai_bf_validate_booking_slot( $bf_appt_date, $bf_appt_time, '', $bf_appt_buffer_st, (int) ( $settings['slot_duration'] ?? 0 ) );
			if ( is_wp_error( $appt_check ) ) {
				wp_send_json_error(
					array(
						'message' => $appt_check->get_error_message(),
						'code'    => 'cp_bf_slot_unavailable',
					)
				);
			}
		} elseif ( $bf_appt_date ) {
			$appt_check = mankai_bf_validate_booking_slot( $bf_appt_date, '', '', $bf_appt_buffer_st );
			if ( is_wp_error( $appt_check ) ) {
				wp_send_json_error( array( 'message' => $appt_check->get_error_message() ) );
			}
		}
	}

	return array( $bf_appt_date, $bf_appt_time, $bf_appt_lock_active );
}

/**
 * Claim one coupon use atomically BEFORE capture (PAY-005, invariant I5); a failure exit releases it.
 *
 * @param array|null $coupon_data Applied coupon, if any.
 */
function mankai_bf_submit_reserve_coupon( $coupon_data ) {
	// ─── Coupon reservation BEFORE capture (PAY-005, invariant I5) ───
	// Capacity is claimed atomically; any failure exit (including process
	// death) releases it via the shutdown compensation.
	if ( $coupon_data ) {
		$bf_coupon_reserved = mankai_coupon_increment_usage( (string) $coupon_data['id'] );
		if ( is_wp_error( $bf_coupon_reserved ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This coupon is no longer available. Please remove it and try again.', 'mankai-crm' ),
					'code'    => $bf_coupon_reserved->get_error_code(),
				)
			);
		}
		mankai_bf_compensation_register(
			'coupon',
			array(
				'type'      => 'coupon_release',
				'coupon_id' => (string) $coupon_data['id'],
			)
		);
	}
}

/**
 * The currency the gateway must report (server-side totals are final from here on).
 *
 * @param array $settings      Form settings.
 * @param bool  $is_stripe_txn Whether the payment is a Stripe checkout.
 * @return string ISO currency code.
 */
function mankai_bf_submit_expected_currency( $settings, $is_stripe_txn ) {
	// ─── Gateway capture / verify (PAY-001, invariant I1) ───
	// Server-side totals are final; duplicate submissions exited above without
	// capturing. Currency, amount, and the server-created order binding are
	// all enforced; a post-capture mismatch refunds automatically.
	$bf_expected_currency = strtoupper( (string) ( $settings['payment_currency'] ?? mankai_portal_get_default_currency() ) );
	if ( ! $is_stripe_txn ) {
		$bf_expected_currency = mankai_portal_gateway_paypal_currency_code( $bf_expected_currency );
	}

	return $bf_expected_currency;
}

/**
 * Capture the server-created PayPal order after checking it still matches this submit's slot and gift card.
 *
 * @param array|null $bf_pp_ctx            Server-side order context.
 * @param string     $mode                 photographer or developer.
 * @param string     $bf_book_date         Booked date.
 * @param string     $bf_book_time         Booked time.
 * @param string     $bf_appt_date         Appointment date.
 * @param string     $bf_appt_time         Appointment time.
 * @param string     $bf_checkout_token    Checkout token.
 * @param string     $payment_txn          PayPal order id.
 * @param string     $bf_expected_currency Checkout currency.
 * @param float|int  $effective_payment    Amount due.
 * @return array array( capture id, payment status ).
 */
function mankai_bf_submit_capture_paypal( $bf_pp_ctx, $mode, $bf_book_date, $bf_book_time, $bf_appt_date, $bf_appt_time, $bf_checkout_token, $payment_txn, $bf_expected_currency, $effective_payment ) {
	// Bound-context consistency: the hold and gift card attached to the
	// server-created order must be the ones this submit is using.
	if ( is_array( $bf_pp_ctx ) ) {
		$ctx_hold = isset( $bf_pp_ctx['hold'] ) && is_array( $bf_pp_ctx['hold'] ) ? $bf_pp_ctx['hold'] : array();
		$sub_date = ( 'photographer' === $mode ) ? $bf_book_date : $bf_appt_date;
		$sub_time = ( 'photographer' === $mode ) ? $bf_book_time : $bf_appt_time;
		if ( ! empty( $ctx_hold['date'] ) && ( $ctx_hold['date'] !== $sub_date || (string) ( $ctx_hold['time'] ?? '' ) !== (string) $sub_time ) ) {
			wp_send_json_error( array( 'message' => __( 'Your selected time changed after payment was prepared. You have not been charged. Please retry the payment step.', 'mankai-crm' ) ) );
		}
		$ctx_gc = isset( $bf_pp_ctx['gc'] ) && is_array( $bf_pp_ctx['gc'] ) ? $bf_pp_ctx['gc'] : array();
		if ( ! empty( $ctx_gc['id'] ) ) {
			$gc_res_check = mankai_gc_verify_stripe_booking_reservation( $bf_checkout_token, (string) $ctx_gc['id'], (float) ( $ctx_gc['amount'] ?? 0 ) );
			if ( is_wp_error( $gc_res_check ) ) {
				wp_send_json_error(
					array(
						'message' => $gc_res_check->get_error_message(),
						'code'    => $gc_res_check->get_error_code(), // cp_gc_reservation_expired, _missing or _mismatch.
					)
				);
			}
		}
	}

	$capture_result = mankai_pi_paypal_capture_order_verified(
		$payment_txn,
		array(
			'currency' => $bf_expected_currency,
			'amount'   => (float) $effective_payment,
			'purpose'  => 'booking',
		),
		true
	);
	if ( is_wp_error( $capture_result ) ) {
		wp_send_json_error(
			array(
				'message' => $capture_result->get_error_message(),
				'code'    => $capture_result->get_error_code(),
			)
		);
	}
	// A capture books one session or lead. Checked before the refund below is armed: refusing a replay must
	// never give back the money the first booking used.
	mankai_bf_submit_refuse_spent_payment( $bf_checkout_token, sanitize_text_field( (string) $capture_result['txn_id'] ) );
	$payment_txn    = $capture_result['txn_id'];
	$payment_status = 'completed';
	// From here until the entity commits, a failure must give the money back.
	mankai_bf_compensation_register(
		'capture',
		array(
			'type'     => 'refund_or_reconcile',
			'gateway'  => 'paypal',
			'txn_id'   => $payment_txn,
			'amount'   => (float) $capture_result['amount'],
			'currency' => (string) $capture_result['currency'],
			'note'     => 'Booking submit failed after PayPal capture',
		)
	);

	return array( $payment_txn, $payment_status );
}

/**
 * Refuse a payment that already booked something: its checkout finished, or a payment record carries its transaction.
 *
 * Takes a lock on the transaction for the rest of the request so two overlapping submits cannot both pass.
 *
 * @param string $token       Checkout token ('' when none).
 * @param string $gateway_txn Gateway transaction id (PaymentIntent or PayPal capture).
 */
function mankai_bf_submit_refuse_spent_payment( $token, $gateway_txn ) {
	static $held = array();

	$spent = '' !== (string) $token && 0 < mankai_pi_stripe_booking_completed_id( $token );
	if ( ! $spent && '' !== $gateway_txn ) {
		$lock_key = 'bf_txn:' . $gateway_txn;
		if ( empty( $held[ $lock_key ] ) ) {
			if ( ! mankai_pi_capture_lock_acquire( $lock_key ) ) {
				wp_send_json_error( array( 'message' => __( 'This payment is being finished right now. Please wait a moment and check your email before trying again.', 'mankai-crm' ) ) );
			}
			$held[ $lock_key ] = true;
			register_shutdown_function( 'mankai_pi_capture_lock_release', $lock_key );
		}
		$spent = mankai_portal_find_payment_id_by_gateway_transaction_id( $gateway_txn ) > 0;
	}
	if ( $spent ) {
		wp_send_json_error(
			array(
				'message' => __( 'This payment has already been used for a booking. You have not been charged again. Please check your email, or contact us.', 'mankai-crm' ),
				'code'    => 'cp_bf_payment_used',
			)
		);
	}
}

/**
 * Refuse a submit whose time is not the one held when the payment was prepared.
 *
 * @param mixed $hold Hold stored with the payment (empty when none was taken).
 * @param array $slot array( date, time ) this submit books.
 */
function mankai_bf_submit_refuse_other_slot( $hold, $slot ) {
	if ( ! is_array( $hold ) || empty( $hold['date'] ) ) {
		return;
	}
	$held_at = array( (string) $hold['date'], (string) ( $hold['time'] ?? '' ) );
	$asked   = array( (string) ( $slot[0] ?? '' ), (string) ( $slot[1] ?? '' ) );
	if ( $held_at !== $asked ) {
		wp_send_json_error(
			array(
				'message' => __( 'This payment was made for a different time. Please choose the time you paid for, or contact us.', 'mankai-crm' ),
				'code'    => 'cp_bf_payment_other_slot',
			)
		);
	}
}

/**
 * Verify the paid Stripe checkout for this submit and keep a refund ready until the booking commits.
 *
 * @param string    $bf_checkout_token    Checkout token.
 * @param string    $bf_expected_currency Checkout currency.
 * @param float|int $effective_payment    Amount due.
 * @param string    $gc_id                Gift card attached to the submit.
 * @param array     $slot                 array( date, time ) this submit books.
 * @return array array( PaymentIntent id, payment status ).
 */
function mankai_bf_submit_verify_stripe( $bf_checkout_token, $bf_expected_currency, $effective_payment, $gc_id, $slot = array() ) {
	list( $stripe_token, $stripe_pay, $stripe_currency, $stripe_charged, $bf_stripe_txn ) = mankai_bf_submit_stripe_charge( $bf_checkout_token, $bf_expected_currency, $effective_payment, $slot );
	mankai_bf_submit_stripe_gift_card_hold( $stripe_pay, $gc_id, $stripe_token, $bf_stripe_txn, $stripe_charged, $stripe_currency );

	$payment_txn    = $bf_stripe_txn;
	$payment_status = 'completed';
	mankai_bf_compensation_register(
		'capture',
		array(
			'type'     => 'refund_or_reconcile',
			'gateway'  => 'stripe',
			'txn_id'   => $payment_txn,
			'amount'   => $stripe_charged,
			'currency' => $stripe_currency,
			'note'     => 'Booking submit failed after Stripe charge',
		)
	);

	return array( $payment_txn, $payment_status );
}

/**
 * The paid Stripe payload for this checkout; a charge in the wrong currency or amount is refunded and the submit refused.
 *
 * @param string    $bf_checkout_token    Checkout token.
 * @param string    $bf_expected_currency Checkout currency.
 * @param float|int $effective_payment    Amount due.
 * @param array     $slot                 array( date, time ) this submit books.
 * @return array array( token, paid payload, charged currency, charged amount, PaymentIntent id ).
 */
function mankai_bf_submit_stripe_charge( $bf_checkout_token, $bf_expected_currency, $effective_payment, $slot = array() ) {
	$stripe_token = $bf_checkout_token;
	$stripe_pay   = mankai_pi_stripe_booking_paid_payload( $stripe_token );
	$stripe_ok    = is_array( $stripe_pay ) && (
		in_array( (string) ( $stripe_pay['status'] ?? '' ), array( 'paid', 'completed' ), true )
		|| 'completed' === (string) ( $stripe_pay['payment_status'] ?? '' )
	);
	if ( ! $stripe_ok ) {
		wp_send_json_error( array( 'message' => __( 'We could not verify your card payment. Please start checkout again or contact us.', 'mankai-crm' ) ) );
	}
	// A card payment books one session or lead, for the time it was taken for. These refusals never refund:
	// the money belongs to the booking it already made.
	mankai_bf_submit_refuse_spent_payment( $stripe_token, sanitize_text_field( (string) ( $stripe_pay['txn_id'] ?? '' ) ) );
	mankai_bf_submit_refuse_other_slot( isset( $stripe_pay['hold'] ) ? $stripe_pay['hold'] : array(), $slot );

	// Invariant I1 for Stripe: exact ISO currency + amount.
	$stripe_currency = strtoupper( sanitize_text_field( (string) ( $stripe_pay['currency'] ?? '' ) ) );
	$exp_stripe_curr = strtoupper( mankai_portal_gateway_stripe_currency_lower( $bf_expected_currency ) );
	// 2026-09 multi-currency audit: what this client's screen actually showed
	// when checkout was created, which stashing the paid Session used to
	// overwrite with the gateway's returned value. Staff changing Settings ->
	// Tax & Currency between page load and submit must fail this gate, and it
	// can only be seen by comparing the pinned value - a Session that omits
	// its currency was previously read back as the *new* default and so
	// agreed with the new expectation. PayPal refuses the same drift from its
	// order context (cp_pi_pp_ctx_mismatch), there before the card is charged.
	$stripe_pinned_curr = mankai_portal_stripe_booking_pinned_currency( $stripe_pay );
	// Fail closed: an unknown code on any of the three sides never agrees.
	$stripe_curr_ok = mankai_portal_stripe_booking_currency_agrees( $stripe_pinned_curr, $stripe_currency, $exp_stripe_curr );
	$stripe_charged = (float) ( $stripe_pay['amount'] ?? 0 );
	$bf_stripe_txn  = sanitize_text_field( (string) ( $stripe_pay['txn_id'] ?? '' ) );

	if ( ! $stripe_curr_ok
		|| $stripe_charged <= 0 || abs( $stripe_charged - $effective_payment ) > 0.02 ) {
		// Money was captured by Stripe but does not match this booking:
		// give it back (or queue reconciliation) instead of committing a
		// mispriced booking. Refund in the currency the card was actually
		// charged in, and name all three codes so staff can see which one
		// moved (the note is what the reconciliation queue keeps).
		$bf_stripe_curr_note = $stripe_curr_ok
			? 'Stripe booking verification mismatch'
			: sprintf(
				'Stripe booking currency mismatch: shown %1$s, charged %2$s, expected %3$s',
				'' !== $stripe_pinned_curr ? $stripe_pinned_curr : '-',
				'' !== $stripe_currency ? $stripe_currency : '-',
				'' !== $exp_stripe_curr ? $exp_stripe_curr : '-'
			);
		mankai_bf_refund_or_reconcile( 'stripe', $bf_stripe_txn, $stripe_charged, $stripe_currency, $bf_stripe_curr_note );
		delete_transient( 'mankai_stripe_booking_payment_' . $stripe_token );
		mankai_pi_stripe_pending_delete( 'booking', $stripe_token );
		wp_send_json_error(
			array(
				'message' => __( 'Your card payment did not match this booking (it may have expired or changed). A refund has been initiated. Please start checkout again.', 'mankai-crm' ),
			)
		);
	}

	return array( $stripe_token, $stripe_pay, $stripe_currency, $stripe_charged, $bf_stripe_txn );
}

/**
 * The gift-card reservation must still match what this submit deducts; otherwise the card charge is refunded.
 *
 * @param mixed  $stripe_pay      Paid Stripe payload.
 * @param string $gc_id           Gift card attached to the submit.
 * @param string $stripe_token    Checkout token.
 * @param string $bf_stripe_txn   PaymentIntent id.
 * @param float  $stripe_charged  Charged amount.
 * @param string $stripe_currency Charged currency.
 */
function mankai_bf_submit_stripe_gift_card_hold( $stripe_pay, $gc_id, $stripe_token, $bf_stripe_txn, $stripe_charged, $stripe_currency ) {
	// Gift-card reservation must still match what this submit will deduct.
	$stripe_gc_deduct = isset( $stripe_pay['gc_deduct'] ) ? (float) $stripe_pay['gc_deduct'] : null;
	$stripe_gc_id     = isset( $stripe_pay['gc_id'] ) && '' !== (string) $stripe_pay['gc_id'] ? (string) $stripe_pay['gc_id'] : $gc_id;
	if ( null !== $stripe_gc_deduct && $stripe_gc_deduct > 0 ) {
		$gc_res_check = mankai_gc_verify_stripe_booking_reservation( $stripe_token, $stripe_gc_id, $stripe_gc_deduct );
		if ( is_wp_error( $gc_res_check ) ) {
			mankai_bf_refund_or_reconcile( 'stripe', $bf_stripe_txn, $stripe_charged, $stripe_currency, 'Gift card reservation invalid at submit: ' . $gc_res_check->get_error_code() );
			delete_transient( 'mankai_stripe_booking_payment_' . $stripe_token );
			mankai_pi_stripe_pending_delete( 'booking', $stripe_token );
			wp_send_json_error(
				array(
					'message' => __( 'Your gift card reservation expired during checkout. A refund of the card charge has been initiated. Please start again.', 'mankai-crm' ),
				)
			);
		}
	}
}

/**
 * Deferred account creation (AUTH-001, invariant I4): only after payment. A new client's account is created here and told about after the booking commits. An email that belongs to an existing client is not attached to: the booking is made under a placeholder account until that client confirms (booking-claim.php).
 *
 * @param int        $user_id         Logged-in client, or 0.
 * @param array|null $bf_pending_user Guest identity.
 * @param int        $coupon_user_id  Account the coupon was checked for.
 * @param string     $user_email      Client email.
 * @return array<string,mixed> bf_notify_new_user, user_id, coupon_user_id, user_email.
 */
function mankai_bf_submit_resolve_account( $user_id, $bf_pending_user, $coupon_user_id, $user_email ) {
	// ─── Deferred account creation / attach (AUTH-001, invariant I4) ───
	// Only after payment (when required) has been verified. Existing client
	// emails are held under a placeholder until the client confirms. New
	// accounts are created here; the new-user notification is sent after the
	// booking commits.
	$bf_notify_new_user = false;
	if ( ! $user_id && is_array( $bf_pending_user ) ) {
		// A guest's typed email proves nothing: a client account is not attached to (nor is its stored name or phone
		// touched) until the client confirms with the emailed code, and a studio account never is
		// (mankai_bf_guest_require_attachable_email() refuses it).
		$existing_user = mankai_bf_guest_require_attachable_email( $bf_pending_user['email'] );
		if ( $existing_user ) {
			return mankai_bf_claim_hold_account( $existing_user, $bf_pending_user );
		} else {
			$base_username = sanitize_user( strtolower( str_replace( ' ', '', $bf_pending_user['fname'] ) . '.' . strtolower( str_replace( ' ', '', $bf_pending_user['lname'] ) ) ), true );
			if ( '' === trim( $base_username, '.' ) ) {
				$base_username = sanitize_user( strtolower( strtok( $bf_pending_user['email'], '@' ) ), true );
			}
			$username = $base_username;
			$retries  = 0;
			while ( username_exists( $username ) && $retries < 10 ) {
				$username = $base_username . wp_rand( 100, 9999 );
				++$retries;
			}
			$new_user_id = wp_create_user( $username, wp_generate_password(), $bf_pending_user['email'] );
			if ( is_wp_error( $new_user_id ) && ! get_user_by( 'email', $bf_pending_user['email'] ) ) {
				// Name-based username refused (non-Latin names, blocked or taken
				// usernames): use a neutral generated one instead of failing a booking.
				$new_user_id = wp_create_user( 'client_' . strtolower( wp_generate_password( 10, false, false ) ), wp_generate_password(), $bf_pending_user['email'] );
			}
			if ( is_wp_error( $new_user_id ) ) {
				$race_user = mankai_bf_guest_require_attachable_email( $bf_pending_user['email'] );
				if ( $race_user ) {
					return mankai_bf_claim_hold_account( $race_user, $bf_pending_user );
				} else {
					// Compensations fire on this exit: coupon released, capture refunded.
					wp_send_json_error(
						array(
							'message' => __( 'We could not create your account, so the booking was not completed. Any charge is being refunded automatically. Please try again or contact us.', 'mankai-crm' ),
						)
					);
				}
			} else {
				$user_id = (int) $new_user_id;
				// wp_create_user() applies the site's default_role, which may be above subscriber; a public booking always makes a client.
				( new WP_User( $user_id ) )->set_role( 'subscriber' );
				wp_update_user(
					array(
						'ID'           => $user_id,
						'display_name' => $bf_pending_user['name'],
						'first_name'   => $bf_pending_user['fname'],
						'last_name'    => $bf_pending_user['lname'],
					)
				);
				if ( ! empty( $bf_pending_user['phone'] ) ) {
					mankai_portal_set_user_phone( $user_id, $bf_pending_user['phone'] );
				}
				if ( function_exists( 'mankai_portal_client_created' ) ) {
					mankai_portal_client_created( $user_id, 0, 'booking' ); // Its role and details are set (shared/users.php).
				}
				$bf_notify_new_user = true;
				$coupon_user_id     = $user_id;
				$user_email         = $bf_pending_user['email'];
			}
		}
	}

	return array(
		'bf_notify_new_user' => $bf_notify_new_user,
		'user_id'            => $user_id,
		'coupon_user_id'     => $coupon_user_id,
		'user_email'         => $user_email,
	);
}
