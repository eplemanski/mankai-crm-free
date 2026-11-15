<?php
/**
 * The "are you sure" for a session status the client hears about: Shoot completed, Delivered, No-show and
 * Cancelled always, and Booked or Payment pending when that change emails the client.
 *
 * Changing a session to one of them tells the client. The Session status change email (a cancel sends the
 * Cancellation email instead) goes to the session's client when that email is on and the client has an address
 * (mankai-crm-email-events.php, mankai_portal_email_events_maybe_send_session_status_change() and
 * ..._booking_canceled()), and the client's portal shows the new status. Workflows that start on a status change
 * run too. A change on an appointment (a lead's call) reaches no client. The words say which of this will really
 * happen for the session in front of the studio, so it never agrees to something that is not going to happen, or
 * misses something that is. An outcome (Shoot completed, No-show) on a session whose day has not come yet says
 * the date and asks whether to mark it anyway.
 *
 * Used by the computer's session page status pill (assets/js/session-status-picker.js, through
 * mankai_portal_session_change_status_confirmed()), the phone's Coming up Actions sheet (dashboard/today.php)
 * and session page Quick edit sheet (sessions/detail.php), whose dialog is the app's own (mankaiPortalDialog.confirm,
 * the data-cp-confirm pattern), and by Today's Tasks on the computer and the phone (shell/minibrain-previews.php).
 * It lives with the sessions so the free build has it too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The statuses the phone and the session page ask about before they save them, and what each confirm says apart
 * from the session. `emailed` marks a status that is only asked about when the change emails the client (Booked
 * and Payment pending are bookkeeping otherwise); `after_day` an outcome that cannot have happened before the
 * session's day, so a session still in the future says its date first.
 *
 * @return array<string,array{title:string,ok:string,cancel:string,danger:bool,event:string,check:string,emailed:bool,after_day:bool}>
 */
function mankai_mobile_status_confirm_kinds() {
	$kinds = array(
		'payment_pending' => array(
			'title'   => __( 'Mark payment pending?', 'mankai-crm' ),
			'ok'      => __( 'Mark payment pending', 'mankai-crm' ),
			'emailed' => true,
		),
		'booked'          => array(
			'title'   => __( 'Mark booked?', 'mankai-crm' ),
			'ok'      => __( 'Mark booked', 'mankai-crm' ),
			'emailed' => true,
		),
		'shoot_completed' => array(
			'title'     => __( 'Mark completed?', 'mankai-crm' ),
			'ok'        => __( 'Mark completed', 'mankai-crm' ),
			'check'     => __( 'Only continue if it really took place.', 'mankai-crm' ),
			'after_day' => true,
		),
		'delivered'       => array(
			'title' => __( 'Mark delivered?', 'mankai-crm' ),
			'ok'    => __( 'Mark delivered', 'mankai-crm' ),
			'check' => __( 'Only continue if the work has really been delivered.', 'mankai-crm' ),
		),
		'no_show'         => array(
			'title'     => __( 'Mark no-show?', 'mankai-crm' ),
			'ok'        => __( 'Mark no-show', 'mankai-crm' ),
			'danger'    => true,
			'check'     => __( 'Only continue if the client really did not come.', 'mankai-crm' ),
			'after_day' => true,
		),
		'cancelled'       => array(
			'title'  => __( 'Cancel this session?', 'mankai-crm' ),
			'ok'     => __( 'Cancel session', 'mankai-crm' ),
			'cancel' => __( 'Go back', 'mankai-crm' ),
			'danger' => true,
			'event'  => 'booking_canceled',
			'check'  => __( 'Only continue if you mean to cancel it.', 'mankai-crm' ),
		),
	);
	$plain = array(
		'cancel'    => __( 'Cancel', 'mankai-crm' ),
		'danger'    => false,
		'event'     => 'session_status_change',
		'check'     => '',
		'emailed'   => false,
		'after_day' => false,
	);
	foreach ( $kinds as $slug => $kind ) {
		$kinds[ $slug ] = array_merge( $plain, $kind );
	}
	return $kinds;
}

/**
 * Whether one of the client emails is switched on.
 *
 * @param string $event_key Email event key.
 * @return bool
 */
