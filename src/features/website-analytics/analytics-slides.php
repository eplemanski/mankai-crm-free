<?php
/**
 * Website analytics: the slides. Each prints a headline that states the finding,
 * one line that explains it, and the picture that shows it, with the shared
 * walk-through helpers (src/shared/deck.php). Page frame: analytics-page.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money in the site currency.
 *
 * @param float $amount Amount.
 * @return string
 */
function mankai_portal_analytics_money( $amount ) {
	$cur = function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD';
	if ( function_exists( 'mankai_portal_enhanced_format_money' ) ) {
		return mankai_portal_enhanced_format_money( $amount, $cur );
	}
	return function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $amount, $cur ) : number_format_i18n( (float) $amount, 2 );
}

/**
 * "12% more than the period before." (or fewer, or about the same, or '').
 *
 * @param int|null $change Percent change.
 * @return string
 */
function mankai_portal_analytics_change_line( $change ) {
	if ( null === $change ) {
		return '';
	}
	if ( 0 === (int) $change ) {
		return __( 'About the same as the period before.', 'mankai-crm' );
	}
	return $change > 0
		/* translators: %d: percent more than the period before */
		? sprintf( __( '%d%% more than the period before.', 'mankai-crm' ), abs( (int) $change ) )
		/* translators: %d: percent fewer than the period before */
		: sprintf( __( '%d%% fewer than the period before.', 'mankai-crm' ), abs( (int) $change ) );
}

/**
 * Slide 1: how many visited, the busiest days, and the day-by-day chart.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_analytics_render_count( array $s ) {
	$days    = (int) $s['range']['days'];
	$monthly = $days > 62;
	$series  = (array) $s['series'];
	$per     = $monthly ? max( 1, count( $series ) ) : max( 1, $days );
	$avg     = (int) round( (int) $s['visitors'] / $per );
	$change  = $s['change'];

	mankai_portal_deck_h(
		/* translators: %s: number of visitors */
		_n( '%s person visited your site', '%s people visited your site', (int) $s['visitors'], 'mankai-crm' ),
		mankai_portal_deck_count( (int) $s['visitors'], number_format_i18n( (int) $s['visitors'] ) ),
		empty( $change ) ? null : array( ( $change > 0 ? '+' : '' ) . $change . '%', $change < 0 ? 'down' : '' )
	);
	$line = $monthly
		/* translators: %s: average visitors a month */
		? sprintf( __( "That's about %s a month.", 'mankai-crm' ), number_format_i18n( $avg ) )
		/* translators: %s: average visitors a day */
		: sprintf( __( "That's about %s a day.", 'mankai-crm' ), number_format_i18n( $avg ) );
	mankai_portal_deck_p( trim( $line . ' ' . mankai_portal_analytics_change_line( $change ) . ' ' . mankai_portal_analytics_busiest_line( $series, $monthly ) ) );
	mankai_portal_analytics_render_chart( $series, $monthly );

	$last = end( $series );
	$now  = is_array( $last ) ? (int) $last['visitors'] : 0;
	$ppv  = round( (int) $s['pageviews'] / max( 1, (int) $s['visitors'] ), 1 );
	mankai_portal_deck_facts(
		array(
			array(
				'count' => mankai_portal_deck_count( (int) $s['pageviews'], number_format_i18n( (int) $s['pageviews'] ) ),
				'label' => __( 'page views', 'mankai-crm' ),
			),
			array(
				'count' => mankai_portal_deck_count( $ppv, number_format_i18n( $ppv, 1 ) ),
				'label' => __( 'pages per visitor', 'mankai-crm' ),
			),
			array(
				'count' => mankai_portal_deck_count( $now, number_format_i18n( $now ) ),
				'label' => $monthly ? __( 'visitors this month', 'mankai-crm' ) : __( 'visitors so far today', 'mankai-crm' ),
			),
		)
	);
}

