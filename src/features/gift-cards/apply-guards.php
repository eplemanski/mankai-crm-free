<?php
/**
 * Checks shared by the two client "apply a gift card" endpoints in domain.php
 * (toward a session, toward an invoice): what a card may pay for, how much it
 * may take, and the transaction id each redemption's payment record gets.
 *
 * Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a client may spend a gift card toward this post as a session.
 *
 * The post must really be a session, and one the client may pay toward. That
 * refuses a phase-billed session parent (its phase invoices hold the balance,
 * so a card spent on the parent would leave them due) and any other post the
 * client happens to own, such as a leftover Project. Fails closed when the
 * pay-toward helper is not loaded.
 *
 * @param int $user_id    Client user id.
 * @param int $session_id Posted session id.
 * @return bool
 */
function mankai_gc_session_apply_target_ok( int $user_id, int $session_id ): bool {
	if ( ! $user_id || ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return false;
	}
	if ( MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return false;
	}
	return mankai_portal_user_can_pay_toward_entity( $user_id, $session_id );
}

/**
 * The most a card may pay toward an entity: the smallest of what the client
 * asked for, the card balance and what the entity still owes (the ledger,
 * read fresh; never the posted amount).
 *
 * @param int   $entity_id    Session or invoice id.
 * @param float $requested    Amount the client posted.
 * @param float $card_balance Card balance.
 * @return float Amount to deduct, 0 when nothing may be applied.
 */
function mankai_gc_apply_max_amount( int $entity_id, float $requested, float $card_balance ): float {
	$remaining = (float) mankai_portal_calc_remaining( $entity_id );
	return max( 0.0, min( $requested, $card_balance, $remaining ) );
}

/**
 * Announce a saved gift card payment (mankai_portal_payment_recorded), with the
 * balance read again first.
 *
 * The amount was capped with mankai_gc_apply_max_amount(), which read the balance
 * before the payment existed, and the ledger keeps what it read for the rest of
 * the request: the session endpoint announced without reading it again, so a
 * card that paid a session off left it unmarked as paid.
 *
 * @param int $pay_id    Payment post id.
 * @param int $entity_id Session or invoice the card paid toward.
 * @param int $user_id   Client user id.
 * @return void
 */
function mankai_gc_announce_payment( int $pay_id, int $entity_id, int $user_id ): void {
	mankai_portal_invalidate_ledger_cache( $entity_id );
	do_action( 'mankai_portal_payment_recorded', $pay_id, $entity_id, $user_id );
}

/**
 * Transaction id for a gift-card redemption's payment record. Each redemption
 * gets its own, so a lookup by transaction id (refunds, de-duplication) finds
 * that one payment rather than whichever earlier spend of the same card.
 *
 * @param string $card_id Card id.
 * @param int    $pay_id  Payment post id.
 * @return string
 */
function mankai_gc_apply_txn_id( string $card_id, int $pay_id ): string {
	return 'GC_' . $card_id . '_' . $pay_id;
}
