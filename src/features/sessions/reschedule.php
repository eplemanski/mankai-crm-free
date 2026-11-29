<?php
/**
 * Moving a session to a new date or start time: the one place that writes a
 * move and announces it.
 *
 * Staff move sessions from three screens (Edit Session and its reschedule
 * panel, the phone's quick sheet, the calendar's reschedule panel) and, with
 * an add-on, clients move their own from the portal. Every one of them ends here, so
 * each move:
 * - re-arms the "days before session" workflow reminders when the date changed
 *   (they are sent once per workflow per session, so a moved session would
 *   otherwise never get its reminder again);
 * - counts one more change of the session's calendar event: the SEQUENCE the
 *   client's "Add to calendar" file sends with its stable UID, so a calendar
 *   app updates the event instead of adding a second one;
 * - keeps the date the session was first booked for (`_mankai_original_session_date`);
 * - fires `mankai_portal_session_rescheduled`.
 *
 * Nothing here checks that the new time is free. Staff may overlap sessions on
 * purpose, and the client path checks the slot before it calls in.
 *
 * A staff form opened before the session moved doesn't move it back when
 * saved: see stale-forms.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A session's date and start time, the way a move compares them: the date as
 * a civil Y-m-d, the time as stored.
 *
 * @param int $session_id Session post ID.
 * @return array{session_date:string,session_time:string}
 */
function mankai_portal_session_schedule_snapshot( $session_id ) {
	$session_id = absint( $session_id );
	return mankai_portal_session_schedule_normalize( get_post_meta( $session_id, 'mankai_session_date', true ), get_post_meta( $session_id, 'mankai_session_time', true ) );
}

/**
 * A date and start time in the shape of a snapshot, however they were written.
 *
 * @param mixed $date Date as stored or posted.
 * @param mixed $time Start time as stored or posted.
 * @return array{session_date:string,session_time:string}
 */
function mankai_portal_session_schedule_normalize( $date, $time ) {
	return array(
		'session_date' => function_exists( 'mankai_cal_normalize_stored_date_ymd' ) ? mankai_cal_normalize_stored_date_ymd( $date ) : trim( (string) $date ),
		'session_time' => trim( (string) $time ),
	);
}

/**
 * A stored start time as HH:MM, so "9:00" and "09:00:00" compare equal.
 *
 * @param mixed $time Stored time.
 * @return string HH:MM, the trimmed value when it is not a clock time, or ''.
 */
function mankai_portal_session_schedule_time_hhmm( $time ) {
	$time = trim( (string) $time );
	if ( '' === $time ) {
		return '';
	}
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $time, $m ) ) {
		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}
	return $time;
}

/**
 * Whether two snapshots name a different date or start time.
 *
 * @param array<string,string> $before mankai_portal_session_schedule_snapshot() before.
 * @param array<string,string> $after  The same, after.
 * @return bool
 */
function mankai_portal_session_schedule_differs( array $before, array $after ) {
	if ( (string) ( $before['session_date'] ?? '' ) !== (string) ( $after['session_date'] ?? '' ) ) {
		return true;
	}
	return mankai_portal_session_schedule_time_hhmm( $before['session_time'] ?? '' ) !== mankai_portal_session_schedule_time_hhmm( $after['session_time'] ?? '' );
}

/**
 * Move a session: write its new date (and start time, when one is given), then
 * record and announce the move if it changed anything.
 *
 * The caller has checked the request and, where it matters, that the slot is
 * free; this writes what it is given. An empty $time keeps the stored start time.
 *
 * @param int                 $session_id Session post ID.
 * @param string              $date       New date (Y-m-d).
 * @param string              $time       New start time (H:i), or '' to keep it.
 * @param array<string,mixed> $args       actor (staff|client, default staff), source (edit|mobile|calendar|portal), user_id.
 * @return array{changed:bool,before:array<string,string>,after:array<string,string>}
 */
function mankai_portal_session_apply_schedule_change( $session_id, $date, $time = '', array $args = array() ) {
	$session_id = absint( $session_id );
	$before     = mankai_portal_session_schedule_snapshot( $session_id );
	// Dates and times carry no backslashes, so these values need no wp_slash().
	update_post_meta( $session_id, 'mankai_session_date', $date );
	if ( '' !== (string) $time ) {
		update_post_meta( $session_id, 'mankai_session_time', $time );
	}
	return mankai_portal_session_finish_schedule_change( $session_id, $before, $args );
}

/**
 * After a session's date or time meta was written: compare with the snapshot
 * taken before, and when the session moved, record the move and announce it.
 *
 * Edit Session writes the date and time with the rest of its fields, so it
 * calls this directly; everything else goes through
 * mankai_portal_session_apply_schedule_change().
 *
 * @param int                  $session_id Session post ID.
 * @param array<string,string> $before     mankai_portal_session_schedule_snapshot() taken before the write.
 * @param array<string,mixed>  $args       See mankai_portal_session_apply_schedule_change().
 * @return array{changed:bool,before:array<string,string>,after:array<string,string>}
 */
