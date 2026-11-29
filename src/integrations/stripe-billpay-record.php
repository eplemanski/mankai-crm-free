<?php
/**
 * The one Stripe bill-pay recorder.
 *
 * The browser return (mankai_portal_maybe_capture_stripe_return()) and the webhook
 * (mankai_portal_stripe_webhook_fulfill_bill_pay()) both write the payment row
 * here, so the two can never record the same checkout differently. Each caller
 * first verifies the Checkout Session (paid, bound to this invoice and client,
 * in the invoice's currency), holds the capture lock and checks that the
 * PaymentIntent is not on file yet; this file only writes the rows and
 * announces them. Autopay builds on it (docs/implementation/roadmap-2026-09/
 * money.md, section 4).
 *
 * Tips (money.md section 3): a checkout can carry a tip beside the balance
 * payment (metadata[tip], checked against what Stripe charged), or be a tip on
 * its own (kind `tip`). A tip becomes its own payment row
 * (features/payment-records/tips.php) and fires mankai_portal_tip_recorded, never
 * mankai_portal_payment_recorded. This is free code on purpose: a tip checkout
 * started while a tip add-on was active still records correctly after it is switched off.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The tip rules this recorder and its duplicate sweep rely on, whatever loaded first.
require_once dirname( __DIR__ ) . '/features/payment-records/tips.php';

/**
 * Write the rows for a paid bill-pay checkout and announce them.
 *
 * @param array<string,mixed> $checkout_or_pi The Checkout Session the money came from.
 * @param string              $source         'return' (the client's browser) or 'webhook'.
 * @param array<string,mixed> $ctx            Verified values: project_id, user_id, currency
 *                                            (upper-case ISO), amount (major units, all
 *                                            Stripe charged), pi_id, dedup_key (the
 *                                            session's fulfilment transient).
 * @return int|WP_Error The balance payment's post ID (the tip's for a tip-only checkout),
 *                      or code 'insert' when the row could not be saved.
 */
function mankai_portal_stripe_record_billpay( $checkout_or_pi, $source, array $ctx ) {
	$checkout   = is_array( $checkout_or_pi ) ? $checkout_or_pi : array();
	$project_id = absint( $ctx['project_id'] ?? 0 );
	$user_id    = absint( $ctx['user_id'] ?? 0 );
	$currency   = (string) ( $ctx['currency'] ?? '' );
	$pi_id      = (string) ( $ctx['pi_id'] ?? '' );
	$split      = mankai_portal_stripe_billpay_tip_split( $checkout, (float) ( $ctx['amount'] ?? 0 ), $currency );
	if ( 'tip' === mankai_portal_stripe_checkout_kind( $checkout ) ) {
		return mankai_portal_stripe_record_tip_only( $ctx, $split['tip'] );
	}
	$amount = $split['balance'];

	$type = function_exists( 'mankai_portal_calc_payment_type' )
		? mankai_portal_calc_payment_type( $project_id, $amount )
		: 'pay_in_full';

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => 'Payment - ' . get_the_title( $project_id ),
		),
		true
	);
	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		return new WP_Error( 'insert', 'Could not insert payment' );
	}

	$rounded = function_exists( 'mankai_portal_round_money' )
		? mankai_portal_round_money( $amount )
		: round( $amount, 2 );
	// The balance before this payment: read now, while the new row has no meta the ledger counts.
	$remaining_before = function_exists( 'mankai_portal_calc_remaining' ) ? mankai_portal_calc_remaining( $project_id ) : null;

	update_post_meta( $payment_post_id, 'mankai_project_id', $project_id );
	update_post_meta( $payment_post_id, 'mankai_client_user_id', $user_id );
	update_post_meta( $payment_post_id, 'mankai_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_payment_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_currency', $currency );
	update_post_meta( $payment_post_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_post_id, 'mankai_payment_method', 'stripe' );
	update_post_meta( $payment_post_id, 'mankai_payment_type', $type );
	update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'stripe' );
	update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 1 );
	if ( null !== $remaining_before ) {
		mankai_portal_stripe_billpay_flag_overpayment( $payment_post_id, $project_id, $rounded, (float) $remaining_before, $source );
	}
	if ( '' !== $pi_id ) {
		update_post_meta( $payment_post_id, 'mankai_gateway_transaction_id', $pi_id );
		mankai_portal_stripe_deduplicate_gateway_payments_for_pi( $pi_id );
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && get_post_type( $project_id ) === MANKAI_PORTAL_SESSION_CPT ) {
		update_post_meta( $payment_post_id, 'mankai_session_id', $project_id );
	}
	// Before any announcement, so the receipt can show the tip paid with this payment.
	$tip_id = mankai_portal_stripe_billpay_record_tip( $payment_post_id, $split, $ctx, $remaining_before, $source );

	set_transient( (string) ( $ctx['dedup_key'] ?? '' ), 1, mankai_portal_stripe_session_dedup_ttl( 'bill_pay' ) );
	// Listeners (receipt, paid-in-full, retainer tagging) must see this payment in the balance.
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $project_id );
	}

	do_action( 'mankai_portal_payment_recorded', $payment_post_id, $project_id, $user_id );
	if ( $tip_id ) {
		do_action( 'mankai_portal_tip_recorded', $tip_id, $project_id, $user_id );
	}
	return (int) $payment_post_id;
}

