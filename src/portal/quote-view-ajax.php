<?php
/**
 * The client's answers from their quote page (assets/js/quote-portal.js):
 * pick add-ons, accept, ask for changes, decline. Every handler checks the
 * nonce and that the signed-in user is the client the quote was sent to
 * (mankai_quote_client_may_answer()); the quote domain checks the quote's state.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * End the request with an error the page shows.
 *
 * @param string $message What went wrong, for the client.
 * @return void
 */
function mankai_quote_portal_ajax_fail( $message ) {
	wp_send_json_error( array( 'message' => (string) $message ) );
}

/**
 * The quote a request is about, once the request has proved itself: the
 * nonce, and the signed-in client the quote was sent to. Ends the request
 * with an error otherwise.
 *
 * @return array<string,mixed> mankai_quote_get() row.
 */
function mankai_quote_portal_ajax_quote() {
	check_ajax_referer( 'mankai_quote_portal' );
	if ( ! is_user_logged_in() ) {
		mankai_quote_portal_ajax_fail( __( 'You need to be signed in to continue.', 'mankai-crm' ) );
	}
	$quote_id = isset( $_POST['quote_id'] ) ? absint( wp_unslash( $_POST['quote_id'] ) ) : 0;
	$quote    = $quote_id ? mankai_quote_get( $quote_id ) : null;
	if ( ! $quote ) {
		mankai_quote_portal_ajax_fail( __( 'We could not find that quote. It may have been removed.', 'mankai-crm' ) );
	}
	if ( ! mankai_quote_client_may_answer( (array) $quote, get_current_user_id() ) ) {
		mankai_quote_portal_ajax_fail( __( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}
	return (array) $quote;
}

/**
 * The note the client typed, cleaned.
 *
 * @return string
 */
function mankai_quote_portal_ajax_message() {
	check_ajax_referer( 'mankai_quote_portal' );
	return isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
}

/**
 * The add-on ids the client has ticked, cleaned.
 *
 * @return string[]
 */
function mankai_quote_portal_ajax_choices() {
	check_ajax_referer( 'mankai_quote_portal' );
	return isset( $_POST['choices'] ) && is_array( $_POST['choices'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['choices'] ) ) : array();
}

/**
 * Whether the page sent its ticked add-ons with this answer (none ticked is a choice too).
 *
 * @return bool
 */
function mankai_quote_portal_ajax_choices_sent() {
	check_ajax_referer( 'mankai_quote_portal' );
	return ! empty( $_POST['choices_sent'] );
}

add_action( 'wp_ajax_mankai_quote_portal_choose', 'mankai_quote_portal_handle_choose' );

/**
 * The client ticked or unticked an add-on: store their choice and send back
 * the redrawn sheet (the chosen add-ons join its items) and the panel's
 * totals, both drawn the way the page draws them.
 *
 * @return void
 */
function mankai_quote_portal_handle_choose() {
	$quote = mankai_quote_portal_ajax_quote();
	$ids   = mankai_quote_portal_ajax_choices();

	$totals = mankai_quote_set_client_choices( (int) $quote['id'], $ids );
	if ( null === $totals ) {
		mankai_quote_portal_ajax_fail( __( 'This quote can no longer be changed. Reload the page to see where it stands.', 'mankai-crm' ) );
	}
	ob_start();
	try {
		mankai_quote_portal_echo_totals( (array) $totals, mankai_quote_currency( $quote ) );
	} finally {
		$totals_html = (string) ob_get_clean(); // Closed here, before the answer is sent, even if the totals throw.
	}
	wp_send_json_success(
		array(
			'totals_html' => $totals_html,
			'total_text'  => mankai_portal_doc_sheet_money( $totals['total'], mankai_quote_currency( $quote ) ),
			'sheet_html'  => mankai_quote_portal_sheet_html( (array) mankai_quote_get( (int) $quote['id'] ) ),
		)
	);
}

add_action( 'wp_ajax_mankai_quote_portal_approve', 'mankai_quote_portal_handle_approve' );

/**
 * The add-ons the client sees ticked as they accept, stored before the quote becomes their session, so the
 * session and its invoice are priced from exactly the total on their screen. Accepting straight after ticking
 * an add-on could otherwise convert the quote before that choice had saved. The page sends `choices_sent`
 * with the ticked ids (none ticked is a choice too); a quote with no add-ons, or one past choosing, is left as
 * it is and the approval answers for it.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row the request proved it may answer.
 * @return void
 */
function mankai_quote_portal_take_posted_choices( array $quote ) {
	if ( ! mankai_quote_portal_ajax_choices_sent() ) {
		return;
	}
	$ids = mankai_quote_portal_ajax_choices();
	if ( mankai_quote_lines_have_options( mankai_quote_lines_normalize( $quote['line_items'] ?? array() ) ) ) {
		mankai_quote_set_client_choices( (int) $quote['id'], $ids );
	}
}

/**
 * Refuse an Accept sent from a page drawn before staff last changed the quote: the page sends the version
 * of the terms it shows (mankai_quote_client_version()), and a client agrees only to what they saw. The
 * add-ons they tick never change it. A page that sends no version was drawn before Accept carried one, so
 * it can't show what the client saw; it is refused too, and a reload brings the current quote.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row the request proved it may answer.
 * @return string The version the page sent, for the approval to check again under its lock.
 */
function mankai_quote_portal_ajax_require_seen_version( array $quote ) {
	check_ajax_referer( 'mankai_quote_portal' );
	$seen = isset( $_POST['version'] ) ? sanitize_key( wp_unslash( $_POST['version'] ) ) : '';
	if ( '' === $seen || ! hash_equals( mankai_quote_client_version( $quote ), $seen ) ) {
		mankai_quote_portal_ajax_fail( __( 'This quote was updated after you opened it. Please reload the page to see the current quote before you accept it.', 'mankai-crm' ) );
	}
	return $seen;
}

/**
 * The client accepts the quote their page shows: the quote becomes their session, priced with the add-ons
 * they see ticked.
 *
 * @return void
 */
function mankai_quote_portal_handle_approve() {
	$quote = mankai_quote_portal_ajax_quote();
	$seen  = mankai_quote_portal_ajax_require_seen_version( $quote );
	mankai_quote_portal_take_posted_choices( $quote );
	$result = mankai_quote_approve( (int) $quote['id'], array( 'version' => $seen ) );
	if ( empty( $result['ok'] ) ) {
		mankai_quote_portal_ajax_fail( $result['error'] ?? __( 'The quote could not be accepted. Please try again or contact support.', 'mankai-crm' ) );
	}
	$entity_id = absint( $result['entity_id'] ?? 0 );
	$job_link  = mankai_quote_portal_converted_job_link( $quote, $entity_id );
	wp_send_json_success(
		array(
			'entity_id' => $entity_id,
			'redirect'  => (string) ( $job_link['url'] ?? '' ),
		)
	);
}

add_action( 'wp_ajax_mankai_quote_portal_request_changes', 'mankai_quote_portal_handle_request_changes' );

/**
 * The client asks for changes.
 *
 * @return void
 */
function mankai_quote_portal_handle_request_changes() {
	$quote   = mankai_quote_portal_ajax_quote();
	$message = mankai_quote_portal_ajax_message();
	if ( '' === $message ) {
		mankai_quote_portal_ajax_fail( __( 'Please add a short message describing the changes you need.', 'mankai-crm' ) );
	}
	if ( 'changes_requested' === mankai_quote_stored_status( $quote ) ) {
		wp_send_json_success( array( 'duplicate' => true ) );
	}
	if ( ! mankai_quote_request_changes( (int) $quote['id'], $message ) ) {
		mankai_quote_portal_ajax_fail( __( 'This quote can no longer accept change requests.', 'mankai-crm' ) );
	}
	wp_send_json_success( array( 'changes_requested' => true ) );
}

add_action( 'wp_ajax_mankai_quote_portal_decline', 'mankai_quote_portal_handle_decline' );

/**
 * The client declines, with an optional note.
 *
 * @return void
 */
function mankai_quote_portal_handle_decline() {
	$quote = mankai_quote_portal_ajax_quote();
	if ( 'declined' === mankai_quote_stored_status( $quote ) ) {
		wp_send_json_success( array( 'duplicate' => true ) );
	}
	if ( ! mankai_quote_decline( (int) $quote['id'], mankai_quote_portal_ajax_message() ) ) {
		mankai_quote_portal_ajax_fail( __( 'This quote cannot be declined in its current state.', 'mankai-crm' ) );
	}
	wp_send_json_success( array( 'declined' => true ) );
}
