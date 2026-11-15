<?php
/**
 * Fulfilling a paid Stripe Checkout Session, one function per kind of checkout.
 *
 * The handler, mankai_portal_stripe_handle_paid_checkout_session() (stripe.php), works out what a
 * paid session is for and hands it to the matching function here: a booking, a gift card, a
 * print order, photos beyond the package, a unified print cart, or anything else. The
 * webhook and the pending-row sweep both come through it, so a browser that never came
 * back still gets what it paid for.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fulfills a paid booking checkout: stashes the paid payload and creates the booking.
 *
 * @param array<string,mixed> $session Checkout Session object.
 * @param array<string,mixed> $meta    The session's metadata.
 * @param string              $cs_id   Checkout Session id.
 * @return true|WP_Error
 */
function mankai_portal_stripe_fulfill_booking_session( $session, array $meta, $cs_id ) {
	$token = sanitize_text_field( (string) ( $meta['booking_token'] ?? '' ) );
	if ( '' === $token || '' === $cs_id || ! function_exists( 'mankai_portal_stripe_stash_and_complete_booking' ) ) {
		return new WP_Error( 'skipped', 'Missing booking token' );
	}
	$result = mankai_portal_stripe_stash_and_complete_booking( $token, $cs_id, $session );
	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( in_array( $code, array( 'cp_stripe_booking_expired', 'cp_stripe_booking_unpaid', 'cp_stripe_booking_ids', 'cp_stripe_booking_currency', 'cp_bf_booking_refunded' ), true ) ) {
			mankai_log( 'Mankai CRM: Stripe webhook booking not completed. code=' . $code . ' cs=' . $cs_id );
			return $result;
		}
		return new WP_Error( 'retry', $result->get_error_message(), array( 'code' => $code ) );
	}
	return true;
}

/**
 * Fulfills a paid gift-card checkout: mints the card.
 *
 * @param array<string,mixed> $session Checkout Session object.
 * @param array<string,mixed> $meta    The session's metadata.
 * @param string              $cs_id   Checkout Session id.
 * @return true|WP_Error
 */
function mankai_portal_stripe_fulfill_gift_card_session( $session, array $meta, $cs_id ) {
	$token = sanitize_text_field( (string) ( $meta['gift_token'] ?? '' ) );
	if ( '' === $token || '' === $cs_id || ! function_exists( 'mankai_gc_stripe_fulfill_paid_session' ) ) {
		return new WP_Error( 'skipped', 'Missing gift-card token' );
	}
	$result = mankai_gc_stripe_fulfill_paid_session( $token, $cs_id, $session );
	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( in_array( $code, array( 'cp_gc_stripe_expired', 'cp_gc_stripe_unpaid', 'cp_gc_stripe_mismatch' ), true ) ) {
			mankai_log( 'Mankai CRM: Stripe webhook gift card not minted. code=' . $code . ' cs=' . $cs_id );
			return $result;
		}
		return new WP_Error( 'retry', $result->get_error_message(), array( 'code' => $code ) );
	}
	return true;
}

/**
 * Fulfills a paid print-order checkout by running the browser return as the client.
 *
 * @param array<string,mixed> $meta  The session's metadata.
 * @param string              $cs_id Checkout Session id.
 * @return true|WP_Error
 */
function mankai_portal_stripe_fulfill_print_order_session( array $meta, $cs_id ) {
	$user_id    = absint( $meta['user_id'] ?? 0 );
	$gallery_id = absint( $meta['gallery_id'] ?? 0 );
	if ( ! $user_id || ! $gallery_id || '' === $cs_id || ! function_exists( 'mankai_portal_maybe_capture_stripe_print_order_return' ) ) {
		return new WP_Error( 'skipped', 'Missing print-order metadata' );
	}
	mankai_portal_stripe_invoke_return_as_user(
		$user_id,
		array(
			'cp_stripe_print_capture' => '1',
			'cp_pp_gallery'           => $gallery_id,
			'cp_stripe_session'       => $cs_id,
		),
		'mankai_portal_maybe_capture_stripe_print_order_return'
	);
	return true;
}

