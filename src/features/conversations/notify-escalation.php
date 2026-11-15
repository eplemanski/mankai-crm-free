<?php
/**
 * Unread reminders ("escalation" digests).
 *
 * A recipient who still has unread messages a day after a notification gets a
 * reminder: at most one a day, and MANKAI_CONV_ESCALATION_MAX in all. The sweep that
 * queues a reminder and the sender that writes it count the same messages
 * (mankai_conv_notify_message_sql()). The sweep used to count any unread item, an
 * action card included, while the sender reports messages only, so a thread
 * whose only unread item was a card queued a reminder that could never be
 * written: it failed, and the next sweep queued it again, every few minutes,
 * for weeks.
 *
 * Moved out of notify.php, which is over the size limit; loaded by it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and mankai_conv_notify_message_sql() only; values go through prepare().

/**
 * Queue reminders for conversations still unread a day after the last notice.
 *
 * Only recipients with an unread message a reminder can report are picked, and
 * none while the new-messages email (whose reminder this is) is switched off.
 *
 * @param int $limit Candidate cap.
 * @return int Jobs queued.
 */
function mankai_conv_escalation_sweep( $limit = 50 ) {
	global $wpdb;

	$limit = absint( $limit );
	if ( ! $limit || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	if ( ! function_exists( 'mankai_conv_table' ) || ! function_exists( 'mankai_conv_participants_table' ) || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return 0;
	}
	if ( ! mankai_conv_mail_template_on( 'conversation_missed_messages' ) ) {
		return 0;
	}

	$parts  = mankai_conv_participants_table();
	$convs  = mankai_conv_table();
	$msgs   = mankai_conv_messages_table();
	$unread = mankai_conv_notify_message_sql( 'm' );
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.id AS participant_id, p.conversation_id
			 FROM {$parts} p
			 INNER JOIN {$convs} c ON c.id = p.conversation_id
			 WHERE c.deleted_at IS NULL
			   AND c.merged_into_conversation_id = 0
			   AND c.status = 'open'
			   AND p.revoked_at IS NULL
			   AND p.last_notified_at IS NOT NULL
			   AND p.last_notified_at <= %s
			   AND p.escalation_count < %d
			   AND (p.last_escalated_at IS NULL OR p.last_escalated_at <= %s)
			   AND EXISTS (SELECT 1 FROM {$msgs} m WHERE m.conversation_id = p.conversation_id AND m.seq > p.last_read_seq AND {$unread})
			 ORDER BY p.last_notified_at ASC
			 LIMIT %d",
			$cutoff,
			MANKAI_CONV_ESCALATION_MAX,
			$cutoff,
			$limit
		),
		ARRAY_A
	);

	$queued = 0;
	foreach ( (array) $rows as $row ) {
		if ( is_array( $row ) && mankai_conv_notify_queue_escalation( absint( $row['conversation_id'] ?? 0 ), absint( $row['participant_id'] ?? 0 ) ) ) {
			++$queued;
		}
	}
	return $queued;
}

/**
 * Subject for an escalation digest. Must never look like the first notice.
 *
 * @return string
 */
function mankai_conv_escalation_subject() {
	return __( 'You have unread messages waiting', 'mankai-crm' );
}

/**
 * Queue the escalation digest for a still-unread conversation.
 *
 * The counter lives on the participant row and advances on send, not on queue,
 * so a read that lands after queueing does not burn a slot.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient.
 * @return bool
 */
function mankai_conv_notify_queue_escalation( $conversation_id, $participant_id ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	if ( ! $conversation_id || ! $participant_id || ! function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		return false;
	}

	$participant = function_exists( 'mankai_conv_get_participant' ) ? mankai_conv_get_participant( $participant_id ) : null;
	if ( ! is_array( $participant ) || absint( $participant['conversation_id'] ?? 0 ) !== $conversation_id ) {
		return false;
	}
	if ( '' !== mankai_conv_escalation_limit_reason( $participant ) ) {
		return false;
	}

	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	$target_seq   = is_array( $conversation ) ? absint( $conversation['last_seq'] ?? 0 ) : 0;
	if ( $target_seq && absint( $participant['last_read_seq'] ?? 0 ) >= $target_seq ) {
		return false;
	}

	$job_id = (int) mankai_portal_jobs_enqueue(
		'conv_maint',
		array(
			'kind'            => 'escalation',
			'conversation_id' => $conversation_id,
			'participant_id'  => $participant_id,
			'target_seq'      => $target_seq,
		),
		array(
			'delay_seconds'   => 0,
			'idempotency_key' => 'escalate:' . $conversation_id . ':' . $participant_id,
			'max_attempts'    => 2,
			'entity_id'       => $conversation_id,
			'replace_pending' => false,
		)
	);
	return (bool) $job_id;
}

