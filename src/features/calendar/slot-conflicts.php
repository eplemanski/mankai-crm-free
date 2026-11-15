<?php
/**
 * What a session at a date, time and length would collide with.
 *
 * One rule for every staff save and every staff time picker, read from the
 * same rows the booking page reads (mankai_bf_session_occupancy_row(),
 * mankai_bf_lead_appointment_holds_slot()), so the two never disagree about what
 * is on the calendar:
 *
 * - A session or a dated appointment takes its clock time plus its own
 *   buffers (its type's, or the session's own override).
 * - The session being saved also keeps its type's buffers clear on both
 *   sides of every other booking, which is how the booking page pads the
 *   bookings it reads. So the gap two bookings need is never smaller here
 *   than on the booking page, and never smaller than the calendar's own
 *   conflict badge asks for.
 * - One ending exactly when the next starts (buffers included) is fine. A
 *   minute of overlap is a collision.
 * - Cancelled and no-show sessions, cancelled appointments and archived
 *   leads take no time. Neither does a session with a date but no start time.
 *
 * Times are civil (wall clock) minutes, the way every screen shows them, so
 * a session that runs past midnight reaches into the next day and a
 * daylight-saving change never moves a booking.
 *
 * Time the owner blocked off is a collision for a staff save too
 * (slot-blocks.php adds the blocks to these checks). Closed hours are not:
 * staff may give a session a time outside the studio's hours on purpose
 * (quick-chosen-time.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A civil date as a day count, so dates can be added to and compared without a timezone.
 *
 * @param mixed $ymd Y-m-d.
 * @return int|null Days since 1970-01-01, or null when it is not a real date.
 */
function mankai_cal_slot_day_number( $ymd ) {
	if ( ! is_scalar( $ymd ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( (string) $ymd ), $m ) ) {
		return null;
	}
	if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	return (int) floor( gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ) / 86400 );
}

/**
 * The civil date and clock time of a minute on the line mankai_cal_slot_window() counts on.
 *
 * @param int $minute Civil minute.
 * @return array{date:string,time:string} Y-m-d and HH:MM.
 */
function mankai_cal_slot_minute_parts( $minute ) {
	$minute = (int) $minute;
	$day    = (int) floor( $minute / 1440 );
	$clock  = $minute - $day * 1440;
	return array(
		'date' => gmdate( 'Y-m-d', $day * 86400 + 43200 ),
		'time' => sprintf( '%02d:%02d', intdiv( $clock, 60 ), $clock % 60 ),
	);
}

/**
 * The stretch of clock time a booking takes, in civil minutes.
 *
 * @param mixed $date     Y-m-d.
 * @param mixed $time     HH:MM (seconds are ignored).
 * @param mixed $duration Minutes.
 * @return array{start:int,end:int}|null Null when it has no date, no clock time or no length.
 */
function mankai_cal_slot_window( $date, $time, $duration ) {
	$day      = mankai_cal_slot_day_number( $date );
	$duration = (int) $duration;
	if ( null === $day || $duration < 1 || ! is_scalar( $time ) || ! preg_match( '/^(\d{1,2}):(\d{2})/', trim( (string) $time ), $m ) ) {
		return null;
	}
	if ( (int) $m[1] > 23 || (int) $m[2] > 59 ) {
		return null;
	}
	$start = $day * 1440 + (int) $m[1] * 60 + (int) $m[2];
	return array(
		'start' => $start,
		'end'   => $start + $duration,
	);
}

/**
 * A clock time the way the CRM prints one: "11:30 AM".
 *
 * @param string $hhmm HH:MM.
 * @return string
 */
function mankai_cal_slot_clock_label( $hhmm ) {
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', (string) $hhmm, $m ) ) {
		return '';
	}
	$hour = (int) $m[1] % 24;
	$h12  = $hour % 12;
	return ( 0 === $h12 ? 12 : $h12 ) . ':' . $m[2] . ' ' . ( $hour >= 12 ? 'PM' : 'AM' );
}

