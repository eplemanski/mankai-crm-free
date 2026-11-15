<?php
/**
 * Money review: the later slides (who pays, how they pay, what's still owed,
 * discounts and gift cards, inquiry to paid, the reports to keep) and the recap.
 * The first slides and the shared bits: review-slides.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slide: who's paying.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_clients( array $s ) {
	$cur     = (string) $s['currency'];
	$clients = (array) $s['clients'];
	$count   = (int) $s['returning']['clients'];
	$top     = array_slice( $clients, 0, 5 );
	$sum     = array_sum( array_column( $top, 'total' ) );
	mankai_portal_deck_h(
		/* translators: %s: number of clients */
		_n( '%s client paid you', '%s clients paid you', $count, 'mankai-crm' ),
		mankai_portal_deck_count( $count, number_format_i18n( $count ) )
	);
	$in   = max( 0.01, (float) $s['in']['total'] );
	$line = count( $top ) > 1
		/* translators: 1: how many top clients, 2: what they paid, 3: their share of all money in */
		? sprintf( __( 'Your top %1$s paid %2$s, %3$s%% of the total.', 'mankai-crm' ), number_format_i18n( count( $top ) ), mankai_portal_money_review_money( $sum, $cur ), number_format_i18n( round( 100 * $sum / $in ) ) )
		: '';
	$back = (int) $s['returning']['returning'];
	if ( $back > 0 ) {
		/* translators: %s: number of clients who had paid before */
		$line .= ' ' . sprintf( _n( '%s of them had paid you before.', '%s of them had paid you before.', $back, 'mankai-crm' ), number_format_i18n( $back ) );
	}
	mankai_portal_deck_p( trim( $line ) );
	$rows = array();
	foreach ( $top as $client ) {
		$rows[] = array(
			'name'  => (string) $client['label'],
			/* translators: %s: number of payments */
			'sub'   => sprintf( _n( '%s payment', '%s payments', (int) $client['count'], 'mankai-crm' ), number_format_i18n( (int) $client['count'] ) ),
			'pct'   => 100 * (float) $client['total'] / max( 0.01, (float) $top[0]['total'] ),
			'value' => mankai_portal_money_review_money( (float) $client['total'], $cur ),
		);
	}
	mankai_portal_deck_bar_rows( $rows, 'violet' );
}

