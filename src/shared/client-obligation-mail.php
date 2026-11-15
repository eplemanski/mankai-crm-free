<?php
/**
 * The Remind facade's emails (shared/client-obligation.php, which loads this file): what each
 * reminder says, and what happens when one can't go.
 *
 * What each says: mankai_portal_obligation_send_mail() picks the event and these fill it in. Titles
 * are plain text, for the subject (shared/scheduled-email-helpers.php). A contract reminder names
 * the document it is about: the one the cron asked for (args instance_id, so each document gets
 * its own reminder), else the first unsigned one. A document attached without being announced (the
 * New session wizard with its confirmation unticked) is new to the client, so asking for its
 * signature goes out as "a new document is available" (the first request), not as a reminder.
 *
 * When one can't go: a skip (the email switched off, the client opted out, no address) counts as
 * handled, so the cron's ladder moves on instead of nudging Messages every run
 * (mankai_portal_obligation_remind()). A mail error is tried again by the next cron runs for a day, by
 * email only, since the Messages card or nudge already went with the first try
 * (mankai_portal_obligation_remind_with_mail_retry()); after that it counts as handled too.
 * mankai_portal_obligation_rearm() lets a one-time reminder go again (a quote sent again).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/scheduled-email-helpers.php';

/**
 * The document a contract reminder is about: the one asked for while it is still unsigned, else
 * the first unsigned one.
 *
 * @param int                  $entity_id Session post ID.
 * @param array<string, mixed> $args      Remind args (instance_id).
 * @return array<string, mixed>|null
 */
function mankai_portal_obligation_sign_mail_instance( $entity_id, array $args ) {
	$want = sanitize_key( (string) ( $args['instance_id'] ?? '' ) );
	if ( '' !== $want && function_exists( 'mankai_portal_doc_get_instance' ) ) {
		$inst = mankai_portal_doc_get_instance( $entity_id, $want );
		if ( is_array( $inst ) && empty( $inst['signed_at'] ) && empty( $inst['signed'] ) ) {
			return $inst;
		}
	}
	if ( function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ) {
		$inst = mankai_portal_doc_get_primary_unsigned_instance( $entity_id );
		return is_array( $inst ) ? $inst : null;
	}
	return null;
}

/**
 * The email a contract request sends: the first request (a new document is available) for a document nobody was
 * emailed about yet, else the reminder.
 *
 * @param int                  $entity_id Session post ID.
 * @param array<string, mixed> $args      Remind args (instance_id).
 * @return string Email event key.
 */
function mankai_portal_obligation_sign_event( $entity_id, array $args ) {
	return mankai_portal_doc_is_email_held( mankai_portal_obligation_sign_mail_instance( $entity_id, $args ) ) ? 'new_document_available' : 'document_sign_reminder';
}

/**
 * Send a request's email. A first request for a held document (mankai_portal_obligation_sign_event()) counts the
 * document as sent once it has gone, so its reminders are timed from now.
 *
 * @param string               $event   Email event key.
 * @param array<string, mixed> $context Context from the kind's mail context function.
 * @param bool                 $force   Whether to send even when the event is switched off.
 * @return array<string, mixed> The email events result.
 */
function mankai_portal_obligation_deliver( $event, array $context, $force ) {
	$result = mankai_portal_email_events_trigger( $event, $context, array( 'force' => $force ) );
	if ( ! empty( $result['ok'] ) && 'new_document_available' === $event && ! empty( $context['_release_document'] ) ) {
		$now       = current_time( 'mysql' );
		$project   = absint( $context['entity_id'] ?? 0 );
		$instances = mankai_portal_doc_get_project_instances( $project );
		foreach ( $instances as $i => $inst ) {
			if ( is_array( $inst ) && ( $inst['instance_id'] ?? '' ) === $context['_release_document'] ) {
				unset( $instances[ $i ]['email_held'] );
				$instances[ $i ]['sent_at'] = $now;
			}
		}
		mankai_portal_doc_save_project_instances( $project, $instances );
		update_post_meta( $project, '_mankai_doc_sent_at', $now );
	}
	return $result;
}