/**
 * "Weekends were your busiest days, especially Sunday." or "June was your busiest month."
 *
 * @param array<int,array{date:string,visitors:int}> $series  Rows.
 * @param bool                                       $monthly One row per month.
 * @return string
 */
function mankai_portal_analytics_busiest_line( array $series, $monthly ) {
	if ( count( $series ) < 2 ) {
		return '';
	}
	if ( $monthly ) {
		$best = array_reduce(
			$series,
			static function ( $carry, $row ) {
				return ( null === $carry || $row['visitors'] > $carry['visitors'] ) ? $row : $carry;
			}
		);
		/* translators: %s: month name */
		return sprintf( __( '%s was your busiest month.', 'mankai-crm' ), mankai_portal_deck_day( $best['date'], 'F' ) );
	}
	$avg  = mankai_portal_analytics_weekday_averages( $series );
	$rank = $avg;
	arsort( $rank );
	$top  = (int) array_key_first( $rank );
	$name = mankai_portal_deck_weekday( $top );
	$wknd = ( $avg[0] + $avg[6] ) / 2;
	$week = ( $avg[1] + $avg[2] + $avg[3] + $avg[4] + $avg[5] ) / 5;
	if ( in_array( $top, array( 0, 6 ), true ) && $wknd > $week ) {
		/* translators: %s: weekday name */
		return sprintf( __( 'Weekends were your busiest days, especially %s.', 'mankai-crm' ), $name );
	}
	/* translators: %s: weekday name */
	return sprintf( __( '%s was your busiest day of the week.', 'mankai-crm' ), $name );
}

/**
 * The visitors chart: one bar per day (weekends darker, today darkest) or per month.
 *
 * @param array<int,array{date:string,visitors:int}> $series  Rows.
 * @param bool                                       $monthly One row per month.
 * @return void
 */
function mankai_portal_analytics_render_chart( array $series, $monthly ) {
	$last  = count( $series ) - 1;
	$every = count( $series ) > 14 ? 7 : 1;
	$cols  = array();
	foreach ( array_values( $series ) as $i => $row ) {
		$ts   = strtotime( $row['date'] . ' 12:00:00' );
		$tone = '';
		if ( $i === $last ) {
			$tone = 'strong';
		} elseif ( ! $monthly && in_array( (int) gmdate( 'w', $ts ), array( 0, 6 ), true ) ) {
			$tone = 'mid';
		}
		$cols[] = array(
			'label' => ( $monthly || 0 === $i % $every ) ? mankai_portal_deck_day( $row['date'], $monthly ? 'M' : ( 1 === $every ? 'D' : 'M j' ) ) : '',
			/* translators: %s: visitors today */
			'tip'   => ( $i === $last && ! $monthly ) ? sprintf( __( '%s today', 'mankai-crm' ), number_format_i18n( (int) $row['visitors'] ) ) : '',
			'bars'  => array(
				array(
					'value' => (int) $row['visitors'],
					'tone'  => $tone,
					/* translators: 1: date, 2: visitors */
					'title' => sprintf( __( '%1$s: %2$s visitors', 'mankai-crm' ), mankai_portal_deck_day( $row['date'], $monthly ? 'F Y' : 'M j' ), number_format_i18n( (int) $row['visitors'] ) ),
				),
			),
		);
	}
	mankai_portal_deck_chart(
		$cols,
		array(
			'aria' => $monthly ? __( 'Visitors per month', 'mankai-crm' ) : __( 'Visitors per day', 'mankai-crm' ),
			'left' => ! $monthly && $every > 1,
		)
	);
	if ( ! $monthly ) {
		mankai_portal_deck_legend(
			array(
				'soft'   => __( 'Weekdays', 'mankai-crm' ),
				'mid'    => __( 'Weekends', 'mankai-crm' ),
				'strong' => __( 'Today', 'mankai-crm' ),
			)
		);
	}
}

