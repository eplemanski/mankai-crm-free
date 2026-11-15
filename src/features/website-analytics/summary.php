<?php
/**
 * Website analytics: one normalized summary per date range for the Overview's
 * Website card and the Website analytics page. Visitor numbers come from Koko
 * (koko.php); inquiries, quotes and bookings come from the CRM's own records,
 * so the funnel reads "visited, opened the booking page, inquired, got a quote,
 * booked" end to end.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The date range ending today (site timezone) and the same-length range before it.
 * 365 means the last twelve calendar months, this one included.
 *
 * @param int $days Days in the range (1-366).
 * @return array{days:int,start:string,end:string,prev_start:string,prev_end:string}
 */
function mankai_portal_analytics_range( $days ) {
	return mankai_portal_deck_range_for( $days, current_time( 'Y-m-d' ) );
}

/**
 * A friendly name for the site a visitor came from.
 *
 * @param string $host Bare host as Koko stores it, e.g. l.instagram.com.
 * @return string
 */
function mankai_portal_analytics_source_label( $host ) {
	$host = strtolower( trim( (string) $host ) );
	$host = (string) preg_replace( '/^(www|m|l|lm|mobile|out)\./', '', $host );
	if ( preg_match( '/(^|\.)google\.[a-z.]+$/', $host ) ) {
		return 'Google';
	}
	if ( preg_match( '/(^|\.)pinterest\.[a-z.]+$/', $host ) || 'pin.it' === $host ) {
		return 'Pinterest';
	}
	if ( preg_match( '/(^|\.)bing\.com$/', $host ) ) {
		return 'Bing';
	}
	$named = array(
		'instagram.com'    => 'Instagram',
		'facebook.com'     => 'Facebook',
		'fb.com'           => 'Facebook',
		't.co'             => 'X',
		'twitter.com'      => 'X',
		'x.com'            => 'X',
		'linkedin.com'     => 'LinkedIn',
		'youtube.com'      => 'YouTube',
		'tiktok.com'       => 'TikTok',
		'duckduckgo.com'   => 'DuckDuckGo',
		'search.yahoo.com' => 'Yahoo',
		'yahoo.com'        => 'Yahoo',
		'theknot.com'      => 'The Knot',
		'weddingwire.com'  => 'WeddingWire',
		'yelp.com'         => 'Yelp',
		'chatgpt.com'      => 'ChatGPT',
	);
	return $named[ $host ] ?? $host;
}

/**
 * Referrer rows folded by friendly name, plus "Direct" for everyone Koko saw
 * arrive without a referrer, each with its share of all visitors.
 *
 * @param array<int,array{host:string,visitors:int}> $referrers Koko referrer rows.
 * @param int                                        $total     Visitors in the range.
 * @param int                                        $limit     Rows to keep.
 * @return array<int,array{label:string,visitors:int,share:int}>
 */
function mankai_portal_analytics_sources( array $referrers, $total, $limit = 4 ) {
	$total = max( 0, (int) $total );
	$by    = array();
	$sum   = 0;
	foreach ( $referrers as $row ) {
		$label        = mankai_portal_analytics_source_label( (string) ( $row['host'] ?? '' ) );
		$visitors     = max( 0, (int) ( $row['visitors'] ?? 0 ) );
		$by[ $label ] = ( $by[ $label ] ?? 0 ) + $visitors;
		$sum         += $visitors;
	}
	$direct = max( 0, $total - $sum );
	if ( $direct > 0 ) {
		$by[ __( 'Direct', 'mankai-crm' ) ] = $direct;
	}
	arsort( $by );
	$base = max( $total, $sum, 1 );
	$out  = array();
	foreach ( array_slice( $by, 0, max( 1, (int) $limit ), true ) as $label => $visitors ) {
		$out[] = array(
			'label'    => (string) $label,
			'visitors' => (int) $visitors,
			'share'    => (int) round( 100 * $visitors / $base ),
		);
	}
	return $out;
}

/**
 * Average visitors on each day of the week, 0 = Sunday to 6 = Saturday.
 *
 * @param array<int,array{date:string,visitors:int}> $series Daily rows.
 * @return array<int,float>
 */
function mankai_portal_analytics_weekday_averages( array $series ) {
	$sum = array_fill( 0, 7, 0 );
	$num = array_fill( 0, 7, 0 );
	foreach ( $series as $row ) {
		$dow          = (int) gmdate( 'w', strtotime( (string) $row['date'] . ' 12:00:00' ) );
		$sum[ $dow ] += (int) $row['visitors'];
		++$num[ $dow ];
	}
	$avg = array();
	foreach ( $sum as $dow => $total ) {
		$avg[ $dow ] = $num[ $dow ] ? $total / $num[ $dow ] : 0.0;
	}
	return $avg;
}

