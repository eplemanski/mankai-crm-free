<?php
/**
 * Money review PDF: the page's walk-through for one range as a branded
 * presentation (src/shared/report-pdf.php): a cover with the recap and the big
 * numbers, one numbered section per finding, and the step-by-step table at
 * the back.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The whole PDF.
 *
 * @param array<string,mixed> $s From mankai_portal_money_review_summary().
 * @return string PDF bytes ('' when Dompdf isn't available).
 */
function mankai_portal_money_review_review_pdf( array $s ) {
	$brand = mankai_portal_report_pdf_brand();
	$n     = 0;
	$body  = mankai_portal_money_review_pdf_cover( $brand, $s )
		. mankai_portal_money_review_pdf_in( ++$n, $s )
		. mankai_portal_money_review_pdf_in_out( ++$n, $s )
		. mankai_portal_money_review_pdf_costs( ++$n, $s );
	foreach ( array(
		'types'   => 'mankai_portal_money_review_pdf_selling',
		'clients' => 'mankai_portal_money_review_pdf_clients',
		'methods' => 'mankai_portal_money_review_pdf_methods',
	) as $key => $section ) {
		if ( ! empty( $s[ $key ] ) ) {
			$body .= call_user_func( $section, ++$n, $s );
		}
	}
	$body .= mankai_portal_money_review_pdf_owed( ++$n, $s );
	if ( ! empty( $s['coupons'] ) || (float) $s['gift']['sold'] > 0 || (float) $s['gift']['balance'] > 0 ) {
		$body .= mankai_portal_money_review_pdf_credit( ++$n, $s );
	}
	if ( (int) $s['funnel']['inquiries'] > 0 || ! empty( $s['funnel']['visitors'] ) ) {
		$body .= mankai_portal_money_review_pdf_funnel( ++$n, $s );
	}
	$body .= mankai_portal_money_review_pdf_steps( ++$n, $s );
	$html  = mankai_portal_report_pdf_document( $brand, __( 'Money review', 'mankai-crm' ), $body, mankai_portal_money_review_pdf_foot( (string) $s['currency'] ) );
	return mankai_portal_report_pdf_render( $html, $brand['name'] . ' · ' . __( 'Money review', 'mankai-crm' ) );
}

/**
 * The last line of every money report: where the numbers come from.
 *
 * @param string $cur Site currency.
 * @return string
 */
function mankai_portal_money_review_pdf_foot( $cur ) {
	/* translators: 1: site address, 2: currency code */
	return sprintf( __( 'Made from the payments and expenses recorded in Mankai on %1$s. Amounts are in %2$s; money in other currencies is listed in the CSV. This is a record of your numbers, not tax advice.', 'mankai-crm' ), (string) wp_parse_url( home_url(), PHP_URL_HOST ), $cur );
}

