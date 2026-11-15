<?php
/**
 * What each staff save hands the overlap guard (schedule-guard.php): Edit
 * Session and its panels, the calendar's reschedule, the phone's quick sheet,
 * a status that books a session again, and a new session.
 *
 * Each caller has checked the request (capability, nonce, post type) before
 * it gets here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What an Edit Session form would change about the session's slot.
 *
 * Reads the posted session fields the way the save does: a date, time or status that only repeats
 * what an old form opened with is left out (stale-forms.php), and a status the session may not
 * move to is not a change.
 *
 * @param int $post_id Session post ID.
 * @return array<string,mixed> Any of date, time, duration, type_key, status.
 */
function mankai_portal_session_edit_changes_from_post( $post_id ) {
	$post_id = absint( $post_id );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the callers verify the nonce; each field read below is sanitized.
	$raw     = isset( $_POST['cp_portal_session_meta'] ) && is_array( $_POST['cp_portal_session_meta'] ) ? wp_unslash( $_POST['cp_portal_session_meta'] ) : array();
	$raw     = mankai_portal_session_keep_newer( $post_id, $raw );
	$changes = array();
	$fields  = array(
		'session_date'     => 'date',
		'session_time'     => 'time',
		'session_duration' => 'duration',
		'session_type'     => 'type_key',
		'session_status'   => 'status',
	);
	foreach ( $fields as $field => $key ) {
		if ( array_key_exists( $field, $raw ) && is_scalar( $raw[ $field ] ) ) {
			$changes[ $key ] = sanitize_text_field( (string) $raw[ $field ] );
		}
	}
	if ( isset( $changes['status'] ) && '' !== $changes['status'] ) {
		$changes['status'] = mankai_portal_normalize_session_status_slug( $changes['status'] );
		$from              = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );
		if ( ! mankai_portal_validate_session_status_transition( $from, $changes['status'] ) ) {
			unset( $changes['status'] );
		}
	}
	return $changes;
}

/**
 * Why a save changes the slot, for the sentence staff read when it collides.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $changes    The save's changes (mankai_portal_session_slot_guard()).
 * @return array{reason:string}
 */
function mankai_portal_session_change_context( $session_id, array $changes ) {
	$now  = mankai_portal_session_slot_now( $session_id );
	$next = mankai_portal_session_slot_next( $session_id, $changes );
	if ( $next['date'] !== $now['date'] || $next['time'] !== $now['time'] ) {
		return array( 'reason' => 'move' );
	}
	if ( mankai_bf_session_holds_slot( $next['status'] ) && ! mankai_bf_session_holds_slot( $now['status'] ) ) {
		return array( 'reason' => 'status' );
	}
	return array( 'reason' => $next['duration'] > $now['duration'] ? 'longer' : 'type' );
}

/**
 * One session panel's save (Session basics, Reschedule, Edit value), refused when it would collide.
 *
 * Add-ons that came with a reschedule (a longer session that needed a new time) are checked for the
 * longer length and written with the move, or not at all.
 *
 * @param int    $post_id Session post ID.
 * @param string $panel   Panel slug.
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_session_panel_guarded_save( $post_id, $panel ) {
	$post_id = absint( $post_id );
	$asked   = mankai_portal_session_panel_asks( $post_id, $panel );
	if ( is_wp_error( $asked ) ) {
		return $asked;
	}
	$addons = $asked['addons'];
	return mankai_portal_session_slot_guard(
		$post_id,
		$asked['changes'],
		static function () use ( $post_id, $addons ) {
			$result = mankai_portal_persist_session_edit_from_post( $post_id );
			mankai_portal_session_commit_pending_booking_addons_after_reschedule( $post_id, $addons );
			return $result;
		},
		$asked['context']
	);
}

/**
 * What a session panel's posted form asks of the slot: its changes, why, and the add-ons that came
 * with a reschedule (their length is put on the posted form, as the save reads it).
 *
 * @param int    $post_id Session post ID.
 * @param string $panel   Panel slug.
 * @return array{changes:array<string,mixed>,context:array<string,mixed>,addons:mixed}|WP_Error
 */
function mankai_portal_session_panel_asks( $post_id, $panel ) {
	$post_id = absint( $post_id );
	$addons  = 'reschedule' === $panel ? mankai_portal_session_reschedule_prepare_pending_addons( $post_id ) : true;
	if ( is_wp_error( $addons ) ) {
		return $addons;
	}
	$changes = mankai_portal_session_edit_changes_from_post( $post_id );
	return array(
		'changes' => $changes,
		'context' => mankai_portal_session_change_context( $post_id, $changes ),
		'addons'  => $addons,
	);
}

