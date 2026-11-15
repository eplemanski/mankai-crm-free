<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/sessions-list-parts.php';

/**
 * Live client-portal Sessions list (flat Home language).
 */
function mankai_portal_sess_list_today_start() {
	try {
		$dt = new DateTimeImmutable( 'today', wp_timezone() );
		return $dt->getTimestamp();
	} catch ( Exception $e ) {
		return (int) strtotime( 'today' );
	}
}

/**
 * Returns the status pill class for a sessions list row.
 *
 * @param string $status Session status key.
 * @return string CSS class for the pill.
 */
function mankai_portal_sess_list_pill_class( $status ) {
	$status = sanitize_key( (string) $status );
	if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
		return 'cp-home-pill--muted';
	}
	if ( function_exists( 'mankai_portal_home_status_pill_class' ) ) {
		return mankai_portal_home_status_pill_class( $status );
	}
	return 'cp-home-pill--info';
}

/**
 * Builds the date chip text for a session relative to today.
 *
 * @param int $date_ts     Session day as a Unix timestamp.
 * @param int $today_start Start of today as a Unix timestamp.
 * @return array Tone, month label, day number, and ISO date.
 */
function mankai_portal_sess_list_date_face( $date_ts, $today_start ) {
	$date_ts     = (int) $date_ts;
	$today_start = (int) $today_start;
	if ( ! $date_ts ) {
		return array(
			'tone'  => '',
			'month' => '',
			'day'   => '',
			'iso'   => '',
		);
	}

	$day_len = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
	$diff    = (int) floor( ( $date_ts - $today_start ) / $day_len );
	$day     = function_exists( 'date_i18n' ) ? date_i18n( 'j', $date_ts ) : gmdate( 'j', $date_ts );
	$iso     = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', $date_ts ) : gmdate( 'Y-m-d', $date_ts );

	if ( 0 === $diff ) {
		return array(
			'tone'  => 'today',
			'month' => __( 'Today', 'mankai-crm' ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}
	if ( $diff >= 1 && $diff <= 6 ) {
		return array(
			'tone'  => 'soon',
			'month' => function_exists( 'date_i18n' ) ? date_i18n( 'D', $date_ts ) : gmdate( 'D', $date_ts ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}

	return array(
		'tone'  => $diff < 0 ? 'past' : '',
		'month' => function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts ),
		'day'   => $day,
		'iso'   => $iso,
	);
}

/**
 * Whether Sessions list should flatten rows for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_sess_list_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Compact start time for the PWA date chip (hour:minute, no meridiem).
 *
 * @param string $raw_time Session start time.
 * @return string
 */
function mankai_portal_sess_list_chip_time( $raw_time ) {
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', trim( (string) $raw_time ), $m ) ) {
		return '';
	}
	$hour = (int) $m[1];
	$min  = (int) $m[2];
	$h12  = $hour % 12;
	if ( 0 === $h12 ) {
		$h12 = 12;
	}
	return (string) $h12 . ':' . str_pad( (string) $min, 2, '0', STR_PAD_LEFT );
}

/**
 * Returns the list bucket for a session status and date.
 *
 * @param string $status      Session status key.
 * @param int    $date_ts     Session day as a Unix timestamp.
 * @param int    $today_start Start of today as a Unix timestamp.
 * @return string One of past, progress, or upcoming.
 */
function mankai_portal_sess_list_bucket( $status, $date_ts, $today_start ) {
	$status = sanitize_key( (string) $status );
	if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show', 'completed', 'delivered' ), true ) ) {
		return 'past';
	}
	if ( $date_ts && $date_ts < $today_start ) {
		return 'progress';
	}
	return 'upcoming';
}

/**
 * Builds the display fields for one sessions list row.
 *
 * @param int $session_id  Session post ID.
 * @param int $today_start Start of today as a Unix timestamp.
 * @return array Row fields, or an empty array when the session cannot be loaded.
 */
function mankai_portal_sess_list_row_data( $session_id, $today_start ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_portal_get_session_snapshot' ) ) {
		return array();
	}
	$snap = mankai_portal_get_session_snapshot( $session_id );
	if ( empty( $snap ) ) {
		return array();
	}

	$title = sanitize_text_field( (string) ( $snap['title'] ?? '' ) );
	if ( '' === $title ) {
		$title = sprintf(
			/* translators: %d: session numeric ID */
			__( 'Session #%d', 'mankai-crm' ),
			$session_id
		);
	}

	$status     = sanitize_key( (string) ( $snap['status'] ?? 'booked' ) );
	$status_lbl = function_exists( 'mankai_portal_get_session_status_label' )
		? mankai_portal_get_session_status_label( $status )
		: ucfirst( $status );
	$type       = function_exists( 'mankai_portal_home_session_type_row' )
		? mankai_portal_home_session_type_row( (string) ( $snap['session_type'] ?? '' ) )
		: array(
			'label' => __( 'Session', 'mankai-crm' ),
			'image' => '',
		);
	$raw_date   = (string) ( $snap['session_date'] ?? '' );
	$raw_time   = (string) ( $snap['session_time'] ?? '' );
	$dur_min    = absint( $snap['duration'] ?? 0 );
	$date_ts    = 0;
	if ( function_exists( 'mankai_portal_session_date_local_timestamp' ) ) {
		$date_ts = (int) mankai_portal_session_date_local_timestamp( $raw_date );
	} elseif ( $raw_date ) {
		$date_ts = (int) strtotime( $raw_date );
	}

	$when_line = mankai_portal_sess_list_when_line( $raw_date, $raw_time, $dur_min, $date_ts, $today_start );
	$location  = sanitize_text_field( (string) ( $snap['location'] ?? '' ) );
	$due       = mankai_portal_sess_list_due_label( $snap );
	$time_only = mankai_portal_sess_list_time_only( $raw_time, $dur_min );

	$face     = mankai_portal_sess_list_date_face( $date_ts, $today_start );
	$is_today = ( 'today' === ( $face['tone'] ?? '' ) );
	$kind     = (string) ( $type['label'] ?? __( 'Session', 'mankai-crm' ) );
	$sub_line = mankai_portal_sess_list_sub_line( $kind, $location, $face, $time_only, $is_today );

	$image      = (string) ( $type['image'] ?? '' );
	$month_chip = '';
	if ( $date_ts ) {
		$month_chip = function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts );
	}

	return array(
		'id'         => $session_id,
		'title'      => $title,
		'kind'       => $kind,
		'status'     => $status,
		'label'      => $status_lbl,
		'pill'       => mankai_portal_sess_list_pill_class( $status ),
		'when'       => $when_line,
		'sub'        => $sub_line,
		'due'        => $due,
		'month'      => (string) ( $face['month'] ?? '' ),
		'month_chip' => $month_chip,
		'day'        => (string) ( $face['day'] ?? '' ),
		'time_chip'  => mankai_portal_sess_list_chip_time( $raw_time ),
		'tone'       => (string) ( $face['tone'] ?? '' ),
		'iso'        => (string) ( $face['iso'] ?? '' ),
		'today'      => $is_today,
		'image'      => $image,
		'url'        => (string) ( $snap['view_url'] ?? '' ),
		'date_ts'    => $date_ts,
		'bucket'     => mankai_portal_sess_list_bucket( $status, $date_ts, $today_start ),
	);
}

