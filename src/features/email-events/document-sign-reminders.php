<?php
/**
 * Contract reminders: each document sent to a session for signing gets one reminder 3 days after
 * it was sent while it is still unsigned (loaded by scheduled-reminders.php; the cron hook is in
 * mankai-crm-email-events.php).
 *
 * Signing is recorded on the document itself (`signed_at` on each entry of the session's
 * `project_documents`), so that is what is read; a session-wide "signed" marker was never
 * written. Sessions with a document sent in the last 30 days are looked at (`_mankai_doc_sent_at` is
 * the latest send), every one of them, a page at a time. Reminders are kept per document in
 * `_mankai_doc_sign_reminded` (instance ID => when), so a second document on a session gets its own.
 * A session gets at most one contract reminder a day, by hand or automatic, and none while one is
 * being sent. Sessions reminded before this kept them per document count every document sent
 * before that reminder as reminded. Each goes through the Remind facade with the document named
 * (args instance_id): one Messages card, one email.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/document-instance.php';

/**
 * Cron: the contract reminders that are due, up to mankai_portal_email_reminder_run_cap() a run.
 *
 * @return void
 */
function mankai_portal_email_events_run_document_sign_reminders() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || ! function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		return;
	}
	$now = time();
	mankai_portal_email_events_walk(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_status' => 'publish',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron; sessions with a document sent in the last 30 days.
				array(
					'key'     => '_mankai_doc_sent_at',
					'value'   => wp_date( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS ),
					'compare' => '>=',
					'type'    => 'DATETIME',
				),
			),
		),
		static function ( $session_id ) use ( $now ) {
			return mankai_portal_email_events_remind_session_documents( $session_id, $now );
		},
		mankai_portal_email_reminder_run_cap( 'sign' )
	);
}

/**
 * Remind one session's client about the first of its documents that is due.
 *
 * @param int $session_id Session post ID.
 * @param int $now        Unix time.
 * @return string sent, or why not.
 */
function mankai_portal_email_events_remind_session_documents( $session_id, $now ) {
	if ( mankai_portal_obligation_session_is_cancelled( $session_id ) ) {
		return 'closed';
	}
	$instance_id = mankai_portal_email_events_document_due( $session_id, $now );
	if ( '' === $instance_id ) {
		return 'not_due';
	}
	if ( '' === mankai_portal_obligation_mail_recipient( 'sign', $session_id )['email'] ) {
		return 'no_client';
	}
	$result = mankai_portal_obligation_remind_from_cron( 'sign', $session_id, array( 'instance_id' => $instance_id ) );
	$reason = (string) ( $result['reason'] ?? '' );
	if ( ! empty( $result['emailed'] ) || in_array( $reason, array( 'skipped', 'gave_up' ), true ) ) {
		$reminded                 = mankai_portal_email_events_documents_reminded( $session_id );
		$reminded[ $instance_id ] = (int) $now;
		update_post_meta( $session_id, '_mankai_doc_sign_reminded', $reminded );
	}
	return ! empty( $result['emailed'] ) ? 'sent' : ( '' !== $reason ? $reason : 'not_sent' );
}

/**
 * The session's documents already reminded: instance ID => Unix time.
 *
 * @param int $session_id Session post ID.
 * @return array<string, int>
 */
function mankai_portal_email_events_documents_reminded( $session_id ) {
	$map = get_post_meta( $session_id, '_mankai_doc_sign_reminded', true );
	return is_array( $map ) ? $map : array();
}

/**
 * The first unsigned document of the session that is due a reminder: sent 3 to 30 days ago, never
 * reminded, with no contract reminder to the session in the last day or being sent now.
 *
 * @param int $session_id Session post ID.
 * @param int $now        Unix time.
 * @return string Instance ID, '' for none.
 */
function mankai_portal_email_events_document_due( $session_id, $now ) {
	$fp   = mankai_portal_obligation_fingerprint( 'sign', $session_id );
	$last = max( mankai_portal_obligation_last_sent( 'sign', $session_id, $fp ), mankai_portal_obligation_attempt_at( 'sign', $session_id, $fp ) );
	if ( $last > 0 && $now - $last < DAY_IN_SECONDS ) {
		return '';
	}
	$reminded = mankai_portal_email_events_documents_reminded( $session_id );
	// Reminded before reminders were kept per document: everything sent before that reminder.
	$before = $reminded ? 0 : max(
		mankai_portal_email_local_ts( get_post_meta( $session_id, '_mankai_doc_sign_reminder_sent', true ) ),
		absint( get_post_meta( $session_id, '_mankai_contract_reminder_last_at', true ) )
	);
	foreach ( mankai_portal_doc_get_project_instances( $session_id ) as $inst ) {
		$id = is_array( $inst ) ? sanitize_key( (string) ( $inst['instance_id'] ?? '' ) ) : '';
		if ( '' === $id || ! empty( $inst['signed_at'] ) || ! empty( $inst['signed'] ) || isset( $reminded[ $id ] ) ) {
			continue;
		}
		// When it was sent: a document attached without being announced has no time yet (shared/document-instance.php).
		$sent = mankai_portal_email_local_ts( mankai_portal_doc_sent_at_raw( $inst ) );
		$age  = $now - $sent;
		if ( $sent > 0 && $sent > $before && $age >= 3 * DAY_IN_SECONDS && $age <= 30 * DAY_IN_SECONDS ) {
			return $id;
		}
	}
	return '';
}