/**
 * Which of the bookings on the calendar a session would collide with.
 *
 * $rule is "save" for a session being placed (the rule in this file's header) or "own" for two
 * bookings already on the calendar, where each keeps only its own buffers: the calendar's conflict
 * badge, the same answer whichever of the two is asked about.
 *
 * @param array<string,mixed>            $want      date, time, duration, buffer_before, buffer_after, exclude_session_id,
 *                                                  exclude_lead_id, client_user_id (that client's own appointments are skipped).
 * @param array<int,array<string,mixed>> $occupants Rows from mankai_cal_slot_occupants().
 * @param string                         $rule      save|own.
 * @return array<int,array<string,mixed>> The colliding rows, earliest first.
 */
function mankai_cal_slot_collisions_among( array $want, array $occupants, $rule = 'save' ) {
	$window = mankai_cal_slot_window( $want['date'] ?? '', $want['time'] ?? '', $want['duration'] ?? 0 );
	if ( null === $window ) {
		return array();
	}
	$before = max( 0, (int) ( $want['buffer_before'] ?? 0 ) );
	$after  = max( 0, (int) ( $want['buffer_after'] ?? 0 ) );
	$own    = 'own' === $rule;
	$hits   = array();
	foreach ( $occupants as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['start'], $row['end'] ) || mankai_cal_slot_row_is_skipped( $row, $want ) ) {
			continue;
		}
		// A time block has no buffers and gets none: the session's own stay out of it, as on the booking page.
		$bare       = $own || 'block' === ( $row['kind'] ?? '' );
		$row_before = max( 0, (int) ( $row['buffer_before'] ?? 0 ) );
		$row_after  = max( 0, (int) ( $row['buffer_after'] ?? 0 ) );
		$pad_before = $bare ? $row_before : max( $row_before, $before );
		$pad_after  = $bare ? $row_after : max( $row_after, $after );
		if ( ( $window['start'] - $before ) < ( (int) $row['end'] + $pad_after ) && ( $window['end'] + $after ) > ( (int) $row['start'] - $pad_before ) ) {
			$hits[] = $row;
		}
	}
	usort(
		$hits,
		static function ( $a, $b ) {
			return array( (int) $a['start'], (int) ( $a['id'] ?? 0 ) ) <=> array( (int) $b['start'], (int) ( $b['id'] ?? 0 ) );
		}
	);
	return $hits;
}

/**
 * Whether a booking is left out of a collision check: the session itself, the lead a session is
 * being made from, and the same client's own dated appointment (the one their session came from).
 *
 * @param array<string,mixed> $row  Occupant row.
 * @param array<string,mixed> $want The session being checked.
 * @return bool
 */
function mankai_cal_slot_row_is_skipped( array $row, array $want ) {
	$id = (int) ( $row['id'] ?? 0 );
	if ( 'block' === ( $row['kind'] ?? '' ) ) {
		return false;
	}
	if ( 'lead' !== ( $row['kind'] ?? 'session' ) ) {
		return $id > 0 && (int) ( $want['exclude_session_id'] ?? 0 ) === $id;
	}
	if ( $id > 0 && (int) ( $want['exclude_lead_id'] ?? 0 ) === $id ) {
		return true;
	}
	$client = (int) ( $want['client_user_id'] ?? 0 );
	return $client > 0 && (int) ( $row['client_user_id'] ?? 0 ) === $client;
}

/**
 * The bookings a session at this date, time and length would collide with, read from the calendar.
 *
 * @param array<string,mixed> $want  See mankai_cal_slot_collisions_among().
 * @param bool                $fresh Read past this request's caches: for the check made under the date lock.
 * @param string              $rule  save|own.
 * @return array<int,array<string,mixed>>
 */
function mankai_cal_slot_collisions( array $want, $fresh = false, $rule = 'save' ) {
	$window = mankai_cal_slot_window( $want['date'] ?? '', $want['time'] ?? '', $want['duration'] ?? 0 );
	if ( null === $window ) {
		return array();
	}
	// A day either side: a booking that starts the evening before, or this one running past midnight.
	$from = mankai_cal_slot_minute_parts( $window['start'] - 1440 )['date'];
	$to   = mankai_cal_slot_minute_parts( $window['end'] + 1440 )['date'];
	return mankai_cal_slot_collisions_among( $want, mankai_cal_slot_occupants( $from, $to, $fresh ), $rule );
}

