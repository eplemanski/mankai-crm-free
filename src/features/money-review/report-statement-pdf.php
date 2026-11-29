<?php
/**
 * Monthly statement and quarterly summary PDFs: the stretch at a glance on the
 * cover, money in and out with where it went, what sold and how clients paid,
 * then every payment and every expense, each with its total. Built with the
 * branded report kit (src/shared/report-pdf.php) and the review's sections
 * (report-review-pdf.php).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The whole statement.
 *
 * @param array<string,mixed> $period From mankai_portal_money_review_report_period() (month or quarter).
 * @return string PDF bytes ('' when Dompdf isn't available).
 */
function mankai_portal_money_review_statement_pdf( array $period ) {
	$brand  = mankai_portal_report_pdf_brand();
	$f      = mankai_portal_money_review_period_figures( $period );
	$kicker = 'quarter' === $period['kind'] ? __( 'Quarterly summary', 'mankai-crm' ) : __( 'Monthly statement', 'mankai-crm' );
	$n      = 0;
	$body   = mankai_portal_money_review_statement_cover( $brand, $period, $f, $kicker )
		. mankai_portal_money_review_pdf_in_out( ++$n, $f )
		. mankai_portal_money_review_pdf_costs( ++$n, $f );
	if ( ! empty( $f['types'] ) ) {
		$body .= mankai_portal_money_review_pdf_selling( ++$n, $f );
	}
	if ( ! empty( $f['methods'] ) ) {
		$body .= mankai_portal_money_review_pdf_methods( ++$n, $f );
	}
	$body .= mankai_portal_money_review_pdf_payment_list( ++$n, $f, false )
		. mankai_portal_money_review_pdf_expense_list( ++$n, $f, false );
	$html  = mankai_portal_report_pdf_document( $brand, $kicker . ' · ' . $period['title'], $body, mankai_portal_money_review_pdf_foot( (string) $f['currency'] ) );
	return mankai_portal_report_pdf_render( $html, $brand['name'] . ' · ' . $kicker . ' · ' . $period['title'] );
}

/**
 * The statement's cover.
 *
 * @param array<string,mixed> $brand  From mankai_portal_report_pdf_brand().
 * @param array<string,mixed> $period Report period.
 * @param array<string,mixed> $f      From mankai_portal_money_review_period().
 * @param string              $kicker Line above the title.
 * @return string
 */