/**
 * Slide 2: where visitors came from.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_analytics_render_sources( array $s ) {
	$sources = (array) $s['sources'];
	$direct  = __( 'Direct', 'mankai-crm' );
	$top     = $sources[0] ?? null;
	$title   = ( ! $top || $direct === $top['label'] )
		? __( 'Most visitors came straight to your site', 'mankai-crm' )
		/* translators: %s: where most visitors came from, e.g. Instagram */
		: sprintf( __( 'Most of them found you on %s', 'mankai-crm' ), $top['label'] );
	mankai_portal_deck_h( $title );
	$bits = array();
	foreach ( array_slice( $sources, 0, 3 ) as $src ) {
		$bits[] = $direct === $src['label']
			/* translators: %d: percent of visitors */
			? sprintf( __( '%d%% came straight to your site', 'mankai-crm' ), (int) $src['share'] )
			/* translators: 1: percent of visitors, 2: where they came from */
			: sprintf( __( '%1$d%% came from %2$s', 'mankai-crm' ), (int) $src['share'], $src['label'] );
	}
	if ( $bits ) {
		mankai_portal_deck_p( wp_sprintf( '%l.', $bits ) );
	}
	$rows = array();
	foreach ( $sources as $src ) {
		$rows[] = array(
			'name'  => (string) $src['label'],
			/* translators: %s: number of visitors */
			'sub'   => $direct === $src['label'] ? __( 'Typed in or bookmarked', 'mankai-crm' ) : sprintf( _n( '%s visitor', '%s visitors', (int) $src['visitors'], 'mankai-crm' ), number_format_i18n( (int) $src['visitors'] ) ),
			'pct'   => (int) $src['share'],
			'value' => (int) $src['share'] . '%',
		);
	}
	mankai_portal_deck_bar_rows( $rows );
}

/**
 * Slide 3: the most visited pages, and where the booking page ranks.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_analytics_render_pages( array $s ) {
	$pages = (array) $s['pages'];
	$home  = isset( $pages[0] ) && '/' === $pages[0]['path'];
	mankai_portal_deck_h(
		( $home && isset( $pages[1] ) )
			/* translators: %s: second most visited page */
			? sprintf( __( 'After your home page, people went straight to %s', 'mankai-crm' ), $pages[1]['label'] )
			/* translators: %s: most visited page */
			: sprintf( __( '%s is your most visited page', 'mankai-crm' ), $pages[0]['label'] ?? __( 'Home', 'mankai-crm' ) )
	);
	$rank = null;
	foreach ( $pages as $i => $page ) {
		if ( untrailingslashit( (string) $page['path'] ) === untrailingslashit( (string) $s['book_path'] ) ) {
			$rank = $i + 1;
			break;
		}
	}
	$ordinals = array(
		1 => __( 'the most visited page on your site', 'mankai-crm' ),
		2 => __( 'the second most visited page on your site', 'mankai-crm' ),
		3 => __( 'the third most visited page on your site', 'mankai-crm' ),
		4 => __( 'the fourth most visited page on your site', 'mankai-crm' ),
		5 => __( 'the fifth most visited page on your site', 'mankai-crm' ),
	);
	mankai_portal_deck_p(
		isset( $ordinals[ $rank ] )
			/* translators: %s: e.g. "the third most visited page on your site" */
			? sprintf( __( 'Your booking page was %s.', 'mankai-crm' ), $ordinals[ $rank ] )
			/* translators: %s: visits to the booking page */
			: sprintf( _n( 'Your booking page had %s visit.', 'Your booking page had %s visits.', (int) $s['book'], 'mankai-crm' ), number_format_i18n( (int) $s['book'] ) )
	);
	$max  = max( 1, (int) ( $pages[0]['visitors'] ?? 1 ) );
	$rows = array();
	foreach ( $pages as $page ) {
		$rows[] = array(
			'name'  => (string) $page['label'],
			'sub'   => (string) $page['path'],
			'pct'   => 100 * (int) $page['visitors'] / $max,
			'value' => number_format_i18n( (int) $page['visitors'] ),
		);
	}
	mankai_portal_deck_bar_rows( $rows, 'teal' );
}