/**
 * Every booking that takes clock time between two dates: sessions and dated lead appointments.
 *
 * Reads the calendar's own range queries, so nothing is capped and legacy date shapes are found.
 * A lead already copied onto a session is left out, as on the staff calendar.
 *
 * @param string $from_ymd First date, Y-m-d.
 * @param string $to_ymd   Last date, Y-m-d.
 * @param bool   $fresh    Read past this request's caches.
 * @return array<int,array<string,mixed>> kind, id, date, time, duration, buffer_before, buffer_after, start, end, title, client, client_user_id.
 */
function mankai_cal_slot_occupants( $from_ymd, $to_ymd, $fresh = false ) {
	/**
	 * Hands back rows already read (a month of days asked one at a time), or stands in for the calendar in tests.
	 *
	 * @param array|null $rows  Null reads the calendar.
	 * @param string     $from  First date.
	 * @param string     $to    Last date.
	 * @param bool       $fresh Whether the caller asked for a read past the caches.
	 */
	$pre = apply_filters( 'mankai_cal_pre_slot_occupants', null, $from_ymd, $to_ymd, $fresh );
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( $fresh ) {
		// WordPress keeps post queries for the request: forget them, another save may have landed since.
		wp_cache_delete( 'last_changed', 'posts' );
	}
	$rows = array();
	foreach ( mankai_cal_query_session_posts_for_range( $from_ymd, $to_ymd ) as $post ) {
		if ( $fresh ) {
			wp_cache_delete( (int) $post->ID, 'post_meta' );
		}
		$row = mankai_cal_slot_session_occupant( (int) $post->ID, (string) $post->post_title );
		if ( null !== $row ) {
			$rows[] = $row;
		}
	}
	$leads = mankai_cal_query_lead_posts_for_range( $from_ymd, $to_ymd );
	$moved = $leads ? array_flip( mankai_cal_migrated_from_lead_ids() ) : array();
	foreach ( $leads as $post ) {
		if ( isset( $moved[ (int) $post->ID ] ) ) {
			continue;
		}
		if ( $fresh ) {
			wp_cache_delete( (int) $post->ID, 'post_meta' );
		}
		$row = mankai_cal_slot_lead_occupant( (int) $post->ID, (string) $post->post_title );
		if ( null !== $row ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * One session as a booking on the clock, or null when it takes no time (cancelled, no-show, no start time).
 *
 * @param int    $session_id Session post ID.
 * @param string $title      Its title.
 * @return array<string,mixed>|null
 */
function mankai_cal_slot_session_occupant( $session_id, $title = '' ) {
	$session_id = absint( $session_id );
	$type       = get_post_meta( $session_id, 'mankai_session_type', true );
	$base       = mankai_bf_session_occupancy_row(
		$session_id,
		get_post_meta( $session_id, 'mankai_session_status', true ),
		get_post_meta( $session_id, 'mankai_session_date', true ),
		get_post_meta( $session_id, 'mankai_session_time', true ),
		get_post_meta( $session_id, 'mankai_session_duration', true ),
		$type
	);
	$window     = null === $base ? null : mankai_cal_slot_window( $base['date'], $base['time'], $base['duration'] );
	if ( null === $window ) {
		return null;
	}
	$buffers = mankai_cal_resolve_session_buffers( $type, $session_id );
	$client  = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$user    = $client ? get_userdata( $client ) : false;
	return array(
		'kind'           => 'session',
		'id'             => $session_id,
		'date'           => $base['date'],
		'time'           => substr( (string) $base['time'], 0, 5 ),
		'duration'       => (int) $base['duration'],
		'buffer_before'  => (int) $buffers['before'],
		'buffer_after'   => (int) $buffers['after'],
		'start'          => $window['start'],
		'end'            => $window['end'],
		'title'          => (string) $title,
		'client'         => $user ? trim( (string) $user->display_name ) : '',
		'client_user_id' => $client,
	);
}

/**
 * One lead's dated appointment as a booking on the clock, or null when it takes no time.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $title   Its title.
 * @return array<string,mixed>|null
 */
function mankai_cal_slot_lead_occupant( $lead_id, $title = '' ) {
	$lead_id = absint( $lead_id );
	if ( ! mankai_bf_lead_appointment_holds_slot( get_post_meta( $lead_id, 'mankai_lead_status', true ), get_post_meta( $lead_id, 'mankai_appointment_status', true ) ) ) {
		return null;
	}
	$date     = mankai_cal_normalize_stored_date_ymd( get_post_meta( $lead_id, 'mankai_appointment_date', true ) );
	$time     = sanitize_text_field( (string) get_post_meta( $lead_id, 'mankai_appointment_time', true ) );
	$duration = absint( get_post_meta( $lead_id, 'mankai_appointment_duration', true ) );
	$duration = $duration < 1 ? 60 : $duration;
	$window   = preg_match( '/^\d{1,2}:\d{2}$/', $time ) ? mankai_cal_slot_window( $date, $time, $duration ) : null;
	if ( null === $window ) {
		return null;
	}
	$with_buffers = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) && defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY' );
	return array(
		'kind'           => 'lead',
		'id'             => $lead_id,
		'date'           => $date,
		'time'           => sprintf( '%05s', $time ),
		'duration'       => $duration,
		'buffer_before'  => $with_buffers ? absint( get_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, true ) ) : 0,
		'buffer_after'   => $with_buffers ? absint( get_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, true ) ) : 0,
		'start'          => $window['start'],
		'end'            => $window['end'],
		'title'          => (string) $title,
		'client'         => sanitize_text_field( (string) get_post_meta( $lead_id, 'mankai_client_name', true ) ),
		'client_user_id' => absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) ),
	);
}

