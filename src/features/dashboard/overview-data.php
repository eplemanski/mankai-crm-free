<?php
/**
 * Overview data that the older dashboard did not compute: sessions booked this
 * month (against the same days last month), and whether each upcoming session
 * is ready.
 *
 * The money sums are kept in small pure functions (tests/DashboardOverviewDataTest.php)
 * so the WordPress queries around them stay thin.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This month so far and the same stretch of last month, as Y-m-d bounds.
 *
 * Comparing month-to-date with a whole previous month would make every early
 * month look like a collapse, so last month is cut at the same day number (or
 * its last day, whichever comes first).
 *
 * @param string $today_ymd Today, Y-m-d.
 * @return array{start:string,end:string,prev_start:string,prev_end:string}
 */
function mankai_dashboard_overview_month_bounds( $today_ymd ) {
	$ts         = strtotime( (string) $today_ymd . ' 12:00:00' );
	$day        = (int) gmdate( 'j', $ts );
	$first      = gmdate( 'Y-m-01', $ts );
	$prev_first = gmdate( 'Y-m-01', strtotime( $first . ' 12:00:00 -1 month' ) );
	$prev_days  = (int) gmdate( 't', strtotime( $prev_first . ' 12:00:00' ) );
	$prev_end   = gmdate( 'Y-m-', strtotime( $prev_first . ' 12:00:00' ) ) . str_pad( (string) min( $day, $prev_days ), 2, '0', STR_PAD_LEFT );
	return array(
		'start'      => $first,
		'end'        => gmdate( 'Y-m-d', $ts ),
		'prev_start' => $prev_first,
		'prev_end'   => $prev_end,
	);
}

/**
 * Count and value of booked sessions, in one currency.
 *
 * Cancelled sessions and no-shows are not bookings. A session in another
 * currency is counted but its value is left out rather than added to unlike units.
 *
 * @param array<int,array{status:string,total:float|int|string,currency:string}> $rows     Session rows.
 * @param string                                                                 $currency Currency to sum.
 * @return array{count:int,value:float}
 */
function mankai_dashboard_overview_sum_bookings( array $rows, $currency ) {
	$currency = strtoupper( (string) $currency );
	$count    = 0;
	$value    = 0.0;
	foreach ( $rows as $row ) {
		$status = strtolower( (string) ( $row['status'] ?? '' ) );
		if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
			continue;
		}
		++$count;
		$own = strtoupper( (string) ( $row['currency'] ?? '' ) );
		if ( '' === $own || $own === $currency ) {
			$value += is_numeric( $row['total'] ?? null ) ? (float) $row['total'] : 0.0;
		}
	}
	return array(
		'count' => $count,
		'value' => round( $value, 2 ),
	);
}

/**
 * Sessions booked between two dates. The booking page stamps `_mankai_booked_at`
 * with the local date; a session without the stamp (added by hand, or older)
 * counts on the day it was created, the same rule the workflow engine uses.
 *
 * @param string $start_ymd   First day.
 * @param string $end_ymd     Last day.
 * @param bool   $online_only Only sessions booked through the booking page.
 * @return array<int,int> Session IDs.
 */