/**
 * Whether a save's changes would collide, without saving anything: what a screen asks before it
 * sends a form, so it can explain a collision and offer the ways out instead of an error.
 *
 * The save itself checks again under the lock; this answer is only the early one.
 *
 * @param int                 $session_id Session post ID, 0 for a new session.
 * @param array<string,mixed> $changes    As mankai_portal_session_slot_guard() takes them.
 * @param array<string,mixed> $context    reason and addons.
 * @return WP_Error|null The collision, or null when the save would go through.
 */
function mankai_portal_session_slot_would_conflict( $session_id, array $changes, array $context = array() ) {
	$session_id = absint( $session_id );
	$next       = mankai_portal_session_slot_next( $session_id, $changes );
	if ( $session_id > 0 && ! mankai_portal_session_slot_takes_more( mankai_portal_session_slot_now( $session_id ), $next ) ) {
		return null;
	}
	return mankai_portal_session_slot_conflict( $next, $context );
}

/**
 * Move a session to a new date (and start time), refused when the new time collides. The calendar's
 * reschedule and the phone's Reschedule sheets save through this. A move keeps the session's status
 * (a confirmed session stays confirmed); only a cancelled or no-show one goes back to booked.
 *
 * Add-ons posted with the move (a longer session that needed a new time) are saved with it. The
 * move is announced after the locks are let go: its listeners send email.
 *
 * @param int    $session_id Session post ID.
 * @param string $date       New date, Y-m-d.
 * @param string $time       New start time (H:i), or '' to keep it.
 * @param string $source     Where the move came from (calendar).
 * @return true|WP_Error
 */
function mankai_portal_session_guarded_move( $session_id, $date, $time, $source ) {
	$session_id = absint( $session_id );
	$addons     = mankai_portal_session_addons_posted_with_move( $session_id );
	if ( is_wp_error( $addons ) ) {
		return $addons;
	}
	$old_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	$status     = in_array( $old_status, array( '', 'cancelled', 'no_show' ), true ) ? 'booked' : $old_status;
	$changes    = array(
		'date'   => (string) $date,
		'status' => $status,
	);
	if ( '' !== (string) $time ) {
		$changes['time'] = (string) $time;
	}
	if ( $addons ) {
		$changes['duration'] = (int) $addons['duration'];
	}
	$before = mankai_portal_session_slot_guard(
		$session_id,
		$changes,
		static function () use ( $session_id, $date, $time, $addons, $status, $old_status ) {
			$before = mankai_portal_session_schedule_snapshot( $session_id );
			if ( $addons ) {
				do_action( 'mankai_portal_session_addons_apply', $session_id, $addons['type'], $addons['validation'] );
			}
			update_post_meta( $session_id, 'mankai_session_date', $date );
			if ( '' !== (string) $time ) {
				update_post_meta( $session_id, 'mankai_session_time', $time );
			}
			if ( $status !== $old_status ) {
				update_post_meta( $session_id, 'mankai_session_status', $status );
			}
			return $before;
		},
		$addons ? $addons['context'] : array( 'reason' => 'move' )
	);
	if ( is_wp_error( $before ) ) {
		return $before;
	}
	mankai_portal_session_finish_schedule_change( $session_id, $before, array( 'source' => $source ) );
	if ( $status !== $old_status ) {
		do_action( 'mankai_portal_session_status_changed', $session_id, $status );
	}
	return true;
}

/**
 * Set a session's status. A cancelled or no-show session goes back on the calendar only while its
 * time is still free; every other change is written as before. The caller announces the change.
 *
 * @param int    $session_id Session post ID.
 * @param string $status     The new status.
 * @return true|WP_Error
 */
function mankai_portal_session_set_status_guarded( $session_id, $status ) {
	$session_id = absint( $session_id );
	return mankai_portal_session_slot_guard(
		$session_id,
		array( 'status' => (string) $status ),
		static function () use ( $session_id, $status ) {
			update_post_meta( $session_id, 'mankai_session_status', $status );
			return true;
		},
		array( 'reason' => 'status' )
	);
}

/**
 * Change a session's status on its own, the one way every staff status control does: the move must be allowed
 * (the transition table), the new status is written under the overlap guard (a cancelled or no-show session is
 * booked again only while its time is free), and the change is announced, which is what emails the client and
 * starts the workflows. The session page's manage popup and Today's Tasks both save through this, so neither can
 * skip the guard.
 *
 * The caller has checked the request (capability, nonce) and that the post is a session.
 *
 * @param int    $session_id Session post ID.
 * @param string $status     The new status (any slug or alias).
 * @return array{status:string,old:string,label:string}|WP_Error An error with code `transition` when the move is not allowed, or the collision.
 */
