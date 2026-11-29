<?php
/**
 * The steps of the public contact form submission, split out of mankai_fb_ajax_contact_form_submit() (booking-form.php):
 * the bot checks, the form and field checks, the duplicate check, the lead, the conversation, and the notifications.
 *
 * Each step sends its own JSON reply and ends the request when it has to stop the submission, as the handler did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Screens a contact form submission for bots: the honeypot field and the per-IP budget.
 *
 * A filled honeypot gets a silent success so bots learn nothing; an exhausted budget gets a 429.
 */
function mankai_fb_contact_submit_screen_bots() {
	// SEC-003: honeypot (silent success so bots learn nothing) + IP budget.
	if ( function_exists( 'mankai_pi_honeypot_tripped' ) && mankai_pi_honeypot_tripped( 'cp_cf_hp' ) ) {
		wp_send_json_success( array( 'message' => __( 'Message sent.', 'mankai-crm' ) ) );
	}
	if ( function_exists( 'mankai_pi_rate_limit' ) ) {
		$rl = mankai_pi_rate_limit( 'contact_submit', array( mankai_pi_client_ip() ), 8, 600 );
		if ( is_wp_error( $rl ) ) {
			wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
		}
	}
}

/**
 * Loads the contact form a submission names, through the filter the page drew it with.
 *
 * @param int    $form_post_id Intake form post id from the request.
 * @param string $form_mode    Contact form mode from the request.
 * @return array<string,mixed> The contact form.
 */
function mankai_fb_contact_submit_load_form( $form_post_id, $form_mode = '' ) {
	if ( ! $form_post_id || ! function_exists( 'mankai_fb_is_contact_form' ) || ! mankai_fb_is_contact_form( $form_post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'This contact form is not valid.', 'mankai-crm' ) ) );
	}

	// The same filter as mankai_fb_render_contact_form_shortcode(): a field it adds is kept, one it takes away is not asked for.
	$form = apply_filters( 'mankai_fb_contact_form_schema', mankai_fb_get_intake_form( $form_post_id ), $form_mode );
	if ( ! $form || ! is_array( $form ) ) {
		wp_send_json_error( array( 'message' => __( 'Form not found.', 'mankai-crm' ) ) );
	}
	return $form;
}

/**
 * Reads and checks the submitted fields: a name, a valid email and a message, the form's own rules, within the per-email budget.
 *
 * @param array<string,mixed> $form The contact form.
 * @return array{0:array<string,string>,1:string,2:string,3:string} The cleaned fields, the name, the email and the message.
 */
function mankai_fb_contact_submit_fields( array $form ) {
	if ( ! check_ajax_referer( 'mankai_contact_submit', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session expired or the security check failed. Please refresh the page and try again.', 'mankai-crm' ) ), 403 );
	}
	$fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? mankai_fb_contact_form_fields( map_deep( map_deep( wp_unslash( $_POST['fields'] ), 'wp_kses_data' ), 'wp_specialchars_decode' ), $form ) : array(); // Markup is taken out as it is read (kses keeps the %20 bytes of a pasted link, and the ampersands are put back); each field is then cleaned by its type.

	$name    = $fields['cf_name'] ?? '';
	$email   = sanitize_email( $fields['cf_email'] ?? '' );
	$message = $fields['cf_message'] ?? '';

	if ( ! $name || ! $email ) {
		wp_send_json_error( array( 'message' => __( 'Name and email are required.', 'mankai-crm' ) ) );
	}
	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'mankai-crm' ) ) );
	}
	if ( ! $message ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a message.', 'mankai-crm' ) ) );
	}
	// The studio's own rules for this form (a question made required, a typed field), checked here as well as in the browser.
	$errors = mankai_fb_contact_submit_form_errors( $form, $fields, $email );
	if ( $errors ) {
		wp_send_json_error(
			array(
				'message' => (string) reset( $errors ),
				'errors'  => $errors,
			)
		);
	}

	// SEC-003: per-email budget (mailbox flood / lead spam control).
	if ( function_exists( 'mankai_pi_rate_limit' ) ) {
		$rl_email = mankai_pi_rate_limit( 'contact_submit_email', array( $email ), 4, 600 );
		if ( is_wp_error( $rl_email ) ) {
			wp_send_json_error( array( 'message' => $rl_email->get_error_message() ), 429 );
		}
	}
	return array( $fields, $name, $email, $message );
}

