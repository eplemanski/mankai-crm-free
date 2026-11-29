<?php
/**
 * The client's answer to a quote: the add-ons they pick, then accept, ask for
 * changes, or decline. Staff record an answer given outside the portal through
 * status.php, which ends up here too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Take the approval lock for a quote: one approval at a time, across requests.
 * The option lock is taken over after two minutes, so a request that died
 * half-way can't leave the quote unacceptable forever.
 *
 * @param int $quote_id Quote post ID.
 * @return bool True when this request holds the lock.
 */
function mankai_quote_approve_lock( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
		return (bool) wp_cache_add( (string) $quote_id, 1, 'mankai_quote_approve', 30 );
	}
	$opt = 'mankai_quote_approve_lock_' . $quote_id;
	if ( add_option( $opt, time(), '', 'no' ) ) {
		return true;
	}
	$since = (int) get_option( $opt, 0 );
	if ( $since && time() - $since > 120 ) {
		delete_option( $opt );
		return (bool) add_option( $opt, time(), '', 'no' );
	}
	return false;
}

/**
 * Release the approval lock.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_quote_approve_unlock( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
		wp_cache_delete( (string) $quote_id, 'mankai_quote_approve' );
		return;
	}
	delete_option( 'mankai_quote_approve_lock_' . $quote_id );
}

/**
 * Accept a quote: create its session, then mark it accepted. Safe to repeat.
 *
 * @param int                 $quote_id Quote post ID.
 * @param array<string,mixed> $args     `actor` (mankai_quote_actor(), default client) and
 *                                      `ignore_expiry` (staff recording a yes: also takes a quote
 *                                      with changes requested) and `version` (the client's page's
 *                                      mankai_quote_client_version(), checked again under the lock).
 * @return array{ok:bool,entity_id?:int,error?:string}
 */
function mankai_quote_approve( $quote_id, array $args = array() ) {
	$quote_id = absint( $quote_id );
	if ( ! mankai_quote_get( $quote_id ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'Quote not found.', 'mankai-crm' ),
		);
	}
	if ( ! mankai_quote_approve_lock( $quote_id ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'This quote is already being processed. Please wait a moment and try again.', 'mankai-crm' ),
		);
	}

	try {
		return mankai_quote_approve_locked( $quote_id, $args );
	} finally {
		mankai_quote_approve_unlock( $quote_id );
	}
}

/**
 * The approval itself. Must only run while holding the approval lock.
 *
 * @param int                 $quote_id Quote post ID.
 * @param array<string,mixed> $args     See mankai_quote_approve().
 * @return array{ok:bool,entity_id?:int,error?:string}
 */
function mankai_quote_approve_locked( $quote_id, array $args ) {
	$quote           = mankai_quote_get( $quote_id );
	$staff           = ! empty( $args['ignore_expiry'] );
	$existing_entity = absint( get_post_meta( $quote_id, 'mankai_converted_to', true ) );

	// Idempotent: approval already completed with a valid entity (e.g. double-click after first request finished).
	if ( 'approved' === ( $quote['quote_status'] ?? '' ) && $existing_entity && get_post( $existing_entity ) ) {
		return array(
			'ok'        => true,
			'entity_id' => $existing_entity,
		);
	}

	// Recovery: approved in meta, but the conversion failed or its session is gone. Retry as sent.
	if ( 'approved' === ( $quote['quote_status'] ?? '' ) ) {
		update_post_meta( $quote_id, 'mankai_quote_status', 'sent' );
		delete_post_meta( $quote_id, 'mankai_approved_at' );
		$quote = mankai_quote_get( $quote_id );
	}

	// The client's page checked its version before the lock; staff may have saved since, so check it again here.
	if ( isset( $args['version'] ) && ! hash_equals( mankai_quote_client_version( (array) $quote ), (string) $args['version'] ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'This quote was updated after you opened it. Please reload the page to see the current quote before you accept it.', 'mankai-crm' ),
		);
	}

	$allowed = $staff ? array( 'sent', 'changes_requested' ) : array( 'sent' );
	if ( ! in_array( (string) ( $quote['quote_status'] ?? '' ), $allowed, true ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'Only a sent quote can be accepted.', 'mankai-crm' ),
		);
	}
	if ( ! $staff && mankai_quote_is_valid_until_expired( $quote ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'This quote is no longer valid. The validity date has passed. Please request changes or contact us for an updated quote.', 'mankai-crm' ),
		);
	}

	// Create the session while the quote is still "sent"; only store accepted once it exists.
	$entity_id = mankai_quote_convert_to_entity( $quote_id );
	if ( ! $entity_id ) {
		return array(
			'ok'    => false,
			'error' => __( 'We could not create the session from this quote. Please try again or contact support.', 'mankai-crm' ),
		);
	}

	update_post_meta( $quote_id, 'mankai_quote_status', 'approved' );
	update_post_meta( $quote_id, 'mankai_approved_at', current_time( 'mysql' ) );
	update_post_meta( $quote_id, 'mankai_accepted_by', sanitize_text_field( (string) ( $args['actor'] ?? mankai_quote_actor() ) ) );
	mankai_quote_sync_lead_after_approval( $quote_id, $entity_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}

	/**
	 * Quote approval succeeded: its session exists. Fires only when $entity_id is non-zero.
	 *
	 * @param int $quote_id  Quote post ID.
	 * @param int $entity_id Session post ID.
	 */
	do_action( 'mankai_quote_approved', $quote_id, $entity_id );

	return array(
		'ok'        => true,
		'entity_id' => $entity_id,
	);
}

