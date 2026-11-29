<?php
/**
 * Booking submit, part 3: commit a photographer booking (the session).
 *
 * Steps of mankai_bf_ajax_submit_form() (src/portal/booking-form.php) after payment: the session, its package,
 * schedule, contract, payment record, coupon and gift card, then the reply and follow-up work.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create the booked session post.
 *
 * Refuses the submission (JSON error) when it cannot be saved; failure compensations then refund any charge.
 *
 * @param array|null $st_data          Session type row.
 * @param string     $session_type_key Session type key.
 * @param int        $user_id          Client account.
 * @return array array( session title, session id or WP_Error ).
 */
function mankai_bf_submit_insert_session( $st_data, $session_type_key, $user_id ) {
	$session_title = ( $st_data['label'] ?? $session_type_key ) . ' - ' . ( get_userdata( $user_id )->display_name ?? '' );
	$session_id    = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_title'  => $session_title,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $session_id ) ) {
		// Registered compensations refund the capture / release the coupon
		// on this exit; the shutdown handler releases the slot lock.
		wp_send_json_error( array( 'message' => __( 'We could not create your session. Any charge is being refunded automatically. Please try again or contact us.', 'mankai-crm' ) ) );
	}

	return array( $session_title, $session_id );
}

/**
 * Record the booking fingerprint and the checkout that paid for it first, so a retry or webhook arriving mid-commit recognises the booking.
 *
 * @param int    $session_id        Session post id.
 * @param string $bf_booking_fp     Booking fingerprint.
 * @param string $bf_checkout_token Checkout token (empty for free submits).
 */
function mankai_bf_submit_session_mark_booking( $session_id, $bf_booking_fp, $bf_checkout_token ) {
	// Recorded first, so a retry or webhook arriving mid-commit recognises
	// this booking (and which checkout paid for it).
	update_post_meta( $session_id, '_mankai_bf_booking_fp', $bf_booking_fp );
	if ( '' !== $bf_checkout_token ) {
		update_post_meta( $session_id, '_mankai_bf_checkout_token', $bf_checkout_token );
	}
}

/**
 * Once the session exists, a failed payment record is replayed durably instead of refunded (PAY-006).
 *
 * @param int    $session_id           Session post id.
 * @param string $session_title        Session title.
 * @param bool   $payment_required     Whether the booking charges at checkout.
 * @param string $payment_txn          Gateway transaction id.
 * @param bool   $is_free_submit       Whether a coupon or gift card covered the charge.
 * @param float  $effective_payment    Amount charged.
 * @param bool   $is_stripe_txn        Whether the charge was made on Stripe.
 * @param string $bf_expected_currency Checkout currency.
 * @param array  $settings             Form settings.
 * @param int    $user_id              Client account.
 */
function mankai_bf_submit_session_register_record_replay( $session_id, $session_title, $payment_required, $payment_txn, $is_free_submit, $effective_payment, $is_stripe_txn, $bf_expected_currency, $settings, $user_id ) {
	// Entity exists: money is now legitimately held. If anything below
	// fails (payment-record insert, process death), replay the payment
	// record durably instead of refunding a real booking (PAY-006).
	if ( $payment_required && $payment_txn && ! $is_free_submit && $effective_payment > 0 ) {
		mankai_bf_compensation_register(
			'capture',
			array(
				'type'     => 'recon_payment_record',
				'gateway'  => $is_stripe_txn ? 'stripe' : 'paypal',
				'txn_id'   => $payment_txn,
				'amount'   => (float) $effective_payment,
				'currency' => (string) $bf_expected_currency,
				'note'     => 'Booking session #' . $session_id . ' committed; payment record pending',
				'recipe'   => array(
					'post_title' => sanitize_text_field( (string) ( $settings['payment_label'] ?? mankai_i18n_booking_payment_label( 'retainer' ) ) ) . ' - ' . $session_title,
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
						'payment_note'               => sanitize_text_field( (string) ( $settings['payment_label'] ?? mankai_i18n_booking_payment_label( 'retainer' ) ) ),
						'session_id'                 => $session_id,
						'project_id'                 => $session_id,
						'payment_category'           => ( 'pay_in_full' === ( $settings['booking_payment_mode'] ?? '' ) ) ? 'session_payment' : 'retainer',
						'applies_to_project_balance' => 1,
					),
				),
			)
		);
	}
}

