<?php
/**
 * Public booking occupancy: studio-wide busy slots + blocked time + offering windows.
 *
 * Custom session-type calendars change when a type is offered. They do not
 * get a private book. Studio sessions, lead appointments, and blocked time
 * still occupy those slots.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Blocked-time rows (weekly rules included) expand through the shared calendar
// helpers, so booking cannot disagree with what the staff calendar renders.
require_once __DIR__ . '/event-merge.php';

/**
 * Returns a Y-m-d date, or an empty string when the value is not one.
 *
 * @param mixed $v Raw date.
 * @return string Y-m-d or empty.
 */
function mankai_bf_normalize_civil_ymd( $v ) {
	$v = trim( (string) $v );
	if ( $v && false !== strpos( $v, ' ' ) ) {
		$v = substr( $v, 0, (int) strpos( $v, ' ' ) );
	}
	return preg_match( '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $v ) ? $v : '';
}

/**
 * Civil booking date. A posted Y-m-d is kept as-is so timezone conversion
 * cannot slide it to the previous day before the offering-window check.
 *
 * @param mixed $date Raw booking date.
 * @return string Y-m-d or empty.
 */
function mankai_bf_civil_ymd_from_booking_date( $date ) {
	$civil = mankai_bf_normalize_civil_ymd( $date );
	if ( '' !== $civil ) {
		return $civil;
	}
	$ts = strtotime( (string) $date );
	if ( ! $ts ) {
		return '';
	}
	if ( function_exists( 'wp_date' ) ) {
		return (string) wp_date( 'Y-m-d', $ts );
	}
	return gmdate( 'Y-m-d', $ts );
}

/**
 * A session type row as booking, slot generation and checkout should read it.
 *
 * A type books on its own availability exactly as it was saved: the studio calendar, weekly hours (its own
 * weekdays and hours) or limited dates (the days it is offered, each with its own times). The free plugin honours
 * all three (features/calendar/session-type-availability*.php); only choosing and editing weekly hours and limited
 * dates is the separate Pro plugin's. A saved mode therefore never opens times the studio closed, with or without Pro.
 *
 * The add-on catalog reads as empty unless the add-ons module supplies the booking step (it is still stored).
 *
 * @param array<string, mixed> $st Session type row.
 * @return array<string, mixed>
 */
function mankai_bf_session_type_for_booking( array $st ) {
	$stored = $st;

	/**
	 * Filters the session type row booking reads.
	 *
	 * @param array<string, mixed> $st     The row as booking reads it.
	 * @param array<string, mixed> $stored The row as stored.
	 */
	$st = apply_filters( 'mankai_bf_session_type_for_booking', $st, $stored );

	if ( ! function_exists( 'mankai_session_addons_offered' ) || ! mankai_session_addons_offered() ) {
		$st['addon_items'] = array();
	}
	return $st;
}

/**
 * Whether a session type is offered on a civil date. Every date is, unless the type was saved with limited dates
 * (filter `mankai_bf_date_allowed_by_offering_window`, answered by features/calendar/session-type-availability-booking.php). A value that is not a
 * Y-m-d date is never offered.
 *
 * @param string               $date Y-m-d.
 * @param array<string, mixed> $st   Session type row.
 */
function mankai_bf_date_allowed_by_offering_window( $date, array $st ) {
	$date = mankai_bf_normalize_civil_ymd( $date );
	if ( '' === $date ) {
		return false;
	}
	/**
	 * Filters whether a session type is offered on a date.
	 *
	 * @param bool                 $allowed True: the studio calendar decides the day.
	 * @param string               $date    Y-m-d.
	 * @param array<string, mixed> $st      Session type row as booking reads it.
	 */
	return (bool) apply_filters( 'mankai_bf_date_allowed_by_offering_window', true, $date, $st );
}

/**
 * Converts a clock time to minutes from midnight.
 *
 * @param string $t HH:MM or HH:MM:SS.
 * @return int Minutes from midnight.
 */
function mankai_bf_hhmm_to_minutes( $t ) {
	$t = trim( (string) $t );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $t, $m ) ) {
		return max( 0, min( 23, (int) $m[1] ) ) * 60 + max( 0, min( 59, (int) $m[2] ) );
	}
	if ( function_exists( 'mankai_cal_time_to_minutes' ) ) {
		return (int) mankai_cal_time_to_minutes( $t );
	}
	return 0;
}

