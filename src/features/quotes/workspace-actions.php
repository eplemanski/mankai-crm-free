<?php
/**
 * What staff do to a quote from its view (the quotes workspace, right pane):
 * send, resend, extend, mark accepted, mark declined and delete. The buttons
 * and menu are in workspace-provider.php, the script in assets/js/quote-workspace.js.
 *
 * Every handler checks the nonce, the finance permission (quotes set prices
 * and accepting one books a paid session) and that the post is a quote this
 * user may see, before it does anything. What each action does, its rules and
 * its words are one function, mankai_quote_staff_action(), which the
 * browser-drawn quotes list (src/app/resources/quotes.php) calls too. Every
 * action that changed something drops the list's cached counts and rows, so the
 * list shows the quote as it now is.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_quote_send', 'mankai_quote_ajax_send' );
add_action( 'wp_ajax_mankai_quote_resend', 'mankai_quote_ajax_resend' );
add_action( 'wp_ajax_mankai_quote_extend', 'mankai_quote_ajax_extend' );
add_action( 'wp_ajax_mankai_quote_mark_accepted', 'mankai_quote_ajax_mark_accepted' );
add_action( 'wp_ajax_mankai_quote_mark_declined', 'mankai_quote_ajax_mark_declined' );
add_action( 'wp_ajax_mankai_quote_delete', 'mankai_quote_ajax_delete' );

/**
 * The nonce action the view's buttons carry.
 *
 * @return string
 */
function mankai_quote_actions_nonce_action() {
	return 'cp_quote_actions';
}

/**
 * Check the request and return the quote it is about, or send the error and stop.
 *
 * @return array<string,mixed> mankai_quote_get() row.
 */
function mankai_quote_ajax_guard() {
	if ( false === check_ajax_referer( mankai_quote_actions_nonce_action(), '_ajax_nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'mankai-crm' ) ), 403 );
	}
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change quotes.', 'mankai-crm' ) ), 403 );
	}
	$quote_id = isset( $_POST['quote_id'] ) ? absint( wp_unslash( $_POST['quote_id'] ) ) : 0;
	$quote    = $quote_id ? mankai_quote_get( $quote_id ) : null;
	if ( ! $quote ) {
		wp_send_json_error( array( 'message' => __( 'Quote not found.', 'mankai-crm' ) ), 404 );
	}
	if ( ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), $quote_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change this quote.', 'mankai-crm' ) ), 403 );
	}
	return $quote;
}

