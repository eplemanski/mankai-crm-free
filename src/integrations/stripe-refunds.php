<?php
/**
 * Admin-only Stripe refunds (no client / nopriv routes).
 *
 * Meta keys (payment post):
 * - MANKAI_PORTAL_STRIPE_REFUNDS_LOG_META: array of refund rows (amount, date, stripe_refund_id, user_id, idempotency_key).
 * - MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META: cumulative refunded amount in currency units (subtracted in ledger SQL).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Refunds on a PaymentIntent that paid a balance and a tip together; a staff refund's safety net.
require_once __DIR__ . '/stripe-refunds-split.php';
require_once __DIR__ . '/stripe-refunds-staff.php';
require_once __DIR__ . '/stripe-refunds-process.php';

/**
 * Sanitize an error for admin JSON (no paths / stack traces).
 *
 * @param string|WP_Error $err Error.
 * @return string
 */
function mankai_portal_stripe_refunds_safe_admin_message( $err ) {
	$msg = is_wp_error( $err ) ? $err->get_error_message() : (string) $err;
	$msg = wp_strip_all_tags( $msg );
	$msg = preg_replace( '#(?:/|[\\\\])[a-zA-Z]:?[\\\\/][^\s]+#', '', $msg );
	$msg = preg_replace( '#\s+#', ' ', $msg );
	$msg = trim( $msg );
	if ( '' === $msg ) {
		return __( 'Refund could not be processed.', 'mankai-crm' );
	}
	return $msg;
}

/**
 * Returns the meta keys for the Stripe refund log and refund total.
 *
 * @return array{log:string,total:string}
 */
function mankai_portal_stripe_refunds_meta_keys() {
	return array(
		'log'   => defined( 'MANKAI_PORTAL_STRIPE_REFUNDS_LOG_META' ) ? MANKAI_PORTAL_STRIPE_REFUNDS_LOG_META : 'mankai_stripe_refunds',
		'total' => defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total',
	);
}

/**
 * The currency this payment was actually charged in - the ONE place refund code
 * reads it, with no fallback.
 *
 * Multi-currency audit phase 2. Both refund sites in this file used to guess:
 * the refundable cap fell back to mankai_portal_get_default_currency() (the live site
 * setting, which can be changed long after the charge) and the local refund
 * record fell back to the literal 'usd'. For a payment whose `currency` meta is
 * genuinely missing - legacy or imported data - under a non-USD default those
 * two guesses disagree, so the cap the admin is allowed to refund and the amount
 * written to the ledger were computed at different decimal scales for the same
 * refund. Guessing is never safe here: the decimal scale decides how much money
 * moves. Callers must fail closed on '' instead.
 *
 * {@see mankai_portal_currency_backfill_post()} has already pinned a currency onto
 * every money-bearing legacy row, so '' means a real gap, not routine data.
 *
 * @param int $payment_id Payment post ID.
 * @return string Uppercase ISO code, or '' when the payment has no recorded currency.
 */
function mankai_portal_stripe_refunds_get_payment_currency( $payment_id ) {
	$meta_key = defined( 'MANKAI_PORTAL_CURRENCY_META_KEY' ) ? MANKAI_PORTAL_CURRENCY_META_KEY : 'mankai_currency';
	return strtoupper( sanitize_text_field( (string) get_post_meta( absint( $payment_id ), $meta_key, true ) ) );
}

/**
 * Original charge amount in minor units (Stripe/PayPal smallest currency unit).
 * Uses the same gross basis as mankai_portal_get_ledger_summary() / mankai_portal_payment_get_net_applied_amount (meta `amount` only).
 *
 * @param int $payment_id Payment post ID.
 * @return int
 */
function mankai_portal_stripe_refunds_get_charge_cents( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! function_exists( 'mankai_portal_payment_get_ledger_gross_amount' ) ) {
		return 0;
	}
	$base = mankai_portal_payment_get_ledger_gross_amount( $payment_id );
	if ( $base <= 0 ) {
		return 0;
	}
	$currency = mankai_portal_stripe_refunds_get_payment_currency( $payment_id );
	if ( '' === $currency ) {
		// Fail closed: with no recorded currency there is no known decimal scale,
		// so there is no honest refundable cap. Zero hides the refund form and
		// mankai_portal_stripe_refunds_process() turns the same gap into a specific
		// admin-facing error.
		return 0;
	}
	$decimals = function_exists( 'mankai_portal_get_currency_decimals' ) ? mankai_portal_get_currency_decimals( $currency ) : 2;
	$mult     = pow( 10, $decimals );
	return (int) max( 1, (int) round( (float) $base * $mult ) );
}