/**
 * Checks whether a slot and its buffers overlap a busy interval.
 *
 * @param int $slot_start Slot start minutes.
 * @param int $slot_mins  Slot length.
 * @param int $bb         Buffer before.
 * @param int $ba         Buffer after.
 * @param int $busy_start Busy start minutes.
 * @param int $busy_end   Busy end minutes.
 */
function mankai_bf_slot_overlaps_busy( $slot_start, $slot_mins, $bb, $ba, $busy_start, $busy_end ) {
	$slot_end = (int) $slot_start + (int) $slot_mins;
	return ( (int) $slot_start - (int) $bb ) < (int) $busy_end
		&& ( $slot_end + (int) $ba ) > (int) $busy_start;
}

/**
 * Months of studio occupancy the public calendar and slot validation read.
 *
 * The client calendar pages forward without a limit, so anything past the last
 * horizon date (sessions, lead appointments, blocked time, weekly blocks) is
 * invisible to both the calendar and the server-side slot check. Filterable via
 * `mankai_bf_booking_horizon_months`; clamped to 1..60 so a bad filter can neither
 * blank the window nor make weekly-block expansion unbounded.
 *
 * @return int Whole months.
 */
function mankai_bf_booking_horizon_months() {
	$months = 18;
	if ( function_exists( 'apply_filters' ) ) {
		$months = (int) apply_filters( 'mankai_bf_booking_horizon_months', $months );
	}
	return max( 1, min( 60, $months ) );
}

/**
 * Returns the civil start and end dates of the public booking window.
 *
 * @return array{0:string,1:string} Start and end Y-m-d for public booking queries.
 */
function mankai_bf_booking_horizon_ymd() {
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	try {
		$start_dt = new DateTimeImmutable( 'now', $tz );
	} catch ( Exception $e ) {
		return array( '', '' );
	}
	return array(
		$start_dt->format( 'Y-m-d' ),
		$start_dt->modify( '+' . mankai_bf_booking_horizon_months() . ' months' )->format( 'Y-m-d' ),
	);
}

/**
 * Returns get_posts() args for one page of upcoming studio sessions.
 *
 * Both date bounds and the cancelled / no-show exclusion sit in SQL, so dead
 * rows never take a page slot. session_date holds Y-m-d, or "Y-m-d H:i" on
 * legacy rows: a CHAR BETWEEN with an end-of-day upper bound matches both, the
 * same compare mankai_cal_query_session_posts_for_range() uses. Ordering by date
 * then ID keeps paging stable when many sessions share a date.
 *
 * @param string $start_ymd First civil date (today).
 * @param string $end_ymd   Last civil date (horizon end).
 * @param int    $paged     1-based page.
 * @param int    $per_page  Page size.
 * @return array<string, mixed>
 */
function mankai_bf_upcoming_session_query_args( $start_ymd, $end_ymd, $paged = 1, $per_page = 200 ) {
	return array(
		'post_type'              => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
		'post_status'            => 'publish',
		'posts_per_page'         => max( 1, (int) $per_page ),
		'paged'                  => max( 1, (int) $paged ),
		'meta_query'             => array(
			'relation'           => 'AND',
			'cp_bf_session_date' => array(
				'key'     => 'mankai_session_date',
				'value'   => array( (string) $start_ymd, (string) $end_ymd . ' 23:59:59' ),
				'compare' => 'BETWEEN',
				'type'    => 'CHAR',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_session_status',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'mankai_session_status',
					'value'   => array( 'cancelled', 'canceled', 'no_show' ),
					'compare' => 'NOT IN',
				),
			),
		),
		'orderby'                => array(
			'cp_bf_session_date' => 'ASC',
			'ID'                 => 'ASC',
		),
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
	);
}

/**
 * Every id a paged query yields, in order, walking pages until one comes back short.
 *
 * A page that adds no new id also ends the walk, so a pre_get_posts hook that
 * ignores `paged` cannot spin forever. $max_pages is only a last-resort ceiling
 * (200 x 50 = 10,000 live sessions inside the horizon).
 *
 * @param callable $fetch_page Receives a 1-based page number, returns a list of post ids.
 * @param int      $per_page   Page size the fetcher asks for.
 * @param int      $max_pages  Hard page ceiling.
 * @return list<int>
 */
