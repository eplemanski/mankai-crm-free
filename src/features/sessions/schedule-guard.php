<?php
/**
 * Two sessions never overlap: the check every staff save runs before it puts a
 * session on the calendar, moves it, makes it longer, widens its buffers (a
 * type change) or books it again after a cancellation.
 *
 * A save says what it wants to change (mankai_portal_session_slot_guard()). The
 * guard works out the slot the session would hold afterwards, and when that
 * slot takes time the session does not hold now it takes the session's lock
 * and the booking page's lock for every date involved, reads the calendar
 * afresh, and runs the save only if nothing collides
 * (calendar/slot-conflicts.php has the rule). A collision comes back as a
 * WP_Error "slot_conflict" naming the other session, or the time block the
 * owner put there (calendar/slot-blocks.php); there is no way to save anyway.
 * Closed hours are not a collision: staff may schedule outside them.
 *
 * A save that leaves the slot as it is, or makes it smaller, is never held
 * up: sessions that already overlap stay editable, and are flagged instead
 * (overlap-notice.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// What each save path hands the guard, what the screens ask and are told, and the flag on sessions that already overlap.
require_once __DIR__ . '/schedule-guard-saves.php';
require_once __DIR__ . '/schedule-guard-addons.php';
require_once __DIR__ . '/schedule-guard-screens.php';
require_once __DIR__ . '/overlap-notice.php';

/**
 * The slot a session holds now.
 *
 * @param int $session_id Session post ID.
 * @return array{session_id:int,date:string,time:string,duration:int,type_key:string,status:string,client_user_id:int}
 */
function mankai_portal_session_slot_now( $session_id ) {
	$session_id = absint( $session_id );
	$date_raw   = get_post_meta( $session_id, 'mankai_session_date', true );
	return array(
		'session_id'     => $session_id,
		'date'           => (string) mankai_cal_normalize_stored_date_ymd( $date_raw ),
		'time'           => (string) mankai_portal_normalize_stored_civil_hi( $date_raw, get_post_meta( $session_id, 'mankai_session_time', true ) ),
		'duration'       => absint( get_post_meta( $session_id, 'mankai_session_duration', true ) ),
		'type_key'       => sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) ),
		'status'         => (string) get_post_meta( $session_id, 'mankai_session_status', true ),
		'client_user_id' => absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ),
	);
}

/**
 * The slot a session would hold after a save: what it holds now with the save's changes laid over it.
 *
 * @param int                 $session_id Session post ID, 0 for a session being created.
 * @param array<string,mixed> $changes    Any of date, time, duration, type_key, status, lead_id, client_user_id.
 * @return array<string,mixed>
 */
function mankai_portal_session_slot_next( $session_id, array $changes ) {
	$session_id = absint( $session_id );
	$next       = $session_id > 0 ? mankai_portal_session_slot_now( $session_id ) : array(
		'session_id'     => 0,
		'date'           => '',
		'time'           => '',
		'duration'       => 0,
		'type_key'       => '',
		'status'         => 'booked',
		'client_user_id' => 0,
	);
	foreach ( array( 'date', 'time', 'type_key', 'status' ) as $key ) {
		if ( array_key_exists( $key, $changes ) ) {
			$next[ $key ] = trim( (string) $changes[ $key ] );
		}
	}
	foreach ( array( 'duration', 'lead_id', 'client_user_id' ) as $key ) {
		if ( array_key_exists( $key, $changes ) ) {
			$next[ $key ] = absint( $changes[ $key ] );
		}
	}
	$next['date'] = (string) mankai_cal_normalize_stored_date_ymd( $next['date'] );
	$next['time'] = (string) mankai_portal_normalize_stored_civil_hi( '', $next['time'] );
	return $next;
}

/**
 * A slot as the collision check reads it, or null when the session is not on the clock (no date, no
 * start time, or a status that holds no time).
 *
 * A session with no length set takes an hour, as the booking page counts it.
 *
 * @param array<string,mixed> $slot mankai_portal_session_slot_now() / mankai_portal_session_slot_next().
 * @return array<string,mixed>|null
 */
