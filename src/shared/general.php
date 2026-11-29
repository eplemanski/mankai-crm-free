<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// General helper utilities.

/**
 * Builds a Google Calendar template URL for an event.
 *
 * @param string $title    Event title.
 * @param int    $start_ts Start timestamp.
 * @param int    $end_ts   End timestamp.
 * @param string $details  Optional event details.
 * @return string Calendar URL, or an empty string when no start time is given.
 */
function mankai_portal_build_google_calendar_url( $title, $start_ts, $end_ts, $details = '' ) {
	$title    = sanitize_text_field( (string) $title );
	$details  = sanitize_text_field( (string) $details );
	$start_ts = absint( $start_ts );
	$end_ts   = absint( $end_ts );

	if ( ! $start_ts ) {
		return '';
	}
	if ( ! $end_ts || $end_ts <= $start_ts ) {
		$end_ts = $start_ts + HOUR_IN_SECONDS;
	}

	$tz = wp_timezone_string();
	if ( ! $tz ) {
		$tz = 'UTC';
	}

	try {
		$tz_obj  = new DateTimeZone( $tz );
		$start   = new DateTimeImmutable( '@' . $start_ts );
		$end     = new DateTimeImmutable( '@' . $end_ts );
		$start   = $start->setTimezone( $tz_obj );
		$end     = $end->setTimezone( $tz_obj );
		$start_s = $start->format( 'Ymd\THis' );
		$end_s   = $end->format( 'Ymd\THis' );
	} catch ( Exception $e ) {
		$start_s = gmdate( 'Ymd\THis', $start_ts );
		$end_s   = gmdate( 'Ymd\THis', $end_ts );
		$tz      = 'UTC';
	}

	$args = array(
		'action'  => 'TEMPLATE',
		'text'    => $title,
		'dates'   => $start_s . '/' . $end_s,
		'details' => $details,
		'ctz'     => $tz,
	);

	$query = http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	return 'https://calendar.google.com/calendar/render?' . $query;
}

/**
 * Returns a display label for an appointment status.
 *
 * @param string $status   Stored status slug.
 * @param int    $start_ts Start timestamp.
 * @return string Display label.
 */
function mankai_portal_get_appointment_status_label( $status, $start_ts ) {
	$status   = strtolower( sanitize_text_field( (string) $status ) );
	$start_ts = absint( $start_ts );
	$now      = time();

	if ( 'completed' === $status ) {
		if ( $start_ts && $start_ts > $now ) {
			return _x( 'Upcoming', 'appointment status', 'mankai-crm' );
		}
		return _x( 'Past', 'appointment status', 'mankai-crm' );
	}
	if ( 'failed' === $status ) {
		if ( $start_ts && $start_ts > $now ) {
			return _x( 'Upcoming', 'appointment status', 'mankai-crm' );
		}
		return _x( 'Missed', 'appointment status', 'mankai-crm' );
	}
	if ( 'approved' === $status || 'confirmed' === $status ) {
		return _x( 'Confirmed', 'appointment status', 'mankai-crm' );
	}
	if ( 'pending' === $status ) {
		return _x( 'Pending', 'appointment status', 'mankai-crm' );
	}
	if ( $start_ts && $start_ts > $now && $status ) {
		return _x( 'Upcoming', 'appointment status', 'mankai-crm' );
	}
	return $status ? ucfirst( $status ) : '-';
}


/**
 * Whether a user may access finance operations (bookkeeping KPIs, refunds, manual payments, exports, expenses).
 * Default: same as Administrators (`manage_options`).
 *
 * **Custom roles:** Sites that need a non-admin bookkeeper should grant an appropriate capability, then use the
 * `mankai_portal_user_can_manage_finance` filter (two args: bool $allowed, int|null $user_id) to return true for that
 * user. The expense CPT maps primitive caps through `mankai_portal_expense_user_has_cap`, which already consults
 * this same helper so `MANKAI_PORTAL_EXPENSE_CAP` stays aligned with Bookkeeping and the Expenses UI.
 *
 * @param int|null $user_id Optional. User ID for capability checks (e.g. map_meta_cap). Defaults to current user.
 * @return bool
 */
function mankai_portal_user_can_manage_finance( $user_id = null ) {
	if ( null === $user_id ) {
		return (bool) apply_filters( 'mankai_portal_user_can_manage_finance', current_user_can( 'manage_options' ), null );
	}
	$uid = absint( $user_id );
	if ( ! $uid ) {
		return false;
	}
	return (bool) apply_filters( 'mankai_portal_user_can_manage_finance', user_can( $uid, 'manage_options' ), $uid );
}
