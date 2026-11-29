<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ============================================================
// Client gallery: picks AJAX, paid-extras returns and the password
// prompt. The page itself is unified-gallery.php; photo protection is
// gallery-protection.php; the extras price is gallery-upsell.php.
// ============================================================

require_once __DIR__ . '/gallery-upsell.php';
// "Submit selections": the checks, and the Stripe or PayPal payment for photos beyond the package (or, with no processor, the bill for later).
require_once __DIR__ . '/gallery-selection-checkout.php';
// The PayPal return for that payment: capture, record, unlock.
require_once __DIR__ . '/gallery-selection-paypal.php';
// The Stripe return for that payment: verify the session, record, unlock.
require_once __DIR__ . '/gallery-selection-stripe-return.php';

/**
 * Handle selection submission (AJAX).
 */
function mankai_portal_ajax_gallery_toggle_select() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );

	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'You need to be logged in to do that.', 'mankai-crm' ) );
	}

	$gallery_id    = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$attachment_id = absint( wp_unslash( $_POST['attachment_id'] ?? 0 ) );
	$blob_id       = absint( wp_unslash( $_POST['blob_id'] ?? 0 ) );
	$selected      = isset( $_POST['selected'] ) ? (bool) $_POST['selected'] : false;
	$notes         = sanitize_textarea_field( (string) wp_unslash( $_POST['notes'] ?? '' ) );

	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		wp_send_json_error( __( 'Something was wrong with your request. Please refresh and try again.', 'mankai-crm' ) );
	}

	$user_id = get_current_user_id();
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

	// Proofing galleries always accept hearts, even if the old toggle is off.
	$sel_enabled = function_exists( 'mankai_portal_gallery_needs_client_selections' )
		? mankai_portal_gallery_needs_client_selections( $gallery )
		: (bool) ( $gallery['selection_enabled'] ?? false );
	if ( ! $sel_enabled ) {
		wp_send_json_error( __( 'Selections aren’t available for this gallery.', 'mankai-crm' ) );
	}

	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	$index  = mankai_portal_gallery_find_image_index( $images, $attachment_id, $blob_id );
	if ( null === $index ) {
		wp_send_json_error( __( 'We couldn’t find that photo in this gallery.', 'mankai-crm' ) );
	}
	// Open gallery, not yet submitted, and the limit only for a new pick (src/features/galleries/client-picks.php).
	$refusal = mankai_portal_gallery_pick_refusal( $gallery, $images, $index, $selected );
	if ( '' !== $refusal ) {
		wp_send_json_error( $refusal );
	}

	$attachment_id                       = absint( $images[ $index ]['attachment_id'] ?? 0 );
	$blob_id                             = absint( $images[ $index ]['blob_id'] ?? 0 );
	$images[ $index ]['client_selected'] = $selected ? 1 : 0;
	$images[ $index ]['client_notes']    = $notes;

	// SCALE-001: for migrated galleries, update just the one changed row instead of
	// rewriting the entire serialized array (the previous behavior that did not scale).
	if ( function_exists( 'mankai_gallery_is_migrated' ) && mankai_gallery_is_migrated( $gallery_id ) && function_exists( 'mankai_gallery_set_image_selection' ) ) {
		mankai_gallery_set_image_selection( $gallery_id, $attachment_id, $selected, $notes, $blob_id );
	} elseif ( function_exists( 'mankai_portal_save_gallery_images' ) ) {
		mankai_portal_save_gallery_images( $gallery_id, $images );
	}

	$new_count = count(
		array_filter(
			$images,
			function ( $img ) {
				return ! empty( $img['client_selected'] );
			}
		)
	);

	wp_send_json_success(
		array(
			'selected'        => $selected,
			'selection_count' => $new_count,
		)
	);
}

/**
 * Handle "Submit Selections" (AJAX) - marks the gallery with submitted flag.
 */
