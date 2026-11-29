<?php
/**
 * Booking submit, part 4: commit an inquiry (the lead).
 *
 * Steps of mankai_bf_ajax_submit_form() (src/portal/booking-form.php) after payment for intake forms: the lead,
 * its appointment, payment record, coupon and gift card, the conversation, then the reply and follow-up work.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

/**
 * Create the inquiry (lead) with its answers, identity and contract signature.
 *
 * Refuses the submission (JSON error) when the lead cannot be saved; failure compensations then refund any charge.
 *
 * @param int    $user_id         Client account (resolved or created).
 * @param string $user_email      Client email.
 * @param int    $form_post_id    Intake form post.
 * @param array  $values          Sanitized answers.
 * @param bool   $contract_signed Whether the checkout contract was signed.
 * @param string $idemp_key       Idempotency key.
 * @param string $signature       Typed signature.
 * @return int Lead post id.
 */
function mankai_bf_submit_insert_lead( $user_id, $user_email, $form_post_id, $values, $contract_signed, $idemp_key, $signature ) {
	$lead_data = array(
		'client_user_id'  => $user_id,
		'client_email'    => $user_email,
		'client_name'     => get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '',
		'lead_status'     => 'new',
		'intake_form_id'  => $form_post_id,
		'form_answers'    => $values,
		'contract_signed' => $contract_signed ? 1 : 0,
		'idempotency_key' => $idemp_key,
		'source'          => esc_url_raw( wp_get_referer() ?: '' ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged: the left side must be evaluated once.
	);

	if ( $contract_signed ) {
		// When and from where the client signed, not when a paid checkout's replay finished it.
		$signer                              = mankai_bf_signer_context();
		$lead_data['contract_signed_at']     = $signer['at'];
		$lead_data['_mankai_contract_signature'] = $signature;
		$lead_data['_mankai_contract_ip']        = $signer['ip'];
		$lead_data['_mankai_contract_ua']        = $signer['ua'];
	}

	$lead_id = mankai_fb_create_lead( $lead_data );
	if ( is_wp_error( $lead_id ) ) {
		// Registered compensations refund the capture / release the coupon on
		// this exit; the shutdown handler releases the slot lock.
		wp_send_json_error( array( 'message' => __( 'We could not save your inquiry. Any charge is being refunded automatically. Please try again or contact us.', 'mankai-crm' ) ) );
	}
	if ( function_exists( 'mankai_bf_submit_record_consent' ) ) {
		mankai_bf_submit_record_consent( (int) $lead_id, (int) $user_id ); // The marketing box (booking-submit-checks.php).
	}

	return $lead_id;
}

/**
 * Record the checkout on the new lead and hand its uploaded files to it.
 *
 * @param int        $lead_id           Lead post id.
 * @param string     $bf_checkout_token Checkout token (empty for free submits).
 * @param array|null $form              Form definition.
 * @param array      $values            Sanitized answers.
 */
function mankai_bf_submit_lead_attach( $lead_id, $bf_checkout_token, $form, $values ) {
	if ( '' !== $bf_checkout_token ) {
		update_post_meta( $lead_id, '_mankai_bf_checkout_token', $bf_checkout_token );
	}
	// Uploaded files now belong to this inquiry and its client.
	if ( function_exists( 'mankai_fu_claim_answers' ) && is_array( $form ) ) {
		mankai_fu_claim_answers( $form, is_array( $values ) ? $values : array(), (int) $lead_id );
	}
	if ( function_exists( 'mankai_private_media_mark_questionnaire_uploads' ) ) {
		mankai_private_media_mark_questionnaire_uploads( (int) $lead_id, is_array( $values ) ? $values : array(), is_array( $form ) ? $form : array() );
	}
}

/**
 * Once the lead exists, a failed payment record is replayed durably instead of refunded (PAY-006).
 *
 * @param int    $lead_id              Lead post id.
 * @param bool   $payment_required     Whether the form charges at checkout.
 * @param string $payment_txn          Gateway transaction id.
 * @param bool   $is_free_submit       Whether a coupon or gift card covered the charge.
 * @param float  $effective_payment    Amount charged.
 * @param bool   $is_stripe_txn        Whether the charge was made on Stripe.
 * @param string $bf_expected_currency Checkout currency.
 * @param array  $settings             Form settings.
 * @param int    $user_id              Client account.
 */
function mankai_bf_submit_lead_register_record_replay( $lead_id, $payment_required, $payment_txn, $is_free_submit, $effective_payment, $is_stripe_txn, $bf_expected_currency, $settings, $user_id ) {
	// Lead exists: keep the money and replay the payment record durably if
	// persistence below fails (PAY-006).
	if ( $payment_required && $payment_txn && ! $is_free_submit && $effective_payment > 0 ) {
		mankai_bf_compensation_register(
			'capture',
			array(
				'type'     => 'recon_payment_record',
				'gateway'  => $is_stripe_txn ? 'stripe' : 'paypal',
				'txn_id'   => $payment_txn,
				'amount'   => (float) $effective_payment,
				'currency' => (string) $bf_expected_currency,
				'note'     => 'Lead #' . $lead_id . ' committed; payment record pending',
				'recipe'   => array(
					'post_title' => sanitize_text_field( (string) ( $settings['payment_label'] ?? mankai_i18n_booking_payment_label( 'planning_fee' ) ) ) . ' - lead #' . $lead_id,
					'meta'       => array(
						'client_user_id'             => $user_id,
						'amount'                     => (float) $effective_payment,
						'payment_amount'             => (float) $effective_payment,
						'currency'                   => (string) ( $settings['payment_currency'] ?? mankai_portal_get_default_currency() ),
						'paid_at'                    => current_time( 'mysql' ),
						'payment_status'             => 'completed',
						'payment_method'             => $is_stripe_txn ? 'stripe' : 'paypal',
						'gateway_provider'           => $is_stripe_txn ? 'stripe' : 'paypal',
						'gateway_transaction_id'     => $payment_txn,
						'payment_note'               => sanitize_text_field( (string) ( $settings['payment_label'] ?? mankai_i18n_booking_payment_label( 'planning_fee' ) ) ),
						'payment_type'               => 'planning_fee',
						'payment_category'           => 'planning_fee',
						'applies_to_project_balance' => 0,
					),
				),
			)
		);
	}
}

/**
 * Save the inquiry's appointment, release the date lock and consume the checkout hold.
 *
 * @param int    $lead_id               Lead post id.
 * @param array  $settings              Form settings.
 * @param bool   $appt_included         Whether the form has an appointment step.
 * @param string $appt_date_str         Appointment date (Y-m-d).
 * @param string $appt_time_str         Appointment time (H:i) or empty.
 * @param bool   $appt_slot_lock_active Whether this request holds the date lock.
 * @param string $bf_hold_owner         Slot-hold owner for this submit.
 */
function mankai_bf_submit_lead_appointment( $lead_id, $settings, $appt_included, $appt_date_str, $appt_time_str, $appt_slot_lock_active, $bf_hold_owner ) {
	// Appointment (validated under transient lock before lead create when date+time set).
	if ( ! empty( mankai_bf_post_field( 'appt_date' ) ) && ! empty( $appt_included ) && $appt_date_str ) {
		update_post_meta( $lead_id, 'mankai_appointment_date', $appt_date_str );
		if ( $appt_time_str ) {
			update_post_meta( $lead_id, 'mankai_appointment_time', $appt_time_str );
		}
		if ( $appt_slot_lock_active ) {
			mankai_bf_release_cal_slot_lock( $appt_date_str, $appt_time_str );
			$GLOBALS['mankai_bf_slot_lock_held'] = null;
		}
		if ( $appt_time_str && '' !== $bf_hold_owner ) {
			mankai_pi_slot_hold_consume( $appt_date_str, $appt_time_str, $bf_hold_owner );
		}
		$slot_dur = max( 15, min( 24 * 60, absint( $settings['slot_duration'] ?? 60 ) ) );
		update_post_meta( $lead_id, 'mankai_appointment_duration', $slot_dur );
		if ( defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) ) {
			update_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, max( 0, absint( $settings['buffer_before'] ?? 0 ) ) );
			update_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, max( 0, absint( $settings['buffer_after'] ?? 0 ) ) );
		}
		/**
		 * A public form saved an appointment on this inquiry.
		 *
		 * @param int $lead_id Lead post ID.
		 * @param int $user_id Client user ID, or 0 when the lead has none.
		 */
		do_action( 'mankai_portal_lead_appointment_booked', $lead_id, absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) ) );
		$atype = function_exists( 'mankai_bf_intake_session_type_from_settings' )
			? mankai_bf_intake_session_type_from_settings(
				$settings,
				function_exists( 'mankai_fb_session_types_for_form_settings' ) ? mankai_fb_session_types_for_form_settings() : array()
			)
			: array(
				'key'   => '',
				'label' => '',
			);
		if ( '' !== $atype['key'] ) {
			$subj = sanitize_text_field( (string) $atype['label'] );
			if ( '' !== $subj ) {
				wp_update_post(
					array(
						'ID'         => $lead_id,
						'post_title' => $subj,
					)
				);
			}
		}
	}
}

