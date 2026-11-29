<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The session slide on the client's Overview: the facts it reads from the session and the markup it prints.

/**
 * Reads the amounts a session slide shows from the session snapshot.
 *
 * @param array<string, mixed> $snap Session snapshot.
 * @return array{currency:string,total:float,retainer:float,paid:float,remaining:float}
 */
function mankai_portal_home_session_card_money( $snap ) {
	return array(
		'currency'  => (string) ( $snap['currency'] ?? ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) ),
		'total'     => (float) ( $snap['total'] ?? 0 ),
		'retainer'  => (float) ( $snap['retainer'] ?? 0 ),
		'paid'      => (float) ( $snap['paid'] ?? 0 ),
		'remaining' => (float) ( $snap['remaining'] ?? 0 ),
	);
}

/**
 * Works out how a client pays for a session: the pay kind, the pay URL and whether it is paid in full.
 *
 * @param int   $session_id Session ID.
 * @param float $total      Session total.
 * @param float $paid       Amount paid.
 * @param float $remaining  Amount still owed.
 * @return array{kind:string,url:string,fully_paid:bool}
 */
function mankai_portal_home_session_card_pay( $session_id, $total, $paid, $remaining ) {
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$pay_kind = ( function_exists( 'mankai_portal_unpaid_retainer_amount' )
		&& mankai_portal_unpaid_retainer_amount( $session_id ) > $tol )
		? 'retainer'
		: '';
	$pay_url  = function_exists( 'mankai_portal_entity_pay_url' )
		? mankai_portal_entity_pay_url( $session_id, $pay_kind )
		: ( function_exists( 'mankai_portal_get_portal_route_url' )
			? add_query_arg( 'cp_bill_project', $session_id, mankai_portal_get_portal_route_url( 'billing' ) )
			: '' );
	$pay_url  = $pay_url ? mankai_portal_home_with_surface( (string) $pay_url ) : '';

	$fully_paid = ( $remaining <= $tol && $total > $tol ) || ( $remaining <= $tol && $paid > 0 );

	return array(
		'kind'       => $pay_kind,
		'url'        => $pay_url,
		'fully_paid' => $fully_paid,
	);
}

/**
 * Reads whether a session's questionnaire is required, attached and done, and whether its contract is signed or required.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $snap       Session snapshot.
 * @param array<string, mixed> $type       Session type row.
 * @return array{q_done:bool,q_req:bool,q_on:bool,contract_signed:bool,contract_req:bool}
 */
function mankai_portal_home_session_card_paperwork( $session_id, $snap, $type ) {
	$q_form = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	$q_done = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
		? mankai_portal_is_session_questionnaire_done_for_ui( $session_id )
		: ! empty( $snap['questionnaire_completed'] );
	$q_req  = ! empty( $type['data']['questionnaire_required'] ) || ( '' !== $q_form && '0' !== $q_form );
	$q_on   = mankai_portal_home_session_has_questionnaire( $session_id );

	$contract_signed = ! empty( $snap['contract_signed'] );
	$contract_req    = ! empty( $type['data']['contract_required'] );
	if ( ! $contract_signed && ! $contract_req ) {
		$doc_instances = (array) get_post_meta( $session_id, '_mankai_doc_instances', true );
		foreach ( $doc_instances as $inst ) {
			if ( is_array( $inst ) && 'contract' === ( $inst['type'] ?? '' ) ) {
				$contract_req = true;
				break;
			}
		}
	}

	return array(
		'q_done'          => $q_done,
		'q_req'           => $q_req,
		'q_on'            => $q_on,
		'contract_signed' => $contract_signed,
		'contract_req'    => $contract_req,
	);
}

/**
 * Whole calendar days from the start of today to a session's day (0 is today, negative is past).
 *
 * Both are real Unix times: $today_start is local midnight, $date_ts is noon on the session day.
 * Counting from "now" instead made a session today read "Up next" until noon.
 *
 * @param int $date_ts     Session day (noon, site timezone).
 * @param int $today_start Start of today in the site timezone.
 * @return int
 */
function mankai_portal_home_days_away( $date_ts, $today_start ) {
	return (int) floor( ( (int) $date_ts - (int) $today_start ) / DAY_IN_SECONDS );
}