function mankai_bf_collect_paged_ids( callable $fetch_page, $per_page, $max_pages = 50 ) {
	$per_page  = max( 1, (int) $per_page );
	$max_pages = max( 1, (int) $max_pages );
	$ids       = array();
	for ( $page = 1; $page <= $max_pages; $page++ ) {
		$batch = call_user_func( $fetch_page, $page );
		if ( ! is_array( $batch ) || empty( $batch ) ) {
			break;
		}
		$added = 0;
		foreach ( $batch as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ! isset( $ids[ $id ] ) ) {
				$ids[ $id ] = $id;
				++$added;
			}
		}
		if ( 0 === $added || count( $batch ) < $per_page ) {
			break;
		}
	}
	return array_values( $ids );
}

/**
 * Whether a session still holds its slot: cancelled and no-show sessions free it.
 *
 * The same statuses mankai_bf_upcoming_session_query_args() drops in SQL. Public
 * booking (mankai_bf_session_occupancy_row()) and staff conflict detection
 * (mankai_cal_event_holds_time()) both read this.
 *
 * @param mixed $session_status session_status meta.
 */
function mankai_bf_session_holds_slot( $session_status ) {
	return ! in_array( sanitize_key( (string) $session_status ), array( 'cancelled', 'canceled', 'no_show' ), true );
}

/**
 * One studio-occupancy row from a session's stored meta.
 *
 * Null when the session does not hold its slot (cancelled, no-show) or has no
 * usable date. Legacy sessions kept the clock time on session_date ("Y-m-d H:i")
 * and left session_time empty; that time is recovered the way the staff
 * calendar reads it (mankai_portal_normalize_stored_civil_hi()), otherwise the
 * session would occupy its date but block no time at all.
 *
 * @param int   $pid        Session post ID.
 * @param mixed $status_raw session_status meta.
 * @param mixed $date_raw   session_date meta.
 * @param mixed $time_raw   session_time meta.
 * @param mixed $dur_raw    session_duration meta.
 * @param mixed $type_raw   session_type meta.
 * @return array{id:int,date:string,time:string,duration:int,type:string}|null
 */
function mankai_bf_session_occupancy_row( $pid, $status_raw, $date_raw, $time_raw, $dur_raw, $type_raw ) {
	if ( ! mankai_bf_session_holds_slot( $status_raw ) ) {
		return null;
	}
	$d = function_exists( 'mankai_cal_normalize_stored_date_ymd' )
		? mankai_cal_normalize_stored_date_ymd( $date_raw )
		: mankai_bf_normalize_civil_ymd( $date_raw );
	if ( '' === $d ) {
		return null;
	}
	$t = sanitize_text_field( (string) $time_raw );
	if ( '' === $t ) {
		if ( function_exists( 'mankai_portal_normalize_stored_civil_hi' ) ) {
			$t = (string) mankai_portal_normalize_stored_civil_hi( $date_raw, '' );
		} elseif ( is_scalar( $date_raw ) && preg_match( '/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/', trim( (string) $date_raw ), $m ) ) {
			$t = $m[1];
		}
	}
	$dur = (int) $dur_raw;
	if ( $dur < 1 ) {
		$dur = 60;
	}
	return array(
		'id'       => (int) $pid,
		'date'     => $d,
		'time'     => $t,
		'duration' => $dur,
		'type'     => sanitize_key( (string) $type_raw ),
	);
}

/**
 * Upcoming sessions on the studio calendar (any session type), today through
 * the booking horizon.
 *
 * Every live session in the window is returned. A capped list would silently
 * free the slots of the sessions it dropped, and slot validation would then
 * accept a second booking on top of them.
 *
 * A caller that runs the slot engine many times in one request (a month of
 * days) can hand back the rows it already read through the
 * `mankai_bf_pre_upcoming_session_occupancy` filter; null reads them fresh.
 *
 * @return array<int, array{id:int,date:string,time:string,duration:int,type:string}>
 */