function mankai_portal_session_slot_want( array $slot ) {
	if ( ! mankai_bf_session_holds_slot( $slot['status'] ?? '' ) ) {
		return null;
	}
	$duration = absint( $slot['duration'] ?? 0 );
	$duration = $duration < 1 ? 60 : $duration;
	if ( null === mankai_cal_slot_window( $slot['date'] ?? '', $slot['time'] ?? '', $duration ) ) {
		return null;
	}
	$session_id = absint( $slot['session_id'] ?? 0 );
	$buffers    = mankai_cal_resolve_session_buffers( (string) ( $slot['type_key'] ?? '' ), $session_id );
	return array(
		'date'               => (string) $slot['date'],
		'time'               => (string) $slot['time'],
		'duration'           => $duration,
		'buffer_before'      => (int) $buffers['before'],
		'buffer_after'       => (int) $buffers['after'],
		'exclude_session_id' => $session_id,
		'exclude_lead_id'    => absint( $slot['lead_id'] ?? 0 ),
		'client_user_id'     => absint( $slot['client_user_id'] ?? 0 ),
	);
}

/**
 * Whether a save makes the session take time it does not hold now: on the calendar for the first
 * time (or again), moved, longer, or with wider buffers.
 *
 * @param array<string,mixed> $now  The slot it holds.
 * @param array<string,mixed> $next The slot it would hold.
 * @return bool
 */
function mankai_portal_session_slot_takes_more( array $now, array $next ) {
	$want = mankai_portal_session_slot_want( $next );
	if ( null === $want ) {
		return false;
	}
	$held = mankai_portal_session_slot_want( $now );
	if ( null === $held ) {
		return true;
	}
	$a = mankai_cal_slot_window( $held['date'], $held['time'], $held['duration'] );
	$b = mankai_cal_slot_window( $want['date'], $want['time'], $want['duration'] );
	return ( $b['start'] - $want['buffer_before'] ) < ( $a['start'] - $held['buffer_before'] )
		|| ( $b['end'] + $want['buffer_after'] ) > ( $a['end'] + $held['buffer_after'] );
}

/**
 * What a session would collide with in a slot: a "slot_conflict" error naming the other booking,
 * or null when the slot is free.
 *
 * @param array<string,mixed> $next    The slot it would hold.
 * @param array<string,mixed> $context reason (new|move|longer|addons|type|status|restore), addons (their names), now (the slot held), ignore ("kind:id" of bookings that do not count).
 * @param bool                $fresh   Read the calendar past this request's caches (under the lock).
 * @return WP_Error|null
 */
function mankai_portal_session_slot_conflict( array $next, array $context = array(), $fresh = false ) {
	$want = mankai_portal_session_slot_want( $next );
	if ( null === $want ) {
		return null;
	}
	// Other sessions, dated appointments, and the time the owner blocked off (calendar/slot-blocks.php).
	$hits = mankai_cal_slot_staff_collisions( $want, $fresh );
	// Bookings the session already overlapped before it was deleted do not count against bringing it back (reason "restore").
	$ignore = array_map( 'strval', (array) ( $context['ignore'] ?? array() ) );
	if ( $ignore ) {
		$hits = array_values(
			array_filter(
				$hits,
				static function ( $hit ) use ( $ignore ) {
					return ! in_array( ( $hit['kind'] ?? 'session' ) . ':' . (int) ( $hit['id'] ?? 0 ), $ignore, true );
				}
			)
		);
	}
	if ( ! $hits ) {
		return null;
	}
	$hit    = mankai_portal_session_slot_named_hit( $hits, $want, $context );
	$window = mankai_cal_slot_window( $want['date'], $want['time'], $want['duration'] );
	$end    = mankai_cal_slot_minute_parts( $window['end'] )['time'];
	$data   = array(
		'code'       => 'slot_conflict',
		'reason'     => sanitize_key( (string) ( $context['reason'] ?? 'move' ) ),
		'session_id' => absint( $next['session_id'] ?? 0 ),
		'conflict'   => mankai_cal_slot_row_public( $hit ),
		'conflicts'  => array_map( 'mankai_cal_slot_row_public', $hits ),
		'wanted'     => array(
			'date'        => $want['date'],
			'time'        => $want['time'],
			'duration'    => $want['duration'],
			'start_label' => mankai_cal_slot_clock_label( $want['time'] ),
			'end_label'   => mankai_cal_slot_clock_label( $end ),
		),
		'dialog'     => mankai_portal_session_slot_conflict_dialog( (string) ( $context['reason'] ?? 'move' ), mankai_cal_slot_row_label( $hit ), $hit ),
	);
	$message = mankai_portal_session_slot_conflict_message( $hit, $want, $context );
	if ( 'restore' === ( $context['reason'] ?? '' ) ) {
		/* translators: %s: why the time is not free, e.g. "That time is taken: Smith is booked from 2:00 PM to 3:00 PM." */
		$message = sprintf( __( 'Can’t undo. %s', 'mankai-crm' ), $message );
	}
	return new WP_Error( 'slot_conflict', $message, $data );
}

