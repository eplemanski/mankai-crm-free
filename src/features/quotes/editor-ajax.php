<?php
/**
 * The quote editor's AJAX (route `quotes-edit`, editor.php): the live preview
 * and the save, which can also send the quote.
 *
 * Both read the form through mankai_quote_input_fields() (input.php), and the
 * preview prices it with mankai_quote_totals() (totals.php), so the page never
 * does money math itself and the preview is what saving stores. Each handler
 * checks the nonce first, then the finance permission, then that the quote is
 * one this user may edit.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_quote_editor_preview', 'mankai_quote_ajax_editor_preview' );
add_action( 'wp_ajax_mankai_quote_editor_save', 'mankai_quote_ajax_editor_save' );

/**
 * The nonce action the editor's requests carry.
 *
 * @return string
 */
function mankai_quote_editor_nonce_action() {
	return 'cp_quote_editor';
}

/**
 * Send a handler's result as JSON (ends the request).
 *
 * @param array<string,mixed>|WP_Error $result Response data, or the reason it was refused.
 * @return void
 */
function mankai_quote_editor_send_json( $result ) {
	if ( is_wp_error( $result ) ) {
		$statuses = array(
			'bad_nonce' => 403,
			'forbidden' => 403,
			'locked'    => 409,
		);
		wp_send_json_error(
			array(
				'code'    => $result->get_error_code(),
				'message' => $result->get_error_message(),
			),
			$statuses[ $result->get_error_code() ] ?? 400
		);
	}
	wp_send_json_success( $result );
}

/**
 * Whether the current user may preview or save this quote: the finance
 * permission; for a new quote, nothing more; for an existing one, that it is
 * a quote this user may open and, to save, that it can still change.
 *
 * @param int  $quote_id Quote post ID; 0 for a new quote.
 * @param bool $to_save  Whether the quote must still be editable.
 * @return true|WP_Error
 */