function mankai_bf_query_upcoming_session_occupancy() {
	$pre = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_bf_pre_upcoming_session_occupancy', null ) : null;
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return array();
	}
	list( $today, $horizon_end ) = mankai_bf_booking_horizon_ymd();
	if ( '' === $today || '' === $horizon_end ) {
		return array();
	}
	$per_page = 200;
	$ids      = mankai_bf_collect_paged_ids(
		static function ( $page ) use ( $today, $horizon_end, $per_page ) {
			return get_posts( mankai_bf_upcoming_session_query_args( $today, $horizon_end, $page, $per_page ) );
		},
		$per_page
	);
	$out      = array();
	foreach ( array_chunk( $ids, $per_page ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
		foreach ( $chunk as $pid ) {
			$row = mankai_bf_session_occupancy_row(
				$pid,
				get_post_meta( $pid, 'mankai_session_status', true ),
				get_post_meta( $pid, 'mankai_session_date', true ),
				get_post_meta( $pid, 'mankai_session_time', true ),
				get_post_meta( $pid, 'mankai_session_duration', true ),
				get_post_meta( $pid, 'mankai_session_type', true )
			);
			if ( null !== $row ) {
				$out[] = $row;
			}
		}
	}
	return $out;
}

/**
 * Whether a dated lead appointment still holds its slot.
 *
 * Staff cancel an appointment on appointment_status, not lead_status (the
 * outcome buttons write it; mankai_get_appointment_status_options() lists
 * scheduled, confirmed, completed, no_show, rescheduled, cancelled, and the
 * label map also reads "canceled"). A cancelled or no-show appointment frees
 * its slot the way a cancelled or no-show session does in
 * mankai_bf_session_occupancy_row(). An archived lead drops its appointment too;
 * "cancelled" / "lost" are not current lead_status values and stay skipped
 * only for rows written by older builds.
 *
 * Public booking, admin quick slots and staff conflict detection
 * (mankai_cal_event_holds_time()) read this. The staff calendar still renders
 * cancelled appointments; they just raise no conflicts.
 *
 * @param mixed $lead_status        lead_status meta.
 * @param mixed $appointment_status appointment_status meta.
 */
function mankai_bf_lead_appointment_holds_slot( $lead_status, $appointment_status ) {
	if ( in_array( sanitize_key( (string) $appointment_status ), array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
		return false;
	}
	return ! in_array( sanitize_key( (string) $lead_status ), array( 'cancelled', 'canceled', 'lost', 'archived' ), true );
}

/**
 * Dated lead appointments occupy the studio the same way sessions do. A lead
 * already copied onto a session (migrated_from_lead_id) is skipped: the session
 * holds the time, as on the staff side (mankai_cal_slot_occupants()). Rows
 * already read can be handed back through `mankai_bf_pre_upcoming_lead_occupancy`,
 * as for sessions.
 *
 * @return array<int, array{date:string,time:string,duration:int}>
 */
function mankai_bf_query_upcoming_lead_occupancy() {
	$pre = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_bf_pre_upcoming_lead_occupancy', null ) : null;
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! function_exists( 'mankai_cal_query_lead_posts_for_range' ) ) {
		return array();
	}
	list( $start, $end ) = mankai_bf_booking_horizon_ymd();
	if ( '' === $start || '' === $end ) {
		return array();
	}
	$posts = mankai_cal_query_lead_posts_for_range( $start, $end );
	$moved = ( $posts && function_exists( 'mankai_cal_migrated_from_lead_ids' ) ) ? array_flip( mankai_cal_migrated_from_lead_ids() ) : array();
	$out   = array();
	foreach ( $posts as $post ) {
		$lid = (int) $post->ID;
		if ( isset( $moved[ $lid ] ) || ! mankai_bf_lead_appointment_holds_slot( get_post_meta( $lid, 'mankai_lead_status', true ), get_post_meta( $lid, 'mankai_appointment_status', true ) ) ) {
			continue;
		}
		$d = function_exists( 'mankai_cal_normalize_stored_date_ymd' )
			? mankai_cal_normalize_stored_date_ymd( get_post_meta( $lid, 'mankai_appointment_date', true ) )
			: mankai_bf_normalize_civil_ymd( get_post_meta( $lid, 'mankai_appointment_date', true ) );
		if ( '' === $d ) {
			continue;
		}
		$t = sanitize_text_field( (string) get_post_meta( $lid, 'mankai_appointment_time', true ) );
		if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $t ) ) {
			continue;
		}
		$dur = absint( get_post_meta( $lid, 'mankai_appointment_duration', true ) );
		if ( $dur < 1 ) {
			$dur = 60;
		}
		$out[] = array(
			'id'       => $lid,
			'date'     => $d,
			'time'     => $t,
			'duration' => $dur,
		);
	}
	return $out;
}

