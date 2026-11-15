<?php
/**
 * Resource `dashboard`: the Overview's cards (src/features/dashboard/) as data, one operation per card, each built
 * from the data function the PHP card prints from, so the two never say different things.
 *
 * Reads only. Every operation is for whoever may open the Overview (staff, mankai_app_is_staff()); `money` also
 * asks the finance check (mankai_portal_user_can_manage_finance()), and for anyone it refuses the Money card is not
 * drawn, as on the PHP page.
 * Every figure, date and count arrives in words; the chart's bar heights arrive for each range.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php). The cards' shapes are in
 * dashboard-cards.php beside it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/dashboard-cards.php';

/**
 * Permission for the cards: whoever may open the Overview (staff: mankai_app_is_staff(), the `manage_options`
 * mankai_portal_enhanced_dashboard_page() asks).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_dashboard_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Permission for the Money card: whoever may open the Overview and may see the studio's money.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_dashboard_may_see_money( array $args ) {
	return mankai_app_dashboard_may_view( $args ) && function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
}

/**
 * Whether the CRM's own addresses are used (the PHP cards ask the same).
 *
 * @return bool
 */
function mankai_app_dashboard_use_portal() {
	return defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
}

/**
 * A card's answer, its words read as the PHP card shows them (mankai_app_dashboard_words()).
 *
 * @param array<string,mixed> $data The card's data.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_ok( array $data ) {
	return mankai_app_ok( mankai_app_dashboard_words( $data ) );
}

/**
 * `page`: the greeting and the lines under it (mankai_app_dashboard_notes()).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_page( array $args ) {
	unset( $args );
	$hero = mankai_dashboard_overview_hero();
	return mankai_app_dashboard_ok(
		array(
			'hero'  => array(
				'title' => (string) $hero['title'],
				'sub'   => (string) $hero['sub'],
				'art'   => array(
					'key' => (string) $hero['art_key'],
					'url' => mankai_app_url( (string) $hero['art_url'] ),
				),
			),
			'notes' => mankai_app_dashboard_notes(),
		)
	);
}

/**
 * `coming_up`: the next seven days and their sessions, and the Golden hour note under them while it is due.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_coming_up( array $args ) {
	unset( $args );
	$card = mankai_dashboard_overview_coming_up( mankai_dashboard_overview_week(), mankai_app_dashboard_use_portal() );
	return mankai_app_dashboard_ok(
		array(
			'desc'         => (string) $card['desc'],
			'calendar_url' => mankai_app_url( (string) $card['cal_url'] ),
			'limit'        => (int) $card['limit'],
			'days'         => array_map( 'mankai_app_shape_dashboard_day', $card['days'] ),
			'sessions'     => array_map( 'mankai_app_shape_dashboard_session', $card['sessions'] ),
			'note'         => mankai_app_shape_dashboard_golden_hour_note(),
		)
	);
}

/**
 * `todo`: the To do card, picked by the same rule from the same sources Today's Tasks reads
 * (mankai_dashboard_overview_todo_groups()), so the card and the deck count the same things.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_todo( array $args ) {
	unset( $args );
	$picked = mankai_dashboard_overview_todo_pick( mankai_dashboard_overview_todo_groups(), mankai_dashboard_overview_todo_card_rows() );
	$rows   = array();
	foreach ( (array) $picked['rows'] as $row ) {
		$rows[] = mankai_app_shape_dashboard_todo_row( mankai_dashboard_overview_todo_row_parts( (array) $row ) );
	}
	$left = array();
	foreach ( mankai_dashboard_overview_todo_left_parts( (array) $picked['left'] ) as $kind ) {
		$left[] = array(
			'text' => (string) $kind['text'],
			'url'  => mankai_app_url( (string) $kind['url'] ),
		);
	}
	return mankai_app_dashboard_ok(
		array(
			'desc'    => mankai_dashboard_overview_todo_desc( (int) $picked['waiting'] ),
			'waiting' => (int) $picked['waiting'],
			'rows'    => $rows,
			'left'    => $left,
		)
	);
}

/**
 * `money`: the Money card (permission: the finance check too).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_money( array $args ) {
	unset( $args );
	$chart   = mankai_dashboard_overview_money_chart();
	$columns = array();
	foreach ( $chart['columns'] as $col ) {
		$columns[] = mankai_app_shape_dashboard_money_column( $col, $chart['currency'], $chart['columns'] );
	}
	$ranges = array();
	foreach ( mankai_dashboard_overview_money_ranges() as $months => $label ) {
		$ranges[] = array(
			'months' => (int) $months,
			'label'  => (string) $label,
		);
	}
	$lines = array();
	foreach ( mankai_dashboard_overview_money_lines( mankai_app_dashboard_use_portal() ) as $line ) {
		$lines[] = array(
			'url'   => mankai_app_url( (string) $line['url'] ),
			'label' => (string) $line['label'],
			'value' => (string) $line['value'],
		);
	}
	return mankai_app_dashboard_ok(
		array(
			'note'       => (string) $chart['note'],
			'ranges'     => $ranges,
			'start'      => 6,
			'columns'    => $columns,
			'lines'      => $lines,
			'review_url' => function_exists( 'mankai_portal_money_review_url' ) ? mankai_app_url( (string) mankai_portal_money_review_url() ) : '',
		)
	);
}

/**
 * `website`: the Website card (Koko's numbers, or the card that offers Koko, or nothing once that card is hidden).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_website( array $args ) {
	unset( $args );
	$card = function_exists( 'mankai_portal_analytics_overview_card' ) ? mankai_portal_analytics_overview_card() : array( 'mode' => 'hidden' );
	return mankai_app_dashboard_ok( mankai_app_shape_dashboard_website( $card ) );
}

/**
 * `activity`: the Activity card's five rows.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_activity( array $args ) {
	unset( $args );
	$rows = array();
	if ( function_exists( 'mankai_portal_activity_feed' ) ) {
		foreach ( mankai_dashboard_overview_activity_shown( mankai_dashboard_overview_activity_feed() ) as $row ) {
			$rows[] = mankai_app_shape_dashboard_activity_row( $row );
		}
	}
	return mankai_app_dashboard_ok(
		array(
			'desc' => $rows ? __( 'The latest from your studio', 'mankai-crm' ) : __( 'Nothing yet', 'mankai-crm' ),
			'url'  => function_exists( 'mankai_portal_activity_url' ) ? mankai_app_url( (string) mankai_portal_activity_url() ) : '',
			'rows' => $rows,
		)
	);
}

/**
 * `actions`: the Quick actions, the payment reminders offer under them while it is due, and the New session choice
 * when New session is listed.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_actions( array $args ) {
	unset( $args );
	$items  = array();
	$choice = null;
	foreach ( mankai_dashboard_overview_quick_actions() as $action ) {
		$parts = is_array( $action ) ? mankai_dashboard_overview_quick_action_parts( $action ) : null;
		if ( null === $parts ) {
			continue;
		}
		$items[] = mankai_app_shape_dashboard_action( $parts );
		if ( 'session' === $parts['id'] && null === $choice && function_exists( 'mankai_portal_sessions_new_choice_spec' ) ) {
			$choice = mankai_app_shape_choice_dialog( mankai_portal_sessions_new_choice_spec( $parts['url'] ) );
		}
	}
	// The offer is the payment reminders' own row under the list (their mankai_dashboard_overview_quick_actions_footer
	// callback); anything else hooked there fills the screen's quick-actions-footer slot.
	$offer = has_action( 'mankai_dashboard_overview_quick_actions_footer', 'mankai_portal_pay_reminders_render_quick_action' ) && function_exists( 'mankai_portal_pay_reminders_quick_action_parts' )
		? mankai_portal_pay_reminders_quick_action_parts()
		: null;
	return mankai_app_dashboard_ok(
		array(
			'items'    => $items,
			'reminder' => null !== $offer ? mankai_app_shape_dashboard_reminder( $offer ) : null,
			'choice'   => $choice,
		)
	);
}

/**
 * `strings`: the words the cards print that are not in their data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_dashboard_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'            => __( 'Overview', 'mankai-crm' ),
			'coming_up'        => __( 'Coming up', 'mankai-crm' ),
			'calendar'         => __( 'Calendar', 'mankai-crm' ),
			'pick_day'         => __( 'Pick a day', 'mankai-crm' ),
			'view_all'         => __( 'View all', 'mankai-crm' ),
			'golden_hour'      => __( 'In golden hour', 'mankai-crm' ),
			'todo'             => __( 'To do', 'mankai-crm' ),
			'open_tasks'       => __( "Open today's tasks", 'mankai-crm' ),
			'caught_up'        => __( "You're all caught up.", 'mankai-crm' ),
			'also_waiting'     => __( 'Also waiting:', 'mankai-crm' ),
			'money'            => __( 'Money', 'mankai-crm' ),
			'lead3'            => __( 'Income and expenses, the last 3 months.', 'mankai-crm' ),
			'lead6'            => __( 'Income and expenses, the last 6 months.', 'mankai-crm' ),
			'lead12'           => __( 'Income and expenses, the last 12 months.', 'mankai-crm' ),
			'aria3'            => __( 'Monthly income and expenses, last 3 months', 'mankai-crm' ),
			'aria6'            => __( 'Monthly income and expenses, last 6 months', 'mankai-crm' ),
			'aria12'           => __( 'Monthly income and expenses, last 12 months', 'mankai-crm' ),
			'chart_range'      => __( 'Chart range', 'mankai-crm' ),
			'money_review'     => __( 'Money review', 'mankai-crm' ),
			'open_money'       => __( 'Open Money review', 'mankai-crm' ),
			'income'           => __( 'Income', 'mankai-crm' ),
			'expenses'         => __( 'Expenses', 'mankai-crm' ),
			'website'          => __( 'Website', 'mankai-crm' ),
			'website_desc'     => __( 'Last 7 days · Koko Analytics', 'mankai-crm' ),
			'full_stats'       => __( 'Full stats', 'mankai-crm' ),
			'koko_unread'      => __( "Mankai couldn't read Koko's numbers. Check that your account can open Koko's dashboard.", 'mankai-crm' ),
			'open_koko'        => __( 'Open Koko', 'mankai-crm' ),
			'no_visits'        => __( 'No visits recorded yet. Your numbers show up here after the first visitors arrive.', 'mankai-crm' ),
			'booking_page'     => __( 'Your booking page', 'mankai-crm' ),
			'sources'          => __( 'Where visitors come from', 'mankai-crm' ),
			'install_desc'     => __( 'See who visits your site', 'mankai-crm' ),
			'hide'             => __( 'Hide', 'mankai-crm' ),
			'activity'         => __( 'Activity', 'mankai-crm' ),
			'all_activity'     => __( 'All activity', 'mankai-crm' ),
			'activity_empty'   => __( 'Bookings, payments and messages show up here as they happen.', 'mankai-crm' ),
			'actions'          => __( 'Quick actions', 'mankai-crm' ),
			'actions_desc'     => __( 'Start something new', 'mankai-crm' ),
			'close'            => __( 'Close', 'mankai-crm' ),
			'card_error_title' => __( 'This card did not load', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'dashboard' ) )
	);
}