/**
 * The cover: dates, the recap line, eight numbers.
 *
 * @param array<string,mixed> $brand From mankai_portal_report_pdf_brand().
 * @param array<string,mixed> $s     Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_cover( array $brand, array $s ) {
	$cur    = (string) $s['currency'];
	$in     = (float) $s['in']['total'];
	$change = $s['change'];
	$words  = mankai_portal_money_review_period_words( (int) $s['range']['days'] );
	$recap  = mankai_portal_money_review_recap( $s );
	$owed   = (array) $s['owed'];
	$count  = (int) $s['in']['count'];
	$stats  = array(
		array(
			'value' => mankai_portal_money_review_money( $in, $cur ),
			'label' => __( 'Money in', 'mankai-crm' ),
			'note'  => null === $change ? '' : mankai_portal_money_review_change_line( $change, (int) $s['range']['days'] ),
			'down'  => null !== $change && $change < 0,
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $s['out']['total'], $cur ),
			'label' => __( 'Money out', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $s['kept'], $cur ),
			'label' => _x( 'Kept', 'money kept after expenses', 'mankai-crm' ),
			/* translators: %d: percent of money in that was kept */
			'note'  => $in > 0 && (float) $s['kept'] > 0 ? sprintf( __( '%d%% of money in', 'mankai-crm' ), (int) round( 100 * (float) $s['kept'] / $in ) ) : '',
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $owed['total'], $cur ),
			'label' => __( 'Still owed', 'mankai-crm' ),
			/* translators: %s: late money */
			'note'  => (float) $owed['late'] > 0 ? sprintf( __( '%s of it late', 'mankai-crm' ), mankai_portal_money_review_money( (float) $owed['late'], $cur ) ) : '',
			'down'  => (float) $owed['late'] > 0,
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
			'value' => mankai_portal_money_review_money( (float) $s['tax'], $cur ),
			'label' => __( 'Sales tax collected', 'mankai-crm' ),
		),
		array(
			'value' => mankai_portal_money_review_money( (float) $s['refunded'], $cur ),
			'label' => __( 'Refunded', 'mankai-crm' ),
		),
	);
	$tail   = (float) $owed['total'] > 0
		/* translators: %s: money still owed */
		? ' ' . sprintf( __( '%s is still to come in.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $owed['total'], $cur ) )
		: '';
	return mankai_portal_report_pdf_cover(
		$brand,
		__( 'Money review', 'mankai-crm' ),
		/* translators: %s: e.g. "in the last 12 months" */
		sprintf( __( 'Your money %s', 'mankai-crm' ), $words['period'] ),
		mankai_portal_report_pdf_dates( (string) $s['range']['start'], (string) $s['range']['end'] ),
		esc_html( $recap[0] ) . '<b>' . esc_html( $recap[1] ) . '</b>.' . esc_html( $tail ),
		mankai_portal_report_pdf_stats( $stats )
	);
}

/**
 * Chart columns for the PDF: money in (and out) per step, amounts over the bars.
 *
 * @param array<string,mixed> $f     Figures with series, unit and currency.
 * @param bool                $pairs Money out beside money in.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_pdf_cols( array $f, $pairs ) {
	$series = (array) $f['series'];
	$every  = count( $series ) > 14 ? 7 : 1;
	$last   = count( $series ) - 1;
	$cols   = array();
	foreach ( array_values( $series ) as $i => $step ) {
		$bars = array(
			array(
				'value' => (float) $step['in'],
				'tone'  => 'in',
				'text'  => (float) $step['in'] > 0 ? mankai_portal_money_review_tick( (float) $step['in'] ) : '',
			),
		);
		if ( $pairs ) {
			$bars[] = array(
				'value' => (float) $step['out'],
				'tone'  => 'out',
				'text'  => (float) $step['out'] > 0 ? mankai_portal_money_review_tick( (float) $step['out'] ) : '',
			);
		}
		$cols[] = array(
			// A label in the last few narrow columns would run off the page.
			'label' => 'month' === $f['unit'] ? mankai_portal_deck_day( $step['start'], 'M' ) : ( 0 === $i % $every && ( 1 === $every || $i <= $last - 3 ) ? mankai_portal_deck_day( $step['start'], 'M j' ) : '' ),
			'bars'  => $bars,
		);
	}
	return $cols;
}

/**
 * Section: money in.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_in( $n, array $s ) {
	$cur  = (string) $s['currency'];
	$in   = (float) $s['in']['total'];
	$days = (int) $s['range']['days'];
	$line = 30 === $days
		/* translators: %s: average money in a week */
		? sprintf( __( "That's about %s a week.", 'mankai-crm' ), mankai_portal_money_review_money( $in / ( 30 / 7 ), $cur ) )
		/* translators: %s: average money in a month */
		: sprintf( __( "That's about %s a month.", 'mankai-crm' ), mankai_portal_money_review_money( $in / ( 365 === $days ? 12 : 3 ), $cur ) );
	$best = mankai_portal_money_review_best( (array) $s['series'] );
	if ( $best && 'month' === $s['unit'] && $s['in']['count'] > 1 ) {
		/* translators: %s: month name */
		$line .= ' ' . sprintf( __( '%s was your best month.', 'mankai-crm' ), mankai_portal_money_review_step_name( $best, 'month' ) );
	}
	$line = trim( $line . ' ' . mankai_portal_money_review_change_line( $s['change'], $days ) . ' ' . mankai_portal_money_review_other_line( (array) $s['in']['other'] ) );
	/* translators: %s: money taken in */
	return mankai_portal_report_pdf_section( $n, __( 'Money in', 'mankai-crm' ), sprintf( __( 'You took in %s', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ) ), $line, mankai_portal_report_pdf_chart( mankai_portal_money_review_pdf_cols( $s, false ) ) );
}

