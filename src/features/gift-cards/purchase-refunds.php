<?php
/**
 * Refunds and chargebacks of gift-card purchases.
 *
 * Buying a gift card makes a card, not a payment record, so the refund
 * webhooks (which look for a payment record) used to find nothing and leave a
 * refunded card fully spendable. They now come here when the refunded charge
 * bought a card: the refunded amount is taken off the card's balance, a full
 * refund turns the card off, and money the client already spent is reported
 * to the studio, since it can no longer be taken back from the card.
 *
 * Stripe disputes on a purchase freeze the card while the dispute is open; a
 * lost dispute takes the money back like a refund, a won one unfreezes it.
 *
 * Each card records what was taken back per refund id (`clawbacks`), so a
 * webhook delivered twice changes nothing, and a refund that later fails puts
 * back exactly what it took.
 *
 * Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run a change to one card under the gift-card store lock.
 *
 * @param string   $txn_id Purchase transaction id the card was bought with.
 * @param callable $change Gets the card by reference; returns true|WP_Error.
 * @return true|WP_Error 'skipped' when no card was bought with this id, 'busy' when the store is locked.
 */
function mankai_gc_purchase_card_change( string $txn_id, callable $change ) {
	$txn_id = trim( $txn_id );
	if ( '' === $txn_id ) {
		return new WP_Error( 'skipped', 'No purchase transaction id.' );
	}
	if ( ! mankai_gc_store_lock_acquire() ) {
		return new WP_Error( 'busy', 'Gift card store is busy.' );
	}

	$result = new WP_Error( 'skipped', 'No gift card was bought with this payment.' );
	$all    = mankai_gc_get_all();
	foreach ( $all as &$card ) {
		if ( (string) ( $card['txn_id'] ?? '' ) === $txn_id ) {
			$result = $change( $card );
			if ( true === $result ) {
				mankai_gc_save_all( $all );
			}
			break;
		}
	}
	unset( $card );

	mankai_portal_lock_release( MANKAI_GC_STORE_LOCK );
	return $result;
}

/**
 * Take a refunded or charged-back amount back off the card the payment bought.
 *
 * @param string $txn_id    Purchase transaction id (Stripe PaymentIntent, PayPal capture).
 * @param float  $amount    Amount refunded, in the card's currency.
 * @param string $refund_id Refund or dispute id, the de-duplication key.
 * @param string $currency  Refund currency; a different currency than the card's is not applied.
 * @return true|WP_Error 'skipped' (no card / wrong currency), 'duplicate', 'busy'.
 */
function mankai_gc_claw_back_purchase( string $txn_id, float $amount, string $refund_id, string $currency = '' ) {
	$amount    = round( max( 0.0, $amount ), 2 );
	$refund_id = trim( $refund_id );
	if ( $amount <= 0 || '' === $refund_id ) {
		return new WP_Error( 'skipped', 'Refund has no amount or id.' );
	}

	$shortfall = 0.0;
	$card_code = '';
	$result    = mankai_gc_purchase_card_change(
		$txn_id,
		static function ( array &$card ) use ( $amount, $refund_id, $currency, &$shortfall, &$card_code ) {
			if ( isset( $card['clawbacks'][ $refund_id ] ) ) {
				return new WP_Error( 'duplicate', 'Refund already taken off this gift card.' );
			}
			$card_currency = strtoupper( (string) ( $card['currency'] ?? '' ) );
			if ( '' !== $currency && '' !== $card_currency && strtoupper( $currency ) !== $card_currency ) {
				return new WP_Error( 'skipped', 'Refund currency does not match the gift card.' );
			}
			$balance   = (float) ( $card['balance'] ?? 0 );
			$taken     = round( min( $amount, $balance ), 2 );
			$shortfall = round( $amount - $taken, 2 );
			$card_code = (string) ( $card['code'] ?? '' );

			$card['balance']                 = round( $balance - $taken, 2 );
			$card['clawbacks'][ $refund_id ] = array(
				'amount'    => $amount,
				'taken'     => $taken,
				'shortfall' => $shortfall,
				'active'    => ! empty( $card['active'] ),
			);
			$refunded_total                  = array_sum( array_column( $card['clawbacks'], 'amount' ) );
			if ( $card['balance'] <= 0 || $refunded_total >= (float) ( $card['original_value'] ?? 0 ) - 0.005 ) {
				$card['active'] = false;
			}
			$card['history'][] = array(
				'date'        => current_time( 'mysql' ),
				'amount'      => $taken,
				'balance'     => $card['balance'],
				'description' => 'Purchase refunded (' . $refund_id . ')',
				'user_id'     => 0,
			);
			return true;
		}
	);

	if ( true === $result && $shortfall > 0 ) {
		mankai_gc_alert_refund_shortfall( $txn_id, $refund_id, $shortfall, $card_code );
	}
	return $result;
}

