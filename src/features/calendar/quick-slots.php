<?php
/**
 * Admin quick-add: slot lists for session / lead appointment (mirrors public booking rules).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * QA-003: JS bootstrap exposing the WordPress site timezone to the quick
 * scheduler so all calendar "today"/date math matches server-side slot
 * validation (which uses wp_timezone()). Print before cp-cal-quick-schedule.js.
 *
 * @return string JS statements (no script tags).
 */
function mankai_cal_quick_schedule_tz_bootstrap_js() {
	$tz_string = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
	$today_ymd = function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	// One assignment per line: an in-place arrival on the Calendar reads each as data (mankai_app_pane_data_only()).
	return 'window.mankaiCalSiteTz=' . wp_json_encode( $tz_string ) . ";\n"
		. 'window.mankaiCalSiteTodayYmd=' . wp_json_encode( $today_ymd ) . ";\n"
		. 'window.mankaiQsMonths=' . wp_json_encode( mankai_cal_quick_schedule_month_names() ) . ";\n"
		. 'window.mankaiQsDayHeads=' . wp_json_encode( mankai_cal_quick_schedule_day_heads() ) . ";\n"
		. 'window.mankaiCalWeekStart=' . wp_json_encode( mankai_cal_week_start() ) . ";\n"
		. 'window.mankaiCalClock24=' . wp_json_encode( mankai_cal_clock_is_24_hour() ) . ';';
}

/**
 * The twelve month names the mini calendar heads its grid with, in the language in force (the calendar page hands
 * its own through window.mankaiCalMonths; every other page's scheduler reads these).
 *
 * @return string[]
 */
function mankai_cal_quick_schedule_month_names() {
	return array( __( 'January', 'mankai-crm' ), __( 'February', 'mankai-crm' ), __( 'March', 'mankai-crm' ), __( 'April', 'mankai-crm' ), __( 'May', 'mankai-crm' ), __( 'June', 'mankai-crm' ), __( 'July', 'mankai-crm' ), __( 'August', 'mankai-crm' ), __( 'September', 'mankai-crm' ), __( 'October', 'mankai-crm' ), __( 'November', 'mankai-crm' ), __( 'December', 'mankai-crm' ) );
}

/**
 * The seven short weekday heads over the mini calendar's grid, Sunday first.
 *
 * @return string[]
 */
function mankai_cal_quick_schedule_day_heads() {
	return array( __( 'Su', 'mankai-crm' ), __( 'Mo', 'mankai-crm' ), __( 'Tu', 'mankai-crm' ), __( 'We', 'mankai-crm' ), __( 'Th', 'mankai-crm' ), __( 'Fr', 'mankai-crm' ), __( 'Sa', 'mankai-crm' ) );
}

/**
 * Registers the quick scheduler (mini calendar + slots), the quick contact switcher and the New
 * session wizard's shared behaviour as
 * cached footer scripts. Staff pages load them before admin.js for the session panels and the
 * quick-add modals; both files guard against running twice. The scheduler gets the site
 * timezone printed before it (QA-003), so its "today" matches server-side slot validation on
 * every route, not only where a page prints the bootstrap itself.
 *
 * @return string[] Handles that were registered, to use as dependencies.
 */
function mankai_cal_register_quick_scripts() {
	$handles = array();
	foreach ( array( 'cp-cal-quick-schedule', 'cp-cal-quick-contact', 'cp-cal-quick-wizard' ) as $file ) {
		$handle = 'mankai-' . substr( $file, 3 );
		$rel    = 'assets/js/' . $file . '.js';
		$path   = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			// The wizard's client step is the shared client picker, which loads first.
			$deps = array();
			if ( 'mankai-cal-quick-contact' === $handle && function_exists( 'mankai_admin_portal_client_picker_register' ) ) {
				mankai_admin_portal_client_picker_register();
				$deps = array( 'mankai-client-picker' );
			}
			wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, $deps, (string) filemtime( $path ), true );
			if ( 'mankai-cal-quick-schedule' === $handle ) {
				wp_add_inline_script( $handle, mankai_cal_quick_schedule_tz_bootstrap_js(), 'before' );
			}
		}
		$handles[] = $handle;
	}
	return $handles;
}

/**
 * Converts a clock time to minutes after midnight.
 *
 * @param string $t HH:MM or HH:MM:SS.
 * @return int Minutes from midnight.
 */
function mankai_cal_quick_time_to_minutes( $t ) {
	$t = mankai_cal_normalize_time_hhmm( $t, '09:00' );
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', $t, $m ) ) {
		return 0;
	}
	return (int) $m[1] * 60 + (int) $m[2];
}

/**
 * Session type row merged with defaults (booking-style keys).
 *
 * @param string $type_key Session type key (may be empty).
 * @return array<string,mixed>
 */
