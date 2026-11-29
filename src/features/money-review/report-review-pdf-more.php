<?php
/**
 * Money review PDF: the later sections (what's still owed, discounts and gift
 * cards, inquiry to booking) and the step-by-step table at the back. The cover
 * and the first sections: report-review-pdf.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Section: what's still owed right now, and the late invoices.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_owed( $n, array $s ) {
	$cur  = (string) $s['currency'];
	$owed = (array) $s['owed'];
	if ( (float) $owed['total'] <= 0 ) {
		return mankai_portal_report_pdf_section( $n, __( 'Still to come in', 'mankai-crm' ), __( 'Nothing is waiting to be paid', 'mankai-crm' ), __( 'Every invoice is paid up.', 'mankai-crm' ), '' );
	}
	$names = array(
		'not_due' => __( 'Not due yet', 'mankai-crm' ),
		'late_30' => __( 'Up to 30 days late', 'mankai-crm' ),
		'late_60' => __( '31 to 60 days late', 'mankai-crm' ),
		'late_61' => __( 'More than 60 days late', 'mankai-crm' ),
	);
	$max   = max( 0.01, max( array_column( $owed['buckets'], 'total' ) ) );
	$rows  = array();
	foreach ( $names as $key => $name ) {
		$bucket = $owed['buckets'][ $key ];
		$rows[] = array( $name, number_format_i18n( (int) $bucket['count'] ), mankai_portal_money_review_exact( (float) $bucket['total'], $cur ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (float) $bucket['total'] / $max, 'not_due' === $key ? 'amber' : 'red' ) ) );
	}
	$body = mankai_portal_report_pdf_table( array( __( 'How late', 'mankai-crm' ), __( 'Invoices', 'mankai-crm' ), __( 'Owed', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ), array( __( 'Total', 'mankai-crm' ), number_format_i18n( (int) $owed['count'] ), mankai_portal_money_review_exact( (float) $owed['total'], $cur ), '' ) );
	if ( $owed['late_list'] ) {
		$late = array();
		foreach ( array_slice( $owed['late_list'], 0, 12 ) as $invoice ) {
			$late[] = array( (string) $invoice['number'], (string) $invoice['client_name'], mankai_portal_deck_day( (string) $invoice['due'], 'M j, Y' ), number_format_i18n( (int) $invoice['days_late'] ), mankai_portal_money_review_exact( (float) $invoice['left'], $cur ) );
		}
		$body .= '<h3 class="rp-subhead">' . esc_html__( 'Late invoices', 'mankai-crm' ) . '</h3>' . mankai_portal_report_pdf_table( array( __( 'Invoice', 'mankai-crm' ), __( 'Client', 'mankai-crm' ), __( 'Was due', 'mankai-crm' ), __( 'Days late', 'mankai-crm' ), __( 'Left to pay', 'mankai-crm' ) ), $late, array( '', '', 'muted', 'num', 'num' ) );
	}
	$line = (float) $owed['late'] > 0
		/* translators: 1: late money, 2: number of invoices */
		? sprintf( _n( '%1$s of it is late, on %2$s invoice.', '%1$s of it is late, across %2$s invoices.', (int) $owed['late_count'], 'mankai-crm' ), mankai_portal_money_review_exact( (float) $owed['late'], $cur ), number_format_i18n( (int) $owed['late_count'] ) )
		: __( 'None of it is late.', 'mankai-crm' );
	/* translators: %s: money still owed */
	return mankai_portal_report_pdf_section( $n, __( 'Still to come in', 'mankai-crm' ), sprintf( __( '%s is still owed to you', 'mankai-crm' ), mankai_portal_money_review_money( (float) $owed['total'], $cur ) ), $line, $body );
}