/**
 * Section: in and out, and where the money went.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_in_out( $n, array $f ) {
	$cur  = (string) $f['currency'];
	$in   = (float) $f['in']['total'];
	$out  = (float) $f['out']['total'];
	$kept = round( $in - $out, 2 );
	$head = $kept >= 0
		/* translators: %s: money kept after expenses */
		? sprintf( __( 'You kept %s after expenses', 'mankai-crm' ), mankai_portal_money_review_money( $kept, $cur ) )
		/* translators: %s: how much more went out than came in */
		: sprintf( __( 'You spent %s more than came in', 'mankai-crm' ), mankai_portal_money_review_money( -$kept, $cur ) );
	/* translators: 1: money in, 2: money out */
	$line = sprintf( __( '%1$s came in and %2$s went out.', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ), mankai_portal_money_review_money( $out, $cur ) ) . mankai_portal_money_review_deduction_sentences( $f );
	$body = mankai_portal_report_pdf_chart(
		mankai_portal_money_review_pdf_cols( $f, true ),
		array(
			'in'  => __( 'Money in', 'mankai-crm' ),
			'out' => __( 'Money out', 'mankai-crm' ),
		)
	);
	return mankai_portal_report_pdf_section( $n, __( 'In and out', 'mankai-crm' ), $head, $line, $body );
}

/**
 * Section: where the money went, by category (the totals a tax form asks for).
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_costs( $n, array $f ) {
	$cur  = (string) $f['currency'];
	$cats = (array) $f['categories'];
	$head = $cats
		/* translators: 1: money out, 2: biggest category */
		? sprintf( __( '%1$s went out, most of it on %2$s', 'mankai-crm' ), mankai_portal_money_review_money( (float) $f['out']['total'], $cur ), (string) $cats[0]['label'] )
		: __( 'No expenses were recorded', 'mankai-crm' );
	return mankai_portal_report_pdf_section( $n, __( 'Where the money went', 'mankai-crm' ), $head, $cats ? __( 'Each category adds up the expenses filed under it.', 'mankai-crm' ) : '', mankai_portal_money_review_pdf_categories( $f ) );
}

/**
 * Expenses by category as a table with a total ('' when there are none).
 *
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_categories( array $f ) {
	$cats = (array) $f['categories'];
	$out  = (float) $f['out']['total'];
	if ( ! $cats || $out <= 0 ) {
		return mankai_portal_report_pdf_note( __( 'No expenses are recorded for these dates. Add them under Money › Expenses to see what you really kept.', 'mankai-crm' ) );
	}
	$rows = array();
	foreach ( $cats as $cat ) {
		$rows[] = array( (string) $cat['label'], number_format_i18n( (int) $cat['count'] ), mankai_portal_money_review_exact( (float) $cat['total'], (string) $f['currency'] ), number_format_i18n( round( 100 * (float) $cat['total'] / $out ) ) . '%', array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $cat['total'] / (float) $cats[0]['total'], 'red' ) ) );
	}
	return mankai_portal_report_pdf_table(
		array( __( 'Category', 'mankai-crm' ), __( 'Expenses', 'mankai-crm' ), __( 'Amount', 'mankai-crm' ), _x( 'Share', 'table column: share of the total', 'mankai-crm' ), '' ),
		$rows,
		array( '', 'num', 'num', 'num', 'bar' ),
		array( __( 'Total', 'mankai-crm' ), number_format_i18n( (int) $f['out']['count'] ), mankai_portal_money_review_exact( $out, (string) $f['currency'] ), '', '' )
	);
}

/**
 * Section: what's selling.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_selling( $n, array $f ) {
	$cur   = (string) $f['currency'];
	$types = (array) $f['types'];
	$in    = max( 0.01, (float) $f['in']['total'] );
	$lead  = mankai_portal_money_review_best_seller( $types );
	$rows  = array();
	foreach ( $types as $type ) {
		$rows[] = array( (string) $type['label'], (int) $type['sessions'] > 0 ? number_format_i18n( (int) $type['sessions'] ) : '', number_format_i18n( (int) $type['count'] ), mankai_portal_money_review_exact( (float) $type['total'], $cur ), number_format_i18n( round( 100 * (float) $type['total'] / $in ) ) . '%', array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $type['total'] / max( 0.01, (float) $types[0]['total'] ), 'teal' ) ) );
	}
	return mankai_portal_report_pdf_section(
		$n,
		__( "What's selling", 'mankai-crm' ),
		/* translators: 1: session type or "Print orders", 2: money */
		sprintf( __( '%1$s brought in %2$s', 'mankai-crm' ), (string) $lead['label'], mankai_portal_money_review_money( (float) $lead['total'], $cur ) ),
		mankai_portal_money_review_selling_line( $f, $lead ),
		mankai_portal_report_pdf_table( array( __( 'What it paid for', 'mankai-crm' ), __( 'Sessions', 'mankai-crm' ), __( 'Payments', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), _x( 'Share', 'table column: share of the total', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'num', 'num', 'bar' ) )
	);
}

