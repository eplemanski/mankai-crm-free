<?php
/**
 * Time the owner blocked off is a conflict for staff, in both directions.
 *
 * - A session cannot be created in, moved into or lengthened into a time
 *   block: the overlap guard (sessions/schedule-guard.php) checks blocks along
 *   with sessions and names the block in its refusal. The session's buffers
 *   stay out of the block too, as on the booking page
 *   (mankai_bf_slot_overlaps_busy()); the block itself has none.
 * - A block cannot be put over a session that has not ended yet
 *   (mankai_cal_add_blocked_time_guarded()): the refusal names the session.
 *
 * A block is read the way the booking page and the calendar read it
 * (mankai_cal_blocked_row_minutes_on_date()): all day, its hours on one day, one
 * continuous stretch across several days, or every week on its weekday.
 *
 * A session already sitting in a block is flagged, not moved
 * (sessions/overlap-notice.php, the calendar's "blocked" conflict).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The time blocks between two dates as stretches of clock time, one row for each day a block takes
 * time on. Read from the database every time, so a check under the save's lock sees the calendar as it is.
 *
 * @param string $from_ymd First date, Y-m-d.
 * @param string $to_ymd   Last date, Y-m-d.
 * @return array<int,array<string,mixed>> kind "block", id, title, date, time, start, end (civil minutes), all_day, when.
 */
function mankai_cal_slot_blocks( $from_ymd, $to_ymd ) {
	/**
	 * Hands back blocks already read (a month of days asked one at a time).
	 *
	 * @param array|null $rows Null reads them.
	 * @param string     $from First date.
	 * @param string     $to   Last date.
	 */
	$pre = apply_filters( 'mankai_cal_pre_slot_blocks', null, $from_ymd, $to_ymd );
	if ( is_array( $pre ) ) {
		return $pre;
	}
	$rows = array();
	foreach ( mankai_cal_get_blocked_times( (string) $from_ymd, (string) $to_ymd ) as $block ) {
		if ( is_array( $block ) ) {
			$rows = array_merge( $rows, mankai_cal_slot_block_rows( $block, $from_ymd, $to_ymd ) );
		}
	}
	return $rows;
}

/**
 * One time block as its stretch of clock time on each day it covers between two dates.
 *
 * @param array<string,mixed> $block Blocked-time row (stored, or about to be).
 * @param string              $from  First date, Y-m-d.
 * @param string              $to    Last date, Y-m-d.
 * @return array<int,array<string,mixed>> See mankai_cal_slot_blocks().
 */
function mankai_cal_slot_block_rows( array $block, $from, $to ) {
	$title = trim( (string) ( $block['title'] ?? '' ) );
	$title = '' !== $title ? $title : __( 'Blocked time', 'mankai-crm' );
	$when  = mankai_cal_slot_block_when( $block );
	$rows  = array();
	foreach ( mankai_cal_expand_blocked_row_dates( $block, $from, $to ) as $ymd ) {
		$mins = mankai_cal_blocked_row_minutes_on_date( $block, $ymd );
		$day  = mankai_cal_slot_day_number( $ymd );
		if ( null === $mins || null === $day ) {
			continue;
		}
		$rows[] = array(
			'kind'    => 'block',
			'id'      => (int) ( $block['id'] ?? 0 ),
			'title'   => $title,
			'date'    => $ymd,
			'time'    => sprintf( '%02d:%02d', intdiv( (int) $mins[0], 60 ), (int) $mins[0] % 60 ),
			'start'   => $day * 1440 + (int) $mins[0],
			'end'     => $day * 1440 + (int) $mins[1],
			'all_day' => 0 === (int) $mins[0] && (int) $mins[1] >= 1440,
			'when'    => $when,
		);
	}
	return $rows;
}

/**
 * A day as a refusal names it: "November 12".
 *
 * @param string $ymd Y-m-d.
 * @return string
 */
function mankai_cal_slot_day_label( $ymd ) {
	$day = mankai_cal_slot_day_number( $ymd );
	return null === $day ? '' : (string) mankai_portal_client_date( 'month_day', $day * 86400 + 43200, new DateTimeZone( 'UTC' ) );
}