/**
 * Save the session's client, type, status, currency and booked package (price, add-ons, deposit, tax rate, duration, images).
 *
 * @param int        $session_id                 Session post id.
 * @param int        $user_id                    Client account.
 * @param string     $session_type_key           Session type key.
 * @param array      $settings                   Form settings.
 * @param array|null $st_data                    Session type row.
 * @param mixed      $addon_validation           Validated add-on selection.
 * @param array|null $coupon_data                Applied coupon, if any.
 * @param float|int  $coupon_pct                 Coupon percent.
 * @param string     $coupon_applies             What the coupon applies to.
 * @param float      $bf_coupon_session_discount Session-total discount so far.
 * @param string     $booking_payment_mode       retainer or pay_in_full.
 * @return float Session-total discount (set when the coupon applies to the session).
 */
function mankai_bf_submit_session_package_meta( $session_id, $user_id, $session_type_key, $settings, $st_data, $addon_validation, $coupon_data, $coupon_pct, $coupon_applies, $bf_coupon_session_discount, $booking_payment_mode ) {
	update_post_meta( $session_id, 'mankai_client_user_id', $user_id );
	update_post_meta( $session_id, 'mankai_session_type', $session_type_key );
	update_post_meta( $session_id, 'mankai_session_status', 'booked' );
	update_post_meta( $session_id, 'mankai_currency', $settings['payment_currency'] ?? mankai_portal_get_default_currency() );
	if ( $st_data ) {
		$addon_sess_total    = ( is_array( $addon_validation ) ) ? (float) ( $addon_validation['total'] ?? 0 ) : 0;
		$session_base_price  = (float) ( $st_data['base_price'] ?? 0 ) + $addon_sess_total;
		$dep_at_booking_snap = mankai_portal_session_type_get_deposit_at_booking( $st_data );
		$session_retainer    = $dep_at_booking_snap < 0 ? 0.0 : max( 0.0, $dep_at_booking_snap );

		if ( $coupon_data && $coupon_pct > 0 ) {
			if ( 'session' === $coupon_applies || 'both' === $coupon_applies ) {
				$bf_coupon_session_discount = round( $session_base_price - round( $session_base_price * ( 1 - $coupon_pct / 100 ), 2 ), 2 );
				$session_base_price         = round( $session_base_price * ( 1 - $coupon_pct / 100 ), 2 );
			}
		}

		$discount_session = $coupon_data && $coupon_pct > 0 && ( 'session' === $coupon_applies || 'both' === $coupon_applies );
		$inv_split        = mankai_portal_session_invoice_split_package_and_addon_lines(
			is_array( $addon_validation ) ? $addon_validation : null,
			(float) ( $st_data['base_price'] ?? 0 ),
			$session_base_price,
			$discount_session,
			(float) $coupon_pct
		);
		update_post_meta( $session_id, 'mankai_total_amount', $inv_split['base_amount'] );
		$li_meta_key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
		update_post_meta( $session_id, $li_meta_key, mankai_portal_normalize_invoice_line_items_list( $inv_split['invoice_lines'] ) );

		update_post_meta( $session_id, 'mankai_booking_payment_mode', $booking_payment_mode );
		update_post_meta(
			$session_id,
			'mankai_deposit_at_booking',
			$dep_at_booking_snap < 0 ? '-1' : (string) round( $dep_at_booking_snap, 2 )
		);
		if ( is_array( $addon_validation ) && ! empty( $addon_validation['lines'] ) ) {
			update_post_meta( $session_id, 'mankai_booking_addons', wp_slash( wp_json_encode( $addon_validation['lines'] ) ) );
			update_post_meta( $session_id, 'mankai_booking_addons_total', round( $addon_sess_total, 2 ) );
		}
		if ( 'pay_in_full' === $booking_payment_mode ) {
			update_post_meta( $session_id, 'mankai_retainer_amount', 0 );
		} else {
			update_post_meta( $session_id, 'mankai_retainer_amount', $session_retainer );
		}
		if ( mankai_portal_session_type_taxes_enabled( $session_type_key ) && mankai_portal_get_sales_tax_rate_percent() > 0 ) {
			mankai_portal_snapshot_tax_rate_on_save( $session_id );
		}
		$persist_dur = (int) ( $st_data['default_duration'] ?? 0 );
		$persist_dur = (int) mankai_portal_booking_effective_duration_minutes(
			$st_data,
			is_array( $addon_validation ) ? $addon_validation : array()
		);
		update_post_meta( $session_id, 'mankai_session_duration', $persist_dur );
		if ( ! empty( $st_data['included_images'] ) ) {
			update_post_meta( $session_id, 'mankai_included_images', (int) $st_data['included_images'] );
		}
	}

	return $bf_coupon_session_discount;
}