/**
 * The client asks for changes to a sent quote. Staff get an email and the
 * quote waits for them to revise and resend it.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $message  What the client wants changed.
 * @return bool False when the quote isn't out with the client.
 */
function mankai_quote_request_changes( $quote_id, $message = '' ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote || 'sent' !== ( $quote['quote_status'] ?? '' ) ) {
		return false;
	}

	$message = is_string( $message ) ? sanitize_textarea_field( $message ) : '';
	update_post_meta( $quote_id, 'mankai_quote_status', 'changes_requested' );
	update_post_meta( $quote_id, 'mankai_changes_requested_at', current_time( 'mysql' ) );
	if ( '' !== $message ) {
		update_post_meta( $quote_id, 'mankai_changes_reason', wp_slash( $message ) );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}

	mankai_quote_email_studio( 'quote_changes_requested', $quote );

	do_action( 'mankai_quote_changes_requested', $quote_id, $message );

	return true;
}

/**
 * The client declines a sent quote (expired or not). Staff get an email.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $message  Optional note from the client.
 * @return bool False when the quote isn't out with the client.
 */
function mankai_quote_decline( $quote_id, $message = '' ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote || 'sent' !== ( $quote['quote_status'] ?? '' ) ) {
		return false;
	}

	$reason = mankai_quote_set_declined( $quote_id, $message, mankai_quote_actor() );
	mankai_quote_email_studio( 'quote_declined', $quote, array( 'decline_message' => $reason ) );

	return true;
}

/**
 * Whether this user may answer the quote from the client portal (pick add-ons,
 * accept, ask for changes, decline): only the client it was sent to. Staff
 * record an answer from the CRM instead (Mark accepted / Mark declined), so
 * it is never filed as the client's.
 *
 * @param array<string,mixed> $quote   mankai_quote_get() row.
 * @param int                 $user_id The signed-in user.
 * @return bool
 */
function mankai_quote_client_may_answer( array $quote, $user_id ) {
	$user_id = absint( $user_id );
	return $user_id > 0 && absint( $quote['client_user_id'] ?? 0 ) === $user_id && mankai_quote_client_can_see( $quote );
}

/**
 * The client picks their add-ons on a sent quote that is still open: the
 * ticked add-on ids are stored (anything else is dropped) with the new total,
 * and accepting then books exactly those lines.
 *
 * @param int   $quote_id Quote post ID.
 * @param mixed $ids      The ticked add-on line ids.
 * @return array<string,mixed>|null mankai_quote_totals() after the change; null when the quote can't take choices.
 */
function mankai_quote_set_client_choices( $quote_id, $ids ) {
	$quote = mankai_quote_get( absint( $quote_id ) );
	if ( ! $quote || 'sent' !== mankai_quote_stored_status( $quote ) || mankai_quote_is_expired( $quote ) ) {
		return null;
	}
	if ( ! mankai_quote_lines_have_options( mankai_quote_lines_normalize( $quote['line_items'] ?? array() ) ) ) {
		return null;
	}
	mankai_quote_write_fields( (int) $quote['id'], array( 'client_choices' => is_array( $ids ) ? $ids : array() ) );
	mankai_quote_store_total( (int) $quote['id'] );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
	return mankai_quote_totals( (array) mankai_quote_get( (int) $quote['id'] ) );
}

/**
 * The version of the terms a client is shown on their quote page: it changes whenever staff change what
 * accepting would book (the lines and add-ons on offer, prices, discount, tax, deposit, currency, the
 * session's details, the title and notes) and never when the client ticks an add-on, so their own ticks
 * can't make their page look out of date. The page carries it and Accept sends it back
 * (portal/quote-view-ajax.php), so a client only ever accepts the quote they saw.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_client_version( array $quote ) {
	// Priced as if nothing were ticked: the same figures whatever the client picks.
	$money = mankai_quote_totals( array( 'client_choices' => array() ) + $quote );
	unset( $money['tax_label'], $money['discount_label'] );
	$terms = array(
		'money'    => $money,
		'currency' => mankai_quote_currency( $quote ),
	);
	foreach ( array( 'title', 'notes', 'session_type', 'session_date', 'session_time', 'session_duration', 'session_location' ) as $key ) {
		$terms[ $key ] = trim( (string) ( $quote[ $key ] ?? '' ) );
	}
	return md5( (string) wp_json_encode( $terms ) );
}

/**
 * Email the studio about a client's answer (the internal email events), at the studio's own address;
 * its reply goes straight to the client.
 *
 * @param string              $event quote_changes_requested | quote_declined.
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param array<string,mixed> $more  Extra merge values.
 * @return void
 */
function mankai_quote_email_studio( $event, array $quote, array $more = array() ) {
	if ( ! function_exists( 'mankai_portal_email_events_trigger' ) ) {
		return;
	}
	$admin_url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'quotes', array( 'cp_quote_id' => (int) $quote['id'] ) ) : '';
	mankai_portal_email_events_trigger(
		$event,
		array_merge(
			array(
				'quote_id'            => (int) $quote['id'],
				'client_email'        => $quote['client_email'] ?? '',
				'client_name'         => $quote['client_name'] ?? '',
				'_override_recipient' => function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : get_option( 'admin_email' ),
				'reply_to'            => $quote['client_email'] ?? '',
				'quote_title'         => $quote['title'] ?? '',
				'quote_total'         => mankai_quote_format_currency( $quote['total_price'] ?? 0, mankai_quote_currency( $quote ) ),
				'admin_url'           => $admin_url ? $admin_url : admin_url(),
			),
			$more
		)
	);
}
