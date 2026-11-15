<?php
/**
 * Who counts as staff in Messages.
 *
 * Mankai is built for one admin, sometimes with a helper who also has the Administrator role, so
 * Messages staff are admins (manage_options), the same as everywhere else in the CRM. Contributors,
 * Authors and Editors (edit_posts) are not staff and never see client conversations (owner
 * decision, 2026-09-24). Every staff check in Messages goes through these functions, and a staff
 * participant row counts only through mankai_conv_participant_is_staff(), so a future staff role only
 * has to change mankai_conv_staff_capability().
 *
 * No dependencies: cron.php (the first conversations file bootstrap.php loads) requires it, and the tests preload it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The capability that makes someone Messages staff.
 *
 * @return string
 */
function mankai_conv_staff_capability() {
	return 'manage_options';
}

/**
 * Whether a user is Messages staff.
 *
 * @param int $user_id User ID; 0 for the current user.
 * @return bool
 */
function mankai_conv_user_is_staff( $user_id = 0 ) {
	$user_id = absint( $user_id );
	if ( $user_id ) {
		return function_exists( 'user_can' ) && user_can( $user_id, mankai_conv_staff_capability() );
	}
	return function_exists( 'current_user_can' ) && current_user_can( mankai_conv_staff_capability() );
}

/**
 * Whether a participant row acts as staff: a live staff row whose user is Messages staff now.
 *
 * A staff row outlives its user's role (rows made for Editors and Authors before 2026-09-24, or an
 * admin who was demoted), and unassigning only stamps revoked_at, so the row alone proves nothing.
 * User 0 is the studio's admin-email row (inbound.php, when no staff user exists), which stays staff.
 *
 * @param array<string,mixed>|null $row Participant row.
 * @return bool
 */
function mankai_conv_participant_is_staff( $row ) {
	if ( ! is_array( $row ) || 'staff' !== (string) ( $row['party_type'] ?? '' ) || ! empty( $row['revoked_at'] ) ) {
		return false;
	}
	$user_id = absint( $row['user_id'] ?? 0 );
	return 0 === $user_id || mankai_conv_user_is_staff( $user_id );
}

/**
 * Whether a participant row may still act on its conversation: not revoked, and a staff row only
 * while it acts as staff (see mankai_conv_participant_is_staff()).
 *
 * @param array<string,mixed>|null $row Participant row.
 * @return bool
 */
function mankai_conv_participant_is_live( $row ) {
	if ( ! is_array( $row ) || ! empty( $row['revoked_at'] ) ) {
		return false;
	}
	return 'staff' !== (string) ( $row['party_type'] ?? '' ) || mankai_conv_participant_is_staff( $row );
}