/**
 * Sum of recorded refunds in cents (from local meta).
 *
 * @param int $payment_id Payment post ID.
 * @return int
 */
function mankai_portal_stripe_refunds_get_recorded_refunded_cents( $payment_id ) {
	$keys = mankai_portal_stripe_refunds_meta_keys();
	$tot  = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_id, $keys['total'], true ) ) : 0.0;
	if ( $tot <= 0 ) {
		return 0;
	}
	$currency = mankai_portal_stripe_refunds_get_payment_currency( $payment_id );
	if ( '' === $currency ) {
		// Same fail-closed rule as the charge side, so the two halves of the cap
		// can never be scaled by two different currencies.
		return 0;
	}
	$decimals = function_exists( 'mankai_portal_get_currency_decimals' ) ? mankai_portal_get_currency_decimals( $currency ) : 2;
	$mult     = pow( 10, $decimals );
	return (int) max( 0, (int) round( (float) $tot * $mult ) );
}

/**
 * Remaining refundable balance in cents (Stripe charge minus local refund total).
 *
 * @param int $payment_id Payment post ID.
 * @return int
 */
function mankai_portal_stripe_refunds_get_refundable_cents( $payment_id ) {
	$charge   = mankai_portal_stripe_refunds_get_charge_cents( $payment_id );
	$refunded = mankai_portal_stripe_refunds_get_recorded_refunded_cents( $payment_id );
	return max( 0, $charge - $refunded );
}

/**
 * Whether this payment can be refunded via Stripe (admin).
 *
 * @param int $payment_id Payment post ID.
 * @return bool
 */
function mankai_portal_stripe_refunds_payment_eligible( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return false;
	}
	if ( MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $payment_id ) ) {
		return false;
	}
	if ( 'completed' !== sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) ) ) {
		return false;
	}
	$method = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) );
	if ( 'stripe' !== $method ) {
		return false;
	}
	$gw = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_gateway_provider', true ) );
	if ( $gw && 'stripe' !== $gw ) {
		return false;
	}
	// A bill payment's transaction ID, or a tip's cp_gateway_pi (features/payment-records/tips.php).
	if ( '' === mankai_portal_payment_stripe_pi( $payment_id ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_stripe_is_configured' ) || ! mankai_portal_stripe_is_configured() ) {
		return false;
	}
	return mankai_portal_stripe_refunds_get_refundable_cents( $payment_id ) > 0;
}

/**
 * Returns the stored Stripe refund rows for a payment.
 *
 * @param int $payment_id Payment post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_stripe_refunds_get_log( $payment_id ) {
	$keys = mankai_portal_stripe_refunds_meta_keys();
	$raw  = get_post_meta( $payment_id, $keys['log'], true );
	if ( empty( $raw ) || ! is_array( $raw ) ) {
		return array();
	}
	return $raw;
}

/**
 * Whether a Stripe refund id is already stored (idempotent retry handling).
 *
 * @param int    $payment_id Payment post ID.
 * @param string $refund_id  Stripe refund id (re_…).
 * @return bool
 */
function mankai_portal_stripe_refunds_log_has_refund_id( $payment_id, $refund_id ) {
	$refund_id = sanitize_text_field( (string) $refund_id );
	if ( '' === $refund_id ) {
		return false;
	}
	foreach ( mankai_portal_stripe_refunds_get_log( $payment_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['stripe_refund_id'] ) && (string) $row['stripe_refund_id'] === $refund_id ) {
			return true;
		}
	}
	return false;
}

