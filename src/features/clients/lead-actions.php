<?php
/**
 * Lead actions that end in a redirect: the lead pane's Convert and Delete links, its status, notes and
 * appointment forms, and the old appointment editor's links. They run from the staff CRM's early actions
 * at admin_init (mankai_admin_portal_handle_early_actions()), before the page starts: sent from inside the
 * page body, a redirect cannot leave, and the staff member was left on a cut-off page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/lead-delete-undo.php';

/**
 * Runs the lead action the request asks for, if any. Each checks its own nonce and ends in a redirect.
 *
 * @return void
 */
function mankai_portal_admin_handle_lead_early_actions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	mankai_portal_admin_handle_lead_panel_posts();
	mankai_portal_admin_handle_lead_appointment_save();
	mankai_portal_admin_redirect_lead_appointment_editor();
	mankai_portal_admin_handle_lead_convert();
	mankai_portal_admin_handle_lead_delete();
}

/**
 * Whether a post ID is a lead.
 *
 * @param int $lead_id Post ID.
 * @return bool
 */
function mankai_portal_admin_is_lead( $lead_id ) {
	$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	return $lead_id > 0 && get_post_type( $lead_id ) === $lead_cpt;
}

/**
 * Query arguments that show a toast on the page a redirect lands on (assets/js/cp-portal-toast.js
 * reads them and takes them out of the address). Encoded here: add_query_arg() doesn't.
 *
 * @param string $variant success, destructive or error.
 * @param string $title   Title.
 * @param string $message Message.
 * @return array<string, string>
 */
function mankai_portal_admin_lead_toast_args( $variant, $title, $message ) {
	return array(
		'cp_toast'       => rawurlencode( $variant ),
		'cp_toast_title' => rawurlencode( $title ),
		'cp_toast_msg'   => rawurlencode( $message ),
	);
}

/**
 * A lead form or link whose nonce has died (the page it came from was out of date): go back to the
 * lead and say so, instead of doing nothing without a word.
 *
 * @param int    $lead_id Lead the request was for, or 0 for the leads on the Clients list.
 * @param string $title   Toast title.
 * @param string $message Toast message.
 * @return void
 */
function mankai_portal_admin_lead_out_of_date( $lead_id, $title, $message ) {
	$where = $lead_id > 0 ? array( 'cp_view_lead' => $lead_id ) : array( 'cp_type' => 'lead' );
	wp_safe_redirect( mankai_admin_portal_url( 'users', $where + mankai_portal_admin_lead_toast_args( 'error', $title, $message ) ) );
	exit;
}

/**
 * Lead panel POSTs from the workspace (status update / notes): process and
 * PRG-redirect back to the lead's workspace URL so the pane re-renders fresh.
 * A form whose nonce has died goes back to the lead with a notice.
 *
 * @return void
 */
function mankai_portal_admin_handle_lead_panel_posts() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$saved_lid = 0;

	if ( isset( $_POST['cp_lead_status_update'], $_POST['_wpnonce'] ) ) {
		$lid = absint( $_POST['cp_lead_id'] ?? 0 );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mankai_lead_status' ) ) {
			mankai_portal_admin_lead_out_of_date( $lid, __( 'Not saved', 'mankai-crm' ), __( 'This page was out of date, so the status was not saved. It is up to date now. Please try again.', 'mankai-crm' ) );
		}
		$ns = sanitize_key( wp_unslash( $_POST['cp_new_status'] ?? '' ) );
		if ( $lid && $ns && defined( 'MANKAI_LEAD_STATUSES' ) && isset( MANKAI_LEAD_STATUSES[ $ns ] ) ) {
			mankai_fb_update_lead( $lid, array( 'lead_status' => $ns ) );
			$saved_lid = $lid;
		}
	}

	if ( isset( $_POST['cp_lead_save_notes'], $_POST['_wpnonce'] ) ) {
		$lid = absint( $_POST['cp_lead_id'] ?? 0 );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mankai_lead_notes' ) ) {
			mankai_portal_admin_lead_out_of_date( $lid, __( 'Not saved', 'mankai-crm' ), __( 'This page was out of date, so the notes were not saved. It is up to date now. Please try again.', 'mankai-crm' ) );
		}
		if ( $lid ) {
			mankai_fb_update_lead( $lid, array( 'notes' => sanitize_textarea_field( wp_unslash( $_POST['mankai_lead_notes'] ?? '' ) ) ) );
			$saved_lid = $lid;
		}
	}

	if ( $saved_lid ) {
		if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
			mankai_workspace_invalidate_counts( 'client' );
		}
		wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $saved_lid ) ) );
		exit;
	}
}