/**
 * Save the booked date and time (then release the date lock and consume the checkout hold), the answers and the idempotency key; hand uploads to the session.
 *
 * @param int        $session_id       Session post id.
 * @param string     $book_date        Booked date (Y-m-d) or empty.
 * @param string     $book_time        Booked time (H:i) or empty.
 * @param bool       $slot_lock_active Whether this request holds the date lock.
 * @param string     $bf_hold_owner    Slot-hold owner for this submit.
 * @param array      $values           Sanitized answers.
 * @param string     $form_id_str      Posted questionnaire form id.
 * @param string     $idemp_key        Idempotency key.
 * @param array|null $form             Form definition.
 */
function mankai_bf_submit_session_schedule( $session_id, $book_date, $book_time, $slot_lock_active, $bf_hold_owner, $values, $form_id_str, $idemp_key, $form ) {
	// Booking calendar date/time (photographer hard-baked step); slot lock
	// released and the checkout hold consumed (exactly once) after the
	// meta write makes the slot visible to availability queries.
	if ( $book_date ) {
		update_post_meta( $session_id, 'mankai_session_date', $book_date );
		if ( $book_time ) {
			update_post_meta( $session_id, 'mankai_session_time', $book_time );
		}
		if ( $slot_lock_active ) {
			mankai_bf_release_cal_slot_lock( $book_date, $book_time );
			$GLOBALS['mankai_bf_slot_lock_held'] = null;
		}
		if ( $book_time && '' !== $bf_hold_owner ) {
			mankai_pi_slot_hold_consume( $book_date, $book_time, $bf_hold_owner );
		}
	}

	mankai_bf_store_booking_answers( $session_id, $values, $form_id_str, $form );
	update_post_meta( $session_id, 'mankai_idempotency_key', $idemp_key );

	// Uploaded files now belong to this session (and, below, to its client).
	if ( function_exists( 'mankai_fu_claim_answers' ) && is_array( $form ) ) {
		mankai_fu_claim_answers( $form, is_array( $values ) ? $values : array(), (int) $session_id );
	}
	if ( function_exists( 'mankai_private_media_mark_questionnaire_uploads' ) ) {
		mankai_private_media_mark_questionnaire_uploads( $session_id, is_array( $values ) ? $values : array(), is_array( $form ) ? $form : array() );
	}

	do_action( 'mankai_portal_session_created', $session_id, 'booking' );
}

/**
 * Store the checkout signature and the signed contract, both with the same signer context: when and from
 * where the client signed (mankai_bf_signer_context()), not when a replay finished it.
 *
 * The signed contract is one record, a signed document on the session: the one staff, the client's portal,
 * the PDF and the reminders all read. (It was once stored a second time as a copy in `_mankai_signed_contract`,
 * which showed staff one signing as two documents; mankai_portal_doc_get_session_documents() still lists a
 * session that holds both as one.)
 *
 * Its title and text are the agreement exactly as the client read it on the booking page (mankai_bf_submit_contract()),
 * never the template filled in again against the new session, whose title and total read differently.
 *
 * @param int        $session_id      Session post id.
 * @param bool       $contract_signed Whether the checkout contract was signed.
 * @param string     $signature       Typed signature.
 * @param array|null $bf_st_data      Session type row.
 * @param array      $settings        Form settings.
 * @param array|null $shown           The agreement as the client read it (mankai_bf_contract_signed_shown()).
 */
function mankai_bf_submit_session_contract( $session_id, $contract_signed, $signature, $bf_st_data, $settings, $shown = null ) {
	$signer = $contract_signed ? mankai_bf_signer_context() : array();
	if ( $contract_signed ) {
		mankai_bf_store_contract_signature( $session_id, $signature, $signer );
	}

	$bf_signed_tpl_id = '';
	if ( is_array( $bf_st_data ) && ! empty( $bf_st_data['preset_contract_template_id'] ) ) {
		$bf_signed_tpl_id = sanitize_key( (string) $bf_st_data['preset_contract_template_id'] );
	} elseif ( ! empty( $settings['contract_doc_key'] ) ) {
		$bf_signed_tpl_id = sanitize_key( (string) $settings['contract_doc_key'] );
	}
	if ( $contract_signed && '' !== $bf_signed_tpl_id && function_exists( 'mankai_portal_doc_render_instance' ) && function_exists( 'mankai_portal_doc_save_project_instances' ) && function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		$bf_doc_instance = mankai_portal_doc_render_instance( $bf_signed_tpl_id, $session_id );
		if ( is_array( $bf_doc_instance ) && is_array( $shown ) ) {
			$bf_doc_instance['title']     = $shown['title'];
			$bf_doc_instance['body_html'] = $shown['body_html'];
		}
		if ( is_array( $bf_doc_instance ) ) {
			$bf_doc_instances   = mankai_portal_doc_get_project_instances( $session_id );
			$bf_doc_instances[] = mankai_bf_signed_contract_instance( $session_id, $bf_doc_instance, $signature, $signer );
			mankai_portal_doc_save_project_instances( $session_id, $bf_doc_instances );
		}
	}
}

