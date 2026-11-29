<?php
/**
 * AJAX: the staff CRM's "Add lead" dialogs create a lead from a name and an email (and optionally a phone and a note).
 *
 * Two dialogs post here: the shell's quick-create dialog (assets/js/quick-create-client.js) and the Clients page's
 * add dialog (assets/js/users-add-client.js). The nonce comes from their localized data (action `mankai_quick_add_lead`).
 * The lead is made the way the Messages inbox made it before that screen was removed: refuse a person who is already a
 * client or already has a lead, link the lead to the WordPress account that has the same email, and file the phone
 * number in the notes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_quick_add_lead', 'mankai_clients_ajax_quick_add_lead' );

/**
 * The notes a quick-added lead starts with: the phone number as its own line, then the note.
 *
 * @param string $phone Phone number (already sanitized).
 * @param string $notes Note (already sanitized).
 * @return string
 */
function mankai_clients_quick_lead_notes( $phone, $notes ) {
	$parts = array();
	if ( '' !== $phone ) {
		/* translators: %s: the phone number typed in the quick-add form; the line opens the lead's notes */
		$parts[] = sprintf( __( 'Phone: %s', 'mankai-crm' ), $phone );
	}
	if ( '' !== $notes ) {
		$parts[] = $notes;
	}
	return implode( "\n\n", $parts );
}

/**
 * The lead fields for a quick add: name, email, status "new", notes, where it came from, and the account with the same
 * email when there is one.
 *
 * @param string $name  Name.
 * @param string $email Email.
 * @param string $phone Phone number.
 * @param string $notes Note.
 * @return array<string, mixed> Fields for mankai_contact_safe_create_lead().
 */
function mankai_clients_quick_lead_data( $name, $email, $phone, $notes ) {
	$data    = array(
		'client_name'  => $name,
		'client_email' => $email,
		'lead_status'  => 'new',
		'notes'        => mankai_clients_quick_lead_notes( $phone, $notes ),
		'source'       => 'clients_add_page',
	);
	$account = get_user_by( 'email', $email );
	if ( $account ) {
		$data['client_user_id'] = (int) $account->ID;
	}
	return $data;
}

/**
 * Why this person cannot be added as a lead: they already are a client, or already have a lead.
 *
 * @param string $email Email.
 * @return array<string, string> Empty when the lead may be made, otherwise `message` and, for a lead that exists, `lead_url`.
 */
function mankai_clients_quick_lead_refusal( $email ) {
	if ( mankai_contact_is_email_connected_client( $email ) ) {
		return array( 'message' => __( 'This email is already a client.', 'mankai-crm' ) );
	}
	$existing = mankai_contact_find_lead_for_contact( $email, 0 );
	if ( $existing ) {
		return array(
			'message'  => __( 'A lead already exists for this contact.', 'mankai-crm' ),
			'lead_url' => mankai_contact_get_lead_admin_url( $existing ),
		);
	}
	return array();
}

/**
 * AJAX: create a lead from the Add lead dialog. Staff only, nonce checked, answers `lead_id` and `lead_url`.
 *
 * @return void
 */
function mankai_clients_ajax_quick_add_lead() {
	check_ajax_referer( 'mankai_quick_add_lead', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ), 403 );
	}
	if ( ! function_exists( 'mankai_fb_create_lead' ) ) {
		wp_send_json_error( array( 'message' => __( 'Leads are not available.', 'mankai-crm' ) ) );
	}

	$name  = isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '';
	$email = isset( $_POST['client_email'] ) ? sanitize_email( wp_unslash( $_POST['client_email'] ) ) : '';
	$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
	$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

	if ( '' === $name || ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Name and a valid email are required.', 'mankai-crm' ) ) );
	}

	$refusal = mankai_clients_quick_lead_refusal( $email );
	if ( $refusal ) {
		wp_send_json_error( $refusal );
	}

	$lead_id = mankai_contact_safe_create_lead( mankai_clients_quick_lead_data( $name, $email, $phone, $notes ) );
	if ( is_wp_error( $lead_id ) ) {
		wp_send_json_error( array( 'message' => $lead_id->get_error_message() ) );
	}

	wp_send_json_success(
		array(
			'lead_id'  => (int) $lead_id,
			'lead_url' => mankai_contact_get_lead_admin_url( $lead_id ),
		)
	);
}