function mankai_portal_session_finish_schedule_change( $session_id, array $before, array $args = array() ) {
	$session_id = absint( $session_id );
	$after      = mankai_portal_session_schedule_snapshot( $session_id );
	$result     = array(
		'changed' => false,
		'before'  => $before,
		'after'   => $after,
	);
	if ( $session_id < 1 || ! mankai_portal_session_schedule_differs( $before, $after ) ) {
		return $result;
	}

	mankai_portal_session_schedule_record_move( $session_id, $before, $after );

	/**
	 * Fires after a session's date or start time changed.
	 *
	 * @param int                  $session_id Session post ID.
	 * @param array<string,string> $before     session_date (Y-m-d or '') and session_time (as stored) before the move.
	 * @param array<string,string> $after      The same, after it.
	 * @param array<string,mixed>  $context    actor (staff|client), user_id, source (edit|mobile|calendar|portal).
	 */
	do_action( 'mankai_portal_session_rescheduled', $session_id, $before, $after, mankai_portal_session_schedule_change_context( $args ) );

	$result['changed'] = true;
	return $result;
}

/**
 * Who moved the session and from where, for the reschedule hook's listeners.
 *
 * @param array<string,mixed> $args See mankai_portal_session_apply_schedule_change().
 * @return array{actor:string,user_id:int,source:string}
 */
function mankai_portal_session_schedule_change_context( array $args ) {
	return array(
		'actor'   => ( isset( $args['actor'] ) && 'client' === $args['actor'] ) ? 'client' : 'staff',
		'user_id' => isset( $args['user_id'] ) ? absint( $args['user_id'] ) : absint( get_current_user_id() ),
		'source'  => sanitize_key( (string) ( $args['source'] ?? '' ) ),
	);
}

/**
 * What every move records: one more calendar event change, the date the
 * session was first booked for (on its first move), and the re-armed date
 * reminders when the date changed.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string,string> $before     Snapshot before the move.
 * @param array<string,string> $after      Snapshot after it.
 * @return void
 */
function mankai_portal_session_schedule_record_move( $session_id, array $before, array $after ) {
	$session_id = absint( $session_id );
	update_post_meta( $session_id, '_mankai_schedule_sequence', mankai_portal_session_schedule_sequence( $session_id ) + 1 );

	$from = (string) ( $before['session_date'] ?? '' );
	$to   = (string) ( $after['session_date'] ?? '' );
	if ( '' !== $from && '' === (string) get_post_meta( $session_id, '_mankai_original_session_date', true ) ) {
		update_post_meta( $session_id, '_mankai_original_session_date', $from );
	}

	if ( $from !== $to ) {
		mankai_portal_session_rearm_date_reminders( $session_id );
	}
}

/**
 * How many times the session's date or time changed: the SEQUENCE of its
 * calendar event.
 *
 * @param int $session_id Session post ID.
 * @return int
 */
function mankai_portal_session_schedule_sequence( $session_id ) {
	return absint( get_post_meta( absint( $session_id ), '_mankai_schedule_sequence', true ) );
}

/**
 * Let the "days before session" workflows remind this session again, for its
 * new date.
 *
 * The workflow engine sends a scheduled workflow once per session and marks it
 * with `_mankai_auto_trigger_<workflow id>` (engine.php). Only the workflows that
 * count days before the session date lose that mark: "days after booking" and
 * "days after delivery" do not move with the session, and a reminder counted
 * from the delivery date stays sent.
 *
 * @param int $session_id Session post ID.
 * @return int How many reminders were re-armed.
 */
function mankai_portal_session_rearm_date_reminders( $session_id ) {
	$session_id = absint( $session_id );
	$rearmed    = 0;
	foreach ( mankai_portal_session_date_reminder_workflow_ids() as $workflow_id ) {
		if ( delete_post_meta( $session_id, '_mankai_auto_trigger_' . $workflow_id ) ) {
			++$rearmed;
		}
	}
	return $rearmed;
}

/**
 * IDs of the workflows that remind a set number of days before the session date.
 *
 * @return string[]
 */
function mankai_portal_session_date_reminder_workflow_ids() {
	if ( ! function_exists( 'mankai_portal_wf_get_all' ) || ! function_exists( 'mankai_portal_automation_get_workflow_trigger_type' ) || ! function_exists( 'mankai_portal_automation_get_workflow_trigger_config' ) ) {
		return array();
	}
	$ids = array();
	foreach ( (array) mankai_portal_wf_get_all() as $workflow ) {
		if ( ! is_array( $workflow ) || '' === (string) ( $workflow['id'] ?? '' ) ) {
			continue;
		}
		if ( 'days_before_session' !== mankai_portal_automation_get_workflow_trigger_type( $workflow ) ) {
			continue;
		}
		$config = mankai_portal_automation_get_workflow_trigger_config( $workflow );
		$field  = sanitize_key( (string) ( is_array( $config ) ? ( $config['date_field'] ?? '' ) : '' ) );
		if ( '' !== $field && 'session_date' !== $field ) {
			continue;
		}
		$ids[] = (string) $workflow['id'];
	}
	return $ids;
}
