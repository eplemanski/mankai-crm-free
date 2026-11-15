<?php
/**
 * Evening and before-session reminders for staff phones.
 *
 * These run on WordPress cron (mankai_every_15min). WordPress cron only runs
 * when the site gets traffic, so a site with little traffic should run a
 * real server cron if the reminders need to arrive on time.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule the reminder cron.
 *
 * @return void
 */
function mankai_portal_pro_push_reminders_schedule() {
	if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
		return;
	}
	if ( wp_next_scheduled( 'mankai_portal_pro_push_reminders' ) ) {
		return;
	}
	wp_schedule_event( time(), 'mankai_every_15min', 'mankai_portal_pro_push_reminders' );
}

/**
 * Send the evening summary and the before-session reminders.
 *
 * @param DateTimeInterface|int|string|null $now Frozen clock. Null is now.
 * @return void
 */
function mankai_portal_pro_push_run_reminders( $now = null ) {
	$moment = mankai_portal_pro_push_reminders_moment( $now );
	mankai_portal_pro_push_reminders_evening( $moment );
	mankai_portal_pro_push_reminders_before( $moment );
}

/**
 * Site-local instant for a test clock or the current time.
 *
 * @param DateTimeInterface|int|string|null $now Frozen clock.
 * @return DateTimeImmutable
 */
function mankai_portal_pro_push_reminders_moment( $now ) {
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	if ( $now instanceof DateTimeInterface ) {
		return DateTimeImmutable::createFromInterface( $now )->setTimezone( $tz );
	}
	if ( is_int( $now ) || ( is_string( $now ) && preg_match( '/^\d+$/', $now ) ) ) {
		return ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz );
	}
	if ( is_string( $now ) && '' !== trim( $now ) ) {
		$parsed = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', trim( $now ), $tz );
		if ( $parsed instanceof DateTimeImmutable ) {
			return $parsed;
		}
	}
	return new DateTimeImmutable( 'now', $tz );
}

/**
 * Whether the Sessions module is on.
 *
 * @return bool
 */
function mankai_portal_pro_push_reminders_sessions_on() {
	return function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
}

/**
 * "Session" while that module is on, otherwise "Appointment".
 *
 * @return string
 */
function mankai_portal_pro_push_reminders_word() {
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		return __( 'Session', 'mankai-crm' );
	}
	return __( 'Appointment', 'mankai-crm' );
}

/**
 * Post type for the rows reminders read.
 *
 * @return string
 */
function mankai_portal_pro_push_reminders_post_type() {
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		return defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	}
	return defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
}

/**
 * Meta key that stores the calendar date.
 *
 * @return string
 */
function mankai_portal_pro_push_reminders_date_key() {
	return mankai_portal_pro_push_reminders_sessions_on() ? 'mankai_session_date' : 'mankai_appointment_date';
}

/**
 * Meta key that stores the clock time.
 *
 * @return string
 */
function mankai_portal_pro_push_reminders_time_key() {
	return mankai_portal_pro_push_reminders_sessions_on() ? 'mankai_session_time' : 'mankai_appointment_time';
}

/**
 * Staff who turned this reminder group on.
 *
 * @param string $flag Preference flag.
 * @return int[]
 */
function mankai_portal_pro_push_reminders_due_staff( $flag ) {
	if ( ! function_exists( 'mankai_portal_pro_push_staff_directory' ) ) {
		return array();
	}
	$found = mankai_portal_pro_push_staff_directory();
	if ( ! is_array( $found ) ) {
		return array();
	}
	$ids = array();
	foreach ( $found as $user_id ) {
		$user_id = (int) $user_id;
		if ( 1 > $user_id ) {
			continue;
		}
		$prefs = mankai_portal_pro_push_reminders_prefs( $user_id );
		if ( empty( $prefs[ $flag ] ) ) {
			continue;
		}
		$ids[] = $user_id;
	}
	return $ids;
}

