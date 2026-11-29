<?php
/**
 * Gift card sentences with an amount in them, written in the language and money style of whoever reads them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the client is told when a gift card paid part of a bill.
 *
 * @param float $amount The amount taken from the card.
 * @return string
 */
function mankai_gc_applied_message( $amount ) {
	/* translators: %s: the amount taken from the gift card, with its currency symbol, for example $50.00 */
	return sprintf( __( 'Gift card payment of %s applied!', 'mankai-crm' ), mankai_portal_money_text( (float) $amount, mankai_portal_get_currency_symbol(), 2 ) );
}

/**
 * What the client is told when a gift card amount is outside what can be bought.
 *
 * @return string
 */
function mankai_gc_amount_range_message() {
	$symbol = mankai_portal_get_currency_symbol();
	/* translators: 1: the smallest gift card amount, 2: the largest, both with the currency symbol, for example $10 and $5,000 */
	return sprintf( __( 'Amount must be between %1$s and %2$s.', 'mankai-crm' ), mankai_portal_money_text( 10, $symbol, 0 ), mankai_portal_money_text( 5000, $symbol, 0 ) );
}

/**
 * The hint under the gift card purchase form's amount field.
 *
 * @param string $currency Currency code the card is sold in.
 * @return string
 */
function mankai_gc_custom_amount_hint( $currency ) {
	$symbol = mankai_portal_get_currency_symbol( $currency );
	/* translators: 1: the smallest gift card amount, 2: the largest, both with the currency symbol, for example $10 and $5,000 */
	return sprintf( __( 'Or enter a custom amount (%1$s - %2$s)', 'mankai-crm' ), mankai_portal_money_text( 10, $symbol, 0 ), mankai_portal_money_text( 5000, $symbol, 0 ) );
}
