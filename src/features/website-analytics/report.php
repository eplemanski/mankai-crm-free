<?php
/**
 * Website analytics report: the numbers behind the Analytics page for one date
 * range, as a branded PDF built like the page (src/shared/report-pdf.php) or as
 * a CSV for a spreadsheet. Downloaded through admin-post with a nonce, staff only.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Download link for a range.
 *
 * @param int    $days   7, 30 or 365.
 * @param string $format pdf|csv.
 * @return string
 */
function mankai_portal_analytics_report_url( $days, $format = 'pdf' ) {
	// A raw URL (wp_nonce_url() returns it HTML-escaped): the page escapes it, the script sets it as is.
	return add_query_arg(
		array(
			'action'   => 'mankai_portal_analytics_report',
			'days'     => (int) $days,
			'format'   => 'csv' === $format ? 'csv' : 'pdf',
			'_wpnonce' => wp_create_nonce( 'mankai_portal_analytics_report' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Everything the report shows: the page's summary plus longer lists.
 *
 * @param int $days 7, 30 or 365.
 * @return array<string,mixed>|null Null when Koko has nothing to give.
 */
function mankai_portal_analytics_report_data( $days ) {
	$summary = mankai_portal_analytics_summary( $days, true );
	if ( ! is_array( $summary ) ) {
		return null;
	}
	$range   = (array) $summary['range'];
	$monthly = (int) $range['days'] > 62;
	return array(
		'summary'  => $summary,
		'monthly'  => $monthly,
		'pages'    => mankai_portal_analytics_koko_pages( $range['start'], $range['end'], 12 ),
		'sources'  => mankai_portal_analytics_sources( mankai_portal_analytics_koko_referrers( $range['start'], $range['end'], 50 ), (int) $summary['visitors'], 10 ),
		'weekdays' => $monthly ? array() : mankai_portal_analytics_weekday_averages( (array) $summary['series'] ),
	);
}

/**
 * The cover: the dates, the recap line and eight numbers.
 *
 * @param array<string,mixed> $brand From mankai_portal_report_pdf_brand().
 * @param array<string,mixed> $data  From mankai_portal_analytics_report_data().
 * @return string
 */
function mankai_portal_analytics_report_cover( array $brand, array $data ) {
	$s      = (array) $data['summary'];
	$crm    = (array) $s['crm'];
	$words  = mankai_portal_analytics_period_words( (int) $s['range']['days'] );
	$per    = $data['monthly'] ? max( 1, count( (array) $s['series'] ) ) : max( 1, (int) $s['range']['days'] );
	$change = $s['change'];
	$stats  = array(
		array(
			'value' => number_format_i18n( (int) $s['visitors'] ),
			'label' => __( 'Visitors', 'mankai-crm' ),
			'note'  => null === $change ? '' : ( 0 === (int) $change ? __( 'Same as the period before', 'mankai-crm' ) : sprintf( /* translators: %s: signed percent, e.g. +12% */ __( '%s on the period before', 'mankai-crm' ), ( $change > 0 ? '+' : '' ) . (int) $change . '%' ) ),
			'down'  => null !== $change && $change < 0,
		),
		array(
			'value' => number_format_i18n( (int) $s['pageviews'] ),
			'label' => __( 'Page views', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $s['pageviews'] / max( 1, (int) $s['visitors'] ), 1 ),
			'label' => __( 'Pages per visitor', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) round( (int) $s['visitors'] / $per ) ),
			'label' => $data['monthly'] ? __( 'Visitors a month', 'mankai-crm' ) : __( 'Visitors a day', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $s['book'] ),
			'label' => __( 'Booking page visits', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $crm['inquiries'] ),
			'label' => __( 'Inquiries', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $crm['quoted'] ),
			'label' => __( 'Quotes sent', 'mankai-crm' ),
		),
		array(
			'value' => number_format_i18n( (int) $crm['booked'] ),
			'label' => __( 'Booked online', 'mankai-crm' ),
			'note'  => (float) $crm['booked_value'] > 0 ? mankai_portal_analytics_money( (float) $crm['booked_value'] ) : '',
		),
	);
	$recap  = sprintf(
		/* translators: 1: number of visitors with its word, 2: booking page visits with their words, 3: inquiries with their word */
		__( '%1$s, %2$s, %3$s and ', 'mankai-crm' ),
		/* translators: %s: visitors */
		sprintf( _n( '%s visitor', '%s visitors', (int) $s['visitors'], 'mankai-crm' ), number_format_i18n( (int) $s['visitors'] ) ),
		/* translators: %s: visits to the booking page */
		sprintf( _n( '%s booking page visit', '%s booking page visits', (int) $s['book'], 'mankai-crm' ), number_format_i18n( (int) $s['book'] ) ),
		/* translators: %s: inquiries */
		sprintf( _n( '%s inquiry', '%s inquiries', (int) $crm['inquiries'], 'mankai-crm' ), number_format_i18n( (int) $crm['inquiries'] ) )
	);
	/* translators: %s: bookings */
	$bold = (int) $crm['booked'] > 0 ? sprintf( _n( '%s booking', '%s bookings', (int) $crm['booked'], 'mankai-crm' ), number_format_i18n( (int) $crm['booked'] ) ) : __( 'no bookings yet', 'mankai-crm' );
	return mankai_portal_report_pdf_cover(
		$brand,
		__( 'Website analytics', 'mankai-crm' ),
		/* translators: %s: e.g. "in the last 30 days" */
		sprintf( __( 'Your website %s', 'mankai-crm' ), $words['period'] ),
		mankai_portal_report_pdf_dates( (string) $s['range']['start'], (string) $s['range']['end'] ),
		esc_html( $recap ) . '<b>' . esc_html( $bold ) . '</b>.',
		mankai_portal_report_pdf_stats( $stats )
	);
}

/**
 * Section 1: visitors, with the day-by-day (or month-by-month) chart.
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return string
 */
function mankai_portal_analytics_report_visitors( array $data ) {
	$s      = (array) $data['summary'];
	$series = (array) $s['series'];
	$cols   = array();
	$every  = count( $series ) > 14 ? 7 : 1;
	foreach ( array_values( $series ) as $i => $row ) {
		$weekend = in_array( (int) gmdate( 'w', (int) strtotime( (string) $row['date'] . ' 12:00:00 UTC' ) ), array( 0, 6 ), true );
		$cols[]  = array(
			'label' => ( $data['monthly'] || 0 === $i % $every ) ? mankai_portal_deck_day( (string) $row['date'], $data['monthly'] ? 'M' : 'M j' ) : '',
			'bars'  => array(
				array(
					'value' => (int) $row['visitors'],
					'tone'  => ! $data['monthly'] && ! $weekend ? 'soft' : '',
					'text'  => number_format_i18n( (int) $row['visitors'] ),
				),
			),
		);
	}
	$per  = $data['monthly'] ? max( 1, count( $series ) ) : max( 1, (int) $s['range']['days'] );
	$line = $data['monthly']
		/* translators: %s: average visitors a month */
		? sprintf( __( "That's about %s a month.", 'mankai-crm' ), number_format_i18n( (int) round( (int) $s['visitors'] / $per ) ) )
		/* translators: %s: average visitors a day */
		: sprintf( __( "That's about %s a day.", 'mankai-crm' ), number_format_i18n( (int) round( (int) $s['visitors'] / $per ) ) );
	$line = trim( $line . ' ' . mankai_portal_analytics_change_line( $s['change'] ) . ' ' . mankai_portal_analytics_busiest_line( $series, $data['monthly'] ) );
	return mankai_portal_report_pdf_section(
		1,
		__( 'Visitors', 'mankai-crm' ),
		/* translators: %s: number of visitors */
		sprintf( _n( '%s person visited your site', '%s people visited your site', (int) $s['visitors'], 'mankai-crm' ), number_format_i18n( (int) $s['visitors'] ) ),
		$line,
		mankai_portal_report_pdf_chart(
			$cols,
			$data['monthly'] ? array() : array(
				'soft' => __( 'Weekdays', 'mankai-crm' ),
				''     => __( 'Weekends', 'mankai-crm' ),
			)
		)
	);
}

/**
 * Sections 2 and 3: where visitors came from, what they looked at.
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return string
 */
function mankai_portal_analytics_report_sources_pages( array $data ) {
	$s       = (array) $data['summary'];
	$direct  = __( 'Direct', 'mankai-crm' );
	$sources = (array) $data['sources'];
	$rows    = array();
	foreach ( $sources as $src ) {
		$rows[] = array( (string) $src['label'], number_format_i18n( (int) $src['visitors'] ), (int) $src['share'] . '%', array( 'html' => mankai_portal_report_pdf_bar( (int) $src['share'] ) ) );
	}
	$top  = $sources[0] ?? null;
	$html = mankai_portal_report_pdf_section(
		2,
		__( 'Where they came from', 'mankai-crm' ),
		( ! $top || $direct === $top['label'] ) ? __( 'Most visitors came straight to your site', 'mankai-crm' ) : sprintf( /* translators: %s: where most visitors came from, e.g. Instagram */ __( 'Most of them found you on %s', 'mankai-crm' ), $top['label'] ),
		__( '"Direct" is everyone who typed your address or used a bookmark.', 'mankai-crm' ),
		$rows ? mankai_portal_report_pdf_table( array( __( 'Source', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), _x( 'Share', 'table column: share of the total', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) ) : ''
	);

	$pages = (array) $data['pages'];
	if ( ! $pages ) {
		return $html;
	}
	$rows = array();
	$max  = max( 1, (int) ( $pages[0]['visitors'] ?? 1 ) );
	foreach ( $pages as $page ) {
		$rows[] = array( (string) $page['label'], (string) $page['path'], number_format_i18n( (int) $page['visitors'] ), number_format_i18n( (int) $page['pageviews'] ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (int) $page['visitors'] / $max, 'teal' ) ) );
	}
	$home = '/' === ( $pages[0]['path'] ?? '' );
	return $html . mankai_portal_report_pdf_section(
		3,
		__( 'What they looked at', 'mankai-crm' ),
		( $home && isset( $pages[1] ) ) ? sprintf( /* translators: %s: second most visited page */ __( 'After your home page, people went straight to %s', 'mankai-crm' ), $pages[1]['label'] ) : sprintf( /* translators: %s: most visited page */ __( '%s is your most visited page', 'mankai-crm' ), $pages[0]['label'] ),
		/* translators: %s: visits to the booking page */
		sprintf( _n( 'Your booking page had %s visit.', 'Your booking page had %s visits.', (int) $s['book'], 'mankai-crm' ), number_format_i18n( (int) $s['book'] ) ),
		mankai_portal_report_pdf_table( array( __( 'Page', 'mankai-crm' ), __( 'Address', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), __( 'Page views', 'mankai-crm' ), '' ), $rows, array( '', 'muted', 'num', 'num', 'bar' ) )
	);
}

/**
 * Sections 4 and 5: the busiest days of the week, and visit to booking.
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return string
 */
function mankai_portal_analytics_report_days_funnel( array $data ) {
	$s    = (array) $data['summary'];
	$crm  = (array) $s['crm'];
	$html = '';
	$next = 4;
	if ( ! empty( $data['weekdays'] ) ) {
		$rows = array();
		$top  = max( 0.01, max( (array) $data['weekdays'] ) );
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $dow ) {
			$avg    = (float) $data['weekdays'][ $dow ];
			$rows[] = array( mankai_portal_deck_weekday( $dow ), number_format_i18n( $avg, 1 ), array( 'html' => mankai_portal_report_pdf_bar( 100 * $avg / $top ) ) );
		}
		$html .= mankai_portal_report_pdf_section( $next++, __( 'Busiest days', 'mankai-crm' ), mankai_portal_analytics_busiest_line( (array) $s['series'], false ), __( 'Average visitors on each day of the week.', 'mankai-crm' ), mankai_portal_report_pdf_table( array( __( 'Day', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'bar' ) ) );
	}
	$steps = array(
		array( __( 'Visited your site', 'mankai-crm' ), (int) $s['visitors'] ),
		array( __( 'Opened the booking page', 'mankai-crm' ), (int) $s['book'] ),
		array( __( 'Sent an inquiry', 'mankai-crm' ), (int) $crm['inquiries'] ),
		array( __( 'Got a quote', 'mankai-crm' ), (int) $crm['quoted'] ),
		array( __( 'Booked a session', 'mankai-crm' ), (int) $crm['booked'] ),
	);
	$rows  = array();
	foreach ( $steps as $i => $step ) {
		$before = $i > 0 ? $steps[ $i - 1 ][1] : 0;
		$rows[] = array( $step[0], number_format_i18n( $step[1] ), ( $i > 0 && $before > 0 && $step[1] <= $before ) ? number_format_i18n( 100 * $step[1] / $before, 1 ) . '%' : '', array( 'html' => mankai_portal_report_pdf_bar( 100 * $step[1] / max( 1, $steps[0][1] ), 4 === $i ? 'green' : '' ) ) );
	}
	return $html . mankai_portal_report_pdf_section(
		$next,
		__( 'From visit to booking', 'mankai-crm' ),
		/* translators: 1: people who opened the booking page, 2: bookings */
		sprintf( _n( '%1$s person opened your booking page, and %2$s booked', '%1$s people opened your booking page, and %2$s booked', (int) $s['book'], 'mankai-crm' ), number_format_i18n( (int) $s['book'] ), number_format_i18n( (int) $crm['booked'] ) ),
		__( 'Visits come from Koko Analytics; inquiries, quotes and online bookings from Mankai.', 'mankai-crm' ),
		mankai_portal_report_pdf_table( array( __( 'Step', 'mankai-crm' ), __( 'People', 'mankai-crm' ), __( 'From the step before', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ) )
	);
}

/**
 * The last section, on its own page: the day-by-day (or month-by-month) table.
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return string
 */
function mankai_portal_analytics_report_detail( array $data ) {
	$series = (array) $data['summary']['series'];
	$max    = 1;
	foreach ( $series as $row ) {
		$max = max( $max, (int) $row['visitors'] );
	}
	$rows = array();
	foreach ( $series as $row ) {
		$rows[] = array( mankai_portal_deck_day( (string) $row['date'], $data['monthly'] ? 'F Y' : 'D, M j' ), number_format_i18n( (int) $row['visitors'] ), number_format_i18n( (int) $row['pageviews'] ), array( 'html' => mankai_portal_report_pdf_bar( 100 * (int) $row['visitors'] / $max ) ) );
	}
	$s = (array) $data['summary'];
	return mankai_portal_report_pdf_section(
		empty( $data['weekdays'] ) ? 5 : 6,
		$data['monthly'] ? __( 'Month by month', 'mankai-crm' ) : __( 'Day by day', 'mankai-crm' ),
		/* translators: 1: visitors, 2: page views */
		sprintf( __( '%1$s visitors, %2$s page views', 'mankai-crm' ), number_format_i18n( (int) $s['visitors'] ), number_format_i18n( (int) $s['pageviews'] ) ),
		'',
		mankai_portal_report_pdf_table( array( $data['monthly'] ? __( 'Month', 'mankai-crm' ) : __( 'Day', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), __( 'Page views', 'mankai-crm' ), '' ), $rows, array( '', 'num', 'num', 'bar' ), null, true ),
		true
	);
}

/**
 * The whole PDF.
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return string PDF bytes, '' when Dompdf isn't available.
 */
function mankai_portal_analytics_report_pdf( array $data ) {
	$brand = mankai_portal_report_pdf_brand();
	$body  = mankai_portal_analytics_report_cover( $brand, $data )
		. mankai_portal_analytics_report_visitors( $data )
		. mankai_portal_analytics_report_sources_pages( $data )
		. mankai_portal_analytics_report_days_funnel( $data )
		. mankai_portal_analytics_report_detail( $data );
	$foot  = sprintf(
		/* translators: %s: site address */
		__( 'Visitor numbers from Koko Analytics on %s. Inquiries, quotes and bookings from Mankai.', 'mankai-crm' ),
		(string) wp_parse_url( home_url(), PHP_URL_HOST )
	);
	$html = mankai_portal_report_pdf_document( $brand, __( 'Website analytics', 'mankai-crm' ), $body, $foot );
	return mankai_portal_report_pdf_render( $html, $brand['name'] . ' · ' . __( 'Website analytics', 'mankai-crm' ) );
}

/**
 * The report as spreadsheet rows: the days, the sources, the pages, the funnel
 * (mankai_portal_report_csv_send() makes each cell safe for a spreadsheet).
 *
 * @param array<string,mixed> $data From mankai_portal_analytics_report_data().
 * @return array<int,array<int,string|int|float>>
 */
function mankai_portal_analytics_csv_rows( array $data ) {
	$s    = (array) $data['summary'];
	$crm  = (array) $s['crm'];
	$rows = array(
		array( __( 'Website analytics', 'mankai-crm' ), (string) $s['range']['start'], (string) $s['range']['end'] ),
		array(),
		array( $data['monthly'] ? __( 'Month', 'mankai-crm' ) : __( 'Day', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), __( 'Page views', 'mankai-crm' ) ),
	);
	foreach ( (array) $s['series'] as $row ) {
		$rows[] = array( $data['monthly'] ? substr( (string) $row['date'], 0, 7 ) : (string) $row['date'], (int) $row['visitors'], (int) $row['pageviews'] );
	}
	$rows[] = array();
	$rows[] = array( __( 'Source', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), __( 'Share (%)', 'mankai-crm' ) );
	foreach ( (array) $data['sources'] as $src ) {
		$rows[] = array( (string) $src['label'], (int) $src['visitors'], (int) $src['share'] );
	}
	$rows[] = array();
	$rows[] = array( __( 'Page', 'mankai-crm' ), __( 'Address', 'mankai-crm' ), __( 'Visitors', 'mankai-crm' ), __( 'Page views', 'mankai-crm' ) );
	foreach ( (array) $data['pages'] as $page ) {
		$rows[] = array( (string) $page['label'], (string) $page['path'], (int) $page['visitors'], (int) $page['pageviews'] );
	}
	$rows[] = array();
	$rows[] = array( __( 'Step', 'mankai-crm' ), __( 'People', 'mankai-crm' ) );
	$rows[] = array( __( 'Visited your site', 'mankai-crm' ), (int) $s['visitors'] );
	$rows[] = array( __( 'Opened the booking page', 'mankai-crm' ), (int) $s['book'] );
	$rows[] = array( __( 'Sent an inquiry', 'mankai-crm' ), (int) $crm['inquiries'] );
	$rows[] = array( __( 'Got a quote', 'mankai-crm' ), (int) $crm['quoted'] );
	$rows[] = array( __( 'Booked a session', 'mankai-crm' ), (int) $crm['booked'] );
	return $rows;
}

/**
 * Send the report as a PDF or CSV download (admin-post).
 *
 * @return void
 */
function mankai_portal_analytics_handle_report() {
	check_admin_referer( 'mankai_portal_analytics_report' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$days   = mankai_portal_analytics_requested_days( isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30 );
	$format = isset( $_GET['format'] ) && 'csv' === sanitize_key( wp_unslash( $_GET['format'] ) ) ? 'csv' : 'pdf';
	$data   = mankai_portal_analytics_connected() ? mankai_portal_analytics_report_data( $days ) : null;
	if ( ! $data ) {
		wp_die( esc_html__( "There's nothing to put in a report yet.", 'mankai-crm' ), '', array( 'response' => 404 ) );
	}
	$name = 'website-analytics-' . $data['summary']['range']['start'] . '-to-' . $data['summary']['range']['end'];

	if ( 'csv' === $format ) {
		mankai_portal_report_csv_send( mankai_portal_analytics_csv_rows( $data ), $name );
	}
	$pdf = mankai_portal_analytics_report_pdf( $data );
	if ( '' === $pdf ) {
		wp_die( esc_html__( 'PDF reports are not available on this server.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}
	mankai_portal_report_pdf_send( $pdf, $name );
}
add_action( 'admin_post_mankai_portal_analytics_report', 'mankai_portal_analytics_handle_report' );