/**
 * Split occupancy rows into type-scoped dates (max/day) and studio-wide busy slots.
 *
 * Every slot names its source, `kind` ("session" / "lead") and `id` (that post's
 * ID, 0 when the row had none), and `date_ids` lines up with `dates`, so admin
 * quick slots can leave out the session or lead being rescheduled. The public
 * booking calendar reads only date, time and duration.
 *
 * @param array<int, array{id?:int,date:string,time?:string,duration?:int,type?:string}> $sessions Session rows.
 * @param array<int, array{id?:int,date:string,time?:string,duration?:int}>              $leads    Lead rows.
 * @param string                                                                         $type_key Session type key or empty.
 * @return array{dates:string[],date_ids:int[],slots:array<int, array{id:int,kind:string,date:string,time:string,duration:int}>}
 */
function mankai_bf_occupancy_payload_from_rows( array $sessions, array $leads, $type_key = '' ) {
	$type_key = sanitize_key( (string) $type_key );
	$dates    = array();
	$date_ids = array();
	$slots    = array();
	foreach ( $sessions as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$d = mankai_bf_normalize_civil_ymd( $row['date'] ?? '' );
		if ( '' === $d ) {
			continue;
		}
		$t = sanitize_text_field( (string) ( $row['time'] ?? '' ) );
		if ( $t ) {
			$slots[] = mankai_bf_occupancy_slot_with_own_buffers(
				array(
					'id'       => (int) ( $row['id'] ?? 0 ),
					'kind'     => 'session',
					'date'     => $d,
					'time'     => $t,
					'duration' => max( 1, (int) ( $row['duration'] ?? 60 ) ),
				),
				(string) ( $row['type'] ?? '' ),
				$type_key
			);
		}
		if ( '' === $type_key || sanitize_key( (string) ( $row['type'] ?? '' ) ) === $type_key ) {
			$dates[]    = $d;
			$date_ids[] = (int) ( $row['id'] ?? 0 );
		}
	}
	foreach ( $leads as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$d = mankai_bf_normalize_civil_ymd( $row['date'] ?? '' );
		$t = sanitize_text_field( (string) ( $row['time'] ?? '' ) );
		if ( '' === $d || ! $t ) {
			continue;
		}
		$slots[] = array(
			'id'       => (int) ( $row['id'] ?? 0 ),
			'kind'     => 'lead',
			'date'     => $d,
			'time'     => $t,
			'duration' => max( 1, (int) ( $row['duration'] ?? 60 ) ),
		);
	}
	return array(
		'dates'    => array_values( $dates ),
		'date_ids' => $date_ids,
		'slots'    => $slots,
	);
}

/**
 * A session's slot as a slot list should read it, widened by what its own buffers ask for beyond the
 * booked type's.
 *
 * The slot lists (the booking page's script, mankai_cal_quick_session_is_slot_booked()) pad every booking
 * they read with the buffers of the type being booked. That is right when both sessions are of that
 * type, and too little when the session already there keeps wider buffers of its own: a type with no
 * buffers was offered a time right against one that needs half an hour after it. Widening the row by
 * the difference makes the lists keep whichever buffer is wider, the rule the save applies
 * (slot-conflicts.php). A row that would start before midnight starts at midnight.
 *
 * @param array{id:int,kind:string,date:string,time:string,duration:int} $slot        The slot row.
 * @param string                                                         $own_type    The session's own type key.
 * @param string                                                         $booked_type The type being booked ('' for none).
 * @return array{id:int,kind:string,date:string,time:string,duration:int}
 */
function mankai_bf_occupancy_slot_with_own_buffers( array $slot, $own_type, $booked_type ) {
	if ( ! function_exists( 'mankai_cal_resolve_session_buffers' ) || ! preg_match( '/^(\d{1,2}):(\d{2})/', (string) $slot['time'], $m ) ) {
		return $slot;
	}
	$own    = mankai_cal_resolve_session_buffers( $own_type, (int) $slot['id'] );
	$booked = mankai_cal_resolve_session_buffers( $booked_type );
	$start  = (int) $m[1] * 60 + (int) $m[2];
	$before = min( $start, max( 0, (int) $own['before'] - (int) $booked['before'] ) );
	$after  = max( 0, (int) $own['after'] - (int) $booked['after'] );
	if ( $before < 1 && $after < 1 ) {
		return $slot;
	}
	$slot['time']     = sprintf( '%02d:%02d', intdiv( $start - $before, 60 ), ( $start - $before ) % 60 );
	$slot['duration'] = (int) $slot['duration'] + $before + $after;
	return $slot;
}