/**
 * Why a participant may not get a reminder now, or '' when they may.
 *
 * @param array<string,mixed>|null $participant Participant row.
 * @return string no_participant | cap | too_soon | ''.
 */
function mankai_conv_escalation_limit_reason( $participant ) {
	if ( ! is_array( $participant ) ) {
		return 'no_participant';
	}
	if ( absint( $participant['escalation_count'] ?? 0 ) >= MANKAI_CONV_ESCALATION_MAX ) {
		return 'cap';
	}
	$last = (string) ( $participant['last_escalated_at'] ?? '' );
	$ts   = '' !== $last ? strtotime( $last . ' UTC' ) : 0;
	return ( $ts && ( time() - $ts ) < DAY_IN_SECONDS ) ? 'too_soon' : '';
}

/**
 * Process one claimed escalation job.
 *
 * Finishes cleanly when there is nothing left to remind about. A send that
 * fails is retried; when its last attempt fails too, the try spends one of the
 * participant's reminder slots, so a mailbox that keeps failing is not queued
 * again on every sweep.
 *
 * @param array<string,mixed> $payload      Job payload.
 * @param bool                $last_attempt Whether this is the job's final attempt.
 * @return array{ok:bool,retry:bool,reason:string}
 */
function mankai_conv_escalation_handle( array $payload, $last_attempt = false ) {
	$conversation_id = absint( $payload['conversation_id'] ?? 0 );
	$participant_id  = absint( $payload['participant_id'] ?? 0 );
	$target_seq      = absint( $payload['target_seq'] ?? 0 );
	$done            = static function ( $reason, $ok = true ) {
		return array(
			'ok'     => (bool) $ok,
			'retry'  => false,
			'reason' => (string) $reason,
		);
	};

	if ( ! $conversation_id || ! $participant_id ) {
		return $done( 'missing', false );
	}
	if ( ! $target_seq && function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $conversation_id );
		$target_seq   = is_array( $conversation ) ? absint( $conversation['last_seq'] ?? 0 ) : 0;
	}

	$recheck = function_exists( 'mankai_conv_notify_recheck' )
		? mankai_conv_notify_recheck( $conversation_id, $participant_id, $target_seq )
		: array(
			'action' => 'drop',
			'reason' => 'unavailable',
		);
	if ( 'drop' === $recheck['action'] ) {
		if ( function_exists( 'mankai_conv_log_event' ) ) {
			mankai_conv_log_event(
				$conversation_id,
				'notify_suppressed',
				array(
					'participant_id' => $participant_id,
					'reason'         => $recheck['reason'],
					'stage'          => 'escalation',
				)
			);
		}
		return $done( (string) $recheck['reason'] );
	}
	if ( 'reschedule' === $recheck['action'] ) {
		return array(
			'ok'     => false,
			'retry'  => true,
			'reason' => 'present',
		);
	}

	$participant = function_exists( 'mankai_conv_get_participant' ) ? mankai_conv_get_participant( $participant_id ) : null;
	$limit       = mankai_conv_escalation_limit_reason( $participant );
	if ( '' !== $limit ) {
		return $done( $limit );
	}

	$sent = mankai_conv_escalation_send( $conversation_id, $participant_id, $target_seq );
	if ( null === $sent ) {
		return $done( 'nothing_unread' );
	}
	if ( ! $sent && $last_attempt ) {
		mankai_conv_escalation_record_send( $participant );
	}
	return array(
		'ok'     => (bool) $sent,
		'retry'  => ! $sent,
		'reason' => $sent ? 'sent' : 'send_failed',
	);
}

/**
 * A fresh link to the conversation for a reminder, or ''.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient.
 * @return string
 */
function mankai_conv_escalation_link( $conversation_id, $participant_id ) {
	$token = null;
	if ( function_exists( 'mankai_conv_token_rotate' ) ) {
		$token = mankai_conv_token_rotate( $conversation_id, $participant_id );
	} elseif ( function_exists( 'mankai_conv_token_issue' ) ) {
		$token = mankai_conv_token_issue( $conversation_id, $participant_id, 'access' );
	}
	return ( ! is_wp_error( $token ) && is_array( $token ) && ! empty( $token['url'] ) ) ? (string) $token['url'] : '';
}

