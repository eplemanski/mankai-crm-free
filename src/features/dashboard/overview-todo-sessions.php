<?php
/**
 * The Overview's To do card, session work: sessions that are over but still marked Booked ("Did it happen?")
 * and sessions that are close and still lack their contract, questionnaire or retainer ("Before the session").
 *
 * Both are sources of the card (see overview-todo.php), so the card, the Today's Tasks deck and the badge on its
 * button count them as one. Neither does what the system already does for the studio: nothing here moves a
 * session on by itself (only the studio knows that a shoot took place), and a missing contract, questionnaire or
 * retainer is a task only once the automatic reminder for it has gone, is switched off, or the session is so near
 * that waiting for it would be too late (src/features/email-events/document-sign-reminders.php, the
 * questionnaire reminders and the payment ladder).
 *
 * The sessions behind both are read once and kept for ten minutes, with the other kept parts of the card
 * (mankai_dashboard_overview_todo_cache_clear() drops them when a session changes).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seconds a session must have been over before the deck asks whether it happened.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_outcome_grace() {
	return HOUR_IN_SECONDS;
}

/**
 * Days ahead a session is checked for its contract, questionnaire and retainer.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_prep_days() {
	return max( 1, (int) apply_filters( 'mankai_dashboard_overview_todo_prep_days', 7 ) );
}

/**
 * Whether the studio uses sessions at all (the module that Today's Tasks and the command palette also read).
 *
 * @return bool
 */
function mankai_dashboard_overview_todo_sessions_on() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_shell_command_work_modules' ) ) {
		return true;
	}
	$modules = mankai_shell_command_work_modules();
	return ! empty( $modules['sessions'] );
}

/**
 * A client's first name for a sentence about them, else their display name, else "the client".
 *
 * @param int $user_id The client's user ID (0 when the record names none).
 * @return string
 */
function mankai_dashboard_overview_todo_client_first( $user_id ) {
	$user = $user_id ? get_userdata( (int) $user_id ) : false;
	if ( ! $user ) {
		return __( 'the client', 'mankai-crm' );
	}
	return '' !== trim( (string) $user->first_name ) ? trim( (string) $user->first_name ) : trim( (string) $user->display_name );
}

/**
 * When a session starts and ends, as Unix times in the site's timezone.
 *
 * A session without a time is taken to run through the end of its day; one without a length runs as long as its
 * type's default.
 *
 * @param int $session_id Session post ID.
 * @return array{start:int,end:int,timed:bool} Zeros when the session has no date; timed is false when it has a date but no time.
 */
function mankai_dashboard_overview_todo_session_span( $session_id ) {
	$session_id = absint( $session_id );
	$none       = array(
		'start' => 0,
		'end'   => 0,
		'timed' => false,
	);
	$raw_date   = get_post_meta( $session_id, 'mankai_session_date', true );
	$date       = function_exists( 'mankai_portal_normalize_stored_civil_ymd' ) ? (string) mankai_portal_normalize_stored_civil_ymd( $raw_date ) : substr( (string) $raw_date, 0, 10 );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return $none;
	}
	$time = function_exists( 'mankai_portal_normalize_stored_civil_hi' ) ? (string) mankai_portal_normalize_stored_civil_hi( $raw_date, get_post_meta( $session_id, 'mankai_session_time', true ) ) : (string) get_post_meta( $session_id, 'mankai_session_time', true );
	$zone = wp_timezone();
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$day = date_create_immutable( $date . ' 23:59:59', $zone );
		return $day ? array(
			'start' => $day->getTimestamp(),
			'end'   => $day->getTimestamp(),
			'timed' => false,
		) : $none;
	}
	$start = date_create_immutable( $date . ' ' . $time, $zone );
	if ( ! $start ) {
		return $none;
	}
	$minutes = absint( get_post_meta( $session_id, 'mankai_session_duration', true ) );
	if ( $minutes < 1 ) {
		$type    = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
		$minutes = function_exists( 'mankai_cal_session_type_default_duration' ) ? (int) mankai_cal_session_type_default_duration( $type ) : 60;
	}
	return array(
		'start' => $start->getTimestamp(),
		'end'   => $start->getTimestamp() + ( max( 1, $minutes ) * MINUTE_IN_SECONDS ),
		'timed' => true,
	);
}