function mankai_cal_quick_session_type_booking_settings( $type_key ) {
	$key      = sanitize_key( (string) $type_key );
	$defaults = array(
		'default_duration'     => 60,
		'slot_duration'        => 0,
		'buffer_before'        => 0,
		'buffer_after'         => 0,
		'max_bookings_per_day' => 0,
		'booking_notice_days'  => 0,
	);
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return $defaults;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key && $key ) {
			$row = array_merge( $defaults, $st );
			// Booking reads the row on the studio calendar unless the paid
			// availability module hands the type's own availability back.
			return function_exists( 'mankai_bf_session_type_for_booking' )
				? mankai_bf_session_type_for_booking( $row )
				: $row;
		}
	}
	return $defaults;
}

/**
 * Build per-day hours map for session booking: the studio calendar's open days and hours, unless the paid
 * availability module gives the type its own (filter `mankai_cal_quick_session_native_avail_map`).
 *
 * @param array<string,mixed> $st        Session type settings.
 * @param bool                $use_cache False reads the studio's hours fresh from the database (the server's check of a submitted booking).
 * @return array<string, array{start:string,end:string}>
 */
function mankai_cal_quick_session_native_avail_map( array $st, $use_cache = true ) {
	if ( function_exists( 'mankai_bf_session_type_for_booking' ) ) {
		$st = mankai_bf_session_type_for_booking( $st );
	}
	$native = array();
	foreach ( mankai_cal_get_availability( $use_cache ) as $r ) {
		if ( empty( $r['is_available'] ) ) {
			continue;
		}
		$dow = sanitize_key( (string) ( $r['day_of_week'] ?? '' ) );
		if ( ! $dow ) {
			continue;
		}
		$native[ $dow ] = array(
			'start' => mankai_cal_normalize_time_hhmm( $r['start_time'] ?? '09:00', '09:00' ),
			'end'   => mankai_cal_normalize_time_hhmm( $r['end_time'] ?? '17:00', '17:00' ),
		);
	}
	/**
	 * Filters the weekday => hours map a session type books on.
	 *
	 * @param array<string, array{start:string,end:string}> $native The studio calendar's open days.
	 * @param array<string, mixed>                          $st     Session type as booking reads it.
	 */
	return apply_filters( 'mankai_cal_quick_session_native_avail_map', $native, $st );
}

/**
 * Hours a session type books on a weekday that has none in its day map: none, unless the paid availability
 * module offers the type on dates of its own (filter `mankai_cal_quick_session_closed_day_hours`).
 *
 * @param string              $day_name Lowercase weekday name.
 * @param array<string,mixed> $st       Session type as booking reads it.
 * @return array<string,string> start and end (HH:MM), or empty when the day stays closed.
 */
function mankai_cal_quick_session_day_fallback_hours( $day_name, array $st ) {
	/**
	 * Filters the hours of a weekday the type's day map leaves closed.
	 *
	 * @param array<string, string> $hours    Empty: the day stays closed.
	 * @param string                $day_name Lowercase weekday name.
	 * @param array<string, mixed>  $st       Session type as booking reads it.
	 */
	$hours = apply_filters( 'mankai_cal_quick_session_closed_day_hours', array(), $day_name, $st );
	return is_array( $hours ) ? $hours : array();
}

/**
 * Whether a date already holds a session type's daily booking limit.
 *
 * @param string              $date         Y-m-d.
 * @param array<string,mixed> $booked_data  From mankai_bf_get_booked_dates(); only its `dates` count.
 * @param int                 $max_per_day  The daily limit, above zero.
 * @return bool True when no more sessions of the type fit on the date.
 */
function mankai_cal_quick_session_day_is_full( $date, array $booked_data, $max_per_day ) {
	$dates     = isset( $booked_data['dates'] ) && is_array( $booked_data['dates'] ) ? $booked_data['dates'] : array();
	$day_count = 0;
	foreach ( $dates as $bd ) {
		if ( (string) $bd === $date ) {
			++$day_count;
		}
	}
	return $day_count >= $max_per_day;
}

/**
 * Whether a new session slot overlaps an existing booked session slot (same rules as booking-form.js).
 *
 * @param int    $slot_start_mins Start minutes.
 * @param int    $slot_mins       Slot length minutes.
 * @param int    $buffer_before   Buffer before (new booking).
 * @param int    $buffer_after    Buffer after (new booking).
 * @param string $b_time          Booked HH:MM.
 * @param int    $b_duration      Booked duration minutes.
 */
function mankai_cal_quick_session_slot_conflicts_booked( $slot_start_mins, $slot_mins, $buffer_before, $buffer_after, $b_time, $b_duration ) {
	$b_start = mankai_cal_quick_time_to_minutes( $b_time );
	$b_end   = $b_start + max( 1, (int) $b_duration );
	$s_end   = $slot_start_mins + $slot_mins;
	return ( $slot_start_mins - $buffer_before ) < ( $b_end + $buffer_after )
		&& ( $s_end + $buffer_after ) > ( $b_start - $buffer_before );
}

/**
 * Checks whether a session slot overlaps a booking on that date.
 *
 * @param string $date        Y-m-d.
 * @param int    $slot_start_mins Start minutes.
 * @param int    $slot_mins       Slot length minutes.
 * @param int    $buffer_before   Buffer before (new booking).
 * @param int    $buffer_after    Buffer after (new booking).
 * @param array  $booked_data From mankai_bf_get_booked_dates( $type_key ).
 * @return bool True when the slot overlaps a booked session.
 */