/**
 * Section: coupons and gift cards.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_credit( $n, array $s ) {
	$cur     = (string) $s['currency'];
	$coupons = (array) $s['coupons'];
	$gift    = (array) $s['gift'];
	$body    = '';
	if ( $coupons ) {
		$rows = array();
		foreach ( array_slice( $coupons, 0, 12 ) as $coupon ) {
			$rows[] = array( (string) $coupon['code'], number_format_i18n( (int) $coupon['uses'] ), mankai_portal_money_review_exact( (float) $coupon['discount'], $cur ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (int) $coupon['uses'] / max( 1, (int) $coupons[0]['uses'] ), 'amber' ) ) );
		}
		$body .= mankai_portal_report_pdf_table( array( __( 'Coupon', 'mankai-crm' ), __( 'Uses', 'mankai-crm' ), __( 'Clients saved', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) );
	}
	$body .= mankai_portal_report_pdf_stats(
		array(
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
				'label' => __( 'Still on gift cards', 'mankai-crm' ),
			),
		)
	);
	$head  = $coupons
		/* translators: %s: money clients saved with coupons */
		? sprintf( __( 'Coupons saved clients %s', 'mankai-crm' ), mankai_portal_money_review_money( (float) $s['coupon_discount'], $cur ) )
		/* translators: %s: gift cards sold */
		: sprintf( __( 'You sold %s in gift cards', 'mankai-crm' ), mankai_portal_money_review_money( (float) $gift['sold'], $cur ) );
	$line = (float) $gift['balance'] > 0
		/* translators: %s: money still on gift cards */
		? sprintf( __( 'Clients still have %s on gift cards to spend with you.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $gift['balance'], $cur ) )
		: '';
	return mankai_portal_report_pdf_section( $n, __( 'Discounts and gift cards', 'mankai-crm' ), $head, $line, $body );
}

/**
 * Section: from inquiry (or visit) to booking.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_pdf_funnel( $n, array $s ) {
	$f     = (array) $s['funnel'];
	$steps = array();
	if ( ! empty( $f['visitors'] ) ) {
		$steps[] = array( __( 'Visited your site', 'mankai-crm' ), (int) $f['visitors'] );
	}
	$steps[] = array( __( 'Sent an inquiry', 'mankai-crm' ), (int) $f['inquiries'] );
	$steps[] = array( __( 'Got a quote', 'mankai-crm' ), (int) $f['quoted'] );
	$steps[] = array( __( 'Booked a session', 'mankai-crm' ), (int) $f['booked'] );
	$rows    = array();
	foreach ( $steps as $i => $step ) {
		$before = $i > 0 ? $steps[ $i - 1 ][1] : 0;
		$rows[] = array( $step[0], number_format_i18n( $step[1] ), ( $i > 0 && $before > 0 && $step[1] <= $before ) ? number_format_i18n( 100 * $step[1] / $before, 1 ) . '%' : '', array( 'html' => mankai_portal_report_pdf_bar( 100 * $step[1] / max( 1, $steps[0][1] ), count( $steps ) - 1 === $i ? 'green' : '' ) ) );
	}
	$cur  = (string) $s['currency'];
	$in   = (float) $s['in']['total'];
	$head = __( 'How inquiries turned into bookings', 'mankai-crm' );
	if ( ! empty( $f['visitors'] ) && $in > 0 ) {
		/* translators: %s: money in for each website visitor */
		$head = sprintf( __( 'Every website visitor was worth %s', 'mankai-crm' ), mankai_portal_money_review_exact( $in / (int) $f['visitors'], $cur ) );
	} elseif ( (int) $f['booked'] > 0 && $in > 0 ) {
		/* translators: %s: money in for each booking */
		$head = sprintf( __( 'Every booking was worth %s', 'mankai-crm' ), mankai_portal_money_review_money( $in / (int) $f['booked'], $cur ) );
	}
	return mankai_portal_report_pdf_section(
		$n,
		empty( $f['visitors'] ) ? __( 'From inquiry to booking', 'mankai-crm' ) : __( 'From visit to booking', 'mankai-crm' ),
		$head,
		! empty( $f['visitors'] ) ? __( 'Visits come from Koko Analytics; inquiries, quotes and bookings from Mankai.', 'mankai-crm' ) : '',
		mankai_portal_report_pdf_table( array( __( 'Step', 'mankai-crm' ), __( 'People', 'mankai-crm' ), __( 'From the step before', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) )
	);
}

/**
 * The last section, on its own page: money in and out for each day, week or month.
 *
 * @param int                 $n Number.
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_pdf_steps( $n, array $f ) {
	$cur   = (string) $f['currency'];
	$unit  = (string) $f['unit'];
	$rows  = array();
	$names = array(
		'month' => array( __( 'Month by month', 'mankai-crm' ), __( 'Month', 'mankai-crm' ) ),
		'week'  => array( __( 'Week by week', 'mankai-crm' ), __( 'Week', 'mankai-crm' ) ),
		'day'   => array( __( 'Day by day', 'mankai-crm' ), __( 'Day', 'mankai-crm' ) ),
	);
	$name  = $names[ $unit ] ?? $names['day'];
	foreach ( (array) $f['series'] as $step ) {
		$when   = 'month' === $unit ? mankai_portal_deck_day( $step['start'], 'F Y' ) : ( 'week' === $unit ? mankai_portal_report_pdf_dates( $step['start'], $step['end'] ) : mankai_portal_deck_day( $step['start'], 'D, M j' ) );
		$rows[] = array( $when, mankai_portal_money_review_exact( (float) $step['in'], $cur ), mankai_portal_money_review_exact( (float) $step['out'], $cur ), mankai_portal_money_review_exact( round( (float) $step['in'] - (float) $step['out'], 2 ), $cur ) );
	}
	return mankai_portal_report_pdf_section(
		$n,
		$name[0],
		/* translators: 1: money in, 2: money out */
		sprintf( __( '%1$s in, %2$s out', 'mankai-crm' ), mankai_portal_money_review_money( (float) $f['in']['total'], $cur ), mankai_portal_money_review_money( (float) $f['out']['total'], $cur ) ),
		'',
		mankai_portal_report_pdf_table(
			array( $name[1], __( 'Money in', 'mankai-crm' ), __( 'Money out', 'mankai-crm' ), _x( 'Kept', 'money kept after expenses', 'mankai-crm' ) ),
			$rows,
			array( '', 'num', 'num', 'num' ),
			array( __( 'Total', 'mankai-crm' ), mankai_portal_money_review_exact( (float) $f['in']['total'], $cur ), mankai_portal_money_review_exact( (float) $f['out']['total'], $cur ), mankai_portal_money_review_exact( (float) $f['kept'], $cur ) ),
			true
		),
		true
	);
}