/**
 * Persist a Stripe refund to local meta (admin flow or Stripe Dashboard via webhook).
 * Idempotent by Stripe refund id - duplicate events do not double-count.
 *
 * @param int    $payment_id       Payment post ID.
 * @param int    $amount_cents     Refund amount in minor units (cents for USD, whole units for JPY).
 * @param string $stripe_refund_id Stripe refund id (re_…).
 * @param int    $actor_user_id    WordPress user id (0 for webhook).
 * @param string $idempotency_key  Stored on the log row (e.g. admin key or webhook:re_…).
 * @param string $refund_currency  Currency code for minor-unit conversion. Empty is invalid.
 * @return true|WP_Error True if a new row was recorded. Codes: duplicate, busy, invalid.
 */
function mankai_portal_stripe_refunds_record_local( $payment_id, $amount_cents, $stripe_refund_id, $actor_user_id = 0, $idempotency_key = '', $refund_currency = '' ) {
	$payment_id       = absint( $payment_id );
	$amount_cents     = absint( $amount_cents );
	$stripe_refund_id = sanitize_text_field( (string) $stripe_refund_id );
	$idempotency_key  = sanitize_text_field( (string) $idempotency_key );
	$refund_currency  = strtolower( sanitize_text_field( (string) $refund_currency ) );

	if ( ! $payment_id || $amount_cents < 1 || '' === $stripe_refund_id || '' === $refund_currency ) {
		return new WP_Error( 'invalid', __( 'Refund could not be recorded.', 'mankai-crm' ) );
	}
	// Audit A7-23, same shape as the PayPal path: the duplicate check, the log
	// append and the running total were an unlocked read-modify-write, so
	// concurrent webhook redelivery plus a staff-initiated refund on the same
	// payment could double-count. ledger.php subtracts the refund-total meta,
	// so a duplicate directly over-credits the client.
	$refund_lock      = 'stripe_refund:' . (int) $payment_id;
	$refund_lock_held = function_exists( 'mankai_portal_lock_acquire' )
		&& mankai_portal_lock_acquire( $refund_lock, 30 );
	if ( ! $refund_lock_held ) {
		// Caller must retry (Stripe webhook returns 500). Never 200-on-busy:
		// that dropped dashboard refunds permanently.
		return new WP_Error( 'busy', __( 'Another refund is being recorded for this payment.', 'mankai-crm' ) );
	}

	if ( mankai_portal_stripe_refunds_log_has_refund_id( $payment_id, $stripe_refund_id ) ) {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $refund_lock );
		}
		return new WP_Error( 'duplicate', __( 'Refund already recorded.', 'mankai-crm' ) );
	}

	$keys = mankai_portal_stripe_refunds_meta_keys();
	$log  = mankai_portal_stripe_refunds_get_log( $payment_id );

	$amount_float = function_exists( 'mankai_portal_stripe_minor_units_to_amount' )
		? mankai_portal_stripe_minor_units_to_amount( $amount_cents, $refund_currency )
		: ( function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount_cents / 100 ) : round( $amount_cents / 100, 2 ) );
	if ( function_exists( 'mankai_portal_round_money_for_currency' ) ) {
		$amount_float = mankai_portal_round_money_for_currency( $amount_float, $refund_currency );
	}

	$log[] = array(
		'amount'           => $amount_float,
		'date'             => current_time( 'mysql' ),
		'stripe_refund_id' => $stripe_refund_id,
		'user_id'          => absint( $actor_user_id ),
		'idempotency_key'  => $idempotency_key,
	);

	update_post_meta( $payment_id, $keys['log'], $log );

	$prev_total = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_id, $keys['total'], true ) ) : 0.0;
	$new_total  = function_exists( 'mankai_portal_round_money_for_currency' )
		? mankai_portal_round_money_for_currency( $prev_total + $amount_float, $refund_currency )
		: ( function_exists( 'mankai_portal_round_money' )
			? mankai_portal_round_money( $prev_total + $amount_float )
			: round( $prev_total + $amount_float, 2 ) );
	update_post_meta( $payment_id, $keys['total'], $new_total );

	// Critical section ends: log and total are consistent with each other.
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( $refund_lock );
	}

	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	if ( $entity_id && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}

	if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
		mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
	}

	do_action( 'mankai_portal_refund_recorded', $payment_id, $entity_id, $amount_float, 'stripe' );

	return true;
}

