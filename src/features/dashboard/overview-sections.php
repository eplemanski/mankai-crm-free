<?php
/**
 * Overview sections: the card head, Coming up, Money, the page script and
 * the "Get set up" dialog. Page frame and greeting: overview-page.php. The To do
 * card: overview-todo.php. The Activity card: overview-activity.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money for a bar label or a Money figure, in the site currency unless told otherwise.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_dashboard_overview_money( $amount, $currency = '' ) {
	if ( function_exists( 'mankai_portal_enhanced_format_money' ) ) {
		return mankai_portal_enhanced_format_money( $amount, $currency );
	}
	return function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $amount, $currency ) : number_format( (float) $amount, 2 );
}

/**
 * Card header shared by the Overview cards.
 *
 * @param string        $icon  Icon key.
 * @param string        $tone  Icon colour.
 * @param string        $title Title.
 * @param string        $desc  Line under the title.
 * @param callable|null $aside Prints the right-hand control.
 * @param string        $desc_attr Extra attribute on the description (a script hook).
 * @return void
 */
function mankai_dashboard_overview_card_head( $icon, $tone, $title, $desc, $aside = null, $desc_attr = '' ) {
	echo '<header class="cp-ov-card__head"><span class="cp-ov-icon' . ( '' !== $tone ? ' cp-ov-icon--' . esc_attr( $tone ) : '' ) . '">';
	mankai_dashboard_overview_echo_icon( $icon );
	echo '</span><div class="cp-ov-card__heading"><h2 class="cp-ov-card__title">' . esc_html( $title ) . '</h2>';
	if ( '' !== $desc ) {
		echo '<p class="cp-ov-card__desc"' . ( '' !== $desc_attr ? ' ' . esc_attr( $desc_attr ) : '' ) . '>' . esc_html( $desc ) . '</p>';
	}
	echo '</div>';
	if ( is_callable( $aside ) ) {
		echo '<div class="cp-ov-card__aside">';
		call_user_func( $aside );
		echo '</div>';
	}
	echo '</header>';
}

/**
 * Coming up: seven day buttons, then the chosen day's sessions.
 *
 * @param array<string,mixed> $week       From mankai_dashboard_overview_week().
 * @param bool                $use_portal CRM shell URLs.
 * @return void
 */
function mankai_dashboard_overview_render_coming_up( array $week, $use_portal ) {
	$card    = mankai_dashboard_overview_coming_up( $week, $use_portal );
	$cal_url = $card['cal_url'];

	echo '<section class="cp-ov-card cp-ov-card--coming">';
	mankai_dashboard_overview_card_head(
		'calendar',
		'',
		__( 'Coming up', 'mankai-crm' ),
		$card['desc'],
		static function () use ( $cal_url ) {
			echo '<a class="cp-ov-link" href="' . esc_url( $cal_url ) . '">' . esc_html__( 'Calendar', 'mankai-crm' );
			mankai_dashboard_overview_echo_icon( 'chevr' );
			echo '</a>';
		}
	);
	echo '<div class="cp-ov-card__body">';
	echo '<div class="cp-ov-days" role="group" aria-label="' . esc_attr__( 'Pick a day', 'mankai-crm' ) . '">';
	$chosen = $card['days'][0];
	foreach ( $card['days'] as $day ) {
		if ( $day['on'] ) {
			$chosen = $day;
		}
		echo '<button type="button" class="cp-ov-day' . ( $day['n'] ? ' has-items' : '' ) . ( $day['on'] ? ' is-on' : '' ) . '" data-day="' . esc_attr( $day['ymd'] ) . '" data-label="' . esc_attr( $day['label'] ) . '" data-name="' . esc_attr( $day['name'] ) . '" data-date="' . esc_attr( $day['date'] ) . '" data-count="' . esc_attr( $day['count'] ) . '" aria-pressed="' . ( $day['on'] ? 'true' : 'false' ) . '"><small class="cp-ov-day__dow">' . esc_html( $day['dow'] ) . '</small><b class="cp-ov-day__num">' . esc_html( $day['day'] ) . '</b></button>';
	}
	echo '</div>';
	echo '<div class="cp-ov-dayhead"><b data-dayhead-name>' . esc_html( $chosen['name'] ) . '</b><span data-dayhead-date>' . esc_html( $chosen['date'] ) . '</span><span class="cp-ov-count" data-dayhead-count' . ( $chosen['n'] ? '' : ' hidden' ) . '>' . esc_html( $chosen['count'] ) . '</span></div>';
	echo '<div class="cp-ov-sessions" data-limit="' . esc_attr( (string) $card['limit'] ) . '" data-cal="' . esc_url( $cal_url ) . '">';
	foreach ( $card['sessions'] as $row ) {
		mankai_dashboard_overview_render_session_row( $row );
	}
	if ( 0 === $chosen['n'] ) {
		echo '<p class="cp-ov-empty">' . esc_html( $chosen['empty'] ) . '</p>';
	} elseif ( '' !== $chosen['more'] ) {
		echo '<p class="cp-ov-more">' . esc_html( $chosen['more'] ) . ' · <a href="' . esc_url( $cal_url ) . '">' . esc_html__( 'View all', 'mankai-crm' ) . '</a></p>';
	}
	echo '</div>';
	/**
	 * Fires under the day's sessions, inside the card, for a row as wide as the list that asks the studio to switch
	 * something on or deal with a note (calendar/location-services-notice.php: golden hour and address lookups
	 * are off, while they were in use before they became switches).
	 */
	do_action( 'mankai_dashboard_overview_coming_up_footer' );
	echo '</div></section>';
}

