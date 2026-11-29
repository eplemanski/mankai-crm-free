<?php
/**
 * Unified outbound mail (S15): `mankai_mail()`, the single entry point every CRM email goes through. It adds the
 * header contract, the From, name and Reply-To the studio set (mail-sender.php), the delivery log (`mankai_mail_log`)
 * and durable retry via `mankai_portal_jobs`, then hands the message to `wp_mail()`.
 *
 * Who carries it is a mail plugin's job (FluentSMTP). The CRM's own old sending account still makes every `wp_mail()`
 * go through it on the sites that have not moved yet (mail-legacy-smtp.php, loaded only there).
 *
 * Timing note (Correction 7): retries are **best-effort**. They drain on the
 * automation cron, so their latency depends on WP-Cron actually running. Nothing
 * here promises a delivery deadline.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_MAIL_DB_VERSION' ) ) {
	define( 'MANKAI_MAIL_DB_VERSION', '2' );
}
if ( ! defined( 'MANKAI_MAIL_OPT_SETTINGS' ) ) {
	define( 'MANKAI_MAIL_OPT_SETTINGS', 'mankai_mail_settings' );
}
require_once __DIR__ . '/mail-text.php';
require_once __DIR__ . '/mail-log.php';
require_once __DIR__ . '/mail-observer.php';
require_once __DIR__ . '/mail-plugins.php';
require_once __DIR__ . '/mail-status.php';
require_once __DIR__ . '/mail-plugin-detect.php';
require_once __DIR__ . '/mail-sender.php';
// The old sending account: its state on every site, its code only where it still sends (stage 2 of retiring it).
require_once __DIR__ . '/mail-account-state.php';
if ( mankai_mail_legacy_smtp_needed() ) {
	require_once __DIR__ . '/mail-legacy-smtp.php';
}
// The send's stream (service or marketing) and the suppression list it asks before sending.
require_once __DIR__ . '/mail-streams.php';

/*
-------------------------------------------------------------------------
 * mankai_mail() — the single entry point
 * ----------------------------------------------------------------------
 */

/**
 * Send one message through the unified transport.
 *
 * Delivery itself goes through `wp_mail()`, which the `phpmailer_init` listener
 * above has already made SMTP-aware; `mankai_mail()` adds the header contract, the
 * delivery log, and durable retry.
 *
 * Retry timing is **best-effort** — the queue drains on the automation cron.
 *
 * @param string              $to      Recipient address.
 * @param string              $subject Subject line.
 * @param string              $html    HTML body.
 * @param array<string,mixed> $args    event_key, context_type, context_id,
 *                                     conversation_id, headers, attachments,
 *                                     reply_to, from_name, from_email,
 *                                     list_unsubscribe, retry, idempotency_key,
 *                                     stream (service, the default, or marketing: mail-streams.php).
 * @return bool True when `wp_mail()` accepted the message.
 */
function mankai_mail( $to, $subject, $html, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	$to   = sanitize_email( (string) $to );

	if ( ! is_email( $to ) ) {
		return false;
	}
	// A held booking's placeholder address has no mailbox: not sent, not logged, not retried (privacy/claim-mail.php).
	if ( function_exists( 'mankai_privacy_is_claim_email' ) && mankai_privacy_is_claim_email( $to ) ) {
		return false;
	}
	// An address the suppression list stops on this send's stream: not sent, not logged, not retried (mail-streams.php).
	if ( function_exists( 'mankai_mail_stream_refused' ) && mankai_mail_stream_refused( $to, $args ) ) {
		return false;
	}

	$sender  = mankai_mail_sender();
	$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();

	if ( ! mankai_mail_headers_have( $headers, 'content-type' ) ) {
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
	}

	if ( ! mankai_mail_headers_have( $headers, 'from' ) ) {
		$from_email = sanitize_email( (string) ( $args['from_email'] ?? $sender['from_email'] ) );
		$from_name  = mankai_mail_default_from_name( (string) ( $args['from_name'] ?? $sender['from_name'] ) );
		if ( is_email( $from_email ) ) {
			$headers[] = '' !== $from_name
				? 'From: ' . $from_name . ' <' . $from_email . '>'
				: 'From: ' . $from_email;
		}
	}

	if ( ! mankai_mail_headers_have( $headers, 'reply-to' ) ) {
		$reply_to = sanitize_email( (string) ( $args['reply_to'] ?? $sender['reply_to'] ) );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
	}

	$list_unsub = trim( (string) ( $args['list_unsubscribe'] ?? '' ) );
	if ( '' !== $list_unsub && ! mankai_mail_headers_have( $headers, 'list-unsubscribe' ) ) {
		$headers[] = 'List-Unsubscribe: ' . str_replace( array( "\r", "\n" ), '', $list_unsub );
	}

	$attachments = isset( $args['attachments'] ) && is_array( $args['attachments'] ) ? $args['attachments'] : array();

	// The delivery-log row is written by the observer (mail-observer.php), as for any wp_mail().
	$attempts = max( 1, absint( $args['attempts'] ?? 1 ) );
	$sent     = mankai_mail_observed_send( $to, $subject, $html, $headers, $attachments, mankai_mail_log_context( $args, $attempts ) );
	$log_id   = mankai_mail_observer_last_log_id();

	$retry = ! array_key_exists( 'retry', $args ) || (bool) $args['retry'];
	if ( ! $sent && $retry && function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		mankai_mail_enqueue_retry( $to, $subject, $html, $args, $log_id, $attempts );
	}

	return $sent;
}

