<?php
/**
 * Who a live studio email goes to (mankai_portal_email_events_send_event()).
 *
 * The answer passes through the `mankai_portal_email_events_live_recipient`
 * filter, so a feature can hold back its own email at send time, however it
 * was sent (an event, a workflow's Send email, a retry): returning a result
 * array ( ok false, skipped true, message ) stops the send. The review request
 * uses it (src/features/website/review-eligibility.php).
 *
 * Loaded by mankai-crm-email-events.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live recipient of an email event, or a result that stops the send.
 *
 * @param array<string,mixed> $context Send context, with event_key.
 * @return string|array<string,mixed> Address ('' when none), or a skipped result.
 */
function mankai_portal_email_events_resolve_live_recipient( $context = array() ) {
	$context = is_array( $context ) ? $context : array();

	/**
	 * Filter who a live email event goes to, or stop it.
	 *
	 * @param string|array<string,mixed> $recipient Address, or a result array that stops the send.
	 * @param array<string,mixed>        $context   Send context, with event_key.
	 */
	return apply_filters( 'mankai_portal_email_events_live_recipient', mankai_portal_email_events_find_live_recipient( $context ), $context );
}

/**
 * The events that are notices to the studio, not mail to a client. The Email
 * customizer labels these "Sent once, to you".
 *
 * @return string[] Event keys.
 */
function mankai_portal_email_events_studio_event_keys() {
	return array(
		'contact_form_received',
		'quote_changes_requested',
		'quote_declined',
		'session_moved_by_client',
		'session_canceled_by_client',
		'wp_new_user_notification_email_admin',
		'booking_studio_received',
		'payment_studio_received',
		'document_studio_signed',
		'quote_studio_accepted',
		'print_studio_order_placed',
	);
}

/**
 * The recipient the context names: always the studio for a studio notice (never
 * a client, even when the context names one, as a workflow's Send email does),
 * else an override, the session's client, the client user, the client email.
 *
 * @param array<string,mixed> $context Send context, with event_key.
 * @return string|array<string,mixed> Address ('' when none), or a skipped result.
 */
function mankai_portal_email_events_find_live_recipient( array $context ) {
	$event_key = sanitize_key( (string) ( $context['event_key'] ?? '' ) );
	if ( in_array( $event_key, mankai_portal_email_events_studio_event_keys(), true ) ) {
		$studio = function_exists( 'mankai_portal_studio_email' ) ? (string) mankai_portal_studio_email() : '';
		if ( is_email( $studio ) ) {
			return sanitize_email( $studio );
		}
		mankai_log( 'Mankai CRM: Email not sent for event "' . $event_key . '" (no studio address).' );
		if ( function_exists( 'mankai_mail_note_no_studio_address' ) ) {
			mankai_mail_note_no_studio_address( $event_key ); // The log line is quiet by default: Email delivery and System Health show it.
		}
		return array(
			'ok'      => false,
			'skipped' => true,
			'message' => __( 'No valid live recipient email found for this event.', 'mankai-crm' ),
		);
	}
	if ( ! empty( $context['_override_recipient'] ) && is_email( (string) $context['_override_recipient'] ) ) {
		return sanitize_email( (string) $context['_override_recipient'] );
	}
	$project_id = absint( $context['project_id'] ?? 0 );
	if ( $project_id ) {
		$user_id = mankai_portal_get_project_owner( $project_id );
		if ( $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( $user && is_email( $user->user_email ) ) {
				return sanitize_email( (string) $user->user_email );
			}
		}
	}
	if ( ! empty( $context['client_user_id'] ) ) {
		$user = get_user_by( 'id', absint( $context['client_user_id'] ) );
		if ( $user && is_email( $user->user_email ) ) {
			return sanitize_email( (string) $user->user_email );
		}
	}
	if ( ! empty( $context['client_email'] ) && is_email( $context['client_email'] ) ) {
		return sanitize_email( (string) $context['client_email'] );
	}
	return '';
}