/**
 * Checks a submission against the form's own rules (a question made required, a typed field).
 *
 * A required question counts only when its field was posted: a visitor on a cached copy of the page from before the
 * studio added it never saw it, so the lead is kept without that answer. The email is checked as the handler cleaned
 * it (sanitize_email()), so an address that cleaning repairs still goes through.
 *
 * @param array<string,mixed>  $form   The contact form.
 * @param array<string,string> $fields The cleaned submitted fields, only the keys that were posted.
 * @param string               $email  The visitor email after sanitize_email().
 * @return array<string,string> Field id => error message, empty when the submission passes.
 */
function mankai_fb_contact_submit_form_errors( array $form, array $fields, $email ) {
	if ( ! function_exists( 'mankai_fb_validate_submission' ) ) {
		return array();
	}
	foreach ( (array) ( $form['steps'] ?? array() ) as $s => $step ) {
		foreach ( (array) ( $step['fields'] ?? array() ) as $f => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			// The answers are stored under sanitize_key( id ), so the check reads them under the same key.
			$id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			$form['steps'][ $s ]['fields'][ $f ]['id'] = $id;
			if ( ! array_key_exists( $id, $fields ) ) {
				$form['steps'][ $s ]['fields'][ $f ]['required'] = false;
			}
		}
	}
	$fields['cf_email'] = (string) $email;
	return mankai_fb_validate_submission( $form, $fields );
}

/**
 * Returns the idempotency key for a submission and thanks a visitor who already sent the same message.
 *
 * @param string $email     Visitor email.
 * @param string $form_mode Contact form mode.
 * @return string The idempotency key, empty when the duplicate check is not available.
 */
function mankai_fb_contact_submit_idempotency( $email, $form_mode ) {
	// Idempotency
	$idem_key = '';
	if ( function_exists( 'mankai_fb_generate_idempotency_key' ) && function_exists( 'mankai_fb_check_duplicate_submission' ) ) {
		$idem_key = mankai_fb_generate_idempotency_key( $email, 'contact_form_' . $form_mode );
		$dup      = mankai_fb_check_duplicate_submission( $email, 'contact_form_' . $form_mode, MANKAI_PORTAL_LEAD_CPT );
		if ( $dup ) {
			wp_send_json_success( array( 'message' => __( 'Thank you! We already have your message.', 'mankai-crm' ) ) );
		}
	}
	return $idem_key;
}

/**
 * Decides how far an account that owns the typed email may be tied to a contact form submission.
 *
 * A typed address proves nothing: only a visitor signed in as the client who owns it is that client. Anyone else
 * leaves the client's own conversation, name and details alone and is recorded for staff, who are told the
 * address matches an account. A studio account is never linked to anything.
 *
 * @param WP_User|false $existing_user The account with the typed email, or false.
 * @return array{account:WP_User|false,staff:bool,trusted:bool} The account; whether it is a studio account; whether the visitor may act as its owner (true too when no account owns the address).
 */
function mankai_fb_contact_submit_account_trust( $existing_user ) {
	$staff   = $existing_user && mankai_portal_user_is_studio_account( $existing_user );
	$trusted = ! $existing_user || ( ! $staff && is_user_logged_in() && absint( get_current_user_id() ) === absint( $existing_user->ID ) );
	return array(
		'account' => $existing_user,
		'staff'   => (bool) $staff,
		'trusted' => (bool) $trusted,
	);
}

