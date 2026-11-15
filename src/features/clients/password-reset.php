<?php
/**
 * Sending a client a password reset: the AJAX action the client profile, the edit screen and the Clients hub's PHP
 * pane use (mankai_portal_send_password_reset), and the function it calls, which the browser-drawn hub's `reset`
 * operation calls too (src/app/resources/clients.php).
 *
 * Loaded from users-page.php, the file the AJAX action is registered for (src/core/lazy-staff-map.php), which also
 * loads runs-site.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send a WordPress password reset email to an account. Uses core retrieve_password(), so the branded reset email
 * and the login customizer's links apply.
 *
 * @param int $user_id The account.
 * @return string|WP_Error The line to show ("Password reset email sent to …"), or why it was not sent.
 */
function mankai_portal_password_reset_send( $user_id ) {
	$user_id = absint( $user_id );
	$user    = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user ) {
		return new WP_Error( 'missing', __( 'User not found.', 'mankai-crm' ) );
	}

	// retrieve_password() accepts a user login since WP 5.7; it triggers the hooked reset email.
	$result = retrieve_password( $user->user_login );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return sprintf(
		/* translators: %s: user email address. */
		__( 'Password reset email sent to %s.', 'mankai-crm' ),
		$user->user_email
	);
}

/**
 * AJAX: send a WordPress password reset email to a client/user from their CRM profile.
 */
function mankai_portal_ajax_send_password_reset() {
	check_ajax_referer( 'mankai_portal_send_password_reset', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ) );
	}

	$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	// Never for another account that runs the site (an administrator, anyone who manages its options): the profile and
	// edit screens reach clients and the person's own account only.
	$target = $user_id ? get_userdata( $user_id ) : null;
	if ( $target && get_current_user_id() !== $user_id && mankai_admin_portal_clients_hub_runs_site( $target ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ) );
	}
	$sent = mankai_portal_password_reset_send( $user_id );
	if ( is_wp_error( $sent ) ) {
		wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
	}

	wp_send_json_success( array( 'message' => $sent ) );
}
