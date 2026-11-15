<?php
/**
 * Resource `sessions`, the session view's Print orders section shaped for the browser
 * (screens/sessions/view/print-orders.js). Everything is the text the page shows, never entities or markup; an address
 * goes through mankai_app_url(); an amount is its two printed parts and the text they make, never a number. The shapes
 * are the ones the print-orders and invoice screens use for the same things: a state is `{ label, tones }` (the
 * modifier names after `cp-admin-status--`), a link is `{ url, label }`, money is `{ symbol, figure, text }`.
 * Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An amount as text: the printed symbol, the printed figure and the two together.
 *
 * @param mixed $money { symbol, figure } (mankai_portal_session_print_order_money()), or null.
 * @return array{symbol:string,figure:string,text:string}|null
 */
function mankai_app_sessions_money_text( $money ) {
	if ( ! is_array( $money ) ) {
		return null;
	}
	$symbol = mankai_app_sessions_text( esc_html( (string) $money['symbol'] ) );
	$figure = mankai_app_sessions_text( esc_html( (string) $money['figure'] ) );
	return array(
		'symbol' => $symbol,
		'figure' => $figure,
		'text'   => $symbol . $figure,
	);
}

/**
 * One order's card.
 *
 * @param array<string,mixed> $card mankai_portal_session_print_order_card_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_sessions_print_order( array $card ) {
	$text = static function ( $value ) {
		return mankai_app_sessions_text( esc_html( (string) $value ) );
	};
	return array(
		'title'    => $text( $card['title'] ),
		'date'     => $text( $card['date'] ),
		'amount'   => mankai_app_sessions_money_text( $card['amount'] ),
		'refunded' => is_array( $card['refunded'] ) ? array(
			'label'  => $text( $card['refunded']['label'] ),
			'amount' => mankai_app_sessions_money_text( $card['refunded']['amount'] ),
		) : null,
		'status'   => array(
			'label' => $text( $card['status']['label'] ),
			'tones' => mankai_app_pill_tones( $card['status']['classes'] ),
		),
		'open'     => is_array( $card['open'] ) ? array(
			'url'   => mankai_app_url( (string) $card['open']['url'] ),
			'label' => $text( $card['open']['label'] ),
		) : null,
	);
}

/**
 * The Print orders section: its heading with the count, the line under it and one card per order.
 *
 * @param array<string,mixed> $data mankai_portal_session_print_orders_data().
 * @return array{title:string,count:string,note:string,orders:array<int,array<string,mixed>>}
 */
function mankai_app_shape_sessions_part_print_orders( array $data ) {
	return array(
		'title'  => mankai_app_sessions_text( esc_html( (string) $data['title'] ) ),
		'count'  => mankai_app_sessions_text( esc_html( (string) $data['count'] ) ),
		'note'   => mankai_app_sessions_text( esc_html( (string) $data['note'] ) ),
		'orders' => array_map( 'mankai_app_shape_sessions_print_order', array_values( $data['orders'] ) ),
	);
}