function mankai_mobile_status_confirm_email_is_on( $event_key ) {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		return false;
	}
	$config = mankai_portal_email_events_get_event_config( $event_key );
	return ! empty( $config['enabled'] );
}

/**
 * Whether a workflow that starts on a session status change is on (its own conditions decide what it then does).
 * Asked once a request.
 *
 * @return bool
 */
function mankai_mobile_status_confirm_workflows_listen() {
	static $listen = null;
	if ( null === $listen ) {
		$listen = false;
		if ( function_exists( 'mankai_portal_automation_match_workflows' ) ) {
			foreach ( (array) mankai_portal_automation_match_workflows( 'session_status_changed' ) as $workflow ) {
				$scope = (string) ( $workflow['scope'] ?? 'both' );
				if ( ! function_exists( 'mankai_portal_wf_scope_runs_entity' ) || mankai_portal_wf_scope_runs_entity( $scope, 'session' ) ) {
					$listen = true;
					break;
				}
			}
		}
	}
	return $listen;
}

/**
 * Who a status change on a session would reach: its title, its client and whether that client can be emailed.
 * The recipient rule is the sender's own (mankai_portal_email_events_session_mail_context()). Asked once for each
 * session in a request.
 *
 * @param int $session_id Session post ID.
 * @return array{title:string,has_client:bool,client:string,mailable:bool,held:bool,status:string,date:string,pay_wait:bool}
 */
function mankai_mobile_status_confirm_facts( $session_id ) {
	static $cache = array();

	$session_id = absint( $session_id );
	if ( isset( $cache[ $session_id ] ) ) {
		return $cache[ $session_id ];
	}
	$title   = (string) get_post_field( 'post_title', $session_id, 'raw' );
	$title   = function_exists( 'mankai_mail_plain_text' ) ? mankai_mail_plain_text( $title ) : wp_strip_all_tags( wp_specialchars_decode( $title, ENT_QUOTES ) );
	$user_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$user    = $user_id ? get_userdata( $user_id ) : false;
	if ( function_exists( 'mankai_portal_email_events_session_mail_context' ) ) {
		$mailable = null !== mankai_portal_email_events_session_mail_context( $session_id );
	} else {
		$mailable = $user && is_email( (string) $user->user_email );
	}
	// A guest's booking waits under a placeholder account until the client confirms it: an email to it is held back, never sent.
	$held                 = $user && function_exists( 'mankai_portal_email_recipient_is_held' ) && mankai_portal_email_recipient_is_held( $user, (string) $user->user_email, 'session_status_change' );
	$status               = (string) get_post_meta( $session_id, 'mankai_session_status', true );
	$cache[ $session_id ] = array(
		'title'      => $title,
		'has_client' => (bool) $user,
		'client'     => $user && '' !== trim( (string) $user->display_name ) ? trim( (string) $user->display_name ) : __( 'The client', 'mankai-crm' ),
		'mailable'   => (bool) $mailable && ! $held,
		'held'       => (bool) $held,
		'status'     => function_exists( 'mankai_portal_session_status_display_slug' ) ? mankai_portal_session_status_display_slug( $status ) : sanitize_key( $status ),
		'date'       => (string) get_post_meta( $session_id, 'mankai_session_date', true ),
		// A booking that waits for its payment is not emailed that it waits (..._maybe_send_session_status_change()).
		'pay_wait'   => (bool) get_post_meta( $session_id, 'mankai_payment_pending', true ),
	);
	return $cache[ $session_id ];
}

/**
 * Whether a change to this status emails the client: there is a client the sender can reach, the email is on,
 * and it is not the payment wait a booking starts in.
 *
 * @param string              $slug  Status slug.
 * @param array<string,mixed> $words The status's words (mankai_mobile_status_confirm_kinds()).
 * @param array<string,mixed> $facts The session's facts (mankai_mobile_status_confirm_facts()).
 * @return bool
 */
function mankai_mobile_status_confirm_emails( $slug, array $words, array $facts ) {
	if ( ! $facts['has_client'] || ! $facts['mailable'] || ! mankai_mobile_status_confirm_email_is_on( $words['event'] ) ) {
		return false;
	}
	return ! ( 'payment_pending' === $slug && $facts['pay_wait'] );
}

