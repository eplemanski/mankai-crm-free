<?php
/**
 * Staff forms opened before a change: the newer value stays.
 *
 * Edit Session, its reschedule panel and the phone's quick sheet post the
 * date, start time and status they were opened with, changed or not. With
 * an add-on, a client can move or cancel the session while such a form is open, and
 * saving a note on it would quietly undo that: the session back on its old
 * date (the client emailed a "rescheduled" message to it, their move used
 * up), or a cancelled session booked again.
 *
 * So these forms also post the values they opened with (`<field>_loaded`),
 * and a field that only repeats its opening value is left out of the save
 * once the session has changed since. Whatever staff changed is written as
 * always, and a form that doesn't send its opening values is saved exactly as
 * before. The date and start time count as one: changing either writes both.
 *
 * A left-out field is never silent. Staff who deliberately pick the value the
 * old form shows (re-selecting "Booked" to undo a client's cancellation, say)
 * look exactly like staff who left it alone, so the protection stays and every
 * save path says what happened: Edit Session's save (an error toast over the
 * refreshed view), its reschedule panel (an error, nothing written), the
 * no-JS fallback (an error banner on the session) and the phone's quick sheet
 * (an error toast). After a reload the form shows the new value, and picking
 * the old one again is then a change like any other.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The hidden date and start time fields of Edit Session and its reschedule
 * panel (#cp-se-date and #cp-se-time, which the slot picker fills in), and a
 * copy of each as the form opened with it.
 *
 * @param mixed $date The stored date.
 * @param mixed $time The stored start time.
 * @return void
 */
function mankai_portal_session_schedule_form_fields( $date, $time ) {
	$values = array(
		'date' => (string) $date,
		'time' => (string) $time,
	);
	foreach ( $values as $part => $value ) {
		echo '<input type="hidden" id="cp-se-' . esc_attr( $part ) . '" name="cp_portal_session_meta[session_' . esc_attr( $part ) . ']" value="' . esc_attr( $value ) . '" />';
	}
	foreach ( $values as $part => $value ) {
		echo '<input type="hidden" name="cp_portal_session_meta[session_' . esc_attr( $part ) . '_loaded]" value="' . esc_attr( $value ) . '" />';
	}
}

/**
 * Leave out of an Edit Session save the date, time and status that only
 * repeat what the form opened with, when the session has changed since.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $raw        The form's session fields, unslashed.
 * @param bool                $dropped    Out: true when the date, time or status was left out because the session changed since the form opened.
 * @return array<string,mixed> $raw without the opening values and without the fields that only repeat them.
 */
function mankai_portal_session_keep_newer( $session_id, array $raw, &$dropped = false ) {
	$dropped = false;
	$text    = static function ( $key, $fallback = '' ) use ( $raw ) {
		if ( ! array_key_exists( $key, $raw ) ) {
			return $fallback;
		}
		return is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
	};

	$schedule_sent = array_key_exists( 'session_date_loaded', $raw ) || array_key_exists( 'session_time_loaded', $raw );
	$status_sent   = array_key_exists( 'session_status_loaded', $raw );
	unset( $raw['session_date_loaded'], $raw['session_time_loaded'], $raw['session_status_loaded'] );

	if ( $schedule_sent ) {
		$opened = mankai_portal_session_schedule_normalize( $text( 'session_date_loaded' ), $text( 'session_time_loaded' ) );
		$posted = mankai_portal_session_schedule_normalize( $text( 'session_date', $opened['session_date'] ), $text( 'session_time', $opened['session_time'] ) );
		if ( ! mankai_portal_session_schedule_differs( $posted, $opened )
			&& mankai_portal_session_schedule_differs( $opened, mankai_portal_session_schedule_snapshot( $session_id ) ) ) {
			unset( $raw['session_date'], $raw['session_time'] );
			$dropped = true;
		}
	}
	$status = $text( 'session_status' );
	if ( $status_sent && '' !== $status && '' === mankai_portal_session_status_to_write( $session_id, $status, $text( 'session_status_loaded' ) ) ) {
		unset( $raw['session_status'] );
		$dropped = true;
	}
	return $raw;
}

/**
 * Whether a form's posted date, time or status would be left out as stale
 * ({@see mankai_portal_session_keep_newer()}). For a form whose only job is that
 * change (the reschedule panel): it refuses the whole save instead of writing
 * the rest, so a length or add-ons meant for the old slot never land on the
 * new one.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $raw        The form's session fields, unslashed.
 * @return bool
 */
