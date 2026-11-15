<?php
/**
 * Calendar quick-create (the New session wizard): the slot it asks for, the session it writes, and the
 * session type's questionnaire copied onto the new session.
 *
 * Called by mankai_cal_ajax_quick_session() (domain.php), which checks the request first.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The slot the wizard asks for: its date, time and type, and the length it posted (the type's own
 * length when it posted none, or one outside 15 minutes to a day).
 *
 * @param string $date     Y-m-d.
 * @param string $time     H:i.
 * @param string $type     Session type key.
 * @param int    $pick_lid The lead the session is made from (its appointment may give up its time).
 * @return array<string,mixed> What mankai_portal_session_slot_guard() takes for a new session.
 */
function mankai_cal_quick_session_slot( $date, $time, $type, $pick_lid ) {
	$duration = mankai_cal_session_type_default_duration( $type );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_cal_ajax_quick_session() verified the nonce.
	$posted = isset( $_POST['session_duration'] ) ? absint( wp_unslash( $_POST['session_duration'] ) ) : 0;
	if ( $posted >= 15 && $posted <= 24 * 60 ) {
		$duration = $posted;
	}
	return array(
		'date'     => (string) $date,
		'time'     => (string) $time,
		'duration' => (int) $duration,
		'type_key' => sanitize_key( (string) $type ),
		'status'   => 'booked',
		'lead_id'  => absint( $pick_lid ),
	);
}

/**
 * Write the wizard's session, unless its time was taken while the wizard was open.
 *
 * Runs under the day's lock (sessions/schedule-guard.php), where the time is checked against the
 * calendar as it is at that moment, so two wizards racing for one time make one session.
 *
 * @param array<string,mixed> $slot       mankai_cal_quick_session_slot().
 * @param string              $title      Session title.
 * @param string              $location   Location, or ''.
 * @param int                 $client_uid Client user ID, or 0.
 * @return int|WP_Error The session's post ID, or why nothing was written.
 */
function mankai_cal_quick_session_insert( array $slot, $title, $location, $client_uid ) {
	$slot['client_user_id'] = absint( $client_uid );
	return mankai_portal_session_slot_guard(
		0,
		$slot,
		static function () use ( $slot, $title, $location ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => MANKAI_PORTAL_SESSION_CPT,
					'post_status' => 'publish',
					'post_title'  => $title,
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			update_post_meta( $post_id, 'mankai_session_date', $slot['date'] );
			update_post_meta( $post_id, 'mankai_session_time', $slot['time'] );
			update_post_meta( $post_id, 'mankai_session_duration', $slot['duration'] );
			update_post_meta( $post_id, 'mankai_session_status', 'booked' );
			if ( '' !== $slot['type_key'] ) {
				update_post_meta( $post_id, 'mankai_session_type', $slot['type_key'] );
			}
			if ( '' !== (string) $location ) {
				update_post_meta( $post_id, 'mankai_session_location', $location );
			}
			if ( $slot['client_user_id'] ) {
				update_post_meta( $post_id, 'mankai_client_user_id', $slot['client_user_id'] );
			}
			mankai_portal_session_write_code( $post_id, $slot['type_key'] );
			return $post_id;
		},
		array( 'reason' => 'new' )
	);
}

/**
 * Give a calendar quick-created session its type's questionnaire, then announce it.
 *
 * The copy no-ops when the session already has a questionnaire or already has answers.
 *
 * @param int $post_id Session post ID (its session type is already saved).
 * @return void
 */
function mankai_cal_quick_session_created( int $post_id ): void {
	if ( function_exists( 'mankai_portal_session_sync_questionnaire_form_from_type' ) ) {
		mankai_portal_session_sync_questionnaire_form_from_type( $post_id );
	}
	do_action( 'mankai_portal_session_created', $post_id, 'calendar_quick' );
}