/**
 * The sessions marked Booked whose date has come, up to 300, the oldest date first.
 *
 * @param string $from  Earliest session date, Y-m-d ('' for no limit).
 * @param string $until Latest session date, Y-m-d.
 * @return int[] Session post IDs.
 */
function mankai_dashboard_overview_todo_booked_sessions( $from, $until ) {
	$compare = array(
		'key'     => 'mankai_session_date',
		'value'   => '' !== $from ? array( $from, $until ) : $until,
		'compare' => '' !== $from ? 'BETWEEN' : '<=',
		'type'    => 'DATE',
	);
	$ids     = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 300, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only; a studio has far fewer sessions in these few days.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => 'mankai_session_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the one sort the list needs.
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the status and date tests the list needs, on a post type of a few thousand rows.
				'relation' => 'AND',
				array(
					'key'     => 'mankai_session_status',
					'value'   => mankai_portal_session_status_query_values( 'booked' ),
					'compare' => 'IN',
				),
				$compare,
			),
		)
	);
	return array_map( 'absint', $ids );
}

/**
 * The sessions that are over but still Booked, the one over longest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, who, name, start, end.
 */
function mankai_dashboard_overview_todo_outcomes_data( $now ) {
	if ( ! mankai_dashboard_overview_todo_sessions_on() ) {
		return array();
	}
	$out = array();
	foreach ( mankai_dashboard_overview_todo_booked_sessions( '', wp_date( 'Y-m-d', (int) $now ) ) as $id ) {
		$span = mankai_dashboard_overview_todo_session_span( $id );
		if ( $span['end'] < 1 || $span['end'] + mankai_dashboard_overview_todo_outcome_grace() > $now ) {
			continue;
		}
		$out[] = array(
			'id'    => $id,
			'who'   => mankai_dashboard_overview_todo_client_first( (int) get_post_meta( $id, 'mankai_client_user_id', true ) ),
			'name'  => (string) get_the_title( $id ),
			'start' => $span['start'],
			'end'   => $span['end'],
			'timed' => $span['timed'],
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['end'] <=> $b['end'];
		}
	);
	return $out;
}

/**
 * How long ago something happened, in days.
 *
 * @param int $since Unix time it happened.
 * @param int $now   Unix time.
 * @return string
 */
function mankai_dashboard_overview_todo_days_ago_text( $since, $now ) {
	$days = max( 1, (int) floor( ( (int) $now - (int) $since ) / DAY_IN_SECONDS ) );
	/* translators: %d: days */
	return sprintf( _n( '%d day ago', '%d days ago', $days, 'mankai-crm' ), $days );
}

/**
 * Whether the automatic reminder for something has already done its part, or is off, so the studio picks it up.
 *
 * @param string $kind       Obligation kind (sign, questionnaire, pay).
 * @param int    $session_id Session post ID.
 * @param int    $days_until Days until the session (0 today).
 * @return bool
 */
function mankai_dashboard_overview_todo_reminder_is_spent( $kind, $session_id, $days_until ) {
	if ( $days_until <= 2 ) {
		return true; // Too near to wait for the next automatic one.
	}
	$events = array(
		'sign'          => 'document_sign_reminder',
		'questionnaire' => 'questionnaire_reminder',
		'pay'           => 'upcoming_payment_reminder',
	);
	$event  = $events[ $kind ] ?? '';
	if ( '' !== $event && function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		$config = mankai_portal_email_events_get_event_config( $event );
		if ( empty( $config['enabled'] ) ) {
			return true;
		}
	}
	if ( 'pay' === $kind && function_exists( 'mankai_portal_pay_reminders_settings' ) ) {
		$cfg = mankai_portal_pay_reminders_settings();
		if ( empty( $cfg['enabled'] ) || ( function_exists( 'mankai_portal_pay_reminders_skip_reason' ) && '' !== mankai_portal_pay_reminders_skip_reason( $session_id ) ) ) {
			return true;
		}
	}
	if ( ! function_exists( 'mankai_portal_obligation_last_sent' ) ) {
		return false;
	}
	return mankai_portal_obligation_last_sent( $kind, $session_id, $kind . ':' . $session_id ) > 0;
}

/**
 * What an upcoming session still lacks that the studio has to chase, as keys and lines of text.
 *
 * @param int $session_id Session post ID.
 * @param int $days_until Days until the session.
 * @param int $now        Unix time.
 * @return array<int,array{key:string,text:string}>
 */