/**
 * What Coming up shows, as data: the line under the title, the calendar's address, how many sessions a day lists,
 * the seven days (each with its words, its count, whether it is the day shown first, the line it shows when it has
 * nothing and the "N more" line when it has more than the list holds) and every session of the week in order, each
 * marked hidden when it is not on the day shown first or is past the list, and the first of that day marked next.
 *
 * @param array<string,mixed> $week       From mankai_dashboard_overview_week().
 * @param bool                $use_portal CRM shell URLs.
 * @return array{desc:string,cal_url:string,limit:int,default:string,days:array<int,array<string,mixed>>,sessions:array<int,array<string,mixed>>}
 */
function mankai_dashboard_overview_coming_up( array $week, $use_portal ) {
	$limit   = function_exists( 'mankai_dashboard_coming_up_day_limit' ) ? (int) mankai_dashboard_coming_up_day_limit() : 3;
	$default = (string) $week['default'];
	$days    = array();
	foreach ( $week['days'] as $day ) {
		$n      = count( $week['by_day'][ $day['ymd'] ] ?? array() );
		$extra  = $n - $limit;
		$days[] = array(
			'ymd'   => (string) $day['ymd'],
			'dow'   => (string) $day['dow'],
			'day'   => (string) $day['day'],
			'label' => (string) $day['label'],
			'name'  => (string) $day['name'],
			'date'  => (string) $day['date'],
			'n'     => $n,
			'on'    => $day['ymd'] === $default,
			/* translators: %d: sessions that day */
			'count' => sprintf( _n( '%d session', '%d sessions', $n, 'mankai-crm' ), $n ),
			/* translators: %s: "today" or a weekday */
			'empty' => sprintf( __( 'Nothing booked %s.', 'mankai-crm' ), $day['label'] ),
			/* translators: %d: more sessions that day */
			'more'  => $extra > 0 ? sprintf( _n( '%d more session this day', '%d more sessions this day', $extra, 'mankai-crm' ), $extra ) : '',
		);
	}
	$sessions    = array();
	$next_marked = false;
	foreach ( $week['days'] as $day ) {
		foreach ( ( $week['by_day'][ $day['ymd'] ] ?? array() ) as $i => $item ) {
			$is_next     = ! $next_marked && ( $day['ymd'] === $default );
			$sessions[]  = mankai_dashboard_overview_session_row_parts( (array) $item ) + array(
				'hidden' => $day['ymd'] !== $default || $i >= $limit,
				'next'   => $is_next,
			);
			$next_marked = $next_marked || $is_next;
		}
	}
	return array(
		/* translators: %d: sessions in the next seven days */
		'desc'     => $week['count'] > 0 ? sprintf( _n( '%d session in the next 7 days', '%d sessions in the next 7 days', $week['count'], 'mankai-crm' ), $week['count'] ) : __( 'Nothing booked in the next 7 days', 'mankai-crm' ),
		'cal_url'  => $use_portal ? mankai_admin_portal_url( 'calendar' ) : admin_url( 'admin.php?page=mankai-crm-menu-calendar' ),
		'limit'    => $limit,
		'default'  => $default,
		'days'     => $days,
		'sessions' => $sessions,
	);
}