/**
 * The words of the dialog a screen shows for a collision: its title and the three ways out. For a
 * time block the way out beside another time is the calendar on that day, where the block is
 * removed or shortened.
 *
 * @param string              $reason new|move|longer|addons|type|status.
 * @param string              $other  How the other session is named.
 * @param array<string,mixed> $hit    The colliding row (a time block has kind "block").
 * @return array{title:string,pick:string,open:string,cancel:string}
 */
function mankai_portal_session_slot_conflict_dialog( $reason, $other, array $hit = array() ) {
	$words = array(
		'title'  => 'type' === $reason ? __( 'Too close to another session', 'mankai-crm' ) : __( 'This would overlap another session', 'mankai-crm' ),
		'pick'   => 'new' === $reason ? __( 'Pick another time', 'mankai-crm' ) : __( 'Pick another time for this session', 'mankai-crm' ),
		/* translators: %s: the other session. */
		'open'   => sprintf( __( 'Open %s to move that one instead', 'mankai-crm' ), $other ),
		'cancel' => __( 'Cancel', 'mankai-crm' ),
	);
	if ( 'block' === ( $hit['kind'] ?? '' ) ) {
		$words['title'] = __( 'This time is blocked off', 'mankai-crm' );
		/* translators: %s: a day, e.g. "November 12". */
		$words['open'] = sprintf( __( 'Open the calendar on %s to remove or shorten the block', 'mankai-crm' ), mankai_cal_slot_day_label( (string) ( $hit['date'] ?? '' ) ) );
	}
	return $words;
}

/**
 * The plain sentence staff read when a save would put a session into time the owner blocked off.
 *
 * @param array<string,mixed> $hit     The time block's row (mankai_cal_slot_blocks()).
 * @param array<string,mixed> $want    The slot checked.
 * @param array<string,mixed> $context See mankai_portal_session_slot_conflict().
 * @return string
 */
function mankai_portal_session_slot_block_message( array $hit, array $want, array $context ) {
	$window = mankai_cal_slot_window( $want['date'], $want['time'], $want['duration'] );
	$end    = mankai_cal_slot_clock_label( mankai_cal_slot_minute_parts( $window['end'] )['time'] );
	$reason = (string) ( $context['reason'] ?? 'move' );
	$after  = (int) $hit['start'] > $window['start'];
	$addons = array_filter( array_map( 'strval', (array) ( $context['addons'] ?? array() ) ) );
	$block  = (string) ( $hit['title'] ?? '' );
	$when   = (string) ( $hit['when'] ?? '' );
	if ( 'addons' === $reason && $after && $addons ) {
		/* translators: 1: add-on name(s), 2: the time the session would end, 3: the time block's name, 4: when it is, e.g. "11:00 AM to 12:00 PM". */
		return sprintf( __( 'Adding %1$s would run this session to %2$s, but that time is blocked off: %3$s, %4$s.', 'mankai-crm' ), implode( ', ', $addons ), $end, $block, $when );
	}
	if ( in_array( $reason, array( 'addons', 'longer' ), true ) && $after ) {
		/* translators: 1: the session's new length, e.g. "1 hour 30 minutes", 2: the time it would end, 3: the time block's name, 4: when it is. */
		return sprintf( __( 'At %1$s this session would run to %2$s, but that time is blocked off: %3$s, %4$s.', 'mankai-crm' ), mankai_portal_duration_words( $want['duration'] ), $end, $block, $when );
	}
	if ( 'status' === $reason ) {
		/* translators: 1: the time block's name, 2: when it is. */
		return sprintf( __( 'This session\'s time has been blocked off since: %1$s, %2$s. Give this session another time first.', 'mankai-crm' ), $block, $when );
	}
	/* translators: 1: the time block's name, 2: when it is, e.g. "2:00 PM to 4:00 PM" or "all day". */
	return sprintf( __( 'That time is blocked off: %1$s, %2$s.', 'mankai-crm' ), $block, $when );
}

/**
 * Which collision the message names. A session made longer names the booking it would run into,
 * not one that already sat on top of it; everything else names the earliest.
 *
 * @param array<int,array<string,mixed>> $hits    Colliding rows, earliest first.
 * @param array<string,mixed>            $want    The slot checked.
 * @param array<string,mixed>            $context See mankai_portal_session_slot_conflict().
 * @return array<string,mixed>
 */
