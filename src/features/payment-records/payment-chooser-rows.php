<?php
/**
 * Record a payment, step by step: the rows the chooser lists (payment-chooser-data.php says what they
 * hold). A client is a row of the shared client picker (src/shell/client-picker.php): the avatar, name and
 * email with what they owe on the right, sent to the dialog as data for the picker to draw. A session or
 * invoice row is an icon, its title, one line of what it is and when, and what is owed; everything printed
 * goes through esc_html() / esc_attr(), and the markup travels to the dialog as JSON for the script to put
 * in the list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small line icon for a row (24px grid, drawn in the text colour).
 *
 * @param string $name session, invoice, chevron (right, for a row) or chevron-left (Back).
 * @return string SVG markup, '' for an unknown name.
 */
function mankai_portal_payment_chooser_icon( $name ) {
	$paths = array(
		'session'      => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'invoice'      => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M16 13H8M16 17H8"/>',
		'chevron'      => '<polyline points="9 18 15 12 9 6"/>',
		'chevron-left' => '<polyline points="15 18 9 12 15 6"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	$size = 'chevron' === $name ? 18 : 16;
	return '<svg class="cp-pay-chooser__icon-svg" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * What is owed, in words: "$450 owed", or "$450 + €200 owed" when it is in more than one currency.
 *
 * @param array<string,float> $by_currency Currency code => amount.
 * @return string '' when nothing is owed.
 */
function mankai_portal_payment_chooser_owed_phrase( array $by_currency ) {
	$parts = array();
	foreach ( $by_currency as $currency => $amount ) {
		if ( (float) $amount > 0 ) {
			$parts[] = mankai_workspace_money_short( (float) $amount, (string) $currency );
		}
	}
	/* translators: %s: an amount of money, e.g. "$450" */
	return $parts ? sprintf( __( '%s owed', 'mankai-crm' ), implode( ' + ', $parts ) ) : '';
}

/**
 * One client in the "Who paid?" list, as a row of the client picker: who they are and what they owe. The
 * picker escapes what it prints; the avatar's colour is the one the person has everywhere else.
 *
 * @param array<string,mixed> $person id, name, email, owed (currency => amount).
 * @return array<string,mixed> id, user_id, name, email, trailing, trailing_muted, palette.
 */
function mankai_portal_payment_chooser_client_row( array $person ) {
	$id    = (int) $person['id'];
	$email = (string) $person['email'];
	$name  = '' !== (string) $person['name'] ? (string) $person['name'] : $email;
	$owed  = mankai_portal_payment_chooser_owed_phrase( (array) $person['owed'] );
	return array(
		'id'             => (string) $id,
		'user_id'        => $id,
		'name'           => $name,
		'email'          => $email !== $name ? $email : '',
		'trailing'       => '' !== $owed ? $owed : __( 'Nothing open', 'mankai-crm' ),
		'trailing_muted' => '' === $owed,
		'palette'        => absint( crc32( strtolower( $name . '#' . $id ) ) % 8 ),
	);
}

/**
 * One open session or invoice in the "What is it for?" list. The row carries what the form needs
 * (data-*): the record, its title, the line that says what it is, and what is owed.
 *
 * @param array<string,mixed> $row See mankai_portal_payment_chooser_item_row().
 * @return string <li> markup.
 */
function mankai_portal_payment_chooser_item_row_html( array $row ) {
	$id   = (int) $row['id'];
	$meta = array( esc_html( (string) $row['kind_label'] ) );
	if ( '' !== (string) $row['when'] ) {
		$meta[] = esc_html( (string) $row['when'] );
	}
	if ( '' !== (string) $row['status'] ) {
		$meta[] = 'danger' === $row['tone']
			? '<span class="cp-pay-chooser__late">' . esc_html( (string) $row['status'] ) . '</span>'
			: esc_html( (string) $row['status'] );
	}
	$owed = '' !== (string) $row['owed']
		? sprintf(
			/* translators: %s: an amount of money, e.g. "$450" */
			__( '%s owed', 'mankai-crm' ),
			(string) $row['owed']
		)
		: '';

	$html  = '<li class="cp-pay-chooser__row" role="option" aria-selected="false" id="cp-pay-chooser-i-' . $id . '"';
	$html .= ' data-id="' . esc_attr( (string) $id ) . '" data-kind="' . esc_attr( (string) $row['kind'] ) . '" data-title="' . esc_attr( (string) $row['title'] ) . '"';
	$html .= ' data-sub="' . esc_attr( (string) $row['sub'] ) . '" data-owed="' . esc_attr( $owed ) . '" data-owed-raw="' . esc_attr( (string) $row['owed_raw'] ) . '" data-client="' . esc_attr( (string) (int) $row['client_id'] ) . '" data-receipt-to="' . esc_attr( (string) ( $row['receipt_to'] ?? '' ) ) . '">';
	$html .= '<span class="cp-pay-chooser__tile cp-pay-chooser__tile--' . esc_attr( (string) $row['kind'] ) . '">' . mankai_portal_payment_chooser_icon( 'session' === $row['kind'] ? 'session' : 'invoice' ) . '</span>';
	$html .= '<span class="cp-pay-chooser__text"><span class="cp-pay-chooser__name">' . esc_html( (string) $row['title'] ) . '</span>';
	$html .= '<span class="cp-pay-chooser__meta">' . implode( ' &middot; ', $meta ) . '</span></span>';
	$html .= '<span class="cp-pay-chooser__amount">' . esc_html( $owed ) . '</span>';
	return $html . mankai_portal_payment_chooser_icon( 'chevron' ) . '</li>';
}