/**
 * Slide: how clients pay, refunds and sales tax.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_methods( array $s ) {
	$cur     = (string) $s['currency'];
	$methods = (array) $s['methods'];
	$in      = max( 0.01, (float) $s['in']['total'] );
	$share   = (int) round( 100 * (float) $methods[0]['total'] / $in );
	mankai_portal_deck_h(
		/* translators: 1: payment method, 2: its share of all money in (keep the %2$s) */
		sprintf( __( '%1$s brought in %2$s of it', 'mankai-crm' ), str_replace( '%', '%%', (string) $methods[0]['label'] ), '%s' ),
		mankai_portal_deck_count( $share, number_format_i18n( $share ) . '%' )
	);
	$refunded = (float) $s['refunded'];
	$line     = $refunded > 0
		/* translators: 1: money refunded, 2: number of payments */
		? sprintf( _n( 'You refunded %1$s on %2$s payment.', 'You refunded %1$s on %2$s payments.', (int) $s['refund_count'], 'mankai-crm' ), mankai_portal_money_review_money( $refunded, $cur ), number_format_i18n( (int) $s['refund_count'] ) )
		: __( 'No refunds in this stretch.', 'mankai-crm' );
	if ( (float) $s['tax'] > 0 ) {
		/* translators: %s: sales tax collected */
		$line .= ' ' . sprintf( __( 'Sales tax collected: %s.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $s['tax'], $cur ) );
	}
	mankai_portal_deck_p( $line );
	$rows = array();
	foreach ( array_slice( $methods, 0, 6 ) as $method ) {
		$rows[] = array(
			'name'  => (string) $method['label'],
			/* translators: %s: number of payments */
			'sub'   => sprintf( _n( '%s payment', '%s payments', (int) $method['count'], 'mankai-crm' ), number_format_i18n( (int) $method['count'] ) ),
			'pct'   => 100 * (float) $method['total'] / max( 0.01, (float) $methods[0]['total'] ),
			'value' => mankai_portal_money_review_money( (float) $method['total'], $cur ),
		);
	}
	mankai_portal_deck_bar_rows( $rows, 'green' );
}

/**
 * Slide: what's still owed right now, and how late it is.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_owed( array $s ) {
	$cur  = (string) $s['currency'];
	$owed = (array) $s['owed'];
	if ( (float) $owed['total'] <= 0 ) {
		mankai_portal_deck_h( __( 'Nothing is waiting to be paid', 'mankai-crm' ) );
		mankai_portal_deck_p( __( 'Every invoice is paid up right now.', 'mankai-crm' ) );
		return;
	}
	mankai_portal_deck_h(
		/* translators: %s: money still owed */
		__( '%s is still owed to you', 'mankai-crm' ),
		mankai_portal_deck_count( (float) $owed['total'], mankai_portal_money_review_money( (float) $owed['total'], $cur ), $cur ),
		$owed['late_count'] > 0 ? array( sprintf( /* translators: %s: number of late invoices */ _n( '%s late', '%s late', (int) $owed['late_count'], 'mankai-crm' ), number_format_i18n( (int) $owed['late_count'] ) ), 'red' ) : null
	);
	$line = $owed['late'] > 0
		/* translators: 1: late money, 2: number of invoices */
		? sprintf( _n( '%1$s of it is late, on %2$s invoice.', '%1$s of it is late, across %2$s invoices.', (int) $owed['late_count'], 'mankai-crm' ), mankai_portal_money_review_money( (float) $owed['late'], $cur ), number_format_i18n( (int) $owed['late_count'] ) )
		: __( 'None of it is late.', 'mankai-crm' );
	if ( (float) $owed['soon'] > 0 ) {
		/* translators: %s: money due in the next 30 days */
		$line .= ' ' . sprintf( __( '%s is due in the next 30 days.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $owed['soon'], $cur ) );
	}
	mankai_portal_deck_p( trim( $line . ' ' . mankai_portal_money_review_other_line( (array) $owed['other'] ) ) );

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
		if ( $bucket['count'] < 1 ) {
			continue;
		}
		$rows[] = array(
			'name'  => $name,
			/* translators: %s: number of invoices */
			'sub'   => sprintf( _n( '%s invoice', '%s invoices', (int) $bucket['count'], 'mankai-crm' ), number_format_i18n( (int) $bucket['count'] ) ),
			'pct'   => 100 * (float) $bucket['total'] / $max,
			'value' => mankai_portal_money_review_money( (float) $bucket['total'], $cur ),
		);
	}
	mankai_portal_deck_bar_rows( $rows, 'amber' );
	if ( $owed['late_list'] ) {
		$late = array();
		$top  = max( 0.01, max( array_column( $owed['late_list'], 'left' ) ) );
		foreach ( array_slice( $owed['late_list'], 0, 5 ) as $invoice ) {
			/* translators: %s: days late */
			$days   = sprintf( _n( '%s day late', '%s days late', (int) $invoice['days_late'], 'mankai-crm' ), number_format_i18n( (int) $invoice['days_late'] ) );
			$late[] = array(
				'name'  => (string) $invoice['number'],
				'sub'   => '' !== (string) $invoice['client_name'] ? (string) $invoice['client_name'] . ' · ' . $days : $days,
				'pct'   => 100 * (float) $invoice['left'] / $top,
				'value' => mankai_portal_money_review_money( (float) $invoice['left'], $cur ),
			);
		}
		mankai_portal_deck_subhead( __( 'Late invoices', 'mankai-crm' ) );
		mankai_portal_deck_bar_rows( $late, 'red' );
	}
}

