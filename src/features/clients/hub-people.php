<?php
/**
 * The Clients hub's reads and writes of one person, shared by its AJAX actions (list-hub.php) and the browser-drawn
 * hub's operations (src/app/resources/clients.php): open a person's pane, save the Edit pane, create a client or a
 * lead from the New client pane.
 *
 * Every person the studio works with can be read and changed here (a client, a lead, a booking placeholder whose
 * email the studio must be able to fix, an account a membership plugin gave another role), and nobody who runs the
 * site: an administrator, or anyone who can manage its options, is refused, so one administrator cannot read
 * another's details or set their email and password through the hub.
 *
 * Loaded by list-hub.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A person's pane, when the hub may open them.
 *
 * @param string $kind user|lead.
 * @param int    $id   User or lead ID.
 * @return array<string, mixed>|WP_Error The pane's data (mankai_admin_portal_clients_hub_pane_data()).
 */
function mankai_admin_portal_clients_hub_read( $kind, $id ) {
	$kind    = 'lead' === $kind ? 'lead' : 'user';
	$refusal = mankai_admin_portal_clients_hub_refusal( $kind, $id );
	return $refusal ? $refusal : mankai_admin_portal_clients_hub_pane_data( $kind, absint( $id ) );
}

/**
 * Save the Edit pane: a lead's post, or an account through the edit screen's own save
 * (mankai_portal_save_user_edit_core(), src/shell/actions.php), with its checks.
 *
 * @param string               $kind   user|lead.
 * @param int                  $id     User or lead ID.
 * @param array<string, mixed> $fields first, last, email, phone (sanitized, unslashed); notes (null: not sent, leave as
 *                                     is); password (as WordPress delivers $_POST: slashed, never sanitized; null: not
 *                                     sent); language (a lead's, lead-locale.php; not sent: leave as is).
 * @return array<string, mixed>|WP_Error The pane as it now is.
 */