/**
 * Record the planning-fee payment on the lead (or mark a fee a 100% coupon covered as paid).
 *
 * @param int    $lead_id           Lead post id.
 * @param int    $user_id           Client account.
 * @param array  $settings          Form settings.
 * @param bool   $payment_required  Whether the form charges at checkout.
 * @param string $payment_txn       Gateway transaction id or free-submit marker.
 * @param float  $effective_payment Amount charged.
 */
function mankai_bf_submit_lead_payment_record( $lead_id, $user_id, $settings, $payment_required, $payment_txn, $effective_payment ) {
	// Record payment (skip $0 payments from 100% coupons)
	if ( $payment_required && $payment_txn ) {
		if ( $effective_payment > 0 ) {
			$pay_id = mankai_bf_record_payment( $user_id, 0, $settings, $payment_txn, $settings['payment_label'] ?? 'planning_fee', 'lead' );
			if ( $pay_id ) {
				update_post_meta( $lead_id, 'mankai_payment_id', $pay_id );
				delete_post_meta( $lead_id, 'mankai_payment_pending' );
				delete_post_meta( $lead_id, 'mankai_payment_pending_at' );
			} else {
				mankai_log( 'Mankai CRM: Payment record failed for lead #' . $lead_id . ' txn=' . $payment_txn );
				update_post_meta( $lead_id, '_mankai_payment_record_failed', 1 );
				update_post_meta( $lead_id, '_mankai_failed_payment_txn', $payment_txn );
				update_post_meta( $lead_id, '_mankai_failed_payment_amount', $effective_payment );
				mankai_bf_handle_lead_payment_record_failure( $lead_id, $user_id, $payment_txn, $effective_payment );
				// PAY-006: durable replay of the payment record.
				$bf_recon_spec = $GLOBALS['mankai_bf_compensations']['capture'] ?? null;
				if ( is_array( $bf_recon_spec ) && 'recon_payment_record' === ( $bf_recon_spec['type'] ?? '' ) ) {
					mankai_pi_recon_enqueue(
						array(
							'type'     => 'payment_record',
							'gateway'  => (string) $bf_recon_spec['gateway'],
							'txn_id'   => (string) $bf_recon_spec['txn_id'],
							'amount'   => (float) $bf_recon_spec['amount'],
							'currency' => (string) $bf_recon_spec['currency'],
							'recipe'   => $bf_recon_spec['recipe'],
							'note'     => 'Payment post insert failed for lead #' . $lead_id,
						)
					);
				}
			}
			mankai_bf_compensation_clear( 'capture' );
		} elseif ( ! get_post_meta( $lead_id, '_mankai_gc_deduct_failed', true ) ) {
			// Nothing was charged, so it is paid only once the gift card covering it was really debited.
			update_post_meta( $lead_id, 'mankai_planning_fee_paid', 1 );
			update_post_meta( $lead_id, 'mankai_planning_fee_txn_id', 'COUPON_100PCT' );
		}
	}
}