/**
 * An action's outcome.
 *
 * @param bool                $ok      Whether it was done.
 * @param string              $message What to tell staff.
 * @param array<string,mixed> $data    What else the answer carries (session_id, undo).
 * @param int                 $status  For a refusal: 400 (a rule said no), 404 or 500.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_outcome( $ok, $message, array $data = array(), $status = 0 ) {
	return array(
		'ok'      => (bool) $ok,
		'message' => (string) $message,
		'data'    => $data,
		'status'  => $ok ? 200 : (int) $status,
	);
}

/**
 * Do one staff action on a quote, by the same rules wherever it is asked from (the view's script, the
 * browser-drawn list). The caller has already checked the nonce and that this person may change this quote.
 * An action that changed something drops the quotes list's cached counts and rows.
 *
 * @param string              $action   send | resend | extend | accept | decline | delete.
 * @param int                 $quote_id Quote ID.
 * @param array<string,mixed> $args     decline: `reason`; delete: `confirm_sent_delete` (bool).
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_staff_action( $action, $quote_id, array $args = array() ) {
	$quote = mankai_quote_get( absint( $quote_id ) );
	if ( ! $quote ) {
		return mankai_quote_action_outcome( false, __( 'Quote not found.', 'mankai-crm' ), array(), 404 );
	}
	$runs    = array(
		'send'    => 'mankai_quote_action_send',
		'resend'  => 'mankai_quote_action_resend',
		'extend'  => 'mankai_quote_action_extend',
		'accept'  => 'mankai_quote_action_accept',
		'decline' => 'mankai_quote_action_decline',
		'delete'  => 'mankai_quote_action_delete',
	);
	$outcome = isset( $runs[ $action ] )
		? call_user_func( $runs[ $action ], $quote, $args )
		: mankai_quote_action_outcome( false, __( 'Something went wrong', 'mankai-crm' ), array(), 400 );
	if ( $outcome['ok'] && function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
	return $outcome;
}

/**
 * Send a draft (or a quote with changes requested) to the client.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_send( array $quote ) {
	$result = mankai_quote_deliver_to_client( (int) $quote['id'] );
	return is_wp_error( $result )
		? mankai_quote_action_outcome( false, $result->get_error_message(), array(), 400 )
		: mankai_quote_action_outcome( true, __( 'Quote sent to the client.', 'mankai-crm' ) );
}

/**
 * Send a sent quote again.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_resend( array $quote ) {
	$result = mankai_quote_resend_to_client( (int) $quote['id'] );
	return is_wp_error( $result )
		? mankai_quote_action_outcome( false, $result->get_error_message(), array(), 400 )
		: mankai_quote_action_outcome( true, __( 'Quote sent to the client again.', 'mankai-crm' ) );
}

/**
 * Give a sent quote a fresh validity.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_extend( array $quote ) {
	$until = mankai_quote_extend( (int) $quote['id'] );
	if ( is_wp_error( $until ) ) {
		return mankai_quote_action_outcome( false, $until->get_error_message(), array(), 400 );
	}
	$message = '' === $until
		? __( 'The quote no longer expires.', 'mankai-crm' )
		/* translators: %s: new valid-until date. */
		: sprintf( __( 'The quote is now valid until %s. Resend it to let the client know.', 'mankai-crm' ), (string) wp_date( (string) get_option( 'date_format' ), (int) mankai_quote_valid_until_end_timestamp( $until ) ) );
	return mankai_quote_action_outcome( true, $message );
}

/**
 * Record that the client accepted: the session is created.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_accept( array $quote ) {
	$result = mankai_quote_staff_accept( (int) $quote['id'], get_current_user_id() );
	if ( empty( $result['ok'] ) ) {
		return mankai_quote_action_outcome( false, (string) ( $result['error'] ?? __( 'The quote could not be accepted.', 'mankai-crm' ) ), array(), 400 );
	}
	return mankai_quote_action_outcome( true, __( 'Quote accepted. Its session is booked.', 'mankai-crm' ), array( 'session_id' => (int) $result['entity_id'] ) );
}

/**
 * Record that the client said no.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param array<string,mixed> $args  `reason`: why, if they said.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_decline( array $quote, array $args ) {
	if ( ! mankai_quote_staff_decline( (int) $quote['id'], get_current_user_id(), (string) ( $args['reason'] ?? '' ) ) ) {
		return mankai_quote_action_outcome( false, __( 'Only a quote that is out with the client can be marked declined.', 'mankai-crm' ), array(), 400 );
	}
	return mankai_quote_action_outcome( true, __( 'Quote marked declined.', 'mankai-crm' ) );
}

/**
 * Delete a quote. An accepted quote is the record of what the client agreed to
 * and can't be deleted; a quote the client has seen needs the second
 * confirmation (`confirm_sent_delete`).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param array<string,mixed> $args  `confirm_sent_delete`: the second confirmation was given.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int}
 */
