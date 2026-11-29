<?php
/**
 * Booking submit, part 1: the request, the form, pricing, identity and replays.
 *
 * Steps of mankai_bf_ajax_submit_form() (src/portal/booking-form.php) that run before any coupon use, slot
 * hold or charge. A step that refuses the submission replies with wp_send_json_error().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

require_once __DIR__ . '/booking-guest-account.php';
require_once __DIR__ . '/booking-claim.php';

/**
 * Refuse a request with a stale security token, over the per-IP budget, or with the honeypot filled.
 *
 * Skipped for internal completions (a payment that already happened is replayed in-process).
 */
function mankai_bf_submit_guard_request() {
	$internal = ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] );
	if ( ! $internal ) {
		if ( ! mankai_bf_request_nonce_valid( 'nonce' ) ) {
			mankai_bf_send_nonce_error();
		}
	}

	// SEC-003: bounded per-IP budget + honeypot (nonce stays CSRF-only).
	if ( ! $internal ) {
		$rl = mankai_pi_rate_limit( 'bf_submit_ip', array( mankai_pi_client_ip() ), 20, 600 );
		if ( is_wp_error( $rl ) ) {
			wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
		}
		if ( mankai_pi_honeypot_tripped( 'cp_bf_hp' ) ) {
			wp_send_json_error( array( 'message' => __( 'Submission could not be processed.', 'mankai-crm' ) ), 400 );
		}
	}
}

/**
 * Which form the request is for; a session type key always means the session catalog (photographer mode).
 *
 * @return array<string,mixed> mode, form_id_str, session_type_key, form_post_id.
 */
function mankai_bf_submit_request_fields() {
	$mode             = mankai_bf_post_field( 'mode', 'key' );
	$form_id_str      = mankai_bf_post_field( 'form_id' );
	$session_type_key = mankai_bf_post_field( 'session_type_key', 'key' );
	$form_post_id     = mankai_bf_post_field( 'form_post_id', 'int', 0 );
	if ( function_exists( 'mankai_bf_is_session_catalog_booking' ) && mankai_bf_is_session_catalog_booking( $session_type_key ) ) {
		$mode = 'photographer';
	}

	return array(
		'mode'             => $mode,
		'form_id_str'      => $form_id_str,
		'session_type_key' => $session_type_key,
		'form_post_id'     => $form_post_id,
	);
}

/**
 * Load the form definition (session type questionnaire or intake form); refuse the request when there is none.
 *
 * @param string $session_type_key Session type key.
 * @param int    $form_post_id     Intake form post.
 * @return array Form definition.
 */
function mankai_bf_submit_load_form( $session_type_key, $form_post_id ) {
	// Load form definition
	$form = null;
	if ( $session_type_key && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$form = mankai_fb_get_session_type_form( $session_type_key );
	} elseif ( $form_post_id ) {
		$form = mankai_fb_get_intake_form( $form_post_id );
	}

	if ( ! $form ) {
		wp_send_json_error(
			array(
				'message' => __( 'Form not found.', 'mankai-crm' ),
				'code'    => 'cp_bf_form_missing',
			)
		);
	}

	return $form;
}

/**
 * Decode, verify (upload references), sanitize and validate the answers; refuse the request on any error.
 *
 * @param array|null $form Form definition.
 * @return array Sanitized answers.
 */
function mankai_bf_submit_answers( $form ) {
	// Parse field values
	$raw_values = mankai_bf_post_answers();
	if ( ! is_array( $raw_values ) ) {
		$raw_values = array();
	}

	// Uploaded files arrive as references; keep only ones this form issued.
	$bf_file_errors = array();
	if ( function_exists( 'mankai_fu_verify_answers' ) ) {
		$raw_values = mankai_fu_verify_answers( $form, $raw_values, $bf_file_errors );
	}

	$values = mankai_fb_sanitize_submission( $form, $raw_values );
	$errors = array_merge( mankai_fb_validate_submission( $form, $values ), $bf_file_errors );
	if ( ! empty( $errors ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Validation failed.', 'mankai-crm' ),
				'errors'  => $errors,
				'code'    => 'cp_bf_answers_invalid',
			)
		);
	}

	return $values;
}

/**
 * The form's settings, and whether it has an appointment step (intake forms take their appointment type's length and buffers).
 *
 * @param array|null $form Form definition.
 * @param string     $mode photographer or developer.
 * @return array<string,mixed> settings, appt_included.
 */