/**
 * Store the coupon on the lead and log the redemption (its use was reserved before the charge).
 *
 * @param int        $lead_id            Lead post id.
 * @param int        $user_id            Client account.
 * @param array      $settings           Form settings.
 * @param array|null $coupon_data        Applied coupon, if any.
 * @param float|int  $coupon_pct         Coupon percent.
 * @param string     $coupon_applies     What the coupon applies to.
 * @param float      $bf_coupon_discount Discount taken off the checkout.
 */
function mankai_bf_submit_lead_coupon( $lead_id, $user_id, $settings, $coupon_data, $coupon_pct, $coupon_applies, $bf_coupon_discount ) {
	// Store coupon details on the lead (use reserved atomically pre-capture).
	if ( $coupon_data ) {
		update_post_meta( $lead_id, '_mankai_coupon_id', $coupon_data['id'] );
		update_post_meta( $lead_id, '_mankai_coupon_code', $coupon_data['code'] );
		update_post_meta( $lead_id, '_mankai_coupon_pct', $coupon_pct );
		update_post_meta( $lead_id, '_mankai_coupon_applies', $coupon_applies );

		// Audit B2-04: the redemption event, written at the commit point - the
		// charge succeeded and the lead exists. Not at mankai_coupon_increment_usage(),
		// which only reserves a use before capture and is released on failure.
		// The activity log has no lead column, so this row is reachable by type
		// and by its metadata rather than from the lead screen.
		mankai_coupon_log_redemption(
			$coupon_data,
			array(
				'entity_id'   => $lead_id,
				'entity_type' => 'lead',
				'discount'    => $bf_coupon_discount,
				'currency'    => (string) ( $settings['payment_currency'] ?? '' ),
				'user_id'     => $user_id,
			)
		);
	}
}