/**
 * CRM side of the funnel for a range: inquiries received, quotes sent, and
 * sessions booked online with their value in the site currency.
 *
 * @param string $start_ymd First day.
 * @param string $end_ymd   Last day.
 * @return array{inquiries:int,quoted:int,booked:int,booked_value:float}
 */
function mankai_portal_analytics_crm_funnel( $start_ymd, $end_ymd ) {
	$inquiries = new WP_Query(
		array(
			'post_type'              => 'mankai_crm_lead',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'date_query'             => array(
				array(
					'after'     => $start_ymd . ' 00:00:00',
					'before'    => $end_ymd . ' 23:59:59',
					'inclusive' => true,
				),
			),
		)
	);
	$quoted    = new WP_Query(
		array(
			'post_type'      => 'mankai_crm_quote',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_sent_at',
					'value'   => array( $start_ymd . ' 00:00:00', $end_ymd . ' 23:59:59' ),
					'compare' => 'BETWEEN',
					'type'    => 'DATETIME',
				),
			),
		)
	);
	$booked    = mankai_portal_analytics_booked_sessions( $start_ymd, $end_ymd );
	return array(
		'inquiries'    => (int) $inquiries->found_posts,
		'quoted'       => (int) $quoted->found_posts,
		'booked'       => (int) $booked['count'],
		'booked_value' => (float) $booked['value'],
	);
}

/**
 * Sessions booked through the online booking page in a range and what they are
 * worth in the site currency: the Overview's own count, online bookings only.
 *
 * @param string $start_ymd First day.
 * @param string $end_ymd   Last day.
 * @return array{count:int,value:float}
 */
function mankai_portal_analytics_booked_sessions( $start_ymd, $end_ymd ) {
	if ( ! function_exists( 'mankai_dashboard_overview_booked_session_ids' ) ) {
		return array(
			'count' => 0,
			'value' => 0.0,
		);
	}
	$currency = function_exists( 'mankai_portal_rollup_default_currency' ) ? mankai_portal_rollup_default_currency() : 'USD';
	return mankai_dashboard_overview_sum_bookings(
		mankai_dashboard_overview_session_rows( mankai_dashboard_overview_booked_session_ids( $start_ymd, $end_ymd, true ) ),
		$currency
	);
}

/**
 * The summary for the last $days days, cached for ten minutes.
 *
 * @param int  $days       7, 30 or 365.
 * @param bool $with_pages Also read top pages and the last hour (the full page needs them).
 * @return array<string,mixed>|null Null when Koko is not connected or refuses.
 */
function mankai_portal_analytics_summary( $days, $with_pages = false ) {
	if ( ! function_exists( 'mankai_portal_analytics_connected' ) || ! mankai_portal_analytics_connected() ) {
		return null;
	}
	$range = mankai_portal_analytics_range( $days );
	$key   = 'mankai_portal_analytics_' . $range['days'] . '_' . ( $with_pages ? 'p' : 'c' ) . '_' . str_replace( '-', '', $range['end'] );
	$hit   = get_transient( $key );
	if ( is_array( $hit ) ) {
		return $hit;
	}

	$totals = mankai_portal_analytics_koko_totals( $range['start'], $range['end'] );
	if ( null === $totals ) {
		return null;
	}
	$before  = mankai_portal_analytics_koko_totals( $range['prev_start'], $range['prev_end'] );
	$slug    = function_exists( 'mankai_fb_booking_route_canonical_slug' ) ? mankai_fb_booking_route_canonical_slug() : 'book';
	$path    = '/' . trim( (string) $slug, '/' ) . '/';
	$booking = mankai_portal_analytics_koko_totals( $range['start'], $range['end'], $path );
	$summary = array(
		'range'     => $range,
		'visitors'  => $totals['visitors'],
		'pageviews' => $totals['pageviews'],
		'change'    => $before ? mankai_portal_deck_change( $totals['visitors'], $before['visitors'] ) : null,
		'series'    => mankai_portal_analytics_koko_series( $range['start'], $range['end'], $range['days'] > 62 ),
		'sources'   => mankai_portal_analytics_sources( mankai_portal_analytics_koko_referrers( $range['start'], $range['end'] ), $totals['visitors'], $with_pages ? 5 : 4 ),
		'book_path' => $path,
		'book'      => $booking ? $booking['visitors'] : 0,
		'crm'       => mankai_portal_analytics_crm_funnel( $range['start'], $range['end'] ),
		'pages'     => $with_pages ? mankai_portal_analytics_koko_pages( $range['start'], $range['end'], 5 ) : array(),
		'last_hour' => $with_pages ? mankai_portal_analytics_koko_last_hour() : null,
	);
	set_transient( $key, $summary, 10 * MINUTE_IN_SECONDS );
	return $summary;
}
