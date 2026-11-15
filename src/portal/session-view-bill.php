<?php
/**
 * Client portal session page: the bill a client sees for their session.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The session's bill: the lines that add up to what is owed, the same ones the
 * staff value card prints (mankai_portal_session_value_price_lines(): price, coupon,
 * sales tax, payment plan fee), then the retainer, what was paid, and what is left.
 *
 * @param int      $session_id Session post ID.
 * @param float    $total      Billable total (after any coupon credit).
 * @param float    $retainer   Retainer the client had to pay to book.
 * @param float    $paid       Paid to date.
 * @param float    $remaining  Still owed.
 * @param callable $money      Formats an amount in the session's currency (plain text).
 * @param bool     $can_pay    Whether a balance is still payable.
 * @return string HTML.
 */
function mankai_portal_svp_bill_html( $session_id, $total, $retainer, $paid, $remaining, $money, $can_pay ) {
	$tol   = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$lines = function_exists( 'mankai_portal_session_value_price_lines' )
		? mankai_portal_session_value_price_lines( $session_id, $total, $tol )
		: array(
			array(
				'label'  => __( 'Total', 'mankai-crm' ),
				'amount' => $total,
				'sign'   => '',
			),
		);

	// The client's word for the sum stays "Total" unless a coupon came off it, as before.
	$coupon = function_exists( 'mankai_portal_session_coupon_line_amount' ) && ( mankai_portal_session_coupon_line_amount( $session_id ) > $tol || mankai_portal_session_coupon_is_on_price( $session_id ) );
	if ( ! $coupon ) {
		$lines[ count( $lines ) - 1 ]['label'] = __( 'Total', 'mankai-crm' );
	}

	$html = '<dl class="cp-svp-bill">';
	foreach ( $lines as $line ) {
		$figure = null === $line['amount'] ? '' : $line['sign'] . $money( $line['amount'] );
		$html  .= '<div><dt>' . esc_html( $line['label'] ) . '</dt><dd>' . esc_html( $figure ) . '</dd></div>';
	}
	if ( $retainer > 0 ) {
		$html .= '<div><dt>' . esc_html__( 'Retainer', 'mankai-crm' ) . '</dt><dd>' . esc_html( $money( $retainer ) ) . '</dd></div>';
	}
	$html .= '<div><dt>' . esc_html__( 'Paid', 'mankai-crm' ) . '</dt><dd>' . esc_html( $money( $paid ) ) . '</dd></div>';
	$html .= '<div class="is-total"><dt>' . esc_html__( 'Remaining', 'mankai-crm' ) . '</dt>';
	$html .= '<dd class="' . ( $can_pay ? 'is-due' : 'is-zero' ) . '">' . esc_html( $money( $remaining ) ) . '</dd></div>';
	return $html . '</dl>';
}
