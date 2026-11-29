<?php
/**
 * Year-end summary PDF: a year of the studio's money on one cover (payments,
 * refunds, sales tax, expenses, what was kept), then month by month, what sold,
 * where the money went by category, how clients paid, sales tax by month, gift
 * cards and the top clients, with every expense and every payment at the back.
 * The kind of summary an accountant asks for at tax time; it records numbers,
 * it doesn't give tax advice.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The whole summary.
 *
 * @param array<string,mixed> $period From mankai_portal_money_review_report_period() (year).
 * @return string PDF bytes ('' when Dompdf isn't available).
 */
function mankai_portal_money_review_year_pdf( array $period ) {
	$today  = mankai_portal_money_review_today();
	$so_far = $period['end'] > $today;
	if ( $so_far ) {
		$period['end'] = max( (string) $period['start'], $today );
	}
	$brand = mankai_portal_report_pdf_brand();
	$f     = mankai_portal_money_review_period_figures( $period );
	$n     = 0;
	$body  = mankai_portal_money_review_year_cover( $brand, $period, $f, $so_far )
		. mankai_portal_money_review_year_chart( ++$n, $f )
		. mankai_portal_money_review_year_table( ++$n, $f );
	if ( ! empty( $f['types'] ) ) {
		$body .= mankai_portal_money_review_pdf_selling( ++$n, $f );
	}
	$body .= mankai_portal_money_review_pdf_costs( ++$n, $f );
	$body .= mankai_portal_money_review_pdf_deductions( $n, $f );
	if ( ! empty( $f['methods'] ) ) {
		$body .= mankai_portal_money_review_pdf_methods( ++$n, $f );
	}
	$body .= mankai_portal_money_review_year_extras( $n, $f );
	$body .= mankai_portal_money_review_pdf_expense_list( ++$n, $f, true )
		. mankai_portal_money_review_pdf_payment_list( ++$n, $f, false );
	$body .= mankai_portal_money_review_pdf_deduction_logs( $n, $f );
	/* translators: %s: year */
	$title = sprintf( __( 'Year-end summary %s', 'mankai-crm' ), $period['title'] );
	$html  = mankai_portal_report_pdf_document( $brand, $title, $body, mankai_portal_money_review_pdf_foot( (string) $f['currency'] ) );
	return mankai_portal_report_pdf_render( $html, $brand['name'] . ' · ' . $title );
}

/**
 * The cover: the year's eight numbers.
 *
 * @param array<string,mixed> $brand  From mankai_portal_report_pdf_brand().
 * @param array<string,mixed> $period Report period.
 * @param array<string,mixed> $f      From mankai_portal_money_review_period().
 * @param bool                $so_far The year isn't over yet.
 * @return string
 */