function mankai_quote_action_delete( array $quote, array $args ) {
	$status = mankai_quote_stored_status( $quote );
	if ( 'approved' === $status ) {
		return mankai_quote_action_outcome( false, __( 'Accepted quotes cannot be deleted.', 'mankai-crm' ), array(), 400 );
	}
	if ( in_array( $status, array( 'sent', 'changes_requested', 'declined' ), true ) && empty( $args['confirm_sent_delete'] ) ) {
		return mankai_quote_action_outcome( false, __( 'Quotes sent to the client require explicit confirmation before deletion.', 'mankai-crm' ), array(), 400 );
	}
	$result = mankai_quote_delete_with_undo( (int) $quote['id'] ); // To the trash with an Undo offer; the PDF and the post go for good when the window closes (quotes/delete-undo.php).
	if ( ! $result['ok'] ) {
		return mankai_quote_action_outcome( false, __( 'Could not delete the quote.', 'mankai-crm' ), array(), 500 );
	}
	return mankai_quote_action_outcome( true, __( 'Quote deleted.', 'mankai-crm' ), array( 'undo' => $result['undo'] ) );
}

/**
 * Send an action's outcome as the view's script expects it: the refusal's words with its status, or the
 * success data with the message.
 *
 * @param array{ok:bool,message:string,data:array<string,mixed>,status:int} $outcome mankai_quote_staff_action().
 * @param array<string,mixed>                                               $data    What the success answer leads with.
 * @return void
 */
function mankai_quote_ajax_reply( array $outcome, array $data ) {
	if ( ! $outcome['ok'] ) {
		wp_send_json_error( array( 'message' => $outcome['message'] ), $outcome['status'] );
	}
	wp_send_json_success( $data + $outcome['data'] + array( 'message' => $outcome['message'] ) );
}

/**
 * Send a draft (or a quote with changes requested) to the client.
 *
 * @return void
 */
function mankai_quote_ajax_send() {
	$quote = mankai_quote_ajax_guard();
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'send', (int) $quote['id'] ), array( 'quote_id' => (int) $quote['id'] ) );
}

/**
 * Send a sent quote again.
 *
 * @return void
 */
function mankai_quote_ajax_resend() {
	$quote = mankai_quote_ajax_guard();
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'resend', (int) $quote['id'] ), array( 'quote_id' => (int) $quote['id'] ) );
}

/**
 * Give a sent quote a fresh validity.
 *
 * @return void
 */
function mankai_quote_ajax_extend() {
	$quote = mankai_quote_ajax_guard();
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'extend', (int) $quote['id'] ), array( 'quote_id' => (int) $quote['id'] ) );
}

/**
 * Record that the client accepted: the session is created.
 *
 * @return void
 */
function mankai_quote_ajax_mark_accepted() {
	$quote = mankai_quote_ajax_guard();
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'accept', (int) $quote['id'] ), array( 'quote_id' => (int) $quote['id'] ) );
}

/**
 * Record that the client said no.
 *
 * @return void
 */
function mankai_quote_ajax_mark_declined() {
	$quote  = mankai_quote_ajax_guard();
	$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_quote_ajax_guard().
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'decline', (int) $quote['id'], array( 'reason' => $reason ) ), array( 'quote_id' => (int) $quote['id'] ) );
}

/**
 * Delete a quote (to the trash with an Undo offer, where undo is on). A quote
 * the client has seen needs the script's second confirmation.
 *
 * @return void
 */
function mankai_quote_ajax_delete() {
	$quote     = mankai_quote_ajax_guard();
	$confirmed = isset( $_POST['confirm_sent_delete'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['confirm_sent_delete'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_quote_ajax_guard().
	mankai_quote_ajax_reply( mankai_quote_staff_action( 'delete', (int) $quote['id'], array( 'confirm_sent_delete' => $confirmed ) ), array( 'deleted' => true ) );
}

/**
 * Remove the PDF a send stored for a quote (quote-pdfs in the private folder, quotes/pdf.php).
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_quote_delete_stored_pdf( $quote_id ) {
	if ( ! function_exists( 'mankai_quote_pdf_file_path' ) ) {
		return;
	}
	foreach ( array( mankai_quote_pdf_file_path( $quote_id ), mankai_quote_pdf_file_path( $quote_id, true ) ) as $file ) {
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}
}
