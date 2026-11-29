<?php
/**
 * Money review CSV: any stretch of days (the page's range, a month, a quarter,
 * a year) as rows a spreadsheet or an accountant can use: the totals, every
 * payment, every expense, and month by month.
 * mankai_portal_report_csv_send() (src/shared/report-pdf.php) makes the cells safe.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The figures for a report period.
 *
 * @param array<string,mixed> $period From mankai_portal_money_review_report_period().
 * @return array<string,mixed> From mankai_portal_money_review_period().
 */
function mankai_portal_money_review_period_figures( array $period ) {
	return mankai_portal_money_review_period(
		mankai_portal_money_review_between( mankai_portal_money_review_payments(), $period['start'], $period['end'] ),
		mankai_portal_money_review_between( mankai_portal_money_review_expenses(), $period['start'], $period['end'] ),
		$period['start'],
		$period['end'],
		mankai_portal_money_review_currency()
	);
}

/**
 * Money in and out per calendar month in the stretch (whatever its length).
 *
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return array<int,array{start:string,end:string,in:float,out:float}>
 */
function mankai_portal_money_review_months( array $f ) {
	$buckets = array();
	$month   = substr( (string) $f['start'], 0, 7 ) . '-01';
	while ( $month <= $f['end'] ) {
		$buckets[] = array(
			'start' => max( (string) $f['start'], $month ),
			'end'   => min( (string) $f['end'], gmdate( 'Y-m-t', (int) strtotime( $month . ' 12:00:00 UTC' ) ) ),
		);
		$month     = gmdate( 'Y-m-d', (int) strtotime( $month . ' 12:00:00 UTC +1 month' ) );
	}
	return mankai_portal_money_review_series( $f['paid'], $f['expense_rows'], $buckets, (string) $f['currency'] );
}

/**
 * The rows: a title line, the totals, then every payment, every expense and
 * each month. Amounts are plain numbers (no symbols) so a spreadsheet adds them.
 *
 * @param array<string,mixed> $period From mankai_portal_money_review_report_period().
 * @return array<int,array<int,string|int|float>>
 */
function mankai_portal_money_review_csv_rows( array $period ) {
	$f    = mankai_portal_money_review_period_figures( $period );
	$cur  = (string) $f['currency'];
	$rows = array(
		array( __( 'Money review', 'mankai-crm' ), (string) $period['title'], (string) $period['start'], (string) $period['end'], $cur ),
		array(),
		array( __( 'Money in', 'mankai-crm' ), (float) $f['in']['total'] ),
		array( __( 'Refunded', 'mankai-crm' ), (float) $f['refunded'] ),
		array( __( 'Sales tax collected', 'mankai-crm' ), (float) $f['tax'] ),
		array( __( 'Money out', 'mankai-crm' ), (float) $f['out']['total'] ),
		array( _x( 'Kept', 'money kept after expenses', 'mankai-crm' ), (float) $f['kept'] ),
		array(),
		array( __( 'Payments', 'mankai-crm' ) ),
		array( __( 'Date', 'mankai-crm' ), __( 'Payment', 'mankai-crm' ), __( 'Client', 'mankai-crm' ), __( 'For', 'mankai-crm' ), __( 'Method', 'mankai-crm' ), __( 'Paid', 'mankai-crm' ), __( 'Refunded', 'mankai-crm' ), _x( 'Kept', 'money kept after expenses', 'mankai-crm' ), __( 'Sales tax', 'mankai-crm' ), __( 'Currency', 'mankai-crm' ) ),
	);
	foreach ( mankai_portal_money_review_sorted( $f['payments'] ) as $p ) {
		$rows[] = array( (string) $p['date'], (int) $p['id'], (string) $p['client_name'], (string) $p['type'], mankai_portal_money_review_method_label( (string) $p['method'] ), (float) $p['gross'], (float) $p['refunded'], (float) $p['net'], (float) $p['tax'], (string) $p['cur'] );
	}
	$rows[] = array();
	$rows[] = array( __( 'Expenses', 'mankai-crm' ) );
	$rows[] = array( __( 'Date', 'mankai-crm' ), __( 'Expense', 'mankai-crm' ), __( 'Category', 'mankai-crm' ), __( 'What', 'mankai-crm' ), __( 'Amount', 'mankai-crm' ), __( 'Currency', 'mankai-crm' ) );
	foreach ( mankai_portal_money_review_sorted( $f['expense_rows'] ) as $e ) {
		$cat    = mankai_portal_money_review_category_key( $e );
		$rows[] = array( (string) $e['date'], (int) $e['id'], $cat[1], (string) $e['title'], (float) $e['amount'], (string) $e['cur'] );
	}
	$rows[] = array();
	$rows[] = array( __( 'Month', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), __( 'Money out', 'mankai-crm' ), _x( 'Kept', 'money kept after expenses', 'mankai-crm' ) );
	foreach ( mankai_portal_money_review_months( $f ) as $m ) {
		$rows[] = array( substr( (string) $m['start'], 0, 7 ), (float) $m['in'], (float) $m['out'], round( (float) $m['in'] - (float) $m['out'], 2 ) );
	}
	return array_merge( $rows, mankai_portal_money_review_csv_deductions( $f ) );
}

/**
 * Rows oldest first (then by ID), the order a statement reads in.
 *
 * @param array<int,array<string,mixed>> $rows Rows with date and id.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_sorted( array $rows ) {
	usort(
		$rows,
		static function ( $a, $b ) {
			return $a['date'] !== $b['date'] ? strcmp( (string) $a['date'], (string) $b['date'] ) : (int) $a['id'] <=> (int) $b['id'];
		}
	);
	return $rows;
}