function mankai_portal_session_slot_named_hit( array $hits, array $want, array $context ) {
	if ( in_array( (string) ( $context['reason'] ?? '' ), array( 'addons', 'longer' ), true ) ) {
		$window = mankai_cal_slot_window( $want['date'], $want['time'], $want['duration'] );
		foreach ( $hits as $hit ) {
			if ( (int) $hit['start'] > $window['start'] ) {
				return $hit;
			}
		}
	}
	return $hits[0];
}

/**
 * The plain sentence staff read when a save would collide.
 *
 * @param array<string,mixed> $hit     The colliding row the message names.
 * @param array<string,mixed> $want    The slot checked.
 * @param array<string,mixed> $context See mankai_portal_session_slot_conflict().
 * @return string
 */
function mankai_portal_session_slot_conflict_message( array $hit, array $want, array $context ) {
	if ( 'block' === ( $hit['kind'] ?? '' ) ) {
		return mankai_portal_session_slot_block_message( $hit, $want, $context );
	}
	$other  = mankai_cal_slot_row_public( $hit );
	$window = mankai_cal_slot_window( $want['date'], $want['time'], $want['duration'] );
	$end    = mankai_cal_slot_clock_label( mankai_cal_slot_minute_parts( $window['end'] )['time'] );
	$reason = (string) ( $context['reason'] ?? 'move' );
	$after  = (int) $hit['start'] > $window['start'];
	$addons = array_filter( array_map( 'strval', (array) ( $context['addons'] ?? array() ) ) );
	if ( 'addons' === $reason && $after && $addons ) {
		/* translators: 1: add-on name(s), 2: the time the session would end, 3: the other session, 4: the time it starts. */
		return sprintf( __( 'Adding %1$s would run this session to %2$s, but %3$s starts at %4$s.', 'mankai-crm' ), implode( ', ', $addons ), $end, $other['label'], $other['start_label'] );
	}
	if ( in_array( $reason, array( 'addons', 'longer' ), true ) && $after ) {
		/* translators: 1: the session's new length, e.g. "1 hour 30 minutes", 2: the time it would end, 3: the other session, 4: the time it starts. */
		return sprintf( __( 'At %1$s this session would run to %2$s, but %3$s starts at %4$s.', 'mankai-crm' ), mankai_portal_duration_words( $want['duration'] ), $end, $other['label'], $other['start_label'] );
	}
	if ( 'status' === $reason ) {
		/* translators: 1: the other session, 2: its start time, 3: its end time. */
		return sprintf( __( 'This session\'s time has been taken since: %1$s is booked from %2$s to %3$s. Give this session another time first.', 'mankai-crm' ), $other['label'], $other['start_label'], $other['end_label'] );
	}
	// The clock times are apart: only the buffer time kept around sessions overlaps.
	if ( $window['start'] >= (int) $hit['end'] || $window['end'] <= (int) $hit['start'] ) {
		/* translators: 1: the other session, 2: its start time, 3: its end time. */
		return sprintf( __( 'That is too close to %1$s (%2$s to %3$s): the buffer time around sessions would overlap.', 'mankai-crm' ), $other['label'], $other['start_label'], $other['end_label'] );
	}
	/* translators: 1: the other session, 2: its start time, 3: its end time. */
	return sprintf( __( 'That time is taken: %1$s is booked from %2$s to %3$s.', 'mankai-crm' ), $other['label'], $other['start_label'], $other['end_label'] );
}

/**
 * Run a save only when the slot it leaves the session in collides with nothing.
 *
 * Under the session's lock (the one a client's own online change takes) and the booking page's lock
 * for every date the slot touches, so two saves racing for one time go one after the other and the
 * second is checked against what the first wrote. A save that takes no new time runs straight away.
 *
 * @param int                 $session_id Session post ID, 0 for a session being created.
 * @param array<string,mixed> $changes    What the save sets: any of date, time, duration, type_key, status; for a new
 *                                        session also lead_id (the lead it is made from) and client_user_id.
 * @param callable            $write      The save. Runs under the locks; must return, not exit.
 * @param array<string,mixed> $context    reason and addons, for the message (mankai_portal_session_slot_conflict()); reason "restore" also makes the check run for a session that holds its slot already.
 * @return mixed|WP_Error What $write returned, or "slot_conflict" / "slot_busy" with nothing written.
 */
