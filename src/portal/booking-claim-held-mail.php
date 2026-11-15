<?php
/**
 * Emails that wait for a booking's client while the booking is held under a placeholder account (booking-claim.php).
 *
 * The placeholder's address has no mailbox behind it, so a payment receipt or a gift card's balance email for the
 * booking cannot be sent when the payment is made. The sender notes it here instead (mankai_portal_mail_held_for_placeholder)
 * and sends nothing, logs nothing and marks nothing as sent. When the booking moves to its client's account, by their code
 * or by staff, the held emails go to the client, once, after the reply. If staff move a booking and ask for no email,
 * they are dropped. They are kept on the placeholder account (one list in its user meta), so an erase removes them with it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Note an email that waits for the client of a held booking.
 *
 * @param int                 $user_id The placeholder account the booking is under.
 * @param string              $kind    payment_receipt or gift_card_balance.
 * @param array<string,mixed> $args    payment and entity (receipt) or card (gift card balance).
 * @return void
 */
function mankai_bf_claim_hold_mail( $user_id, $kind, $args = array() ) {
	$user_id = absint( $user_id );
	$args    = (array) $args;
	$kind    = sanitize_key( (string) $kind );
	if ( ! $user_id || ! mankai_bf_claim_is_holder( $user_id ) ) {
		return;
	}
	if ( 'payment_receipt' === $kind && absint( $args['payment'] ?? 0 ) ) {
		$item = array(
			'kind'    => $kind,
			'payment' => absint( $args['payment'] ),
			'entity'  => absint( $args['entity'] ?? 0 ),
		);
	} elseif ( 'gift_card_balance' === $kind && '' !== (string) ( $args['card'] ?? '' ) ) {
		$item = array(
			'kind' => $kind,
			'card' => sanitize_text_field( (string) $args['card'] ),
		);
	} else {
		return;
	}
	$held = mankai_bf_claim_held_mail( $user_id );
	if ( in_array( $item, $held, true ) ) {
		return;
	}
	$held[] = $item;
	// A booking holds a handful of payments at most; the cap only stops a runaway list.
	update_user_meta( $user_id, '_mankai_claim_held_mail', array_slice( $held, -50 ) );
}

/**
 * The emails waiting on a placeholder account.
 *
 * @param int $holder_id Placeholder account.
 * @return array<int,array<string,mixed>>
 */
function mankai_bf_claim_held_mail( $holder_id ) {
	$held = get_user_meta( absint( $holder_id ), '_mankai_claim_held_mail', true );
	return is_array( $held ) ? array_values( array_filter( $held, 'is_array' ) ) : array();
}

/**
 * Take the waiting emails off a placeholder account: all of them, or only the receipts of the payments that moved.
 *
 * @param int   $holder_id Placeholder account.
 * @param int[] $payments  Post ids that moved with a booking; none to take everything.
 * @return array<int,array<string,mixed>> What was taken.
 */
function mankai_bf_claim_take_held_mail( $holder_id, array $payments = array() ) {
	$held = mankai_bf_claim_held_mail( $holder_id );
	if ( ! $held ) {
		return array();
	}
	$take = array();
	$keep = array();
	foreach ( $held as $item ) {
		$moves = ! $payments || ( 'payment_receipt' === ( $item['kind'] ?? '' ) && in_array( (int) ( $item['payment'] ?? 0 ), array_map( 'intval', $payments ), true ) );
		if ( $moves ) {
			$take[] = $item;
		} else {
			$keep[] = $item;
		}
	}
	if ( $keep ) {
		update_user_meta( absint( $holder_id ), '_mankai_claim_held_mail', $keep );
	} else {
		delete_user_meta( absint( $holder_id ), '_mankai_claim_held_mail' );
	}
	return $take;
}

/**
 * Send what waited to the client, after the reply, or drop it when staff asked for no email.
 *
 * @param WP_User                        $client The client the booking is on now.
 * @param array<int,array<string,mixed>> $items  What mankai_bf_claim_take_held_mail() took.
 * @param bool                           $send   False to drop them.
 * @return void
 */
function mankai_bf_claim_release_held_mail( WP_User $client, array $items, $send = true ) {
	if ( ! $items || ! $send ) {
		return;
	}
	add_action(
		'shutdown',
		static function () use ( $client, $items ) {
			foreach ( $items as $item ) {
				mankai_bf_claim_send_held_item( (int) $client->ID, $item );
			}
		},
		26
	);
}

/**
 * Send one waiting email to the client.
 *
 * @param int                 $client_id The client.
 * @param array<string,mixed> $item      One held email.
 * @return void
 */
function mankai_bf_claim_send_held_item( $client_id, array $item ) {
	if ( 'payment_receipt' === ( $item['kind'] ?? '' ) && function_exists( 'mankai_portal_email_events_maybe_send_payment_receipt' ) ) {
		mankai_portal_email_events_maybe_send_payment_receipt( absint( $item['payment'] ?? 0 ), absint( $item['entity'] ?? 0 ), $client_id );
	} elseif ( 'gift_card_balance' === ( $item['kind'] ?? '' ) ) {
		mankai_gc_send_balance_email( (string) ( $item['card'] ?? '' ) );
	}
}
