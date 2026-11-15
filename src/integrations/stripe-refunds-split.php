<?php
/**
 * Stripe refunds on a PaymentIntent that paid more than one payment row.
 *
 * A client can pay a balance and add a tip in one checkout: one PaymentIntent,
 * two rows (the balance payment with the PaymentIntent as its
 * gateway_transaction_id, the tip with it as cp_gateway_pi; see
 * features/payment-records/tips.php). A refund made in the Stripe Dashboard
 * names only the PaymentIntent, so the webhook (stripe-refunds.php) spreads it:
 * the balance payment first, up to what is left to refund on it, then the tip.
 * A PaymentIntent that paid one row, which is every payment without a tip,
 * never comes here and is recorded exactly as before.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The tip lookups, whatever loaded first.
require_once dirname( __DIR__ ) . '/features/payment-records/tips.php';

/**
 * The payment rows one PaymentIntent paid: the bill payment first, then any tip
 * paid with it or on its own.
 *
 * @param string $pi PaymentIntent ID.
 * @return int[]
 */
function mankai_portal_stripe_refund_payment_ids( $pi ) {
	$ids  = array();
	$main = function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ? (int) mankai_portal_find_payment_id_by_gateway_transaction_id( $pi ) : 0;
	if ( $main ) {
		$ids[] = $main;
	}
	foreach ( mankai_portal_find_tip_payment_ids_by_pi( $pi ) as $tip_id ) {
		if ( ! in_array( (int) $tip_id, $ids, true ) ) {
			$ids[] = (int) $tip_id;
		}
	}
	return $ids;
}

/**
 * How much of a refund each row takes: in order, each up to what is left to
 * refund on it; anything past all of them stays on the first row, as a refund
 * on a single payment always did.
 *
 * @param array<int,int> $refundable Payment ID => refundable minor units, balance payment first.
 * @param int            $amount     The refund, minor units.
 * @return array<int,int> Payment ID => minor units (rows taking nothing are left out).
 */
function mankai_portal_stripe_refund_split( array $refundable, $amount ) {
	$left = absint( $amount );
	$out  = array();
	foreach ( $refundable as $pid => $cap ) {
		$take = min( $left, max( 0, (int) $cap ) );
		if ( $take > 0 ) {
			$out[ $pid ] = $take;
			$left       -= $take;
		}
	}
	if ( $left > 0 && $refundable ) {
		$first         = array_key_first( $refundable );
		$out[ $first ] = ( $out[ $first ] ?? 0 ) + $left;
	}
	return $out;
}

/**
 * Minor units of one Stripe refund already logged on a payment, or null when
 * that payment does not carry it.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $refund_id  Stripe refund ID (re_...).
 * @param string $currency   Refund currency.
 * @return int|null
 */
function mankai_portal_stripe_refunds_logged_cents( $payment_id, $refund_id, $currency ) {
	$found = null;
	foreach ( mankai_portal_stripe_refunds_get_log( $payment_id ) as $row ) {
		if ( is_array( $row ) && (string) ( $row['stripe_refund_id'] ?? '' ) === (string) $refund_id ) {
			$found = (int) $found + mankai_portal_stripe_amount_to_minor_units( (float) ( $row['amount'] ?? 0 ), $currency );
		}
	}
	return $found;
}

/**
 * Apply a refund event to a PaymentIntent that paid several rows.
 *
 * A failed or canceled refund is reversed on every row that carries it. A new
 * one made by staff names its row (metadata[cp_payment_id], stripe-refunds-staff.php)
 * and goes entirely on that row. Any other (a refund made in the Stripe
 * Dashboard) keeps what each row already has of it (an earlier delivery) and
 * spreads the rest with mankai_portal_stripe_refund_split().
 *
 * @param int[]               $payment_ids From mankai_portal_stripe_refund_payment_ids(), 2 or more.
 * @param string              $re_id       Stripe refund ID.
 * @param bool                $failed      Whether the refund failed or was canceled.
 * @param array<string,mixed> $ref         Stripe refund object.
 * @return true|WP_Error Same codes as mankai_portal_stripe_webhook_apply_refund_object().
 */