function mankai_portal_session_slot_guard( $session_id, array $changes, callable $write, array $context = array() ) {
	$session_id = absint( $session_id );
	$next       = mankai_portal_session_slot_next( $session_id, $changes );
	$want       = mankai_portal_session_slot_want( $next );
	// A session coming back from the trash (reason "restore") takes its whole slot again, though its stored slot has not changed.
	$force = 'restore' === ( $context['reason'] ?? '' );
	if ( null === $want || ( $session_id > 0 && ! $force && ! mankai_portal_session_slot_takes_more( mankai_portal_session_slot_now( $session_id ), $next ) ) ) {
		return call_user_func( $write );
	}
	$busy  = new WP_Error( 'slot_busy', __( 'That day is being saved by someone else right now. Try again in a moment.', 'mankai-crm' ), array( 'code' => 'slot_busy' ) );
	$own   = $session_id > 0 ? mankai_portal_session_slot_session_lock( $session_id ) : array();
	$dates = mankai_cal_slot_lock_dates( $want );
	if ( null === $own ) {
		return $busy;
	}
	if ( ! mankai_cal_slot_lock( $dates ) ) {
		mankai_portal_session_slot_session_unlock( $own );
		return $busy;
	}
	try {
		if ( $session_id > 0 ) {
			// Another save of this session may have landed while this one waited: work from what is stored now.
			wp_cache_delete( $session_id, 'post_meta' );
			$next = mankai_portal_session_slot_next( $session_id, $changes );
			$want = mankai_portal_session_slot_want( $next );
			if ( null === $want || ( ! $force && ! mankai_portal_session_slot_takes_more( mankai_portal_session_slot_now( $session_id ), $next ) ) ) {
				return call_user_func( $write );
			}
			if ( array_diff( mankai_cal_slot_lock_dates( $want ), $dates ) ) {
				return $busy;
			}
		}
		$conflict = mankai_portal_session_slot_conflict( $next, $context, true );
		return null !== $conflict ? $conflict : call_user_func( $write );
	} finally {
		mankai_cal_slot_unlock( $dates );
		mankai_portal_session_slot_session_unlock( $own );
	}
}

/**
 * Take the lock one session's changes run under: the row a client's own online move or cancellation
 * takes (an add-on's self-service), so a staff save and a client change of the same session wait for each other.
 *
 * @param int $session_id Session post ID.
 * @return array{name:string,row:array<string,mixed>}|null Null while another change still holds it.
 */
function mankai_portal_session_slot_session_lock( $session_id ) {
	$name = 'mankai_svp_lock_' . absint( $session_id );
	$row  = array(
		'owner'   => mankai_pi_token(),
		'expires' => time() + 2 * MINUTE_IN_SECONDS,
	);
	for ( $try = 0; $try < 16; $try++ ) {
		if ( mankai_pi_option_add_exclusive( $name, $row ) ) {
			return array(
				'name' => $name,
				'row'  => $row,
			);
		}
		$held = mankai_pi_option_get_uncached( $name );
		if ( is_array( $held ) && (int) ( $held['expires'] ?? 0 ) < time() ) {
			// Left by a request that died: clear it and try again at once.
			mankai_pi_option_delete_if_unchanged( $name, $held );
			continue;
		}
		usleep( 250000 );
	}
	return null;
}

/**
 * Let go of a session's lock. Only the row this request wrote is deleted.
 *
 * @param array<string,mixed>|null $lock mankai_portal_session_slot_session_lock(), or an empty array for a new session.
 * @return void
 */
function mankai_portal_session_slot_session_unlock( $lock ) {
	if ( is_array( $lock ) && ! empty( $lock['name'] ) ) {
		mankai_pi_option_delete_if_unchanged( $lock['name'], $lock['row'] );
	}
}

/**
 * A refused save as the JSON a screen gets: the message, the code, and for a collision the other
 * session (id, title, client, start, end, where to open it).
 *
 * @param WP_Error $error The refusal.
 * @return array<string,mixed>
 */
function mankai_portal_session_slot_error_payload( $error ) {
	$data = is_wp_error( $error ) ? $error->get_error_data() : array();
	return array_merge(
		is_array( $data ) ? $data : array(),
		array(
			'message' => is_wp_error( $error ) ? $error->get_error_message() : '',
			'code'    => is_wp_error( $error ) ? (string) $error->get_error_code() : '',
		)
	);
}