function mankai_portal_ajax_gallery_submit_selections() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );

	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'You need to be logged in to do that.', 'mankai-crm' ) );
	}

	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	if ( ! $gallery_id ) {
		wp_send_json_error( __( 'We couldn’t open that gallery. Please go back and try again.', 'mankai-crm' ) );
	}

	$user_id = get_current_user_id();
	$gallery = mankai_portal_gallery_submit_open_gallery( $gallery_id, $user_id );

	// Idempotent: a duplicate submit succeeds without re-running the submission hooks.
	if ( ! empty( $gallery['selections_submitted'] ) || (int) get_post_meta( $gallery_id, 'mankai_selections_submitted', true ) === 1 ) {
		wp_send_json_success(
			array(
				'message'   => mankai_portal_gallery_selections_thanks_message( $gallery_id ),
				'duplicate' => true,
				'reload'    => true,
			)
		);
	}

	// Server-side extras pricing: never trust client-submitted cost.
	$session_id = (int) ( $gallery['session_id'] ?? 0 );

	// Delivered, expired or locked galleries take no picks, so they never start an extras payment.
	$closed = function_exists( 'mankai_portal_gallery_closed_for_picks' ) ? mankai_portal_gallery_closed_for_picks( $gallery ) : '';
	if ( '' !== $closed ) {
		wp_send_json_error( $closed );
	}

	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? (array) mankai_portal_get_gallery_images( $gallery_id ) : array();

	// The price (gallery-upsell.php): the picks beyond the package at the per-photo rate, or the flat
	// whole-gallery price when the client chose it and it's on offer. Only that choice comes from here.
	$quote = mankai_portal_gallery_upsell_quote( $gallery, $images, sanitize_key( wp_unslash( $_POST['upsell_mode'] ?? 'per_photo' ) ) );
	if ( '' !== $quote['error'] ) {
		wp_send_json_error( $quote['error'] );
	}

	if ( $quote['extras'] > 0 && $quote['cost'] > 0 ) {
		$currency = $session_id ? mankai_portal_get_currency( $session_id ) : mankai_portal_get_default_currency();
		if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
			$currency = mankai_portal_gateway_paypal_currency_code( $currency );
		}
		// No payment processor to pay with: the picks go in and the studio bills the extras later.
		if ( function_exists( 'mankai_portal_gallery_extras_bill_later' ) && mankai_portal_gallery_extras_bill_later() ) {
			mankai_portal_gallery_submit_billed_later( $gallery_id, $user_id, $quote, $currency );
		}
		$active_gw = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';

		$gallery_url = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : home_url();

		if ( 'stripe' === $active_gw && function_exists( 'mankai_portal_stripe_is_configured' ) && mankai_portal_stripe_is_configured() ) {
			mankai_portal_gallery_submit_stripe_checkout( $gallery_id, $user_id, $gallery_url, $currency, $quote );
		}

		mankai_portal_gallery_submit_paypal_checkout( $gallery_id, $user_id, $gallery_url, $currency, $quote );
	}

	mankai_portal_gallery_submit_without_payment( $gallery_id, $user_id );
}

/**
 * Client-facing confirmation after selections are submitted.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string
 */
function mankai_portal_gallery_selections_thanks_message( $gallery_id ) {
	unset( $gallery_id );

	return __( 'Thanks! Your selections are in. We’ll edit your chosen photos and email you when your gallery is ready.', 'mankai-crm' );
}

/**
 * Whether PI context may finalize selection-extras PayPal for this request (LB-003).
 *
 * @param array|null $ctx        From mankai_pi_paypal_order_ctx_get().
 * @param string     $order_id   PayPal order id from return token.
 * @param int        $gallery_id Gallery from URL.
 * @param int        $user_id    Current user.
 * @return true|WP_Error
 */