function mankai_quote_editor_check_access( $quote_id, $to_save ) {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		return new WP_Error( 'forbidden', __( 'You are not allowed to manage quotes.', 'mankai-crm' ) );
	}
	$quote_id = absint( $quote_id );
	if ( ! $quote_id ) {
		return true;
	}
	if ( ! mankai_quote_editor_can_open( $quote_id ) ) {
		return new WP_Error( 'forbidden', __( 'You are not allowed to edit this quote.', 'mankai-crm' ) );
	}
	if ( $to_save && ! mankai_quote_is_editable( (array) mankai_quote_get( $quote_id ) ) ) {
		return new WP_Error( 'locked', __( 'This quote was answered, so it can no longer change. Start a new quote from a copy instead.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * The quote ID the request is about.
 *
 * @return int
 */
function mankai_quote_editor_posted_id() {
	return isset( $_POST['cp_quote_id'] ) ? absint( wp_unslash( $_POST['cp_quote_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers check the nonce first.
}

/**
 * AJAX: the preview for the posted fields (the quote sheet).
 *
 * @return void
 */
function mankai_quote_ajax_editor_preview() {
	if ( false === check_ajax_referer( mankai_quote_editor_nonce_action(), 'nonce', false ) ) {
		mankai_quote_editor_send_json( new WP_Error( 'bad_nonce', __( 'This page has expired. Reload it and try again.', 'mankai-crm' ) ) );
	}
	// Slashed; mankai_quote_input_fields() unslashes and sanitizes each field.
	mankai_quote_editor_send_json( mankai_quote_editor_preview( mankai_quote_editor_posted_id(), $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- sanitized field by field downstream.
}

/**
 * The preview for a form's fields: the quote sheet, after the editor's checks. The AJAX preview and the app's
 * `preview` (src/app/resources/quote-editor.php) both come here.
 *
 * @param int                 $quote_id Quote post ID; 0 for a new quote.
 * @param array<string,mixed> $input    The form's fields, slashed as $_POST is.
 * @return array{html:string}|WP_Error
 */
function mankai_quote_editor_preview( $quote_id, array $input ) {
	$quote_id = absint( $quote_id );
	$allowed  = mankai_quote_editor_check_access( $quote_id, false );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$model = mankai_quote_sheet_model_from_input( $input, $quote_id );
	return array( 'html' => mankai_quote_sheet_html( $model, 'screen' ) );
}

/**
 * Save a form's fields to a quote (made when new), and send it when asked: a draft or a quote with changes
 * requested is sent, a sent one is sent again. A send that fails still returns the saved quote, so the next try
 * updates it instead of making another. The AJAX save and the app's `save` both come here.
 *
 * @param int                 $quote_id Quote post ID; 0 for a new quote.
 * @param array<string,mixed> $input    The form's fields, slashed as $_POST is.
 * @param bool                $send     Send it after saving.
 * @return array<string,mixed>|WP_Error mankai_quote_editor_saved_reply().
 */
function mankai_quote_editor_save( $quote_id, array $input, $send ) {
	$quote_id = absint( $quote_id );
	$allowed  = mankai_quote_editor_check_access( $quote_id, true );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$fields = mankai_quote_input_fields( $input ); // Unslashed and sanitized field by field.
	if ( $quote_id ) {
		mankai_quote_update( $quote_id, $fields );
	} else {
		$quote_id = mankai_quote_create( $fields );
	}
	if ( ! $quote_id ) {
		return new WP_Error( 'save', __( 'The quote could not be saved. Try again.', 'mankai-crm' ) );
	}
	return mankai_quote_editor_saved_reply( $quote_id, $send ? mankai_quote_editor_send_now( $quote_id ) : null );
}

/**
 * AJAX: save the quote, and send it when asked (`send=1`).
 *
 * @return void
 */
function mankai_quote_ajax_editor_save() {
	if ( false === check_ajax_referer( mankai_quote_editor_nonce_action(), 'nonce', false ) ) {
		mankai_quote_editor_send_json( new WP_Error( 'bad_nonce', __( 'This page has expired. Reload it and try again.', 'mankai-crm' ) ) );
	}
	$send = ! empty( $_POST['send'] );
	// Slashed; unslashed and sanitized field by field.
	mankai_quote_editor_send_json( mankai_quote_editor_save( mankai_quote_editor_posted_id(), $_POST, $send ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- sanitized field by field downstream.
}

/**
 * Send (or resend) a just-saved quote.
 *
 * @param int $quote_id Quote post ID.
 * @return true|WP_Error
 */
function mankai_quote_editor_send_now( $quote_id ) {
	$quote = mankai_quote_get( $quote_id );
	return 'sent' === mankai_quote_stored_status( (array) $quote ) ? mankai_quote_resend_to_client( $quote_id ) : mankai_quote_deliver_to_client( $quote_id );
}

/**
 * What the editor needs after a save.
 *
 * @param int                $quote_id Quote post ID.
 * @param true|WP_Error|null $send     The send's result, null when none was asked.
 * @return array<string,mixed>
 */
function mankai_quote_editor_saved_reply( $quote_id, $send ) {
	$quote = (array) mankai_quote_get( $quote_id );
	$title = trim( (string) ( $quote['title'] ?? '' ) );
	if ( null === $send ) {
		$notice = __( 'Quote saved.', 'mankai-crm' );
	} elseif ( true === $send ) {
		$notice = __( 'Quote saved and sent to the client.', 'mankai-crm' );
	} else {
		/* translators: %s: why the email did not go out */
		$notice = sprintf( __( 'Quote saved, but not sent: %s', 'mankai-crm' ), $send->get_error_message() );
	}

	return array(
		'id'        => (int) $quote_id,
		'status'    => mankai_quote_stored_status( $quote ),
		'sent'      => true === $send,
		'send_fail' => is_wp_error( $send ),
		'notice'    => $notice,
		'heading'   => '' !== $title ? $title : __( 'Edit quote', 'mankai-crm' ),
		'view_url'  => mankai_quote_portal_view_url( $quote_id ),
		'edit_url'  => mankai_quote_editor_url( $quote_id ),
	);
}

/**
 * Data for assets/js/quote-editor.js (window.cpQuoteEditor).
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return array<string,mixed>
 */
function mankai_quote_editor_script_data( array $ctx ) {
	return array(
		'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
		'nonce'         => wp_create_nonce( mankai_quote_editor_nonce_action() ),
		'previewAction' => 'mankai_quote_editor_preview',
		'saveAction'    => 'mankai_quote_editor_save',
		'locked'        => empty( $ctx['locked'] ) ? '0' : '1',
		'status'        => (string) $ctx['status'],
		'sessionTypes'  => mankai_quote_editor_session_types( (string) ( $ctx['quote']['session_type'] ?? '' ) ),
		'i18n'          => array(
			'save'          => __( 'Save', 'mankai-crm' ),
			'saving'        => __( 'Saving…', 'mankai-crm' ),
			'sending'       => __( 'Sending…', 'mankai-crm' ),
			'resend'        => __( 'Save & resend', 'mankai-crm' ),
			'savedTitle'    => __( 'Saved', 'mankai-crm' ),
			'sentTitle'     => __( 'Sent', 'mankai-crm' ),
			'failedTitle'   => __( 'Not saved', 'mankai-crm' ),
			'notSentTitle'  => __( 'Saved, not sent', 'mankai-crm' ),
			'failed'        => __( 'The quote could not be saved. Check your connection and try again.', 'mankai-crm' ),
			'needClient'    => __( 'Choose who the quote is for before you send it.', 'mankai-crm' ),
			'sendTitle'     => __( 'Send this quote?', 'mankai-crm' ),
			'sendMessage'   => mankai_quote_send_confirm_message(),
			'resendMessage' => __( 'The client gets the new version by email.', 'mankai-crm' ),
			'sendConfirm'   => __( 'Send', 'mankai-crm' ),
			'cancel'        => __( 'Cancel', 'mankai-crm' ),
			'updating'      => __( 'Updating…', 'mankai-crm' ),
			'previewFailed' => __( 'The preview could not update. Your changes are still here.', 'mankai-crm' ),
			'typeLineTitle' => __( 'Add the session type as a line?', 'mankai-crm' ),
			/* translators: 1: session type name, 2: its price, e.g. $250.00 */
			'typeLineAsk'   => __( '%1$s costs %2$s. Your quote already has priced lines: add it only if they don\'t already cover the session.', 'mankai-crm' ),
			'typeLineAdd'   => __( 'Add the line', 'mankai-crm' ),
			'typeLineSkip'  => __( 'Don\'t add', 'mankai-crm' ),
			'typeLineDone'  => __( 'Line added', 'mankai-crm' ),
			/* translators: 1: session type name, 2: its price, e.g. $250.00 */
			'typeLineAdded' => __( '%1$s (%2$s) is now a line on Items. Remove it there if the quote should not charge it.', 'mankai-crm' ),
		),
	);
}
