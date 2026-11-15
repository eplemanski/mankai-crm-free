<?php
/**
 * What a quote costs: the one place its money is worked out.
 *
 * A quote bills exactly what the session it becomes will bill
 * (docs/implementation/quote-redesign/PLAN.md, "The money rule"):
 *
 * - Subtotal: the chosen lines (mankai_quote_lines_chosen()).
 * - Discount: an amount or a percent of the subtotal, never more than it.
 * - Sales tax: the studio's rate (Settings > Billing & Tax) whenever it is above
 *   zero, with or without a session type, as an invoice is taxed
 *   (mankai_quote_tax_rate_for()), on the subtotal after the discount, computed
 *   with the ledger's line math. The session the quote becomes is taxed the same
 *   way (conversion.php). A quote last saved before this rule, with no session
 *   type, keeps the untaxed total its client was shown until it is saved again.
 * - Deposit: the retainer, plus its tax when tax applies (the rule of
 *   mankai_portal_retainer_with_sales_tax()), never more than the total.
 * - Balance: what is left after the deposit.
 *
 * On conversion the session's `total_amount` is the taxable base below, so the
 * ledger bills base + tax = this total.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The discount, cleaned: `amount` (currency) or `percent` (0-100).
 *
 * @param mixed $type  Raw type.
 * @param mixed $value Raw value.
 * @return array{type:string,value:float}
 */
function mankai_quote_discount_clean( $type, $value ) {
	$type  = is_scalar( $type ) && 'percent' === sanitize_key( (string) $type ) ? 'percent' : 'amount';
	$value = mankai_quote_line_number( is_scalar( $value ) ? $value : 0 );
	$value = 'percent' === $type ? min( 100.0, $value ) : mankai_quote_round_money( $value );
	return array(
		'type'  => $type,
		'value' => $value,
	);
}

/**
 * The discount in money for a subtotal, never more than the subtotal.
 *
 * @param float                          $subtotal Chosen lines' total.
 * @param array{type:string,value:float} $discount mankai_quote_discount_clean().
 * @return float
 */
function mankai_quote_discount_amount( $subtotal, array $discount ) {
	$subtotal = max( 0.0, (float) $subtotal );
	$value    = (float) ( $discount['value'] ?? 0 );
	if ( $subtotal <= 0 || $value <= 0 ) {
		return 0.0;
	}
	$amount = 'percent' === ( $discount['type'] ?? '' ) ? $subtotal * ( $value / 100 ) : $value;
	return min( $subtotal, mankai_quote_round_money( $amount ) );
}

/**
 * The line that names the discount on the quote.
 *
 * @param array{type:string,value:float} $discount mankai_quote_discount_clean().
 * @return string
 */
function mankai_quote_discount_label( array $discount ) {
	if ( 'percent' !== ( $discount['type'] ?? '' ) ) {
		return __( 'Discount', 'mankai-crm' );
	}
	$pct = rtrim( rtrim( number_format( (float) $discount['value'], 2, '.', '' ), '0' ), '.' );
	/* translators: %s: discount percentage, e.g. 10 */
	return sprintf( __( 'Discount (%s%%)', 'mankai-crm' ), $pct );
}

/**
 * The sales tax rate a quote's session will be billed at: the global rate when
 * the quote has a session type (the session's own rule), otherwise 0.
 *
 * @param string $session_type Session type key.
 * @return float Percent.
 */
function mankai_quote_tax_rate( $session_type ) {
	$session_type = sanitize_key( (string) $session_type );
	if ( '' === $session_type || ! mankai_portal_session_type_taxes_enabled( $session_type ) ) {
		return 0.0;
	}
	return max( 0.0, (float) mankai_portal_get_sales_tax_rate_percent() );
}

/**
 * The sales tax rate one quote is billed at. A quote with a session type follows the type, as its session does.
 * One without used to show no tax while an invoice for the same work added it (7% on $240); it now follows the
 * studio's rate, as an invoice does, once it carries the mark every save writes (`mankai_quote_studio_tax`,
 * domain.php and input.php), so a quote already sent without tax keeps the total its client saw.
 *
 * @param array<string,mixed> $quote A mankai_quote_get() row, or the editor's unsaved fields.
 * @return float Percent.
 */
