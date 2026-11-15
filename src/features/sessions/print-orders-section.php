<?php
/**
 * The Print orders section of the session view: the orders the session's client placed from its gallery, one card each
 * (title, date, amount, what was refunded, state, a link that opens the order), computed apart from their markup. The
 * rows are the ones the invoice screens use (mankai_portal_get_invoice_entity_print_order_rows(): completed orders
 * only, the amount net of gateway refunds with the refunded part shown, the order's own currency and state, newest
 * first), so an order reads the same here as on its invoice, and nothing is added up. Every amount, word, count and
 * date is finished text; an amount is the two printed parts of mankai_portal_format_money() (the symbol and the
 * figure), the shape the browser-drawn screens draw money from. The PHP page prints the section from this data, and a
 * screen that draws the section itself gets the same data (src/app/resources/sessions-parts.php) and draws it
 * (assets/js/src/app/screens/sessions/view/print-orders.js).
 *
 * These rows are read-only and outside the session balance: a print order is a mankai_crm_payment post whose
 * project_id is the session with applies_to_project_balance set to something other than '' or '1'. Orders the ledger
 * counts toward the session already appear in its payment history, and unified-cart orders are re-pointed at their
 * own print invoice, so neither is listed here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An amount as the money formatter prints it, in its two printed parts, or null when there is no formatter.
 *
 * @param float  $amount   The amount.
 * @param string $currency The order's currency.
 * @return array{symbol:string,figure:string}|null
 */
function mankai_portal_session_print_order_money( $amount, $currency ) {
	if ( ! function_exists( 'mankai_portal_format_money' ) || ! function_exists( 'mankai_portal_format_money_parts' ) ) {
		return null;
	}
	return mankai_portal_format_money_parts( (float) $amount, (string) $currency );
}

/**
 * Where an order opens: its page in the Print orders workspace, or its screen when the workspace is not there.
 *
 * @param int $payment_id The order's payment post.
 * @return string An address, or '' when neither is available.
 */
function mankai_portal_session_print_order_url( $payment_id ) {
	if ( function_exists( 'mankai_workspace_url' ) && function_exists( 'mankai_workspace_porders_provider_min' ) ) {
		return (string) mankai_workspace_url( mankai_workspace_porders_provider_min(), array( 'cp_print_order_id' => (int) $payment_id ) );
	}
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'print-orders', array( 'cp_print_order_id' => (int) $payment_id ) );
	}
	return '';
}

/**
 * One print order's card.
 *
 * @param array<string,mixed> $order A row of mankai_portal_get_invoice_entity_print_order_rows().
 * @return array{title:string,date:string,amount:array{symbol:string,figure:string}|null,refunded:array{label:string,amount:array{symbol:string,figure:string}}|null,status:array{classes:string,label:string},open:array{url:string,label:string}|null}
 */
function mankai_portal_session_print_order_card_data( array $order ) {
	$id       = (int) $order['payment_id'];
	$currency = (string) $order['currency'];
	$title    = (string) get_the_title( $id );
	$amount   = mankai_portal_session_print_order_money( (float) $order['amount'], $currency );
	$refunded = null;
	if ( null !== $amount && (float) $order['refunded'] > 0 ) {
		$refunded = array(
			'label'  => __( 'Refunded', 'mankai-crm' ),
			'amount' => mankai_portal_session_print_order_money( (float) $order['refunded'], $currency ),
		);
	}
	$url = mankai_portal_session_print_order_url( $id );
	return array(
		'title'    => '' !== $title ? $title : __( 'Print order', 'mankai-crm' ),
		'date'     => (string) $order['date_display'],
		'amount'   => $amount,
		'refunded' => $refunded,
		'status'   => array(
			'classes' => 'cp-admin-status cp-admin-status--info',
			'label'   => (string) $order['status_label'],
		),
		'open'     => '' !== $url ? array(
			'url'   => $url,
			'label' => __( 'Open', 'mankai-crm' ),
		) : null,
	);
}