/**
 * Remove a previously recorded Stripe refund (failed / canceled after pending).
 *
 * @param int    $payment_id       Payment post ID.
 * @param string $stripe_refund_id Stripe refund id (re_…).
 * @return true|WP_Error
 */
function mankai_portal_stripe_refunds_reverse_local( $payment_id, $stripe_refund_id ) {
	$payment_id       = absint( $payment_id );
	$stripe_refund_id = sanitize_text_field( (string) $stripe_refund_id );
	if ( ! $payment_id || '' === $stripe_refund_id ) {
		return new WP_Error( 'invalid', __( 'Refund could not be reversed.', 'mankai-crm' ) );
	}

	$refund_lock      = 'stripe_refund:' . (int) $payment_id;
	$refund_lock_held = function_exists( 'mankai_portal_lock_acquire' )
		&& mankai_portal_lock_acquire( $refund_lock, 30 );
	if ( ! $refund_lock_held ) {
		return new WP_Error( 'busy', __( 'Another refund is being recorded for this payment.', 'mankai-crm' ) );
	}

	$keys           = mankai_portal_stripe_refunds_meta_keys();
	$log            = mankai_portal_stripe_refunds_get_log( $payment_id );
	$kept           = array();
	$removed_amount = 0.0;
	foreach ( $log as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['stripe_refund_id'] ) && (string) $row['stripe_refund_id'] === $stripe_refund_id ) {
			$removed_amount = function_exists( 'mankai_portal_to_float' )
				? mankai_portal_to_float( $row['amount'] ?? 0 )
				: (float) ( $row['amount'] ?? 0 );
			continue;
		}
		$kept[] = $row;
	}

	if ( $removed_amount <= 0 && count( $kept ) === count( $log ) ) {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $refund_lock );
		}
		return new WP_Error( 'skipped', __( 'Refund was not on file.', 'mankai-crm' ) );
	}

	$currency = mankai_portal_stripe_refunds_get_payment_currency( $payment_id );
	update_post_meta( $payment_id, $keys['log'], $kept );

	$prev_total = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_id, $keys['total'], true ) ) : 0.0;
	$new_total  = max( 0.0, $prev_total - $removed_amount );
	$new_total  = ( '' !== $currency && function_exists( 'mankai_portal_round_money_for_currency' ) )
		? mankai_portal_round_money_for_currency( $new_total, $currency )
		: ( function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $new_total ) : round( $new_total, 2 ) );
	update_post_meta( $payment_id, $keys['total'], $new_total );

	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( $refund_lock );
	}

	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	if ( $entity_id && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}
	if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
		mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
	}
	if ( function_exists( 'mankai_portal_sync_payment_status_after_refund' ) ) {
		mankai_portal_sync_payment_status_after_refund( $payment_id, $entity_id, 0.0, 'stripe' );
	}

	return true;
}

/**
 * Remaining refundable minor units from an expanded PaymentIntent payload.
 *
 * @param array<string,mixed> $pi Stripe PaymentIntent object.
 * @return int|WP_Error
 */
function mankai_portal_stripe_refunds_remaining_cents_from_intent( $pi ) {
	if ( ! is_array( $pi ) ) {
		return new WP_Error( 'cp_refund_live', __( 'Could not read the remaining refundable amount from Stripe.', 'mankai-crm' ) );
	}
	$charge = $pi['latest_charge'] ?? null;
	if ( is_array( $charge ) ) {
		$amount   = isset( $charge['amount'] ) ? absint( $charge['amount'] ) : 0;
		$refunded = isset( $charge['amount_refunded'] ) ? absint( $charge['amount_refunded'] ) : 0;
		return max( 0, $amount - $refunded );
	}
	return new WP_Error( 'cp_refund_live', __( 'Could not read the remaining refundable amount from Stripe.', 'mankai-crm' ) );
}

/**
 * Live Stripe remaining refundable balance (source of truth), not local meta.
 *
 * @param int $payment_id Payment post ID.
 * @return int|WP_Error Minor units remaining.
 */