/**
 * The note a submission from a visitor who was not signed in carries, so staff see why it was kept apart.
 *
 * @param array{account:WP_User|false,staff:bool,trusted:bool} $trust   From mankai_fb_contact_submit_account_trust().
 * @param string                                               $message Visitor message.
 * @return string The message, with the line that says the address matches an account in front when it does.
 */
function mankai_fb_contact_submit_note_text( array $trust, $message ) {
	if ( $trust['trusted'] || ! $trust['account'] || ! function_exists( 'mankai_conv_inbound_unsigned_match_text' ) ) {
		return (string) $message;
	}
	return mankai_conv_inbound_unsigned_match_text( $trust['account'] ) . "\n" . $message;
}

/**
 * Saves the submission as a lead, reusing the lead that already exists for the email.
 *
 * @param string                                               $name         Visitor name.
 * @param string                                               $email        Visitor email.
 * @param string                                               $message      Visitor message.
 * @param array<string,mixed>                                  $fields       Cleaned submitted fields.
 * @param int                                                  $form_post_id Contact form post id.
 * @param string                                               $idem_key     Idempotency key, may be empty.
 * @param array{account:WP_User|false,staff:bool,trusted:bool} $trust        From mankai_fb_contact_submit_account_trust().
 * @return array{0:int,1:int} The lead id, and the id of the lead that existed before (0 when none).
 */
function mankai_fb_contact_submit_save_lead( $name, $email, $message, array $fields, $form_post_id, $idem_key, array $trust ) {
	// Create lead
	$lead_data = array(
		'client_name'    => $name,
		'client_email'   => $email,
		'lead_status'    => 'new',
		'intake_form_id' => $form_post_id,
		'form_answers'   => $fields,
		'source'         => 'contact_form',
		'notes'          => mankai_fb_contact_submit_note_text( $trust, $message ),
	);

	if ( ! empty( $idem_key ) ) {
		$lead_data['idempotency_key'] = $idem_key;
	}

	// A new lead joins the client account that owns the address (a lead beside an unlinked account makes the address
	// ambiguous), never a studio account.
	if ( $trust['account'] && ! $trust['staff'] ) {
		$lead_data['client_user_id'] = $trust['account']->ID;
	}

	// One lead per email: reuse existing (contact form used to call mankai_fb_create_lead and always insert a new row).
	$existing_lid = function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ? (int) mankai_contact_find_unique_lead_id_by_email_ci( $email ) : 0;
	$lead_id      = function_exists( 'mankai_comm_safe_create_lead' )
		? mankai_comm_safe_create_lead( $lead_data )
		: mankai_fb_create_lead( $lead_data );
	if ( is_wp_error( $lead_id ) ) {
		wp_send_json_error( array( 'message' => __( 'We could not save your message. Please try again in a moment.', 'mankai-crm' ) ) );
	}
	// The marketing box (src/features/forms/consent-box.php). An account is named only for a visitor signed in as its owner.
	if ( function_exists( 'mankai_consent_box_record_from_post' ) ) {
		mankai_consent_box_record_from_post(
			'inquiry',
			$email,
			array(
				'lead_id' => (int) $lead_id,
				'user_id' => $trust['account'] && $trust['trusted'] && ! $trust['staff'] ? (int) $trust['account']->ID : 0,
			)
		);
	}
	return array( (int) $lead_id, $existing_lid );
}

/**
 * Merges this submission into the lead that already existed for the email.
 *
 * Adds the message to the lead's notes with a time stamp and refreshes its answers, instead of leaving stale
 * data or a duplicate profile.
 *
 * A visitor who is not signed in as the account that owns the address only adds a line to the notes: the name,
 * answers and account link on file stay as they are.
 *
 * @param int                                                  $lead_id      The lead the submission was saved to.
 * @param int                                                  $existing_lid The lead that existed before, 0 when none.
 * @param array{account:WP_User|false,staff:bool,trusted:bool} $trust        From mankai_fb_contact_submit_account_trust().
 * @param string                                               $name         Visitor name.
 * @param string                                               $message      Visitor message.
 * @param array<string,mixed>                                  $fields       Cleaned submitted fields.
 * @param int                                                  $form_post_id Contact form post id.
 */