function mankai_dashboard_overview_todo_prep_missing( $session_id, $days_until, $now ) {
	$missing = array();
	if ( function_exists( 'mankai_portal_session_is_contract_required' ) && mankai_portal_session_is_contract_required( $session_id ) && ! (int) get_post_meta( $session_id, 'mankai_contract_signed', true ) ) {
		$doc  = function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ? mankai_portal_doc_get_primary_unsigned_instance( $session_id ) : null;
		$sent = is_array( $doc ) && function_exists( 'mankai_portal_doc_sent_at_raw' ) ? (int) strtotime( (string) mankai_portal_doc_sent_at_raw( $doc ) ) : 0;
		if ( $sent < 1 ) {
			$missing[] = array(
				'key'  => 'contract_unsent',
				'text' => __( 'Contract not sent yet', 'mankai-crm' ),
			);
		} elseif ( mankai_dashboard_overview_todo_reminder_is_spent( 'sign', $session_id, $days_until ) ) {
			$missing[] = array(
				'key'  => 'sign',
				/* translators: %s: how long ago the contract was sent, e.g. "25 days ago" */
				'text' => sprintf( __( 'Contract not signed (sent %s)', 'mankai-crm' ), mankai_dashboard_overview_todo_days_ago_text( $sent, $now ) ),
			);
		}
	}
	$quest = function_exists( 'mankai_portal_questionnaire_reminder_state' ) ? mankai_portal_questionnaire_reminder_state( $session_id ) : null;
	if ( is_array( $quest ) && function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) && ! mankai_portal_is_session_questionnaire_done_for_ui( $session_id ) && mankai_dashboard_overview_todo_reminder_is_spent( 'questionnaire', $session_id, $days_until ) ) {
		$missing[] = array(
			'key'  => 'questionnaire',
			'text' => __( 'Questionnaire not completed', 'mankai-crm' ),
		);
	}
	$tolerance = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( function_exists( 'mankai_portal_unpaid_retainer_amount' ) && mankai_portal_unpaid_retainer_amount( $session_id ) > $tolerance && mankai_dashboard_overview_todo_reminder_is_spent( 'pay', $session_id, $days_until ) ) {
		$missing[] = array(
			'key'  => 'pay',
			'text' => __( 'Retainer not paid', 'mankai-crm' ),
		);
	}
	return $missing;
}

/**
 * The sessions in the next days that still lack something the studio has to chase, the nearest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, who, name, start, days, missing.
 */