/**
 * Record the checkout payment on the session (a failure flags it, tells the studio and queues a durable replay), or mark a 100% coupon checkout as settled.
 * A booking that took no payment because no processor is connected keeps what it would have charged (booking-pay-later.php).
 *
 * @param int    $session_id        Session post id.
 * @param int    $user_id           Client account.
 * @param array  $settings          Form settings.
 * @param bool   $payment_required  Whether the booking charges at checkout.
 * @param string $payment_txn       Gateway transaction id or free-submit marker.
 * @param float  $effective_payment Amount charged.
 */
function mankai_bf_submit_session_payment_record( $session_id, $user_id, $settings, $payment_required, $payment_txn, $effective_payment ) {
	// No payment processor connected: nothing was charged, the retainer stays owed; keep what the booking left for later.
	if ( ! $payment_required && function_exists( 'mankai_bf_pay_later_record' ) ) {
		mankai_bf_pay_later_record( (int) $session_id, (array) $settings );
	}
	// Record payment (skip $0 payments from 100% coupons, but mark retainer / paid-in-full as settled)
	if ( $payment_required && $payment_txn ) {
		$bf_pay_label    = sanitize_text_field( (string) ( $settings['payment_label'] ?? __( 'Retainer', 'mankai-crm' ) ) );
		$bf_booking_kind = ( 'pay_in_full' === ( $settings['booking_payment_mode'] ?? '' ) ) ? 'pay_in_full' : 'retainer';
		if ( $effective_payment > 0 ) {
			$pay_id = mankai_bf_record_payment( $user_id, $session_id, $settings, $payment_txn, $bf_pay_label, 'session', $bf_booking_kind );
			if ( ! $pay_id ) {
				mankai_log( 'Mankai CRM: Payment record failed for session #' . $session_id . ' txn=' . $payment_txn );
				update_post_meta( $session_id, '_mankai_payment_record_failed', 1 );
				update_post_meta( $session_id, '_mankai_failed_payment_txn', $payment_txn );
				update_post_meta( $session_id, '_mankai_failed_payment_amount', $effective_payment );
				mankai_bf_handle_session_payment_record_failure( $session_id, $user_id, $payment_txn, $effective_payment );
				// PAY-006: durable replay — the shutdown compensation holds
				// the full recipe; fire it now so the charge is reconciled
				// even if this process never runs again.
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
							'note'     => 'Payment post insert failed for session #' . $session_id,
						)
					);
				}
			}
			// Either the record exists or a durable reconciliation event does.
			mankai_bf_compensation_clear( 'capture' );
		} elseif ( ! get_post_meta( $session_id, '_mankai_gc_deduct_failed', true ) ) {
			// Nothing was charged, so it is paid only once the gift card covering it was really debited.
			update_post_meta( $session_id, 'mankai_retainer_paid', 1 );
			update_post_meta( $session_id, 'mankai_retainer_paid_at', current_time( 'mysql' ) );
			update_post_meta( $session_id, 'mankai_retainer_txn_id', 'COUPON_100PCT' );
			if ( 'pay_in_full' === $bf_booking_kind ) {
				update_post_meta( $session_id, 'mankai_booking_paid_in_full', 1 );
				update_post_meta( $session_id, 'mankai_booking_paid_in_full_at', current_time( 'mysql' ) );
				update_post_meta( $session_id, 'mankai_booking_payment_txn_id', 'COUPON_100PCT' );
			}
		}
	}
}

/**
 * Store the coupon on the session and log the redemption (its use was reserved before the charge).
 *
 * @param int        $session_id                 Session post id.
 * @param int        $user_id                    Client account.
 * @param array      $settings                   Form settings.
 * @param array|null $coupon_data                Applied coupon, if any.
 * @param float|int  $coupon_pct                 Coupon percent.
 * @param string     $coupon_applies             What the coupon applies to.
 * @param float      $original_payment           Checkout amount before the coupon.
 * @param float      $bf_coupon_discount         Discount taken off the checkout.
 * @param float      $bf_coupon_session_discount Discount taken off the session total.
 */