function mankai_cal_quick_session_is_slot_booked( $date, $slot_start_mins, $slot_mins, $buffer_before, $buffer_after, array $booked_data ) {
	$booked_slots = isset( $booked_data['slots'] ) && is_array( $booked_data['slots'] ) ? $booked_data['slots'] : array();
	foreach ( $booked_slots as $bs ) {
		if ( ! is_array( $bs ) ) {
			continue;
		}
		if ( ( $bs['date'] ?? '' ) !== $date ) {
			continue;
		}
		$dur = (int) ( $bs['duration'] ?? 60 );
		if ( mankai_cal_quick_session_slot_conflicts_booked( $slot_start_mins, $slot_mins, $buffer_before, $buffer_after, (string) ( $bs['time'] ?? '09:00' ), $dur ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a booked-slot row comes from one session or one lead appointment.
 *
 * Occupancy slots carry `kind` ("session" / "lead") and `id` (mankai_bf_occupancy_payload_from_rows()).
 * A row without a kind predates that and is a session.
 *
 * @param array<string, mixed> $bs        Row from mankai_bf_get_booked_dates()['slots'].
 * @param string               $kind      session|lead.
 * @param int                  $source_id Post ID.
 */
function mankai_cal_booked_slot_is_source( array $bs, $kind, $source_id ) {
	$source_id = absint( $source_id );
	if ( $source_id < 1 || (int) ( $bs['id'] ?? 0 ) !== $source_id ) {
		return false;
	}
	$row_kind = isset( $bs['kind'] ) ? sanitize_key( (string) $bs['kind'] ) : 'session';
	return $row_kind === (string) $kind;
}

/**
 * Drop one session from occupancy so staff reschedule / extra time can reuse its start.
 *
 * Its slot goes, and so does its entry in the max/day `dates` list. When the
 * payload carries `date_ids` that entry is found by ID, so a session with no
 * time (no slot) still leaves the count, and a session of another type (no
 * entry) cannot take one of this type's entries with it. Without `date_ids`,
 * one entry per removed slot is dropped.
 *
 * @param array{dates?:string[],date_ids?:int[],slots?:array<int, array<string, mixed>>} $booked_data Occupancy payload.
 * @param int                                                                            $exclude_session_id Session post ID.
 * @return array{dates:string[],slots:array<int, array<string, mixed>>}
 */
function mankai_cal_booked_data_excluding_session( array $booked_data, $exclude_session_id ) {
	$exclude_session_id = absint( $exclude_session_id );
	$slots              = isset( $booked_data['slots'] ) && is_array( $booked_data['slots'] ) ? $booked_data['slots'] : array();
	$dates              = isset( $booked_data['dates'] ) && is_array( $booked_data['dates'] ) ? array_values( $booked_data['dates'] ) : array();
	$date_ids           = isset( $booked_data['date_ids'] ) && is_array( $booked_data['date_ids'] ) ? array_values( $booked_data['date_ids'] ) : null;
	if ( $exclude_session_id < 1 ) {
		return array(
			'dates' => $dates,
			'slots' => array_values( $slots ),
		);
	}
	$kept          = array();
	$removed_dates = array();
	foreach ( $slots as $bs ) {
		if ( ! is_array( $bs ) ) {
			continue;
		}
		if ( mankai_cal_booked_slot_is_source( $bs, 'session', $exclude_session_id ) ) {
			$rd = (string) ( $bs['date'] ?? '' );
			if ( '' !== $rd ) {
				$removed_dates[] = $rd;
			}
			continue;
		}
		$kept[] = $bs;
	}
	if ( null !== $date_ids && count( $date_ids ) === count( $dates ) ) {
		$kept_dates = array();
		foreach ( $dates as $i => $bd ) {
			if ( (int) $date_ids[ $i ] !== $exclude_session_id ) {
				$kept_dates[] = $bd;
			}
		}
		$dates = $kept_dates;
	} else {
		foreach ( $removed_dates as $rd ) {
			$i = array_search( $rd, $dates, true );
			if ( false !== $i ) {
				unset( $dates[ $i ] );
			}
		}
	}
	return array(
		'dates' => array_values( $dates ),
		'slots' => $kept,
	);
}

/**
 * Drop one lead's appointment from occupancy so staff can book a session from
 * that lead at the time the lead asked for. Leads never count toward max/day,
 * so only their slots go; `dates` and `date_ids` pass through untouched.
 *
 * @param array $booked_data     Occupancy payload (mankai_bf_get_booked_dates()).
 * @param int   $exclude_lead_id Lead post ID.
 * @return array
 */
function mankai_cal_booked_data_excluding_lead( array $booked_data, $exclude_lead_id ) {
	$exclude_lead_id = absint( $exclude_lead_id );
	if ( $exclude_lead_id < 1 || empty( $booked_data['slots'] ) || ! is_array( $booked_data['slots'] ) ) {
		return $booked_data;
	}
	$kept = array();
	foreach ( $booked_data['slots'] as $bs ) {
		if ( is_array( $bs ) && mankai_cal_booked_slot_is_source( $bs, 'lead', $exclude_lead_id ) ) {
			continue;
		}
		$kept[] = $bs;
	}
	$booked_data['slots'] = $kept;
	return $booked_data;
}

/**
 * The calendar's bookings as the slot lists read them (mankai_bf_get_booked_dates()).
 *
 * That reader lives with the booking form, which loads on demand: on a staff request it was simply
 * missing, and every list here then treated the calendar as empty and offered times that were taken.
 * It is loaded here, and a caller that still cannot read the calendar offers no time at all.
 *
 * A caller that asks about a month of days (quick-month.php) hands back what it already read through
 * the `mankai_cal_pre_quick_booked_data` filter; null reads the calendar.
 *
 * @param string $session_type_key Session type key, or '' for every type.
 * @return array<string,mixed>|null Null when the calendar cannot be read.
 */
function mankai_cal_quick_booked_data( $session_type_key ) {
	$type_key = sanitize_key( (string) $session_type_key );
	$pre      = apply_filters( 'mankai_cal_pre_quick_booked_data', null, $type_key );
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( ! function_exists( 'mankai_bf_get_booked_dates' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
	return function_exists( 'mankai_bf_get_booked_dates' ) ? mankai_bf_get_booked_dates( $type_key ) : null;
}

/**
 * Whether a client is paying for a time right now (a checkout hold on that start time).
 *
 * @param string                  $date Y-m-d.
 * @param string                  $time HH:MM.
 * @param array<string,bool>|null $held Holds already read (mankai_pi_slot_holds_active_between()); null reads this one.
 * @return bool
 */
function mankai_cal_staff_slot_is_held( $date, $time, $held = null ) {
	if ( is_array( $held ) ) {
		return isset( $held[ mankai_pi_slot_hold_option_name( $date, $time ) ] );
	}
	return mankai_pi_slot_hold_blocked_for( $date, $time, '' );
}

/**
 * The session a staff picker asks about on a day, without its start time: its real length, its
 * buffers and what never counts against it (mankai_cal_slot_collisions_among()).
 *
 * @param string $date               Y-m-d.
 * @param string $session_type_key   Session type key (may be empty).
 * @param int    $duration           Minutes the session takes (0 = the type's own length).
 * @param int    $exclude_session_id The session being moved.
 * @param int    $exclude_lead_id    The lead a session is being made from.
 * @return array<string,mixed>
 */
function mankai_cal_staff_session_want( $date, $session_type_key, $duration = 0, $exclude_session_id = 0, $exclude_lead_id = 0 ) {
	$st      = mankai_cal_quick_session_type_booking_settings( $session_type_key );
	$mins    = absint( $duration ) > 0 ? min( 24 * 60, absint( $duration ) ) : (int) ( (int) $st['slot_duration'] > 0 ? $st['slot_duration'] : $st['default_duration'] );
	$buffers = mankai_cal_resolve_session_buffers( $session_type_key, $exclude_session_id );
	return array(
		'date'               => (string) $date,
		'duration'           => $mins > 0 ? $mins : 60,
		'buffer_before'      => (int) $buffers['before'],
		'buffer_after'       => (int) $buffers['after'],
		'exclude_session_id' => absint( $exclude_session_id ),
		'exclude_lead_id'    => absint( $exclude_lead_id ),
	);
}

/**
 * The times a staff picker lists for a session on a day: the booking page's times for its type and
 * length (the studio's hours), without any that would collide with another session or a time block
 * (calendar/slot-conflicts.php, slot-blocks.php: the session's real length, both sessions' buffers)
 * and without any a client is paying for right now. The session's own slot never counts against it.
 *
 * These are the times inside the studio's hours. Staff may also give a session a time outside
 * them, typed in under the list (quick-chosen-time.php); only sessions and time blocks stop that.
 *
 * @param string     $date               Y-m-d.
 * @param string     $session_type_key   Session type key (may be empty).
 * @param int        $duration           Minutes the session takes (0 = the type's own length).
 * @param int        $exclude_session_id The session being moved.
 * @param int        $exclude_lead_id    The lead a session is being made from.
 * @param array|null $held               Times clients are paying for, when a caller read them for many days at once (quick-month.php).
 * @return array<int,array{value:string,label:string}>
 */
function mankai_cal_staff_session_slots( $date, $session_type_key, $duration = 0, $exclude_session_id = 0, $exclude_lead_id = 0, $held = null ) {
	$want = mankai_cal_staff_session_want( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id );
	return mankai_cal_staff_slots_still_free( mankai_cal_compute_quick_slots_session( $date, $session_type_key, $duration, $exclude_session_id, $exclude_lead_id ), $want, $held );
}

/**
 * The times of a day's list that collide with no booking and no time block, and that no client is paying for.
 *
 * @param array<int,array{value:string,label:string}> $slots Times of one day.
 * @param array<string,mixed>                         $want  mankai_cal_staff_session_want().
 * @param array|null                                  $held  Times clients are paying for, when already read.
 * @return array<int,array{value:string,label:string}>
 */
function mankai_cal_staff_slots_still_free( array $slots, array $want, $held = null ) {
	$day = mankai_cal_slot_day_number( (string) $want['date'] );
	if ( ! $slots || null === $day ) {
		return array();
	}
	// A session can reach in from the day before, and this one can run past midnight with its buffer.
	$from   = mankai_cal_slot_minute_parts( $day * 1440 - 1440 )['date'];
	$to     = mankai_cal_slot_minute_parts( $day * 1440 + 2880 )['date'];
	$booked = array_merge( mankai_cal_slot_occupants( $from, $to ), mankai_cal_slot_blocks( $from, $to ) );
	$free   = array();
	foreach ( $slots as $slot ) {
		$want['time'] = (string) $slot['value'];
		if ( mankai_cal_slot_collisions_among( $want, $booked ) || mankai_cal_staff_slot_is_held( $want['date'], $want['time'], $held ) ) {
			continue;
		}
		$free[] = $slot;
	}
	return $free;
}

/**
 * The booking page's times for a session type on a day (its hours, notice days, dates, blocked time,
 * buffers and the bookings already there). Staff lists read mankai_cal_staff_session_slots() instead.
 *
 * @param string $date Y-m-d.
 * @param string $session_type_key Session type key (may be empty - uses global defaults).
 * @param int    $session_duration_override Minutes the session occupies (0 = use session type slot/default duration only).
 * @param int    $exclude_session_id Session being rescheduled (omit from occupancy).
 * @param int    $exclude_lead_id    Lead the session is being created from (its appointment frees its slot).
 * @return array<int, array{value:string,label:string}>
 */
function mankai_cal_compute_quick_slots_session( $date, $session_type_key, $session_duration_override = 0, $exclude_session_id = 0, $exclude_lead_id = 0 ) {
	$out = array();
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return $out;
	}
	$today = current_time( 'Y-m-d' );
	if ( $date < $today ) {
		return $out;
	}

	$st = mankai_cal_quick_session_type_booking_settings( $session_type_key );

	$notice_days = max( 0, (int) ( $st['booking_notice_days'] ?? 0 ) );
	if ( $notice_days > 0 ) {
		try {
			$dt  = new DateTimeImmutable( $today, wp_timezone() );
			$min = $dt->modify( '+' . $notice_days . ' days' )->format( 'Y-m-d' );
			if ( $date < $min ) {
				return $out;
			}
		} catch ( Exception $e ) {
			return $out;
		}
	}

	if ( function_exists( 'mankai_bf_date_allowed_by_offering_window' ) && ! mankai_bf_date_allowed_by_offering_window( $date, $st ) ) {
		return $out;
	}

	$blocked_occ   = function_exists( 'mankai_bf_get_blocked_occupancy' )
		? mankai_bf_get_blocked_occupancy()
		: array(
			'dates'     => function_exists( 'mankai_bf_get_blocked_dates' ) ? mankai_bf_get_blocked_dates() : array(),
			'intervals' => array(),
		);
	$blocked_dates = isset( $blocked_occ['dates'] ) && is_array( $blocked_occ['dates'] ) ? $blocked_occ['dates'] : array();
	if ( in_array( $date, $blocked_dates, true ) ) {
		return $out;
	}

	// The day's hours, slot length and step: the grid the server checks a submitted time against too.
	$grid = mankai_cal_quick_session_day_grid( $date, $st, $session_duration_override );
	if ( null === $grid ) {
		return $out;
	}
	$slot_mins     = $grid['length'];
	$buffer_before = $grid['buffer_before'];
	$buffer_after  = $grid['buffer_after'];

	// Without the calendar's bookings no time can be called free, so none is offered.
	$booked_data = mankai_cal_quick_booked_data( $session_type_key );
	if ( null === $booked_data ) {
		return $out;
	}
	$max_per_day = (int) ( $st['max_bookings_per_day'] ?? 0 );
	if ( $max_per_day > 0 && mankai_cal_quick_session_day_is_full( $date, mankai_cal_booked_data_excluding_session( $booked_data, $exclude_session_id ), $max_per_day ) ) {
		return $out;
	}

	$booked_data = mankai_cal_booked_data_excluding_session( mankai_cal_booked_data_excluding_lead( $booked_data, $exclude_lead_id ), $exclude_session_id );
	$blocked_ivs = isset( $blocked_occ['intervals'] ) && is_array( $blocked_occ['intervals'] ) ? $blocked_occ['intervals'] : array();

	foreach ( mankai_cal_quick_session_grid_starts( $grid ) as $m ) {
		if ( mankai_cal_quick_session_is_slot_booked( $date, $m, $slot_mins, $buffer_before, $buffer_after, $booked_data ) ) {
			continue;
		}
		$blocked_hit = false;
		foreach ( $blocked_ivs as $iv ) {
			if ( ! is_array( $iv ) || ( $iv['date'] ?? '' ) !== $date ) {
				continue;
			}
			if ( function_exists( 'mankai_bf_slot_overlaps_busy' )
				&& mankai_bf_slot_overlaps_busy( $m, $slot_mins, $buffer_before, $buffer_after, (int) ( $iv['start'] ?? 0 ), (int) ( $iv['end'] ?? 0 ) ) ) {
				$blocked_hit = true;
				break;
			}
		}
		if ( $blocked_hit ) {
			continue;
		}
		$h        = intdiv( $m, 60 );
		$mi       = $m % 60;
		$end_slot = $m + $slot_mins;
		$eh       = intdiv( $end_slot, 60 ) % 24;
		$emi      = $end_slot % 60;
		$lab      = mankai_cal_quick_format_ampm_range( $h, $mi, $eh, $emi );
		$out[]    = array(
			'value' => sprintf( '%02d:%02d', $h, $mi ),
			'label' => $lab,
		);
	}
	return $out;
}

/**
 * Formats a start and end time as a 12-hour range.
 *
 * @param int $h Hour 0-23.
 * @param int $mi Minute.
 * @param int $eh  End hour, 0-23.
 * @param int $emi End minute.
 * @return string 12-hour range from the start time to the end time.
 */
function mankai_cal_quick_format_ampm_range( $h, $mi, $eh, $emi ) {
	$fmt = function ( $hour, $min ) {
		return mankai_portal_client_date_wall( 'time_fixed', gmmktime( (int) $hour, (int) $min, 0, 1, 1, 2000 ) );
	};
	return $fmt( $h, $mi ) . ' - ' . $fmt( $eh, $emi );
}

/**
 * Booked intervals for admin appointment scheduling: all sessions + lead appointments on date.
 *
 * @param string $date Y-m-d.
 * @param int    $exclude_lead_id Optional lead to ignore (reschedule same lead).
 * @return array<int, array{start:int,end:int,bb:int,ba:int}>
 */
function mankai_cal_quick_collect_booked_intervals_appointment( $date, $exclude_lead_id = 0 ) {
	$intervals = array();
	$all       = mankai_cal_quick_booked_data( '' );
	if ( is_array( $all ) ) {
		foreach ( $all['slots'] ?? array() as $bs ) {
			if ( ! is_array( $bs ) ) {
				continue;
			}
			if ( ( $bs['date'] ?? '' ) !== $date ) {
				continue;
			}
			// Lead appointments are read again below, where the lead being
			// rescheduled is skipped; its occupancy row must not hold the slot either.
			if ( $exclude_lead_id && mankai_cal_booked_slot_is_source( $bs, 'lead', $exclude_lead_id ) ) {
				continue;
			}
			$t           = mankai_cal_quick_time_to_minutes( (string) ( $bs['time'] ?? '09:00' ) );
			$dur         = max( 1, (int) ( $bs['duration'] ?? 60 ) );
			$intervals[] = array(
				'start' => $t,
				'end'   => $t + $dur,
				'bb'    => 0,
				'ba'    => 0,
			);
		}
	}
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return $intervals;
	}
	$posts = mankai_cal_query_lead_posts_for_range( $date, $date );
	foreach ( $posts as $post ) {
		$lid = (int) $post->ID;
		if ( $exclude_lead_id && $lid === (int) $exclude_lead_id ) {
			continue;
		}
		// The range query keeps cancelled appointments for the staff calendar; they hold no slot.
		if ( function_exists( 'mankai_bf_lead_appointment_holds_slot' )
			&& ! mankai_bf_lead_appointment_holds_slot( get_post_meta( $lid, 'mankai_lead_status', true ), get_post_meta( $lid, 'mankai_appointment_status', true ) ) ) {
			continue;
		}
		$d = mankai_cal_normalize_stored_date_ymd( get_post_meta( $lid, 'mankai_appointment_date', true ) );
		if ( $d !== $date ) {
			continue;
		}
		$tm = (string) get_post_meta( $lid, 'mankai_appointment_time', true );
		if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $tm ) ) {
			continue;
		}
		$t_start = mankai_cal_quick_time_to_minutes( $tm );
		$dur     = absint( get_post_meta( $lid, 'mankai_appointment_duration', true ) );
		if ( $dur < 1 ) {
			$dur = 60;
		}
		$bb = 0;
		$ba = 0;
		if ( defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) ) {
			$bb = max( 0, absint( get_post_meta( $lid, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, true ) ) );
			$ba = max( 0, absint( get_post_meta( $lid, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, true ) ) );
		}
		$intervals[] = array(
			'start' => $t_start,
			'end'   => $t_start + $dur,
			'bb'    => $bb,
			'ba'    => $ba,
		);
	}
	return $intervals;
}

/**
 * Checks whether a new appointment slot overlaps a booked interval.
 *
 * @param int                                    $slot_start Slot start minutes.
 * @param int                                    $slot_mins  Duration.
 * @param int                                    $bb         New booking buffer before.
 * @param int                                    $ba         New booking buffer after.
 * @param array{start:int,end:int,bb:int,ba:int} $iv Booked interval.
 * @return bool True when the new slot overlaps the booked interval.
 */
function mankai_cal_quick_appointment_conflicts( $slot_start, $slot_mins, $bb, $ba, array $iv ) {
	$s_end = $slot_start + $slot_mins;
	$b_s   = (int) $iv['start'];
	$b_e   = (int) $iv['end'];
	$b_bb  = (int) $iv['bb'];
	$b_ba  = (int) $iv['ba'];
	return ( $slot_start - $bb ) < ( $b_e + $b_ba ) && ( $s_end + $ba ) > ( $b_s - $b_bb );
}

/**
 * Builds the open appointment slots for one date.
 *
 * @param string $date Y-m-d.
 * @param string $appointment_type_id Sanitized id or ''.
 * @param int    $legacy_duration     When no configured types.
 * @param int    $exclude_lead_id     Lead to exclude from overlap.
 * @param bool   $has_configured_types Whether portal has appointment types.
 * @return array<int, array{value:string,label:string}>
 */
function mankai_cal_compute_quick_slots_appointment( $date, $appointment_type_id, $legacy_duration, $exclude_lead_id, $has_configured_types ) {
	$out = array();
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return $out;
	}
	$today = current_time( 'Y-m-d' );
	if ( $date < $today ) {
		return $out;
	}
	$blocked_occ   = function_exists( 'mankai_bf_get_blocked_occupancy' )
		? mankai_bf_get_blocked_occupancy()
		: array(
			'dates'     => function_exists( 'mankai_bf_get_blocked_dates' ) ? mankai_bf_get_blocked_dates() : array(),
			'intervals' => array(),
		);
	$blocked_dates = isset( $blocked_occ['dates'] ) && is_array( $blocked_occ['dates'] ) ? $blocked_occ['dates'] : array();
	if ( in_array( $date, $blocked_dates, true ) ) {
		return $out;
	}

	try {
		$d        = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		$day_map  = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
		$day_name = $day_map[ (int) $d->format( 'w' ) ];
	} catch ( Exception $e ) {
		return $out;
	}

	$avail_map  = array();
	$avail_days = array();
	$rows       = mankai_cal_get_availability();
	foreach ( $rows as $r ) {
		if ( empty( $r['is_available'] ) ) {
			continue;
		}
		$dow = sanitize_key( (string) ( $r['day_of_week'] ?? '' ) );
		if ( ! $dow ) {
			continue;
		}
		$avail_map[ $dow ] = array(
			'start' => mankai_cal_normalize_time_hhmm( $r['start_time'] ?? '09:00', '09:00' ),
			'end'   => mankai_cal_normalize_time_hhmm( $r['end_time'] ?? '17:00', '17:00' ),
		);
		$avail_days[]      = $dow;
	}
	if ( empty( $avail_days ) ) {
		$avail_days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' );
		foreach ( $avail_days as $dow ) {
			$avail_map[ $dow ] = array(
				'start' => '09:00',
				'end'   => '17:00',
			);
		}
	}
	if ( ! in_array( $day_name, $avail_days, true ) ) {
		return $out;
	}

	$slot_mins = 60;
	$bb        = 0;
	$ba        = 0;
	if ( $has_configured_types && $appointment_type_id && function_exists( 'mankai_portal_get_appointment_type_by_id' ) ) {
		$at = mankai_portal_get_appointment_type_by_id( $appointment_type_id );
		if ( $at ) {
			$slot_mins = max( 15, min( 24 * 60, absint( $at['duration_minutes'] ?? 60 ) ) );
			$bb        = max( 0, min( 24 * 60, absint( $at['buffer_before_minutes'] ?? 0 ) ) );
			$ba        = max( 0, min( 24 * 60, absint( $at['buffer_after_minutes'] ?? 0 ) ) );
		}
	} else {
		$slot_mins = max( 15, min( 24 * 60, absint( $legacy_duration ) ) );
		if ( $slot_mins < 1 ) {
			$slot_mins = 60;
		}
	}

	$day_hours  = $avail_map[ $day_name ] ?? array(
		'start' => '09:00',
		'end'   => '17:00',
	);
	$start_mins = mankai_cal_quick_time_to_minutes( $day_hours['start'] );
	$end_mins   = mankai_cal_quick_time_to_minutes( $day_hours['end'] );
	$slot_step  = $slot_mins + $bb + $ba;

	$booked_ivs  = mankai_cal_quick_collect_booked_intervals_appointment( $date, $exclude_lead_id );
	$blocked_ivs = isset( $blocked_occ['intervals'] ) && is_array( $blocked_occ['intervals'] ) ? $blocked_occ['intervals'] : array();

	for ( $m = $start_mins; $m + $slot_mins <= $end_mins; $m += $slot_step ) {
		$conflict = false;
		foreach ( $booked_ivs as $iv ) {
			if ( mankai_cal_quick_appointment_conflicts( $m, $slot_mins, $bb, $ba, $iv ) ) {
				$conflict = true;
				break;
			}
		}
		if ( ! $conflict ) {
			foreach ( $blocked_ivs as $biv ) {
				if ( ! is_array( $biv ) || ( $biv['date'] ?? '' ) !== $date ) {
					continue;
				}
				if ( function_exists( 'mankai_bf_slot_overlaps_busy' )
					&& mankai_bf_slot_overlaps_busy( $m, $slot_mins, $bb, $ba, (int) ( $biv['start'] ?? 0 ), (int) ( $biv['end'] ?? 0 ) ) ) {
					$conflict = true;
					break;
				}
			}
		}
		if ( $conflict ) {
			continue;
		}
		$h        = intdiv( $m, 60 );
		$mi       = $m % 60;
		$end_slot = $m + $slot_mins;
		$eh       = intdiv( $end_slot, 60 ) % 24;
		$emi      = $end_slot % 60;
		$out[]    = array(
			'value' => sprintf( '%02d:%02d', $h, $mi ),
			'label' => mankai_cal_quick_format_ampm_range( $h, $mi, $eh, $emi ),
		);
	}
	return $out;
}