function mankai_dashboard_overview_booked_session_ids( $start_ymd, $end_ymd, $online_only = false ) {
	$base = array(
		'post_type'      => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	);
	$ids  = get_posts(
		$base + array(
			'meta_query' => array(
				array(
					'key'     => '_mankai_booked_at',
					'value'   => array( $start_ymd, $end_ymd ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);
	if ( ! $online_only ) {
		$by_hand = get_posts(
			$base + array(
				'date_query' => array(
					array(
						'after'     => $start_ymd . ' 00:00:00',
						'before'    => $end_ymd . ' 23:59:59',
						'inclusive' => true,
					),
				),
				'meta_query' => array(
					array(
						'key'     => '_mankai_booked_at',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$ids     = array_merge( $ids, $by_hand );
	}
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * Rows for mankai_dashboard_overview_sum_bookings(): status, price and currency.
 *
 * @param array<int,int> $ids Session IDs.
 * @return array<int,array{status:string,total:mixed,currency:string}>
 */
function mankai_dashboard_overview_session_rows( array $ids ) {
	if ( $ids ) {
		update_meta_cache( 'post', $ids );
	}
	$rows = array();
	foreach ( $ids as $sid ) {
		$status = (string) get_post_meta( $sid, 'mankai_session_status', true );
		$total  = get_post_meta( $sid, '_mankai_fin_total', true );
		$rows[] = array(
			'status'   => function_exists( 'mankai_portal_normalize_session_status_slug' ) ? mankai_portal_normalize_session_status_slug( $status ) : $status,
			'total'    => is_numeric( $total ) ? $total : get_post_meta( $sid, 'mankai_total_amount', true ),
			'currency' => function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $sid ) : '',
		);
	}
	return $rows;
}

/**
 * The Money card's "Booked this month" line: sessions booked so far this month, what they are
 * worth, and the change against the same days last month.
 *
 * @return array{count:int,value:float,currency:string,change:int|null}
 */
function mankai_dashboard_overview_booked_this_month() {
	$bounds   = mankai_dashboard_overview_month_bounds( current_time( 'Y-m-d' ) );
	$currency = function_exists( 'mankai_portal_rollup_default_currency' ) ? mankai_portal_rollup_default_currency() : 'USD';
	$now      = mankai_dashboard_overview_sum_bookings( mankai_dashboard_overview_session_rows( mankai_dashboard_overview_booked_session_ids( $bounds['start'], $bounds['end'] ) ), $currency );
	$before   = mankai_dashboard_overview_sum_bookings( mankai_dashboard_overview_session_rows( mankai_dashboard_overview_booked_session_ids( $bounds['prev_start'], $bounds['prev_end'] ) ), $currency );
	$change   = null;
	if ( $before['value'] > 0 ) {
		$change = (int) round( 100 * ( $now['value'] - $before['value'] ) / $before['value'] );
	}
	return array(
		'count'    => $now['count'],
		'value'    => $now['value'],
		'currency' => $currency,
		'change'   => $change,
	);
}

/**
 * Whether a session's contract is signed: the same test as the session page
 * (the `contract_signed` flag, or any signed document on the session).
 *
 * @param int $sid Session ID.
 * @return bool
 */
function mankai_dashboard_overview_contract_signed( $sid ) {
	$flag = get_post_meta( $sid, 'mankai_contract_signed', true );
	if ( $flag && '0' !== (string) $flag ) {
		return true;
	}
	$docs = function_exists( 'mankai_portal_doc_get_project_instances' ) ? (array) mankai_portal_doc_get_project_instances( $sid ) : array();
	foreach ( $docs as $doc ) {
		if ( is_array( $doc ) && ( ! empty( $doc['signed'] ) || ! empty( $doc['signed_at'] ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What is done and what is still missing before a session: contract, payment,
 * questionnaire. A step the session doesn't need is left out.
 *
 * @param int $sid Session ID.
 * @return array{items:array<int,array{done:bool,label:string}>,todo:int}
 */
function mankai_dashboard_overview_readiness( $sid ) {
	$sid   = absint( $sid );
	$items = array();
	if ( ! $sid ) {
		return array(
			'items' => $items,
			'todo'  => 0,
		);
	}
	if ( function_exists( 'mankai_portal_session_is_contract_required' ) && mankai_portal_session_is_contract_required( $sid ) ) {
		$signed  = mankai_dashboard_overview_contract_signed( $sid );
		$items[] = array(
			'done'  => $signed,
			'label' => $signed ? __( 'Contract signed', 'mankai-crm' ) : __( 'Contract not signed', 'mankai-crm' ),
		);
	}
	$payment = mankai_dashboard_overview_payment_step( $sid );
	if ( $payment ) {
		$items[] = $payment;
	}
	$form      = (string) get_post_meta( $sid, '_mankai_questionnaire_form_id', true );
	$type_row  = function_exists( 'mankai_portal_session_type_row' ) ? (array) mankai_portal_session_type_row( $sid ) : array();
	$required  = ! empty( $type_row['questionnaire_required'] );
	$form_done = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) && mankai_portal_is_session_questionnaire_done_for_ui( $sid );
	if ( '' !== $form || $required || $form_done ) {
		$label   = __( 'Questionnaire in', 'mankai-crm' );
		$label   = $form_done ? $label : ( '' === $form ? __( 'Questionnaire not sent', 'mankai-crm' ) : __( 'Questionnaire not back', 'mankai-crm' ) );
		$items[] = array(
			'done'  => $form_done,
			'label' => $label,
		);
	}
	$todo = 0;
	foreach ( $items as $item ) {
		$todo += $item['done'] ? 0 : 1;
	}
	return array(
		'items' => $items,
		'todo'  => $todo,
	);
}

/**
 * The payment step: paid in full, retainer paid (the rest due later), retainer
 * not paid, or a balance that is due now. Null for a session with no price.
 *
 * @param int $sid Session ID.
 * @return array{done:bool,label:string}|null
 */
function mankai_dashboard_overview_payment_step( $sid ) {
	$tol   = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$total = (float) get_post_meta( $sid, '_mankai_fin_total', true );
	if ( $total <= $tol ) {
		return null;
	}
	$left = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $sid ) : (float) get_post_meta( $sid, '_mankai_fin_due', true );
	if ( $left <= $tol ) {
		return array(
			'done'  => true,
			'label' => __( 'Paid in full', 'mankai-crm' ),
		);
	}
	$retainer = (float) get_post_meta( $sid, 'mankai_retainer_amount', true );
	$paid     = (float) get_post_meta( $sid, '_mankai_fin_paid', true );
	if ( function_exists( 'mankai_portal_session_retainer_still_owed' ) && mankai_portal_session_retainer_still_owed( $sid, $retainer, $paid, $tol ) ) {
		return array(
			'done'  => false,
			'label' => __( 'Retainer not paid', 'mankai-crm' ),
		);
	}
	$urgency = function_exists( 'mankai_portal_session_balance_urgency' ) ? (string) mankai_portal_session_balance_urgency( $sid ) : 'due_now';
	if ( in_array( $urgency, array( 'overdue', 'due_now', 'due_soon' ), true ) ) {
		$cur = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $sid ) : '';
		return array(
			'done'  => false,
			/* translators: %s: amount still owed */
			'label' => sprintf( __( '%s balance due', 'mankai-crm' ), function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $left, $cur ) : number_format_i18n( $left, 2 ) ),
		);
	}
	return array(
		'done'  => true,
		'label' => $retainer > $tol ? __( 'Retainer paid', 'mankai-crm' ) : __( 'Payment scheduled', 'mankai-crm' ),
	);
}

/**
 * Whether a session falls in golden hour (fully or partly), from the session
 * page's own check. Looking a place up can call a web service when it isn't
 * cached yet, so only the first few sessions of a page load are checked, and none while sun times are off.
 *
 * @param int $sid Session ID.
 * @return bool
 */
function mankai_dashboard_overview_in_golden_hour( $sid ) {
	static $checked = 0;
	$sid            = absint( $sid );
	if ( ! $sid || $checked >= 4 || ( function_exists( 'mankai_portal_module_enabled' ) && ! mankai_portal_module_enabled( 'sessions' ) ) ) {
		return false;
	}
	// Golden hour needs sunrise-sunset.org, which the studio switches on under Settings > Golden hour; off, there is no pill and nothing is sent.
	if ( ! function_exists( 'mankai_cal_sun_times_enabled' ) || ! mankai_cal_sun_times_enabled() ) {
		return false;
	}
	if ( '' === trim( (string) get_post_meta( $sid, 'mankai_session_time', true ) ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_session_golden_hour' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/sessions/golden-hour.php' );
	}
	if ( ! function_exists( 'mankai_portal_session_golden_hour' ) ) {
		return false;
	}
	++$checked;
	$fit = mankai_portal_session_golden_hour(
		$sid,
		(string) get_post_meta( $sid, 'mankai_session_date', true ),
		(string) get_post_meta( $sid, 'mankai_session_time', true ),
		(int) get_post_meta( $sid, 'mankai_session_duration', true )
	);
	return is_array( $fit ) && in_array( (string) ( $fit['state'] ?? '' ), array( 'within', 'partial' ), true );
}
