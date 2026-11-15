<?php
/**
 * The invoice editor's AJAX (route `invoices-edit`, editor.php): the live
 * preview and the save.
 *
 * Both read the form's fields, which carry the names
 * mankai_portal_save_general_invoice_core() reads. The preview renders them with
 * mankai_portal_invoice_sheet_model_from_input() (sheet-input.php), which adds up
 * the money with the helpers the save and the ledger run, so the page never
 * does money math itself. Each handler checks the nonce first, then the
 * finance permission, then that the invoice is one this user may edit.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_portal_invoice_editor_preview', 'mankai_portal_ajax_invoice_editor_preview' );
add_action( 'wp_ajax_mankai_portal_invoice_editor_save', 'mankai_portal_ajax_invoice_editor_save' );

/**
 * The error for a missing or expired nonce.
 *
 * @return WP_Error
 */
function mankai_portal_invoice_editor_bad_nonce() {
	return new WP_Error( 'bad_nonce', __( 'This page has expired. Reload it and try again.', 'mankai-crm' ) );
}

/**
 * HTTP status for an editor error code.
 *
 * @param string $code WP_Error code.
 * @return int
 */
function mankai_portal_invoice_editor_error_status( $code ) {
	$statuses = array(
		'bad_nonce'      => 403,
		'forbidden'      => 403,
		'invoice_locked' => 409,
	);
	return $statuses[ (string) $code ] ?? 400;
}

/**
 * Send a handler's result as JSON (ends the request).
 *
 * @param array<string,mixed>|WP_Error $result Response data, or the reason it was refused.
 * @return void
 */
function mankai_portal_invoice_editor_send( $result ) {
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'code'    => $result->get_error_code(),
				'message' => $result->get_error_message(),
			),
			mankai_portal_invoice_editor_error_status( $result->get_error_code() )
		);
	}
	wp_send_json_success( $result );
}

/**
 * Whether the current user may preview or save this invoice.
 *
 * Finance permission always; for an existing invoice also that it is a
 * standalone invoice (mankai_crm_invoice) this user may open, and, to save, that it
 * has no completed payments (the payments lock).
 *
 * @param int  $invoice_id Invoice post ID; 0 for a new invoice.
 * @param bool $to_save    Whether the payments lock applies.
 * @return true|WP_Error
 */
