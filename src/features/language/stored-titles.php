<?php
/**
 * Titles and notes written onto a record when it is created, in the language a client reads.
 *
 * A payment's title and note are stored text: a client sees them in the portal, on a receipt and in an email. They are
 * written once, so they are written in the client's language (the studio's staff read the same words there). Nothing in
 * the plugin reads these words back to decide anything.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The title of a payment record made for a gallery, a session or an invoice, in the client's language.
 *
 * @param string $kind   'gift_card', 'print_order', 'manual' or 'tip'.
 * @param string $record Title of the record the payment belongs to.
 * @return string The payment's title.
 */
function mankai_i18n_payment_title( $kind, $record ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $kind, $record ) {
			switch ( $kind ) {
				case 'gift_card':
					/* translators: %s: title of the session or invoice the gift card paid toward */
					return sprintf( __( 'Gift Card Payment - %s', 'mankai-crm' ), $record );
				case 'print_order':
					/* translators: %s: title of the gallery the print order was placed from */
					return sprintf( __( 'Print Order - %s', 'mankai-crm' ), $record );
				case 'tip':
					/* translators: %s: title of the session the tip was left for */
					return sprintf( __( 'Tip - %s', 'mankai-crm' ), $record );
				default:
					/* translators: %s: title of the session the payment was recorded for */
					return sprintf( __( 'Manual payment - %s', 'mankai-crm' ), $record );
			}
		}
	);
}

/**
 * The words a booking uses for the first payment when the form names none, in the client's language.
 *
 * @param string $kind 'planning_fee' (an inquiry) or 'retainer' (a booked session).
 * @return string The label.
 */
function mankai_i18n_booking_payment_label( $kind ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $kind ) {
			return 'planning_fee' === $kind ? __( 'Planning fee', 'mankai-crm' ) : __( 'Retainer', 'mankai-crm' );
		}
	);
}

/**
 * An amount in a note, with the studio's currency symbol in the way the language in force writes it.
 *
 * @param float $amount The amount.
 * @return string
 */
function mankai_i18n_note_money( $amount ) {
	return function_exists( 'mankai_portal_format_money_plain' ) ? (string) mankai_portal_format_money_plain( $amount ) : number_format( $amount, 2, '.', '' );
}

/**
 * The note on a gift card payment that covered part of a booking, in the client's language.
 *
 * @param float  $deposit Amount that went to the deposit (retainer), 0 for none.
 * @param string $masked  The gift card code with all but its last four characters hidden.
 * @param float  $balance Amount that went to the balance, 0 for none.
 * @return string[] The note's parts, in order.
 */
function mankai_i18n_gift_card_note_parts( $deposit, $masked, $balance ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $deposit, $masked, $balance ) {
			$parts = array();
			if ( $deposit > 0 ) {
				/* translators: 1: the amount paid toward the deposit, for example $25.00, 2: the gift card code with only its last four characters shown */
				$parts[] = sprintf( __( 'Deposit %1$s (%2$s)', 'mankai-crm' ), mankai_i18n_note_money( $deposit ), $masked );
			}
			if ( $balance > 0 ) {
				/* translators: %s: the amount paid toward the balance, for example $25.00 */
				$parts[] = sprintf( __( 'Balance %s', 'mankai-crm' ), mankai_i18n_note_money( $balance ) );
			}
			return $parts;
		}
	);
}