/**
 * When a time block is, in words: "all day", "2:00 PM to 4:00 PM", "November 20 to November 24",
 * "every Tuesday, 12:00 PM to 1:00 PM".
 *
 * @param array<string,mixed> $block Blocked-time row.
 * @return string
 */
function mankai_cal_slot_block_when( array $block ) {
	$all_day = ! empty( $block['all_day'] );
	$first   = trim( (string) ( $block['start_date'] ?? '' ) );
	$last    = trim( (string) ( $block['end_date'] ?? '' ) );
	$from    = mankai_cal_slot_clock_label( (string) ( $block['start_time'] ?? '' ) );
	$to      = mankai_cal_slot_clock_label( (string) ( $block['end_time'] ?? '' ) );
	/* translators: 1: start time, 2: end time. */
	$hours = sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), $from, $to );
	if ( mankai_cal_blocked_row_is_recurring( $block ) ) {
		$day     = mankai_cal_slot_day_number( $first );
		$weekday = null === $day ? '' : mankai_portal_client_date( 'weekday_name', $day * 86400 + 43200, new DateTimeZone( 'UTC' ) );
		return $all_day
			/* translators: %s: a weekday, e.g. "Tuesday". */
			? sprintf( __( 'every %s, all day', 'mankai-crm' ), $weekday )
			/* translators: 1: a weekday, e.g. "Tuesday", 2: its hours, e.g. "12:00 PM to 1:00 PM". */
			: sprintf( __( 'every %1$s, %2$s', 'mankai-crm' ), $weekday, $hours );
	}
	if ( mankai_cal_is_civil_ymd( $last ) && $last > $first ) {
		return $all_day
			/* translators: 1: first day, e.g. "November 20", 2: last day. */
			? sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), mankai_cal_slot_day_label( $first ), mankai_cal_slot_day_label( $last ) )
			/* translators: 1: first day, 2: the time it starts, 3: last day, 4: the time it ends. */
			: sprintf( __( '%1$s at %2$s to %3$s at %4$s', 'mankai-crm' ), mankai_cal_slot_day_label( $first ), $from, mankai_cal_slot_day_label( $last ), $to );
	}
	return $all_day ? __( 'all day', 'mankai-crm' ) : $hours;
}

/**
 * A time block in the way, as a refused save carries it: which block, when, and the calendar on that day.
 *
 * @param array<string,mixed> $row A row from mankai_cal_slot_blocks().
 * @return array<string,mixed> id, kind, title, client, label, when, all_day, date, day_label, start, end, start_label, end_label, url.
 */
function mankai_cal_slot_block_public( array $row ) {
	$end  = mankai_cal_slot_minute_parts( (int) ( $row['end'] ?? 0 ) );
	$date = (string) ( $row['date'] ?? '' );
	return array(
		'id'          => (int) ( $row['id'] ?? 0 ),
		'kind'        => 'block',
		'title'       => (string) ( $row['title'] ?? '' ),
		'client'      => '',
		'label'       => (string) ( $row['title'] ?? '' ),
		'when'        => (string) ( $row['when'] ?? '' ),
		'all_day'     => ! empty( $row['all_day'] ),
		'date'        => $date,
		'day_label'   => mankai_cal_slot_day_label( $date ),
		'start'       => (string) ( $row['time'] ?? '' ),
		'end'         => $end['time'],
		'end_date'    => $end['date'],
		'start_label' => mankai_cal_slot_clock_label( (string) ( $row['time'] ?? '' ) ),
		'end_label'   => mankai_cal_slot_clock_label( $end['time'] ),
		'url'         => mankai_cal_day_url( $date ),
	);
}

/**
 * The calendar on one day: where staff remove or shorten a time block.
 *
 * @param string $ymd Y-m-d.
 * @return string '' when the day is not one.
 */