function mankai_portal_sel_extras_paypal_assert_ctx_for_request( $ctx, $order_id, $gallery_id, $user_id ) {
	$order_id   = sanitize_text_field( (string) $order_id );
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( $user_id );
	if ( ! is_array( $ctx ) || '' === $order_id || ! $gallery_id || ! $user_id ) {
		return new WP_Error( 'cp_sel_pp_unbound', __( 'This payment could not be matched to your checkout.', 'mankai-crm' ) );
	}
	if ( 'selection_extras' !== sanitize_key( (string) ( $ctx['purpose'] ?? '' ) ) ) {
		return new WP_Error( 'cp_sel_pp_purpose', __( 'This payment belongs to a different checkout.', 'mankai-crm' ) );
	}
	if ( absint( $ctx['gallery_id'] ?? 0 ) !== $gallery_id ) {
		return new WP_Error( 'cp_sel_pp_gallery', __( 'This payment could not be matched to this gallery.', 'mankai-crm' ) );
	}
	$ctx_user = absint( $ctx['user_id'] ?? 0 );
	if ( $ctx_user && $ctx_user !== $user_id ) {
		return new WP_Error( 'cp_sel_pp_user', __( 'This payment could not be matched to your account.', 'mankai-crm' ) );
	}
	if ( ! hash_equals( (string) ( $ctx['order'] ?? '' ), $order_id ) ) {
		return new WP_Error( 'cp_sel_pp_order', __( 'This payment could not be matched to your checkout.', 'mankai-crm' ) );
	}
	if ( (float) ( $ctx['amount'] ?? 0 ) <= 0 || '' === strtoupper( (string) ( $ctx['currency'] ?? '' ) ) ) {
		return new WP_Error( 'cp_sel_pp_money', __( 'Payment could not be verified.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Unlock selections only after durable payment commit (LB-003 invariant). Both gateways' returns,
 * webhooks and reconciliation end here.
 *
 * @param int        $gallery_id   Gallery ID.
 * @param int        $user_id      User ID.
 * @param int        $extras_count Extra image count (for notes / confirm UX).
 * @param string     $upsell_mode  What was paid for, from the checkout's own record: per_photo or whole_gallery.
 * @param array|null $picks        Photos picked when that checkout started, from its own record.
 * @return void
 */
function mankai_portal_sel_extras_unlock_after_payment( $gallery_id, $user_id, $extras_count = 0, $upsell_mode = '', $picks = null ) {
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( $user_id );
	if ( ! $gallery_id || ! $user_id ) {
		return;
	}

	// The picks become what was bought (every photo, or the ones paid for) before they are sent (gallery-upsell.php).
	mankai_portal_gallery_apply_purchase( $gallery_id, $upsell_mode, $picks );

	// Paid extras freeze the picks. Delivery stays a staff action.
	if ( function_exists( 'mankai_portal_gallery_mark_selections_submitted' ) ) {
		mankai_portal_gallery_mark_selections_submitted( $gallery_id, $user_id, array( 'extras_paid' => true ) );
		return;
	}

	update_post_meta( $gallery_id, 'mankai_selections_submitted', 1 );
	update_post_meta( $gallery_id, 'mankai_selections_submitted_at', current_time( 'mysql' ) );
	update_post_meta( $gallery_id, 'mankai_selections_extras_paid', 1 );
	update_post_meta( $gallery_id, 'mankai_selections_extras_paid_at', current_time( 'mysql' ) );

	do_action( 'mankai_portal_gallery_selections_submitted', $gallery_id, $user_id );
}

/**
 * Queue payment_record reconciliation when capture succeeded but insert failed.
 *
 * @param string              $txn_id Capture id.
 * @param float               $amount Amount.
 * @param string              $currency ISO currency.
 * @param array<string,mixed> $recipe Replay recipe.
 * @param string              $note Audit note.
 * @return string Event id.
 */
function mankai_portal_sel_extras_paypal_enqueue_persist_failure( $txn_id, $amount, $currency, array $recipe, $note = '' ) {
	if ( ! function_exists( 'mankai_pi_recon_enqueue' ) ) {
		return '';
	}
	return (string) mankai_pi_recon_enqueue(
		array(
			'type'     => 'payment_record',
			'gateway'  => 'paypal',
			'txn_id'   => sanitize_text_field( (string) $txn_id ),
			'amount'   => (float) $amount,
			'currency' => strtoupper( sanitize_text_field( (string) $currency ) ),
			'recipe'   => $recipe,
			'note'     => (string) $note,
		)
	);
}

/**
 * Stable finalize-claim key for a selection-extras PayPal order.
 *
 * @param string $order_id PayPal order id.
 * @return string
 */
function mankai_portal_sel_extras_paypal_finalize_lock_key( $order_id ) {
	return 'sel_pp:' . sanitize_text_field( (string) $order_id );
}

/**
 * Idempotent success payload when extras are already paid / recorded.
 *
 * @param int      $gallery_id Gallery id.
 * @param int|null $payment_id Optional payment post id.
 * @return array{success:bool,payment_id?:int,amount:float,currency:string,extras_count:int,already_processed:bool}
 */
function mankai_portal_sel_extras_paypal_idempotent_success( $gallery_id, $payment_id = null ) {
	$gallery_id = absint( $gallery_id );
	$out        = array(
		'success'           => true,
		'already_processed' => true,
		'amount'            => (float) get_post_meta( $gallery_id, '_mankai_sel_extras_paid_amount', true ),
		'currency'          => (string) get_post_meta( $gallery_id, '_mankai_sel_extras_paid_currency', true ),
		'extras_count'      => (int) get_post_meta( $gallery_id, '_mankai_sel_extras_paid_count', true ),
	);
	if ( $payment_id ) {
		$out['payment_id'] = (int) $payment_id;
		// A6-31: one reader for a payment's worth; `payment_amount` is a legacy mirror.
		$out['amount']       = function_exists( 'mankai_portal_payment_get_display_gross_amount' )
			? (float) mankai_portal_payment_get_display_gross_amount( (int) $payment_id )
			: (float) get_post_meta( (int) $payment_id, 'mankai_amount', true );
		$out['currency']     = (string) get_post_meta( (int) $payment_id, 'mankai_currency', true );
		$out['extras_count'] = (int) get_post_meta( (int) $payment_id, '_mankai_sel_extras_count', true );
	}
	return $out;
}

/**
 * Re-check durable selection-extras commit for an order (post-claim / loser path).
 *
 * @param string $order_id   PayPal order id.
 * @param int    $gallery_id Gallery id.
 * @param int    $user_id    User id.
 * @return array{success:bool,payment_id?:int,amount?:float,currency?:string,extras_count?:int,already_processed?:bool}|null
 */
function mankai_portal_sel_extras_paypal_find_committed( $order_id, $gallery_id, $user_id ) {
	$order_id   = sanitize_text_field( (string) $order_id );
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( $user_id );
	$dedup_key  = '_mankai_sel_pp_capture_' . md5( $order_id );

	if ( (int) get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true ) === 1 || get_transient( $dedup_key ) ) {
		return mankai_portal_sel_extras_paypal_idempotent_success( $gallery_id );
	}

	if ( function_exists( 'mankai_portal_find_payment_id_by_paypal_order_id' ) ) {
		$existing = mankai_portal_find_payment_id_by_paypal_order_id( $order_id );
		// Recorded but not unlocked (an interrupted return): only this client's extras payment for this gallery.
		$ctx = $existing ? mankai_portal_sel_extras_paypal_recovery_ctx( $existing, $order_id, $gallery_id, $user_id ) : null;
		if ( $ctx ) {
			set_transient( $dedup_key, 1, HOUR_IN_SECONDS );
			$cnt = (int) get_post_meta( $existing, '_mankai_sel_extras_count', true );
			if ( (int) get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true ) !== 1 ) {
				mankai_portal_sel_extras_unlock_after_payment( $gallery_id, $user_id, $cnt, (string) ( $ctx['upsell_mode'] ?? '' ), $ctx['picks'] ?? null );
			}
			return mankai_portal_sel_extras_paypal_idempotent_success( $gallery_id, (int) $existing );
		}
	}

	return null;
}

/**
 * Verified selection-extras PayPal capture + payment commit + unlock (LB-003).
 *
 * Ordering: atomic claim → re-check durable → verified capture → durable payment → unlock.
 *
 * @param string $order_id   PayPal order id (return token).
 * @param int    $gallery_id Gallery id from URL.
 * @param int    $user_id    Current user.
 * @return array{success?:bool,error?:string,payment_id?:int,amount?:float,currency?:string,extras_count?:int,already_processed?:bool}
 */
function mankai_portal_sel_extras_paypal_finalize_verified( $order_id, $gallery_id, $user_id ) {
	$order_id   = sanitize_text_field( (string) $order_id );
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( $user_id );

	$refusal = mankai_portal_sel_extras_paypal_finalize_refusal( $order_id, $gallery_id, $user_id );
	if ( null !== $refusal ) {
		return $refusal;
	}

	// Fast idempotent path (no claim required once durable commit is visible).
	$committed = mankai_portal_sel_extras_paypal_find_committed( $order_id, $gallery_id, $user_id );
	if ( is_array( $committed ) ) {
		return $committed;
	}

	$lock_key = mankai_portal_sel_extras_paypal_finalize_lock_key( $order_id );
	if ( ! function_exists( 'mankai_pi_capture_lock_acquire' ) || ! mankai_pi_capture_lock_acquire( $lock_key ) ) {
		// Concurrent finalizer owns the claim — never mutate. Re-check durable commit.
		$committed = mankai_portal_sel_extras_paypal_find_committed( $order_id, $gallery_id, $user_id );
		if ( is_array( $committed ) ) {
			return $committed;
		}
		return array(
			'error'             => 'finalize_in_progress',
			'already_processed' => false,
		);
	}

	try {
		return mankai_portal_sel_extras_paypal_finalize_claimed( $order_id, $gallery_id, $user_id );
	} finally {
		if ( function_exists( 'mankai_pi_capture_lock_release' ) ) {
			mankai_pi_capture_lock_release( $lock_key );
		}
	}
}

/**
 * PayPal's return after the client approves paying for photos beyond the package: capture, record,
 * unlock the picks, then back to the gallery. A gateway's return can't carry a nonce; the order's
 * own context ties it to this gallery and client (mankai_portal_sel_extras_paypal_finalize_verified()).
 */
function mankai_portal_maybe_capture_selection_extras_return() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a gateway return, bound by the order's context.
	if ( ! mankai_request_get_filled( 'cp_sel_capture' ) || ! mankai_request_get_filled( 'token' ) || ! mankai_request_get_filled( 'cp_sel_gallery' ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}

	$gallery_id = mankai_request_get_int( 'cp_sel_gallery' );
	$order_id   = mankai_request_get_text( 'token' );
	$user_id    = get_current_user_id();
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$result = mankai_portal_sel_extras_paypal_finalize_verified( $order_id, $gallery_id, $user_id );
	// Concurrent return/callback lost the claim: brief wait then re-enter for
	// idempotent success once the winner commits (never forces a second mutation).
	if ( empty( $result['success'] ) && 'finalize_in_progress' === (string) ( $result['error'] ?? '' ) ) {
		usleep( 250000 );
		$result = mankai_portal_sel_extras_paypal_finalize_verified( $order_id, $gallery_id, $user_id );
	}
	if ( empty( $result['success'] ) ) {
		return;
	}

	mankai_portal_selection_extras_stripe_redirect_after_capture(
		$gallery_id,
		$user_id,
		array(
			'amount'   => (float) ( $result['amount'] ?? 0 ),
			'currency' => (string) ( $result['currency'] ?? '' ),
			'count'    => (int) ( $result['extras_count'] ?? 0 ),
		)
	);
}

// ─── Capture extras payment return from Stripe ───────────────
/**
 * Minor units Stripe must charge for a selection-extras upsell.
 *
 * One reader for both sides of the flow - the Checkout line item and the return
 * verification below - so they cannot drift. They used to agree only by accident,
 * because both hardcoded "x 100"; a zero-decimal currency (JPY, HUF, TWD, KRW)
 * has no minor unit, so that scale overcharged by 100x while the line item's own
 * `currency` field said otherwise. {@see mankai_portal_stripe_amount_to_minor_units()}
 * is the currency-aware conversion.
 *
 * @param float  $extras_cost Extra-photo charge in major units.
 * @param string $currency    ISO code the charge is denominated in.
 * @return int Minor units for Stripe `unit_amount` / `amount_total`.
 */
function mankai_portal_sel_extras_stripe_minor_units( $extras_cost, $currency ) {
	return (int) mankai_portal_stripe_amount_to_minor_units( (float) $extras_cost, (string) $currency );
}

/**
 * Whether a returned Checkout Session actually charged the expected extras price.
 *
 * This flow had no amount check at all: the return handler read `extras_cost`
 * back out of its own pending row and recorded a completed payment for it without
 * ever looking at `amount_total`, so a tampered or mispriced Session was booked as
 * a full-price success. Mirrors the print-order gate in integrations/stripe.php:
 * currency must match exactly and the amount to within MANKAI_PORTAL_TOLERANCE, and
 * anything missing fails closed rather than defaulting to the expected value.
 *
 * @param array  $session_resp      Checkout Session as returned by the Stripe API.
 * @param float  $expected_cost     Expected charge in major units.
 * @param string $expected_currency Expected ISO code.
 * @return bool True only when the charge matches; false means do not fulfill.
 */
function mankai_portal_sel_extras_stripe_amount_matches( $session_resp, $expected_cost, $expected_currency ) {
	if ( ! is_array( $session_resp ) || ! isset( $session_resp['amount_total'] ) ) {
		return false;
	}
	$expected_cost     = (float) $expected_cost;
	$expected_currency = strtoupper( sanitize_text_field( (string) $expected_currency ) );
	$got_currency      = strtoupper( sanitize_text_field( (string) ( $session_resp['currency'] ?? '' ) ) );
	if ( $expected_cost <= 0 || '' === $expected_currency || '' === $got_currency || $got_currency !== $expected_currency ) {
		return false;
	}
	$got_amount = mankai_portal_stripe_minor_units_to_amount( (int) $session_resp['amount_total'], $got_currency );
	// Tolerance scaled to the currency's minor unit: the raw 0.01 constant is one
	// cent, which against a zero-decimal currency is 1/100 of the smallest unit it
	// can express, so a one-unit rounding difference failed this gate.
	if ( function_exists( 'mankai_portal_amounts_match' ) ) {
		return mankai_portal_amounts_match( $got_amount, $expected_cost, $got_currency );
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.02;
	return abs( (float) $got_amount - $expected_cost ) <= $tol;
}

/**
 * Redirect after selection-extras Stripe capture (success or idempotent replay).
 *
 * @param int        $gallery_id Gallery ID.
 * @param int        $user_id    User ID.
 * @param array|null $confirm    Optional payload for mankai_sel_extras_confirm_* transient (gallery_id set to delivered redirect target).
 */
function mankai_portal_selection_extras_stripe_redirect_after_capture( $gallery_id, $user_id, $confirm = null ) {
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( $user_id );
	if ( $gallery_id <= 0 || $user_id <= 0 ) {
		return;
	}
	$session_id          = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	$redirect_gallery_id = $gallery_id;
	if ( $session_id && function_exists( 'mankai_portal_get_gallery_for_session' ) ) {
		$session_gallery = mankai_portal_get_gallery_for_session( $session_id );
		if ( ! empty( $session_gallery['ID'] ) ) {
			$redirect_gallery_id = (int) $session_gallery['ID'];
		}
	}
	if ( is_array( $confirm ) ) {
		$confirm['gallery_id'] = $redirect_gallery_id;
		set_transient( 'mankai_sel_extras_confirm_' . $user_id, $confirm, 120 );
	}
	$redirect = function_exists( 'mankai_portal_get_view_gallery_url' )
		? mankai_portal_get_view_gallery_url( $redirect_gallery_id )
		: home_url();
	if ( function_exists( 'mankai_portal_stripe_browser_redirect' ) ) {
		mankai_portal_stripe_browser_redirect( $redirect );
		return;
	}
	if ( ! headers_sent() ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Stripe's return after the client pays for photos beyond the package (the webhook and the pending-row
 * sweep run it too, as the client): check the session is paid, is theirs for this gallery and charged
 * what it was created for, record the payment and unlock the picks. A gateway's return can't carry a
 * nonce; the session, fetched from Stripe, is the proof.
 */
function mankai_portal_maybe_capture_selection_extras_stripe_return() {
	$request = mankai_portal_sel_extras_stripe_return_request();
	if ( null === $request ) {
		return;
	}
	list( $gallery_id, $cs_id, $user_id, $extras_token ) = $request;

	if ( function_exists( 'mankai_pi_stripe_done_id' ) && mankai_pi_stripe_done_id( 'sel_extras', $extras_token ) ) {
		mankai_portal_selection_extras_stripe_redirect_after_capture( $gallery_id, $user_id );
		return;
	}

	$dedup_ttl = apply_filters( 'mankai_portal_stripe_checkout_dedup_ttl', ( defined( 'YEAR_IN_SECONDS' ) ? YEAR_IN_SECONDS : 31536000 ), 'selection_extras' );

	$dedup_key = 'mankai_sel_stripe_done_' . md5( $cs_id );
	if ( get_transient( $dedup_key ) ) {
		mankai_portal_selection_extras_stripe_redirect_after_capture( $gallery_id, $user_id );
		return;
	}

	$session_resp = mankai_portal_stripe_api_request( 'checkout/sessions/' . $cs_id, array(), 'GET' );
	if ( is_wp_error( $session_resp ) || ( $session_resp['payment_status'] ?? '' ) !== 'paid' || ! mankai_pi_stripe_session_is_for( $session_resp, $gallery_id, $user_id, 'selection_extras' ) ) {
		return;
	}

	$pi_id = function_exists( 'mankai_portal_stripe_normalize_payment_intent_id' )
		? mankai_portal_stripe_normalize_payment_intent_id( $session_resp['payment_intent'] ?? null )
		: sanitize_text_field( (string) ( $session_resp['payment_intent'] ?? '' ) );

	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$existing_payment_id = mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id );
		if ( $existing_payment_id ) {
			set_transient( $dedup_key, 1, $dedup_ttl );
			mankai_portal_sel_extras_stripe_return_known_payment( $gallery_id, $user_id, $extras_token, $existing_payment_id );
			return;
		}
	}

	$transient_key = 'mankai_sel_extras_' . $gallery_id . '_' . $user_id;
	// What this session bought, from the session itself: the pending row holds the client's latest checkout.
	$data = mankai_portal_sel_extras_stripe_paid_for(
		$session_resp,
		function_exists( 'mankai_pi_stripe_pending_get' ) ? mankai_pi_stripe_pending_get( 'sel_extras', $extras_token ) : null,
		get_transient( $transient_key )
	);
	if ( null === $data ) {
		mankai_log( 'Mankai CRM: Stripe selection extras return missing cart payload. cs=' . $cs_id . ' gallery=' . $gallery_id );
		return;
	}

	// Verify the charge against the expected extra-photo price BEFORE anything records
	// success (invariant I1). This flow had no amount check at all: it read
	// `extras_cost` back out of its own pending row and booked a completed
	// payment for that figure without ever looking at what Stripe charged.
	$expected_cost     = (float) ( $data['extras_cost'] ?? 0 );
	$expected_currency = strtoupper( sanitize_text_field( (string) ( $data['currency'] ?? mankai_portal_get_default_currency() ) ) );
	if ( ! mankai_portal_sel_extras_stripe_amount_matches( $session_resp, $expected_cost, $expected_currency ) ) {
		mankai_portal_sel_extras_stripe_return_refuse_mismatch( $session_resp, $cs_id, $gallery_id, $pi_id, $expected_cost, $expected_currency );
		// Latch so a reload cannot re-refund the same Session.
		set_transient( $dedup_key, 1, $dedup_ttl );
		return;
	}

	mankai_portal_sel_extras_stripe_return_mark_paid( $extras_token, $data, $cs_id, $gallery_id, $user_id );

	$amount  = (float) ( $data['extras_cost'] ?? 0 );
	$rounded = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( $amount, 2 );

	// Race: another request may have recorded this PaymentIntent between the check above and now.
	if ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$existing_race = mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id );
		if ( $existing_race ) {
			delete_transient( $transient_key );
			mankai_portal_sel_extras_stripe_return_known_payment( $gallery_id, $user_id, $extras_token, $existing_race );
			return;
		}
	}

	$payment_id = mankai_portal_sel_extras_stripe_return_insert_payment( $gallery_id, $user_id, $data, $pi_id, $rounded );
	if ( ! $payment_id ) {
		return;
	}
	if ( function_exists( 'mankai_pi_stripe_done_set' ) ) {
		mankai_pi_stripe_done_set( 'sel_extras', $extras_token, (int) $payment_id );
	}
	set_transient( $dedup_key, 1, $dedup_ttl );

	delete_transient( $transient_key );

	mankai_portal_sel_extras_stripe_return_unlock_and_redirect( $gallery_id, $user_id, $data );
}

