<?php
/**
 * Stateless invoice sales-tax math (PHPUnit-friendly; used by sales-tax.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/money-core.php';

/**
 * Clamp global rate percent to 0–100.
 *
 * @param float $pct Raw percent.
 * @return float
 */
function mankai_portal_invoice_tax_math_clamp_rate_percent( $pct ) {
	$pct = (float) $pct;
	if ( $pct < 0 ) {
		return 0.0;
	}
	if ( $pct > 100 ) {
		return 100.0;
	}
	return $pct;
}

/**
 * Decimal rate (0–1) from percent, same as sales-tax compute.
 *
 * @param float $pct Percent 0–100 (clamped).
 * @return float
 */
function mankai_portal_invoice_tax_math_rate_decimal_from_percent( $pct ) {
	$pct = mankai_portal_invoice_tax_math_clamp_rate_percent( $pct );
	return $pct / 100.0;
}

/**
 * Whether a line row participates in sales tax.
 *
 * Per-line exclusions are disabled: when entity + global rate apply, every positive line is taxed.
 *
 * @param array<string,mixed> $row Normalized or raw line row (unused; kept for call compatibility).
 * @return bool
 */
function mankai_portal_invoice_tax_math_parse_line_taxable_from_row( array $row ) {
	return true;
}

/**
 * Per-line tax amounts for one row.
 *
 * @param float $pre            Pre-tax line amount (> 0).
 * @param float $rate_percent   Global rate 0–100 (clamped inside).
 * @param bool  $line_taxable   Line participates in tax.
 * @param bool  $entity_on      Entity + global rate gate (mankai_portal_entity_sales_tax_enabled + rate > 0 handled by caller via $entity_on).
 * @return array{tax_amount:float,tax_rate_applied:float}
 */
function mankai_portal_invoice_tax_math_compute_line_tax( $pre, $rate_percent, $line_taxable, $entity_on ) {
	$pre          = (float) $pre;
	$pct_clamped  = mankai_portal_invoice_tax_math_clamp_rate_percent( $rate_percent );
	$rate_dec     = $pct_clamped / 100.0;
	$line_taxable = (bool) $line_taxable;
	$entity_on    = (bool) $entity_on;

	if ( ! $entity_on || $rate_dec <= 0.0 || ! $line_taxable || $pre <= 0 ) {
		return array(
			'tax_amount'       => 0.0,
			'tax_rate_applied' => 0.0,
		);
	}

	$tax = $pre * $rate_dec;
	return array(
		'tax_amount'       => mankai_portal_round_money( $tax ),
		'tax_rate_applied' => mankai_portal_round_money( $pct_clamped ),
	);
}

/**
 * Aggregate subtotal (pre-tax), tax sum, grand total for normalized line rows.
 *
 * @param array<int, array<string,mixed>> $normalized_rows Rows with positive amount; tax per line rounded like production.
 * @param float                           $rate_percent    Global rate 0–100.
 * @param bool                            $entity_on       Entity toggle + non-zero rate (same meaning as mankai_portal_entity_sales_tax_enabled && rate).
 * @return array{subtotal_pre_tax:float,tax_total:float,grand_total:float}
 */
function mankai_portal_invoice_tax_math_totals( array $normalized_rows, $rate_percent, $entity_on ) {
	$subtotal  = 0.0;
	$tax_total = 0.0;
	foreach ( $normalized_rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$pre = isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
		if ( $pre <= 0 ) {
			continue;
		}
		$subtotal  += $pre;
		$taxable    = mankai_portal_invoice_tax_math_parse_line_taxable_from_row( $row );
		$comp       = mankai_portal_invoice_tax_math_compute_line_tax( $pre, $rate_percent, $taxable, $entity_on );
		$tax_total += $comp['tax_amount'];
	}
	$tax_total = mankai_portal_round_money( $tax_total );
	$grand     = mankai_portal_round_money( $subtotal + $tax_total );
	return array(
		'subtotal_pre_tax' => mankai_portal_round_money( $subtotal ),
		'tax_total'        => $tax_total,
		'grand_total'      => $grand,
	);
}

/**
 * Billable total for standalone invoice CPT (total_amount pre-tax + finance + line tax sum).
 *
 * @param float $base_pre_tax Sum of line pre-tax amounts (total_amount meta).
 * @param float $finance      Finance charge amount.
 * @param float $line_tax_sum Sum of per-line tax (already rounded per line or summed then rounded).
 * @return float
 */
function mankai_portal_invoice_tax_math_billable_standalone_invoice( $base_pre_tax, $finance, $line_tax_sum ) {
	$sum = (float) $base_pre_tax + (float) $finance + (float) $line_tax_sum;
	return mankai_portal_round_money( $sum );
}