function mankai_bf_submit_form_settings( $form, $mode ) {
	$settings      = $form['settings'] ?? array();
	$appt_included = function_exists( 'mankai_fb_should_include_appointment_step' )
		? mankai_fb_should_include_appointment_step( $settings, 'photographer' !== $mode )
		: ! empty( $settings['appointment_enabled'] );
	if ( 'photographer' !== $mode && function_exists( 'mankai_fb_merge_appointment_type_into_settings' ) ) {
		$settings = mankai_fb_merge_appointment_type_into_settings( $settings );
	}

	return array(
		'settings'      => $settings,
		'appt_included' => $appt_included,
	);
}

/**
 * Photographer bookings: the session type's payment mode and checkout amount (retainer or pay in full, plus tax), and the validated add-ons.
 *
 * Server-authoritative: the posted form settings never decide what is charged.
 *
 * @param array  $settings         Form settings.
 * @param string $mode             photographer or developer.
 * @param string $session_type_key Session type key.
 * @return array<string,mixed> settings, addon_validation, booking_payment_mode, bf_submit_st_row.
 */
function mankai_bf_submit_session_type_pricing( $settings, $mode, $session_type_key ) {
	// Photographer: retainer vs pay in full + add-ons (add-ons add to session total / pay-in-full checkout only, not to retainer checkout).
	$addon_validation     = null;
	$booking_payment_mode = 'retainer';
	$bf_submit_st_row     = null;
	if ( 'photographer' === $mode && $session_type_key ) {
		$pf_all   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
		$pf_types = is_array( $pf_all['session_types'] ?? null ) ? $pf_all['session_types'] : array();
		$st_row   = null;
		foreach ( $pf_types as $_pf_st ) {
			if ( ( $_pf_st['key'] ?? '' ) === $session_type_key ) {
				$st_row = $_pf_st;
				break;
			}
		}
		// An archived or switched-off type is never bookable, also when a crafted submit names it (the booking page
		// and the paid checkout already refuse it; a free booking never reaches the checkout).
		if ( $st_row && function_exists( 'mankai_bf_session_type_is_active' ) && ! mankai_bf_session_type_is_active( $st_row ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This session is not available.', 'mankai-crm' ),
					'code'    => 'cp_bf_type_inactive',
				)
			);
		}
		if ( $st_row ) {
			// Same booking-time view as the checkout math, so a locked add-on
			// catalog cannot be attached to the session being created.
			$st_row               = mankai_bf_session_type_for_booking( $st_row );
			$bf_submit_st_row     = $st_row;
			$booking_payment_mode = mankai_portal_session_type_get_booking_payment_mode( $st_row );
			// Server-authoritative: never rely on form JSON for this - stale client state can leave pay_in_full
			// while the session type is retainer, which records a balance payment and shows "fully paid".
			$settings['booking_payment_mode'] = $booking_payment_mode;

			$booking_addons_raw = mankai_bf_post_field( 'booking_addons' );
			$addon_validation   = mankai_portal_validate_booking_addon_selection( $st_row, $booking_addons_raw );
			if ( is_wp_error( $addon_validation ) ) {
				wp_send_json_error(
					array(
						'message' => $addon_validation->get_error_message(),
						'code'    => 'cp_bf_addons_invalid',
					)
				);
			}

			$addon_total = (float) ( $addon_validation['total'] ?? 0 );
			$base_price  = (float) ( $st_row['base_price'] ?? 0 );
			$dep_at      = mankai_portal_session_type_get_deposit_at_booking( $st_row );
			$ret_amt     = $dep_at < 0 ? 0.0 : max( 0.0, $dep_at );
			$def_curr    = mankai_portal_get_default_currency();

			if ( 'pay_in_full' === $booking_payment_mode ) {
				$session_checkout                 = round( $base_price + $addon_total, 2 );
				$checkout_tax                     = mankai_portal_calc_booking_checkout_sales_tax( $session_checkout, $session_type_key );
				$settings['payment_enabled']      = true;
				$settings['payment_amount']       = max( 0, round( $session_checkout + $checkout_tax, 2 ) );
				$settings['payment_label']        = __( 'Session total', 'mankai-crm' );
				$settings['payment_currency']     = $settings['payment_currency'] ?? $def_curr;
				$settings['booking_payment_mode'] = 'pay_in_full';
				$settings                         = mankai_bf_session_coupon_price_inputs( $settings, $base_price, array_map( 'floatval', array_column( (array) ( $addon_validation['lines'] ?? array() ), 'line_total' ) ), $session_type_key );
			} elseif ( 'retainer' === $booking_payment_mode && $ret_amt > 0 ) {
				$ret_tax                          = mankai_portal_calc_booking_checkout_sales_tax( $ret_amt, $session_type_key );
				$settings['payment_enabled']      = true;
				$settings['payment_amount']       = round( $ret_amt + $ret_tax, 2 );
				$settings['payment_label']        = __( 'Retainer', 'mankai-crm' );
				$settings['payment_currency']     = $settings['payment_currency'] ?? $def_curr;
				$settings['booking_payment_mode'] = 'retainer';
			} elseif ( 'retainer' === $booking_payment_mode ) {
				// Retainer mode but $0 at booking: clear any stale pay-in-full amounts from the client payload.
				$settings['payment_enabled'] = false;
				$settings['payment_amount']  = 0.0;
			}
			// No payment processor connected: the page had no Payment step, so the booking goes through and the charge
			// waits, as the page said (booking-pay-later.php). A payment the page did take keeps its own path.
			if ( '' === mankai_bf_post_field( 'payment_txn' ) && function_exists( 'mankai_bf_pay_later_settings' ) ) {
				$settings = mankai_bf_pay_later_settings( $settings );
			}
		}
	}

	return array(
		'settings'             => $settings,
		'addon_validation'     => $addon_validation,
		'booking_payment_mode' => $booking_payment_mode,
		'bf_submit_st_row'     => $bf_submit_st_row,
	);
}