/**
 * All-day blocked dates plus timed intervals (minutes from midnight).
 *
 * A weekly blocked row occupies every matching weekday in the window, so the
 * range has to be passed in: without it an open-ended rule has no last date.
 *
 * A one-off timed row spanning several dates is one continuous stretch, the way
 * the ICS export writes it (start_date start_time to end_date end_time): the
 * first day runs from its start time to midnight, days in between are closed,
 * and the last day runs from midnight to its end time. A single-day row and each
 * weekly occurrence keep their own start..end window.
 *
 * @param array<int, array<string, mixed>> $blocked_rows Raw blocked-time rows.
 * @param DateTimeZone|null                $tz           Unused: civil dates name the same day in every zone. Kept for callers.
 * @param string                           $range_start  Y-m-d window start, or ''.
 * @param string                           $range_end    Y-m-d window end, or ''.
 * @return array{dates:string[],intervals:array<int, array{date:string,start:int,end:int}>}
 */
function mankai_bf_blocked_occupancy_from_rows( array $blocked_rows, $tz = null, $range_start = '', $range_end = '' ) {
	$range_start = mankai_bf_normalize_civil_ymd( $range_start );
	$range_end   = mankai_bf_normalize_civil_ymd( $range_end );
	$dates       = array();
	$intervals   = array();
	$day_end     = 24 * 60;
	foreach ( $blocked_rows as $b ) {
		if ( ! is_array( $b ) ) {
			continue;
		}
		$all_day    = ! empty( $b['all_day'] );
		$start_m    = 0;
		$end_m      = 0;
		$span_first = '';
		$span_last  = '';
		if ( ! $all_day ) {
			$start_m   = mankai_bf_hhmm_to_minutes( (string) ( $b['start_time'] ?? '00:00' ) );
			$end_m     = mankai_bf_hhmm_to_minutes( (string) ( $b['end_time'] ?? '23:59' ) );
			$row_first = trim( (string) ( $b['start_date'] ?? '' ) );
			$row_last  = trim( (string) ( $b['end_date'] ?? '' ) );
			if ( ! mankai_cal_blocked_row_is_recurring( $b ) && mankai_cal_is_civil_ymd( $row_first ) && mankai_cal_is_civil_ymd( $row_last ) && $row_last > $row_first ) {
				$span_first = $row_first;
				$span_last  = $row_last;
			}
		}
		foreach ( mankai_cal_expand_blocked_row_dates( $b, $range_start, $range_end ) as $ymd ) {
			if ( $all_day ) {
				$dates[] = $ymd;
				continue;
			}
			$iv_start = $start_m;
			$iv_end   = $end_m;
			if ( '' !== $span_first ) {
				if ( $ymd === $span_first ) {
					$iv_end = $day_end;
				} elseif ( $ymd === $span_last ) {
					$iv_start = 0;
					if ( $iv_end < 1 ) {
						// Ends at midnight: nothing of the last day is taken.
						continue;
					}
				} else {
					$dates[] = $ymd;
					continue;
				}
				if ( 0 === $iv_start && $iv_end >= $day_end ) {
					$dates[] = $ymd;
					continue;
				}
			} elseif ( $iv_end <= $iv_start ) {
				$iv_end = min( $day_end, $iv_start + 1 );
			}
			$intervals[] = array(
				'date'  => $ymd,
				'start' => $iv_start,
				'end'   => $iv_end,
			);
		}
	}
	return array(
		'dates'     => array_values( array_unique( $dates ) ),
		'intervals' => $intervals,
	);
}

/**
 * Blocked time across the booking horizon: whole days and timed stretches.
 *
 * A caller that runs the slot engine many times in one request (a month of days) can hand back what
 * it already read through the `mankai_bf_pre_blocked_occupancy` filter; null reads it fresh.
 *
 * @return array{dates:string[],intervals:array<int, array{date:string,start:int,end:int}>}
 */
function mankai_bf_get_blocked_occupancy() {
	$pre = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_bf_pre_blocked_occupancy', null ) : null;
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( ! function_exists( 'mankai_cal_get_blocked_times' ) ) {
		return array(
			'dates'     => array(),
			'intervals' => array(),
		);
	}
	list( $start, $end ) = mankai_bf_booking_horizon_ymd();
	if ( '' === $start || '' === $end ) {
		return array(
			'dates'     => array(),
			'intervals' => array(),
		);
	}
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	return mankai_bf_blocked_occupancy_from_rows( mankai_cal_get_blocked_times( $start, $end ), $tz, $start, $end );
}

