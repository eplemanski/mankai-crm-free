<?php
/**
 * Add-ons that make a session longer, and the overlap guard (schedule-guard.php): the free entry points.
 *
 * An add-on with extra time is saved only when the longer session still
 * collides with nothing. When it would, nothing is written, priced or
 * invoiced: the save answers with the other session, and the screen offers a
 * new time for the longer session. The add-ons then travel with that
 * reschedule (the panel or sheet posts them as `cp_portal_session_addons_json`)
 * and are saved in the same step as the move, or not at all when the person
 * backs out. Nothing waits on the session in between.
 *
 * Saving add-ons is the Pro module's (src/pro/session-addons/reschedule.php). What is here reads the posted
 * selection; with no module to save it, a move that carries add-ons writes nothing at all.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The add-on selection a reschedule form carries, as posted: '' when it carries none.
 *
 * @return string JSON {id, qty} list.
 */
function mankai_portal_session_addons_json_from_post() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only by saves whose callers verified the nonce (mankai_portal_ajax_save_session_panel(), mankai_cal_ajax_reschedule()).
	if ( ! isset( $_POST['cp_portal_session_addons_json'] ) || ! is_string( $_POST['cp_portal_session_addons_json'] ) ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above; JSON, decoded and sanitized field by field (sanitize_key id, absint qty) in mankai_portal_normalize_booking_addon_selection().
	$list = mankai_portal_normalize_booking_addon_selection( wp_unslash( $_POST['cp_portal_session_addons_json'] ) );
	return $list ? (string) wp_json_encode( $list ) : '';
}

/**
 * The add-ons posted with a move from the calendar or the phone's Reschedule sheet, validated (the Pro module's,
 * src/pro/session-addons/reschedule.php).
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed>|null|WP_Error type, validation, duration and context; null when the move carries none.
 */
function mankai_portal_session_addons_posted_with_move( $session_id ) {
	$session_id = absint( $session_id );
	$json       = mankai_portal_session_addons_json_from_post();
	if ( '' === $json ) {
		return null;
	}
	$unchanged = mankai_portal_session_addons_unchanged_error();
	if ( ! mankai_session_addons_offered() ) {
		return $unchanged;
	}
	$posted = apply_filters( 'mankai_portal_session_addons_move', $unchanged, $session_id, $json );
	return is_wp_error( $posted ) || is_array( $posted ) ? $posted : $unchanged;
}

/**
 * The add-ons the desktop Reschedule panel opens with: the selection the Add-ons panel could not
 * save because the longer session needs another time, or one an older version left on the session (the Pro
 * module's, src/pro/session-addons/reschedule.php).
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type       The session's own copy of its type.
 * @return array{duration:int,json:string} duration 0 and json '' when there are none.
 */
function mankai_portal_session_reschedule_addons( $session_id, $type ) {
	$none = array(
		'duration' => 0,
		'json'     => '',
	);
	if ( ! is_array( $type ) || empty( $type ) || ! mankai_session_addons_offered() ) {
		return $none;
	}
	$with = apply_filters( 'mankai_portal_session_reschedule_addons', $none, absint( $session_id ), $type );
	return is_array( $with ) && isset( $with['duration'], $with['json'] ) ? $with : $none;
}