/**
 * How a paid bill-pay checkout splits between the balance and a tip.
 *
 * A tip paid with the balance rides on the checkout as metadata[tip_minor]
 * beside metadata[amount_minor] (the balance part; minor units, exact in every
 * currency; a checkout made before those were added has metadata[tip] and
 * metadata[amount] in major units), with a "Tip" line of its own. The split is
 * trusted only when the two add up to exactly what Stripe charged, in minor
 * units; otherwise everything goes to the balance (the overpayment flag catches
 * any excess) and the row is flagged for staff. A tip-only checkout is all tip.
 *
 * @param array<string,mixed> $checkout Checkout Session.
 * @param float               $amount   All Stripe charged, major units.
 * @param string              $currency ISO code.
 * @return array{balance:float,tip:float,flag:bool}
 */
function mankai_portal_stripe_billpay_tip_split( array $checkout, $amount, $currency ) {
	$amount = (float) $amount;
	if ( 'tip' === mankai_portal_stripe_checkout_kind( $checkout ) ) {
		return array(
			'balance' => 0.0,
			'tip'     => $amount,
			'flag'    => false,
		);
	}
	$meta = isset( $checkout['metadata'] ) && is_array( $checkout['metadata'] ) ? $checkout['metadata'] : array();
	$tip  = trim( (string) ( $meta['tip'] ?? '' ) );
	$none = array(
		'balance' => $amount,
		'tip'     => 0.0,
		'flag'    => false,
	);
	if ( ! isset( $meta['tip_minor'] ) && ( '' === $tip || ! is_numeric( $tip ) || (float) $tip <= 0 ) ) {
		return $none;
	}
	$total     = isset( $checkout['amount_total'] ) && is_numeric( $checkout['amount_total'] ) ? (int) $checkout['amount_total'] : -1;
	$tip_minor = mankai_portal_stripe_billpay_meta_minor( $meta, 'tip', $currency );
	$bal_minor = mankai_portal_stripe_billpay_meta_minor( $meta, 'amount', $currency );
	if ( $tip_minor < 1 || $bal_minor < 1 || $bal_minor + $tip_minor !== $total ) {
		$none['flag'] = true;
		return $none;
	}
	return array(
		'balance' => mankai_portal_stripe_minor_units_to_amount( $bal_minor, $currency ),
		'tip'     => mankai_portal_stripe_minor_units_to_amount( $tip_minor, $currency ),
		'flag'    => false,
	);
}

/**
 * One amount from a checkout's metadata, in minor units: <key>_minor when the
 * checkout carries it, else <key> read as major units. 0 when neither is a number.
 *
 * @param array<string,mixed> $meta     Checkout metadata.
 * @param string              $key      'tip' or 'amount'.
 * @param string              $currency ISO code.
 * @return int
 */
function mankai_portal_stripe_billpay_meta_minor( array $meta, $key, $currency ) {
	$minor = trim( (string) ( $meta[ $key . '_minor' ] ?? '' ) );
	if ( '' !== $minor ) {
		return ctype_digit( $minor ) ? (int) $minor : 0;
	}
	$major = trim( (string) ( $meta[ $key ] ?? '' ) );
	return is_numeric( $major ) ? mankai_portal_stripe_amount_to_minor_units( (float) $major, $currency ) : 0;
}

/**
 * Write the tip paid together with a balance payment, or flag the payment
 * when the checkout's tip did not add up. If the tip row can't be written,
 * the tip goes on the balance payment instead (flagged), so money Stripe
 * took is never missing from the books.
 *
 * @param int                 $payment_post_id  The balance payment.
 * @param array<string,mixed> $split            From mankai_portal_stripe_billpay_tip_split().
 * @param array<string,mixed> $ctx              The recorder's verified values.
 * @param float|null          $remaining_before Balance before the payment (null when unknown).
 * @param string              $source           'return' or 'webhook'.
 * @return int Tip payment post ID, 0 when there is none.
 */