function mankai_admin_portal_clients_hub_save( $kind, $id, array $fields ) {
	$kind    = 'lead' === $kind ? 'lead' : 'user';
	$id      = absint( $id );
	$refusal = mankai_admin_portal_clients_hub_refusal( $kind, $id );
	if ( $refusal ) {
		return $refusal;
	}
	$first = (string) ( $fields['first'] ?? '' );
	$last  = (string) ( $fields['last'] ?? '' );
	$email = (string) ( $fields['email'] ?? '' );
	$phone = (string) ( $fields['phone'] ?? '' );
	$notes = $fields['notes'] ?? null;

	if ( 'lead' === $kind ) {
		return mankai_admin_portal_clients_hub_save_lead( $id, mankai_i18n_full_name( $first, $last ), $email, $phone, $notes, $fields['language'] ?? null );
	}
	if ( ! function_exists( 'mankai_portal_save_user_edit_core' ) ) {
		return new WP_Error( 'unavailable', __( 'Could not save this person.', 'mankai-crm' ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller checks a nonce first (the hub's AJAX guard, the app's door).
	$_POST['cp_user_email']         = wp_slash( $email ); // Slashed again, as WordPress delivers $_POST: mankai_portal_save_user_edit_core() unslashes every field it reads.
	$_POST['cp_user_first_name']    = wp_slash( $first );
	$_POST['cp_user_last_name']     = wp_slash( $last );
	$_POST['cp_user_display_name']  = wp_slash( mankai_i18n_full_name( $first, $last ) );
	$_POST['cp_user_billing_phone'] = wp_slash( $phone );
	if ( null !== $notes ) {
		$_POST['cp_user_internal_notes'] = wp_slash( (string) $notes );
	}
	if ( isset( $fields['password'] ) ) {
		$_POST['cp_user_new_password'] = (string) $fields['password']; // Still slashed, like the edit form's field: WordPress hashes and checks passwords slashed.
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$result = mankai_portal_save_user_edit_core( $id );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
		mankai_workspace_clients_invalidate_snapshot();
	}
	$data = mankai_admin_portal_clients_hub_pane_data( 'user', $id );
	return is_wp_error( $data ) ? array() : $data;
}

/**
 * Save a lead from the Edit pane.
 *
 * @param int         $id    Lead ID.
 * @param string      $name  First and last name.
 * @param string      $email Email.
 * @param string      $phone Phone ('' clears it).
 * @param string|null $notes    Notes, or null to leave them (the phone's Edit details sends none).
 * @param string|null $language The lead's language (a listed locale, '' for the studio's default), or null to leave it.
 * @return array<string, mixed>|WP_Error The pane as it now is.
 */
function mankai_admin_portal_clients_hub_save_lead( $id, $name, $email, $phone, $notes, $language = null ) {
	if ( ! function_exists( 'mankai_fb_update_lead' ) ) {
		return new WP_Error( 'unavailable', __( 'Could not save this lead.', 'mankai-crm' ) );
	}
	$fields = array(
		'client_name'  => $name,
		'post_title'   => $name,
		'client_email' => $email,
	);
	if ( null !== $notes ) {
		$fields['notes'] = (string) $notes;
	}
	// A language Mankai has no words for (the site's own, saved from a form) stays as it is until staff pick another.
	if ( null !== $language && function_exists( 'mankai_lead_locale_clean' ) && mankai_lead_locale( (int) $id ) !== (string) $language ) {
		$fields['lead_locale'] = mankai_lead_locale_clean( $language );
	}
	$res = mankai_fb_update_lead( $id, $fields );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( '' === $phone ) {
		delete_post_meta( $id, 'mankai_phone' );
	} else {
		update_post_meta( $id, 'mankai_phone', wp_slash( $phone ) );
	}
	$data = mankai_admin_portal_clients_hub_pane_data( 'lead', $id );
	return is_wp_error( $data ) ? array() : $data;
}

/**
 * Create a client (a WordPress account, nobody emailed) or a lead from the New client pane.
 *
 * @param array<string, string> $fields type (client|lead), first, last, email, phone, notes (sanitized, unslashed).
 * @return array{kind:string,id:int}|WP_Error The new person.
 */
function mankai_admin_portal_clients_hub_create( array $fields ) {
	$first = (string) ( $fields['first'] ?? '' );
	$last  = (string) ( $fields['last'] ?? '' );
	$email = (string) ( $fields['email'] ?? '' );
	$phone = (string) ( $fields['phone'] ?? '' );
	$notes = (string) ( $fields['notes'] ?? '' );
	$name  = mankai_i18n_full_name( $first, $last );
	if ( ! is_email( $email ) || '' === $name ) {
		return new WP_Error( 'invalid', __( 'Add a name and a valid email.', 'mankai-crm' ) );
	}
	if ( 'lead' === (string) ( $fields['type'] ?? '' ) ) {
		if ( ! function_exists( 'mankai_fb_create_lead' ) ) {
			return new WP_Error( 'unavailable', __( 'Could not create this lead.', 'mankai-crm' ) );
		}
		$lead_id = mankai_fb_create_lead(
			array(
				'client_name'  => $name,
				'post_title'   => $name,
				'client_email' => $email,
				'notes'        => $notes,
				'source'       => 'studio',
			)
		);
		if ( is_wp_error( $lead_id ) ) {
			return $lead_id;
		}
		if ( $phone ) {
			update_post_meta( (int) $lead_id, 'mankai_phone', wp_slash( $phone ) );
		}
		return array(
			'kind' => 'lead',
			'id'   => (int) $lead_id,
		);
	}
	if ( ! function_exists( 'mankai_portal_create_new_client_user' ) ) {
		return new WP_Error( 'unavailable', __( 'Could not create account.', 'mankai-crm' ) );
	}
	$uid = mankai_portal_create_new_client_user( $email, $first, $last );
	if ( is_wp_error( $uid ) ) {
		return $uid;
	}
	// Chosen as a client, they are one before any session is booked (the Clients list's classifier, users-page.php).
	update_user_meta( (int) $uid, 'mankai_portal_client_type', 'client' );
	if ( $phone ) {
		mankai_portal_set_user_phone( (int) $uid, $phone );
	}
	if ( $notes ) {
		update_user_meta( (int) $uid, 'mankai_user_preferences', $notes );
	}
	if ( function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
		mankai_workspace_clients_invalidate_snapshot();
	}
	return array(
		'kind' => 'user',
		'id'   => (int) $uid,
	);
}