/**
 * One session in Coming up: start time, title, length and place, whether it is
 * in golden hour, and what is still missing before the day.
 *
 * @param array<string,mixed> $row From mankai_dashboard_overview_session_row_parts(), with `hidden` (until its day
 *                                 is picked) and `next` (the first session of the day shown first).
 * @return void
 */
function mankai_dashboard_overview_render_session_row( array $row ) {
	echo '<a class="cp-ov-session" data-day="' . esc_attr( $row['day'] ) . '" href="' . esc_url( $row['url'] ) . '"' . ( $row['hidden'] ? ' hidden' : '' ) . '>';
	echo '<span class="cp-ov-session__time' . ( $row['next'] ? ' cp-ov-session__time--next' : '' ) . '"><b class="cp-ov-session__clock">' . esc_html( $row['clock'] ) . '</b>';
	if ( '' !== $row['ampm'] ) {
		echo '<small class="cp-ov-session__ampm">' . esc_html( $row['ampm'] ) . '</small>';
	}
	echo '</span><span class="cp-ov-session__main"><span class="cp-ov-session__title">' . esc_html( $row['title'] ) . '</span>';
	echo '<span class="cp-ov-session__meta"><span class="cp-ov-session__sub">';
	if ( '' !== $row['length'] ) {
		echo '<span>' . esc_html( $row['length'] ) . '</span>';
	}
	if ( '' !== $row['place'] ) {
		echo '' !== $row['length'] ? '<span aria-hidden="true">·</span>' : '';
		mankai_dashboard_overview_echo_icon( 'pin' );
		echo '<span>' . esc_html( $row['place'] ) . '</span>';
	}
	if ( $row['golden'] ) {
		echo '' !== $row['length'] || '' !== $row['place'] ? '<span aria-hidden="true">·</span>' : '';
		echo '<span class="cp-ov-session__gh">';
		mankai_dashboard_overview_echo_icon( 'sun' );
		echo esc_html__( 'In golden hour', 'mankai-crm' ) . '</span>';
	}
	echo '</span>';
	if ( ! empty( $row['ready'] ) ) {
		echo '<span class="cp-ov-ready">';
		foreach ( $row['ready'] as $chip ) {
			echo '<span class="cp-ov-ready__item"><span class="cp-ov-icon cp-ov-icon--xs cp-ov-icon--' . ( $chip['done'] ? 'green' : 'amber' ) . '">';
			mankai_dashboard_overview_echo_icon( $chip['done'] ? 'check' : 'bang', 3 );
			echo '</span>' . esc_html( $chip['label'] ) . '</span>';
		}
		echo '</span>';
	}
	echo '</span></span><span class="cp-ov-session__right">';
	if ( null !== $row['pill'] ) {
		echo '<span class="cp-ov-pill cp-ov-pill--' . esc_attr( $row['pill']['tone'] ) . '">' . esc_html( $row['pill']['text'] ) . '</span>';
	}
	mankai_dashboard_overview_echo_icon( 'chevr' );
	echo '</span></a>';
}

/**
 * What one Coming up row shows: the start time split into clock and am/pm, the title, the length in words, the
 * place, whether it is in golden hour, what is done and missing before the day, and the pill that sums it up
 * (amber with how many are left, green Ready; null when the session needs none of those steps).
 *
 * @param array<string,mixed> $item Row from mankai_dashboard_get_today_data().
 * @return array{id:int,day:string,url:string,clock:string,ampm:string,title:string,length:string,place:string,golden:bool,ready:array<int,array{done:bool,label:string}>,pill:array{tone:string,text:string}|null}
 */
