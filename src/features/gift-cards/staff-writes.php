<?php
/**
 * A gift card issued or deactivated from the staff screens: the checks and the writes that the admin-ajax handlers
 * (mankai_gc_ajax_admin_create() and mankai_gc_ajax_admin_deactivate(), domain.php) and the browser-drawn Gift cards
 * screen's resource (src/app/resources/gift-cards.php) both run. Each caller checks the finance permission and its
 * own nonce first, and reads its request with its own sanitizers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issue a gift card for an amount in the studio's currency, and email its code when a recipient is given.
 *
 * @param float  $amount The card's value, in major units.
 * @param string $email  The recipient's email (sanitized), or ''.
 * @return array{ok:bool,message:string,id:string} The handler's message; id is the new card's.
 */
function mankai_gc_staff_create( $amount, $email ) {
	$amount = (float) $amount;
	$email  = (string) $email;
	if ( $amount <= 0 ) {
		return array(
			'ok'      => false,
			'message' => __( 'Amount must be greater than zero.', 'mankai-crm' ),
			'id'      => '',
		);
	}
	$card_id = mankai_gc_create(
		array(
			'value'         => $amount,
			'currency'      => mankai_portal_get_default_currency(),
			'purchased_for' => $email,
		)
	);
	if ( $email ) {
		mankai_gc_send_gift_email( $card_id );
	}
	return array(
		'ok'      => true,
		'message' => __( 'Gift card created.', 'mankai-crm' ),
		'id'      => $card_id,
	);
}

/**
 * Deactivate a gift card: what is left on it can no longer be spent.
 *
 * @param string $id The card's id.
 * @return array{ok:bool,message:string} The handler's message.
 */
function mankai_gc_staff_deactivate( $id ) {
	$id = (string) $id;
	if ( '' === $id ) {
		return array(
			'ok'      => false,
			'message' => __( 'Missing card ID.', 'mankai-crm' ),
		);
	}
	mankai_gc_deactivate( $id );
	return array(
		'ok'      => true,
		'message' => __( 'Gift card deactivated.', 'mankai-crm' ),
	);
}