function mankai_portal_invoice_editor_check_access( $invoice_id, $to_save ) {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		return new WP_Error( 'forbidden', __( 'You are not allowed to manage invoices.', 'mankai-crm' ) );
	}
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id ) {
		return true;
	}
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return new WP_Error( 'not_invoice', __( 'Sessions are billed from their own workspace. Open the session to change its charges.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_user_can_staff_access_invoice( get_current_user_id(), $invoice_id ) ) {
		return new WP_Error( 'forbidden', __( 'You are not allowed to edit this invoice.', 'mankai-crm' ) );
	}
	if ( $to_save && mankai_portal_entity_has_completed_payments( $invoice_id ) ) {
		return new WP_Error( 'invoice_locked', __( 'This invoice has payments, so its charges are locked.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * The preview for the posted fields: the invoice sheet, which carries each
 * line's total (the pane shows none).
 *
 * @param array<string,mixed> $input      The request fields, still slashed.
 * @param int                 $invoice_id Invoice being edited; 0 for a new one.
 * @return array{html:string}|WP_Error
 */
function mankai_portal_invoice_editor_preview( array $input, $invoice_id ) {
	$allowed = mankai_portal_invoice_editor_check_access( $invoice_id, false );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$model = mankai_portal_invoice_sheet_model_from_input( $input, absint( $invoice_id ) );
	return array( 'html' => mankai_portal_invoice_sheet_html( $model, 'screen' ) );
}

/**
 * A new invoice starts as a draft post, as the admin-post save does; the save core then fills it in.
 *
 * @return int|WP_Error Post ID.
 */
function mankai_portal_invoice_editor_create_draft() {
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return new WP_Error( 'unavailable', __( 'Invoices are not set up on this site.', 'mankai-crm' ) );
	}
	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_INVOICE_CPT,
			'post_status' => 'draft',
			'post_title'  => __( 'General invoice', 'mankai-crm' ),
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return new WP_Error( 'create_failed', __( 'The invoice could not be created. Try again.', 'mankai-crm' ) );
	}
	return (int) $post_id;
}

/**
 * What the save tells staff.
 *
 * @param array<string,mixed> $result mankai_portal_save_general_invoice_core() result.
 * @return string
 */
function mankai_portal_invoice_editor_save_notice( array $result ) {
	$notice = ! empty( $result['save_as_draft'] )
		? __( 'Draft saved. Only your team can see it.', 'mankai-crm' )
		: __( 'Invoice saved. Your client can see it.', 'mankai-crm' );
	if ( ! empty( $result['emailed'] ) ) {
		$notice .= ' ' . __( 'They were emailed a link to it.', 'mankai-crm' );
	}
	if ( ! empty( $result['tax_zero'] ) ) {
		$notice .= ' ' . __( 'Sales tax is on, but your rate is 0%, so no tax was added.', 'mankai-crm' );
	}
	return $notice;
}

/**
 * Whether opening this invoice emails the client: the invoice_ready email is switched on and has not gone for it
 * yet. The editor says so beside the Open choice and asks before a save that does.
 *
 * @param int $invoice_id Invoice post ID; 0 for a new invoice.
 * @return bool
 */
function mankai_portal_invoice_ready_email_is_on( $invoice_id ) {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_config' ) || ! function_exists( 'mankai_portal_email_events_trigger' ) ) {
		return false;
	}
	$config = mankai_portal_email_events_get_event_config( 'invoice_ready' );
	return ! empty( $config['enabled'] ) && '' === (string) get_post_meta( absint( $invoice_id ), '_mankai_invoice_ready_sent', true );
}

/**
 * Email the client once when this invoice is published for them.
 *
 * A draft, a canceled invoice, a later save, and a template that is switched
 * off send nothing. The sent flag is written only after a send that worked.
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool Whether the email went.
 */
function mankai_portal_invoice_ready_maybe_send( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id || ! function_exists( 'get_post' ) || ! mankai_portal_invoice_is_client_visible( $invoice_id ) || ! mankai_portal_invoice_ready_email_is_on( $invoice_id ) ) {
		return false;
	}
	$user_id = absint( get_post_meta( $invoice_id, 'mankai_client_user_id', true ) );
	$user    = $user_id ? get_userdata( $user_id ) : false;
	$email   = ( $user && ! empty( $user->user_email ) ) ? sanitize_email( (string) $user->user_email ) : '';
	if ( ! is_email( $email ) ) {
		return false;
	}
	$name   = ( $user && ! empty( $user->display_name ) ) ? sanitize_text_field( (string) $user->display_name ) : '';
	$result = mankai_portal_email_events_trigger(
		'invoice_ready',
		array(
			'project_id'          => $invoice_id,
			'entity_id'           => $invoice_id,
			'invoice_id'          => $invoice_id,
			'client_user_id'      => $user_id,
			'client_email'        => $email,
			'client_name'         => $name,
			'_override_recipient' => $email,
		)
	);
	if ( empty( $result['ok'] ) ) {
		return false;
	}
	update_post_meta( $invoice_id, '_mankai_invoice_ready_sent', current_time( 'mysql' ) );
	return true;
}

/**
 * Whether the posted rows leave this invoice with at least one priced line. Rows with no quantity or price are
 * left off when the lines are stored, so an editor with nothing filled in has none.
 *
 * @param int                 $invoice_id Invoice post ID; 0 for a new invoice.
 * @param array<string,mixed> $input      The editor's fields, slashed as $_POST is.
 * @return bool
 */
function mankai_portal_invoice_editor_posted_lines_exist( $invoice_id, array $input ) {
	// Each field is unslashed and sanitized in mankai_portal_invoice_line_items_from_request().
	$rows = isset( $input['cp_general_invoice_rows'] ) ? $input['cp_general_invoice_rows'] : array();
	return array() !== mankai_portal_invoice_line_items_from_request( $rows, mankai_portal_invoice_line_items_stored( $invoice_id ) );
}