/**
 * Whether this checkout charges, and the payment reference the page sent; refuse a charge without one.
 *
 * @param array $settings Form settings.
 * @return array<string,mixed> settings, payment_required, payment_txn, payment_status, is_free_submit, is_stripe_txn.
 */
function mankai_bf_submit_payment_request( $settings ) {
	if ( function_exists( 'mankai_fb_normalize_settings_payment_currency' ) ) {
		$settings = mankai_fb_normalize_settings_payment_currency( $settings );
	}

	// Payment gate
	$payment_required   = ! empty( $settings['payment_enabled'] ) && (float) ( $settings['payment_amount'] ?? 0 ) > 0;
	$payment_txn        = mankai_bf_post_field( 'payment_txn' );
	$payment_status     = mankai_bf_post_field( 'payment_status', 'key' );
	$bf_stripe_verified = null; // Set when Stripe transient is valid; deleted after amount matches $effective_payment.
	$capture_result     = null; // PayPal capture result; set only after duplicate check passes.

	if ( $payment_required && ! $payment_txn ) {
		wp_send_json_error( array( 'message' => __( 'Payment is required before submission.', 'mankai-crm' ) ) );
	}

	$is_free_submit = in_array( $payment_txn, array( 'GC_COVERED', 'COUPON_100PCT' ), true );

	$is_stripe_txn = ( 0 === strpos( $payment_txn, 'STRIPE_' ) );

	return array(
		'settings'         => $settings,
		'payment_required' => $payment_required,
		'payment_txn'      => $payment_txn,
		'payment_status'   => $payment_status,
		'is_free_submit'   => $is_free_submit,
		'is_stripe_txn'    => $is_stripe_txn,
	);
}

/**
 * Who is booking (AUTH-001, invariant I4): the logged-in client, or a guest whose account is only created after payment.
 *
 * @return array<string,mixed> user_id, bf_pending_user.
 */
function mankai_bf_submit_identity() {
	// Resolve identity (AUTH-001, invariant I4).
	//
	// - Logged-in visitors act as themselves.
	// - Guests may book with an email that already has an account. The booking
	// is attached to that account after payment — no password or reset.
	// Bound gift cards still require login (validated while user_id is 0).
	// - New guests get NO account yet: creation is deferred until payment is
	// verified and the entity insert is reached, and the password email is
	// sent only after the booking commits.
	$user_id         = 0;
	$bf_pending_user = null;
	if ( is_user_logged_in() ) {
		$user_id = get_current_user_id();
	} else {
		$email = mankai_bf_post_field( 'client_email', 'email' );
		$fname = mankai_bf_post_field( 'client_fname' );
		$lname = mankai_bf_post_field( 'client_lname' );
		$phone = mankai_bf_post_field( 'client_phone' );
		$name  = trim( $fname . ' ' . $lname );

		if ( ! $email ) {
			wp_send_json_error( array( 'message' => __( 'Email is required.', 'mankai-crm' ) ) );
		}
		// The booking app asks for both names; an account is never made for a guest without them.
		if ( '' === $fname || '' === $lname ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your first and last name.', 'mankai-crm' ) ) );
		}

		// A payment already made and verified (the return page, a gateway webhook) is not a guess at the form: like the
		// per-address budget in mankai_bf_submit_guard_request(), this one only counts what visitors send.
		$internal = ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] );
		if ( ! $internal ) {
			$rl_email = mankai_pi_rate_limit( 'bf_submit_email', array( $email ), 6, 600 );
			if ( is_wp_error( $rl_email ) ) {
				wp_send_json_error( array( 'message' => $rl_email->get_error_message() ), 429 );
			}
		}
		mankai_bf_guest_require_attachable_email( $email );

		$bf_pending_user = array(
			'email' => $email,
			'fname' => $fname,
			'lname' => $lname,
			'phone' => $phone,
			'name'  => $name,
		);
	}

	return array(
		'user_id'         => $user_id,
		'bf_pending_user' => $bf_pending_user,
	);
}