/**
 * The session's day when it is still to come (after today in the site's time zone), written the site's way.
 *
 * @param string $ymd The stored session_date.
 * @return string The date, or '' when the day is today, past or not set.
 */
function mankai_mobile_status_confirm_day_ahead( $ymd ) {
	$ymd = (string) $ymd;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) || $ymd <= (string) current_time( 'Y-m-d' ) ) {
		return '';
	}
	$day = date_create_immutable( $ymd, wp_timezone() );
	return $day ? wp_date( (string) get_option( 'date_format', 'F j, Y' ), $day->getTimestamp() ) : $ymd;
}

/**
 * The sentence about the client: whether they are emailed and whether their portal shows it.
 *
 * @param string              $slug  Status slug.
 * @param string              $label Status label.
 * @param string              $event The email this status sends.
 * @param array<string,mixed> $facts The session's facts (mankai_mobile_status_confirm_facts()).
 * @return string
 */
function mankai_mobile_status_confirm_client_line( $slug, $label, $event, array $facts ) {
	if ( ! $facts['has_client'] ) {
		return __( 'This session has no client, so nobody is emailed.', 'mankai-crm' );
	}
	if ( ! empty( $facts['held'] ) ) {
		/* translators: %s: the client's name */
		return sprintf( __( '%s has not confirmed this booking yet, so nobody is emailed and nothing is shown in their portal.', 'mankai-crm' ), $facts['client'] );
	}
	if ( ! $facts['mailable'] ) {
		/* translators: %s: the client's name */
		return sprintf( __( '%s has no email address on file, so nobody is emailed, but their portal will show it.', 'mankai-crm' ), $facts['client'] );
	}
	if ( ! mankai_mobile_status_confirm_email_is_on( $event ) ) {
		/* translators: %s: the client's name */
		return sprintf( __( '%s will not be emailed (that email is switched off), but their portal will show it.', 'mankai-crm' ), $facts['client'] );
	}
	if ( 'cancelled' === $slug ) {
		/* translators: %s: the client's name */
		return sprintf( __( '%s will be emailed a cancellation notice, and their portal will show it as cancelled.', 'mankai-crm' ), $facts['client'] );
	}
	/* translators: 1: the client's name, 2: the new status, e.g. Shoot completed */
	return sprintf( __( '%1$s will be emailed a session update that says %2$s, and their portal will show it.', 'mankai-crm' ), $facts['client'], $label );
}

/**
 * The confirm's sentences for a session: what changes, a day still to come, who is told, a re-booking that is
 * only a status update, the workflows.
 *
 * @param string              $slug   Status slug.
 * @param array<string,mixed> $words  The status's words; the title and button change for a re-booking or a day to come.
 * @param array<string,mixed> $facts  The session's facts (mankai_mobile_status_confirm_facts()).
 * @return string[]
 */
function mankai_mobile_status_confirm_session_parts( $slug, array &$words, array $facts ) {
	$label = function_exists( 'mankai_get_session_status_label' ) ? mankai_get_session_status_label( $slug ) : $slug;
	$again = 'booked' === $slug && in_array( $facts['status'], array( 'cancelled', 'no_show' ), true );
	if ( 'cancelled' === $slug ) {
		/* translators: %s: the session's title */
		$parts = array( sprintf( __( '“%s” will be cancelled.', 'mankai-crm' ), $facts['title'] ) );
	} elseif ( $again ) {
		$words['title'] = __( 'Book this session again?', 'mankai-crm' );
		$words['ok']    = __( 'Book again', 'mankai-crm' );
		/* translators: %s: the session's title */
		$parts = array( sprintf( __( '“%s” will be booked again.', 'mankai-crm' ), $facts['title'] ) );
	} else {
		/* translators: 1: the session's title, 2: the new status, e.g. Shoot completed */
		$parts = array( sprintf( __( '“%1$s” will be marked as %2$s.', 'mankai-crm' ), $facts['title'], $label ) );
	}
	$ahead = $words['after_day'] ? mankai_mobile_status_confirm_day_ahead( $facts['date'] ) : '';
	if ( '' !== $ahead ) {
		/* translators: %s: the session's date, e.g. November 6, 2026 */
		$words['title'] = sprintf( __( 'This session is on %s. Mark it anyway?', 'mankai-crm' ), $ahead );
		$parts[]        = __( 'Its day has not come yet.', 'mankai-crm' );
	}
	$parts[] = mankai_mobile_status_confirm_client_line( $slug, $label, $words['event'], $facts );
	if ( $again ) {
		$parts[] = __( 'It is a status update, not a new booking confirmation.', 'mankai-crm' );
	}
	if ( mankai_mobile_status_confirm_workflows_listen() ) {
		$parts[] = __( 'Your workflows that start on a status change will also be triggered.', 'mankai-crm' );
	}
	return $parts;
}