/**
 * Build and send one escalation digest from still-unread messages.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient.
 * @param int $target_seq      Highest sequence to include.
 * @return bool|null True when sent, false when the send failed, null when
 *                   there was nothing to send (no unread message a reminder
 *                   reports, or the new-messages email is switched off).
 */
function mankai_conv_escalation_send( $conversation_id, $participant_id, $target_seq ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$participant     = function_exists( 'mankai_conv_get_participant' ) ? mankai_conv_get_participant( $participant_id ) : null;
	$conversation    = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $participant ) || ! is_array( $conversation ) || ! mankai_conv_mail_template_on( 'conversation_missed_messages' ) ) {
		return null;
	}
	$to = mankai_conv_notify_recipient_email( $participant );
	if ( '' === $to ) {
		return false;
	}

	$target_seq = absint( $target_seq ) ? absint( $target_seq ) : absint( $conversation['last_seq'] ?? 0 );
	$rows       = mankai_conv_notify_unread_rows( $conversation_id, absint( $participant['last_read_seq'] ?? 0 ), $target_seq );
	if ( ! $rows ) {
		return null;
	}
	$url = mankai_conv_escalation_link( $conversation_id, $participant_id );
	if ( '' === $url ) {
		return false;
	}

	$mute_url = function_exists( 'mankai_conv_mute_url' ) ? mankai_conv_mute_url( $conversation_id, $participant_id ) : '';
	$latest   = $rows[ count( $rows ) - 1 ];
	$sender   = trim( (string) ( $latest['author_label'] ?? '' ) );
	$sender   = '' !== $sender ? $sender : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '' );
	$preview  = mankai_conv_notify_preview_text( (string) ( $latest['body_text'] ?? '' ) );
	$html     = mankai_conv_notify_render_html(
		array(
			'sender'      => $sender,
			'count'       => count( $rows ),
			'preview'     => $preview,
			'cta_url'     => $url,
			'mute_url'    => $mute_url,
			'timestamp'   => mankai_conv_notify_local_time( (string) ( $latest['created_at'] ?? '' ), (string) ( $participant['timezone'] ?? '' ) ),
			'escalation'  => true,
			'attachments' => function_exists( 'mankai_conv_attachment_email_lines' ) ? mankai_conv_attachment_email_lines( $rows ) : array(),
			'include_cta' => false,
		)
	);

	// The new-messages template's button, sign-off and sender, but a subject of
	// its own: a reminder must never read like the first notice.
	$sent = mankai_conv_send_client_mail(
		$to,
		mankai_conv_escalation_subject(),
		$html,
		array(
			'event_key'       => 'conversation_escalation',
			'template'        => 'conversation_missed_messages',
			'keep_subject'    => true,
			'conversation_id' => $conversation_id,
			'cta_url'         => $url,
			'cta_label'       => __( 'Open conversation', 'mankai-crm' ),
			'mute_url'        => $mute_url,
			'event_context'   => array(
				'contact_name'     => mankai_conv_mail_contact_name( $participant ),
				'contact_email'    => $to,
				'sender_name'      => $sender,
				'conversation_url' => $url,
				'message'          => $preview,
			),
		)
	);

	if ( $sent ) {
		mankai_conv_escalation_record_send( $participant );
		mankai_conv_log_event(
			$conversation_id,
			'notify_sent',
			array(
				'participant_id' => $participant_id,
				'kind'           => 'escalation',
				'count'          => count( $rows ),
				'through_seq'    => $target_seq,
			)
		);
	}
	return (bool) $sent;
}

/**
 * Spend one of the participant's reminder slots and start the 24-hour wait.
 *
 * Called after a reminder went out, and after one that failed on its last
 * attempt.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return void
 */
function mankai_conv_escalation_record_send( array $participant ) {
	global $wpdb;

	$id = absint( $participant['id'] ?? 0 );
	if ( ! $id || ! function_exists( 'mankai_conv_participants_table' ) ) {
		return;
	}
	$wpdb->update(
		mankai_conv_participants_table(),
		array(
			'escalation_count'  => absint( $participant['escalation_count'] ?? 0 ) + 1,
			'last_escalated_at' => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $id ),
		array( '%d', '%s' ),
		array( '%d' )
	);
}