/**
 * Section: who's paying (the top ten).
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_clients( $n, array $s ) {
	$cur     = (string) $s['currency'];
	$clients = array_slice( (array) $s['clients'], 0, 10 );
	$rows    = array();
	foreach ( $clients as $client ) {
		$rows[] = array( (string) $client['label'], number_format_i18n( (int) $client['count'] ), mankai_portal_money_review_exact( (float) $client['total'], $cur ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $client['total'] / max( 0.01, (float) $clients[0]['total'] ) ) ) );
	}
	$count = (int) $s['returning']['clients'];
	$back  = (int) $s['returning']['returning'];
	return mankai_portal_report_pdf_section(
		$n,
		__( "Who's paying", 'mankai-crm' ),
		/* translators: %s: number of clients */
		sprintf( _n( '%s client paid you', '%s clients paid you', $count, 'mankai-crm' ), number_format_i18n( $count ) ),
		/* translators: %s: number of clients who had paid before */
		$back > 0 ? sprintf( _n( '%s of them had paid you before.', '%s of them had paid you before.', $back, 'mankai-crm' ), number_format_i18n( $back ) ) : '',
		mankai_portal_report_pdf_table( array( __( 'Client', 'mankai-crm' ), __( 'Payments', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) )
	);
}

/**
 * Section: how clients pay, refunds and sales tax.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_methods( $n, array $f ) {
	$cur     = (string) $f['currency'];
	$methods = (array) $f['methods'];
	$in      = max( 0.01, (float) $f['in']['total'] );
	$rows    = array();
	foreach ( $methods as $method ) {
		$rows[] = array( (string) $method['label'], number_format_i18n( (int) $method['count'] ), mankai_portal_money_review_exact( (float) $method['total'], $cur ), number_format_i18n( round( 100 * (float) $method['total'] / $in ) ) . '%', array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $method['total'] / max( 0.01, (float) $methods[0]['total'] ), 'green' ) ) );
	}
	$line = (float) $f['refunded'] > 0
		/* translators: 1: money refunded, 2: number of payments */
		? sprintf( _n( 'You refunded %1$s on %2$s payment.', 'You refunded %1$s on %2$s payments.', (int) $f['refund_count'], 'mankai-crm' ), mankai_portal_money_review_exact( (float) $f['refunded'], $cur ), number_format_i18n( (int) $f['refund_count'] ) )
		: __( 'No refunds in these dates.', 'mankai-crm' );
	if ( (float) $f['tax'] > 0 ) {
		/* translators: %s: sales tax collected */
		$line .= ' ' . sprintf( __( 'Sales tax collected: %s.', 'mankai-crm' ), mankai_portal_money_review_exact( (float) $f['tax'], $cur ) );
	}
	return mankai_portal_report_pdf_section(
		$n,
		__( 'How clients pay', 'mankai-crm' ),
		/* translators: 1: payment method, 2: its share */
		sprintf( __( '%1$s brought in %2$s of it', 'mankai-crm' ), (string) $methods[0]['label'], number_format_i18n( round( 100 * (float) $methods[0]['total'] / $in ) ) . '%' ),
		$line,
		mankai_portal_report_pdf_table( array( __( 'Method', 'mankai-crm' ), __( 'Payments', 'mankai-crm' ), __( 'Money in', 'mankai-crm' ), _x( 'Share', 'table column: share of the total', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'num', 'bar' ) )
	);
}
