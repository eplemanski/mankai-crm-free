<?php
/**
 * Give portal access: the Clients pane's button on an email-only lead (assets/js/cp-clients-hub.js).
 *
 * It makes a WordPress account for the lead's address (mankai_portal_create_new_client_user(), shared/users.php),
 * and making one emails the person a welcome with a link to set their password: WordPress's new-account email,
 * in the studio's style when that email is on and plain when it is off, so it always goes. That tells the client
 * something, so it is confirmed first: the request without `confirmed` gets the confirm's words back and nothing
 * is made or sent. An address that already has an account is linked to the lead, and nobody is emailed.
 *
 * Loaded by list-hub.php, the file the AJAX action is registered for (src/core/lazy-staff-map.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The confirm for giving a lead portal access, in the words of what will happen.
 *
 * @param string $name  The lead's name.
 * @param string $email The lead's address.
 * @return array{title:string,message:string,ok:string,cancel:string,danger:bool}
 */
function mankai_admin_portal_clients_hub_invite_words( $name, $email ) {
	$name = '' !== trim( (string) $name ) ? trim( (string) $name ) : (string) $email;
	if ( email_exists( $email ) ) {
		return array(
			/* translators: %s: the person's name */
			'title'   => sprintf( __( 'Link %s to their account?', 'mankai-crm' ), $name ),
			/* translators: %s: email address */
			'message' => sprintf( __( '%s already has an account, so this lead is linked to it. Nobody is emailed.', 'mankai-crm' ), $email ),
			'ok'      => __( 'Link account', 'mankai-crm' ),
			'cancel'  => __( 'Cancel', 'mankai-crm' ),
			'danger'  => false,
		);
	}
	return array(
		/* translators: %s: the person's name */
		'title'   => sprintf( __( 'Give %s portal access?', 'mankai-crm' ), $name ),
		/* translators: 1: email address, 2: the person's name */
		'message' => sprintf( __( 'This makes a client portal account for %1$s. %2$s will be emailed a welcome with a link to set their password.', 'mankai-crm' ), $email, $name ),
		'ok'      => __( 'Give access and email', 'mankai-crm' ),
		'cancel'  => __( 'Cancel', 'mankai-crm' ),
		'danger'  => false,
	);
}

/**
 * Give an email-only lead portal access. Not confirmed, it answers with the confirm's words only and nothing is made
 * or sent; confirmed, it makes the account (or links the one the address already has) and says what happened.
 *
 * @param int  $lead_id   Lead post ID.
 * @param bool $confirmed Whether the person said yes to the confirm.
 * @return array<string, mixed>|WP_Error { confirm } before the yes; { kind, id, message } after it.
 */
function mankai_admin_portal_clients_hub_grant( $lead_id, $confirmed ) {
	$lead_id = absint( $lead_id );
	$lead    = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $lead_id ) : null;
	if ( ! $lead ) {
		return new WP_Error( 'missing', __( 'That lead could not be found.', 'mankai-crm' ) );
	}
	$email = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	$name  = trim( (string) ( $lead['client_name'] ?? $lead['post_title'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'no_email', __( 'This lead has no email address, so it cannot get portal access.', 'mankai-crm' ) );
	}
	if ( ! $confirmed ) {
		return array( 'confirm' => mankai_admin_portal_clients_hub_invite_words( $name, $email ) );
	}
	if ( ! function_exists( 'mankai_portal_create_new_client_user' ) ) {
		return new WP_Error( 'unavailable', __( 'Could not create a login.', 'mankai-crm' ) );
	}
	$parts = preg_split( '/\s+/', $name, 2 );
	// The confirm above said the person is emailed, so this is the one account creation that sends the new-user email.
	$uid     = mankai_portal_create_new_client_user(
		$email,
		(string) ( $parts[0] ?? '' ),
		(string) ( $parts[1] ?? '' ),
		array(
			'send_notification' => true,
			'source'            => 'lead',
			'lead_id'           => $lead_id,
		)
	);
	$emailed = ! is_wp_error( $uid );
	if ( is_wp_error( $uid ) ) {
		$data = $uid->get_error_data();
		if ( 'exists' !== $uid->get_error_code() || empty( $data['user_id'] ) ) {
			return $uid;
		}
		$uid = (int) $data['user_id'];
		// An account that runs the site is never tied to a lead: its phone and notes would be overwritten from the
		// lead's, and the lead would open as that account in the hub.
		$owner = get_userdata( $uid );
		if ( ! $owner || mankai_admin_portal_clients_hub_runs_site( $owner ) ) {
			return new WP_Error( 'staff_email', __( 'This email belongs to someone who runs the site, so it cannot be used for a client\'s portal access.', 'mankai-crm' ) );
		}
	}
	mankai_admin_portal_clients_hub_invite_link( $lead_id, (int) $uid, $lead );
	return array(
		'kind'    => 'user',
		'id'      => (int) $uid,
		'message' => $emailed
			/* translators: %s: email address */
			? sprintf( __( 'Portal access given. %s was emailed a link to set their password.', 'mankai-crm' ), $email )
			/* translators: %s: email address */
			: sprintf( __( 'Linked to the account %s already had. Nobody was emailed.', 'mankai-crm' ), $email ),
	);
}

/**
 * AJAX: give an email-only lead portal access. Without `confirmed` it answers with the confirm's words only.
 *
 * @return void
 */
function mankai_portal_ajax_client_hub_grant_login() {
	mankai_admin_portal_clients_hub_ajax_guard();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_admin_portal_clients_hub_ajax_guard() earlier in this function.
	$lead_id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$confirmed = ! empty( $_POST['confirmed'] );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$result = mankai_admin_portal_clients_hub_grant( $lead_id, $confirmed );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( $result );
}

/**
 * Ties the lead to its account and carries over what the account does not have yet: the phone and the notes.
 *
 * @param int                 $lead_id Lead post ID.
 * @param int                 $uid     The account.
 * @param array<string,mixed> $lead    The lead (mankai_fb_get_lead()).
 * @return void
 */
function mankai_admin_portal_clients_hub_invite_link( $lead_id, $uid, array $lead ) {
	update_post_meta( $lead_id, 'mankai_client_user_id', $uid );
	$phone = mankai_admin_portal_clients_hub_lead_phone( $lead_id );
	if ( $phone ) {
		mankai_portal_set_user_phone( $uid, $phone );
	}
	$notes = (string) ( $lead['notes'] ?? '' );
	if ( $notes && ! get_user_meta( $uid, 'mankai_user_preferences', true ) ) {
		update_user_meta( $uid, 'mankai_user_preferences', $notes );
	}
	if ( function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
		mankai_workspace_clients_invalidate_snapshot();
	}
}