function mankai_dashboard_overview_session_row_parts( array $item ) {
	$sid   = (int) ( $item['event_id'] ?? 0 );
	// "10:00 AM" shows the marker small under the clock; a 24-hour time or one whose marker comes first ("오전 10:00") stays whole.
	$label = trim( (string) ( $item['time_label'] ?? '' ) );
	$parts = preg_match( '/^(\d{1,2}[:.]\d{2})\s+(\S+)$/u', $label, $split ) ? array( $split[1], $split[2] ) : array( $label, '' );
	$ready = array(
		'items' => array(),
		'todo'  => 0,
	);
	if ( function_exists( 'mankai_dashboard_overview_readiness' ) ) {
		$ready = mankai_dashboard_overview_readiness( $sid );
	}
	$pill = null;
	if ( ! empty( $ready['items'] ) ) {
		$pill = array(
			'tone' => $ready['todo'] > 0 ? 'amber' : 'green',
			/* translators: %d: things still to do before the session */
			'text' => $ready['todo'] > 0 ? sprintf( _n( '%d to do', '%d to do', $ready['todo'], 'mankai-crm' ), $ready['todo'] ) : __( 'Ready', 'mankai-crm' ),
		);
	}
	return array(
		'id'     => $sid,
		'day'    => (string) ( $item['date_ymd'] ?? '' ),
		'url'    => (string) ( $item['url'] ?? '#' ),
		'clock'  => (string) ( $parts[0] ?? '' ),
		'ampm'   => (string) ( $parts[1] ?? '' ),
		'title'  => (string) ( $item['title'] ?? '' ),
		'length' => (string) mankai_portal_duration_words( (int) ( $item['slot_duration'] ?? 0 ) ),
		'place'  => $sid ? trim( (string) get_post_meta( $sid, 'mankai_session_location', true ) ) : '',
		'golden' => function_exists( 'mankai_dashboard_overview_in_golden_hour' ) && mankai_dashboard_overview_in_golden_hour( $sid ),
		'ready'  => array_values( (array) ( $ready['items'] ?? array() ) ),
		'pill'   => $pill,
	);
}

/**
 * Money: income and expenses by month, last 3, 6 or 12 months (6 to start), then what is outstanding
 * and what was booked this month. Only for someone who may see the studio's money (the finance check, as
 * on Money review): anyone else gets no Money card.
 *
 * @param bool $use_portal CRM shell URLs.
 * @return void
 */
function mankai_dashboard_overview_render_money( $use_portal = true ) {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}
	$chart       = mankai_dashboard_overview_money_chart();
	$columns     = $chart['columns'];
	$max         = mankai_dashboard_overview_money_max( $columns, 6 );
	$first_shown = count( $columns ) - min( 6, count( $columns ) );

	echo '<section class="cp-ov-card cp-ov-card--money">';
	mankai_dashboard_overview_card_head(
		'dollar',
		'green',
		__( 'Money', 'mankai-crm' ),
		__( 'Income and expenses, the last 6 months.', 'mankai-crm' ),
		'mankai_dashboard_overview_render_money_range',
		'data-money-lead'
	);
	echo '<div class="cp-ov-card__body">';
	if ( '' !== $chart['note'] ) {
		echo '<p class="cp-ov-note">' . esc_html( $chart['note'] ) . '</p>';
	}
	echo '<div class="cp-ov-chart"><div class="cp-ov-chart__plot" role="img" aria-label="' . esc_attr__( 'Monthly income and expenses, last 6 months', 'mankai-crm' ) . '">';
	echo '<div class="cp-ov-chart__grid" aria-hidden="true"><i class="cp-ov-chart__line"></i><i class="cp-ov-chart__line"></i><i class="cp-ov-chart__line"></i><i class="cp-ov-chart__line"></i></div>';
	foreach ( $columns as $i => $col ) {
		echo '<div class="cp-ov-chart__col" data-income="' . esc_attr( (string) $col['income'] ) . '" data-expense="' . esc_attr( (string) $col['expense'] ) . '"' . ( $i < $first_shown ? ' hidden' : '' ) . '>';
		mankai_dashboard_overview_render_money_bar( 'in', mankai_dashboard_overview_money_bar_pct( $col['income'], $max ), $col['in_label'] );
		mankai_dashboard_overview_render_money_bar( 'out', mankai_dashboard_overview_money_bar_pct( $col['expense'], $max ), $col['out_label'] );
		echo '</div>';
	}
	echo '</div><div class="cp-ov-chart__labels">';
	foreach ( $columns as $i => $col ) {
		echo '<span' . ( $col['now'] ? ' class="is-now"' : '' ) . ( $i < $first_shown ? ' hidden' : '' ) . '>' . esc_html( $col['month'] ) . '</span>';
	}
	echo '</div></div>';
	echo '<p class="cp-ov-legend"><span><i class="cp-ov-swatch cp-ov-swatch--in"></i>' . esc_html__( 'Income', 'mankai-crm' ) . '</span><span><i class="cp-ov-swatch cp-ov-swatch--out"></i>' . esc_html__( 'Expenses', 'mankai-crm' ) . '</span></p>';
	mankai_dashboard_overview_render_money_figures( $use_portal );
	echo '</div></section>';
}