/**
 * Password screen for a locked gallery: the unified gallery page shows it until the password is entered.
 *
 * @param int                  $gallery_id   Gallery post ID.
 * @param array<string, mixed> $gallery      Gallery record (mankai_portal_get_gallery()).
 * @param string               $public_token Public link token, or '' for a signed-in client.
 * @return string HTML.
 */
function mankai_portal_render_gallery_password_prompt( $gallery_id, $gallery, $public_token = '' ) {
	$title    = $gallery['post_title'] ? $gallery['post_title'] : __( 'Gallery', 'mankai-crm' );
	$back_url = function_exists( 'mankai_portal_get_gallery_back_url' )
		? mankai_portal_get_gallery_back_url( $gallery )
		: ( function_exists( 'mankai_portal_get_overview_url' ) ? mankai_portal_get_overview_url() : home_url( '/account/sessions/' ) );
	// features/galleries/image-proxy.php is always loaded (bootstrap), so the old fallbacks never ran.
	$cover_url = mankai_portal_gallery_cover_image_url( $gallery_id, $gallery, 'view', (bool) $public_token, (string) $public_token );
	$protect   = mankai_portal_gallery_protection_for_viewer( $gallery ); // The cover is a gallery photo too.
	mankai_portal_gallery_protect_enqueue( $protect );
	$is_public    = (bool) $public_token;
	$pw_theme_css = function_exists( 'mankai_portal_get_shell_style_attr' ) ? mankai_portal_get_shell_style_attr() : '';

	$html = mankai_portal_style_file_markup( 'mankai-portal-gallery-password', 'assets/css/portal-gallery-password.css' );

	$html .= '<div class="cp-gv-pw-page" style="' . esc_attr( $pw_theme_css ) . '">';
	$html .= '<div class="cp-gv-pw-card">';

	if ( $cover_url ) {
		$html .= '<div class="cp-gv-pw-hero"' . mankai_portal_gallery_protect_attr( $protect ) . '>';
		$html .= '<img src="' . esc_url( $cover_url ) . '" alt=""' . ( 'on' === $protect ? ' draggable="false"' : '' ) . ' />';
		$html .= '<div class="cp-gv-pw-hero-overlay"></div>';
		$html .= '<div class="cp-gv-pw-hero-text">';
		$html .= '<h2>' . esc_html( $title ) . '</h2>';
		$html .= '<p>' . esc_html__( 'Private gallery', 'mankai-crm' ) . '</p>';
		$html .= '</div>';
		$html .= '</div>';
	} else {
		$html .= '<div class="cp-gv-pw-hero cp-gv-pw-hero--empty">';
		$html .= '<div class="cp-gv-pw-hero-text">';
		$html .= '<h2>' . esc_html( $title ) . '</h2>';
		$html .= '</div>';
		$html .= '</div>';
	}

	$html       .= '<div class="cp-gv-pw-body">';
	$html       .= '<div class="cp-gv-pw-lock">';
	$html       .= '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#525252" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
	$html       .= '</div>';
	$html       .= '<h3>' . esc_html__( 'Password required', 'mankai-crm' ) . '</h3>';
	$html       .= '<p class="cp-gv-pw-hint">' . esc_html__( 'Enter the password you were given to view this gallery.', 'mankai-crm' ) . '</p>';
	$form_action = '';
	if ( $is_public && function_exists( 'mankai_portal_gallery_get_public_url' ) ) {
		$form_action = (string) mankai_portal_gallery_get_public_url( $gallery_id );
	}
	if ( '' === $form_action && function_exists( 'mankai_portal_get_view_gallery_url' ) ) {
		$form_action = mankai_portal_get_view_gallery_url( (int) $gallery_id );
	}
	$html .= '<form method="post" action="' . esc_url( $form_action ) . '">';
	ob_start();
	wp_nonce_field( 'mankai_gallery_pw_' . $gallery_id, 'cp_gal_pw_nonce', false );
	$html .= ob_get_clean();
	$html .= '<input type="hidden" name="cp_gallery_id" value="' . esc_attr( (string) $gallery_id ) . '" />';
	if ( $is_public ) {
		$html .= '<input type="hidden" name="cp_gallery_public_token" value="' . esc_attr( $public_token ) . '" />';
	}
	$html .= '<input type="password" name="cp_gallery_password" placeholder="' . esc_attr__( 'Enter password', 'mankai-crm' ) . '" required />';
	$html .= '<button type="submit" name="cp_gallery_pw_submit" value="1">' . esc_html__( 'View Gallery', 'mankai-crm' ) . '</button>';
	$html .= '</form>';
	if ( ! $is_public ) {
		$html .= mankai_portal_render_back_link(
			esc_html__( '← Back', 'mankai-crm' ),
			$back_url,
			array(
				'wrap'   => false,
				'return' => true,
			)
		);
	}
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';

	if ( $is_public ) {
		return $html;
	}
	return mankai_portal_wrap_portal( $html, $gallery_id, 'gallery_view' );
}
