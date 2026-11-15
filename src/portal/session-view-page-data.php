<?php
/**
 * Client portal session page: the values mankai_portal_render_session_view() (session-view-page.php) reads, in the
 * order it always read them. Before it prints: the session's date, type and title; its money, due date and pay
 * links; the gallery, documents and answers the tabs show. After the cover: the page head's calendar link and
 * relative day.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the client's session page reads before it prints, gathered in the order the page always read
 * it: the session (date, type, title), its money, its links, then what the tabs show.
 *
 * @param int                  $session_id Session post ID.
 * @param int                  $user_id    Viewing user.
 * @param array<string, mixed> $snap       Session snapshot (mankai_portal_get_session_snapshot()).
 * @return array<string, mixed> The page's values, keyed by the names the page gives them.
 */
function mankai_portal_svp_view_data( $session_id, $user_id, $snap ) {
	$view  = array(
		'session_id' => $session_id,
		'user_id'    => $user_id,
		'snap'       => $snap,
	);
	$view += mankai_portal_svp_view_session( $session_id, $snap );
	$view += mankai_portal_svp_view_money( $session_id, $snap, $view['tol'] );
	$view += mankai_portal_svp_view_links( $session_id, $view['retainer'], $view['paid'], $view['tol'] );
	$view += mankai_portal_svp_view_content( $session_id, $snap, $view['type_data'] );
	return $view;
}

/**
 * The session itself: the money tolerance, the start of today, the requested tab, the title (or "Session #N"),
 * the type row and the session's own copy of it, the date and its stamp, the "when" line, the place and the
 * length label.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $snap       Session snapshot.
 * @return array<string, mixed>
 */
function mankai_portal_svp_view_session( $session_id, $snap ) {
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$today      = function_exists( 'mankai_portal_sess_list_today_start' ) ? mankai_portal_sess_list_today_start() : (int) strtotime( 'today' );
	$active_tab = mankai_portal_svp_active_tab( mankai_request_get_key( 'cp_sess_tab' ) );

	$title = sanitize_text_field( (string) ( $snap['title'] ?? '' ) );
	if ( '' === $title ) {
		$title = sprintf(
			/* translators: %d: session numeric ID */
			__( 'Session #%d', 'mankai-crm' ),
			$session_id
		);
	}

	$type      = function_exists( 'mankai_portal_home_session_type_row' )
		? mankai_portal_home_session_type_row( (string) ( $snap['session_type'] ?? '' ) )
		: array(
			'label' => __( 'Session', 'mankai-crm' ),
			'data'  => array(),
			'image' => '',
		);
	$type_data = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $session_id ) : ( is_array( $type['data'] ?? null ) ? $type['data'] : array() );

	$raw_date = (string) ( $snap['session_date'] ?? '' );
	$raw_time = (string) ( $snap['session_time'] ?? '' );
	$dur_min  = absint( $snap['duration'] ?? 0 );
	$date_ts  = 0;
	if ( function_exists( 'mankai_portal_session_date_local_timestamp' ) ) {
		$date_ts = (int) mankai_portal_session_date_local_timestamp( $raw_date );
	} elseif ( '' !== $raw_date ) {
		$date_ts = (int) strtotime( $raw_date );
	}

	$face = function_exists( 'mankai_portal_sess_list_date_face' )
		? mankai_portal_sess_list_date_face( $date_ts, $today )
		: array(
			'tone'  => '',
			'month' => '',
			'day'   => '',
			'iso'   => '',
		);

	$when_line = function_exists( 'mankai_portal_home_format_when_line' )
		? mankai_portal_home_format_when_line( $raw_date, $raw_time, $dur_min )
		: $raw_date;

	$location = sanitize_text_field( (string) ( $snap['location'] ?? '' ) );
	$dur_lbl  = ( $dur_min && function_exists( 'mankai_portal_st_duration_label' ) ) ? (string) mankai_portal_st_duration_label( $dur_min ) : '';

	return array(
		'tol'        => $tol,
		'today'      => $today,
		'active_tab' => $active_tab,
		'title'      => $title,
		'type'       => $type,
		'type_data'  => $type_data,
		'raw_date'   => $raw_date,
		'raw_time'   => $raw_time,
		'dur_min'    => $dur_min,
		'date_ts'    => $date_ts,
		'face'       => $face,
		'when_line'  => $when_line,
		'location'   => $location,
		'dur_lbl'    => $dur_lbl,
	);
}

/**
 * The session's money: total, retainer, paid and remaining, whether anything is payable, the next due date
 * and whether it is late or soon, and the formatter for amounts in the session's currency.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $snap       Session snapshot.
 * @param float                $tol        Money tolerance.
 * @return array<string, mixed>
 */