/**
 * The lead's appointment form: saves the date, time, duration, notes and client email, makes sure the
 * client has an account (emailed only when the appointment or the address changed) and goes back to
 * the lead, where cp-portal-toast.js reports cp_appt_saved or cp_appt_err.
 *
 * @return void
 */
function mankai_portal_admin_handle_lead_appointment_save() {
	if ( ! isset( $_POST['mankai_lead_appointment_save'], $_POST['_wpnonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mankai_lead_appointment_save' ) ) {
		return;
	}
	$lid        = absint( $_POST['cp_lead_id'] ?? 0 );
	$date       = sanitize_text_field( wp_unslash( $_POST['appointment_date'] ?? '' ) );
	$time_raw   = sanitize_text_field( wp_unslash( $_POST['appointment_time'] ?? '' ) );
	$duration   = absint( $_POST['appointment_duration'] ?? 60 );
	$notes      = sanitize_textarea_field( wp_unslash( $_POST['cp_appointment_notes'] ?? '' ) );
	$appt_email = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) );
	$duration   = max( 15, min( 24 * 60, $duration ) );
	$time       = mankai_portal_admin_lead_appointment_time( $time_raw );
	$redirect   = mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lid ) );

	if ( ! mankai_portal_admin_is_lead( $lid ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! is_email( $appt_email ) ) {
		wp_safe_redirect( add_query_arg( 'cp_appt_err', rawurlencode( __( 'A valid date and client email are required.', 'mankai-crm' ) ), $redirect ) );
		exit;
	}

	$lead_before  = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $lid ) : null;
	$old_email_l  = $lead_before ? strtolower( trim( sanitize_email( (string) ( $lead_before['client_email'] ?? '' ) ) ) ) : '';
	$new_email_l  = strtolower( trim( $appt_email ) );
	$old_date     = (string) get_post_meta( $lid, 'mankai_appointment_date', true );
	$old_time     = mankai_portal_admin_lead_appointment_time( (string) get_post_meta( $lid, 'mankai_appointment_time', true ) );
	$old_duration = absint( get_post_meta( $lid, 'mankai_appointment_duration', true ) );
	if ( $old_duration < 1 ) {
		$old_duration = 60;
	}

	$res = mankai_fb_update_lead(
		$lid,
		array(
			'appointment_date' => $date,
			'client_email'     => $appt_email,
			'notes'            => $notes,
		)
	);
	if ( is_wp_error( $res ) ) {
		wp_safe_redirect( add_query_arg( 'cp_appt_err', rawurlencode( $res->get_error_message() ), $redirect ) );
		exit;
	}
	update_post_meta( $lid, 'mankai_appointment_time', $time );
	update_post_meta( $lid, 'mankai_appointment_duration', $duration );

	$notify_client = ( $new_email_l !== $old_email_l )
		|| ( $date !== $old_date )
		|| ( $time !== $old_time )
		|| ( $duration !== $old_duration );

	if ( function_exists( 'mankai_lead_ensure_client_user_for_appointment' ) ) {
		$ensured = mankai_lead_ensure_client_user_for_appointment(
			$lid,
			array( 'send_appointment_email' => $notify_client )
		);
		if ( is_wp_error( $ensured ) ) {
			wp_safe_redirect( add_query_arg( 'cp_appt_err', rawurlencode( $ensured->get_error_message() ), $redirect ) );
			exit;
		}
	}

	$saved_q = array( 'cp_appt_saved' => '1' );
	if ( $notify_client ) {
		$saved_q['cp_appt_notify'] = '1';
	}
	wp_safe_redirect( add_query_arg( $saved_q, $redirect ) );
	exit;
}

