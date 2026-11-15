<?php
/**
 * A gift card's balance email waits when the card belongs to a booking that is not on the client's account yet.
 *
 * A guest who books with an existing client's email is held under a placeholder account until the client confirms
 * (src/portal/booking-claim.php). The card they used is bound to that account, whose address no mailbox is behind:
 * the balance email would go nowhere and be logged as sent. It is held instead, and goes to the client when the
 * booking is on their account (src/portal/booking-claim-held-mail.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a card's balance email is held back, and if so, noted for the client it waits for.
 *
 * @param string              $card_id         Gift card ID.
 * @param array<string,mixed> $card            The card.
 * @param string              $recipient_email An address the caller named (such an email is never held).
 * @return bool True when the email is held and must not be sent now.
 */
function mankai_gc_balance_email_is_held( $card_id, array $card, $recipient_email = '' ) {
	$bound = (int) ( $card['bound_user'] ?? 0 );
	if ( '' !== (string) $recipient_email || ! mankai_portal_user_is_unconfirmed_placeholder( $bound ) ) {
		return false;
	}
	/**
	 * Fires when an email for a placeholder account's booking is held back until its client confirms.
	 *
	 * @param int    $user_id The placeholder account.
	 * @param string $kind    What waits: payment_receipt or gift_card_balance.
	 * @param array  $args    What is needed to send it later.
	 */
	do_action( 'mankai_portal_mail_held_for_placeholder', $bound, 'gift_card_balance', array( 'card' => (string) $card_id ) );
	return true;
}