/**
 * Sorts session rows by date, with undated rows last.
 *
 * @param array  $rows Session rows.
 * @param string $dir  Direction, asc for earliest first.
 * @return array Sorted rows.
 */
function mankai_portal_sess_list_sort_rows( $rows, $dir ) {
	$rows = array_values( (array) $rows );
	usort(
		$rows,
		static function ( $a, $b ) use ( $dir ) {
			$av = (int) ( $a['date_ts'] ?? 0 );
			$bv = (int) ( $b['date_ts'] ?? 0 );
			if ( $av === $bv ) {
				return ( (int) ( $a['id'] ?? 0 ) ) <=> ( (int) ( $b['id'] ?? 0 ) );
			}
			if ( ! $av ) {
				return 1;
			}
			if ( ! $bv ) {
				return -1;
			}
			return 'asc' === $dir ? ( $av <=> $bv ) : ( $bv <=> $av );
		}
	);
	return $rows;
}

/**
 * Renders one sessions list row.
 *
 * @param array $row Session row fields.
 * @return string Row markup, or an empty string when the row has no URL.
 */
function mankai_portal_sess_list_render_row( $row ) {
	$row = is_array( $row ) ? $row : array();
	$url = (string) ( $row['url'] ?? '' );
	if ( '' === $url ) {
		return '';
	}

	$nodate    = empty( $row['month'] ) || empty( $row['day'] );
	$bucket    = sanitize_key( (string) ( $row['bucket'] ?? 'upcoming' ) );
	$html      = '<a class="cp-sess-row' . ( $nodate ? ' cp-sess-row--nodate' : '' ) . '" href="' . esc_url( $url ) . '" data-cp-sess-bucket="' . esc_attr( $bucket ) . '">';
	$has_image = ! empty( $row['image'] );
	$html     .= '<figure class="cp-sess-thumb' . ( $has_image ? '' : ' cp-sess-thumb--none' ) . '">';
	if ( $has_image ) {
		$html .= '<img src="' . esc_url( (string) $row['image'] ) . '" alt="" loading="lazy" decoding="async" />';
	} else {
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
	}
	$html .= '</figure>';
	if ( ! empty( $row['month'] ) && ! empty( $row['day'] ) ) {
		$tone = sanitize_key( (string) ( $row['tone'] ?? '' ) );
		$cls  = '';
		if ( 'today' === $tone || ! empty( $row['today'] ) ) {
			$cls = ' is-today';
		} elseif ( 'soon' === $tone ) {
			$cls = ' is-soon';
		} elseif ( 'past' === $tone ) {
			$cls = ' is-past';
		}
		$iso   = (string) ( $row['iso'] ?? '' );
		$month = (string) $row['month'];
		if ( mankai_portal_sess_list_is_pwa_surface() && ! empty( $row['month_chip'] ) ) {
			$month = (string) $row['month_chip'];
		}
		$html .= '<time class="cp-sess-date' . $cls . '"' . ( $iso ? ' datetime="' . esc_attr( $iso ) . '"' : '' ) . '>';
		$html .= '<em>' . esc_html( $month ) . '</em>';
		$html .= '<span class="cp-sess-date-when">';
		$html .= '<strong>' . esc_html( (string) $row['day'] ) . '</strong>';
		if ( ! empty( $row['time_chip'] ) ) {
			$html .= '<span class="cp-sess-date-time">' . esc_html( (string) $row['time_chip'] ) . '</span>';
		}
		$html .= '</span>';
		$html .= '</time>';
	}
	$html .= '<div class="cp-sess-copy">';
	$html .= '<strong>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</strong>';
	if ( ! empty( $row['sub'] ) ) {
		$html .= '<span class="cp-sess-lede">' . esc_html( (string) $row['sub'] ) . '</span>';
	}
	$html .= '<div class="cp-sess-side">';
	$html .= '<span class="cp-home-pill ' . esc_attr( (string) ( $row['pill'] ?? 'cp-home-pill--info' ) ) . '">' . esc_html( (string) ( $row['label'] ?? '' ) ) . '</span>';
	if ( ! empty( $row['due'] ) ) {
		$html .= '<span class="cp-sess-due">' . esc_html( (string) $row['due'] ) . '</span>';
	}
	$html .= '<span class="cp-sess-open">' . esc_html__( 'Open', 'mankai-crm' ) . '</span>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</a>';
	return $html;
}

