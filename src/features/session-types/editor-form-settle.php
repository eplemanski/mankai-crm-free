<?php
/**
 * Session type editor: the form as the page's script leaves it.
 *
 * The page prints each hidden field from the stored type, and then its script (assets/js/session-types-editor.js)
 * rewrites some of them from what the person sees, once when the page opens and again on every change and on submit: the
 * phase cards are numbered and their sort set to ten times their place, the deposit fields follow the chosen way to pay
 * (a deposit, the full price, phases), the price follows the first phase when phases are the way to pay, the whole-gallery
 * switch follows its price, and the contract is required when a contract template is chosen. A browser posts what the
 * script left, so the fields the app holds for a type are those, not the printed values (a new type prints a deposit
 * required that the script then clears). This is that part of the script, on the form's markup, so the fields the app
 * posts unedited are the ones the page would post unedited. It changes no markup anywhere: it works on the copy of the
 * document the fields are read from.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elements of a document by XPath.
 *
 * @param DOMDocument $doc   The form's document.
 * @param string      $query XPath, from the document.
 * @param DOMNode     $from  Context node, or null for the document.
 * @return DOMElement[]
 */
function mankai_portal_session_type_settle_find( DOMDocument $doc, $query, $from = null ) {
	$nodes = ( new DOMXPath( $doc ) )->query( $query, $from );
	return $nodes ? iterator_to_array( $nodes ) : array();
}

/**
 * One element by its id.
 *
 * @param DOMDocument $doc The form's document.
 * @param string      $id  The id.
 * @return DOMElement|null
 */
function mankai_portal_session_type_settle_by_id( DOMDocument $doc, $id ) {
	$found = mankai_portal_session_type_settle_find( $doc, '//*[@id="' . $id . '"]' );
	return $found ? $found[0] : null;
}

/**
 * JavaScript's parseFloat for a field's text, as the script reads it: commas out, the leading number.
 *
 * @param string $text The field's value.
 * @return float|null The number, or null where JavaScript gets NaN.
 */
function mankai_portal_session_type_settle_parse( $text ) {
	$text = str_replace( ',', '', (string) $text );
	return 1 === preg_match( '/^\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)/', $text, $m ) ? (float) $m[1] : null;
}

/**
 * An amount as the script reads one: NaN and a negative as 0, in hundredths.
 *
 * @param string $text The field's value.
 * @return float
 */
function mankai_portal_session_type_settle_amount( $text ) {
	$value = mankai_portal_session_type_settle_parse( $text );
	return null === $value || $value < 0 ? 0.0 : round( $value * 100 ) / 100;
}

/**
 * An amount as JavaScript's String() prints it (400, 850.5, 12.3).
 *
 * @param float $amount An amount in hundredths.
 * @return string
 */
function mankai_portal_session_type_settle_text( $amount ) {
	$text = rtrim( rtrim( number_format( (float) $amount, 2, '.', '' ), '0' ), '.' );
	return '' === $text ? '0' : $text;
}

/**
 * Sets a control's value as a script sets `.value` (a text area's content is its text, a select's chosen option).
 *
 * @param DOMElement|null $el    The control.
 * @param string          $value The value.
 * @return void
 */
function mankai_portal_session_type_settle_set( $el, $value ) {
	if ( $el ) {
		$el->setAttribute( 'value', $value );
	}
}

/**
 * Checks or unchecks a box as a script sets `.checked`.
 *
 * @param DOMElement|null $el The box.
 * @param bool            $on Whether it is checked.
 * @return void
 */
function mankai_portal_session_type_settle_check( $el, $on ) {
	if ( ! $el ) {
		return;
	}
	if ( $on ) {
		$el->setAttribute( 'checked', 'checked' );
	} else {
		$el->removeAttribute( 'checked' );
	}
}

/**
 * The phase cards in their order: each is numbered under cp_st[milestones][n] and its sort is ten times n.
 *
 * @param DOMDocument $doc The form's document.
 * @return DOMElement[] The first card's amount field in a list of one, or none.
 */