/**
 * The civil dates a session's time and buffers touch: the dates its save locks.
 *
 * @param array<string,mixed> $want date, time, duration, buffer_before, buffer_after.
 * @return string[] Y-m-d, earliest first; empty when the session is not on the clock.
 */
function mankai_cal_slot_lock_dates( array $want ) {
	$window = mankai_cal_slot_window( $want['date'] ?? '', $want['time'] ?? '', $want['duration'] ?? 0 );
	if ( null === $window ) {
		return array();
	}
	$first = (int) floor( ( $window['start'] - max( 0, (int) ( $want['buffer_before'] ?? 0 ) ) ) / 1440 );
	$last  = (int) floor( ( $window['end'] + max( 0, (int) ( $want['buffer_after'] ?? 0 ) ) - 1 ) / 1440 );
	$last  = min( $last, $first + 7 ); // A session is a day long at most; a week of locks is already more than any save needs.
	$dates = array();
	for ( $day = $first; $day <= $last; $day++ ) {
		$dates[] = mankai_cal_slot_minute_parts( $day * 1440 )['date'];
	}
	return $dates;
}

/**
 * Take the booking page's commit lock for each date, earliest first, so a staff save and a client
 * booking on the same day go one at a time. All or none: a date already being saved gives up the rest.
 *
 * The lock lives with the booking form, which loads on demand. Without it nothing is locked and
 * the caller must refuse the save.
 *
 * @param string[] $dates Y-m-d.
 * @return bool Whether every date is locked.
 */