/**
 * Put back what a refund took off a card, when that refund failed or was cancelled.
 *
 * @param string $txn_id    Purchase transaction id.
 * @param string $refund_id Refund id.
 * @return true|WP_Error 'skipped' when nothing was taken for this refund.
 */
function mankai_gc_restore_purchase_clawback( string $txn_id, string $refund_id ) {
	return mankai_gc_purchase_card_change(
		$txn_id,
		static function ( array &$card ) use ( $refund_id ) {
			$row = $card['clawbacks'][ $refund_id ] ?? null;
			if ( ! is_array( $row ) ) {
				return new WP_Error( 'skipped', 'Nothing was taken for this refund.' );
			}
			unset( $card['clawbacks'][ $refund_id ] );
			$card['balance']   = round( (float) ( $card['balance'] ?? 0 ) + (float) $row['taken'], 2 );
			$card['active']    = ! empty( $row['active'] ) && $card['balance'] > 0 && empty( $card['dispute_hold'] );
			$card['history'][] = array(
				'date'        => current_time( 'mysql' ),
				'amount'      => 0 - (float) $row['taken'],
				'balance'     => $card['balance'],
				'description' => 'Refund reversed (' . $refund_id . ')',
				'user_id'     => 0,
			);
			return true;
		}
	);
}

/**
 * Freeze or unfreeze a card while a chargeback on its purchase is open.
 *
 * @param string $txn_id     Purchase transaction id.
 * @param string $dispute_id Dispute id.
 * @param bool   $hold       True to freeze, false to release.
 * @return true|WP_Error
 */
function mankai_gc_set_purchase_dispute_hold( string $txn_id, string $dispute_id, bool $hold ) {
	return mankai_gc_purchase_card_change(
		$txn_id,
		static function ( array &$card ) use ( $dispute_id, $hold ) {
			if ( $hold ) {
				if ( ( $card['dispute_hold']['id'] ?? '' ) === $dispute_id ) {
					return new WP_Error( 'duplicate', 'Card already frozen for this dispute.' );
				}
				$card['dispute_hold'] = array(
					'id'     => $dispute_id,
					'active' => ! empty( $card['active'] ),
				);
				$card['active']       = false;
				return true;
			}
			if ( ( $card['dispute_hold']['id'] ?? '' ) !== $dispute_id ) {
				return new WP_Error( 'skipped', 'Card is not frozen for this dispute.' );
			}
			$card['active'] = ! empty( $card['dispute_hold']['active'] ) && (float) ( $card['balance'] ?? 0 ) > 0;
			unset( $card['dispute_hold'] );
			return true;
		}
	);
}

/**
 * Stripe refund webhook for a charge that bought a gift card.
 *
 * @param string              $pi     PaymentIntent id.
 * @param string              $re_id  Refund id.
 * @param bool                $failed Refund failed or was cancelled.
 * @param array<string,mixed> $ref    Stripe refund object.
 * @return true|WP_Error Codes duplicate/skipped answer 200, retry answers 500.
 */