/**
 * The Money chart as data, from the Money review's own ledger so this card and that page always agree: the charted
 * currency, the line naming money that moved in other currencies ('' when none), and the last 12 months oldest
 * first, each with its income and expenses, its month's name, whether it is this month, and the amount on top of
 * each bar.
 *
 * @return array{currency:string,note:string,columns:array<int,array{income:float,expense:float,month:string,now:bool,in_label:string,out_label:string}>}
 */
function mankai_dashboard_overview_money_chart() {
	$fin     = function_exists( 'mankai_portal_money_review_months_back' ) ? mankai_portal_money_review_months_back( 12 ) : array();
	$series  = array_values( (array) ( $fin['series'] ?? array() ) );
	$cur     = strtoupper( (string) ( $fin['currency'] ?? '' ) );
	$last    = count( $series ) - 1;
	$columns = array();
	foreach ( $series as $i => $m ) {
		$in        = (float) ( $m['income'] ?? 0 );
		$out       = (float) ( $m['expense'] ?? 0 );
		$columns[] = array(
			'income'    => $in,
			'expense'   => $out,
			'month'     => (string) ( $m['label'] ?? ( $m['month'] ?? '' ) ),
			'now'       => $i === $last,
			'in_label'  => function_exists( 'mankai_dashboard_money_bar_label' ) ? (string) mankai_dashboard_money_bar_label( $in, $cur ) : '',
			'out_label' => function_exists( 'mankai_dashboard_money_bar_label' ) ? (string) mankai_dashboard_money_bar_label( $out, $cur ) : '',
		);
	}
	return array(
		'currency' => $cur,
		'note'     => mankai_dashboard_overview_other_currencies_text( $fin, $cur ),
		'columns'  => $columns,
	);
}

/**
 * The largest income or expense among the last $months columns: what a full bar stands for (at least 1).
 *
 * @param array<int,array<string,mixed>> $columns From mankai_dashboard_overview_money_chart().
 * @param int                            $months  How many months the chart shows.
 * @return float
 */
function mankai_dashboard_overview_money_max( array $columns, $months ) {
	$max = 1.0;
	foreach ( array_slice( $columns, -max( 1, (int) $months ) ) as $col ) {
		$max = max( $max, (float) $col['income'], (float) $col['expense'] );
	}
	return $max;
}

/**
 * A bar's height in percent of the tallest: 0 for nothing, at least 1 for something.
 *
 * @param float $amount Amount.
 * @param float $max    Largest amount in view.
 * @return int
 */
function mankai_dashboard_overview_money_bar_pct( $amount, $max ) {
	return $amount < 1 ? 0 : max( 1, min( 100, (int) round( 100 * $amount / max( 1.0, (float) $max ) ) ) );
}

/**
 * The two flat lines under the Money legend: what is outstanding and how much of it is past due, and
 * what was booked this month. Outstanding is the invoice snapshot's, the same rows the To do card's
 * Payments past due group counts and the Invoices list shows (mankai_dashboard_overview_outstanding()), so
 * the page never has two past due totals; it is left out for a user who may not see the studio's money.
 * Booked this month is the figure the summary tile showed (mankai_dashboard_overview_booked_this_month()).
 *
 * @param bool $use_portal CRM shell URLs.
 * @return void
 */