function mankai_portal_stripe_refunds_get_live_refundable_cents( $payment_id ) {
	$payment_id = absint( $payment_id );
	$pi_id      = mankai_portal_payment_stripe_pi( $payment_id );
	if ( '' === $pi_id ) {
		return new WP_Error( 'cp_refund_pi', __( 'Missing or invalid Stripe payment intent on this payment.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_portal_stripe_api_request' ) ) {
		return new WP_Error( 'cp_refund_stripe', __( 'Stripe integration is not available.', 'mankai-crm' ) );
	}
	$result = mankai_portal_stripe_api_request(
		'payment_intents/' . rawurlencode( $pi_id ) . '?expand[]=latest_charge',
		array(),
		'GET'
	);
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return mankai_portal_stripe_refunds_remaining_cents_from_intent( $result );
}

/**
 * Apply a Stripe refund object from webhook (created / updated / failed).
 *
 * @param array<string,mixed> $event Stripe event.
 * @return true|WP_Error True when recorded or reversed. Codes: duplicate, skipped (HTTP 200), retry/busy (HTTP 500).
 */
function mankai_portal_stripe_webhook_apply_refund_object( $event ) {
	if ( ! is_array( $event ) ) {
		return new WP_Error( 'skipped', __( 'Invalid refund event.', 'mankai-crm' ) );
	}
	$type = (string) ( $event['type'] ?? '' );
	$ref  = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();

	$re_id = isset( $ref['id'] ) ? sanitize_text_field( (string) $ref['id'] ) : '';
	if ( '' === $re_id ) {
		return new WP_Error( 'skipped', __( 'Missing refund id.', 'mankai-crm' ) );
	}

	$pi = '';
	if ( function_exists( 'mankai_portal_stripe_normalize_payment_intent_id' ) ) {
		$pi = mankai_portal_stripe_normalize_payment_intent_id( $ref['payment_intent'] ?? '' );
	} elseif ( isset( $ref['payment_intent'] ) && is_string( $ref['payment_intent'] ) ) {
		$pi = sanitize_text_field( $ref['payment_intent'] );
	}
	$status = sanitize_key( (string) ( $ref['status'] ?? '' ) );
	$failed = in_array( $type, array( 'refund.failed' ), true )
		|| in_array( $status, array( 'failed', 'canceled', 'cancelled' ), true );

	if ( ! function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		return new WP_Error( 'retry', __( 'Payments module not available.', 'mankai-crm' ) );
	}
	if ( '' === $pi || 0 !== strpos( $pi, 'pi_' ) ) {
		return new WP_Error( 'skipped', __( 'Refund has no PaymentIntent.', 'mankai-crm' ) );
	}

	$payment_ids = mankai_portal_stripe_refund_payment_ids( $pi );
	$payment_id  = $payment_ids ? (int) $payment_ids[0] : 0;
	if ( ! $payment_id && function_exists( 'mankai_gc_stripe_refund_purchase' ) && mankai_gc_find_purchase_by_txn_id( $pi ) ) {
		return mankai_gc_stripe_refund_purchase( $pi, $re_id, $failed, $ref ); // A gift-card purchase has a card, not a payment record.
	}
	if ( ! $payment_id ) {
		// Charge may have been captured milliseconds before this event.
		return new WP_Error( 'retry', __( 'No matching payment found for this refund.', 'mankai-crm' ) );
	}
	if ( count( $payment_ids ) > 1 ) {
		// A balance payment and the tip paid with it share this PaymentIntent.
		return mankai_portal_stripe_webhook_apply_refund_to_rows( $payment_ids, $re_id, $failed, $ref );
	}

	if ( $failed ) {
		$reversed = mankai_portal_stripe_refunds_reverse_local( $payment_id, $re_id );
		if ( is_wp_error( $reversed ) ) {
			$code = $reversed->get_error_code();
			if ( 'skipped' === $code || 'duplicate' === $code ) {
				return $reversed;
			}
			if ( 'busy' === $code ) {
				return new WP_Error( 'retry', $reversed->get_error_message() );
			}
			return $reversed;
		}
		if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
			mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
		}
		return true;
	}

	if ( $status && ! in_array( $status, array( 'succeeded', 'pending', 'requires_action' ), true ) ) {
		return new WP_Error( 'skipped', __( 'Refund status is not recordable.', 'mankai-crm' ) );
	}

	$amount_cents    = isset( $ref['amount'] ) ? absint( $ref['amount'] ) : 0;
	$refund_currency = isset( $ref['currency'] ) ? strtolower( sanitize_text_field( (string) $ref['currency'] ) ) : '';
	if ( $amount_cents < 1 || '' === $refund_currency ) {
		return new WP_Error( 'skipped', __( 'Refund is missing amount or currency.', 'mankai-crm' ) );
	}

	$recorded = mankai_portal_stripe_refunds_record_local( $payment_id, $amount_cents, $re_id, 0, 'webhook:' . $re_id, $refund_currency );
	if ( true === $recorded ) {
		return true;
	}
	if ( is_wp_error( $recorded ) ) {
		$code = $recorded->get_error_code();
		if ( 'duplicate' === $code ) {
			if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
				mankai_portal_sync_paid_amount_meta_for_payment( $payment_id );
			}
			return $recorded;
		}
		if ( 'busy' === $code ) {
			return new WP_Error( 'retry', $recorded->get_error_message() );
		}
		if ( 'invalid' === $code ) {
			return new WP_Error( 'skipped', $recorded->get_error_message() );
		}
		return $recorded;
	}

	return new WP_Error( 'retry', __( 'Could not save the refund on this payment.', 'mankai-crm' ) );
}