function mankai_portal_session_change_status_guarded( $session_id, $status ) {
	$session_id = absint( $session_id );
	$new_status = mankai_portal_normalize_session_status_slug( sanitize_key( (string) $status ) );
	$old_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	if ( ! mankai_portal_validate_session_status_transition( $old_status, $new_status ) ) {
		return new WP_Error( 'transition', __( 'Invalid status or transition.', 'mankai-crm' ) );
	}
	$set = mankai_portal_session_set_status_guarded( $session_id, $new_status );
	if ( is_wp_error( $set ) ) {
		return $set;
	}
	if ( $new_status !== $old_status ) {
		do_action( 'mankai_portal_session_status_changed', $session_id, $new_status );
	}
	return array(
		'status' => $new_status,
		'old'    => $old_status,
		'label'  => mankai_get_session_status_label( $new_status ),
	);
}

/**
 * The phone's quick sheet: move the date (the start time stays) and set the status, as one save.
 *
 * @param int    $session_id Session post ID.
 * @param string $date       New date (Y-m-d), or '' to leave it.
 * @param string $status     New status, or '' to leave it.
 * @param string $old_status The status the session has.
 * @return bool|WP_Error Whether the status change was refused as not allowed, or the collision.
 */
function mankai_portal_session_quick_sheet_save( $session_id, $date, $status, $old_status ) {
	$session_id = absint( $session_id );
	$new_status = '' !== (string) $status ? mankai_portal_normalize_session_status_slug( $status ) : '';
	$rejected   = '' !== $new_status && ! mankai_portal_validate_session_status_transition( $old_status, $new_status );
	$changes    = array();
	if ( '' !== (string) $date ) {
		$changes['date'] = (string) $date;
	}
	if ( '' !== $new_status && ! $rejected ) {
		$changes['status'] = $new_status;
	}
	$before = mankai_portal_session_slot_guard(
		$session_id,
		$changes,
		static function () use ( $session_id, $changes ) {
			$before = mankai_portal_session_schedule_snapshot( $session_id );
			if ( isset( $changes['date'] ) ) {
				update_post_meta( $session_id, 'mankai_session_date', $changes['date'] );
			}
			if ( isset( $changes['status'] ) ) {
				update_post_meta( $session_id, 'mankai_session_status', $changes['status'] );
			}
			return $before;
		},
		mankai_portal_session_change_context( $session_id, $changes )
	);
	if ( is_wp_error( $before ) ) {
		return $before;
	}
	if ( isset( $changes['date'] ) ) {
		mankai_portal_session_finish_schedule_change( $session_id, $before, array( 'source' => 'mobile' ) );
	}
	// The announcement the desktop status pill makes: workflows, the activity log and Messages hang off it.
	if ( isset( $changes['status'] ) && $changes['status'] !== $old_status ) {
		do_action( 'mankai_portal_session_status_changed', $session_id, $changes['status'] );
	}
	return $rejected;
}

/**
 * What a new session's form would put on the calendar. A session with a type and no length gets the
 * type's length, so it takes the time the picker showed for it.
 *
 * @param array<string,mixed> $raw The form's session fields, unslashed; `session_duration` is filled in when missing.
 * @return array<string,mixed> date, time, duration, type_key, client_user_id.
 */
function mankai_portal_session_new_changes( array &$raw ) {
	$type = sanitize_key( (string) ( $raw['session_type'] ?? '' ) );
	if ( '' !== $type && absint( $raw['session_duration'] ?? 0 ) < 1 ) {
		$raw['session_duration'] = (string) mankai_cal_session_type_default_duration( $type );
	}
	return array(
		'date'           => sanitize_text_field( (string) ( $raw['session_date'] ?? '' ) ),
		'time'           => sanitize_text_field( (string) ( $raw['session_time'] ?? '' ) ),
		'duration'       => absint( $raw['session_duration'] ?? 0 ),
		'type_key'       => $type,
		'status'         => sanitize_key( (string) ( $raw['session_status'] ?? 'booked' ) ),
		'client_user_id' => absint( $raw['client_user_id'] ?? 0 ),
	);
}

/**
 * Take the locks for a new session and check its time, for a save too long to hand over as one
 * function. The caller writes the session and then calls mankai_portal_session_slot_end().
 *
 * @param array<string,mixed> $changes mankai_portal_session_new_changes().
 * @return array<string,mixed>|WP_Error What mankai_portal_session_slot_end() takes, or the refusal with nothing locked.
 */
function mankai_portal_session_slot_begin_new( array $changes ) {
	$next = mankai_portal_session_slot_next( 0, $changes );
	$want = mankai_portal_session_slot_want( $next );
	if ( null === $want ) {
		return array( 'dates' => array() );
	}
	$dates = mankai_cal_slot_lock_dates( $want );
	if ( ! mankai_cal_slot_lock( $dates ) ) {
		return new WP_Error( 'slot_busy', __( 'That day is being saved by someone else right now. Try again in a moment.', 'mankai-crm' ), array( 'code' => 'slot_busy' ) );
	}
	$conflict = mankai_portal_session_slot_conflict( $next, array( 'reason' => 'new' ), true );
	if ( null !== $conflict ) {
		mankai_cal_slot_unlock( $dates );
		return $conflict;
	}
	return array( 'dates' => $dates );
}