/**
 * Fulfills a paid checkout for photos beyond the package by running the browser return as the client.
 *
 * @param array<string,mixed> $meta  The session's metadata.
 * @param string              $cs_id Checkout Session id.
 * @return true|WP_Error
 */
function mankai_portal_stripe_fulfill_selection_extras_session( array $meta, $cs_id ) {
	$user_id    = absint( $meta['user_id'] ?? 0 );
	$gallery_id = absint( $meta['gallery_id'] ?? 0 );
	if ( ! $user_id || ! $gallery_id || '' === $cs_id || ! function_exists( 'mankai_portal_maybe_capture_selection_extras_stripe_return' ) ) {
		return new WP_Error( 'skipped', 'Missing selection-extras metadata' );
	}
	mankai_portal_stripe_invoke_return_as_user(
		$user_id,
		array(
			'cp_sel_stripe_capture' => '1',
			'cp_sel_gallery'        => $gallery_id,
			'cp_stripe_session'     => $cs_id,
		),
		'mankai_portal_maybe_capture_selection_extras_stripe_return'
	);
	$extras_token = $gallery_id . '_' . $user_id;
	if ( function_exists( 'mankai_pi_stripe_done_id' ) && mankai_pi_stripe_done_id( 'sel_extras', $extras_token ) ) {
		return true;
	}
	if ( (int) get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true ) ) {
		if ( function_exists( 'mankai_pi_stripe_done_set' ) ) {
			mankai_pi_stripe_done_set( 'sel_extras', $extras_token, 1 );
		}
		return true;
	}
	return new WP_Error( 'retry', 'Selection extras not recorded' );
}

/**
 * Fulfills a paid unified print-cart checkout by running the browser return as the client.
 *
 * @param array<string,mixed> $meta  The session's metadata.
 * @param string              $cs_id Checkout Session id.
 * @return true|WP_Error
 */
function mankai_portal_stripe_fulfill_unified_print_session( array $meta, $cs_id ) {
	$user_id    = absint( $meta['user_id'] ?? 0 );
	$gallery_id = absint( $meta['gallery_id'] ?? 0 );
	if ( ! $user_id || ! $gallery_id || '' === $cs_id || ! function_exists( 'mankai_portal_maybe_capture_unified_stripe_return' ) ) {
		return new WP_Error( 'skipped', 'Missing unified-print metadata' );
	}
	mankai_portal_stripe_invoke_return_as_user(
		$user_id,
		array(
			'cp_uc_stripe_capture' => '1',
			'cp_uc_gallery'        => $gallery_id,
			'cp_stripe_session'    => $cs_id,
		),
		'mankai_portal_maybe_capture_unified_stripe_return'
	);
	// This session's order, not an earlier order from the same gallery.
	if ( function_exists( 'mankai_portal_ucart_payment_is_recorded' ) && mankai_portal_ucart_payment_is_recorded( 'stripe', $cs_id ) ) {
		return true;
	}
	return new WP_Error( 'retry', 'Unified print order not recorded' );
}

/**
 * Logs and counts a paid checkout session that no kind claims.
 *
 * @param string $cs_id Checkout Session id.
 * @return WP_Error Always the `skipped` error.
 */
function mankai_portal_stripe_skip_unknown_session( $cs_id ) {
	mankai_log(
		sprintf(
			'Mankai CRM: Stripe webhook checkout.session skipped (unknown kind). checkout_session_id=%s',
			$cs_id
		)
	);
	$skip_n = (int) get_option( '_mankai_stripe_wh_skipped_metadata', 0 );
	update_option( '_mankai_stripe_wh_skipped_metadata', $skip_n + 1, false );
	return new WP_Error( 'skipped', 'Unknown checkout kind' );
}