function mankai_cal_slot_lock( array $dates ) {
	if ( ! function_exists( 'mankai_bf_acquire_cal_slot_lock' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
	if ( ! function_exists( 'mankai_bf_acquire_cal_slot_lock' ) || ! function_exists( 'mankai_bf_release_cal_slot_lock' ) ) {
		return false;
	}
	$dates = array_values( array_unique( array_map( 'strval', $dates ) ) );
	sort( $dates, SORT_STRING );
	static $shutdown = false;
	if ( ! $shutdown ) {
		$shutdown = true;
		// A save that dies mid-way must not keep the day closed until the lock times out.
		register_shutdown_function( 'mankai_cal_slot_unlock_all' );
	}
	$held = array();
	foreach ( $dates as $date ) {
		if ( ! mankai_bf_acquire_cal_slot_lock( $date, '' ) ) {
			mankai_cal_slot_unlock( $held );
			return false;
		}
		$held[]                                     = $date;
		$GLOBALS['mankai_cal_slot_locked'][ $date ] = true;
	}
	return true;
}

/**
 * Let go of the dates a save locked.
 *
 * @param string[] $dates Y-m-d.
 * @return void
 */
function mankai_cal_slot_unlock( array $dates ) {
	foreach ( $dates as $date ) {
		mankai_bf_release_cal_slot_lock( (string) $date, '' );
		unset( $GLOBALS['mankai_cal_slot_locked'][ (string) $date ] );
	}
}

/**
 * Let go of every date this request still holds (registered for shutdown by mankai_cal_slot_lock()).
 *
 * @return void
 */
function mankai_cal_slot_unlock_all() {
	$held = isset( $GLOBALS['mankai_cal_slot_locked'] ) && is_array( $GLOBALS['mankai_cal_slot_locked'] ) ? array_keys( $GLOBALS['mankai_cal_slot_locked'] ) : array();
	if ( $held ) {
		mankai_cal_slot_unlock( $held );
	}
}

/**
 * One side of an overlap on the staff calendar, as the event pane reads it: the other booking's name
 * and time, and for a session the link that opens it.
 *
 * @param array<string,mixed> $other The other calendar event (mankai_cal_get_session_events() / mankai_cal_get_lead_events()).
 * @return array<string,string> code, title, start_time, end_time, url, open.
 */
function mankai_cal_overlap_detail( array $other ) {
	$label = mankai_cal_event_conflict_label( $other );
	$url   = 'session' === ( $other['type'] ?? '' ) ? (string) mankai_cal_session_view_url( (int) ( $other['id'] ?? 0 ) ) : '';
	return array(
		'code'       => 'overlap',
		'title'      => $label,
		'start_time' => (string) ( $other['start_time'] ?? '' ),
		'end_time'   => (string) ( $other['end_time'] ?? '' ),
		'url'        => $url,
		/* translators: %s: the other session. */
		'open'       => '' !== $url ? sprintf( __( 'Open %s', 'mankai-crm' ), $label ) : '',
	);
}

/**
 * A booking's title as the screens print it (WordPress turns " - " into a dash and the like), as plain text.
 *
 * @param string $title Stored post title.
 * @return string
 */
function mankai_cal_slot_display_title( $title ) {
	$title = trim( (string) $title );
	if ( '' === $title || ! function_exists( 'wptexturize' ) ) {
		return $title;
	}
	return html_entity_decode( wptexturize( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * How a colliding booking is named to staff: its title, with the client when the title leaves them out.
 *
 * @param array<string,mixed> $row Occupant row.
 * @return string
 */
function mankai_cal_slot_row_label( array $row ) {
	$title  = mankai_cal_slot_display_title( (string) ( $row['title'] ?? '' ) );
	$client = trim( (string) ( $row['client'] ?? '' ) );
	if ( '' === $title ) {
		return '' !== $client ? $client : __( 'another booking', 'mankai-crm' );
	}
	if ( '' === $client || false !== stripos( $title, $client ) ) {
		return $title;
	}
	/* translators: 1: session title, 2: client name. */
	return sprintf( __( '%1$s with %2$s', 'mankai-crm' ), $title, $client );
}

/**
 * A colliding booking as the save's answer carries it: who it is, when, and where staff open it.
 *
 * @param array<string,mixed> $row Occupant row, or a time block's (mankai_cal_slot_blocks()).
 * @return array<string,mixed> id, kind, title, client, label, date, start, end, start_label, end_label, url.
 */
function mankai_cal_slot_row_public( array $row ) {
	if ( 'block' === ( $row['kind'] ?? '' ) ) {
		return mankai_cal_slot_block_public( $row );
	}
	$end  = mankai_cal_slot_minute_parts( (int) ( $row['end'] ?? 0 ) );
	$kind = 'lead' === ( $row['kind'] ?? '' ) ? 'lead' : 'session';
	$id   = (int) ( $row['id'] ?? 0 );
	return array(
		'id'          => $id,
		'kind'        => $kind,
		'title'       => mankai_cal_slot_display_title( (string) ( $row['title'] ?? '' ) ),
		'client'      => (string) ( $row['client'] ?? '' ),
		'label'       => mankai_cal_slot_row_label( $row ),
		'date'        => (string) ( $row['date'] ?? '' ),
		'start'       => (string) ( $row['time'] ?? '' ),
		'end'         => $end['time'],
		'end_date'    => $end['date'],
		'start_label' => mankai_cal_slot_clock_label( (string) ( $row['time'] ?? '' ) ),
		'end_label'   => mankai_cal_slot_clock_label( $end['time'] ),
		'url'         => 'lead' === $kind ? (string) mankai_cal_lead_appointment_edit_url( $id ) : (string) mankai_cal_session_view_url( $id ),
	);
}