/**
 * Merge values for a contract request or reminder (document_sign_reminder, or new_document_available for a first request).
 *
 * @param int                  $entity_id Session post ID.
 * @param array<string, mixed> $args      Remind args (instance_id).
 * @param array<string, mixed> $context   Context so far.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_sign_mail_context( $entity_id, array $args, array $context ) {
	$inst      = mankai_portal_obligation_sign_mail_instance( $entity_id, $args );
	$doc_title = is_array( $inst ) ? mankai_portal_email_plain_text( (string) ( $inst['title'] ?? '' ) ) : '';
	$sign_url  = '';
	if ( is_array( $inst ) && ! empty( $inst['instance_id'] ) && function_exists( 'mankai_portal_doc_get_view_url' ) ) {
		$sign_url = (string) mankai_portal_doc_get_view_url( $entity_id, $inst['instance_id'] );
	}
	$context['document_name'] = '' !== $doc_title ? $doc_title : __( 'Contract', 'mankai-crm' );
	$context['document_url']  = $sign_url;
	$context['project_name']  = mankai_portal_email_plain_title( $entity_id );
	$context['session_name']  = $context['project_name'];
	if ( mankai_portal_doc_is_email_held( $inst ) ) {
		// What the first request's email prints about the document, and the document to count as sent once it has gone.
		$context['document_type']     = __( 'Contract', 'mankai-crm' );
		$context['document_status']   = __( 'Needs Signature', 'mankai-crm' );
		$context['_release_document'] = (string) ( $inst['instance_id'] ?? '' );
	}
	return $context;
}

/**
 * Merge values for a questionnaire reminder: a link that opens it without signing in, renewed
 * when the old one has expired or is about to (shared/questionnaire-emails.php).
 *
 * @param int                  $entity_id Session post ID.
 * @param array<string, mixed> $context   Context so far.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_questionnaire_mail_context( $entity_id, array $context ) {
	$context['questionnaire_url'] = function_exists( 'mankai_portal_questionnaire_get_tokenized_url' )
		? (string) mankai_portal_questionnaire_get_tokenized_url( $entity_id, true )
		: '';
	$context['project_name']      = mankai_portal_email_plain_title( $entity_id );
	$context['session_name']      = $context['project_name'];
	return $context;
}

/**
 * Merge values for a quote follow-up.
 *
 * @param int                  $entity_id Quote post ID.
 * @param array<string, mixed> $context   Context so far.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_quote_mail_context( $entity_id, array $context ) {
	$quote = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( $entity_id ) : null;
	$title = is_array( $quote ) ? mankai_portal_email_plain_text( (string) ( $quote['title'] ?? '' ) ) : '';
	if ( '' === $title ) {
		$title = mankai_portal_email_plain_title( $entity_id );
	}
	$total = '';
	if ( is_array( $quote ) && function_exists( 'mankai_quote_format_currency' ) ) {
		$currency = (string) ( $quote['currency'] ?? ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : '' ) );
		$total    = (string) mankai_quote_format_currency( $quote['total_price'] ?? 0, $currency );
	}
	$context['quote_title'] = $title;
	$context['quote_total'] = $total;
	$context['quote_url']   = mankai_portal_obligation_quote_url( $entity_id );
	return $context;
}

/**
 * Merge values for a gallery selection reminder.
 *
 * @param int                  $entity_id Gallery post ID.
 * @param array<string, mixed> $context   Context so far.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_gallery_mail_context( $entity_id, array $context ) {
	$title = mankai_portal_email_plain_title( $entity_id );
	$sid   = absint( get_post_meta( $entity_id, 'mankai_session_id', true ) );
	$url   = mankai_portal_obligation_gallery_url( $entity_id );

	$context['gallery_title'] = $title;
	$context['gallery_name']  = $title;
	$context['session_name']  = mankai_portal_email_plain_title( $sid );
	$context['galleries_url'] = $url;
	$context['gallery_url']   = $url;
	if ( $sid ) {
		$context['project_id'] = $sid;
	}
	return $context;
}

/**
 * Post meta key for reminders whose email the cron is trying again.
 *
 * @return string
 */
function mankai_portal_obligation_mail_retry_meta_key() {
	return '_mankai_obligation_mail_retry';
}

/**
 * How long the cron keeps trying an email the mail server refused.
 *
 * @return int Seconds.
 */
function mankai_portal_obligation_mail_retry_window() {
	/**
	 * How long the cron tries a refused reminder email again before counting it as handled.
	 *
	 * @param int $seconds Default one day (eight runs).
	 */
	return max( HOUR_IN_SECONDS, (int) apply_filters( 'mankai_portal_obligation_mail_retry_window', DAY_IN_SECONDS ) );
}

/**
 * The retry in progress for a fingerprint: since (first refusal) and last (latest try), or null.
 * One not tried for a whole window was left behind (the record stopped needing a reminder) and is
 * forgotten.
 *
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Reminder fingerprint.
 * @return array{since:int,last:int}|null
 */