function mankai_dashboard_overview_render_money_figures( $use_portal ) {
	echo '<ul class="cp-ov-figures" role="list">';
	foreach ( mankai_dashboard_overview_money_lines( $use_portal ) as $line ) {
		echo '<li class="cp-ov-figures__item"><a class="cp-ov-figure" href="' . esc_url( $line['url'] ) . '"><b class="cp-ov-figure__label">' . esc_html( $line['label'] ) . '</b><span class="cp-ov-figure__value">' . esc_html( $line['value'] ) . '</span>';
		mankai_dashboard_overview_echo_icon( 'chevr' );
		echo '</a></li>';
	}
	echo '</ul>';
}

/**
 * The lines under the Money legend as data, each its list's address, its label and its figures in words.
 *
 * @param bool $use_portal CRM shell URLs.
 * @return array<int,array{url:string,label:string,value:string}>
 */
function mankai_dashboard_overview_money_lines( $use_portal ) {
	$booked = mankai_dashboard_overview_booked_this_month();
	$owed   = function_exists( 'mankai_dashboard_overview_outstanding' ) ? mankai_dashboard_overview_outstanding() : array();
	$url    = static function ( $route, $legacy, array $args = array() ) use ( $use_portal ) {
		return $use_portal ? mankai_admin_portal_url( $route, $args ) : add_query_arg( $args, admin_url( 'admin.php?page=' . $legacy ) );
	};

	/* translators: %d: sessions booked this month */
	$sessions = sprintf( _n( '%d session', '%d sessions', $booked['count'], 'mankai-crm' ), $booked['count'] );
	/* translators: %s: signed percent change, e.g. +37% */
	$change = null === $booked['change'] ? '' : ' · ' . sprintf( __( '%s vs last month', 'mankai-crm' ), ( $booked['change'] >= 0 ? '+' : '' ) . $booked['change'] . '%' );

	$lines = array();
	if ( $owed ) {
		/* translators: %s: amount that is past due */
		$late    = $owed['late'] > 0 ? sprintf( __( '%s past due', 'mankai-crm' ), mankai_dashboard_overview_money( $owed['late'], $owed['currency'] ) ) : __( 'nothing past due', 'mankai-crm' );
		$others  = $owed['other'] && function_exists( 'mankai_portal_enhanced_other_currency_note' ) ? mankai_portal_enhanced_other_currency_note( $owed['other'], $owed['currency'] ) : '';
		$lines[] = array(
			'url'   => (string) $url( 'invoices', 'mankai-crm-menu-invoices', array( 'cp_view' => 'outstanding' ) ),
			'label' => __( 'Outstanding', 'mankai-crm' ),
			'value' => mankai_dashboard_overview_money( $owed['owed'], $owed['currency'] ) . ' · ' . $late . ( '' !== $others ? ' · ' . $others : '' ),
		);
	}
	$lines[] = array(
		'url'   => (string) $url( 'sessions', 'mankai-crm-menu-sessions' ),
		'label' => __( 'Booked this month', 'mankai-crm' ),
		'value' => mankai_dashboard_overview_money( $booked['value'], $booked['currency'] ) . ' · ' . $sessions . $change,
	);
	return $lines;
}

/**
 * The 3 mo / 6 mo / 1 yr switch in the Money header, and the way to Money review.
 *
 * @return void
 */