function mankai_portal_stripe_billpay_record_tip( $payment_post_id, array $split, array $ctx, $remaining_before, $source ) {
	$tip_id = 0;
	$pi_id  = (string) ( $ctx['pi_id'] ?? '' );
	if ( (float) $split['tip'] > 0 && '' !== $pi_id && ( mankai_portal_find_tip_payment_ids_by_pi( $pi_id ) || ! get_post_status( $payment_post_id ) ) ) {
		// The webhook and the browser return raced, and this copy's payment was swept as the duplicate:
		// the copy that stays writes the tip and announces it.
		return 0;
	}
	if ( (float) $split['tip'] > 0 ) {
		$tip_id = mankai_portal_record_tip_payment(
			array(
				'project_id'        => absint( $ctx['project_id'] ?? 0 ),
				'user_id'           => absint( $ctx['user_id'] ?? 0 ),
				'amount'            => (float) $split['tip'],
				'currency'          => (string) ( $ctx['currency'] ?? '' ),
				'method'            => 'stripe',
				'pi_id'             => $pi_id,
				'parent_payment_id' => $payment_post_id,
			)
		);
		$tip_id = is_wp_error( $tip_id ) ? 0 : (int) $tip_id;
		if ( $tip_id && '' !== $pi_id && mankai_portal_stripe_deduplicate_tips_for_pi( $pi_id ) !== $tip_id ) {
			return 0; // A copy written at the same moment came first; it is the one on file.
		}
		if ( ! $tip_id ) {
			$all = (float) get_post_meta( $payment_post_id, 'mankai_amount', true ) + (float) $split['tip'];
			$all = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $all ) : round( $all, 2 );
			update_post_meta( $payment_post_id, 'mankai_amount', $all );
			update_post_meta( $payment_post_id, 'mankai_payment_amount', $all );
			if ( null !== $remaining_before ) {
				mankai_portal_stripe_billpay_flag_overpayment( $payment_post_id, absint( $ctx['project_id'] ?? 0 ), $all, (float) $remaining_before, $source );
			}
		}
	}
	if ( ! empty( $split['flag'] ) || ( (float) $split['tip'] > 0 && ! $tip_id ) ) {
		update_post_meta( $payment_post_id, 'mankai_tip_mismatch_flag', 1 );
		mankai_log( sprintf( 'Mankai CRM: Stripe bill-pay tip not recorded separately (the amounts did not add up or the tip row failed); all of it went to the balance. payment=%d', (int) $payment_post_id ) );
	}
	return $tip_id;
}

/**
 * Record a tip-only checkout: the tip row, once per PaymentIntent.
 *
 * @param array<string,mixed> $ctx The recorder's verified values.
 * @param float               $tip All Stripe charged, major units.
 * @return int|WP_Error Tip payment post ID.
 */
function mankai_portal_stripe_record_tip_only( array $ctx, $tip ) {
	$project_id = absint( $ctx['project_id'] ?? 0 );
	$user_id    = absint( $ctx['user_id'] ?? 0 );
	$pi_id      = (string) ( $ctx['pi_id'] ?? '' );
	$dedup_key  = (string) ( $ctx['dedup_key'] ?? '' );
	// The bill-pay "already on file" checks look for gateway_transaction_id, which a tip never has.
	$existing = '' !== $pi_id ? mankai_portal_find_tip_payment_ids_by_pi( $pi_id ) : array();
	if ( $existing ) {
		set_transient( $dedup_key, 1, mankai_portal_stripe_session_dedup_ttl( 'bill_pay' ) );
		return (int) $existing[0];
	}
	$tip_id = mankai_portal_record_tip_payment(
		array(
			'project_id' => $project_id,
			'user_id'    => $user_id,
			'amount'     => (float) $tip,
			'currency'   => (string) ( $ctx['currency'] ?? '' ),
			'method'     => 'stripe',
			'pi_id'      => $pi_id,
		)
	);
	if ( is_wp_error( $tip_id ) ) {
		return new WP_Error( 'insert', $tip_id->get_error_message() );
	}
	set_transient( $dedup_key, 1, mankai_portal_stripe_session_dedup_ttl( 'bill_pay' ) );
	$on_file = '' !== $pi_id ? mankai_portal_stripe_deduplicate_tips_for_pi( $pi_id ) : (int) $tip_id;
	if ( $on_file !== (int) $tip_id ) {
		return $on_file; // The webhook and the browser return wrote it at the same moment; the first is on file and announced.
	}
	do_action( 'mankai_portal_tip_recorded', $tip_id, $project_id, $user_id );
	return (int) $tip_id;
}