function mankai_portal_obligation_mail_retry_get( $entity_id, $fingerprint ) {
	$map  = get_post_meta( absint( $entity_id ), mankai_portal_obligation_mail_retry_meta_key(), true );
	$item = is_array( $map ) ? ( $map[ (string) $fingerprint ] ?? null ) : null;
	if ( ! is_array( $item ) || empty( $item['since'] ) ) {
		return null;
	}
	$last = absint( $item['last'] ?? $item['since'] );
	if ( time() - $last > mankai_portal_obligation_mail_retry_window() ) {
		mankai_portal_obligation_mail_retry_set( $entity_id, $fingerprint, null );
		return null;
	}
	return array(
		'since' => absint( $item['since'] ),
		'last'  => $last,
	);
}

/**
 * Store or clear the retry for a fingerprint.
 *
 * @param int                            $entity_id   Entity post ID.
 * @param string                         $fingerprint Reminder fingerprint.
 * @param array{since:int,last:int}|null $item        Null clears it.
 * @return void
 */
function mankai_portal_obligation_mail_retry_set( $entity_id, $fingerprint, $item ) {
	$entity_id = absint( $entity_id );
	$key       = mankai_portal_obligation_mail_retry_meta_key();
	$map       = get_post_meta( $entity_id, $key, true );
	$map       = is_array( $map ) ? $map : array();
	if ( null === $item && ! array_key_exists( (string) $fingerprint, $map ) ) {
		return;
	}
	if ( null === $item ) {
		unset( $map[ (string) $fingerprint ] );
	} else {
		$map[ (string) $fingerprint ] = $item;
	}
	if ( $map ) {
		update_post_meta( $entity_id, $key, $map );
	} else {
		delete_post_meta( $entity_id, $key );
	}
}

/**
 * The cron's Remind (mankai_portal_obligation_remind_from_cron()): a refused email is tried again on
 * the next runs, by email only, for a day; then it counts as handled (reason gave_up).
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Remind args (source cron, force false).
 * @return array<string, mixed> The Remind result.
 */
function mankai_portal_obligation_remind_with_mail_retry( $kind, $entity_id, array $args ) {
	$fp    = mankai_portal_obligation_fingerprint( $kind, $entity_id, $args );
	$retry = '' !== $fp ? mankai_portal_obligation_mail_retry_get( $entity_id, $fp ) : null;
	if ( null !== $retry ) {
		$args['email_only'] = true; // The Messages card or nudge went with the first try.
	}

	$result = mankai_portal_obligation_remind( $kind, $entity_id, $args );
	if ( '' === $fp ) {
		return $result;
	}
	if ( 'send_failed' !== ( $result['reason'] ?? '' ) ) {
		mankai_portal_obligation_mail_retry_set( $entity_id, $fp, null );
		return $result;
	}

	$now = time();
	if ( null !== $retry && $now - $retry['since'] >= mankai_portal_obligation_mail_retry_window() ) {
		mankai_portal_obligation_mail_retry_set( $entity_id, $fp, null );
		mankai_portal_obligation_touch_last_sent( $kind, $entity_id, $fp );
		$result['reason'] = 'gave_up';
		return $result;
	}
	mankai_portal_obligation_mail_retry_set(
		$entity_id,
		$fp,
		array(
			'since' => null !== $retry ? $retry['since'] : $now,
			'last'  => $now,
		)
	);
	return $result;
}

/**
 * Let the cron's one-time reminder for a record go again, as if it had never been sent: the
 * last-sent clock, an unresolved attempt, a retry in progress and the older marker of its kind.
 *
 * @param string $kind      quote or gallery (the one-time kinds the cron sends per record).
 * @param int    $entity_id Record post ID.
 * @return void
 */
function mankai_portal_obligation_rearm( $kind, $entity_id ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$fp        = mankai_portal_obligation_fingerprint( $kind, $entity_id );
	if ( $entity_id < 1 || '' === $fp ) {
		return;
	}
	foreach ( array( mankai_portal_obligation_last_sent_meta_key(), mankai_portal_obligation_attempt_meta_key() ) as $key ) {
		$map = get_post_meta( $entity_id, $key, true );
		if ( is_array( $map ) && array_key_exists( $fp, $map ) ) {
			unset( $map[ $fp ] );
			update_post_meta( $entity_id, $key, $map );
		}
	}
	mankai_portal_obligation_mail_retry_set( $entity_id, $fp, null );
	$older = array(
		'quote'   => '_mankai_quote_followup_sent',
		'gallery' => '_mankai_sel_reminder_sent',
	);
	if ( isset( $older[ $kind ] ) ) {
		delete_post_meta( $entity_id, $older[ $kind ] );
	}
}