/**
 * Records the marketing box of a booking that went through (mankai_consent_box_record_from_post()): for the address the
 * guest typed, else the signed-in client's own. A booking held under a placeholder (a guest typed an existing client's
 * address, booking-claim.php) is not linked to any account: nothing proves the typed address is theirs.
 *
 * @param int $lead_id The inquiry's lead, 0 for a session booking.
 * @param int $user_id The account the booking is under.
 * @return void
 */
function mankai_bf_submit_record_consent( $lead_id, $user_id ) {
	if ( ! function_exists( 'mankai_consent_box_record_from_post' ) ) {
		return;
	}
	$user_id = absint( $user_id );
	if ( function_exists( 'mankai_portal_user_is_unconfirmed_placeholder' ) && mankai_portal_user_is_unconfirmed_placeholder( $user_id ) ) {
		$user_id = 0;
	}
	$typed = (string) mankai_bf_post_field( 'client_email', 'email', '' );
	$user  = '' === $typed && $user_id ? get_userdata( $user_id ) : false;
	mankai_consent_box_record_from_post(
		'booking',
		'' !== $typed ? $typed : ( $user ? (string) $user->user_email : '' ),
		array(
			'lead_id' => absint( $lead_id ),
			'user_id' => $user_id,
		)
	);
}

/**
 * Idempotency scope, key and booking fingerprint for this submission (the duplicate check runs before any coupon use or charge).
 *
 * @param string     $mode             photographer or developer.
 * @param string     $session_type_key Session type key.
 * @param string     $form_id_str      Posted questionnaire form id.
 * @param int        $user_id          Logged-in client, or 0.
 * @param array|null $bf_pending_user  Guest identity, when not logged in.
 * @return array<string,mixed> user_email, idempotency_scope, idemp_key, target_cpt, bf_booking_fp, bf_dup_slot.
 */
function mankai_bf_submit_replay_keys( $mode, $session_type_key, $form_id_str, $user_id, $bf_pending_user ) {
	// Idempotency: duplicate check before coupon reserve and gateway capture (do not burn coupon uses on replay).
	$user_email = $user_id && get_userdata( $user_id )
		? get_userdata( $user_id )->user_email
		: ( is_array( $bf_pending_user ) ? $bf_pending_user['email'] : '' );
	// Photographer bookings share the same questionnaire form_id per session type; email+form_id+window alone
	// treats every second booking within 10 minutes as a "replay". Scope must include the chosen slot (and type).
	$idempotency_scope = $form_id_str;
	$idem_date         = '';
	$idem_time         = '';
	if ( 'photographer' === $mode && $session_type_key ) {
		$idem_date         = mankai_bf_post_field( '_cp_bf_book_date' );
		$idem_time         = mankai_bf_post_field( '_cp_bf_book_time' );
		$idempotency_scope = $form_id_str . '|' . $session_type_key . '|' . $idem_date . '|' . $idem_time;
		if ( '' === $idem_date && '' === $idem_time ) {
			$fv_raw             = mankai_bf_post_answers_json();
			$idempotency_scope .= '|' . substr( sha1( is_string( $fv_raw ) ? $fv_raw : '' ), 0, 16 );
		}
	} else {
		// Inquiries: a double click (identical payload) is a replay, but a second,
		// different inquiry from the same email is a new submission - never drop it.
		$fv_raw_lead        = mankai_bf_post_answers_json();
		$appt_sig           = mankai_bf_post_field( 'appt_date' ) . '|' . mankai_bf_post_field( 'appt_slot' );
		$idempotency_scope .= '|' . substr( sha1( ( is_string( $fv_raw_lead ) ? $fv_raw_lead : '' ) . '|' . $appt_sig ), 0, 16 );
	}
	$idemp_key  = mankai_fb_generate_idempotency_key( $user_email, $idempotency_scope );
	$target_cpt = 'photographer' === $mode ? MANKAI_PORTAL_SESSION_CPT : MANKAI_PORTAL_LEAD_CPT;
	// Stable across page loads (the idempotency scope carries form_id, which is
	// regenerated per render for session types without a saved questionnaire).
	$bf_booking_fp = mankai_bf_booking_fingerprint( $user_email, $mode . '|' . $session_type_key . '|' . $idem_date . '|' . $idem_time );
	$bf_dup_slot   = array(
		'date' => $idem_date,
		'time' => $idem_time,
	);

	return array(
		'user_email'        => $user_email,
		'idempotency_scope' => $idempotency_scope,
		'idemp_key'         => $idemp_key,
		'target_cpt'        => $target_cpt,
		'bf_booking_fp'     => $bf_booking_fp,
		'bf_dup_slot'       => $bf_dup_slot,
	);
}