/**
 * The Print orders section's data, or null when the session has no print orders to show.
 *
 * @param int $session_id The session.
 * @return array{title:string,count:string,note:string,orders:array<int,array<string,mixed>>}|null
 */
function mankai_portal_session_print_orders_data( $session_id ) {
	$rows = ( $session_id > 0 && function_exists( 'mankai_portal_get_invoice_entity_print_order_rows' ) )
		? mankai_portal_get_invoice_entity_print_order_rows( $session_id, 0 )
		: array();
	if ( empty( $rows ) ) {
		return null;
	}
	return array(
		'title'  => __( 'Print orders', 'mankai-crm' ),
		'count'  => '(' . count( $rows ) . ')',
		'note'   => __( 'Print revenue for this session. Not part of the session balance.', 'mankai-crm' ),
		'orders' => array_map( 'mankai_portal_session_print_order_card_data', array_values( $rows ) ),
	);
}

/**
 * An amount's markup, as mankai_portal_format_money() prints it.
 *
 * @param array{symbol:string,figure:string} $money The two printed parts.
 * @return string Escaped markup.
 */
function mankai_portal_session_render_print_order_money( array $money ) {
	return '<span class="cp-money"><strong>' . esc_html( $money['symbol'] ) . '</strong>' . esc_html( $money['figure'] ) . '</span>';
}

/**
 * One print order card's markup.
 *
 * @param array<string,mixed> $card mankai_portal_session_print_order_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_print_order_card( array $card ) {
	$html  = '<div class="cp-sv-doc-card">';
	$html .= '<div class="cp-sv-doc-card__title">' . esc_html( $card['title'] ) . '</div>';
	$html .= '<div class="cp-sv-doc-card__meta">';
	if ( $card['date'] ) {
		$html .= '<span class="cp-sv-doc-card__cat">' . esc_html( $card['date'] ) . '</span>';
	}
	if ( is_array( $card['amount'] ) ) {
		$html .= '<span class="cp-sv-doc-card__cat">' . mankai_portal_session_render_print_order_money( $card['amount'] ) . '</span>';
	}
	if ( is_array( $card['refunded'] ) ) {
		$html .= '<span class="cp-sv-doc-card__cat">' . esc_html( $card['refunded']['label'] ) . ' ' . mankai_portal_session_render_print_order_money( $card['refunded']['amount'] ) . '</span>';
	}
	$html .= '<span class="' . esc_attr( $card['status']['classes'] ) . '">' . esc_html( $card['status']['label'] ) . '</span>';
	if ( is_array( $card['open'] ) ) {
		$html .= '<a class="crm-btn crm-btn--ghost crm-btn--sm" href="' . esc_url( $card['open']['url'] ) . '">' . esc_html( $card['open']['label'] ) . '</a>';
	}
	return $html . '</div></div>';
}

/**
 * The Print orders section's markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_print_orders_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_print_orders_section( array $data ) {
	$html  = '<section class="cp-sv-section cp-sv-section--documents-flat" aria-labelledby="cp-sv-sess-porders-heading">';
	$html .= '<details class="cp-sv-activity-details cp-sv-docs-details" open>';
	$html .= '<summary class="cp-sv-activity-details__summary">';
	$html .= '<span id="cp-sv-sess-porders-heading" class="cp-sv-activity-details__title">' . esc_html( $data['title'] );
	$html .= ' <span class="cp-sv-activity-details__count">' . esc_html( $data['count'] ) . '</span>';
	$html .= '</span>';
	$html .= '<span class="cp-sv-activity-details__chev" aria-hidden="true">›</span>';
	$html .= '</summary>';
	$html .= '<div class="cp-sv-activity-details__body">';
	$html .= '<p class="cp-sv-activity-empty">' . esc_html( $data['note'] ) . '</p>';
	$html .= '<div class="cp-sv-docs-stack cp-sv-docs-stack--flat">';
	foreach ( $data['orders'] as $card ) {
		$html .= mankai_portal_session_render_print_order_card( $card );
	}
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</details>';
	return $html . '</section>';
}