/**
 * One user's push preferences.
 *
 * @param int $user_id User ID.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_reminders_prefs( $user_id ) {
	if ( function_exists( 'mankai_portal_pro_push_get_prefs' ) ) {
		$prefs = mankai_portal_pro_push_get_prefs( $user_id );
		if ( is_array( $prefs ) ) {
			return $prefs;
		}
	}
	return array(
		'reminders_evening'   => true,
		'reminders_before'    => true,
		'reminder_lead_hours' => 2,
	);
}

/**
 * Lead time in hours. Only 1, 2, 3, and 6 are kept.
 *
 * @param int $user_id User ID.
 * @return int
 */
function mankai_portal_pro_push_reminders_hours( $user_id ) {
	$prefs = mankai_portal_pro_push_reminders_prefs( $user_id );
	$raw   = $prefs['reminder_lead_hours'] ?? 2;
	if ( function_exists( 'mankai_portal_pro_push_lead_hours' ) ) {
		return (int) mankai_portal_pro_push_lead_hours( $raw );
	}
	$hours = (int) $raw;
	return in_array( $hours, array( 1, 2, 3, 6 ), true ) ? $hours : 2;
}

/**
 * Query arguments for one page of rows on these days.
 *
 * @param string[] $days Y-m-d values.
 * @param int      $page Zero-based page of 100.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_reminders_query( array $days, $page ) {
	$days = array_values( $days );
	return array(
		'post_type'      => mankai_portal_pro_push_reminders_post_type(),
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => 100,
		'offset'         => (int) $page * 100,
		'no_found_rows'  => true,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron; one window of dates.
			array(
				'key'     => mankai_portal_pro_push_reminders_date_key(),
				'value'   => 1 === count( $days ) ? $days[0] : $days,
				'type'    => 'DATE', // A date stored with its time ("2026-10-05 10:00") is that day too.
				'compare' => 1 === count( $days ) ? '=' : 'IN',
			),
		),
	);
}

/**
 * Published rows whose stored date is one of these days.
 *
 * @param string[] $days Y-m-d values.
 * @return int[]
 */
function mankai_portal_pro_push_reminders_ids_on( array $days ) {
	if ( ! function_exists( 'get_posts' ) || array() === $days ) {
		return array();
	}
	$days = array_values( $days );
	$ids  = array();
	for ( $page = 0; $page < 10; $page++ ) {
		$found = get_posts( mankai_portal_pro_push_reminders_query( $days, $page ) );
		if ( ! is_array( $found ) || array() === $found ) {
			break;
		}
		foreach ( $found as $id ) {
			$stored = function_exists( 'get_post_meta' )
				? (string) get_post_meta( (int) $id, mankai_portal_pro_push_reminders_date_key(), true )
				: '';
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $stored, $day ) ) {
				$stored = $day[1];
			}
			if ( in_array( $stored, $days, true ) ) {
				$ids[] = (int) $id;
			}
		}
		if ( 100 > count( $found ) ) {
			break;
		}
	}
	return $ids;
}

/**
 * Booked or confirmed session, or a lead appointment that still holds its slot.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_pro_push_reminders_active( $post_id ) {
	if ( ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		$status = sanitize_key( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );
		return in_array( $status, array( 'booked', 'confirmed' ), true );
	}
	$lead = sanitize_key( (string) get_post_meta( $post_id, 'mankai_lead_status', true ) );
	if ( in_array( $lead, array( 'cancelled', 'canceled', 'lost', 'archived' ), true ) ) {
		return false;
	}
	$status = sanitize_key( (string) get_post_meta( $post_id, 'mankai_appointment_status', true ) );
	if ( '' === $status ) {
		return true;
	}
	return in_array( $status, array( 'scheduled', 'booked', 'confirmed', 'rescheduled' ), true );
}

/**
 * When this row starts, in the site timezone.
 *
 * @param int $post_id Post ID.
 * @return DateTimeImmutable|null
 */