function mankai_quote_tax_rate_for( array $quote ) {
	$type = sanitize_key( (string) ( $quote['session_type'] ?? '' ) );
	if ( '' !== $type || empty( $quote['mankai_quote_studio_tax'] ) ) {
		return mankai_quote_tax_rate( $type );
	}
	return max( 0.0, (float) mankai_portal_get_sales_tax_rate_percent() );
}

/**
 * Tax on an amount at a rate, with the ledger's line math.
 *
 * @param float $amount Pre-tax amount.
 * @param float $rate   Percent.
 * @return float
 */
function mankai_quote_tax_on( $amount, $rate ) {
	if ( (float) $amount <= 0 || (float) $rate <= 0 ) {
		return 0.0;
	}
	$comp = mankai_portal_invoice_tax_math_compute_line_tax( (float) $amount, (float) $rate, true, true );
	return mankai_quote_round_money( (float) ( $comp['tax_amount'] ?? 0 ) );
}

/**
 * The name the studio gives its sales tax.
 *
 * @return string
 */
function mankai_quote_tax_label() {
	return (string) mankai_portal_get_sales_tax_label();
}

/**
 * Everything a quote costs, from its money fields.
 *
 * @param array<string,mixed> $quote `line_items`, `client_choices`, `discount_type`, `discount_value`,
 *                                   `session_type`, `mankai_quote_studio_tax`, `retainer_amount` (a mankai_quote_get() row, or the
 *                                   editor's unsaved fields).
 * @return array{lines:array,options:array,has_options:bool,subtotal:float,discount:float,discount_label:string,
 *               base:float,tax_rate:float,tax_label:string,tax:float,total:float,deposit:float,deposit_tax:float,
 *               deposit_total:float,balance:float}
 */
function mankai_quote_totals( array $quote ) {
	$lines   = mankai_quote_lines_normalize( $quote['line_items'] ?? array() );
	$choices = mankai_quote_client_choices( $quote['client_choices'] ?? null, $lines );
	$chosen  = mankai_quote_lines_chosen( $lines, $choices );

	$subtotal = 0.0;
	foreach ( $chosen as $line ) {
		$subtotal += mankai_quote_line_amount( $line );
	}
	$subtotal = mankai_quote_round_money( $subtotal );

	$discount_in = mankai_quote_discount_clean( $quote['discount_type'] ?? 'amount', $quote['discount_value'] ?? 0 );
	$discount    = mankai_quote_discount_amount( $subtotal, $discount_in );
	$base        = mankai_quote_round_money( $subtotal - $discount );
	$rate        = mankai_quote_tax_rate_for( $quote );
	$tax         = mankai_quote_tax_on( $base, $rate );
	$total       = mankai_quote_round_money( $base + $tax );

	$deposit       = min( $base, mankai_quote_round_money( mankai_quote_line_number( $quote['retainer_amount'] ?? 0 ) ) );
	$deposit_tax   = mankai_quote_round_money( $deposit * ( $rate / 100 ) );
	$deposit_total = min( $total, mankai_quote_round_money( $deposit + $deposit_tax ) );

	$options = array();
	foreach ( $lines as $line ) {
		if ( ! empty( $line['optional'] ) ) {
			$line['chosen'] = mankai_quote_line_is_chosen( $line, $choices );
			$options[]      = $line;
		}
	}

	return array(
		'lines'          => $chosen,
		'options'        => $options,
		'has_options'    => ! empty( $options ),
		'subtotal'       => $subtotal,
		'discount'       => $discount,
		'discount_label' => mankai_quote_discount_label( $discount_in ),
		'base'           => $base,
		'tax_rate'       => $rate,
		'tax_label'      => mankai_quote_tax_label(),
		'tax'            => $tax,
		'total'          => $total,
		'deposit'        => $deposit,
		'deposit_tax'    => $deposit_tax,
		'deposit_total'  => $deposit_total,
		'balance'        => mankai_quote_round_money( $total - $deposit_total ),
	);
}

/**
 * Store a quote's total (`total_price`) from its current fields, so every
 * reader of that meta (lists, emails, cards, dashboards) shows what it bills.
 *
 * @param int $quote_id Quote post ID.
 * @return float The stored total.
 */
function mankai_quote_store_total( $quote_id ) {
	$quote = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return 0.0;
	}
	$totals = mankai_quote_totals( $quote );
	update_post_meta( (int) $quote['id'], 'mankai_total_price', $totals['total'] );
	return $totals['total'];
}