function mankai_dashboard_overview_todo_prep_data( $now ) {
	if ( ! mankai_dashboard_overview_todo_sessions_on() ) {
		return array();
	}
	$today = wp_date( 'Y-m-d', (int) $now );
	$until = wp_date( 'Y-m-d', (int) $now + ( mankai_dashboard_overview_todo_prep_days() * DAY_IN_SECONDS ) );
	$out   = array();
	foreach ( mankai_dashboard_overview_todo_booked_sessions( $today, $until ) as $id ) {
		$span = mankai_dashboard_overview_todo_session_span( $id );
		if ( $span['end'] < $now ) {
			continue; // Today's, already over: "Did it happen?" has it.
		}
		$days    = (int) floor( ( strtotime( wp_date( 'Y-m-d', $span['start'] ) . ' 00:00:00 UTC' ) - strtotime( $today . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
		$missing = mankai_dashboard_overview_todo_prep_missing( $id, max( 0, $days ), (int) $now );
		if ( ! $missing ) {
			continue;
		}
		$out[] = array(
			'id'      => $id,
			'who'     => mankai_dashboard_overview_todo_client_first( (int) get_post_meta( $id, 'mankai_client_user_id', true ) ),
			'name'    => (string) get_the_title( $id ),
			'start'   => $span['start'],
			'days'    => max( 0, $days ),
			'missing' => $missing,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['start'] <=> $b['start'];
		}
	);
	return $out;
}

/**
 * The staff page of a session.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_dashboard_overview_todo_session_url( $session_id ) {
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => absint( $session_id ) ) ) : '';
}

/**
 * When a session was or is, said short: "Sun, Nov 1 at 10:00 am", or just "Sun, Nov 1" for a session with no time.
 *
 * @param int  $start Unix time.
 * @param bool $timed Whether the session has a start time (false says the date only).
 * @return string
 */
function mankai_dashboard_overview_todo_when_text( $start, $timed = true ) {
	if ( ! $timed ) {
		return mankai_portal_client_date( 'weekday_short', (int) $start );
	}
	/* translators: 1: weekday and date, e.g. "Sun, Nov 1", 2: time, e.g. "10:00 am" */
	return sprintf( __( '%1$s at %2$s', 'mankai-crm' ), mankai_portal_client_date( 'weekday_short', (int) $start ), mankai_portal_client_date( 'time', (int) $start ) );
}

/**
 * Did it happen?: sessions that are over and still Booked. Staff only (changing a session is the studio's call).
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix time for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_outcomes( $limit = 5, $now = 0 ) {
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$data = mankai_dashboard_overview_todo_sessions_kept( $now )['outcomes'];
	if ( ! $data ) {
		return array();
	}
	$rows = array();
	foreach ( array_slice( $data, 0, max( 1, (int) $limit ) ) as $rec ) {
		$rows[] = array(
			'id'          => 'sess_status_' . $rec['id'],
			'entity_type' => 'session',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'calendar',
			'tone'        => 'violet',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( 'Did %s’s session happen?', 'mankai-crm' ), $rec['who'] ),
			'sub'         => '' !== $rec['name'] ? $rec['name'] : mankai_dashboard_overview_todo_when_text( $rec['start'], ! empty( $rec['timed'] ) ),
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['end'], $now, 'ago' ),
			'url'         => mankai_dashboard_overview_todo_session_url( $rec['id'] ),
		);
	}
	return array(
		'key'      => 'outcomes',
		'label'    => __( 'Sessions to report', 'mankai-crm' ),
		'count'    => count( $data ),
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions' ) : '',
	);
}

/**
 * Before the session: upcoming sessions that still lack something the studio has to chase.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix time for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_prep( $limit = 5, $now = 0 ) {
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$data = mankai_dashboard_overview_todo_sessions_kept( $now )['prep'];
	if ( ! $data ) {
		return array();
	}
	$rows = array();
	foreach ( array_slice( $data, 0, max( 1, (int) $limit ) ) as $rec ) {
		$days = (int) $rec['days'];
		if ( 0 === $days ) {
			$when = __( 'Today', 'mankai-crm' );
		} elseif ( 1 === $days ) {
			$when = __( 'Tomorrow', 'mankai-crm' );
		} else {
			/* translators: %d: days until the session */
			$when = sprintf( _n( 'In %d day', 'In %d days', $days, 'mankai-crm' ), $days );
		}
		$rows[] = array(
			'id'          => 'sess_prep_' . $rec['id'],
			'entity_type' => 'session',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'clipboard',
			'tone'        => 'amber',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( 'Before %s’s session', 'mankai-crm' ), $rec['who'] ),
			'sub'         => implode( ', ', array_column( $rec['missing'], 'text' ) ),
			'pill'        => array( $days <= 1 ? 'red' : 'amber', $when ),
			'url'         => mankai_dashboard_overview_todo_session_url( $rec['id'] ),
		);
	}
	return array(
		'key'      => 'prep',
		'label'    => __( 'Before the session', 'mankai-crm' ),
		'count'    => count( $data ),
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions' ) : '',
	);
}

/**
 * The session-based parts of the card, kept ten minutes (cleared with the other kept parts).
 *
 * @param int $now Unix time.
 * @return array{day:string,outcomes:array<int,array<string,mixed>>,prep:array<int,array<string,mixed>>}
 */
function mankai_dashboard_overview_todo_sessions_kept( $now = 0 ) {
	$now    = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$day    = wp_date( 'Y-m-d', $now );
	$cached = get_transient( 'mankai_dash_todo_sessions_v1' );
	if ( is_array( $cached ) && ( $cached['day'] ?? '' ) === $day && isset( $cached['outcomes'], $cached['prep'] ) && mankai_dashboard_overview_todo_cache_lang_ok( $cached ) ) {
		return $cached;
	}
	$data = array(
		'lang'     => mankai_dashboard_overview_todo_cache_lang(),
		'day'      => $day,
		'outcomes' => mankai_dashboard_overview_todo_outcomes_data( $now ),
		'prep'     => mankai_dashboard_overview_todo_prep_data( $now ),
	);
	set_transient( 'mankai_dash_todo_sessions_v1', $data, 10 * MINUTE_IN_SECONDS );
	return $data;
}