/**
 * Bind the gift card to the client and debit the lead's fee from it (a refused debit flags the lead and tells the studio).
 *
 * @param int        $lead_id                  Lead post id.
 * @param int        $user_id                  Client account.
 * @param array      $settings                 Form settings.
 * @param array|null $gc_card                  Validated gift card, if any.
 * @param float      $effective_payment_pre_gc Checkout amount before the gift card.
 * @param string     $bf_checkout_token        Checkout token (its gift-card reservation).
 */
function mankai_bf_submit_lead_gift_card( $lead_id, $user_id, $settings, $gc_card, $effective_payment_pre_gc, $bf_checkout_token ) {
	// Gift card: bind to account and deduct for developer leads
	if ( $gc_card ) {
		if ( $user_id ) {
			mankai_gc_bind_to_user( $gc_card['id'], $user_id );
		}
		$gc_balance = (float) $gc_card['balance'];
		// 2026-09 multi-currency audit: passing this is not optional on the lead
		// path. A lead post carries no `currency` meta of its own, so mankai_gc_deduct()
		// resolving from $lead_id would fall back to the pinned 'USD' and wave a
		// foreign-currency card through on a form priced in anything else. The fee
		// is charged in the form's payment_currency, so that is the figure to check.
		$gc_charge_currency = (string) ( $settings['payment_currency'] ?? mankai_portal_get_default_currency() );
		$deducted           = mankai_gc_deduct( $gc_card['id'], min( $gc_balance, $effective_payment_pre_gc ), $user_id, 'Fee for lead #' . $lead_id, $bf_checkout_token, $lead_id, 'lead', $gc_charge_currency );
		if ( is_wp_error( $deducted ) ) {
			mankai_log( 'Mankai CRM: ' . $deducted->get_error_message() . ' (lead #' . $lead_id . ', gift card)' );
			$bf_gc_fail_amount = (float) min( $gc_balance, $effective_payment_pre_gc );
			$bf_gc_fail_reason = $deducted->get_error_message();
			update_post_meta(
				$lead_id,
				'_mankai_gc_deduct_failed',
				array(
					'card'   => (string) $gc_card['id'],
					'amount' => $bf_gc_fail_amount,
					'reason' => $bf_gc_fail_reason,
					'at'     => current_time( 'mysql' ),
				)
			);
			mankai_bf_defer(
				static function () use ( $lead_id, $gc_card, $bf_gc_fail_amount, $bf_gc_fail_reason ) {
					mankai_bf_mail_admin_gift_card_failure( (int) $lead_id, $gc_card, $bf_gc_fail_amount, $bf_gc_fail_reason );
				}
			);
		} elseif ( $deducted > 0 ) {
			update_post_meta( $lead_id, '_mankai_gc_id', $gc_card['id'] );
			update_post_meta( $lead_id, '_mankai_gc_code', $gc_card['code'] );
			update_post_meta( $lead_id, '_mankai_gc_deducted', $deducted );
			// Audit B2-10: logged only on the success branch.
			// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged: the left side must be evaluated once.
			mankai_gc_log_redemption_activity( mankai_gc_get( $gc_card['id'] ) ?: $gc_card, (float) $deducted, $lead_id, 'lead', $user_id, 0 );
		}
		$final_gc = mankai_gc_get( $gc_card['id'] );
		if ( $final_gc && (float) ( $final_gc['balance'] ?? 0 ) > 0 ) {
			$bf_gc_email_id = (string) $gc_card['id'];
			mankai_bf_defer(
				static function () use ( $bf_gc_email_id ) {
					mankai_gc_send_balance_email( $bf_gc_email_id );
				}
			);
		}
	}
}

/**
 * Queue the intake-submitted action and open the conversation for the inquiry.
 *
 * @param int    $lead_id    Lead post id.
 * @param int    $user_id    Client account.
 * @param string $user_email Client email.
 * @param array  $values     Sanitized answers.
 */