/**
 * Slide 4: visited, opened the booking page, inquired, got a quote, booked.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_analytics_render_funnel( array $s ) {
	$crm   = (array) $s['crm'];
	$words = mankai_portal_analytics_period_words( (int) $s['range']['days'] );
	mankai_portal_deck_h(
		sprintf(
			/* translators: 1: people who opened the booking page, 2: bookings */
			_n( '%1$s person opened your booking page, and %2$s booked', '%1$s people opened your booking page, and %2$s booked', (int) $s['book'], 'mankai-crm' ),
			number_format_i18n( (int) $s['book'] ),
			number_format_i18n( (int) $crm['booked'] )
		)
	);
	mankai_portal_deck_p(
		(float) $crm['booked_value'] > 0
			/* translators: 1: value of the bookings, 2: e.g. "in the last 30 days" */
			? sprintf( __( "That's %1\$s in new sessions booked on your website %2\$s.", 'mankai-crm' ), mankai_portal_analytics_money( (float) $crm['booked_value'] ), $words['period'] )
			: __( 'Sessions booked on your website show up here as they come in.', 'mankai-crm' )
	);
	mankai_portal_deck_flow(
		array(
			array( (int) $s['visitors'], __( 'Visited your site', 'mankai-crm' ) ),
			array( (int) $s['book'], __( 'Opened the booking page', 'mankai-crm' ) ),
			array( (int) $crm['inquiries'], __( 'Sent an inquiry', 'mankai-crm' ) ),
			array( (int) $crm['quoted'], __( 'Got a quote', 'mankai-crm' ) ),
			array( (int) $crm['booked'], __( 'Booked a session', 'mankai-crm' ) ),
		)
	);
}

/**
 * The recap line at the end.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_analytics_render_finale( array $s ) {
	$crm   = (array) $s['crm'];
	$words = mankai_portal_analytics_period_words( (int) $s['range']['days'] );
	$lead  = sprintf(
		/* translators: 1: number of visitors with its word, 2: booking page visits with their words, 3: inquiries with their word */
		__( '%1$s, %2$s, %3$s and ', 'mankai-crm' ),
		/* translators: %s: visitors */
		sprintf( _n( '%s visitor', '%s visitors', (int) $s['visitors'], 'mankai-crm' ), number_format_i18n( (int) $s['visitors'] ) ),
		/* translators: %s: visits to the booking page */
		sprintf( _n( '%s booking page visit', '%s booking page visits', (int) $s['book'], 'mankai-crm' ), number_format_i18n( (int) $s['book'] ) ),
		/* translators: %s: inquiries */
		sprintf( _n( '%s inquiry', '%s inquiries', (int) $crm['inquiries'], 'mankai-crm' ), number_format_i18n( (int) $crm['inquiries'] ) )
	);
	$bold = __( 'no bookings yet', 'mankai-crm' );
	if ( (int) $crm['booked'] > 0 && (float) $crm['booked_value'] > 0 ) {
		/* translators: 1: bookings, 2: their value */
		$bold = sprintf( _n( '%1$s booking worth %2$s', '%1$s bookings worth %2$s', (int) $crm['booked'], 'mankai-crm' ), number_format_i18n( (int) $crm['booked'] ), mankai_portal_analytics_money( (float) $crm['booked_value'] ) );
	} elseif ( (int) $crm['booked'] > 0 ) {
		/* translators: %s: bookings */
		$bold = sprintf( _n( '%s booking', '%s bookings', (int) $crm['booked'], 'mankai-crm' ), number_format_i18n( (int) $crm['booked'] ) );
	}
	mankai_portal_deck_finale( $words['recap'], $lead, $bold );
}