/**
 * Whether a header of this name is already present in a header array.
 *
 * @param string[] $headers Header lines.
 * @param string   $name    Lowercase header name.
 * @return bool
 */
function mankai_mail_headers_have( array $headers, $name ) {
	$name = strtolower( (string) $name ) . ':';
	foreach ( $headers as $header ) {
		if ( is_string( $header ) && 0 === strpos( strtolower( ltrim( $header ) ), $name ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The record a mankai_mail() send is about, for its delivery-log row.
 *
 * @param array<string,mixed> $args     mankai_mail() args or a retry payload.
 * @param int                 $attempts Attempt number.
 * @return array<string,mixed>
 */
function mankai_mail_log_context( array $args, $attempts ) {
	return array(
		'event_key'       => (string) ( $args['event_key'] ?? '' ),
		'context_type'    => (string) ( $args['context_type'] ?? '' ),
		'context_id'      => absint( $args['context_id'] ?? 0 ),
		'conversation_id' => absint( $args['conversation_id'] ?? 0 ),
		'attempts'        => max( 1, absint( $attempts ) ),
	);
}

/**
 * The most recent `wp_mail_failed` message, if WordPress recorded one.
 *
 * @return string
 */
function mankai_mail_last_wp_mail_error() {
	$error = $GLOBALS['mankai_mail_last_error'] ?? '';
	return is_string( $error ) ? $error : '';
}

/**
 * Capture `wp_mail_failed` so the delivery log can record why.
 *
 * @param \WP_Error|mixed $error Error from WordPress.
 * @return void
 */
function mankai_mail_capture_failure( $error ) {
	if ( is_object( $error ) && method_exists( $error, 'get_error_message' ) ) {
		$GLOBALS['mankai_mail_last_error'] = (string) $error->get_error_message();
	}
}
add_action( 'wp_mail_failed', 'mankai_mail_capture_failure' );

/**
 * Backoff schedule for the retry queue, in seconds, by attempt number.
 *
 * @param int $attempt Attempt that just failed (1-based).
 * @return int Delay before the next attempt.
 */
function mankai_mail_retry_delay( $attempt ) {
	$schedule = array(
		1 => 5 * MINUTE_IN_SECONDS,
		2 => 15 * MINUTE_IN_SECONDS,
		3 => HOUR_IN_SECONDS,
	);
	$attempt  = max( 1, absint( $attempt ) );
	return isset( $schedule[ $attempt ] ) ? $schedule[ $attempt ] : HOUR_IN_SECONDS;
}

/**
 * Queue a failed send for a later attempt.
 *
 * The body travels in the payload because the retry has to reproduce the same
 * message; it is never written to `mankai_mail_log`.
 *
 * @param string              $to       Recipient.
 * @param string              $subject  Subject.
 * @param string              $html     Body.
 * @param array<string,mixed> $args     Original mankai_mail() args.
 * @param int                 $log_id   Delivery-log row to update on retry.
 * @param int                 $attempts Attempts so far.
 * @return int Job ID, or 0.
 */
function mankai_mail_enqueue_retry( $to, $subject, $html, array $args, $log_id, $attempts ) {
	$idem = (string) ( $args['idempotency_key'] ?? '' );
	if ( '' === $idem ) {
		$idem = 'mail:' . substr( mankai_mail_to_hash( $to ), 0, 16 ) . ':' . substr( md5( (string) $subject ), 0, 16 );
	}

	$payload = array(
		'to'              => $to,
		'subject'         => (string) $subject,
		'html'            => (string) $html,
		'log_id'          => absint( $log_id ),
		'event_key'       => (string) ( $args['event_key'] ?? '' ),
		'context_type'    => (string) ( $args['context_type'] ?? '' ),
		'context_id'      => absint( $args['context_id'] ?? 0 ),
		'conversation_id' => absint( $args['conversation_id'] ?? 0 ),
		'headers'         => isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array(),
		'attachments'     => isset( $args['attachments'] ) && is_array( $args['attachments'] ) ? $args['attachments'] : array(),
		'reply_to'        => (string) ( $args['reply_to'] ?? '' ),
		'from_name'       => (string) ( $args['from_name'] ?? '' ),
		'from_email'      => (string) ( $args['from_email'] ?? '' ),
		'stream'          => 'marketing' === ( $args['stream'] ?? '' ) ? 'marketing' : 'service',
	);

	return (int) mankai_portal_jobs_enqueue(
		'mail_retry',
		$payload,
		array(
			'delay_seconds'   => mankai_mail_retry_delay( $attempts ),
			'idempotency_key' => substr( $idem, 0, 64 ),
			'max_attempts'    => 3,
			'entity_id'       => absint( $args['context_id'] ?? 0 ),
			// A duplicate mankai_mail() for the same logical message must not
			// reschedule the pending retry — keep the original timing.
			'replace_pending' => false,
		)
	);
}

/**
 * Drain the `mail_retry` queue.
 *
 * Runs on the automation cron, so timing is best-effort and depends on WP-Cron
 * firing. Each attempt updates the original `mankai_mail_log` row rather than
 * writing a new one, so one message stays one log entry.
 *
 * @return void
 */
function mankai_mail_process_retry_queue() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}

	$batch = mankai_portal_jobs_claim( 'mail_retry', (int) apply_filters( 'mankai_mail_retry_batch_size', 25 ) );

	foreach ( $batch as $job ) {
		$payload = is_array( $job['payload'] ) ? $job['payload'] : array();
		$to      = sanitize_email( (string) ( $payload['to'] ?? '' ) );
		$log_id  = absint( $payload['log_id'] ?? 0 );
		$attempt = max( 1, (int) $job['attempts'] );

		if ( ! is_email( $to ) ) {
			mankai_portal_jobs_fail( $job['id'], 'invalid recipient', 0, false, $job['claim_token'] ?? '' );
			continue;
		}
		// Suppressed since the first attempt (a bounce; an unsubscribe, for a marketing send): no further attempt.
		if ( function_exists( 'mankai_mail_stream_refused' ) && mankai_mail_stream_refused( $to, $payload ) ) {
			mankai_portal_jobs_fail( $job['id'], 'recipient suppressed', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		$headers = isset( $payload['headers'] ) && is_array( $payload['headers'] ) ? $payload['headers'] : array();

		$sent = mankai_mail_observed_send(
			$to,
			(string) ( $payload['subject'] ?? '' ),
			(string) ( $payload['html'] ?? '' ),
			$headers,
			isset( $payload['attachments'] ) && is_array( $payload['attachments'] ) ? $payload['attachments'] : array(),
			array_merge( mankai_mail_log_context( $payload, $attempt ), array( 'log_id' => $log_id ) )
		);

		$exhausted = $attempt >= (int) $job['max_attempts'];
		$delivery  = mankai_mail_observer_last_delivery();

		mankai_mail_log_update(
			$log_id,
			array_merge(
				$delivery,
				array(
					'status'   => $sent ? 'sent' : ( $exhausted ? 'failed' : 'retrying' ),
					'error'    => $sent ? '' : ( '' !== $delivery['error'] ? $delivery['error'] : mankai_mail_last_wp_mail_error() ),
					'attempts' => $attempt,
				)
			)
		);

		if ( $sent ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		if ( $exhausted ) {
			mankai_portal_jobs_fail( $job['id'], 'send failed after ' . $attempt . ' attempts', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		mankai_portal_jobs_fail( $job['id'], 'send failed', mankai_mail_retry_delay( $attempt ), true, $job['claim_token'] ?? '' );
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_mail_process_retry_queue', 30 );