function mankai_portal_pro_push_reminders_start( $post_id ) {
	if ( ! function_exists( 'get_post_meta' ) ) {
		return null;
	}
	$date = trim( (string) get_post_meta( $post_id, mankai_portal_pro_push_reminders_date_key(), true ) );
	$time = trim( (string) get_post_meta( $post_id, mankai_portal_pro_push_reminders_time_key(), true ) );
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}:\d{2})/', $date, $legacy ) ) {
		$date = $legacy[1];
		if ( '' === $time ) {
			$time = $legacy[2];
		}
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return null;
	}
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $time, $match ) ) {
		return null;
	}
	$hour = (int) $match[1];
	$min  = (int) $match[2];
	if ( $hour > 23 || $min > 59 ) {
		return null;
	}
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . sprintf( '%02d:%02d', $hour, $min ), $tz );
	return $at instanceof DateTimeImmutable ? $at : null;
}

/**
 * Client name for a public sentence.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_pro_push_reminders_client( $post_id ) {
	$uid = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) : 0;
	if ( $uid && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $uid );
		if ( is_object( $user ) ) {
			$name = trim( (string) ( $user->display_name ?? '' ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
	}
	$stored = function_exists( 'get_post_meta' ) ? trim( (string) get_post_meta( $post_id, 'mankai_client_name', true ) ) : '';
	if ( '' !== $stored ) {
		return $stored;
	}
	return __( 'A client', 'mankai-crm' );
}

/**
 * Location text, or an empty string.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_pro_push_reminders_location( $post_id ) {
	if ( ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	return trim( (string) get_post_meta( $post_id, 'mankai_session_location', true ) );
}

/**
 * Active rows with a start time, earliest first.
 *
 * @param int[] $ids Post IDs.
 * @return array<int,array{id:int,start:DateTimeImmutable,client:string,location:string}>
 */
function mankai_portal_pro_push_reminders_rows( array $ids ) {
	$rows = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( ! mankai_portal_pro_push_reminders_active( $id ) ) {
			continue;
		}
		$start = mankai_portal_pro_push_reminders_start( $id );
		if ( ! $start instanceof DateTimeImmutable ) {
			continue;
		}
		$rows[] = array(
			'id'       => $id,
			'start'    => $start,
			'client'   => mankai_portal_pro_push_reminders_client( $id ),
			'location' => mankai_portal_pro_push_reminders_location( $id ),
		);
	}
	usort(
		$rows,
		static function ( $left, $right ) {
			$diff = $left['start']->getTimestamp() <=> $right['start']->getTimestamp();
			return 0 !== $diff ? $diff : ( $left['id'] <=> $right['id'] );
		}
	);
	return $rows;
}

/**
 * Clock in the site's time format.
 *
 * @param DateTimeImmutable $at Instant.
 * @return string
 */
function mankai_portal_pro_push_reminders_time_label( DateTimeImmutable $at ) {
	$format = 'g:i a';
	if ( function_exists( 'get_option' ) ) {
		$stored = (string) get_option( 'time_format', 'g:i a' );
		if ( '' !== $stored ) {
			$format = $stored;
		}
	}
	if ( function_exists( 'wp_date' ) ) {
		return (string) wp_date( $format, $at->getTimestamp() );
	}
	return $at->format( $format );
}

/**
 * Phone URL for a route.
 *
 * @param string              $route Route slug.
 * @param array<string,mixed> $query Query arguments.
 * @return string
 */
function mankai_portal_pro_push_reminders_open( $route, array $query ) {
	if ( ! function_exists( 'mankai_portal_pro_push_app_url' ) ) {
		return '';
	}
	return (string) mankai_portal_pro_push_app_url( $route, $query );
}

/**
 * Canonical phone URL the offline worker uses as a cache key.
 *
 * @param array<string,scalar> $query Query arguments.
 * @return string
 */
