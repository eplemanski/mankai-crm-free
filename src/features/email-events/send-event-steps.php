<?php
/**
 * The steps of sending one studio email: who it goes to, the opt-out link, the attachment, the
 * arguments for the mailer and the result. The mankai_mail() call itself stays in send_event(): the
 * delivery log records the function that made it.
 *
 * Each helper is one part of mankai_portal_email_events_send_event() (mankai-crm-email-events.php), which
 * calls them in this order and returns early where the original code did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who a send goes to: the Admin Test Email for a test, else the event's live recipient.
 *
 * @param string               $event_key Event key.
 * @param mixed                $context   Send context.
 * @param array<string, mixed> $config    The email events config.
 * @param bool                 $is_test   Whether this is a test send.
 * @return string|array<string, mixed> A valid email address, or the failed send result to return as it is.
 */
function mankai_portal_email_events_send_recipient( $event_key, $context, $config, $is_test ) {
	if ( $is_test ) {
		$recipient = sanitize_email( (string) ( $config['global']['admin_test_email'] ?? '' ) );
		if ( ! is_email( $recipient ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Admin Test Email is missing or invalid.', 'mankai-crm' ),
			);
		}
		return $recipient;
	}

	$recipient = mankai_portal_email_events_resolve_live_recipient( array( 'event_key' => $event_key ) + ( is_array( $context ) ? $context : array() ) );
	if ( is_array( $recipient ) ) {
		return $recipient;
	}
	if ( ! is_email( $recipient ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'No valid live recipient email found for this event.', 'mankai-crm' ),
		);
	}
	/**
	 * Filters whether this email is held back because its address is not a mailbox yet (a booking's placeholder account).
	 *
	 * @param bool   $held      Whether to hold it.
	 * @param string $recipient The address.
	 * @param string $event_key The event.
	 */
	if ( apply_filters( 'mankai_portal_email_events_recipient_held', false, $recipient, $event_key ) ) {
		return array(
			'ok'      => false,
			'held'    => true,
			'message' => __( 'Held: the address is not a real mailbox yet.', 'mankai-crm' ),
		);
	}
	return $recipient;
}

/**
 * The subject a send starts from: the template's own, else the event's stock one.
 *
 * @param array<string, mixed> $event_cfg The event's saved config.
 * @param array<string, mixed> $def       The event's definition.
 * @return string The subject template; empty when there is none.
 */
function mankai_portal_email_events_send_subject_template( $event_cfg, $def ) {
	$own_subject = trim( (string) ( $event_cfg['subject'] ?? '' ) );
	return '' !== $own_subject ? $own_subject : trim( (string) ( $def['subject_default'] ?? '' ) );
}

/**
 * The opt-out side of a send (A4-11).
 *
 * Only notification-class events carry an opt-out. A recipient who opted out (through these emails' own link, or
 * onto the suppression list of src/features/consent/suppression.php: an unsubscribe from marketing email, a spam
 * complaint, a bounce, the studio's own stop) is skipped for those and still receives every transactional event.
 * Test sends always go through so staff can preview the footer.
 *
 * @param string $event_key Event key.
 * @param string $recipient The address the email goes to.
 * @param bool   $is_test   Whether this is a test send.
 * @param mixed  $context   Send context.
 * @return array{skip: ?array<string, mixed>, url: string, context: mixed} The skipped result to return (or null),
 *                                                                          the unsubscribe link (or ''), and the
 *                                                                          context carrying that link.
 */
function mankai_portal_email_events_send_unsubscribe( $event_key, $recipient, $is_test, $context ) {
	$out = array(
		'skip'    => null,
		'url'     => '',
		'context' => $context,
	);
	if ( ! mankai_portal_email_events_is_unsubscribable( $event_key ) ) {
		return $out;
	}
	if ( ! $is_test && ! mankai_portal_email_events_is_reminder_optout_exempt( $event_key )
		&& ( mankai_portal_email_events_is_opted_out( $recipient )
			|| ( function_exists( 'mankai_suppression_blocks' ) && array() !== mankai_suppression_blocks( (string) $recipient, 'marketing' ) ) ) ) {
		$out['skip'] = array(
			'ok'      => false,
			'skipped' => true,
			'message' => __( 'Recipient opted out of this kind of email.', 'mankai-crm' ),
		);
		return $out;
	}
	$out['url'] = mankai_portal_email_events_optout_url( $recipient, $event_key );
	if ( '' !== $out['url'] ) {
		$out['context']                    = is_array( $context ) ? $context : array();
		$out['context']['unsubscribe_url'] = $out['url'];
	}
	return $out;
}