/**
 * An appointment time as HH:MM, or 09:00 when it isn't one.
 *
 * @param string $raw Time as posted or stored, e.g. 9:30.
 * @return string
 */
function mankai_portal_admin_lead_appointment_time( $raw ) {
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', (string) $raw, $tm ) ) {
		return '09:00';
	}
	return sprintf( '%02d:%02d', max( 0, min( 23, (int) $tm[1] ) ), max( 0, min( 59, (int) $tm[2] ) ) );
}

/**
 * The old full-page appointment editor's links (the calendar's "Edit appointment") open the lead,
 * where its appointment is scheduled as a session.
 *
 * @return void
 */
function mankai_portal_admin_redirect_lead_appointment_editor() {
	$lead_id = absint( $_GET['cp_edit_appointment'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link to a page; nothing is saved.
	if ( ! $lead_id ) {
		return;
	}
	wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) ) );
	exit;
}

/**
 * The lead pane's Convert link: turns the lead into a session, then opens the client's profile (a lead
 * with an email gets an account on the way) or, for a lead without one, the new session. A failure
 * goes back to the lead and says why.
 *
 * @return void
 */
function mankai_portal_admin_handle_lead_convert() {
	$lead_id = absint( $_GET['cp_convert_lead'] ?? 0 );
	if ( ! $lead_id || ! isset( $_GET['_wpnonce'] ) || ! mankai_portal_admin_is_lead( $lead_id ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_fb_convert_' . $lead_id ) ) {
		// A dead link (the page it was on was out of date) says so; it used to do nothing without a word.
		mankai_portal_admin_lead_out_of_date( $lead_id, __( 'Not converted', 'mankai-crm' ), __( 'This page was out of date, so the lead was not converted. It is up to date now. Please try again.', 'mankai-crm' ) );
	}
	$result = mankai_fb_convert_lead_to_session( $lead_id );
	if ( is_wp_error( $result ) ) {
		$msg = function_exists( 'mankai_crm_ux_format_wp_error' ) ? mankai_crm_ux_format_wp_error( $result ) : $result->get_error_message();
		wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) + mankai_portal_admin_lead_toast_args( 'error', __( 'Not converted', 'mankai-crm' ), $msg ) ) );
		exit;
	}
	$session_id = absint( $result );
	$client_uid = absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) );
	if ( ! $client_uid && $session_id ) {
		$client_uid = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'client' );
	}
	$url = $client_uid
		? mankai_admin_portal_url(
			'users',
			array(
				'cp_user_id'      => $client_uid,
				'cp_type'         => 'client',
				'cp_from_convert' => '1',
			)
		)
		: mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) + mankai_portal_admin_lead_toast_args( 'success', __( 'Converted', 'mankai-crm' ), __( 'Lead converted to session.', 'mankai-crm' ) ) );
	wp_safe_redirect( $url );
	exit;
}

/**
 * The lead pane's Delete link: deletes the lead (to the trash, with an Undo toast on the page that follows, where that
 * is safe; for good otherwise) and goes back to the leads on the Clients list.
 *
 * @return void
 */
function mankai_portal_admin_handle_lead_delete() {
	$lead_id = absint( $_GET['cp_delete_lead'] ?? 0 );
	if ( ! $lead_id || ! isset( $_GET['_wpnonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_fb_delete_' . $lead_id )
		|| ! mankai_portal_admin_is_lead( $lead_id ) ) {
		return;
	}
	$notice = mankai_lead_delete_with_undo( $lead_id ); // To the trash with an Undo offer where that is safe (lead-delete-undo.php), else for good.
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'client' );
	}
	wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) + $notice ) );
	exit;
}