function mankai_portal_pro_push_reminders_canonical( array $query ) {
	$keep = array( 'page' => 'mankai' );
	foreach ( array( 'conversation', 'cp_session_id', 'cp_user_id', 'cp_view_lead', 'route' ) as $key ) {
		if ( ! isset( $query[ $key ] ) ) {
			continue;
		}
		$value = (string) $query[ $key ];
		if ( '' === $value ) {
			continue;
		}
		$keep[ $key ] = $value;
	}
	ksort( $keep );
	$pairs = array();
	foreach ( $keep as $key => $value ) {
		$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
	}
	$base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php' ) : '';
	return $base . '?' . implode( '&', $pairs );
}

/**
 * Pages to save before this session or appointment.
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function mankai_portal_pro_push_reminders_refresh( $post_id ) {
	$post_id = (int) $post_id;
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		$urls = array(
			mankai_portal_pro_push_reminders_canonical(
				array(
					'route'         => 'sessions',
					'cp_session_id' => (string) $post_id,
				)
			),
		);
	} else {
		$urls = array(
			mankai_portal_pro_push_reminders_canonical(
				array(
					'route'        => 'users',
					'cp_view_lead' => (string) $post_id,
				)
			),
		);
	}
	$uid = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) : 0;
	if ( $uid ) {
		$urls[] = mankai_portal_pro_push_reminders_canonical(
			array(
				'route'      => 'users',
				'cp_user_id' => (string) $uid,
			)
		);
	}
	return $urls;
}

/**
 * Queue one reminder. Returns the job ids notify accepted.
 *
 * @param string              $event Event name.
 * @param array<string,mixed> $args  Notify arguments.
 * @return int[]
 */
function mankai_portal_pro_push_reminders_send( $event, array $args ) {
	if ( ! function_exists( 'mankai_portal_pro_push_notify' ) ) {
		return array();
	}
	$jobs = mankai_portal_pro_push_notify( $event, $args );
	return is_array( $jobs ) ? $jobs : array();
}

/**
 * Whether notify queued at least one job.
 *
 * @param int[] $jobs Job IDs.
 * @return bool
 */
function mankai_portal_pro_push_reminders_queued( array $jobs ) {
	foreach ( $jobs as $id ) {
		if ( (int) $id > 0 ) {
			return true;
		}
	}
	return false;
}

/**
 * Evening title for a count of tomorrow's rows.
 *
 * @param int $count Row count.
 * @return string
 */
function mankai_portal_pro_push_reminders_evening_title( $count ) {
	$count = (int) $count;
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		return sprintf(
			/* translators: %d: number of sessions. */
			_n( 'Tomorrow: %d session', 'Tomorrow: %d sessions', $count, 'mankai-crm' ),
			$count
		);
	}
	return sprintf(
		/* translators: %d: number of appointments. */
		_n( 'Tomorrow: %d appointment', 'Tomorrow: %d appointments', $count, 'mankai-crm' ),
		$count
	);
}

/**
 * Public evening sentence.
 *
 * @param string $time   Site time.
 * @param string $client Client name.
 * @return string
 */
function mankai_portal_pro_push_reminders_evening_body( $time, $client ) {
	return sprintf(
		/* translators: 1: time, 2: client name. */
		__( 'First at %1$s, %2$s. Open Mankai on Wi-Fi tonight to save them for offline.', 'mankai-crm' ),
		$time,
		$client
	);
}

/**
 * Evening sentence with the client name removed.
 *
 * @param string $time Site time.
 * @return string
 */
function mankai_portal_pro_push_reminders_evening_private( $time ) {
	return sprintf(
		/* translators: %s: time. */
		__( 'First at %s. Open Mankai on Wi-Fi tonight to save them for offline.', 'mankai-crm' ),
		$time
	);
}

