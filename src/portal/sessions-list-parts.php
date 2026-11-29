<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the "when" line of a sessions list row, which shows only the time when the session is today.
 *
 * @param string $raw_date    Session date as stored.
 * @param string $raw_time    Session start time as stored.
 * @param int    $dur_min     Session length in minutes.
 * @param int    $date_ts     Session day as a Unix timestamp.
 * @param int    $today_start Start of today as a Unix timestamp.
 * @return string
 */
function mankai_portal_sess_list_when_line( $raw_date, $raw_time, $dur_min, $date_ts, $today_start ) {
	$when_line = function_exists( 'mankai_portal_home_format_when_line' )
		? mankai_portal_home_format_when_line( $raw_date, $raw_time, $dur_min )
		: $raw_date;
	if ( $date_ts && $date_ts >= $today_start && $date_ts < ( $today_start + DAY_IN_SECONDS ) ) {
		$time_only = '';
		if ( function_exists( 'mankai_portal_format_session_time_range' ) ) {
			$time_only = function_exists( 'mankai_portal_home_plain_copy' )
				? mankai_portal_home_plain_copy( (string) mankai_portal_format_session_time_range( $raw_time, $dur_min ) )
				: (string) mankai_portal_format_session_time_range( $raw_time, $dur_min );
		}
		$when_line = $time_only
			? sprintf(
				/* translators: %s: session time range */
				__( 'Today · %s', 'mankai-crm' ),
				$time_only
			)
			: __( 'Today', 'mankai-crm' );
	}
	return $when_line;
}

/**
 * Builds the "Due ..." label of a sessions list row, empty when nothing is owed.
 *
 * @param array $snap Session snapshot.
 * @return string
 */
function mankai_portal_sess_list_due_label( $snap ) {
	$currency  = (string) ( $snap['currency'] ?? ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) );
	$remaining = (float) ( $snap['remaining'] ?? 0 );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$due       = '';
	if ( $remaining > $tol ) {
		$money = function_exists( 'mankai_portal_home_money' )
			? mankai_portal_home_money( $remaining, $currency )
			: (string) $remaining;
		$due   = sprintf(
			/* translators: %s: remaining balance */
			__( 'Due %s', 'mankai-crm' ),
			$money
		);
	}
	return $due;
}

/**
 * Builds the plain-text time range of a sessions list row.
 *
 * @param string $raw_time Session start time as stored.
 * @param int    $dur_min  Session length in minutes.
 * @return string
 */
function mankai_portal_sess_list_time_only( $raw_time, $dur_min ) {
	$time_only = '';
	if ( function_exists( 'mankai_portal_format_session_time_range' ) ) {
		$time_only = (string) mankai_portal_format_session_time_range( $raw_time, $dur_min );
		if ( function_exists( 'mankai_portal_home_plain_copy' ) ) {
			$time_only = mankai_portal_home_plain_copy( $time_only );
		}
	}
	return $time_only;
}

/**
 * Builds the sub line of a sessions list row: kind, place, then the day or time.
 *
 * @param string $kind      Session type label.
 * @param string $location  Session location.
 * @param array  $face      Date face from mankai_portal_sess_list_date_face().
 * @param string $time_only Plain-text time range.
 * @param bool   $is_today  Whether the session is today.
 * @return string
 */
function mankai_portal_sess_list_sub_line( $kind, $location, $face, $time_only, $is_today ) {
	$sub_bits = array();
	if ( $kind ) {
		$sub_bits[] = $kind;
	}
	if ( $location ) {
		$sub_bits[] = $location;
	}
	if ( $is_today ) {
		$sub_bits[] = $time_only ? sprintf(
			/* translators: %s: session time range */
			__( 'Today · %s', 'mankai-crm' ),
			$time_only
		) : __( 'Today', 'mankai-crm' );
	} elseif ( 'soon' === ( $face['tone'] ?? '' ) ) {
		$weekday = (string) ( $face['month'] ?? '' );
		if ( $weekday && $time_only ) {
			$sub_bits[] = $weekday . ' · ' . $time_only;
		} elseif ( $weekday ) {
			$sub_bits[] = $weekday;
		} elseif ( $time_only ) {
			$sub_bits[] = $time_only;
		}
	} elseif ( $time_only ) {
		$sub_bits[] = $time_only;
	}
	return implode( ' · ', $sub_bits );
}

/**
 * Collects a client's session rows into the three list buckets, each sorted.
 *
 * @param int $user_id Client user ID.
 * @return array<string, array> Rows keyed upcoming, progress and past.
 */
function mankai_portal_sess_list_bucketed_rows( $user_id ) {
	$result   = function_exists( 'mankai_portal_get_sessions_for_user' )
		? mankai_portal_get_sessions_for_user( $user_id, 100 )
		: array( 'posts' => array() );
	$posts    = (array) ( $result['posts'] ?? array() );
	$today    = mankai_portal_sess_list_today_start();
	$upcoming = array();
	$progress = array();
	$past     = array();

	foreach ( $posts as $post ) {
		$sid = absint( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
		$row = mankai_portal_sess_list_row_data( $sid, $today );
		if ( empty( $row ) ) {
			continue;
		}
		if ( 'upcoming' === $row['bucket'] ) {
			$upcoming[] = $row;
		} elseif ( 'progress' === $row['bucket'] ) {
			$progress[] = $row;
		} else {
			$past[] = $row;
		}
	}

	return array(
		'upcoming' => mankai_portal_sess_list_sort_rows( $upcoming, 'asc' ),
		'progress' => mankai_portal_sess_list_sort_rows( $progress, 'desc' ),
		'past'     => mankai_portal_sess_list_sort_rows( $past, 'desc' ),
	);
}

/**
 * Renders the sessions list legend with its filter buttons, leaving out the buckets with no rows.
 *
 * @param array $upcoming Upcoming rows.
 * @param array $progress In-progress rows.
 * @param array $past     Past rows.
 * @return string
 */
function mankai_portal_sess_list_render_legend( $upcoming, $progress, $past ) {
	$filters = array(
		'all'      => __( 'All', 'mankai-crm' ),
		'upcoming' => _x( 'Upcoming', 'sessions still ahead', 'mankai-crm' ),
		'progress' => __( 'In progress', 'mankai-crm' ),
		'past'     => __( 'Past', 'mankai-crm' ),
	);

	$html  = '<div class="cp-sess-legend">';
	$html .= '<div class="cp-sess-filters" role="group" aria-label="' . esc_attr__( 'Filter sessions', 'mankai-crm' ) . '">';
	foreach ( $filters as $key => $label ) {
		if ( 'all' !== $key ) {
			if ( 'upcoming' === $key && empty( $upcoming ) ) {
				continue;
			}
			if ( 'progress' === $key && empty( $progress ) ) {
				continue;
			}
			if ( 'past' === $key && empty( $past ) ) {
				continue;
			}
		}
		$on    = 'all' === $key;
		$html .= '<button type="button" class="cp-sess-filter' . ( $on ? ' is-on' : '' ) . '" data-cp-sess-filter="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	$html .= '</div>';
	$html .= '</div>';
	return $html;
}

/**
 * Renders the sessions list footer line, linking to support when the studio has a support page.
 *
 * @return string
 */
function mankai_portal_sess_list_render_foot() {
	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$html        = '<p class="cp-sess-foot">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: contact support link */
			__( 'Need to move a date? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message us', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Need to move a date? Get in touch with the studio.', 'mankai-crm' );
	}
	$html .= '</p>';
	return $html;
}