function mankai_bf_submit_lead_notify( $lead_id, $user_id, $user_email, $values ) {
	mankai_bf_defer(
		static function () use ( $lead_id, $user_id, $values ) {
			do_action( 'mankai_portal_intake_submitted', $lead_id, $user_id, $values );
		}
	);

	if ( function_exists( 'mankai_conv_ingest_submission' ) && is_email( $user_email ) ) {
		$inquirer = get_userdata( $user_id );
		// Only the signed-in client gets their own conversation; a guest's thread (the address was only typed) is
		// staff-only, with a note that says the address matches the account (the client's, not the placeholder's).
		$claim    = mankai_bf_claim_for_holder( $user_id );
		$proof    = mankai_conv_inbound_session_proof( $user_id );
		$ingested = mankai_conv_ingest_submission(
			array(
				'email'           => $user_email,
				'display_name'    => $inquirer ? (string) $inquirer->display_name : '',
				'wp_user_id'      => (int) $user_id,
				'identity_proof'  => $proof,
				'lead_id'         => (int) $lead_id,
				'origin'          => 'booking',
				/* translators: %s: inquiry (lead) title. */
				'subject'         => sprintf( __( 'Inquiry: %s', 'mankai-crm' ), get_the_title( $lead_id ) ),
				'body_text'       => function_exists( 'mankai_conv_inbound_format_fields' )
					? mankai_conv_inbound_format_fields( is_array( $values ) ? $values : array() )
					: (string) get_the_title( $lead_id ),
				'ctx_surface'     => 'booking',
				'ctx_object_type' => 'lead',
				'ctx_object_id'   => (int) $lead_id,
				'ctx_title'       => (string) get_the_title( $lead_id ),
			)
		);
		if ( $inquirer && '' === $proof && ! empty( $ingested['conversation_id'] ) && ! is_user_logged_in() ) {
			mankai_conv_inbound_note_unsigned_match( (int) $ingested['conversation_id'], $claim ? (int) $claim['client'] : $inquirer );
		}
	}
}

/**
 * Inquiry committed: void the failure compensations, mark the checkout done, queue follow-up work and reply.
 *
 * @param int    $lead_id            Lead post id.
 * @param int    $user_id            Client account.
 * @param array  $settings           Form settings.
 * @param string $bf_checkout_token  Checkout token.
 * @param bool   $bf_notify_new_user Whether this submit created the client's account (a new guest).
 */
function mankai_bf_submit_lead_finish( $lead_id, $user_id, $settings, $bf_checkout_token, $bf_notify_new_user ) {
	// Inquiry committed: all failure compensations are void, and the checkout is
	// marked done before slow follow-up work runs.
	mankai_bf_compensation_commit_all();
	if ( $bf_checkout_token ) {
		mankai_pi_stripe_done_set( 'booking', $bf_checkout_token, (int) $lead_id );
	}

	// Run on-submit workflow if configured
	$on_submit_wf = sanitize_key( (string) ( $settings['on_submit_workflow'] ?? '' ) );
	if ( '' !== $on_submit_wf && function_exists( 'mankai_portal_wf_execute' ) ) {
		mankai_bf_defer(
			static function () use ( $on_submit_wf, $lead_id ) {
				mankai_portal_wf_execute( $on_submit_wf, $lead_id );
			}
		);
	}
	// No WordPress "Login Details" email goes to the new client: the studio's own reply below is what they get, and
	// they sign in with an emailed code, or the password reset link (the account has no password they know).
	$title = get_post( $lead_id ) ? get_the_title( $lead_id ) : __( 'Intake Form', 'mankai-crm' );
	// An inquiry made with a client's email waits for that client (booking-claim.php); the code email stands in for the reply.
	// Every guest's reply carries the same code box data.
	$claim = mankai_bf_claim_begin( $user_id, $lead_id, $title, $settings, $bf_notify_new_user );
	if ( ! mankai_bf_claim_is_holder( $user_id ) ) {
		mankai_bf_defer(
			static function () use ( $user_id, $title, $settings, $lead_id ) {
				mankai_bf_send_confirmation_email( $user_id, $title, $settings, $lead_id );
			}
		);
	}

	mankai_bf_send_success_after_commit(
		array(
			'message' => __( 'Inquiry submitted.', 'mankai-crm' ),
			'post_id' => $lead_id,
		) + ( $claim ? array( 'claim' => $claim ) : array() )
	);
}