function mankai_fb_contact_submit_merge_lead( $lead_id, $existing_lid, array $trust, $name, $message, array $fields, $form_post_id ) {
	// Merge this submission into the existing lead instead of leaving stale data / duplicate profiles.
	if ( $existing_lid && $lead_id === $existing_lid && function_exists( 'mankai_fb_update_lead' ) ) {
		$old_notes = (string) get_post_meta( $lead_id, 'mankai_notes', true );
		$stamp     = current_time( 'mysql' );
		$append    = trim( mankai_fb_contact_submit_note_text( $trust, $message ) );
		$note_line = '' !== $append ? '[' . $stamp . '] ' . $append : '';
		$new_notes = '' === trim( $old_notes ) && '' !== $note_line
			? $note_line
			: ( '' !== $note_line ? $old_notes . ( '' !== $old_notes ? "\n\n" : '' ) . $note_line : $old_notes );

		if ( $trust['trusted'] ) {
			$merge = array(
				'form_answers'   => $fields,
				'intake_form_id' => $form_post_id,
				'source'         => 'contact_form',
			);
			if ( ! absint( get_post_meta( $lead_id, 'mankai_converted_to', true ) ) ) {
				$merge['client_name'] = $name;
			}
			if ( $trust['account'] && ! absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) ) ) {
				$merge['client_user_id'] = (int) $trust['account']->ID;
			}
			mankai_fb_update_lead( $lead_id, $merge );
		}
		// Notes can be multi-line; avoid sanitize_text_field stripping newlines in mankai_fb_update_lead.
		update_post_meta( $lead_id, 'mankai_notes', $new_notes );
	}
}

/**
 * Starts the Messages conversation for a submission: one per contact, ambiguous emails stay unbound.
 *
 * Only a visitor signed in as the client who owns the address gets identity proof (and so that client's own
 * conversation). Anyone else gets a thread of their own that staff alone can read, with a note saying why.
 *
 * @param int                                                  $lead_id The lead the submission was saved to.
 * @param array{account:WP_User|false,staff:bool,trusted:bool} $trust   From mankai_fb_contact_submit_account_trust().
 * @param string                                               $name    Visitor name.
 * @param string                                               $email   Visitor email.
 * @param array<string,mixed>                                  $fields  Cleaned submitted fields.
 * @param string                                               $message Visitor message.
 * @return int The conversation id, 0 when none was started.
 */
function mankai_fb_contact_submit_ingest( $lead_id, array $trust, $name, $email, array $fields, $message ) {
	// Inbound conversation: one per contact. Ambiguous emails stay unbound.
	$conversation_id = 0;
	if ( function_exists( 'mankai_conv_ingest_submission' ) ) {
		$subject  = sprintf( /* translators: %s: name entered on the contact form. */ __( 'Contact form: %s', 'mankai-crm' ), $name );
		$body     = function_exists( 'mankai_conv_inbound_format_fields' )
			? mankai_conv_inbound_format_fields( $fields )
			: (string) $message;
		$owner_id = $trust['account'] && $trust['trusted'] ? absint( $trust['account']->ID ) : 0;
		$ingested = mankai_conv_ingest_submission(
			array(
				'email'           => $email,
				'display_name'    => $name,
				'wp_user_id'      => $owner_id,
				'identity_proof'  => mankai_conv_inbound_session_proof( $owner_id ),
				'lead_id'         => $lead_id,
				'origin'          => 'form',
				'subject'         => $subject,
				'body_text'       => $body,
				'ctx_surface'     => 'form',
				'ctx_object_type' => 'lead',
				'ctx_object_id'   => $lead_id,
				'ctx_title'       => $subject,
			)
		);
		if ( ! empty( $ingested['conversation_id'] ) ) {
			$conversation_id = (int) $ingested['conversation_id'];
			update_post_meta( $lead_id, '_mankai_conversation_id', $conversation_id );
			if ( $trust['account'] && ! $trust['trusted'] ) {
				mankai_conv_inbound_note_unsigned_match( $conversation_id, $trust['account'] );
			}

			// An ambiguous address shares one thread among everyone who typed it: the chat bubble never gets that one.
			if ( in_array( (string) ( $ingested['identity_state'] ?? '' ), array( 'asserted', 'verified' ), true ) ) {
				mankai_fb_contact_submit_hand_to_widget( $conversation_id );
			}
		}
	}
	return $conversation_id;
}