/**
 * Public and private sentences for one upcoming row.
 *
 * @param string $client   Client name.
 * @param string $location Location, or empty.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_reminders_before_copy( $client, $location ) {
	$tap = __( 'Tap to save it for offline before you go.', 'mankai-crm' );
	if ( '' !== (string) $location ) {
		return array(
			sprintf(
				/* translators: 1: client name, 2: location, 3: instruction. */
				__( '%1$s, %2$s. %3$s', 'mankai-crm' ),
				$client,
				$location,
				$tap
			),
			sprintf(
				/* translators: 1: location, 2: instruction. */
				__( '%1$s. %2$s', 'mankai-crm' ),
				$location,
				$tap
			),
		);
	}
	return array(
		sprintf(
			/* translators: 1: client name, 2: instruction. */
			__( '%1$s. %2$s', 'mankai-crm' ),
			$client,
			$tap
		),
		$tap,
	);
}

/**
 * On the first run at or after 18:00, tell each staff member about tomorrow.
 *
 * @param DateTimeImmutable $now Site time.
 * @return void
 */
function mankai_portal_pro_push_reminders_evening( DateTimeImmutable $now ) {
	if ( '18:00' > $now->format( 'H:i' ) ) {
		return;
	}
	$rows = mankai_portal_pro_push_reminders_rows(
		mankai_portal_pro_push_reminders_ids_on( array( $now->modify( '+1 day' )->format( 'Y-m-d' ) ) )
	);
	if ( array() === $rows ) {
		return;
	}
	$day = $now->format( 'Y-m-d' );
	foreach ( mankai_portal_pro_push_reminders_due_staff( 'reminders_evening' ) as $user_id ) {
		mankai_portal_pro_push_reminders_evening_user( $user_id, $day, $rows );
	}
}

/**
 * One staff member's evening summary, once per site day.
 *
 * @param int                                                                            $user_id User ID.
 * @param string                                                                         $day     Site date Y-m-d.
 * @param array<int,array{id:int,start:DateTimeImmutable,client:string,location:string}> $rows    Tomorrow's rows.
 * @return void
 */
function mankai_portal_pro_push_reminders_evening_user( $user_id, $day, array $rows ) {
	$key = 'mankai_portal_push_evening_sent';
	if ( function_exists( 'get_user_meta' ) && (string) get_user_meta( $user_id, $key, true ) === (string) $day ) {
		return;
	}
	$first = $rows[0];
	$time  = mankai_portal_pro_push_reminders_time_label( $first['start'] );
	$jobs  = mankai_portal_pro_push_reminders_send(
		'reminder.evening',
		array(
			'title'         => mankai_portal_pro_push_reminders_evening_title( count( $rows ) ),
			'body'          => mankai_portal_pro_push_reminders_evening_body( $time, $first['client'] ),
			'body_private'  => mankai_portal_pro_push_reminders_evening_private( $time ),
			'url'           => mankai_portal_pro_push_reminders_open( '', array() ),
			'tag'           => 'evening-' . $day,
			'ttl'           => 43200,
			'recipients'    => array( (int) $user_id ),
			'include_actor' => true,
		)
	);
	if ( mankai_portal_pro_push_reminders_queued( $jobs ) && function_exists( 'update_user_meta' ) ) {
		update_user_meta( $user_id, $key, $day );
	}
}

/**
 * Remind each staff member about rows that start inside their lead window.
 *
 * @param DateTimeImmutable $now Site time.
 * @return void
 */
function mankai_portal_pro_push_reminders_before( DateTimeImmutable $now ) {
	$staff = mankai_portal_pro_push_reminders_due_staff( 'reminders_before' );
	if ( array() === $staff ) {
		return;
	}
	$end  = $now->modify( '+6 hours' );
	$days = array( $now->format( 'Y-m-d' ) );
	if ( $end->format( 'Y-m-d' ) !== $days[0] ) {
		$days[] = $end->format( 'Y-m-d' );
	}
	$rows = mankai_portal_pro_push_reminders_rows( mankai_portal_pro_push_reminders_ids_on( $days ) );
	foreach ( $staff as $user_id ) {
		mankai_portal_pro_push_reminders_before_user( $user_id, $now, $rows );
	}
}

