<?php
/**
 * The phone Calendar page's data: the month shown, its grid, and the agenda days.
 *
 * Moved out of renderers.php (sweep 5, 2026-10) so each phone data builder there stays under 100 lines; the code is
 * the same code, in the same order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the month shown: its grid, labels, links and the events grouped by day.
 *
 * @param DateTimeImmutable $today_dt   Today at noon in the site's time zone.
 * @param DateTimeZone      $tz         The site's time zone.
 * @param bool              $use_portal Whether MkPortal URLs are available.
 * @return array{month_data: array<string, mixed>, by_day: array<string, array<int, array<string, mixed>>>}
 */
function mankai_mobile_calendar_month_view( $today_dt, $tz, $use_portal ) {
	// Month view data - events for the visible grid (dots + day overlay).
	$window         = mankai_mobile_calendar_month_window( $today_dt, $tz );
	$month_year     = $window['month_year'];
	$month_start_dt = $window['month_start_dt'];
	$month_end_dt   = $window['month_end_dt'];
	$month_end_str  = $window['month_end_str'];

	$month_grid = mankai_mobile_calendar_month_grid( $month_start_dt, $month_end_dt );

	$prev_month_dt  = $month_start_dt->modify( '-1 month' );
	$next_month_dt  = $month_start_dt->modify( '+1 month' );
	$cal_base_args  = array( 'cp_surface' => 'mobile' );
	$month_prev_url = $use_portal
		? mankai_admin_portal_url( 'calendar', array_merge( $cal_base_args, array( 'cp_cal_month' => $prev_month_dt->format( 'Y-m' ) ) ) )
		: add_query_arg( array_merge( array( 'page' => 'mankai-crm-menu-calendar' ), $cal_base_args, array( 'cp_cal_month' => $prev_month_dt->format( 'Y-m' ) ) ), admin_url( 'admin.php' ) );
	$month_next_url = $use_portal
		? mankai_admin_portal_url( 'calendar', array_merge( $cal_base_args, array( 'cp_cal_month' => $next_month_dt->format( 'Y-m' ) ) ) )
		: add_query_arg( array_merge( array( 'page' => 'mankai-crm-menu-calendar' ), $cal_base_args, array( 'cp_cal_month' => $next_month_dt->format( 'Y-m' ) ) ), admin_url( 'admin.php' ) );

	$month_label = mankai_portal_client_date( 'month_year', $month_start_dt->getTimestamp() );

	$dow_labels = array();
	$week_start = $month_start_dt->modify( '-' . mankai_mobile_calendar_lead_days( $month_start_dt ) . ' days' );
	for ( $i = 0; $i < 7; $i++ ) {
		$dow_labels[] = mankai_portal_client_date( 'weekday_abbr', $week_start->modify( '+' . $i . ' days' )->getTimestamp() );
	}

	$grid_start = isset( $month_grid[0]['ymd'] ) ? (string) $month_grid[0]['ymd'] : $month_start_dt->format( 'Y-m-d' );
	$grid_end   = $month_end_str;
	if ( $month_grid ) {
		$grid_last = $month_grid[ count( $month_grid ) - 1 ];
		if ( ! empty( $grid_last['ymd'] ) ) {
			$grid_end = (string) $grid_last['ymd'];
		}
	}

	$events = mankai_cal_get_all_events( $grid_start, $grid_end );
	if ( ! is_array( $events ) ) {
		$events = array();
	}
	$by_day = mankai_mobile_calendar_group_events_by_day( $events, $grid_start, $grid_end );

	$month_data = array(
		'month_label'   => $month_label,
		'current_month' => $month_year,
		'grid'          => $month_grid,
		'tiles'         => mankai_mobile_calendar_month_tiles( $by_day, $month_grid, (array) mankai_cal_get_availability() ),
		'prev_url'      => $month_prev_url,
		'next_url'      => $month_next_url,
		'dow_labels'    => $dow_labels,
	);

	return array(
		'month_data' => $month_data,
		'by_day'     => $by_day,
	);
}

/**
 * Works out which month the request asks for (the current month when it asks for none or for nonsense).
 *
 * @param DateTimeImmutable $today_dt Today at noon in the site's time zone.
 * @param DateTimeZone      $tz       The site's time zone.
 * @return array{month_year: string, month_start_dt: DateTimeImmutable, month_end_dt: DateTimeImmutable, month_end_str: string}
 */