function mankai_dashboard_overview_render_money_range() {
	echo '<div class="cp-ov-seg cp-ov-money-range" role="group" aria-label="' . esc_attr__( 'Chart range', 'mankai-crm' ) . '">';
	foreach ( mankai_dashboard_overview_money_ranges() as $months => $label ) {
		echo '<button type="button" class="cp-ov-seg__btn' . ( 6 === $months ? ' is-on' : '' ) . '" data-months="' . esc_attr( (string) $months ) . '" aria-pressed="' . ( 6 === $months ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	echo '</div>';
	if ( function_exists( 'mankai_portal_money_review_url' ) ) {
		echo '<a class="cp-ov-iconlink" href="' . esc_url( mankai_portal_money_review_url() ) . '" title="' . esc_attr__( 'Money review', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Open Money review', 'mankai-crm' ) . '">';
		mankai_dashboard_overview_echo_icon( 'chevr' );
		echo '</a>';
	}
}

/**
 * The chart's ranges: months => the switch's word for it.
 *
 * @return array<int,string>
 */
function mankai_dashboard_overview_money_ranges() {
	return array(
		3  => __( '3 mo', 'mankai-crm' ),
		6  => __( '6 mo', 'mankai-crm' ),
		12 => __( '1 yr', 'mankai-crm' ),
	);
}

/**
 * One bar with its amount on top.
 *
 * @param string $kind  in|out.
 * @param int    $pct   Height in percent (mankai_dashboard_overview_money_bar_pct()).
 * @param string $label The amount on top ('' for nothing).
 * @return void
 */
function mankai_dashboard_overview_render_money_bar( $kind, $pct, $label ) {
	$kind = 'out' === $kind ? 'out' : 'in';
	echo '<div class="cp-ov-chart__barwrap cp-ov-chart__barwrap--' . esc_attr( $kind ) . '"><b class="cp-ov-chart__amt">' . esc_html( $label ) . '</b><div class="cp-ov-chart__bar cp-ov-chart__bar--' . esc_attr( $kind ) . '" style="height: ' . esc_attr( (string) (int) $pct ) . '%"></div></div>';
}

/**
 * Money that moved in another currency is named, not added to the site-currency bars.
 *
 * @param array<string,mixed> $fin Series bundle.
 * @param string              $cur Charted currency.
 * @return string The line ('Not charted: ...'), '' when nothing moved in another currency.
 */
function mankai_dashboard_overview_other_currencies_text( array $fin, $cur ) {
	$notes = array();
	foreach ( (array) ( $fin['by_currency'] ?? array() ) as $code => $bucket ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( '' === $code || $code === $cur || ! is_array( $bucket ) ) {
			continue;
		}
		$in  = (float) ( $bucket['income'] ?? 0 );
		$out = (float) ( $bucket['expense'] ?? 0 );
		if ( abs( $in ) < 0.01 && abs( $out ) < 0.01 ) {
			continue;
		}
		/* translators: 1: income, 2: expenses, in another currency */
		$notes[] = sprintf( __( '%1$s income · %2$s expenses', 'mankai-crm' ), mankai_dashboard_overview_money( $in, $code ), mankai_dashboard_overview_money( $out, $code ) );
	}
	/* translators: %s: amounts in currencies other than the site's own */
	return $notes ? sprintf( __( 'Not charted: %s.', 'mankai-crm' ), implode( ' · ', $notes ) ) : '';
}

/**
 * The page script and its strings.
 *
 * @return void
 */
function mankai_dashboard_overview_print_script() {
	if ( ! function_exists( 'mankai_portal_print_script_file' ) ) {
		return;
	}
	mankai_portal_print_script_file(
		'mankai-dashboard-board',
		'assets/js/dashboard-board.js',
		array(
			'mankaiDashboardBoard' => array(
				'i18n' => array(
					/* translators: %d: how many more sessions that day (one) */
					'moreOne'  => __( '%d more session this day', 'mankai-crm' ),
					/* translators: %d: how many more sessions that day (several) */
					'moreMany' => __( '%d more sessions this day', 'mankai-crm' ),
					'viewAll'  => __( 'View all', 'mankai-crm' ),
					/* translators: %s: "today" or a weekday */
					'emptyDay' => __( 'Nothing booked %s.', 'mankai-crm' ),
					'lead3'    => __( 'Income and expenses, the last 3 months.', 'mankai-crm' ),
					'lead6'    => __( 'Income and expenses, the last 6 months.', 'mankai-crm' ),
					'lead12'   => __( 'Income and expenses, the last 12 months.', 'mankai-crm' ),
					'aria3'    => __( 'Monthly income and expenses, last 3 months', 'mankai-crm' ),
					'aria6'    => __( 'Monthly income and expenses, last 6 months', 'mankai-crm' ),
					'aria12'   => __( 'Monthly income and expenses, last 12 months', 'mankai-crm' ),
				),
			),
		)
	);
}