function mankai_bf_submit_session_coupon( $session_id, $user_id, $settings, $coupon_data, $coupon_pct, $coupon_applies, $original_payment, $bf_coupon_discount, $bf_coupon_session_discount ) {
	// Store coupon details on the session (the use was reserved atomically
	// BEFORE capture — see the pre-capture section; no increment here).
	if ( $coupon_data ) {
		update_post_meta( $session_id, '_mankai_coupon_id', $coupon_data['id'] );
		update_post_meta( $session_id, '_mankai_coupon_code', $coupon_data['code'] );
		update_post_meta( $session_id, '_mankai_coupon_pct', $coupon_pct );
		update_post_meta( $session_id, '_mankai_coupon_applies', $coupon_applies );
		update_post_meta( $session_id, '_mankai_coupon_original_retainer', $original_payment );

		// Audit B2-04: the redemption event. Written here, at the commit
		// point - the charge succeeded and the session exists - and NOT
		// beside mankai_coupon_increment_usage(), which only reserves a use
		// before capture and is compensated by mankai_coupon_release_usage() on
		// every failure exit. A failed checkout therefore logs nothing.
		mankai_coupon_log_redemption(
			$coupon_data,
			array(
				'entity_id'              => $session_id,
				'entity_type'            => 'session',
				'discount'               => $bf_coupon_discount,
				'discount_session_total' => $bf_coupon_session_discount,
				'currency'               => (string) ( $settings['payment_currency'] ?? '' ),
				'user_id'                => $user_id,
			)
		);
	}
}

/**
 * Gift card: bind it to the client and debit the checkout leg; the rest of the work depends on whether the debit went through.
 *
 * @param int        $session_id               Session post id.
 * @param int        $user_id                  Client account.
 * @param array      $settings                 Form settings.
 * @param array|null $gc_card                  Validated gift card, if any.
 * @param float      $effective_payment_pre_gc Checkout amount before the gift card.
 * @param string     $bf_checkout_token        Checkout token (its gift-card reservation).
 * @param string     $booking_payment_mode     retainer or pay_in_full.
 */
function mankai_bf_submit_session_gift_card( $session_id, $user_id, $settings, $gc_card, $effective_payment_pre_gc, $bf_checkout_token, $booking_payment_mode ) {
	// Gift card: bind to account, deduct from card, apply to session, record, email remainder
	if ( $gc_card ) {
		$gc_id_str = (string) ( $gc_card['id'] ?? '' );
		if ( $user_id && '' !== $gc_id_str ) {
			mankai_gc_bind_to_user( $gc_id_str, $user_id );
		}
		$gc_balance    = (float) $gc_card['balance'];
		$retainer_part = min( $gc_balance, $effective_payment_pre_gc );
		// 2026-09 multi-currency audit: what the client is actually being
		// charged in, passed explicitly rather than left to mankai_gc_deduct() to
		// read back off the session. Same expression the session's own
		// `currency` meta is written from above, so the two cannot disagree -
		// and it does not depend on that write still happening first.
		$gc_charge_currency = (string) ( $settings['payment_currency'] ?? mankai_portal_get_default_currency() );
		// Own reservation token: allows spending the earmarked amount and
		// consumes the reservation atomically (invariant I6).
		$deducted = mankai_gc_deduct( $gc_id_str, $retainer_part, $user_id, 'Retainer for session #' . $session_id, $bf_checkout_token, $session_id, 'session', $gc_charge_currency );

		if ( is_wp_error( $deducted ) ) {
			mankai_bf_submit_session_gift_card_failed( $session_id, $gc_card, $gc_id_str, $retainer_part, $deducted );
		} else {
			mankai_bf_submit_session_gift_card_applied( $session_id, $user_id, $settings, $gc_card, $gc_id_str, $deducted, $gc_charge_currency, $booking_payment_mode );
		}
	}
}

/**
 * The card was not debited: the booking stands, the session is flagged and the studio is told to settle it.
 *
 * @param int      $session_id    Session post id.
 * @param array    $gc_card       Gift card.
 * @param string   $gc_id_str     Gift card id.
 * @param float    $retainer_part Amount that should have been debited.
 * @param WP_Error $deducted      Why the debit was refused.
 */
