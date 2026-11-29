<?php
/**
 * The booking payment step's figures: what is charged today and what the session will still owe, worked out
 * with the very functions the booking submit and the session's invoice use, so the step, the confirmation and
 * the portal show the same numbers.
 *
 * - The session price is split the way the booking stores it (mankai_portal_session_invoice_split_package_and_addon_lines():
 *   the package, then one line per add-on, each after a coupon on the price) and every line is taxed on its own
 *   (mankai_portal_invoice_tax_math_compute_line_tax()), as the invoice taxes them.
 * - Today's charge is the retainer (or, paid in full, the whole price) with its tax, less a coupon's checkout
 *   discount (mankai_portal_coupon_checkout_discount()); a coupon that does not fit the payment mode is dropped,
 *   as the submit drops it (mankai_bf_submit_discount()).
 * - The balance is the session's total with tax less what today's charge settles: the payment, plus a
 *   retainer-only coupon's credit (mankai_portal_coupon_balance_parts()).
 *
 * The browser works out the same figures as the client picks add-ons or adds a code: assets/js/booking-pay-summary.js
 * is the twin of mankai_portal_booking_pay_summary(), and BookingPaySummaryTest holds the two to the same answers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The payment step's figures for a booking.
 *
 * @param array<string,mixed> $in mode (retainer|pay_in_full), base (type price), addons (each chosen add-on's
 *                                line total), retainer (deposit before tax), rate (sales tax percent, 0 when the
 *                                type is not taxed), pct and applies (the coupon: percent off and retainer|session|both).
 * @return array{today_pre:float,today_tax:float,original:float,discount:float,due_today:float,session_total:float,balance:float}
 */
function mankai_portal_booking_pay_summary( array $in ) {
	$mode     = 'pay_in_full' === ( $in['mode'] ?? '' ) ? 'pay_in_full' : 'retainer';
	$base     = max( 0.0, (float) ( $in['base'] ?? 0 ) );
	$rate     = max( 0.0, (float) ( $in['rate'] ?? 0 ) );
	$pct      = max( 0.0, min( 100.0, (float) ( $in['pct'] ?? 0 ) ) );
	$applies  = strtolower( trim( (string) ( $in['applies'] ?? '' ) ) );
	$retainer = 'pay_in_full' === $mode ? 0.0 : max( 0.0, (float) ( $in['retainer'] ?? 0 ) );
	$lines    = array();
	foreach ( (array) ( $in['addons'] ?? array() ) as $i => $line_total ) {
		$lines[] = array(
			'id'         => 'a' . $i,
			'label'      => __( 'Add-on', 'mankai-crm' ),
			'line_total' => round( max( 0.0, (float) $line_total ), 2 ),
		);
	}
	$addon_total = round( array_sum( array_column( $lines, 'line_total' ) ), 2 );

	$coupon_on = $pct > 0 && ( 'both' === $applies || ( 'retainer' === $applies && 'retainer' === $mode ) || ( 'session' === $applies && 'pay_in_full' === $mode ) );
	$on_price  = $coupon_on && in_array( $applies, array( 'session', 'both' ), true );
	$price     = round( $base + $addon_total, 2 );
	$split     = mankai_portal_session_invoice_split_package_and_addon_lines(
		array( 'lines' => $lines ),
		$base,
		$on_price ? round( $price * ( 1 - $pct / 100 ), 2 ) : $price,
		$on_price,
		$pct
	);
	$total     = 0.0;
	foreach ( array_merge( array( (float) $split['base_amount'] ), array_column( $split['invoice_lines'], 'amount' ) ) as $part ) {
		$total += (float) $part + mankai_portal_booking_pay_tax( (float) $part, $rate );
	}
	$total = round( $total, 2 );

	$today_pre = 'pay_in_full' === $mode ? $price : $retainer;
	$today_tax = mankai_portal_booking_pay_tax( $today_pre, $rate );
	$original  = round( $today_pre + $today_tax, 2 );
	$discount  = $coupon_on ? mankai_portal_coupon_checkout_discount( $original, $pct ) : 0.0;
	$credit    = $coupon_on ? (float) mankai_portal_coupon_balance_parts( $applies, $discount )['balance_credit'] : 0.0;
	$balance   = 'pay_in_full' === $mode ? 0.0 : max( 0.0, round( $total - ( $original - $discount ) - $credit, 2 ) );

	return array(
		'today_pre'     => $today_pre,
		'today_tax'     => $today_tax,
		'original'      => $original,
		'discount'      => $discount,
		'due_today'     => round( $original - $discount, 2 ),
		'session_total' => $total,
		'balance'       => $balance,
	);
}

/**
 * Sales tax on one amount, rounded the way an invoice line's tax is.
 *
 * @param float $amount Amount before tax.
 * @param float $rate   Percent; 0 when the session type is not taxed.
 * @return float
 */
function mankai_portal_booking_pay_tax( $amount, $rate ) {
	$comp = mankai_portal_invoice_tax_math_compute_line_tax( (float) $amount, (float) $rate, true, $rate > 0 );
	return (float) $comp['tax_amount'];
}

/**
 * The payment step's figures as the page first draws them (before an add-on or a code changes them): the
 * session type's price and deposit, from the form settings booking resolved (booking-resolve-request.php).
 *
 * @param array<string,mixed> $settings Form settings: booking_payment_mode, session_base_price, retainer_checkout_amount.
 * @param string              $type_key Session type key (whether its sessions are taxed).
 * @return array<string,float> mankai_portal_booking_pay_summary().
 */
function mankai_portal_booking_pay_summary_for_settings( array $settings, $type_key ) {
	$taxed = '' !== (string) $type_key && mankai_portal_session_type_taxes_enabled( (string) $type_key );
	return mankai_portal_booking_pay_summary(
		array(
			'mode'     => (string) ( $settings['booking_payment_mode'] ?? 'retainer' ),
			'base'     => (float) ( $settings['session_base_price'] ?? 0 ),
			'retainer' => (float) ( $settings['retainer_checkout_amount'] ?? 0 ),
			'rate'     => $taxed ? (float) mankai_portal_get_sales_tax_rate_percent() : 0.0,
		)
	);
}