/**
 * Works out how far off a session is and how its date and time read on the slide.
 *
 * @param string $raw_date Session date as stored.
 * @param string $raw_time Session start time as stored.
 * @param int    $dur_min  Session length in minutes.
 * @return array{days_away:int|null,upcoming:bool,kind:string,date_long:string,date_short:string,time_display:string}
 */
function mankai_portal_home_session_card_when( $raw_date, $raw_time, $dur_min ) {
	$date_ts = 0;
	if ( function_exists( 'mankai_portal_session_date_local_timestamp' ) ) {
		$date_ts = (int) mankai_portal_session_date_local_timestamp( $raw_date );
	} elseif ( $raw_date ) {
		$date_ts = (int) strtotime( $raw_date );
	}
	$days_away = $date_ts ? mankai_portal_home_days_away( $date_ts, mankai_portal_sess_list_today_start() ) : null;
	$upcoming  = ( null !== $days_away && $days_away >= 0 );

	if ( $upcoming && $days_away > 0 ) {
		$kind = __( 'Up next · Session', 'mankai-crm' );
	} elseif ( $upcoming ) {
		$kind = __( 'Today · Session', 'mankai-crm' );
	} else {
		$kind = __( 'Session', 'mankai-crm' );
	}

	$date_long    = $date_ts ? mankai_portal_client_date( 'long_weekday', $date_ts ) : '';
	$date_short   = $date_ts ? mankai_portal_client_date( 'long', $date_ts ) : '';
	$time_display = function_exists( 'mankai_portal_format_session_time_range' )
		? mankai_portal_home_plain_copy( (string) mankai_portal_format_session_time_range( $raw_time, $dur_min ) )
		: '';

	return array(
		'days_away'    => $days_away,
		'upcoming'     => $upcoming,
		'kind'         => $kind,
		'date_long'    => $date_long,
		'date_short'   => $date_short,
		'time_display' => $time_display,
	);
}

/**
 * Reads everything a session slide shows from the session snapshot.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $snap       Session snapshot.
 * @return array<string, mixed> The slide's facts: title, type, amounts, pay, paperwork, gallery and dates.
 */
function mankai_portal_home_session_card_state( $session_id, $snap ) {
	$title    = sanitize_text_field( (string) ( $snap['title'] ?? get_the_title( $session_id ) ) );
	$type     = mankai_portal_home_session_type_row( (string) ( $snap['session_type'] ?? '' ) );
	$money    = mankai_portal_home_session_card_money( $snap );
	$raw_date = (string) ( $snap['session_date'] ?? '' );
	$raw_time = (string) ( $snap['session_time'] ?? '' );
	$dur_min  = absint( $snap['duration'] ?? 0 );
	$location = sanitize_text_field( (string) ( $snap['location'] ?? '' ) );
	$gallery  = mankai_portal_home_attached_gallery( $session_id );
	$pay      = mankai_portal_home_session_card_pay( $session_id, $money['total'], $money['paid'], $money['remaining'] );
	$paper    = mankai_portal_home_session_card_paperwork( $session_id, $snap, $type );
	$when     = mankai_portal_home_session_card_when( $raw_date, $raw_time, $dur_min );

	return array(
		'title'           => $title,
		'type'            => $type,
		'currency'        => $money['currency'],
		'total'           => $money['total'],
		'retainer'        => $money['retainer'],
		'paid'            => $money['paid'],
		'remaining'       => $money['remaining'],
		'location'        => $location,
		'gallery'         => $gallery,
		'pay_kind'        => $pay['kind'],
		'pay_url'         => $pay['url'],
		'fully_paid'      => $pay['fully_paid'],
		'q_done'          => $paper['q_done'],
		'q_req'           => $paper['q_req'],
		'q_on'            => $paper['q_on'],
		'contract_signed' => $paper['contract_signed'],
		'contract_req'    => $paper['contract_req'],
		'days_away'       => $when['days_away'],
		'upcoming'        => $when['upcoming'],
		'kind'            => $when['kind'],
		'date_long'       => $when['date_long'],
		'date_short'      => $when['date_short'],
		'time_display'    => $when['time_display'],
	);
}

/**
 * Builds the facts under a session slide's heading: date, time, place, then how far off the session is.
 *
 * @param array<string, mixed> $state Facts from mankai_portal_home_session_card_state().
 * @return array<int|string, string> One entry per list item.
 */