/**
 * Hands the visitor's own thread to the chat widget: their isolated thread for the address they typed, or their own
 * conversation when they are signed in as its owner. The ingest path keys an isolated thread on a derived scope
 * uuid, which the widget's resume lookup (raw visitor_uuid) can never match, so the id is pinned into the signed
 * visitor cookie, with the thread's session so the widget can write to it. admin-ajax has not sent headers yet at
 * this point, so setcookie() still lands.
 *
 * @param int $conversation_id The visitor's own conversation.
 */
function mankai_fb_contact_submit_hand_to_widget( $conversation_id ) {
	if ( ! function_exists( 'mankai_conv_public_ensure_visitor' ) || ! function_exists( 'mankai_conv_public_write_visitor_cookie' ) ) {
		return;
	}
	$visitor                    = mankai_conv_public_ensure_visitor();
	$visitor['conversation_id'] = $conversation_id;
	mankai_conv_public_write_visitor_cookie( $visitor );
	$participant = function_exists( 'mankai_conv_claim_client_participant_id' ) ? absint( mankai_conv_claim_client_participant_id( $conversation_id ) ) : 0;
	if ( $participant && function_exists( 'mankai_conv_start_session_for_participant' ) ) {
		mankai_conv_start_session_for_participant( $conversation_id, $participant );
	}
}

/**
 * Tells the studio about a contact form message and runs what follows it: the hook and the form's workflow.
 *
 * @param int                 $lead_id   The lead the submission was saved to.
 * @param array<string,mixed> $form      The contact form.
 * @param string              $form_mode Contact form mode.
 * @param string              $name      Visitor name.
 * @param string              $email     Visitor email.
 * @param string              $message   Visitor message.
 * @param array<string,mixed> $fields    Cleaned submitted fields.
 */
function mankai_fb_contact_submit_notify( $lead_id, array $form, $form_mode, $name, $email, $message, array $fields ) {
	// Tell the studio at its own address; its reply goes straight to the visitor. (Never with no
	// address: the email would then go to the visitor.)
	$studio_email = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : '';
	if ( '' !== $studio_email && function_exists( 'mankai_portal_email_events_send_event' ) ) {
		mankai_portal_email_events_send_event(
			'contact_form_received',
			array(
				'_override_recipient' => $studio_email,
				'reply_to'            => $email,
				'client_name'         => $name,
				'client_email'        => $email,
				'message'             => $message,
				'admin_url'           => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'leads' ) : admin_url(),
			)
		);
	}

	// The inquiry auto-reply to the visitor is sent from this hook (mankai-crm-email-events.php).
	do_action( 'mankai_portal_contact_form_submitted', $lead_id, $email, $fields, $form_mode );

	if ( $form && ! empty( $form['settings']['on_submit_workflow'] ) && function_exists( 'mankai_portal_wf_execute' ) ) {
		mankai_portal_wf_execute( sanitize_key( $form['settings']['on_submit_workflow'] ), $lead_id );
	}
}
