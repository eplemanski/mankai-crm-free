<?php
/**
 * "Would this save collide?", asked by a form before it is sent.
 *
 * The session panels on the desktop, and the phone's Add-ons, Quick edit and
 * New session sheets, send their form here first (assets/js/session-slot-check.js),
 * so a collision can be explained in a dialog with its ways out instead of
 * coming back as an error. Nothing is written. The save itself checks again
 * under the lock (schedule-guard.php), so this answer is never the last word.
 *
 * Each form sends the nonce its own save checks, and is read the way that
 * save reads it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_portal_session_slot_check', 'mankai_portal_ajax_session_slot_check' );
add_action( 'admin_enqueue_scripts', 'mankai_portal_session_slot_check_enqueue' );

/**
 * On every staff page: the script that asks before a session form is sent and shows the collision
 * dialog, with the refusal a form's redirect left for this page (the phone's forms post and come back).
 *
 * @return void
 */
function mankai_portal_session_slot_check_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$rel = 'assets/js/session-slot-check.js';
	wp_enqueue_script( 'mankai-session-slot-check', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), mankai_portal_get_asset_version( $rel ), true );
	$data = array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'refused' => isset( $_GET['cp_slot_refused'] ) ? mankai_portal_session_slot_refusal_take() : array(), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the flag our own redirect left.
		'i18n'    => array(
			'notSaved' => __( 'Not saved', 'mankai-crm' ),
			// "Choose a time anyway": a start-time field under every staff picker's times (calendar/quick-chosen-time.php).
			'anyway'   => mankai_cal_chosen_time_words(),
		),
	);
	wp_add_inline_script( 'mankai-session-slot-check', 'window.mankaiSlotCheckData = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
}

/**
 * The nonce each kind of form carries: action => field.
 *
 * @return array<string,array{0:string,1:string}>
 */
function mankai_portal_session_slot_check_nonces() {
	return array(
		'panel'  => array( 'mankai_portal_session_meta_save', 'cp_portal_session_meta_nonce' ),
		'addons' => array( 'mankai_portal_mobile_session_addons', 'cp_portal_mobile_session_addons_nonce' ),
		'quick'  => array( 'mankai_portal_mobile_quick_session', 'cp_portal_mobile_quick_session_nonce' ),
		'new'    => array( 'mankai_portal_add_session', 'cp_portal_add_session_nonce' ),
	);
}

/**
 * AJAX: answer whether the posted form would put a session on top of another one.
 *
 * Success means the form may be sent; a collision comes back as the save's own refusal
 * (mankai_portal_session_slot_error_payload()). Anything else wrong with the form is left for the save to say.
 *
 * @return void
 */
function mankai_portal_ajax_session_slot_check() {
	$kind   = isset( $_POST['cp_slot_kind'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_slot_kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- picks which nonce is verified on the next lines.
	$nonces = mankai_portal_session_slot_check_nonces();
	if ( ! current_user_can( 'manage_options' ) || ! isset( $nonces[ $kind ] ) || ! check_ajax_referer( $nonces[ $kind ][0], $nonces[ $kind ][1], false ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	$session_id = absint( wp_unslash( $_POST['post_ID'] ?? ( $_POST['session_id'] ?? 0 ) ) );
	if ( 'new' !== $kind && ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) || ! current_user_can( 'edit_post', $session_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Session not found.', 'mankai-crm' ) ), 404 );
	}
	$taken = mankai_portal_session_slot_check_form( $kind, $session_id );
	if ( is_wp_error( $taken ) && in_array( $taken->get_error_code(), array( 'slot_conflict', 'slot_busy' ), true ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $taken ) );
	}
	wp_send_json_success( array( 'free' => true ) );
}

/**
 * The collision one posted form would cause, read the way its save reads it.
 *
 * @param string $kind       panel|addons|quick|new.
 * @param int    $session_id Session post ID (0 for a new session).
 * @return WP_Error|array<string,mixed>|null A WP_Error "slot_conflict" when it would collide.
 */
function mankai_portal_session_slot_check_form( $kind, $session_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- mankai_portal_ajax_session_slot_check() verified the form's nonce.
	$panel = isset( $_POST['cp_portal_session_panel'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_portal_session_panel'] ) ) : '';
	if ( 'addons' === $kind || ( 'panel' === $kind && 'addons' === $panel ) ) {
		return mankai_portal_persist_session_addons_from_post( $session_id, true );
	}
	if ( 'panel' === $kind ) {
		$asked = mankai_portal_session_panel_asks( $session_id, $panel );
		return is_wp_error( $asked ) ? null : mankai_portal_session_slot_would_conflict( $session_id, $asked['changes'], $asked['context'] );
	}
	if ( 'quick' === $kind ) {
		$changes = mankai_portal_session_quick_sheet_changes(
			$session_id,
			isset( $_POST['session_date'] ) ? sanitize_text_field( wp_unslash( $_POST['session_date'] ) ) : '',
			isset( $_POST['session_date_loaded'] ) ? sanitize_text_field( wp_unslash( $_POST['session_date_loaded'] ) ) : null,
			isset( $_POST['session_status'] ) ? sanitize_key( wp_unslash( $_POST['session_status'] ) ) : '',
			isset( $_POST['session_status_loaded'] ) ? sanitize_key( wp_unslash( $_POST['session_status_loaded'] ) ) : null
		);
		return mankai_portal_session_slot_would_conflict( $session_id, $changes, mankai_portal_session_change_context( $session_id, $changes ) );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in mankai_portal_session_new_changes().
	$raw = isset( $_POST['cp_portal_session_meta'] ) && is_array( $_POST['cp_portal_session_meta'] ) ? wp_unslash( $_POST['cp_portal_session_meta'] ) : array();
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	return mankai_portal_session_slot_would_conflict( 0, mankai_portal_session_new_changes( $raw ), array( 'reason' => 'new' ) );
}

/**
 * What the phone's quick sheet would change: the date and the status it would write, read as its
 * save reads them (a value that only repeats what an old sheet opened with is left out, stale-forms.php).
 *
 * @param int         $session_id    Session post ID.
 * @param string      $date          The posted date.
 * @param string|null $date_loaded   The date the sheet opened with.
 * @param string      $status        The posted status.
 * @param string|null $status_loaded The status the sheet opened with.
 * @return array<string,string> Any of date, status.
 */
function mankai_portal_session_quick_sheet_changes( $session_id, $date, $date_loaded, $status, $status_loaded ) {
	$changes = array();
	$date    = mankai_portal_session_schedule_date_to_write( $session_id, $date, $date_loaded );
	$status  = mankai_portal_session_status_to_write( $session_id, $status, $status_loaded );
	$from    = mankai_portal_normalize_session_status_slug( (string) get_post_meta( absint( $session_id ), 'mankai_session_status', true ) );
	if ( '' !== $date ) {
		$changes['date'] = $date;
	}
	if ( '' !== $status && mankai_portal_validate_session_status_transition( $from, mankai_portal_normalize_session_status_slug( $status ) ) ) {
		$changes['status'] = mankai_portal_normalize_session_status_slug( $status );
	}
	return $changes;
}
