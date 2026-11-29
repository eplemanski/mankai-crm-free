<?php
/**
 * The hook every change of a lead's status fires: do_action( 'mankai_portal_lead_status_changed', $lead_id, $from,
 * $to, $by ), from mankai_fb_update_lead() (every status writer goes through it, the conversion to a session too).
 * The Mankai API bridges it to the event lead.status-changed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires the status hook when a lead's stored status is no longer the one it had.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $from    The status before the write ('' when the lead had none).
 * @return bool Whether it fired.
 */
function mankai_fb_lead_status_changed( $lead_id, $from ) {
	$lead_id = absint( $lead_id );
	$from    = sanitize_key( (string) $from );
	$to      = sanitize_key( (string) get_post_meta( $lead_id, mankai_portal_meta_key( 'lead_status' ), true ) );
	if ( ! $lead_id || '' === $to || $to === $from ) {
		return false;
	}
	/**
	 * A lead's status changed.
	 *
	 * @param int    $lead_id Lead post ID.
	 * @param string $from    The status it had ('' when none).
	 * @param string $to      The status it has now.
	 * @param string $by      Who changed it: staff, client or system.
	 */
	do_action( 'mankai_portal_lead_status_changed', $lead_id, $from, $to, mankai_fb_lead_status_actor() );
	return true;
}

/**
 * Who is changing a lead's status in this request: staff (a studio account signed in), client (a client signed in, or
 * a visitor sending a public form or booking), or system (scheduled work, WP-CLI, anything else).
 *
 * @return string staff, client or system.
 */
function mankai_fb_lead_status_actor() {
	if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return 'system';
	}
	$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( $user_id > 0 ) {
		return function_exists( 'mankai_portal_user_is_studio_account' ) && mankai_portal_user_is_studio_account( $user_id ) ? 'staff' : 'client';
	}
	$public = ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	return $public ? 'client' : 'system';
}