function mankai_portal_svp_view_money( $session_id, $snap, $tol ) {
	$currency  = (string) ( $snap['currency'] ?? '' );
	$total     = (float) ( $snap['total'] ?? 0 );
	$retainer  = (float) ( $snap['retainer'] ?? 0 );
	$paid      = (float) ( $snap['paid'] ?? 0 );
	$remaining = (float) ( $snap['remaining'] ?? 0 );
	$can_pay   = ( $remaining > $tol );
	$due_info  = mankai_portal_svp_payment_due( $session_id );
	$due_lbl   = (string) ( $due_info['due_date_lbl'] ?? '' );
	$due_late  = ! empty( $due_info['due_overdue'] );
	$due_soon  = ! empty( $due_info['due_soon'] );
	$money     = static function ( $amount ) use ( $currency ) {
		return function_exists( 'mankai_portal_home_money' ) ? mankai_portal_home_money( $amount, $currency ) : number_format( (float) $amount, 2 );
	};

	return array(
		'total'     => $total,
		'retainer'  => $retainer,
		'paid'      => $paid,
		'remaining' => $remaining,
		'can_pay'   => $can_pay,
		'due_lbl'   => $due_lbl,
		'due_late'  => $due_late,
		'due_soon'  => $due_soon,
		'money'     => $money,
	);
}

/**
 * The page's links: back to the sessions list, "Message us", the balance and retainer pay links (the billing
 * page with the session when the pay helper gives none), and the unpaid retainer that decides which pay link
 * the page offers.
 *
 * @param int   $session_id Session post ID.
 * @param float $retainer   Retainer amount.
 * @param float $paid       Paid to date.
 * @param float $tol        Money tolerance.
 * @return array<string, mixed>
 */
function mankai_portal_svp_view_links( $session_id, $retainer, $paid, $tol ) {
	$sessions_url     = function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'dashboard' ) : '';
	$support_url      = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$pay_url          = function_exists( 'mankai_portal_entity_pay_url' ) ? mankai_portal_entity_pay_url( $session_id ) : '';
	$retainer_pay_url = function_exists( 'mankai_portal_entity_pay_url' ) ? mankai_portal_entity_pay_url( $session_id, 'retainer' ) : '';
	if ( '' === $pay_url && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$pay_url = add_query_arg( 'cp_bill_project', $session_id, mankai_portal_get_portal_route_url( 'billing' ) );
	}
	if ( '' === $retainer_pay_url ) {
		$retainer_pay_url = $pay_url;
	}
	$retainer_due = function_exists( 'mankai_portal_unpaid_retainer_amount' )
		? (float) mankai_portal_unpaid_retainer_amount( $session_id )
		: ( ( $retainer > $tol && $paid < ( $retainer - $tol ) ) ? max( 0.0, $retainer - $paid ) : 0.0 );

	return array(
		'sessions_url'     => $sessions_url,
		'support_url'      => $support_url,
		'pay_url'          => $pay_url,
		'retainer_pay_url' => $retainer_pay_url,
		'retainer_due'     => $retainer_due,
	);
}

/**
 * What the tabs show: the gallery, the documents, the questionnaire answers, the cover image, whether the
 * page is on the PWA surface, and the questionnaire link and whether it is still open.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $snap       Session snapshot.
 * @param array<string, mixed> $type_data  The session's type row.
 * @return array<string, mixed>
 */
function mankai_portal_svp_view_content( $session_id, $snap, $type_data ) {
	$gallery    = mankai_portal_svp_gallery( absint( $snap['gallery_id'] ?? 0 ) );
	$docs       = mankai_portal_svp_documents( $session_id );
	$answers    = mankai_portal_svp_answers( $snap );
	$cover_img  = mankai_portal_svp_cover_img( $session_id, $type_data );
	$is_pwa     = mankai_portal_svp_is_pwa_surface();
	$quest_url  = function_exists( 'mankai_portal_home_questionnaire_url' )
		? (string) mankai_portal_home_questionnaire_url( $session_id )
		: '';
	$quest_ref  = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	$quest_open = empty( $snap['questionnaire_completed'] )
		&& ( ( '' !== $quest_ref && '0' !== $quest_ref ) || ! empty( $type_data['questionnaire_required'] ) );

	return array(
		'gallery'    => $gallery,
		'docs'       => $docs,
		'answers'    => $answers,
		'cover_img'  => $cover_img,
		'is_pwa'     => $is_pwa,
		'quest_url'  => $quest_url,
		'quest_open' => $quest_open,
	);
}

/**
 * The page head's extras, read after the cover: the calendar link and whether to show it, the type label,
 * and how far the session is from today.
 *
 * @param array<string, mixed> $view The page's values (mankai_portal_svp_view_data()).
 * @return array<string, mixed>
 */
function mankai_portal_svp_view_intro( $view ) {
	$session_id = $view['session_id'];
	$raw_date   = $view['raw_date'];
	$raw_time   = $view['raw_time'];
	$dur_min    = $view['dur_min'];
	$is_pwa     = $view['is_pwa'];
	$date_ts    = $view['date_ts'];
	$today      = $view['today'];
	$type       = $view['type'];

	$ics_url    = function_exists( 'mankai_portal_home_ics_url' ) ? (string) mankai_portal_home_ics_url( $session_id, $raw_date, $raw_time, $dur_min ) : '';
	$show_cal   = ( '' !== $ics_url && ( $is_pwa || $date_ts >= $today ) );
	$type_label = sanitize_text_field( (string) ( $type['label'] ?? '' ) );
	$rel_lbl    = mankai_portal_svp_relative( $date_ts, $today );

	return array(
		'ics_url'    => $ics_url,
		'show_cal'   => $show_cal,
		'type_label' => $type_label,
		'rel_lbl'    => $rel_lbl,
	);
}