/**
 * The sessions list's filter script (assets/js/portal-list-filter.js, shared with the invoices list), as
 * HTML for the page string.
 *
 * @return string
 */
function mankai_portal_sess_list_filter_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-sessions-list', 'assets/js/portal-list-filter.js' );
	return (string) ob_get_clean();
}

/**
 * Renders the client portal sessions list.
 *
 * @param int $user_id Client user ID.
 * @return string Sessions list markup.
 */
function mankai_portal_render_sessions_list( $user_id ) {
	$user_id  = absint( $user_id );
	$buckets  = mankai_portal_sess_list_bucketed_rows( $user_id );
	$upcoming = $buckets['upcoming'];
	$progress = $buckets['progress'];
	$past     = $buckets['past'];

	$html  = '<div class="cp-sess">';
	$html .= '<div class="cp-sess-page">';
	$html .= '<header class="cp-sess-intro">';
	$html .= '<h1 id="cp-sess-title" class="cp-sess-title">' . esc_html__( 'Sessions', 'mankai-crm' ) . '</h1>';
	$html .= '<p class="cp-sess-lead">' . esc_html__( 'Dates, status, and balances.', 'mankai-crm' ) . '</p>';
	$html .= '</header>';

	if ( empty( $upcoming ) && empty( $progress ) && empty( $past ) ) {
		$html .= '<section class="cp-sess-block cp-sess-block--empty">';
		$html .= '<div class="cp-sess-empty">';
		if ( function_exists( 'mankai_illust_markup' ) ) {
			$html .= mankai_illust_markup( 'no-upcoming-sessions', array( 'placement' => 'empty' ) );
		}
		$html .= '<p>' . esc_html__( 'No sessions yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Once a session is booked, it will show up here.', 'mankai-crm' ) . '</p>';
		$html .= '</div></section></div></div>';
		return $html;
	}

	$all = array_merge( $upcoming, $progress, $past );

	$html .= '<section class="cp-sess-block" data-cp-sess-list aria-labelledby="cp-sess-title">';
	$html .= mankai_portal_sess_list_render_legend( $upcoming, $progress, $past );
	$html .= '<div class="cp-sess-rows">';
	foreach ( $all as $row ) {
		$html .= mankai_portal_sess_list_render_row( $row );
	}
	$html .= '</div>';
	$html .= '<div class="cp-sess-empty" data-cp-sess-empty hidden>';
	$html .= '<p>' . esc_html__( 'Nothing in this view.', 'mankai-crm' ) . '</p>';
	$html .= '</div>';
	$html .= mankai_portal_sess_list_render_foot();
	$html .= '</section></div></div>';
	$html .= mankai_portal_sess_list_filter_script();

	return $html;
}