function mankai_gc_stripe_refund_purchase( string $pi, string $re_id, bool $failed, array $ref ) {
	if ( $failed ) {
		$result = mankai_gc_restore_purchase_clawback( $pi, $re_id );
	} else {
		$status = sanitize_key( (string) ( $ref['status'] ?? '' ) );
		if ( $status && ! in_array( $status, array( 'succeeded', 'pending', 'requires_action' ), true ) ) {
			return new WP_Error( 'skipped', 'Refund status is not recordable.' );
		}
		$currency = strtolower( sanitize_text_field( (string) ( $ref['currency'] ?? '' ) ) );
		$amount   = mankai_portal_stripe_minor_units_to_amount( absint( $ref['amount'] ?? 0 ), $currency ? $currency : 'usd' );
		$result   = mankai_gc_claw_back_purchase( $pi, (float) $amount, $re_id, $currency );
	}
	if ( is_wp_error( $result ) && 'busy' === $result->get_error_code() ) {
		return new WP_Error( 'retry', $result->get_error_message() );
	}
	return $result;
}

add_action( 'mankai_portal_stripe_webhook_event', 'mankai_gc_stripe_dispute_purchase' );

/**
 * Stripe dispute events on a charge that bought a gift card: open freezes the
 * card, lost takes the disputed amount back, won unfreezes it.
 *
 * @param array<string,mixed> $event Verified Stripe event.
 * @return void
 */
function mankai_gc_stripe_dispute_purchase( $event ) {
	$type = is_array( $event ) ? (string) ( $event['type'] ?? '' ) : '';
	if ( ! in_array( $type, array( 'charge.dispute.created', 'charge.dispute.closed' ), true ) ) {
		return;
	}
	$obj = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : array();
	$pi  = mankai_portal_stripe_normalize_payment_intent_id( $obj['payment_intent'] ?? '' );
	$id  = sanitize_text_field( (string) ( $obj['id'] ?? '' ) );
	if ( '' === $pi || '' === $id || ! mankai_gc_find_purchase_by_txn_id( $pi ) ) {
		return;
	}
	if ( 'charge.dispute.created' === $type ) {
		mankai_gc_set_purchase_dispute_hold( $pi, $id, true );
		return;
	}
	$status = sanitize_key( (string) ( $obj['status'] ?? '' ) );
	if ( 'lost' === $status ) {
		$currency = strtolower( sanitize_text_field( (string) ( $obj['currency'] ?? '' ) ) );
		$amount   = mankai_portal_stripe_minor_units_to_amount( absint( $obj['amount'] ?? 0 ), $currency ? $currency : 'usd' );
		mankai_gc_claw_back_purchase( $pi, (float) $amount, $id, $currency );
	}
	mankai_gc_set_purchase_dispute_hold( $pi, $id, false );
}

/**
 * Tell the studio that part of a refunded gift card was already spent, so it
 * could not be taken back from the card.
 *
 * @param string $txn_id    Purchase transaction id.
 * @param string $refund_id Refund or dispute id.
 * @param float  $shortfall Amount already spent.
 * @param string $code      Card code (masked in the alert).
 * @return void
 */
function mankai_gc_alert_refund_shortfall( string $txn_id, string $refund_id, float $shortfall, string $code ) {
	mankai_pi_recon_alert_admin(
		array(
			'id'      => $refund_id,
			'type'    => 'gift_card_refund',
			'gateway' => 'gift_card',
			'txn_id'  => $txn_id,
			'amount'  => $shortfall,
			/* translators: %s: the gift card's code with most characters hidden */
			'note'    => sprintf( __( 'Gift card %s was refunded after this much of it was spent. The card is turned off; the spent part could not be taken back.', 'mankai-crm' ), mankai_gc_mask_code( $code ) ),
		),
		__( 'A refunded gift card had already been partly spent.', 'mankai-crm' )
	);
}