/**
 * Flag a bill-pay payment that pays more than the balance left before it.
 *
 * @param int    $payment_post_id  Payment post ID.
 * @param int    $project_id       Session or invoice ID.
 * @param float  $rounded          Amount recorded.
 * @param float  $remaining_before Balance before this payment.
 * @param string $source           'return' or 'webhook' (for the log line).
 * @return void
 */
function mankai_portal_stripe_billpay_flag_overpayment( $payment_post_id, $project_id, $rounded, $remaining_before, $source ) {
	if ( ! ( $remaining_before >= 0 && $rounded > $remaining_before + 0.01 ) ) {
		return;
	}
	$overage = function_exists( 'mankai_portal_round_money' )
		? mankai_portal_round_money( $rounded - $remaining_before )
		: round( $rounded - $remaining_before, 2 );
	update_post_meta( $payment_post_id, 'mankai_overpayment_flag', 1 );
	update_post_meta( $payment_post_id, 'mankai_overpayment_amount', $overage );
	mankai_log( sprintf( 'Mankai CRM: Stripe %s overpayment detected. entity=%d payment=%d amount=%.2f remaining_was=%.2f overage=%.2f', 'webhook' === $source ? 'webhook' : 'return', $project_id, $payment_post_id, $rounded, $remaining_before, $overage ) );
}

/**
 * After insert, if duplicate payment posts share the same gateway_transaction_id (pi_), keep the lowest post ID and delete the rest.
 *
 * A tip never carries gateway_transaction_id (its PaymentIntent is in
 * cp_gateway_pi), and one is never deleted here even if it did: it is its own
 * money, not a second copy of the balance payment. A tip written for a deleted
 * copy moves to the payment that stays (mankai_portal_stripe_deduplicate_tips_for_pi()).
 *
 * @param string $pi_id PaymentIntent id.
 */
function mankai_portal_stripe_deduplicate_gateway_payments_for_pi( $pi_id ) {
	$pi_id = sanitize_text_field( (string) $pi_id );
	if ( '' === $pi_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return;
	}

	$ids = mankai_portal_stripe_balance_payment_ids_for_pi( $pi_id );
	if ( count( $ids ) < 2 ) {
		return;
	}
	$keep = (int) $ids[0];

	foreach ( $ids as $pid ) {
		$pid = (int) $pid;
		if ( $pid && $pid !== $keep ) {
			wp_delete_post( $pid, true );
		}
	}
	mankai_portal_stripe_deduplicate_tips_for_pi( $pi_id );

	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		$proj = (int) get_post_meta( $keep, 'mankai_project_id', true );
		if ( $proj ) {
			mankai_portal_invalidate_ledger_cache( $proj );
		}
	}
}

/**
 * The balance payments carrying a PaymentIntent as their transaction ID
 * (normally one), lowest post ID first; tips left out.
 *
 * @param string $pi_id PaymentIntent id.
 * @return int[]
 */
function mankai_portal_stripe_balance_payment_ids_for_pi( $pi_id ) {
	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_gateway_transaction_id',
					'value'   => $pi_id,
					'compare' => '=',
					'type'    => 'CHAR',
				),
			),
		)
	);

	$ids = array_values(
		array_filter(
			array_map( 'absint', (array) $q->posts ),
			static function ( $pid ) {
				return ! mankai_portal_payment_is_tip( $pid );
			}
		)
	);
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

/**
 * One tip per PaymentIntent: when the webhook and the browser return both
 * wrote a checkout's tip, the first stays and the copy goes. A tip paid with a
 * balance hangs off the balance payment that stays.
 *
 * @param string $pi_id PaymentIntent id.
 * @return int The tip on file, 0 when there is none.
 */
function mankai_portal_stripe_deduplicate_tips_for_pi( $pi_id ) {
	$tips = mankai_portal_find_tip_payment_ids_by_pi( $pi_id );
	if ( ! $tips ) {
		return 0;
	}
	sort( $tips, SORT_NUMERIC );
	$keep = (int) array_shift( $tips );
	foreach ( $tips as $copy ) {
		wp_delete_post( (int) $copy, true );
	}
	$parent = absint( get_post_meta( $keep, 'mankai_tip_parent_payment_id', true ) );
	$stays  = $parent ? mankai_portal_stripe_balance_payment_ids_for_pi( $pi_id ) : array();
	if ( $stays && (int) $stays[0] !== $parent ) {
		update_post_meta( $keep, 'mankai_tip_parent_payment_id', (int) $stays[0] );
	}
	return $keep;
}