/**
 * Checks whether a clock time is one of the offered slot values.
 *
 * @param string $time HH:MM.
 * @param array  $slots From compute functions.
 * @return bool True when the normalized time equals a slot value.
 */
function mankai_cal_quick_time_matches_slot( $time, array $slots ) {
	$norm = mankai_cal_normalize_time_hhmm( $time, '09:00' );
	foreach ( $slots as $s ) {
		if ( ! is_array( $s ) ) {
			continue;
		}
		if ( ( $s['value'] ?? '' ) === $norm ) {
			return true;
		}
	}
	return false;
}

/**
 * Checks whether an appointment time is one of the open slots.
 *
 * @param string $date                 Date in Y-m-d form.
 * @param string $time                 Time in HH:MM form.
 * @param string $appointment_type_id Type id or ''.
 * @param int    $legacy_duration     For legacy mode.
 * @param int    $exclude_lead_id     Pick lead id when updating.
 * @param bool   $has_configured_types Has appointment types configured.
 * @return bool True when the time matches a computed open slot.
 */
function mankai_cal_quick_validate_appointment_slot( $date, $time, $appointment_type_id, $legacy_duration, $exclude_lead_id, $has_configured_types ) {
	$slots = mankai_cal_compute_quick_slots_appointment( $date, $appointment_type_id, $legacy_duration, $exclude_lead_id, $has_configured_types );
	return mankai_cal_quick_time_matches_slot( $time, $slots );
}