/**
 * Let go of what mankai_portal_session_slot_begin_new() locked, once the session is written.
 *
 * @param array<string,mixed> $held Its return.
 * @return void
 */
function mankai_portal_session_slot_end( array $held ) {
	if ( ! empty( $held['dates'] ) ) {
		mankai_cal_slot_unlock( (array) $held['dates'] );
	}
}

/**
 * The same for a session nobody is there to answer for (an accepted quote becoming a session): when
 * its time is taken it is made without a date and time, and keeps what it asked for
 * (`_mankai_slot_wanted`) so the session page can tell staff why it needs one (overlap-notice.php).
 *
 * @param array<string,mixed> $fields The new session's meta: session_date, session_time, session_duration, session_type,
 *                                    client_user_id. The date and time are taken out when the time is not free.
 * @return array<string,mixed> What mankai_portal_session_slot_end() takes once the session is written.
 */
function mankai_portal_session_slot_begin_or_unschedule( array &$fields ) {
	$changes = array(
		'date'           => (string) ( $fields['session_date'] ?? '' ),
		'time'           => (string) ( $fields['session_time'] ?? '' ),
		'duration'       => absint( $fields['session_duration'] ?? 0 ),
		'type_key'       => sanitize_key( (string) ( $fields['session_type'] ?? '' ) ),
		'client_user_id' => absint( $fields['client_user_id'] ?? 0 ),
	);
	$held    = mankai_portal_session_slot_begin_new( $changes );
	if ( ! is_wp_error( $held ) ) {
		return $held;
	}
	$taken                     = $held->get_error_data();
	$fields['_mankai_slot_wanted'] = array(
		'date'  => $changes['date'],
		'time'  => $changes['time'],
		'other' => is_array( $taken ) && isset( $taken['conflict']['label'] ) ? (string) $taken['conflict']['label'] : '',
		'kind'  => is_array( $taken ) && isset( $taken['conflict']['kind'] ) ? (string) $taken['conflict']['kind'] : '',
	);
	unset( $fields['session_date'], $fields['session_time'] );
	return array( 'dates' => array() );
}

/**
 * Give a new session its code (the first letters of its type, the year, its number) when it has none.
 *
 * @param int    $post_id  Session post ID.
 * @param string $type_key Session type key, or ''.
 * @return void
 */
function mankai_portal_session_write_code( $post_id, $type_key ) {
	if ( get_post_meta( $post_id, 'mankai_session_code', true ) ) {
		return;
	}
	$prefix = strtoupper( substr( '' !== (string) $type_key ? (string) $type_key : 'ses', 0, 3 ) );
	update_post_meta( $post_id, 'mankai_session_code', ( '' !== $prefix ? $prefix : 'SES' ) . '-' . wp_date( 'Y' ) . '-' . str_pad( (string) $post_id, 3, '0', STR_PAD_LEFT ) );
}

/**
 * The Add session form's refusal: back to where the form was with the message kept for that screen,
 * or on its own page with a way back.
 *
 * @param WP_Error $refusal The collision.
 * @return void
 */
function mankai_portal_session_new_refused( $refusal ) {
	mankai_portal_session_slot_refusal_remember( $refusal );
	mankai_portal_maybe_redirect_mkportal( array( 'cp_slot_refused' => '1' ) );
	wp_die( esc_html( $refusal->get_error_message() ), '', array( 'back_link' => true ) );
}

/**
 * Keep a refusal for the screen a form's redirect lands on (two minutes, this user only).
 *
 * @param WP_Error $refusal The collision.
 * @return void
 */
function mankai_portal_session_slot_refusal_remember( $refusal ) {
	set_transient( 'mankai_slot_refused_' . get_current_user_id(), mankai_portal_session_slot_error_payload( $refusal ), 2 * MINUTE_IN_SECONDS );
}

/**
 * The refusal kept for this screen, once.
 *
 * @return array<string,mixed> Empty when there is none.
 */
function mankai_portal_session_slot_refusal_take() {
	$key  = 'mankai_slot_refused_' . get_current_user_id();
	$kept = get_transient( $key );
	if ( ! is_array( $kept ) || empty( $kept['message'] ) ) {
		return array();
	}
	delete_transient( $key );
	return $kept;
}

/**
 * Where a refused phone form lands: the same screen, told to show the refusal it kept.
 *
 * @param WP_Error $refusal The collision.
 * @return array<string,string>
 */
function mankai_portal_session_slot_refused_redirect_args( $refusal ) {
	mankai_portal_session_slot_refusal_remember( $refusal );
	return array( 'cp_slot_refused' => '1' );
}