/**
 * The skipped result for an email already sent about the same record in this request, else null.
 *
 * Request-scope dedup: the same email about the same record (or the caller's finer _dedup_key, one
 * payment's receipt) twice in one request.
 *
 * @param string $event_key Event key.
 * @param mixed  $context   Send context.
 * @param bool   $is_test   Whether this is a test send.
 * @return array<string, mixed>|null The result to return, or null to send.
 */
function mankai_portal_email_events_send_duplicate_result( $event_key, $context, $is_test ) {
	if ( ! $is_test && function_exists( 'mankai_portal_email_events_request_dedup_hit' ) && mankai_portal_email_events_request_dedup_hit( $event_key, (array) $context ) ) {
		return array(
			'ok'      => false,
			'skipped' => true,
			'message' => __( 'Duplicate send suppressed for this event and record (same request).', 'mankai-crm' ),
			'deduped' => true,
		);
	}
	return null;
}

/**
 * The PDF a send attaches, if the context names one that exists.
 *
 * @param mixed $context Send context.
 * @return string[] Zero or one file path.
 */
function mankai_portal_email_events_send_attachments( $context ) {
	$attachments = array();
	if ( ! empty( $context['pdf_path'] ) && file_exists( $context['pdf_path'] ) && '.pdf' === strtolower( substr( $context['pdf_path'], -4 ) ) ) {
		$attachments[] = $context['pdf_path'];
	}
	return $attachments;
}

/**
 * The mankai_mail() arguments of a send: the delivery log row it will write, the headers, the attachments and the
 * event's stream (streams.php).
 *
 * Retry is left off: the workflow engine already owns retry for these events via its own `email_retry`
 * queue, and a second queue would double-send.
 *
 * @param string   $event_key   Event key.
 * @param string[] $headers     The headers.
 * @param string[] $attachments File paths to attach.
 * @param mixed    $context     Send context.
 * @return array<string, mixed> The fourth argument of mankai_mail().
 */
function mankai_portal_email_events_send_mail_args( $event_key, $headers, $attachments, $context ) {
	return array(
		'event_key'    => $event_key,
		'context_type' => sanitize_key( (string) ( $context['entity_type'] ?? '' ) ),
		'context_id'   => absint( $context['entity_id'] ?? ( $context['project_id'] ?? 0 ) ),
		'headers'      => $headers,
		'attachments'  => $attachments,
		'retry'        => false,
		'stream'       => mankai_portal_email_events_stream_of( $event_key )['stream'],
	);
}

/**
 * An email address with most of it hidden, for log lines: "e***@example.com".
 *
 * @param mixed $address The address (or a list of them).
 * @return string The masked address, or "(none)" when there is nothing to show.
 */
function mankai_portal_email_events_mask_address( $address ) {
	$address = is_array( $address ) ? implode( ',', array_map( 'strval', $address ) ) : (string) $address;
	$masked  = preg_replace( '/([^\s,;<>@])[^\s,;<>@]*@/u', '$1***@', $address );
	return '' === trim( (string) $masked ) ? '(none)' : (string) $masked;
}

/**
 * The result of a send: counts a failed live send, tells the mankai_portal_email_event_send_result hook.
 *
 * Automated email events are one-way notifications: no Communication thread is created for them. Real
 * conversations arrive via IMAP or manual compose and are tracked there.
 *
 * @param string $event_key Event key.
 * @param string $recipient The address the email went to.
 * @param mixed  $sent      What the mailer returned.
 * @param bool   $is_test   Whether this was a test send.
 * @param mixed  $context   Send context.
 * @return array<string, mixed> The send result.
 */
function mankai_portal_email_events_send_finish( $event_key, $recipient, $sent, $is_test, $context ) {
	$result = array(
		'ok'        => (bool) $sent,
		'event_key' => $event_key,
		'recipient' => $recipient,
		'message'   => $sent ? __( 'Email sent successfully.', 'mankai-crm' ) : __( 'wp_mail returned false.', 'mankai-crm' ),
	);

	if ( ! $sent && ! $is_test ) {
		$result['retryable'] = true;
		mankai_log( 'Mankai CRM: Email failed for event "' . $event_key . '" to ' . mankai_portal_email_events_mask_address( $recipient ) );
		$fail_count = (int) get_transient( 'mankai_portal_email_fail_count' );
		set_transient( 'mankai_portal_email_fail_count', $fail_count + 1, DAY_IN_SECONDS );
	}

	do_action( 'mankai_portal_email_event_send_result', $event_key, $result, $context, $is_test );

	return $result;
}