/**
 * Process a Stripe refund (admin). Uses integer cents for the API body.
 *
 * @param int    $payment_id      Payment post ID.
 * @param int    $amount_cents    Amount to refund in cents.
 * @param string $idempotency_key Unique key for this operation (stored per refund row).
 * @param int    $actor_user_id   WordPress user performing the action.
 * @return array<string,mixed>|WP_Error Success data or error.
 */
function mankai_portal_stripe_refunds_process( $payment_id, $amount_cents, $idempotency_key, $actor_user_id ) {
	$payment_id      = absint( $payment_id );
	$amount_cents    = absint( $amount_cents );
	$actor_user_id   = absint( $actor_user_id );
	$idempotency_key = sanitize_text_field( (string) $idempotency_key );

	// instanceof, not is_wp_error(): this code returned its errors without that call, and is_wp_error() fires a core action.
	$pay_currency = mankai_portal_stripe_refunds_precheck( $payment_id, $amount_cents, $idempotency_key, $actor_user_id );
	if ( $pay_currency instanceof WP_Error ) {
		return $pay_currency;
	}

	$lock_key = 'mankai_stripe_refund_lock_' . $payment_id;
	if ( get_transient( $lock_key ) ) {
		return new WP_Error( 'cp_refund_locked', __( 'Another refund is in progress for this payment. Wait a moment and try again.', 'mankai-crm' ) );
	}
	set_transient( $lock_key, 1, 60 );

	$pi_id = mankai_portal_payment_stripe_pi( $payment_id );
	if ( '' === $pi_id ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_refund_pi', __( 'Missing or invalid Stripe payment intent on this payment.', 'mankai-crm' ) );
	}
	// Refunds Stripe made for this row that aren't on file yet go on file first; a retry of one returns it (stripe-refunds-staff.php).
	$earlier = mankai_portal_stripe_refunds_check_before_create( $payment_id, $pi_id, $amount_cents, $actor_user_id, strtolower( $pay_currency ) );
	if ( null !== $earlier ) {
		delete_transient( $lock_key );
		return $earlier;
	}

	$refundable = mankai_portal_stripe_refunds_get_refundable_cents( $payment_id );
	$live       = mankai_portal_stripe_refunds_get_live_refundable_cents( $payment_id );
	if ( is_wp_error( $live ) ) {
		delete_transient( $lock_key );
		return $live;
	}
	$refundable = min( $refundable, (int) $live );
	if ( $amount_cents > $refundable ) {
		delete_transient( $lock_key );
		return new WP_Error( 'cp_refund_exceeds', __( 'Refund amount exceeds the remaining refundable balance.', 'mankai-crm' ) );
	}

	$refund_id = mankai_portal_stripe_refunds_create_remote( $payment_id, $pi_id, $amount_cents, $idempotency_key );
	if ( is_wp_error( $refund_id ) ) {
		delete_transient( $lock_key );
		return $refund_id;
	}

	return mankai_portal_stripe_refunds_finish( $payment_id, $pi_id, $refund_id, $amount_cents, $idempotency_key, $actor_user_id, $pay_currency, $lock_key );
}