/**
 * Slide: coupons and gift cards.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_credit( array $s ) {
	$cur     = (string) $s['currency'];
	$coupons = (array) $s['coupons'];
	$gift    = (array) $s['gift'];
	$saved   = (float) $s['coupon_discount'];
	if ( $coupons ) {
		/* translators: %s: money clients saved with coupons */
		mankai_portal_deck_h( __( 'Coupons saved clients %s', 'mankai-crm' ), mankai_portal_deck_count( $saved, mankai_portal_money_review_money( $saved, $cur ), $cur ) );
		/* translators: 1: coupon code, 2: times used */
		$line = sprintf( _n( '%1$s was used the most: %2$s time.', '%1$s was used the most: %2$s times.', (int) $coupons[0]['uses'], 'mankai-crm' ), (string) $coupons[0]['code'], number_format_i18n( (int) $coupons[0]['uses'] ) );
	} else {
		/* translators: %s: gift cards sold */
		mankai_portal_deck_h( __( 'You sold %s in gift cards', 'mankai-crm' ), mankai_portal_deck_count( (float) $gift['sold'], mankai_portal_money_review_money( (float) $gift['sold'], $cur ), $cur ) );
		$line = __( 'No coupons were used in this stretch.', 'mankai-crm' );
	}
	if ( (float) $gift['balance'] > 0 ) {
		/* translators: %s: money still on gift cards */
		$line .= ' ' . sprintf( __( 'Clients still have %s on gift cards to spend with you.', 'mankai-crm' ), mankai_portal_money_review_money( (float) $gift['balance'], $cur ) );
	}
	mankai_portal_deck_p( $line );
	if ( $coupons ) {
		$rows = array();
		foreach ( array_slice( $coupons, 0, 6 ) as $coupon ) {
			$rows[] = array(
				'name'  => (string) $coupon['code'],
				/* translators: %s: money off */
				'sub'   => (float) $coupon['discount'] > 0 ? sprintf( __( '%s off in all', 'mankai-crm' ), mankai_portal_money_review_money( (float) $coupon['discount'], $cur ) ) : '',
				'pct'   => 100 * (int) $coupon['uses'] / max( 1, (int) $coupons[0]['uses'] ),
				/* translators: %s: times used */
				'value' => sprintf( _n( '%s use', '%s uses', (int) $coupon['uses'], 'mankai-crm' ), number_format_i18n( (int) $coupon['uses'] ) ),
			);
		}
		mankai_portal_deck_bar_rows( $rows, 'violet' );
	}
	mankai_portal_deck_facts(
		array(
			array(
				'text'  => mankai_portal_money_review_money( (float) $gift['sold'], $cur ),
				'label' => __( 'gift cards sold', 'mankai-crm' ),
			),
			array(
				'text'  => mankai_portal_money_review_money( (float) $gift['redeemed'], $cur ),
				'label' => __( 'spent from gift cards', 'mankai-crm' ),
			),
			array(
				'text'  => mankai_portal_money_review_money( (float) $gift['balance'], $cur ),
				'label' => __( 'still on gift cards', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Slide: from inquiry (or visit, with Koko) to paid.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_funnel( array $s ) {
	$cur    = (string) $s['currency'];
	$f      = (array) $s['funnel'];
	$in     = (float) $s['in']['total'];
	$booked = (int) $f['booked'];
	if ( ! empty( $f['visitors'] ) && $in > 0 ) {
		$each = $in / (int) $f['visitors'];
		/* translators: %s: money in for each website visitor */
		mankai_portal_deck_h( __( 'Every website visitor was worth %s', 'mankai-crm' ), mankai_portal_deck_count( round( $each, 2 ), mankai_portal_money_review_exact( $each, $cur ), $cur ) );
	} elseif ( $booked > 0 && $in > 0 ) {
		/* translators: %s: money in for each booking */
		mankai_portal_deck_h( __( 'Every booking was worth %s', 'mankai-crm' ), mankai_portal_deck_count( $in / $booked, mankai_portal_money_review_money( $in / $booked, $cur ), $cur ) );
	} else {
		mankai_portal_deck_h( __( 'How inquiries turned into bookings', 'mankai-crm' ) );
	}
	$bits = array();
	if ( ! empty( $f['visitors'] ) ) {
		/* translators: %s: website visitors */
		$bits[] = sprintf( _n( '%s person visited your site', '%s people visited your site', (int) $f['visitors'], 'mankai-crm' ), number_format_i18n( (int) $f['visitors'] ) );
	}
	/* translators: %s: inquiries */
	$bits[] = sprintf( _n( '%s sent an inquiry', '%s sent inquiries', (int) $f['inquiries'], 'mankai-crm' ), number_format_i18n( (int) $f['inquiries'] ) );
	/* translators: %s: quotes sent */
	$bits[] = sprintf( _n( '%s got a quote', '%s got quotes', (int) $f['quoted'], 'mankai-crm' ), number_format_i18n( (int) $f['quoted'] ) );
	/* translators: %s: sessions booked */
	$last = sprintf( _n( '%s booked a session', '%s booked sessions', $booked, 'mankai-crm' ), number_format_i18n( $booked ) );
	/* translators: 1: a list of steps, 2: the last step */
	mankai_portal_deck_p( sprintf( __( '%1$s, and %2$s.', 'mankai-crm' ), implode( ', ', $bits ), $last ) );
	$steps = array();
	if ( ! empty( $f['visitors'] ) ) {
		$steps[] = array( (int) $f['visitors'], __( 'Visited your site', 'mankai-crm' ) );
	}
	$steps[] = array( (int) $f['inquiries'], __( 'Sent an inquiry', 'mankai-crm' ) );
	$steps[] = array( (int) $f['quoted'], __( 'Got a quote', 'mankai-crm' ) );
	$steps[] = array( $booked, __( 'Booked a session', 'mankai-crm' ) );
	mankai_portal_deck_flow( $steps );
}

/**
 * Slide: the reports to keep. Downloads start straight away.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_reports( array $s ) {
	unset( $s );
	mankai_portal_deck_h( __( 'Everything your accountant will ask for', 'mankai-crm' ) );
	mankai_portal_deck_p( __( 'A statement for any month or quarter and a summary for any year, as a PDF to keep or a CSV for your spreadsheet. Pick one and it downloads straight away.', 'mankai-crm' ) );
	$picks = mankai_portal_money_review_report_choices();
	$cards = array();
	foreach ( array(
		'month'   => array( __( 'Monthly statement', 'mankai-crm' ), __( 'Every payment and expense in the month, with totals by category.', 'mankai-crm' ), __( 'Month', 'mankai-crm' ) ),
		'quarter' => array( __( 'Quarterly summary', 'mankai-crm' ), __( 'Three months at a glance, for estimated taxes and planning.', 'mankai-crm' ), __( 'Quarter', 'mankai-crm' ) ),
		'year'    => array( __( 'Year-end summary', 'mankai-crm' ), __( 'Income, refunds, sales tax, expenses by category and profit, month by month.', 'mankai-crm' ), __( 'Year', 'mankai-crm' ) ),
	) as $kind => $words ) {
		$choice  = $picks[ $kind ];
		$cards[] = array(
			'key'   => $kind,
			'title' => $words[0],
			'desc'  => $words[1],
			'pick'  => array(
				'label'    => $words[2],
				'param'    => 'value',
				'options'  => $choice['options'],
				'selected' => $choice['selected'],
			),
			'links' => array(
				array(
					'label' => __( 'Download PDF', 'mankai-crm' ),
					'url'   => mankai_portal_money_review_report_url( $kind, 'pdf', $choice['selected'] ),
					'icon'  => 'download',
				),
				array(
					'label' => __( 'CSV', 'mankai-crm' ),
					'url'   => mankai_portal_money_review_report_url( $kind, 'csv', $choice['selected'] ),
					'icon'  => 'table',
				),
			),
		);
	}
	mankai_portal_deck_reports( $cards );
}

/**
 * The recap: in, out, kept, and what's still owed.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_finale( array $s ) {
	$words = mankai_portal_money_review_period_words( (int) $s['range']['days'] );
	$line  = mankai_portal_money_review_recap( $s );
	mankai_portal_deck_finale( $words['recap'], $line[0], $line[1] );
}

/**
 * The recap sentence in two parts: the plain lead and the bold end.
 *
 * @param array<string,mixed> $s Summary.
 * @return array{0:string,1:string}
 */
function mankai_portal_money_review_recap( array $s ) {
	$cur  = (string) $s['currency'];
	$in   = (float) $s['in']['total'];
	$out  = (float) $s['out']['total'];
	$kept = round( $in - $out, 2 );
	if ( $kept >= 0 ) {
		return array(
			/* translators: 1: money in, 2: money out */
			sprintf( __( 'You took in %1$s and spent %2$s, so you kept ', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ), mankai_portal_money_review_money( $out, $cur ) ),
			mankai_portal_money_review_money( $kept, $cur ),
		);
	}
	return array(
		/* translators: 1: money in, 2: money out */
		sprintf( __( 'You took in %1$s and spent %2$s, which is ', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ), mankai_portal_money_review_money( $out, $cur ) ),
		/* translators: %s: how much more went out than came in */
		sprintf( __( '%s more than came in', 'mankai-crm' ), mankai_portal_money_review_money( -$kept, $cur ) ),
	);
}