add_action( 'wp_ajax_mankai_cal_quick_slots', 'mankai_cal_ajax_quick_slots' );
/**
 * Sends open quick-add time slots for one date as JSON.
 *
 * @return void
 */
function mankai_cal_ajax_quick_slots() {
	mankai_cal_ajax_require_nonce_json();
	// The work runs in its own output buffer, closed before the JSON is sent, so anything printed on the way is dropped.
	mankai_ajax_send_buffered(
		static function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return mankai_ajax_answer( false, array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
			}
			mankai_cal_maybe_create_tables();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
			$date = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
			$mode = sanitize_key( wp_unslash( $_POST['mode'] ?? 'session' ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				return mankai_ajax_answer( false, array( 'message' => __( 'Invalid date.', 'mankai-crm' ) ), 400 );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
			$pick_lead = absint( wp_unslash( $_POST['pick_lead_id'] ?? 0 ) );

			if ( 'appointment' === $mode ) {
				if ( ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) || ! function_exists( 'mankai_fb_create_lead' ) ) {
					return mankai_ajax_answer( false, array( 'message' => __( 'Appointments are only available in developer mode.', 'mankai-crm' ) ), 400 );
				}
				$configured = function_exists( 'mankai_portal_get_appointment_types' ) ? mankai_portal_get_appointment_types() : array();
				$has_types  = ! empty( $configured );
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
				$atype = sanitize_key( (string) wp_unslash( $_POST['appointment_type_id'] ?? '' ) );
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
				$legacy_dur = absint( wp_unslash( $_POST['appointment_duration'] ?? 60 ) );
				$legacy_dur = max( 15, min( 24 * 60, $legacy_dur ) );
				if ( $has_types && '' === $atype ) {
					return mankai_ajax_answer(
						true,
						array(
							'slots'        => array(),
							'needs_type'   => true,
							'date'         => $date,
							'message_code' => 'need_type',
						)
					);
				}
				$slots = mankai_cal_compute_quick_slots_appointment( $date, $atype, $legacy_dur, $pick_lead, $has_types );
			} else {
				if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
					return mankai_ajax_answer( false, array( 'message' => __( 'Sessions are not enabled.', 'mankai-crm' ) ), 400 );
				}
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_cal_ajax_require_nonce_json() earlier in this function.
				$stype    = sanitize_key( wp_unslash( $_POST['session_type'] ?? '' ) );
				$sess_dur = absint( wp_unslash( $_POST['session_duration'] ?? 0 ) );
				$exclude  = absint( wp_unslash( $_POST['exclude_session_id'] ?? 0 ) );
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				// Only times in the studio's hours that nothing collides with. The day's own words say why there are none, and
				// whether staff may still choose a time themselves (quick-chosen-time.php).
				$slots = mankai_cal_staff_session_slots( $date, $stype, $sess_dur, $exclude, $pick_lead );
				$day   = mankai_cal_staff_day_answer( $date, $stype, $sess_dur, $exclude, $pick_lead, array() !== $slots );
			}

			return mankai_ajax_answer(
				true,
				array_merge(
					array(
						'slots' => $slots,
						'date'  => $date,
					),
					isset( $day ) ? $day : array()
				)
			);
		}
	);
}