/**
 * Generate a fresh idempotency key for a refund attempt (stored in payment detail HTML).
 *
 * @return string
 */
function mankai_portal_stripe_refunds_generate_idempotency_key() {
	if ( function_exists( 'wp_generate_uuid4' ) ) {
		return 'cp_refund_' . wp_generate_uuid4();
	}
	return 'cp_refund_' . substr( bin2hex( random_bytes( 16 ) ), 0, 32 );
}

add_action( 'wp_ajax_mankai_portal_stripe_admin_refund', 'mankai_portal_stripe_ajax_admin_refund' );
/**
 * Processes an admin AJAX Stripe refund and sends the result as JSON.
 *
 * @return void
 */
function mankai_portal_stripe_ajax_admin_refund() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error(
			array( 'message' => __( 'You do not have permission to issue refunds.', 'mankai-crm' ) ),
			403
		);
	}

	check_ajax_referer( 'mankai_portal_stripe_admin_refund', 'nonce' );

	$payment_id      = isset( $_POST['payment_id'] ) ? absint( $_POST['payment_id'] ) : 0;
	$amount_cents    = isset( $_POST['amount_cents'] ) ? absint( $_POST['amount_cents'] ) : 0;
	$idempotency_key = isset( $_POST['idempotency_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['idempotency_key'] ) ) : '';

	$actor = get_current_user_id();
	$out   = mankai_portal_stripe_refunds_process( $payment_id, $amount_cents, $idempotency_key, $actor );

	if ( is_wp_error( $out ) ) {
		wp_send_json_error(
			array( 'message' => mankai_portal_stripe_refunds_safe_admin_message( $out ) ),
			400
		);
	}

	wp_send_json_success(
		array(
			'message'          => __( 'Refund applied.', 'mankai-crm' ),
			'stripe_refund_id' => isset( $out['stripe_refund_id'] ) ? (string) $out['stripe_refund_id'] : '',
			'amount_cents'     => isset( $out['amount_cents'] ) ? (int) $out['amount_cents'] : 0,
		)
	);
}

add_action( 'rest_api_init', 'mankai_portal_stripe_refunds_register_rest_route' );
/**
 * Registers the REST route for issuing a Stripe refund.
 *
 * @return void
 */
function mankai_portal_stripe_refunds_register_rest_route() {
	register_rest_route(
		'mankai-crm/v1',
		'/stripe-refund',
		array(
			'methods'             => 'POST',
			'permission_callback' => function () {
				return mankai_portal_user_can_manage_finance();
			},
			'callback'            => 'mankai_portal_stripe_refunds_rest_callback',
			'args'                => array(
				'payment_id'      => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'amount_cents'    => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'idempotency_key' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Issues a Stripe refund for the REST request.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_portal_stripe_refunds_rest_callback( WP_REST_Request $request ) {
	$nonce = $request->get_header( 'X-WP-Nonce' );
	if ( ! $nonce || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'wp_rest' ) ) {
		return new WP_Error(
			'cp_refund_rest_nonce',
			__( 'Invalid or missing nonce.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}

	$payment_id      = absint( $request->get_param( 'payment_id' ) );
	$amount_cents    = absint( $request->get_param( 'amount_cents' ) );
	$idempotency_key = sanitize_text_field( (string) $request->get_param( 'idempotency_key' ) );
	$actor           = get_current_user_id();

	$out = mankai_portal_stripe_refunds_process( $payment_id, $amount_cents, $idempotency_key, $actor );

	if ( is_wp_error( $out ) ) {
		return new WP_Error(
			$out->get_error_code(),
			mankai_portal_stripe_refunds_safe_admin_message( $out ),
			array( 'status' => 400 )
		);
	}

	return rest_ensure_response(
		array(
			'success'          => true,
			'stripe_refund_id' => isset( $out['stripe_refund_id'] ) ? (string) $out['stripe_refund_id'] : '',
			'amount_cents'     => isset( $out['amount_cents'] ) ? (int) $out['amount_cents'] : 0,
		)
	);
}
