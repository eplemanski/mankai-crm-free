<?php
/**
 * The Overview (route `_dashboard`): the greeting, centered, then two columns that start and end level.
 * Left: Coming up, To do, Money. Right: Website, Activity, Quick actions. Read across, that is three
 * rows of two (Coming up with Website, To do with Activity, Money with Quick actions), and under 1024px
 * the cards stack in that order.
 * Styles: assets/css/surfaces/dashboard.css (frame), dashboard-cards.css (inside the cards)
 * and dashboard-feed.css (To do, Activity). Script: assets/js/dashboard-board.js.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inline stroke icon.
 *
 * @param string    $name   Icon key.
 * @param float|int $stroke Stroke width.
 * @return string Fixed SVG markup.
 */
function mankai_dashboard_overview_icon( $name, $stroke = 2 ) {
	$paths = array(
		'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'dollar'    => '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
		'userplus'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
		'message'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'globe'     => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
		'plus'      => '<path d="M12 5v14M5 12h14"/>',
		'chevr'     => '<path d="m9 18 6-6-6-6"/>',
		'pin'       => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
		'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
		'check'     => '<path d="M20 6 9 17l-5-5"/>',
		'bang'      => '<path d="M12 7v6M12 17h.01"/>',
		'receipt'   => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11"/>',
		'file'      => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4M9 13h6M9 17h4"/>',
		'card'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
		'image'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
		'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
		'pen'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
		'zap'       => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
		'mail'      => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
		'bell'      => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
		'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
		'pulse'     => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . esc_attr( (string) $stroke ) . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Echo an icon (fixed markup, nothing from the request).
 *
 * @param string    $name   Icon key.
 * @param float|int $stroke Stroke width.
 * @return void
 */
function mankai_dashboard_overview_echo_icon( $name, $stroke = 2 ) {
	echo mankai_dashboard_overview_icon( $name, $stroke ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from the map above.
}

/**
 * A row under a card's list that asks the studio to switch something on or deal with a note: an icon, a title and
 * one line, then whatever the caller puts at the right (a form's button, links). The payment reminders row under
 * Quick actions and the Golden hour note under Coming up are this one row; the browser-drawn Overview draws it with
 * remindRow() (assets/js/src/app/screens/_dashboard/remind.js).
 *
 * @param array{id:string,icon:string,title:string,desc:string} $row    The row's id, icon key, title and line.
 * @param callable                                              $at_end Prints what sits at the right.
 * @return void
 */
function mankai_dashboard_overview_render_remind_row( array $row, callable $at_end ) {
	echo '<div class="cp-ov-remind" id="' . esc_attr( $row['id'] ) . '">';
	echo '<span class="cp-ov-remind__icon">';
	mankai_dashboard_overview_echo_icon( $row['icon'], 1.8 );
	echo '</span>';
	echo '<div class="cp-ov-remind__text">';
	echo '<p class="cp-ov-remind__title">' . esc_html( $row['title'] ) . '</p>';
	echo '<p class="cp-ov-remind__desc">' . esc_html( $row['desc'] ) . '</p>';
	echo '</div>';
	$at_end();
	echo '</div>';
}

/**
 * Print the Overview.
 *
 * @return void
 */
function mankai_dashboard_overview_render() {
	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
	$week       = mankai_dashboard_overview_week();

	echo '<div class="wrap cp-admin-wrap cp-ov-page">';
	echo '<div class="cp-ov">';
	mankai_dashboard_overview_render_hero();
	/**
	 * Fires under the Overview's greeting, where a module may print a line of its own. The free build prints nothing here.
	 */
	do_action( 'mankai_dashboard_overview_notes' );

	echo '<div class="cp-ov-cols">';
	echo '<div class="cp-ov-stack">';
	mankai_dashboard_overview_render_coming_up( $week, $use_portal );
	mankai_dashboard_overview_render_todo();
	mankai_dashboard_overview_render_money( $use_portal );
	echo '</div>';
	echo '<div class="cp-ov-stack">';
	if ( function_exists( 'mankai_portal_analytics_render_overview_card' ) ) {
		mankai_portal_analytics_render_overview_card();
	}
	mankai_dashboard_overview_render_activity_card();
	mankai_dashboard_overview_render_quick_actions();
	echo '</div>';
	echo '</div>';
	echo '</div></div>';

	mankai_dashboard_overview_print_script();
}

/**
 * The next seven days: one entry per day plus the sessions grouped by day.
 *
 * @return array{days:array<int,array<string,mixed>>,by_day:array<string,array<int,array<string,mixed>>>,default:string,count:int}
 */
function mankai_dashboard_overview_week() {
	$items = function_exists( 'mankai_dashboard_get_today_data' ) ? mankai_dashboard_get_today_data( 6 ) : array();
	$days  = array();
	$ymds  = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$ymd    = function_exists( 'mankai_portal_local_ymd_plus_days' ) ? mankai_portal_local_ymd_plus_days( $i ) : ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
		$ts     = strtotime( $ymd . ' 12:00:00' );
		$ymds[] = $ymd;
		$days[] = array(
			'ymd'      => $ymd,
			'dow'      => mankai_portal_client_date_wall( 'weekday_abbr', $ts ),
			'day'      => mankai_portal_client_date_wall( 'day_number', $ts ),
			'label'    => 0 === $i ? __( 'today', 'mankai-crm' ) : mankai_portal_client_date_wall( 'weekday_name', $ts ),
			'name'     => 0 === $i ? __( 'Today', 'mankai-crm' ) : ( 1 === $i ? __( 'Tomorrow', 'mankai-crm' ) : mankai_portal_client_date_wall( 'weekday_name', $ts ) ),
			'date'     => mankai_portal_client_date_wall( $i < 2 ? 'weekday_month_day' : 'month_day', $ts ),
			'is_today' => 0 === $i,
		);
	}
	$by_day = function_exists( 'mankai_dashboard_group_coming_up_by_day' ) ? mankai_dashboard_group_coming_up_by_day( $items, $ymds ) : array();
	$count  = 0;
	foreach ( $ymds as $ymd ) {
		$count += count( $by_day[ $ymd ] ?? array() );
	}
	$default = function_exists( 'mankai_dashboard_coming_up_default_day' ) ? mankai_dashboard_coming_up_default_day( $by_day, $ymds[0] ) : $ymds[0];
	return array(
		'days'    => $days,
		'by_day'  => $by_day,
		'default' => (string) $default,
		'count'   => $count,
	);
}

/**
 * The greeting on the page background: the time-of-day illustration, the greeting and one calm line under it,
 * centered in one composed block with air around it. The date, today's sessions and golden hour are not here:
 * Coming up and the calendar show them.
 *
 * @return void
 */
function mankai_dashboard_overview_render_hero() {
	$hero = mankai_dashboard_overview_hero();

	echo '<section class="cp-ov-hero">';
	if ( '' !== $hero['art_url'] ) {
		// Each illustration has its own padding, so the stylesheet crops each by its key.
		echo '<img class="cp-ov-hero__art" data-art="' . esc_attr( $hero['art_key'] ) . '" src="' . esc_url( $hero['art_url'] ) . '" alt="" width="224" height="224" decoding="async">';
	}
	echo '<div class="cp-ov-hero__copy">';
	echo '<h1 class="cp-ov-hero__title">' . esc_html( $hero['title'] ) . '</h1>';
	echo '<p class="cp-ov-hero__sub">' . esc_html( $hero['sub'] ) . '</p>';
	echo '</div>';
	echo '</section>';
}

/**
 * What the greeting shows: the greeting with the first name, the line under it, and the time-of-day illustration
 * (its key, which the stylesheet crops it by, and its address; both '' without one).
 *
 * @return array{title:string,sub:string,art_key:string,art_url:string}
 */
function mankai_dashboard_overview_hero() {
	$user     = wp_get_current_user();
	$name     = trim( (string) ( $user->first_name ? $user->first_name : $user->display_name ) );
	$greeting = function_exists( 'mankai_portal_enhanced_time_greeting' ) ? mankai_portal_enhanced_time_greeting() : __( 'Hello', 'mankai-crm' );
	$art_key  = function_exists( 'mankai_illust_greeting_key' ) ? (string) mankai_illust_greeting_key() : '';
	$art      = function_exists( 'mankai_illust_url' ) && '' !== $art_key ? (string) mankai_illust_url( $art_key ) : '';
	return array(
		/* translators: 1: time-of-day greeting such as "Good morning", 2: first name */
		'title'   => sprintf( _x( '%1$s, %2$s.', 'staff overview greeting with the staff first name', 'mankai-crm' ), $greeting, $name ),
		'sub'     => __( "Here's how your studio is doing today.", 'mankai-crm' ),
		'art_key' => '' !== $art ? $art_key : '',
		'art_url' => $art,
	);
}