function mankai_portal_session_type_settle_phases( DOMDocument $doc ) {
	$first = array();
	$cards = mankai_portal_session_type_settle_find( $doc, '//*[@id="cp-st-phases-list"]//*[contains(concat(" ", normalize-space(@class), " "), " cp-ste-ms-card ")]' );
	foreach ( $cards as $i => $card ) {
		foreach ( array( 'id', 'title', 'amt', 'sort', 'desc' ) as $part ) {
			$field = mankai_portal_session_type_settle_find( $doc, './/*[contains(concat(" ", normalize-space(@class), " "), " cp-ste-ms-' . $part . ' ")]', $card );
			if ( ! $field ) {
				continue;
			}
			$name = 'amt' === $part ? 'amount' : ( 'desc' === $part ? 'description' : $part );
			$field[0]->setAttribute( 'name', 'cp_st[milestones][' . $i . '][' . $name . ']' );
			if ( 'sort' === $part ) {
				mankai_portal_session_type_settle_set( $field[0], (string) ( $i * 10 ) );
			}
			if ( 'amt' === $part && ! $first ) {
				$first = array( $field[0] );
			}
		}
	}
	return $first;
}

/**
 * The deposit, billing, retainer and price fields from the way to pay chosen: what the script's
 * syncDepositBookingUi() leaves.
 *
 * @param DOMDocument  $doc   The form's document.
 * @param DOMElement[] $first The first phase's amount field, or none.
 * @return void
 */
function mankai_portal_session_type_settle_payment( DOMDocument $doc, array $first ) {
	$deposit = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-deposit-at-booking' );
	$retain  = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-retainer-required-val' );
	$block   = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-retainer-deposit-block' );
	if ( ! $deposit || ! $retain || ! $block ) {
		return;
	}
	$mode  = 'fixed';
	$radio = mankai_portal_session_type_settle_find( $doc, '//input[@name="cp_st_deposit_ui"][@checked]' );
	if ( $radio ) {
		$mode = $radio[ count( $radio ) - 1 ]->getAttribute( 'value' );
	}
	$legacy = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-retainer-required-legacy' );
	mankai_portal_session_type_settle_set( mankai_portal_session_type_settle_by_id( $doc, 'cp-st-billing-mode' ), 'phases' === $mode ? 'milestones' : 'pay_in_full' );
	if ( 'full' === $mode ) {
		mankai_portal_session_type_settle_set( $deposit, '-1' );
		mankai_portal_session_type_settle_set( $retain, '0' );
		mankai_portal_session_type_settle_check( $legacy, false );
		return;
	}
	if ( 'phases' === $mode ) {
		$amount = $first ? mankai_portal_session_type_settle_amount( $first[0]->getAttribute( 'value' ) ) : 0.0;
		mankai_portal_session_type_settle_set( mankai_portal_session_type_settle_by_id( $doc, 'cp-st-price' ), mankai_portal_session_type_settle_text( $amount ) );
	} else {
		$typed  = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-ret-amt' );
		$amount = $typed ? mankai_portal_session_type_settle_amount( $typed->getAttribute( 'value' ) ) : 0.0;
	}
	mankai_portal_session_type_settle_set( $deposit, mankai_portal_session_type_settle_text( $amount ) );
	mankai_portal_session_type_settle_set( $retain, $amount > 0 ? '1' : '0' );
	mankai_portal_session_type_settle_check( $legacy, $amount > 0 );
}

/**
 * Puts the form's document where the page's script leaves it when the page opens.
 *
 * @param DOMDocument $doc The form's document.
 * @return void
 */
function mankai_portal_session_type_editor_settle( DOMDocument $doc ) {
	mankai_portal_session_type_settle_payment( $doc, mankai_portal_session_type_settle_phases( $doc ) );

	// The whole-gallery switch is on while its price is more than nothing.
	$switch = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-upsell-wg-toggle' );
	$price  = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-upsell-wg-price' );
	if ( $switch && $price ) {
		$typed = mankai_portal_session_type_settle_parse( $price->getAttribute( 'value' ) );
		mankai_portal_session_type_settle_check( $switch, null !== $typed && $typed > 0 );
	}

	// A contract template chosen makes the contract required.
	$chosen   = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-preset-contract' );
	$required = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-contract-req' );
	if ( $chosen && $required && '' !== trim( implode( '', mankai_portal_session_type_editor_select_values( $chosen ) ) ) ) {
		mankai_portal_session_type_settle_check( $required, true );
	}
}
