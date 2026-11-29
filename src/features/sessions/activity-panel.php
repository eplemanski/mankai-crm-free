<?php
/**
 * Session Activity panel: the full history behind the session view's "View all" button, as a scrollable day-grouped timeline.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity types that are low-signal chatter, same list as mankai_sv_activity_filter_noise()
 * in view-focused-body.php. Duplicated rather than called: this panel renders from a pure
 * AJAX request, where that file's helpers are never loaded (it is only required from inside
 * the full page's own render function). Keep the two lists in sync if either changes.
 *
 * @return string[]
 */
function mankai_portal_session_activity_panel_drop_types() {
	return array(
		'project_created',
		'session_created',
		'project_status_changed',
		'session_status_changed',
		'quote_created',
		'quote_approved',
	);
}

/**
 * Timeline icon colour family for an activity type. Same bucketing idea as
 * mankai_sv_activity_icon_family() (not callable here for the reason above), mapped
 * to this panel's own mid-tone palette (defined in sessions-activity.css).
 *
 * @param string $type Raw activity type slug.
 * @return string One of blue|green|amber|violet|rose|slate.
 */
function mankai_portal_session_activity_panel_color_family( $type ) {
	$type  = sanitize_key( (string) $type );
	$rules = array(
		'blue'   => array( 'session', 'appointment', 'booking' ),
		'green'  => array( 'payment', 'invoice', 'refund', 'gift_card', 'coupon', 'print_order' ),
		'amber'  => array( 'gallery' ),
		'violet' => array( 'document', 'contract', 'questionnaire', 'intake', 'contact_form', 'quote' ),
		'rose'   => array( 'conversation', 'email', 'support_request' ),
		'slate'  => array( 'action_item', 'milestone', 'lead', 'project', 'manual_update', 'task' ),
	);
	foreach ( $rules as $family => $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' !== $type && false !== strpos( $type, $needle ) ) {
				return $family;
			}
		}
	}
	return 'slate';
}

/**
 * Day-group heading for a timeline row: "Today", "Yesterday", else e.g. "Sunday, September 28".
 *
 * @param int $ts Real Unix timestamp.
 * @return string
 */
function mankai_portal_session_activity_panel_day_label( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return '';
	}
	// Real Unix "now" - see mankai_portal_format_relative_time() in activity-log.php
	// for why current_time( 'timestamp' ) (no $gmt arg) must not be used here.
	$now   = time();
	$day   = wp_date( 'Y-m-d', $ts );
	$today = wp_date( 'Y-m-d', $now );
	if ( $day === $today ) {
		return __( 'Today', 'mankai-crm' );
	}
	if ( wp_date( 'Y-m-d', $now - DAY_IN_SECONDS ) === $day ) {
		return __( 'Yesterday', 'mankai-crm' );
	}
	return mankai_portal_client_date( 'weekday_month_day', $ts );
}

/**
 * The session Activity panel: every logged event for this session (noise-filtered,
 * same rule the side card teaser uses), grouped by day, as a scrollable timeline.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_render_session_activity_panel( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return;
	}

	$raw  = function_exists( 'mankai_portal_get_session_activity' ) ? mankai_portal_get_session_activity( $session_id, 200 ) : array();
	$drop = mankai_portal_session_activity_panel_drop_types();
	$rows = array_values(
		array_filter(
			$raw,
			static function ( $row ) use ( $drop ) {
				return ! in_array( (string) ( $row['type'] ?? '' ), $drop, true );
			}
		)
	);

	echo '<div class="cp-ep-activity-panel">';
	if ( empty( $rows ) ) {
		echo '<p class="cp-ep-activity-panel__empty">' . esc_html__( 'No activity yet.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	echo '<ul class="cp-ep-activity-timeline" role="list">';
	$open_group = '';
	foreach ( $rows as $row ) {
		$ts        = (int) ( $row['timestamp'] ?? 0 );
		$group_key = $ts > 0 ? wp_date( 'Y-m-d', $ts ) : '';
		if ( $group_key !== $open_group ) {
			echo '' !== $open_group ? '</ul></li>' : '';
			$open_group = $group_key;
			echo '<li class="cp-ep-activity-timeline__group">';
			echo '<p class="cp-ep-activity-timeline__day">' . esc_html( mankai_portal_session_activity_panel_day_label( $ts ) ) . '</p>';
			echo '<ul class="cp-ep-activity-timeline__items" role="list">';
		}

		$type   = (string) ( $row['type'] ?? '' );
		$family = mankai_portal_session_activity_panel_color_family( $type );
		$icon   = function_exists( 'mankai_portal_activity_type_dashicon' ) ? mankai_portal_activity_type_dashicon( $type ) : 'dashicons-marker';
		$title  = (string) ( $row['title'] ?? '' );
		$desc   = trim( wp_strip_all_tags( (string) ( $row['description'] ?? '' ) ) );
		$time   = $ts > 0 ? mankai_portal_client_date( 'time', $ts ) : '';

		echo '<li class="cp-ep-activity-timeline__row">';
		echo '<span class="cp-ep-activity-timeline__icon cp-ep-activity-timeline__icon--' . esc_attr( $family ) . '" aria-hidden="true"><span class="dashicons ' . esc_attr( $icon ) . '"></span></span>';
		echo '<div class="cp-ep-activity-timeline__main">';
		echo '<p class="cp-ep-activity-timeline__title">' . esc_html( $title ) . '</p>';
		if ( '' !== $time ) {
			echo '<p class="cp-ep-activity-timeline__time">' . esc_html( $time ) . '</p>';
		}
		if ( '' !== $desc ) {
			echo '<p class="cp-ep-activity-timeline__desc">' . esc_html( wp_trim_words( $desc, 40, '…' ) ) . '</p>';
		}
		echo '</div></li>';
	}
	echo '' !== $open_group ? '</ul></li>' : '';
	echo '</ul>';
	echo '</div>';
}