function mankai_portal_stripe_webhook_apply_refund_to_rows( array $payment_ids, $re_id, $failed, array $ref ) {
	if ( $failed ) {
		$found = false;
		foreach ( $payment_ids as $pid ) {
			if ( ! mankai_portal_stripe_refunds_log_has_refund_id( $pid, $re_id ) ) {
				continue;
			}
			$found    = true;
			$reversed = mankai_portal_stripe_refunds_reverse_local( $pid, $re_id );
			if ( is_wp_error( $reversed ) && 'busy' === $reversed->get_error_code() ) {
				return new WP_Error( 'retry', $reversed->get_error_message() );
			}
		}
		return $found ? true : new WP_Error( 'skipped', __( 'Refund was not on file.', 'mankai-crm' ) );
	}

	$status = sanitize_key( (string) ( $ref['status'] ?? '' ) );
	if ( $status && ! in_array( $status, array( 'succeeded', 'pending', 'requires_action' ), true ) ) {
		return new WP_Error( 'skipped', __( 'Refund status is not recordable.', 'mankai-crm' ) );
	}
	$amount_cents = isset( $ref['amount'] ) ? absint( $ref['amount'] ) : 0;
	$currency     = isset( $ref['currency'] ) ? strtolower( sanitize_text_field( (string) $ref['currency'] ) ) : '';
	if ( $amount_cents < 1 || '' === $currency ) {
		return new WP_Error( 'skipped', __( 'Refund is missing amount or currency.', 'mankai-crm' ) );
	}
	$named = is_array( $ref['metadata'] ?? null ) ? absint( $ref['metadata']['cp_payment_id'] ?? 0 ) : 0;
	if ( $named && in_array( $named, array_map( 'intval', $payment_ids ), true ) ) {
		return mankai_portal_stripe_webhook_book_named_refund( $payment_ids, $named, $re_id, $amount_cents, $currency );
	}

	$done = 0;
	$open = array();
	foreach ( $payment_ids as $pid ) {
		$logged = mankai_portal_stripe_refunds_logged_cents( $pid, $re_id, $currency );
		if ( null === $logged ) {
			$open[ $pid ] = mankai_portal_stripe_refunds_get_refundable_cents( $pid );
		} else {
			$done += $logged;
		}
	}
	if ( $amount_cents - $done < 1 || ! $open ) {
		foreach ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ? $payment_ids : array() as $pid ) {
			mankai_portal_sync_paid_amount_meta_for_payment( $pid );
		}
		return new WP_Error( 'duplicate', __( 'Refund already recorded.', 'mankai-crm' ) );
	}
	return mankai_portal_stripe_refund_record_spread( mankai_portal_stripe_refund_split( $open, $amount_cents - $done ), $re_id, $currency );
}

/**
 * Book one refund's parts on their rows, and tell the client once: the refund
 * email (mankai_portal_email_events_maybe_send_refund_issued(), hooked on
 * mankai_portal_refund_recorded) is held while the parts are booked, then sent once
 * with the whole refund. One per row would be one refund told twice, and the
 * email module's once-per-record rule let only the first part out.
 *
 * @param array<int,int> $parts    Payment ID => minor units.
 * @param string         $re_id    Stripe refund ID.
 * @param string         $currency Refund currency.
 * @return true|WP_Error Same codes as mankai_portal_stripe_webhook_apply_refund_object().
 */
function mankai_portal_stripe_refund_record_spread( array $parts, $re_id, $currency ) {
	$email = 'mankai_portal_email_events_maybe_send_refund_issued';
	$hold  = count( $parts ) > 1 && function_exists( 'has_action' ) ? has_action( 'mankai_portal_refund_recorded', $email ) : false;
	if ( false !== $hold ) {
		remove_action( 'mankai_portal_refund_recorded', $email, $hold );
	}
	$booked = array();
	$error  = null;
	try {
		foreach ( $parts as $pid => $cents ) {
			$recorded = mankai_portal_stripe_refunds_record_local( $pid, $cents, $re_id, 0, 'webhook:' . $re_id, $currency );
			if ( true === $recorded ) {
				$booked[ $pid ] = $cents;
			} elseif ( is_wp_error( $recorded ) && 'duplicate' !== $recorded->get_error_code() ) {
				$code  = $recorded->get_error_code();
				$error = new WP_Error( 'busy' === $code ? 'retry' : ( 'invalid' === $code ? 'skipped' : $code ), $recorded->get_error_message() );
				break;
			}
		}
	} finally {
		if ( false !== $hold ) {
			add_action( 'mankai_portal_refund_recorded', $email, $hold, 4 );
		}
	}
	if ( false !== $hold && $booked ) {
		$first = (int) array_key_first( $booked );
		call_user_func( $email, $first, absint( get_post_meta( $first, 'mankai_project_id', true ) ), mankai_portal_stripe_minor_units_to_amount( array_sum( $booked ), $currency ), 'stripe' );
	}
	return $error ? $error : true;
}

/**
 * Book a refund that names its row (a staff refund) on that row, all of it,
 * unless some row of the PaymentIntent already carries it.
 *
 * @param int[]  $payment_ids  The PaymentIntent's rows.
 * @param int    $named        The row the refund names.
 * @param string $re_id        Stripe refund ID.
 * @param int    $amount_cents Refund, minor units.
 * @param string $currency     Refund currency.
 * @return true|WP_Error Same codes as mankai_portal_stripe_webhook_apply_refund_object().
 */
function mankai_portal_stripe_webhook_book_named_refund( array $payment_ids, $named, $re_id, $amount_cents, $currency ) {
	foreach ( $payment_ids as $pid ) {
		if ( mankai_portal_stripe_refunds_log_has_refund_id( $pid, $re_id ) ) {
			return new WP_Error( 'duplicate', __( 'Refund already recorded.', 'mankai-crm' ) );
		}
	}
	$recorded = mankai_portal_stripe_refunds_record_local( $named, $amount_cents, $re_id, 0, 'webhook:' . $re_id, $currency );
	if ( is_wp_error( $recorded ) ) {
		$code = $recorded->get_error_code();
		return new WP_Error( 'busy' === $code ? 'retry' : ( 'invalid' === $code ? 'skipped' : $code ), $recorded->get_error_message() );
	}
	return true;
}