/**
 * The confirm for changing a session or an appointment to a status the client hears about, in the words of what
 * will really happen.
 *
 * @param string $kind   'session', or 'lead' for an appointment.
 * @param int    $id     The session's or lead's post ID.
 * @param string $status Any status slug or alias.
 * @return array{title:string,message:string,ok:string,cancel:string,danger:bool} Empty when there is nothing to ask:
 *                                                                               a status that tells nobody.
 */
function mankai_mobile_status_confirm( $kind, $id, $status ) {
	$slug  = function_exists( 'mankai_portal_session_status_display_slug' ) ? mankai_portal_session_status_display_slug( (string) $status ) : sanitize_key( (string) $status );
	$kinds = mankai_mobile_status_confirm_kinds();
	if ( ! isset( $kinds[ $slug ] ) ) {
		return array();
	}
	$words = $kinds[ $slug ];
	$facts = mankai_mobile_status_confirm_facts( $id );
	// Booked and Payment pending are the studio's own bookkeeping unless the change emails the client.
	if ( $words['emailed'] && ( 'lead' === $kind || ! mankai_mobile_status_confirm_emails( $slug, $words, $facts ) ) ) {
		return array();
	}
	if ( 'lead' === $kind ) {
		$label = function_exists( 'mankai_get_appointment_status_label' ) ? mankai_get_appointment_status_label( 'shoot_completed' === $slug ? 'completed' : $slug ) : $slug;
		/* translators: 1: the appointment's title, 2: the new status, e.g. Completed */
		$parts = array( sprintf( __( '“%1$s” will be marked as %2$s.', 'mankai-crm' ), $facts['title'], $label ), __( 'Nothing is sent to the client.', 'mankai-crm' ) );
	} else {
		$parts = mankai_mobile_status_confirm_session_parts( $slug, $words, $facts );
	}
	$parts[] = $words['check'];
	return array(
		'title'   => $words['title'],
		'message' => implode( ' ', array_filter( $parts, 'strlen' ) ),
		'ok'      => $words['ok'],
		'cancel'  => $words['cancel'],
		'danger'  => $words['danger'],
	);
}

/**
 * The session page's status pill: a change the client hears about is made only once the studio has said yes to
 * the confirm. Without `$confirmed` such a change comes back as the confirm's words and nothing is saved; a change
 * that tells nobody, or one the transition table refuses anyway, goes straight on to the guarded change
 * (mankai_portal_session_change_status_guarded(), schedule-guard-saves.php).
 *
 * The caller has checked the request (capability, nonce) and that the post is a session.
 *
 * @param int    $session_id Session post ID.
 * @param string $status     The new status (any slug or alias).
 * @param bool   $confirmed  Whether the studio said yes to the confirm.
 * @return array<string,mixed>|WP_Error array( 'confirm' => the words ) to ask first; else what the guarded change returns.
 */
function mankai_portal_session_change_status_confirmed( $session_id, $status, $confirmed ) {
	$session_id = absint( $session_id );
	$new_status = mankai_portal_normalize_session_status_slug( sanitize_key( (string) $status ) );
	$old_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	if ( ! $confirmed && $new_status !== $old_status && mankai_portal_validate_session_status_transition( $old_status, $new_status ) ) {
		$ask = mankai_mobile_status_confirm( 'session', $session_id, $new_status );
		if ( ! empty( $ask ) ) {
			return array( 'confirm' => $ask );
		}
	}
	return mankai_portal_session_change_status_guarded( $session_id, $new_status );
}