function mankai_bf_submit_session_gift_card_failed( $session_id, $gc_card, $gc_id_str, $retainer_part, $deducted ) {
	mankai_log( 'Mankai CRM: ' . $deducted->get_error_message() . ' (session #' . $session_id . ', gift card)' );
	// The booking stands (the client paid the reduced amount), but the card
	// was not debited: flag the session and tell the studio to settle it.
	$bf_gc_fail_amount = (float) $retainer_part;
	$bf_gc_fail_reason = $deducted->get_error_message();
	update_post_meta(
		$session_id,
		'_mankai_gc_deduct_failed',
		array(
			'card'   => $gc_id_str,
			'amount' => $bf_gc_fail_amount,
			'reason' => $bf_gc_fail_reason,
			'at'     => current_time( 'mysql' ),
		)
	);
	mankai_bf_defer(
		static function () use ( $session_id, $gc_card, $bf_gc_fail_amount, $bf_gc_fail_reason ) {
			mankai_bf_mail_admin_gift_card_failure( (int) $session_id, $gc_card, $bf_gc_fail_amount, $bf_gc_fail_reason );
		}
	);
}

/**
 * The card was debited: note the deposit leg, carry any rest to the session balance, write one ledger payment and email the remaining balance.
 *
 * @param int    $session_id           Session post id.
 * @param int    $user_id              Client account.
 * @param array  $settings             Form settings.
 * @param array  $gc_card              Gift card.
 * @param string $gc_id_str            Gift card id.
 * @param float  $deducted             Amount debited for the checkout leg.
 * @param string $gc_charge_currency   Currency the booking is charged in.
 * @param string $booking_payment_mode retainer or pay_in_full.
 */
function mankai_bf_submit_session_gift_card_applied( $session_id, $user_id, $settings, $gc_card, $gc_id_str, $deducted, $gc_charge_currency, $booking_payment_mode ) {
	$gc_retainer_deducted = 0.0;
	$gc_carry_deducted    = 0.0;

	if ( $deducted > 0 ) {
		update_post_meta( $session_id, '_mankai_gc_id', $gc_id_str );
		update_post_meta( $session_id, '_mankai_gc_code', $gc_card['code'] ?? '' );
		update_post_meta( $session_id, '_mankai_gc_retainer_deducted', $deducted );
		$gc_retainer_deducted = (float) $deducted;
	}

	$gc_carry_deducted = mankai_bf_submit_session_gift_card_carry( $session_id, $user_id, $gc_id_str, $gc_retainer_deducted, $gc_carry_deducted, $gc_charge_currency, $booking_payment_mode );

	mankai_bf_submit_session_gift_card_payment( $session_id, $user_id, $settings, $gc_card, $gc_id_str, $gc_retainer_deducted, $gc_carry_deducted );

	// Email remaining balance (follow-up work; see mankai_bf_send_success_after_commit()).
	$final_gc = mankai_gc_get( $gc_id_str );
	if ( $final_gc && (float) ( $final_gc['balance'] ?? 0 ) > 0 ) {
		mankai_bf_defer(
			static function () use ( $gc_id_str ) {
				mankai_gc_send_balance_email( $gc_id_str );
			}
		);
	}
}

/**
 * Pay-in-full bookings: apply the rest of the card to the session balance (never more than is still owed).
 *
 * @param int    $session_id           Session post id.
 * @param int    $user_id              Client account.
 * @param string $gc_id_str            Gift card id.
 * @param float  $gc_retainer_deducted Checkout leg already debited.
 * @param float  $gc_carry_deducted    Carry leg so far.
 * @param string $gc_charge_currency   Currency the booking is charged in.
 * @param string $booking_payment_mode retainer or pay_in_full.
 * @return float Carry leg debited.
 */
function mankai_bf_submit_session_gift_card_carry( $session_id, $user_id, $gc_id_str, $gc_retainer_deducted, $gc_carry_deducted, $gc_charge_currency, $booking_payment_mode ) {
	// Carry over: apply remaining GC balance to session price (card still logs two deduct lines; ledger gets ONE payment CPT below).
	$updated_gc = mankai_gc_get( $gc_id_str );
	if ( ! is_array( $updated_gc ) ) {
		$updated_gc = array( 'balance' => 0 );
	}
	$gc_remaining_bal = (float) ( $updated_gc['balance'] ?? 0 );
	// Fixed deposit / retainer at booking: gift card may only cover the checkout amount (deposit + tax).
	// Policy: @see mankai_portal_booking_gc_may_carry_to_session_balance()
	if ( $gc_remaining_bal > 0 && mankai_portal_booking_gc_may_carry_to_session_balance( $booking_payment_mode ) ) {
		$session_total = (float) mankai_portal_get_billable_total_amount( $session_id );
		mankai_portal_invalidate_ledger_cache( $session_id );
		$paid_so_far = (float) mankai_portal_calc_paid_to_date( $session_id );
		// Credit the GC deposit leg toward what's already settled so carry cannot double the bill.
		$covered_by_gc_deposit = (float) $gc_retainer_deducted;
		$outstanding           = max( 0, round( $session_total - $paid_so_far - $covered_by_gc_deposit, 2 ) );
		$session_carry         = min( $gc_remaining_bal, $outstanding );
		if ( $session_carry > 0 ) {
			$carry_deducted = mankai_gc_deduct( $gc_id_str, $session_carry, $user_id, 'Session balance for session #' . $session_id, '', $session_id, 'session', $gc_charge_currency );
			if ( is_wp_error( $carry_deducted ) ) {
				mankai_log( 'Mankai CRM: ' . $carry_deducted->get_error_message() . ' (session #' . $session_id . ', gift card carry)' );
			} elseif ( $carry_deducted > 0 ) {
				$gc_carry_deducted = (float) $carry_deducted;
				update_post_meta( $session_id, '_mankai_gc_session_deducted', $carry_deducted );
			}
		}
	}

	return $gc_carry_deducted;
}

