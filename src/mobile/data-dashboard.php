<?php
/**
 * The phone dashboard's "coming up" list: the row built for each upcoming session.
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
 * Builds one "coming up" row from the session the query loop is on.
 *
 * Reads the current post (get_the_title()), so it runs inside the WP_Query loop of
 * {@see mankai_mobile_dashboard_get_coming_up()}.
 *
 * @param int    $sid        Session post ID.
 * @param string $status_raw The session's status key.
 * @param string $today      Today's date, Y-m-d, in the site's time zone.
 * @param bool   $use_portal Whether MkPortal URLs are available.
 * @return array<string, mixed>
 */
function mankai_mobile_dashboard_coming_up_row( $sid, $status_raw, $today, $use_portal ) {
	$sdate     = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
		? mankai_portal_normalize_stored_civil_ymd( get_post_meta( $sid, 'mankai_session_date', true ) )
		: (string) get_post_meta( $sid, 'mankai_session_date', true );
	$stime_raw = (string) get_post_meta( $sid, 'mankai_session_time', true );
	$ev_time   = ( $stime_raw && function_exists( 'mankai_dashboard_format_local_time' ) )
		? mankai_dashboard_format_local_time( $stime_raw )
		: $stime_raw;
	$dt_ts     = $sdate ? strtotime( $sdate . ' 12:00:00' ) : false;
	if ( $sdate === $today ) {
		$dl = __( 'Today', 'mankai-crm' );
	} else {
		$dl = $dt_ts ? mankai_portal_client_date( 'weekday_short', $dt_ts ) : '';
	}

	$client_id   = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
	$client_name = '';
	if ( $client_id ) {
		$user        = get_userdata( $client_id );
		$client_name = $user ? (string) $user->display_name : '';
	}

	$stype_key  = sanitize_key( (string) get_post_meta( $sid, 'mankai_session_type', true ) );
	$type_label = function_exists( 'mankai_cal_session_type_label' )
		? mankai_cal_session_type_label( $stype_key )
		: ( function_exists( 'mankai_get_session_type_label' ) ? mankai_get_session_type_label( $stype_key ? $stype_key : 'session' ) : '' );
	$slot_dur   = absint( get_post_meta( $sid, 'mankai_session_duration', true ) );
	if ( $slot_dur < 1 ) {
		$slot_dur = 60;
	}

	$view_url = function_exists( 'mankai_portal_enhanced_session_view_url' )
		? mankai_portal_enhanced_session_view_url( $sid, $use_portal )
		: get_permalink( $sid );

	$session_title = get_the_title();
	return array(
		'title'           => $session_title ? $session_title : $type_label,
		'date_ymd'        => $sdate,
		'date_label'      => $dl,
		'time_label'      => $ev_time,
		'client'          => $client_name,
		'url'             => $view_url,
		'type'            => __( 'Session', 'mankai-crm' ),
		'type_raw'        => 'session',
		'event_id'        => $sid,
		'start_iso'       => ( $sdate && $stime_raw ) ? $sdate . 'T' . $stime_raw : '',
		'slot_mode'       => 'session',
		'slot_type'       => $stype_key,
		'slot_duration'   => $slot_dur,
		'ev_status'       => $status_raw,
		'ev_status_label' => function_exists( 'mankai_get_session_status_label' )
			? mankai_get_session_status_label( $status_raw )
			: $status_raw,
	);
}