/**
 * One staff member's before-session reminders.
 *
 * @param int                                                                            $user_id User ID.
 * @param DateTimeImmutable                                                              $now     Site time.
 * @param array<int,array{id:int,start:DateTimeImmutable,client:string,location:string}> $rows    Candidate rows.
 * @return void
 */
function mankai_portal_pro_push_reminders_before_user( $user_id, DateTimeImmutable $now, array $rows ) {
	$until  = $now->getTimestamp() + ( mankai_portal_pro_push_reminders_hours( $user_id ) * 3600 );
	$now_ts = $now->getTimestamp();
	foreach ( $rows as $row ) {
		$stamp = $row['start']->getTimestamp();
		if ( $stamp < $now_ts || $stamp > $until ) {
			continue;
		}
		mankai_portal_pro_push_reminders_before_row( (int) $user_id, $row, $now_ts );
	}
}

/**
 * Send one before-session reminder unless this start was already sent.
 *
 * @param int                                                                 $user_id User ID.
 * @param array{id:int,start:DateTimeImmutable,client:string,location:string} $row     Row.
 * @param int                                                                 $now_ts  Unix time.
 * @return void
 */
function mankai_portal_pro_push_reminders_before_row( $user_id, array $row, $now_ts ) {
	$marker = $row['start']->format( 'Y-m-d H:i' );
	$key    = '_mankai_push_before_' . (int) $user_id;
	if ( function_exists( 'get_post_meta' ) && (string) get_post_meta( $row['id'], $key, true ) === $marker ) {
		return;
	}
	$jobs = mankai_portal_pro_push_reminders_send( 'reminder.before', mankai_portal_pro_push_reminders_before_args( $user_id, $row, $now_ts ) );
	if ( mankai_portal_pro_push_reminders_queued( $jobs ) && function_exists( 'update_post_meta' ) ) {
		update_post_meta( $row['id'], $key, $marker );
	}
}

/**
 * Notify arguments for one before-session reminder.
 *
 * @param int                                                                 $user_id User ID.
 * @param array{id:int,start:DateTimeImmutable,client:string,location:string} $row     Row.
 * @param int                                                                 $now_ts  Unix time.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_reminders_before_args( $user_id, array $row, $now_ts ) {
	$copy = mankai_portal_pro_push_reminders_before_copy( $row['client'], $row['location'] );
	$ttl  = $row['start']->getTimestamp() - (int) $now_ts;
	if ( 0 > $ttl ) {
		$ttl = 0;
	}
	if ( mankai_portal_pro_push_reminders_sessions_on() ) {
		$route = 'sessions';
		$query = array( 'cp_session_id' => (int) $row['id'] );
	} else {
		$route = 'users';
		$query = array( 'cp_view_lead' => (int) $row['id'] );
	}
	return array(
		'title'         => sprintf(
			/* translators: 1: Session or Appointment, 2: time. */
			__( '%1$s at %2$s', 'mankai-crm' ),
			mankai_portal_pro_push_reminders_word(),
			mankai_portal_pro_push_reminders_time_label( $row['start'] )
		),
		'body'          => $copy[0],
		'body_private'  => $copy[1],
		'url'           => mankai_portal_pro_push_reminders_open( $route, $query ),
		'tag'           => 'before-' . (int) $row['id'],
		'urgency'       => 'high',
		'ttl'           => $ttl,
		'refresh'       => mankai_portal_pro_push_reminders_refresh( $row['id'] ),
		'recipients'    => array( (int) $user_id ),
		'include_actor' => true,
	);
}

add_action( 'init', 'mankai_portal_pro_push_reminders_schedule' );
add_action( 'mankai_portal_pro_push_reminders', 'mankai_portal_pro_push_run_reminders' );