/**
 * One ledger payment for the whole gift-card redemption; when it cannot be saved the card is credited back.
 *
 * @param int    $session_id           Session post id.
 * @param int    $user_id              Client account.
 * @param array  $settings             Form settings.
 * @param array  $gc_card              Gift card.
 * @param string $gc_id_str            Gift card id.
 * @param float  $gc_retainer_deducted Checkout leg debited.
 * @param float  $gc_carry_deducted    Carry leg debited.
 */
function mankai_bf_submit_session_gift_card_payment( $session_id, $user_id, $settings, $gc_card, $gc_id_str, $gc_retainer_deducted, $gc_carry_deducted ) {
	$gc_total_applied = round( $gc_retainer_deducted + $gc_carry_deducted, 2 );
	if ( $gc_total_applied > 0.009 ) {
		$title_gc  = mankai_i18n_payment_title( 'gift_card', get_the_title( $session_id ) );
		$gc_pay_id = wp_insert_post(
			array(
				'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status' => 'publish',
				'post_title'  => $title_gc,
			),
			true
		);
		if ( ! is_wp_error( $gc_pay_id ) ) {
			$note_parts = mankai_i18n_gift_card_note_parts( $gc_retainer_deducted, mankai_gc_mask_code( (string) ( $gc_card['code'] ?? '' ) ), $gc_carry_deducted );
			$gc_currency = $settings['payment_currency'] ?? mankai_portal_get_default_currency();
			update_post_meta( $gc_pay_id, 'mankai_project_id', $session_id );
			update_post_meta( $gc_pay_id, 'mankai_session_id', $session_id );
			update_post_meta( $gc_pay_id, 'mankai_client_user_id', $user_id );
			update_post_meta( $gc_pay_id, 'mankai_amount', $gc_total_applied );
			update_post_meta( $gc_pay_id, 'mankai_payment_amount', $gc_total_applied );
			update_post_meta( $gc_pay_id, 'mankai_currency', $gc_currency );
			update_post_meta( $gc_pay_id, 'mankai_paid_at', current_time( 'mysql' ) );
			update_post_meta( $gc_pay_id, 'mankai_payment_status', 'completed' );
			update_post_meta( $gc_pay_id, 'mankai_payment_method', 'gift_card' );
			$gc_computed_type = mankai_portal_calc_payment_type( $session_id, $gc_total_applied );
			update_post_meta( $gc_pay_id, 'mankai_payment_type', $gc_computed_type );
			update_post_meta( $gc_pay_id, 'mankai_payment_category', 'session_payment' );
			update_post_meta( $gc_pay_id, 'mankai_gateway_provider', 'gift_card' );
			update_post_meta( $gc_pay_id, 'mankai_gateway_transaction_id', 'GC_' . $gc_id_str . '_booking' );
			$gc_pay_note = ! empty( $note_parts ) ? implode( ' · ', $note_parts ) : __( 'Gift card (booking)', 'mankai-crm' );
			update_post_meta( $gc_pay_id, 'mankai_payment_note', $gc_pay_note );
			update_post_meta( $gc_pay_id, 'mankai_applies_to_project_balance', 1 );
			if ( $gc_retainer_deducted > 0 ) {
				update_post_meta( $gc_pay_id, '_mankai_gc_retainer_component', round( $gc_retainer_deducted, 2 ) );
			}
			if ( $gc_carry_deducted > 0 ) {
				update_post_meta( $gc_pay_id, '_mankai_gc_balance_component', round( $gc_carry_deducted, 2 ) );
			}

			mankai_portal_invalidate_ledger_cache( $session_id );
			mankai_portal_sync_paid_amount_meta_for_entity( $session_id );
			do_action( 'mankai_portal_payment_recorded', $gc_pay_id, $session_id, $user_id );

			// Audit B2-10: one row for the whole redemption (deposit leg +
			// carry leg are a single ledger payment), written only once the
			// payment post exists. The reversal branch below therefore
			// cannot leave a success logged.
			// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged: the left side must be evaluated once.
			mankai_gc_log_redemption_activity( mankai_gc_get( $gc_id_str ) ?: $gc_card, (float) $gc_total_applied, $session_id, 'session', $user_id, (int) $gc_pay_id );
		} else {
			// Payment record failed after the card was charged: reverse so the gift card is not debited
			// without a corresponding ledger payment.
			mankai_gc_credit_balance( $gc_id_str, $gc_total_applied );
			delete_post_meta( $session_id, '_mankai_gc_retainer_deducted' );
			delete_post_meta( $session_id, '_mankai_gc_session_deducted' );
			mankai_log( 'Mankai CRM: gift card booking payment insert failed; reversed ' . $gc_total_applied . ' on card ' . $gc_id_str . ' (session #' . $session_id . ')' );
		}
	}
}