/**
 * Answer a replay with the booking it already made (refunding a second Stripe charge), otherwise take the cross-request booking lock.
 *
 * The lock is released by mankai_bf_booking_lock_shutdown_release() when the request ends.
 *
 * @param string $user_email        Client email.
 * @param string $idempotency_scope Idempotency scope.
 * @param string $target_cpt        Post type the booking is stored as.
 * @param string $mode              photographer or developer.
 * @param string $bf_booking_fp     Booking fingerprint.
 * @param array  $bf_dup_slot       Chosen date and time.
 * @param string $payment_txn       Payment reference the page sent.
 * @param string $idemp_key         Idempotency key.
 */
function mankai_bf_submit_claim_booking( $user_email, $idempotency_scope, $target_cpt, $mode, $bf_booking_fp, $bf_dup_slot, $payment_txn, $idemp_key ) {
	// Fast path: submission already stored (no lock needed).
	$dup_id = mankai_bf_find_existing_submission( $user_email, $idempotency_scope, $target_cpt, $mode, $bf_booking_fp, $bf_dup_slot );
	if ( $dup_id ) {
		mankai_bf_submit_reply_duplicate( $dup_id, $payment_txn );
	}

	// Cross-request lock: two parallel POSTs must not both pass duplicate check before idempotency_key exists.
	if ( ! mankai_bf_acquire_booking_lock( $idemp_key, $mode ) ) {
		usleep( 200000 );
		$dup_retry = mankai_bf_find_existing_submission( $user_email, $idempotency_scope, $target_cpt, $mode, $bf_booking_fp, $bf_dup_slot );
		if ( $dup_retry ) {
			mankai_bf_submit_reply_duplicate( $dup_retry, $payment_txn );
		}
		if ( ! mankai_bf_acquire_booking_lock( $idemp_key, $mode ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Your booking is already being processed. Please wait a moment and try again.', 'mankai-crm' ),
					'code'    => 'cp_bf_busy',
				)
			);
		}
	}

	$GLOBALS['mankai_bf_booking_lock_held'] = array(
		'idemp_key' => $idemp_key,
		'mode'      => $mode,
	);
	if ( empty( $GLOBALS['mankai_bf_booking_lock_shutdown_registered'] ) ) {
		$GLOBALS['mankai_bf_booking_lock_shutdown_registered'] = true;
		register_shutdown_function( 'mankai_bf_booking_lock_shutdown_release' );
	}

	// Second duplicate check under lock (winner may have persisted idempotency_key while we waited).
	$dup_id = mankai_bf_find_existing_submission( $user_email, $idempotency_scope, $target_cpt, $mode, $bf_booking_fp, $bf_dup_slot );
	if ( $dup_id ) {
		mankai_bf_submit_reply_duplicate( $dup_id, $payment_txn );
	}
}

/**
 * Answer a replay with the booking it already made (refunding a second Stripe charge). A booking still waiting for
 * its client's confirmation carries the data the confirmation screen needs to ask for the code again.
 *
 * @param int    $dup_id      The booking or inquiry already stored.
 * @param string $payment_txn Payment reference the page sent.
 * @return void
 */
function mankai_bf_submit_reply_duplicate( $dup_id, $payment_txn ) {
	mankai_bf_refund_duplicate_stripe_charge( $dup_id, $payment_txn );
	$reply = array(
		'message'   => __( 'Submission already recorded.', 'mankai-crm' ),
		'post_id'   => $dup_id,
		'duplicate' => true,
	);
	$claim = mankai_bf_claim_reply_for_post( $dup_id );
	if ( $claim ) {
		$reply['claim'] = $claim;
	}
	wp_send_json_success( $reply );
}