/**
 * Save the posted fields to an invoice, creating it first when new.
 *
 * The fields ($input, or $_POST) are read by mankai_portal_save_general_invoice_core();
 * the due date is then stored with mankai_portal_invoice_set_due_date() ('' clears
 * it, so the Settings default applies). A new invoice that fails validation is
 * deleted again, as the admin-post save does. The AJAX save and the app's `save`
 * (src/app/resources/invoice-editor.php) both come here.
 *
 * @param int                      $invoice_id Invoice post ID; 0 for a new invoice.
 * @param string                   $due        Y-m-d, or '' for the Settings default.
 * @param array<string,mixed>|null $input      The editor's fields, slashed as $_POST is; null reads $_POST.
 * @return array{id:int,status:string,notice:string,heading:string,view_url:string,edit_url:string}|WP_Error
 */
function mankai_portal_invoice_editor_save( $invoice_id, $due, $input = null ) {
	$invoice_id = absint( $invoice_id );
	$input      = is_array( $input ) ? $input : $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller verified the nonce; each field is sanitized where it is read.
	$allowed    = mankai_portal_invoice_editor_check_access( $invoice_id, true );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$due = trim( (string) $due );
	if ( '' !== $due && ! mankai_portal_invoice_sheet_is_ymd( $due ) ) {
		return new WP_Error( 'bad_due_date', __( 'The due date is not a real date.', 'mankai-crm' ) );
	}

	// An invoice with nothing to bill is refused before a draft post is made for it (drafts included).
	if ( ! mankai_portal_invoice_editor_posted_lines_exist( $invoice_id, $input ) ) {
		return new WP_Error( 'no_lines', __( 'Add at least one line with a price before saving this invoice.', 'mankai-crm' ) );
	}

	$is_new        = 0 === $invoice_id;
	$was_published = ! $is_new && 'publish' === get_post_status( $invoice_id );
	if ( $is_new ) {
		$invoice_id = mankai_portal_invoice_editor_create_draft();
		if ( is_wp_error( $invoice_id ) ) {
			return $invoice_id;
		}
	}

	$result = mankai_portal_save_general_invoice_core( $invoice_id, $is_new, $input );
	if ( is_wp_error( $result ) ) {
		if ( $is_new ) {
			wp_delete_post( $invoice_id, true );
		}
		return $result;
	}
	mankai_portal_invoice_set_due_date( $invoice_id, $due );
	// Only the save that publishes it: invoices published before invoice_ready existed have no sent flag.
	$result['emailed'] = empty( $result['save_as_draft'] ) && ! $was_published && mankai_portal_invoice_ready_maybe_send( $invoice_id );

	return array(
		'id'       => $invoice_id,
		'status'   => empty( $result['save_as_draft'] ) ? 'open' : 'draft',
		'notice'   => mankai_portal_invoice_editor_save_notice( $result ),
		'heading'  => (string) get_post_field( 'post_title', $invoice_id, 'raw' ),
		'view_url' => function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ? mankai_portal_get_admin_invoice_account_detail_url( $invoice_id ) : '',
		'edit_url' => mankai_portal_invoice_editor_url( $invoice_id ),
	);
}

/**
 * AJAX: the preview for the form's current fields.
 *
 * @return void
 */
function mankai_portal_ajax_invoice_editor_preview() {
	if ( false === check_ajax_referer( 'mankai_portal_invoice_editor', 'nonce', false ) ) {
		mankai_portal_invoice_editor_send( mankai_portal_invoice_editor_bad_nonce() );
		return;
	}
	$invoice_id = isset( $_POST['cp_general_invoice_id'] ) ? absint( wp_unslash( $_POST['cp_general_invoice_id'] ) ) : 0;
	// The fields go in slashed: mankai_portal_invoice_sheet_model_from_input() unslashes and sanitizes each one, as the save does.
	mankai_portal_invoice_editor_send( mankai_portal_invoice_editor_preview( $_POST, $invoice_id ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- sanitized field by field downstream.
}

/**
 * AJAX: save the form.
 *
 * @return void
 */
function mankai_portal_ajax_invoice_editor_save() {
	if ( false === check_ajax_referer( 'mankai_portal_invoice_editor', 'nonce', false ) ) {
		mankai_portal_invoice_editor_send( mankai_portal_invoice_editor_bad_nonce() );
		return;
	}
	$invoice_id = isset( $_POST['cp_general_invoice_id'] ) ? absint( wp_unslash( $_POST['cp_general_invoice_id'] ) ) : 0;
	$due        = isset( $_POST['cp_general_invoice_due_date'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_general_invoice_due_date'] ) ) : '';
	mankai_portal_invoice_editor_send( mankai_portal_invoice_editor_save( $invoice_id, $due ) );
}