/**
 * Booking committed: void the failure compensations, mark the checkout done, queue follow-up work and reply.
 *
 * @param int    $session_id         Session post id.
 * @param int    $user_id            Client account.
 * @param array  $values             Sanitized answers.
 * @param array  $settings           Form settings.
 * @param string $session_title      Session title.
 * @param string $bf_checkout_token  Checkout token.
 * @param bool   $bf_notify_new_user Whether this submit created the client's account (a new guest).
 */
function mankai_bf_submit_session_finish( $session_id, $user_id, $values, $settings, $session_title, $bf_checkout_token, $bf_notify_new_user ) {
	update_post_meta( $session_id, '_mankai_booked_at', current_time( 'Y-m-d' ) );
	// The cached balance the Sessions list and the Overview read was worked out when the post was inserted, before its
	// price, coupon and payments were written: work it out again from the finished booking.
	mankai_portal_rollup_update_entity( (int) $session_id );

	// Booking committed: all failure compensations are void, and the checkout
	// is marked done BEFORE any slow follow-up work can time the request out.
	mankai_bf_compensation_commit_all();
	if ( $bf_checkout_token ) {
		mankai_pi_stripe_done_set( 'booking', $bf_checkout_token, (int) $session_id );
	}

	// The marketing box, now, while the request (or the paid replay's stored fields) still holds it.
	if ( function_exists( 'mankai_bf_submit_record_consent' ) ) {
		mankai_bf_submit_record_consent( 0, (int) $user_id );
	}

	// Follow-up work: notifications, workflows and emails. Each task runs on
	// its own, after the reply where the server supports it.
	mankai_bf_defer(
		static function () use ( $session_id, $user_id, $values ) {
			do_action( 'mankai_portal_booking_submitted', $session_id, $user_id, $values );
		}
	);
	$on_submit_wf = sanitize_key( (string) ( $settings['on_submit_workflow'] ?? '' ) );
	if ( '' !== $on_submit_wf && function_exists( 'mankai_portal_wf_execute' ) ) {
		mankai_bf_defer(
			static function () use ( $on_submit_wf, $session_id ) {
				mankai_portal_wf_execute( $on_submit_wf, $session_id );
			}
		);
	}
	// No WordPress "Login Details" email goes to the new client: the studio's own confirmation below is what they
	// get, and they sign in with an emailed code, or the password reset link (the account has no password they know).
	// A booking made with a client's email waits for that client: the code email stands in for the confirmation, which
	// follows once the client has entered the code (booking-claim.php). Every guest's reply carries the same code box data.
	$claim = mankai_bf_claim_begin( $user_id, $session_id, $session_title, $settings, $bf_notify_new_user );
	if ( ! mankai_bf_claim_is_holder( $user_id ) ) {
		mankai_bf_defer(
			static function () use ( $user_id, $session_title, $settings, $session_id ) {
				mankai_portal_session_send_booking_confirmed_once( $user_id, $session_title, $session_id, $settings );
			}
		);
	}

	mankai_bf_send_success_after_commit(
		array(
			'message' => __( 'Booking submitted.', 'mankai-crm' ),
			'post_id' => $session_id,
			'booked'  => function_exists( 'mankai_fb_booking_app_booked_token' ) ? mankai_fb_booking_app_booked_token( $session_id ) : '', // A reload shows this booking again (booking-app/done-again.php).
		) + ( $claim ? array( 'claim' => $claim ) : array() )
	);
}