/**
 * The booked dates and slots as the public booking calendar may see them: when, and for how long. Not which
 * session or lead holds a slot (the IDs and the kind the studio's own screens use to leave out the one being
 * rescheduled), because anyone can read this payload.
 *
 * @param array<string,mixed> $booked From mankai_bf_get_booked_dates().
 * @return array{dates:string[],slots:array<int,array{date:string,time:string,duration:int}>}
 */
function mankai_bf_public_booked_data( array $booked ) {
	$slots = array();
	foreach ( (array) ( $booked['slots'] ?? array() ) as $slot ) {
		if ( is_array( $slot ) ) {
			$slots[] = array(
				'date'     => (string) ( $slot['date'] ?? '' ),
				'time'     => (string) ( $slot['time'] ?? '' ),
				'duration' => (int) ( $slot['duration'] ?? 60 ),
			);
		}
	}
	return array(
		'dates' => array_values( (array) ( $booked['dates'] ?? array() ) ),
		'slots' => $slots,
	);
}

/**
 * Start times someone else is holding right now (a checkout in progress, or a time held in the chat), as booked
 * slots that only take their start minute: the time list leaves them out, like the chat's own list does, instead
 * of the booking being refused at its last step (the submit still refuses a held time). The asking visitor's own
 * holds stay offered.
 *
 * @param string $owner The asking page's hold owner (mankai_pi_slot_hold_owner_from_request()).
 * @return array<int,array{date:string,time:string,duration:int}>
 */
function mankai_bf_public_held_slots( $owner ) {
	if ( ! function_exists( 'mankai_pi_slot_holds_active_between' ) || ! function_exists( 'mankai_pi_slot_hold_blocked_for' ) ) {
		return array();
	}
	list( $start, $end ) = mankai_bf_booking_horizon_ymd();
	$held                = array();
	foreach ( array_keys( mankai_pi_slot_holds_active_between( $start, $end ) ) as $name ) {
		if ( ! preg_match( '/^mankai_pi_slot_hold_(\d{4}-\d{2}-\d{2})_(\d{1,2})-(\d{2})$/', (string) $name, $m ) ) {
			continue;
		}
		$time = str_pad( $m[2], 2, '0', STR_PAD_LEFT ) . ':' . $m[3];
		if ( mankai_pi_slot_hold_blocked_for( $m[1], $m[2] . ':' . $m[3], (string) $owner ) ) {
			$held[] = array(
				'date'     => $m[1],
				'time'     => $time,
				'duration' => 1,
			);
		}
	}
	return $held;
}

/**
 * Payload shared by the public booking calendar and its refresh endpoint.
 *
 * @param string $session_type_key Session type key or empty.
 * @param bool   $for_visitor      True for the page's own refresh, which says whose holds are its own: held times
 *                                 are left out of the time list then (a cached first render cannot know).
 * @return array{bookedData:array,blockedDates:string[],blockedIntervals:array,calendarAvailability:array}
 */
function mankai_bf_public_calendar_payload( $session_type_key = '', $for_visitor = false ) {
	$blocked = function_exists( 'mankai_bf_get_blocked_occupancy' ) ? mankai_bf_get_blocked_occupancy() : array(
		'dates'     => array(),
		'intervals' => array(),
	);
	$booked  = mankai_bf_public_booked_data( function_exists( 'mankai_bf_get_booked_dates' ) ? mankai_bf_get_booked_dates( $session_type_key ) : array() );
	if ( $for_visitor && function_exists( 'mankai_pi_slot_hold_owner_from_request' ) ) {
		$booked['slots'] = array_merge( $booked['slots'], mankai_bf_public_held_slots( mankai_pi_slot_hold_owner_from_request( '' ) ) );
	}
	return array(
		'bookedData'           => $booked,
		'blockedDates'         => isset( $blocked['dates'] ) && is_array( $blocked['dates'] ) ? $blocked['dates'] : array(),
		'blockedIntervals'     => isset( $blocked['intervals'] ) && is_array( $blocked['intervals'] ) ? $blocked['intervals'] : array(),
		'calendarAvailability' => function_exists( 'mankai_cal_get_availability' ) ? mankai_cal_get_availability() : array(),
	);
}