function mankai_portal_money_review_year_cover( array $brand, array $period, array $f, $so_far ) {
	$cur     = (string) $f['currency'];
	$recap   = mankai_portal_money_review_recap( $f );
	$clients = mankai_portal_money_review_group( $f['paid'], 'net', $cur, 'mankai_portal_money_review_client_key' );
	$stats   = array(
		array(
			'value' => mankai_portal_money_review_money( (float) $f['gross'], $cur ),
			'label' => __( 'Payments received', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['refunded'], $cur ),
			'label' => __( 'Refunded', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['in']['total'], $cur ),
			'label' => __( 'Money in after refunds', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['tax'], $cur ),
			'label' => __( 'Sales tax collected', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['out']['total'], $cur ),
			'label' => __( 'Expenses', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $f['kept'], $cur ),
			'label' => _x( 'Kept', 'money kept after expenses', 'mankai-crm' ),
			'down'  => (float) $f['kept'] < 0,
		),
		array(
			'value' => number_format_i18n( (int) $f['in']['count'] ),
			'label' => _n( 'Payment', 'Payments', (int) $f['in']['count'], 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( count( $clients ) ),
			'label' => _n( 'Client who paid', 'Clients who paid', count( $clients ), 'mankai-crm' ),
		),
	);
	return mankai_portal_report_pdf_cover(
		$brand,
		__( 'Year-end summary', 'mankai-crm' ),
		/* translators: %s: year */
		$so_far ? sprintf( __( '%s so far', 'mankai-crm' ), $period['title'] ) : sprintf( __( '%s in numbers', 'mankai-crm' ), $period['title'] ),
		mankai_portal_report_pdf_dates( (string) $period['start'], (string) $period['end'] ),
		esc_html( $recap[0] ) . '<b>' . esc_html( $recap[1] ) . '</b>.',
		mankai_portal_report_pdf_stats( $stats )
	);
}

/**
 * Section: money in and out, month by month, as a chart.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return string
 */
function mankai_portal_money_review_year_chart( $n, array $f ) {
	$cur    = (string) $f['currency'];
	$months = mankai_portal_money_review_months( $f );
	$best   = mankai_portal_money_review_best( $months );
	$chart  = mankai_portal_report_pdf_chart(
		mankai_portal_money_review_pdf_cols(
			array(
				'series' => $months,
				'unit'   => 'month',
			),
			true
		),
		array(
			'in'  => __( 'Money in', 'mankai-crm' ),
			'out' => __( 'Money out', 'mankai-crm' ),
		)
	);
	return mankai_portal_report_pdf_section(
		$n,
		__( 'Month by month', 'mankai-crm' ),
		$best
			/* translators: 1: month name, 2: money in that month */
			? sprintf( __( '%1$s was your best month, with %2$s in', 'mankai-crm' ), mankai_portal_deck_day( $best['start'], 'F' ), mankai_portal_money_review_money( (float) $best['in'], $cur ) )
			: __( 'Month by month', 'mankai-crm' ),
		/* translators: 1: money in, 2: money out */
		sprintf( __( '%1$s came in and %2$s went out.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $f['in']['total'], $cur ), mankai_portal_money_review_money( (float) $f['out']['total'], $cur ) ),
		$chart
	);
}

/**
 * Section: each month in numbers, with the sales tax collected in it.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return string
 */
function mankai_portal_money_review_year_table( $n, array $f ) {
	$cur  = (string) $f['currency'];
	$rows = array();
	foreach ( mankai_portal_money_review_months( $f ) as $m ) {
		$tax    = mankai_portal_money_review_sum( mankai_portal_money_review_between( $f['paid'], $m['start'], $m['end'] ), 'tax', $cur )['total'];
		$rows[] = array( mankai_portal_deck_day( $m['start'], 'F' ), mankai_portal_money_review_exact( (float) $m['in'], $cur ), mankai_portal_money_review_exact( (float) $m['out'], $cur ), mankai_portal_money_review_exact( round( (float) $m['in'] - (float) $m['out'], 2 ), $cur ), mankai_portal_money_review_exact( $tax, $cur ) );
	}
	return mankai_portal_report_pdf_section(
		$n,
		__( 'The numbers by month', 'mankai-crm' ),
		(float) $f['tax'] > 0
			/* translators: %s: sales tax collected in the year */
			? sprintf( __( 'You collected %s in sales tax', 'mankai-crm' ), mankai_portal_money_review_exact( (float) $f['tax'], $cur ) )
			: __( 'Every month in numbers', 'mankai-crm' ),
		__( 'Money in is what you kept after refunds. Sales tax is the part of it you collected for the tax office.', 'mankai-crm' ),
		mankai_portal_report_pdf_table(
			array( __( 'Month', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), __( 'Money out', 'mankai-crm' ), _x( 'Kept', 'money kept after expenses', 'mankai-crm' ), __( 'Sales tax', 'mankai-crm' ) ),
			$rows,
			array( '', 'num', 'num', 'num', 'num' ),
			array( __( 'Total', 'mankai-crm' ), mankai_portal_money_review_exact( (float) $f['in']['total'], $cur ), mankai_portal_money_review_exact( (float) $f['out']['total'], $cur ), mankai_portal_money_review_exact( (float) $f['kept'], $cur ), mankai_portal_money_review_exact( (float) $f['tax'], $cur ) )
		)
	);
}

/**
 * Sections: gift cards and the top clients.
 *
 * @param int                 $n Last number used (moved on past these sections).
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return string
 */
function mankai_portal_money_review_year_extras( &$n, array $f ) {
	$cur  = (string) $f['currency'];
	$html = '';
	$gift = mankai_portal_money_review_gift( (string) $f['start'], (string) $f['end'], (array) $f['payments'], $cur );
	if ( $gift['sold'] > 0 || $gift['redeemed'] > 0 || $gift['balance'] > 0 ) {
		$stats = array(
			array(
				'value' => mankai_portal_money_review_money( (float) $gift['sold'], $cur ),
				'label' => __( 'Gift cards sold', 'mankai-crm' ),
			),
			array(
				'value' => mankai_portal_money_review_money( (float) $gift['redeemed'], $cur ),
				'label' => __( 'Spent from gift cards', 'mankai-crm' ),
			),
			array(
				'value' => mankai_portal_money_review_money( (float) $gift['balance'], $cur ),
				'label' => __( 'Still on gift cards today', 'mankai-crm' ),
			),
		);
		$html .= mankai_portal_report_pdf_section( ++$n, __( 'Gift cards', 'mankai-crm' ), __( 'Gift cards sold and spent', 'mankai-crm' ), __( 'Money in counts gift cards when clients spend them, not when they are bought.', 'mankai-crm' ), mankai_portal_report_pdf_stats( $stats ) );
	}
	$clients = array_slice( mankai_portal_money_review_group( $f['paid'], 'net', $cur, 'mankai_portal_money_review_client_key' ), 0, 10 );
	if ( $clients ) {
		$rows = array();
		foreach ( $clients as $client ) {
			$rows[] = array( (string) $client['label'], number_format_i18n( (int) $client['count'] ), mankai_portal_money_review_exact( (float) $client['total'], $cur ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $client['total'] / max( 0.01, (float) $clients[0]['total'] ) ) ) );
		}
		$head = count( $clients ) > 1
			/* translators: %s: number of clients */
			? sprintf( __( 'Your top %s clients', 'mankai-crm' ), number_format_i18n( count( $clients ) ) )
			: __( 'Your top client', 'mankai-crm' );
		$html .= mankai_portal_report_pdf_section( ++$n, __( 'Top clients', 'mankai-crm' ), $head, '', mankai_portal_report_pdf_table( array( __( 'Client', 'mankai-crm' ), __( 'Payments', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) ) );
	}
	return $html;
}