function mankai_portal_money_review_statement_cover( array $brand, array $period, array $f, $kicker ) {
	$cur   = (string) $f['currency'];
	$in    = (float) $f['in']['total'];
	$count = (int) $f['in']['count'];
	$recap = mankai_portal_money_review_recap( $f );
	$stats = array(
		array(
			'value' => mankai_portal_money_review_money( $in, $cur ),
			'label' => __( 'Money in', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['out']['total'], $cur ),
			'label' => __( 'Money out', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['kept'], $cur ),
			'label' => _x( 'Kept', 'money kept after expenses', 'mankai-crm' ),
			'down'  => (float) $f['kept'] < 0,
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['tax'], $cur ),
			'label' => __( 'Sales tax collected', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( $count ),
			'label' => _n( 'Payment', 'Payments', $count, 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( $count > 0 ? $in / $count : 0, $cur ),
			'label' => __( 'Average payment', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $f['out']['count'] ),
			'label' => _n( 'Expense', 'Expenses', (int) $f['out']['count'], 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['refunded'], $cur ),
			'label' => __( 'Refunded', 'mankai-crm' ),
		),
	);
	return mankai_portal_report_pdf_cover(
		$brand,
		$kicker,
		(string) $period['title'],
		mankai_portal_report_pdf_dates( (string) $period['start'], (string) $period['end'] ),
		esc_html( $recap[0] ) . '<b>' . esc_html( $recap[1] ) . '</b>.',
		mankai_portal_report_pdf_stats( $stats )
	);
}

/**
 * Every payment in the stretch, oldest first, with its total. Payments in
 * another currency are listed in their own money and left out of the total.
 *
 * @param int                 $n        Number.
 * @param array<string,mixed> $f        From mankai_portal_money_review_period().
 * @param bool                $new_page Start on a new page.
 * @return string
 */
function mankai_portal_money_review_pdf_payment_list( $n, array $f, $new_page ) {
	$cur      = (string) $f['currency'];
	$payments = mankai_portal_money_review_sorted( (array) $f['payments'] );
	$refunds  = (float) $f['refunded'] > 0;
	$rows     = array();
	foreach ( $payments as $p ) {
		$row = array( mankai_portal_deck_day( (string) $p['date'], 'M j' ), '' !== (string) $p['client_name'] ? (string) $p['client_name'] : '-', (string) $p['type'], mankai_portal_money_review_method_label( (string) $p['method'] ) );
		if ( $refunds ) {
			$row[] = (float) $p['refunded'] > 0 ? mankai_portal_money_review_exact( (float) $p['refunded'], (string) $p['cur'] ) : '';
		}
		$row[]  = mankai_portal_money_review_exact( (float) $p['net'], (string) $p['cur'] );
		$rows[] = $row;
	}
	$heads   = array( __( 'Date', 'mankai-crm' ), __( 'Client', 'mankai-crm' ), __( 'For', 'mankai-crm' ), __( 'Method', 'mankai-crm' ) );
	$classes = array( 'muted', '', '', 'muted' );
	$total   = array( __( 'Total', 'mankai-crm' ), '', '', '' );
	if ( $refunds ) {
		$heads[]   = __( 'Refunded', 'mankai-crm' );
		$classes[] = 'num';
		$total[]   = mankai_portal_money_review_exact( (float) $f['refunded'], $cur );
	}
	$heads[]   = __( 'Amount', 'mankai-crm' );
	$classes[] = 'num';
	$total[]   = mankai_portal_money_review_exact( (float) $f['in']['total'], $cur );
	$count     = count( $payments );
	return mankai_portal_report_pdf_section(
		$n,
		__( 'Every payment', 'mankai-crm' ),
		/* translators: 1: number of payments, 2: money */
		sprintf( _n( '%1$s payment came to %2$s', '%1$s payments came to %2$s', $count, 'mankai-crm' ), number_format_i18n( $count ), mankai_portal_money_review_exact( (float) $f['in']['total'], $cur ) ),
		$count > 0 ? __( 'Amounts are what you kept after any refund.', 'mankai-crm' ) : __( 'No payments came in on these dates.', 'mankai-crm' ),
		$count > 0 ? mankai_portal_report_pdf_table( $heads, $rows, $classes, $total, true ) : '',
		$new_page,
		true
	);
}

/**
 * Every expense in the stretch, oldest first, with its total.
 *
 * @param int                 $n        Number.
 * @param array<string,mixed> $f        From mankai_portal_money_review_period().
 * @param bool                $new_page Start on a new page.
 * @return string
 */
function mankai_portal_money_review_pdf_expense_list( $n, array $f, $new_page ) {
	$cur      = (string) $f['currency'];
	$expenses = mankai_portal_money_review_sorted( (array) $f['expense_rows'] );
	$rows     = array();
	foreach ( $expenses as $e ) {
		$what   = trim( (string) $e['title'] );
		$rows[] = array( mankai_portal_deck_day( (string) $e['date'], 'M j' ), mankai_portal_money_review_category_key( $e )[1], '' === $what ? '-' : $what, mankai_portal_money_review_exact( (float) $e['amount'], (string) $e['cur'] ) );
	}
	$count = count( $expenses );
	return mankai_portal_report_pdf_section(
		$n,
		__( 'Every expense', 'mankai-crm' ),
		/* translators: 1: number of expenses, 2: money */
		sprintf( _n( '%1$s expense came to %2$s', '%1$s expenses came to %2$s', $count, 'mankai-crm' ), number_format_i18n( $count ), mankai_portal_money_review_exact( (float) $f['out']['total'], $cur ) ),
		$count > 0 ? '' : __( 'No expenses are recorded for these dates.', 'mankai-crm' ),
		$count > 0 ? mankai_portal_report_pdf_table( array( __( 'Date', 'mankai-crm' ), __( 'Category', 'mankai-crm' ), __( 'What', 'mankai-crm' ), __( 'Amount', 'mankai-crm' ) ), $rows, array( 'muted', '', '', 'num' ), array( __( 'Total', 'mankai-crm' ), '', '', mankai_portal_money_review_exact( (float) $f['out']['total'], $cur ) ), true ) : '',
		$new_page,
		true
	);
}