function mankai_portal_session_form_is_stale( $session_id, array $raw ) {
	mankai_portal_session_keep_newer( $session_id, $raw, $dropped );
	return $dropped;
}

/**
 * What staff read when a save left out the date, time or status because the
 * session changed after their form opened. It never claims the rest failed:
 * whatever else they changed was saved.
 *
 * @return string
 */
function mankai_portal_session_stale_drop_message() {
	return __( 'This session changed after you opened it (the client may have moved or cancelled it), so the old date, time or status on your form was not saved. Reload the page and try again.', 'mankai-crm' );
}

/**
 * What mankai_portal_persist_session_edit_from_post() returns: an empty notice,
 * or, when mankai_portal_session_keep_newer() left something out, the message
 * with how to show it (`notice_variant`, `notice_title`, read by the
 * workspace save) and `stale` (read by the reschedule panel and the no-JS
 * fallback).
 *
 * @param bool $dropped Whether the save left out a date, time or status.
 * @return array{notice:string,notice_variant?:string,notice_title?:string,stale?:bool}
 */
function mankai_portal_session_edit_save_result( $dropped ) {
	if ( ! $dropped ) {
		return array( 'notice' => '' );
	}
	return array(
		'notice'         => mankai_portal_session_stale_drop_message(),
		'notice_variant' => 'error',
		'notice_title'   => __( 'Date or status not saved', 'mankai-crm' ),
		'stale'          => true,
	);
}

/**
 * Where the phone's quick sheet lands: saved, a status change the current
 * status doesn't allow (`status`), or a date or status left out because the
 * session changed after the sheet opened (`stale`, which explains a refused
 * status too: the reload shows why).
 *
 * @param bool $status_rejected The status transition was refused.
 * @param bool $stale           The date or status was left out (see above).
 * @return array<string,string>
 */
function mankai_portal_session_quick_sheet_redirect_args( $status_rejected, $stale ) {
	if ( $stale ) {
		return array( 'cp_session_quick_error' => 'stale' );
	}
	return $status_rejected ? array( 'cp_session_quick_error' => 'status' ) : array( 'cp_session_quick_saved' => '1' );
}

/**
 * The date the phone's quick sheet writes: the posted date as Y-m-d, or ''
 * when it only repeats the date the sheet opened with and the session has
 * moved to another date since.
 *
 * @param int         $session_id Session post ID.
 * @param string      $posted     The posted date.
 * @param string|null $loaded     The date the sheet opened with; null when the form didn't send it.
 * @param bool        $dropped    Out: true when the date was left out because the session had moved since the sheet opened.
 * @return string Y-m-d or ''.
 */
function mankai_portal_session_schedule_date_to_write( $session_id, $posted, $loaded = null, &$dropped = false ) {
	$dropped = false;
	$posted  = (string) $posted;
	$date    = function_exists( 'mankai_cal_normalize_stored_date_ymd' )
		? mankai_cal_normalize_stored_date_ymd( $posted )
		: ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $posted ) ? $posted : '' );
	if ( null === $loaded || '' === $date ) {
		return $date;
	}
	$opened = mankai_portal_session_schedule_normalize( $loaded, '' )['session_date'];
	$now    = mankai_portal_session_schedule_snapshot( $session_id )['session_date'];
	if ( $date === $opened && $opened !== $now ) {
		$dropped = true;
		return '';
	}
	return $date;
}

/**
 * The status a staff form writes: the posted status, or '' when it only
 * repeats the status the form opened with and the session's status has
 * changed since (a client cancelled it online, say).
 *
 * @param int         $session_id Session post ID.
 * @param string      $posted     The posted status.
 * @param string|null $loaded     The status the form opened with; null when the form didn't send it.
 * @param bool        $dropped    Out: true when the status was left out because it had changed since the form opened.
 * @return string
 */
function mankai_portal_session_status_to_write( $session_id, $posted, $loaded = null, &$dropped = false ) {
	$dropped = false;
	$posted  = (string) $posted;
	if ( null === $loaded || '' === $posted ) {
		return $posted;
	}
	$shown  = static function ( $status ) {
		return function_exists( 'mankai_portal_session_status_display_slug' ) ? mankai_portal_session_status_display_slug( (string) $status ) : sanitize_key( (string) $status );
	};
	$opened = $shown( $loaded );
	$now    = $shown( get_post_meta( absint( $session_id ), 'mankai_session_status', true ) );
	if ( $shown( $posted ) === $opened && $opened !== $now ) {
		$dropped = true;
		return '';
	}
	return $posted;
}