function mankai_cal_day_url( $ymd ) {
	$ymd = (string) $ymd;
	if ( null === mankai_cal_slot_day_number( $ymd ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	return (string) mankai_admin_portal_url(
		'calendar',
		array(
			'cp_cal_month' => substr( $ymd, 0, 7 ),
			'cp_cal_day'   => $ymd,
		)
	);
}

/**
 * What a session at a date, time and length would collide with on a staff save: the bookings on the
 * calendar (mankai_cal_slot_occupants()) and the time blocks.
 *
 * @param array<string,mixed> $want  See mankai_cal_slot_collisions_among().
 * @param bool                $fresh Read the bookings past this request's caches (the check under the lock).
 * @param string              $rule  save|own.
 * @return array<int,array<string,mixed>> Colliding rows, earliest first; a block's row has kind "block".
 */
function mankai_cal_slot_staff_collisions( array $want, $fresh = false, $rule = 'save' ) {
	$window = mankai_cal_slot_window( $want['date'] ?? '', $want['time'] ?? '', $want['duration'] ?? 0 );
	if ( null === $window ) {
		return array();
	}
	$from = mankai_cal_slot_minute_parts( $window['start'] - 1440 )['date'];
	$to   = mankai_cal_slot_minute_parts( $window['end'] + 1440 )['date'];
	return mankai_cal_slot_collisions_among( $want, array_merge( mankai_cal_slot_occupants( $from, $to, $fresh ), mankai_cal_slot_blocks( $from, $to ) ), $rule );
}

/**
 * The minute it is now, on the line mankai_cal_slot_window() counts on (site time).
 *
 * @return int
 */
function mankai_cal_slot_now_minute() {
	$now = (string) current_time( 'Y-m-d H:i' );
	$day = mankai_cal_slot_day_number( substr( $now, 0, 10 ) );
	$min = preg_match( '/ (\d{1,2}):(\d{2})/', $now, $m ) ? (int) $m[1] * 60 + (int) $m[2] : 0;
	return ( null === $day ? 0 : $day * 1440 ) + $min;
}

/**
 * A time block as mankai_cal_add_blocked_time() would store it.
 *
 * @param array<string,mixed> $data The block form's fields.
 * @return array<string,mixed> Blocked-time row without an id.
 */
function mankai_cal_block_as_stored( array $data ) {
	$rec = mankai_cal_normalize_blocked_recurrence( $data );
	return array(
		'id'             => 0,
		'title'          => sanitize_text_field( (string) ( $data['title'] ?? '' ) ),
		'start_date'     => sanitize_text_field( (string) ( $data['start_date'] ?? '' ) ),
		'end_date'       => (string) $rec['end_date'],
		'start_time'     => sanitize_text_field( (string) ( $data['start_time'] ?? '00:00' ) ),
		'end_time'       => sanitize_text_field( (string) ( $data['end_time'] ?? '23:59' ) ),
		'all_day'        => absint( $data['all_day'] ?? 1 ),
		'is_recurring'   => (int) $rec['is_recurring'],
		'repeat_weekday' => (string) $rec['repeat_weekday'],
		'repeat_until'   => (string) ( $rec['repeat_until'] ?? '' ),
	);
}

/**
 * The bookings a time block would cover: sessions and dated appointments that have not ended yet,
 * each with its own buffers. A weekly block is checked on every week it lands on.
 *
 * @param array<string,mixed> $block mankai_cal_block_as_stored().
 * @return array<int,array<string,mixed>> Occupant rows (mankai_cal_slot_occupants()), earliest first.
 */
function mankai_cal_block_covers( array $block ) {
	$first = (string) ( $block['start_date'] ?? '' );
	$day   = mankai_cal_slot_day_number( $first );
	if ( null === $day ) {
		return array();
	}
	$until = mankai_cal_blocked_row_is_recurring( $block ) ? mankai_cal_blocked_row_repeat_until( $block ) : (string) ( $block['end_date'] ?? '' );
	$until = mankai_cal_blocked_row_is_recurring( $block ) || ( mankai_cal_is_civil_ymd( $until ) && $until >= $first ) ? $until : $first;
	$now   = mankai_cal_slot_now_minute();
	$last  = $first;
	$open  = array();
	// A booking that started the evening before can reach in; an open-ended weekly block is checked against every booking after it.
	foreach ( mankai_cal_slot_occupants( mankai_cal_slot_minute_parts( $day * 1440 - 1440 )['date'], '' === $until ? '9999-12-31' : mankai_cal_slot_minute_parts( (int) mankai_cal_slot_day_number( $until ) * 1440 + 1440 )['date'], true ) as $row ) {
		if ( (int) $row['end'] > $now ) {
			$open[] = $row;
			$last   = max( $last, mankai_cal_slot_minute_parts( (int) $row['end'] + (int) $row['buffer_after'] )['date'] );
		}
	}
	$pieces = array();
	foreach ( $open ? mankai_cal_slot_block_rows( $block, $first, '' === $until ? $last : min( $until, $last ) ) : array() as $piece ) {
		$pieces[ $piece['date'] ][] = $piece;
	}
	$hits = array();
	foreach ( $open as $row ) {
		$start    = (int) $row['start'] - (int) $row['buffer_before'];
		$end      = (int) $row['end'] + (int) $row['buffer_after'];
		$last_day = (int) floor( ( $end - 1 ) / 1440 );
		for ( $d = (int) floor( $start / 1440 ); $d <= $last_day; $d++ ) {
			foreach ( $pieces[ mankai_cal_slot_minute_parts( $d * 1440 )['date'] ] ?? array() as $piece ) {
				if ( $start < (int) $piece['end'] && $end > (int) $piece['start'] ) {
					$hits[] = $row;
					continue 3;
				}
			}
		}
	}
	usort(
		$hits,
		static function ( $a, $b ) {
			return array( (int) $a['start'], (int) $a['id'] ) <=> array( (int) $b['start'], (int) $b['id'] );
		}
	);
	return $hits;
}

/**
 * Why a time block cannot be saved: a "slot_conflict" naming the first session it would cover, or
 * null when it covers none.
 *
 * @param array<string,mixed> $block mankai_cal_block_as_stored().
 * @return WP_Error|null
 */
function mankai_cal_block_conflict( array $block ) {
	$hits = mankai_cal_block_covers( $block );
	if ( ! $hits ) {
		return null;
	}
	$other = mankai_cal_slot_row_public( $hits[0] );
	$data  = array(
		'code'      => 'slot_conflict',
		'reason'    => 'block',
		'conflict'  => $other,
		'conflicts' => array_map( 'mankai_cal_slot_row_public', $hits ),
		'dialog'    => array(
			'title'  => __( 'This would cover a session', 'mankai-crm' ),
			/* translators: %s: the session. */
			'open'   => sprintf( __( 'Open %s', 'mankai-crm' ), $other['label'] ),
			'cancel' => __( 'Close', 'mankai-crm' ),
		),
	);
	/* translators: 1: the session, 2: its day, e.g. "November 12", 3: its start time, 4: its end time. */
	$message = sprintf( __( '%1$s is booked in that time: %2$s, %3$s to %4$s. Move that session first, or block a time that leaves it out.', 'mankai-crm' ), $other['label'], mankai_cal_slot_day_label( (string) $other['date'] ), $other['start_label'], $other['end_label'] );
	return new WP_Error( 'slot_conflict', $message, $data );
}

/**
 * Save a new time block, unless it would cover a session. Checked and written under the booking
 * page's lock for the days it covers (the first 60 of them), so a session being saved on one of those
 * days at the same moment and this block go one after the other.
 *
 * @param array<string,mixed> $data  The block form's fields (mankai_cal_add_blocked_time()).
 * @param callable|null       $write Writes the block under the same lock and check, given $data and returning its id (default: mankai_cal_add_blocked_time(); Undo of a removed block writes the old row back).
 * @return int|WP_Error The new block's id (0 when the write failed), or "slot_conflict" / "slot_busy" with nothing written.
 */
function mankai_cal_add_blocked_time_guarded( array $data, ?callable $write = null ) {
	$block = mankai_cal_block_as_stored( $data );
	$day   = mankai_cal_slot_day_number( $block['start_date'] );
	$dates = null === $day ? array() : array_slice( mankai_cal_expand_blocked_row_dates( $block, $block['start_date'], mankai_cal_slot_minute_parts( ( $day + 366 ) * 1440 )['date'] ), 0, 60 );
	if ( ! mankai_cal_slot_lock( $dates ) ) {
		return new WP_Error( 'slot_busy', __( 'That day is being saved by someone else right now. Try again in a moment.', 'mankai-crm' ), array( 'code' => 'slot_busy' ) );
	}
	try {
		$conflict = mankai_cal_block_conflict( $block );
		return null !== $conflict ? $conflict : (int) call_user_func( $write ?? 'mankai_cal_add_blocked_time', $data );
	} finally {
		mankai_cal_slot_unlock( $dates );
	}
}