function mankai_portal_home_session_card_when_bits( $state ) {
	$days_away = $state['days_away'];

	// The header's facts, one list item each: date, time, place, then how far off the session is.
	$when_bits = array_filter( array( $state['date_short'], $state['time_display'], $state['location'] ) );
	if ( null !== $days_away ) {
		if ( $days_away > 0 ) {
			$when_bits[] = sprintf(
				/* translators: %d: days until the session */
				_n( 'in %d day', 'in %d days', $days_away, 'mankai-crm' ),
				$days_away
			);
		} elseif ( 0 === $days_away ) {
			$when_bits[] = __( 'today', 'mankai-crm' );
		} else {
			$ago         = abs( $days_away );
			$when_bits[] = sprintf(
				/* translators: %d: days since the session */
				_n( '%d day ago', '%d days ago', $ago, 'mankai-crm' ),
				$ago
			);
		}
	}
	return $when_bits;
}

/**
 * Renders the This-session rows of a session slide: date, time, place, then the action rows.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $state      Facts from mankai_portal_home_session_card_state().
 * @return string
 */
function mankai_portal_home_session_card_list( $session_id, $state ) {
	$list = '';
	if ( '' !== $state['date_long'] ) {
		$list .= mankai_portal_home_render_hub_row( 'calendar', 'mute', __( 'Date', 'mankai-crm' ), $state['date_long'] );
	}
	if ( '' !== $state['time_display'] ) {
		$list .= mankai_portal_home_render_hub_row( 'clock', 'mute', __( 'Time', 'mankai-crm' ), $state['time_display'] );
	}
	if ( '' !== $state['location'] ) {
		$list .= mankai_portal_home_render_hub_row( 'pin', 'mute', __( 'Location', 'mankai-crm' ), $state['location'] );
	}
	$list .= mankai_portal_home_render_session_hub_action_rows(
		$session_id,
		array(
			'title'           => $state['title'] ? $state['title'] : $state['type']['label'],
			'currency'        => $state['currency'],
			'total'           => $state['total'],
			'retainer'        => $state['retainer'],
			'paid'            => $state['paid'],
			'remaining'       => $state['remaining'],
			'pay_url'         => $state['pay_url'],
			'pay_kind'        => $state['pay_kind'],
			'fully_paid'      => $state['fully_paid'],
			'contract_signed' => $state['contract_signed'],
			'contract_req'    => $state['contract_req'],
			'q_req'           => $state['q_req'],
			'q_done'          => $state['q_done'],
			'q_on'            => $state['q_on'],
			'gallery'         => $state['gallery'],
		)
	);
	return $list;
}

/**
 * Renders the opening of a session slide article, through its This-session list. The review module and the
 * closing tag follow it.
 *
 * @param int                  $session_id Session ID.
 * @param int                  $index      Slide index.
 * @param array<string, mixed> $state      Facts from mankai_portal_home_session_card_state().
 * @param array                $when_bits  Facts from mankai_portal_home_session_card_when_bits().
 * @param string               $rows       Rows from mankai_portal_home_session_card_list().
 * @return string
 */
function mankai_portal_home_session_card_open_html( $session_id, $index, $state, $when_bits, $rows ) {
	$kind     = $state['kind'];
	$paid     = $state['paid'];
	$currency = $state['currency'];
	$heading  = $state['title'] ? $state['title'] : $state['type']['label'];
	$html     = '<article class="cp-home-work cp-hub-session" data-hub-kind="session" data-kind="session" data-session-id="' . esc_attr( (string) $session_id ) . '" data-index="' . esc_attr( (string) $index ) . '">';
	$html    .= '<p class="cp-home-work-kind">' . esc_html( $kind ) . '</p>';
	$html    .= '<h2>' . esc_html( $heading ) . '</h2>';
	if ( $when_bits ) {
		$html .= '<ul class="cp-home-when-line"><li>' . implode( '</li><li>', array_map( 'esc_html', $when_bits ) ) . '</li></ul>';
	}
	$html .= (string) apply_filters( 'mankai_portal_svp_intro_actions', '', compact( 'session_id', 'paid', 'currency' ) + array( 'slide' => true ) ) . '<div class="cp-hub-list">';
	$html .= '<h3>' . esc_html__( 'This session', 'mankai-crm' ) . '</h3>';
	$html .= $rows;
	$html .= '</div>';

	return $html;
}