function mankai_mobile_calendar_month_window( $today_dt, $tz ) {
	$month_year = mankai_request_get_text( 'cp_cal_month' );
	if ( $month_year && preg_match( '/^\d{4}-\d{2}$/', $month_year ) ) {
		$month_start_str = $month_year . '-01';
	} else {
		$month_start_str = $today_dt->format( 'Y-m-01' );
		$month_year      = $today_dt->format( 'Y-m' );
	}
	try {
		$month_start_dt = new DateTimeImmutable( $month_start_str . ' 00:00:00', $tz );
		$month_end_dt   = $month_start_dt->modify( 'last day of this month' );
		$month_end_str  = $month_end_dt->format( 'Y-m-d' );
	} catch ( Exception $e ) {
		$month_start_dt = $today_dt->modify( 'first day of this month' );
		$month_end_dt   = $today_dt->modify( 'last day of this month' );
		$month_end_str  = $month_end_dt->format( 'Y-m-d' );
	}

	return array(
		'month_year'     => $month_year,
		'month_start_dt' => $month_start_dt,
		'month_end_dt'   => $month_end_dt,
		'month_end_str'  => $month_end_str,
	);
}

/**
 * How many days of the month before the grid shows ahead of a month's first day: the first day's place in a week that
 * starts on the calendar's week start (Sunday in the site's language, the staff language's day otherwise).
 *
 * @param DateTimeImmutable $month_start_dt First day of the month.
 * @return int 0 to 6.
 */
function mankai_mobile_calendar_lead_days( $month_start_dt ) {
	return ( (int) $month_start_dt->format( 'w' ) - mankai_cal_week_start() + 7 ) % 7;
}

/**
 * Builds the month grid: the days of the weeks the month touches, padded with the neighbouring months' days.
 *
 * @param DateTimeImmutable $month_start_dt First day of the month.
 * @param DateTimeImmutable $month_end_dt   Last day of the month.
 * @return array<int, array{day: string, ymd: string, other_month: bool}>
 */
function mankai_mobile_calendar_month_grid( $month_start_dt, $month_end_dt ) {
	$month_grid    = array();
	$dow_start     = mankai_mobile_calendar_lead_days( $month_start_dt );
	$days_in_month = (int) $month_end_dt->format( 'd' );

	// Previous month padding.
	if ( $dow_start > 0 ) {
		$prev_month_last = $month_start_dt->modify( '-1 day' );
		$prev_last_day   = (int) $prev_month_last->format( 'd' );
		for ( $i = $dow_start - 1; $i >= 0; $i-- ) {
			$d            = $prev_last_day - $i;
			$ymd          = $prev_month_last->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			$month_grid[] = array(
				'day'         => (string) $d,
				'ymd'         => $ymd,
				'other_month' => true,
			);
		}
	}

	for ( $d = 1; $d <= $days_in_month; $d++ ) {
		$ymd          = $month_start_dt->format( 'Y-m-' ) . str_pad( (string) $d, 2, '0', STR_PAD_LEFT );
		$month_grid[] = array(
			'day'         => (string) $d,
			'ymd'         => $ymd,
			'other_month' => false,
		);
	}

	$remaining = 7 - ( count( $month_grid ) % 7 );
	if ( $remaining < 7 ) {
		$next_month_first = $month_end_dt->modify( '+1 day' );
		for ( $d = 1; $d <= $remaining; $d++ ) {
			$ymd          = $next_month_first->format( 'Y-m-' ) . str_pad( (string) $d, 2, '0', STR_PAD_LEFT );
			$month_grid[] = array(
				'day'         => (string) $d,
				'ymd'         => $ymd,
				'other_month' => true,
			);
		}
	}

	return $month_grid;
}

/**
 * Builds the agenda: one group per day with its event rows.
 *
 * @param array<string, array<int, mixed>> $by_day     Events keyed by day.
 * @param bool                             $use_portal Whether MkPortal URLs are available.
 * @return array<int, array{date_ymd: string, rows: array<int, array<string, mixed>>}>
 */
function mankai_mobile_calendar_day_groups( $by_day, $use_portal ) {
	$day_groups = array();
	foreach ( $by_day as $ymd => $rows ) {
		$out_rows = array();
		foreach ( (array) $rows as $ev ) {
			if ( is_array( $ev ) ) {
				$out_rows[] = mankai_mobile_calendar_build_agenda_row( $ev, $use_portal );
			}
		}
		$day_groups[] = array(
			'date_ymd' => $ymd,
			'rows'     => $out_rows,
		);
	}

	return $day_groups;
}
