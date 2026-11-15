<?php
/**
 * Missed-message notification engine.
 *
 * Implements `NOTIFICATION_RULES.md` §1–§5 literally. Three things about it are
 * easy to get subtly wrong, so they are called out here:
 *
 * 1. **Fold-in must not reschedule.** Five messages in one window are one email.
 *    `mankai_portal_jobs_enqueue()` with the default `replace_pending = true` rewrites
 *    `scheduled_at`, so a chatty sender would push their own notification into the
 *    future forever; with `replace_pending = false` the payload never updates and
 *    the email would describe only the first message. Neither is right, so this
 *    file writes the payload directly and leaves `scheduled_at` alone.
 * 2. **Both cancellation mechanisms are required.** A job can be claimed a
 *    millisecond before a read lands, so the proactive cancel cannot be the only
 *    guard; the worker re-reads the participant immediately before sending.
 * 3. **A present recipient is rescheduled, not cancelled.** They are looking at
 *    the conversation now; if they wander off, the notification should still fire.
 *
 * Timing is **best-effort**: WordPress runs scheduled work only when a request
 * arrives. Nothing here promises a delivery deadline.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// Which messages a notice reports, the Customizer template behind each email, and the unread reminders.
require_once __DIR__ . '/notify-messages.php';
require_once __DIR__ . '/mail-template.php';
require_once __DIR__ . '/notify-escalation.php';

/** Presence window that delays a notification (rule 4). Never a skip. */
if ( ! defined( 'MANKAI_CONV_NOTIFY_PRESENT_WINDOW' ) ) {
	define( 'MANKAI_CONV_NOTIFY_PRESENT_WINDOW', 90 );
}

/** Quiet period after a notification before another may be sent. */
if ( ! defined( 'MANKAI_CONV_NOTIFY_COOLDOWN' ) ) {
	define( 'MANKAI_CONV_NOTIFY_COOLDOWN', 20 * MINUTE_IN_SECONDS );
}

/** Maximum notifications per recipient per conversation per 24h. */
if ( ! defined( 'MANKAI_CONV_NOTIFY_CAP_24H' ) ) {
	define( 'MANKAI_CONV_NOTIFY_CAP_24H', 4 );
}

/** Nudge anti-spam: one email per card per this long. */
if ( ! defined( 'MANKAI_CONV_NUDGE_INTERVAL' ) ) {
	// Daily is enough. Four hours felt like spam when the recipient could not
	// open the conversation (cookie dropped after the email click).
	define( 'MANKAI_CONV_NUDGE_INTERVAL', DAY_IN_SECONDS );
}

/** Escalation digests per conversation, ever. */
if ( ! defined( 'MANKAI_CONV_ESCALATION_MAX' ) ) {
	define( 'MANKAI_CONV_ESCALATION_MAX', 3 );
}

/** How long a successful visible listener poll keeps the staff-seen transient. */
if ( ! defined( 'MANKAI_CONV_STAFF_SEEN_TTL' ) ) {
	define( 'MANKAI_CONV_STAFF_SEEN_TTL', 45 );
}

/** Freshness window for rule 5. Shorter than the hidden poll (120s). */
if ( ! defined( 'MANKAI_CONV_STAFF_SEEN_FRESH' ) ) {
	define( 'MANKAI_CONV_STAFF_SEEN_FRESH', 40 );
}

/*
-------------------------------------------------------------------------
 * Settings
 * ----------------------------------------------------------------------
 */

/**
 * Conversation settings with defaults.
 *
 * @return array<string,mixed>
 */
function mankai_conv_get_settings() {
	$stored = get_option( 'mankai_conv_settings', array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	return array_merge(
		array(
			'email_previews'             => true,
			// Completion Phase 04 flipped this after mankai_conv_staff_mark_seen() existed.
			'staff_presence_suppression' => true,
			'notification_sound'         => false,
			'widget_enabled'             => false, // Off until the studio turns it on; a site that had the plugin keeps it on (widget.php).
			'widget_greeting'            => '',
			'widget_auto_inject'         => true,
			// Away message: shown when the calendar's weekday schedule is closed.
			'away_enabled'               => true,
			'away_message'               => '',
			// Proactive "need help?" nudge beside the launcher.
			'nudge_enabled'              => true,
			'nudge_message'              => '',
			'nudge_delay'                => 12,
		),
		$stored
	);
}

/**
 * Whether "staff is active anywhere in Mankai" may suppress a notification.
 *
 * @return bool
 */
function mankai_conv_staff_presence_suppression_enabled() {
	$settings = mankai_conv_get_settings();
	return ! empty( $settings['staff_presence_suppression'] );
}

/**
 * Write (or clear) the staff-seen signal the listener owns.
 *
 * @param int  $user_id Staff user ID.
 * @param bool $healthy False when the listener is backing off.
 * @return bool
 */
function mankai_conv_staff_mark_seen( $user_id, $healthy = true ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return false;
	}
	$key = 'mankai_conv_staff_seen_' . $user_id;
	if ( ! $healthy ) {
		delete_transient( $key );
		return false;
	}
	return (bool) set_transient(
		$key,
		array(
			'at'      => time(),
			'healthy' => 1,
		),
		MANKAI_CONV_STAFF_SEEN_TTL
	);
}

/**
 * Whether a staff user has a *fresh* listener signal.
 *
 * Missing, stale, or unhealthy (backoff) never suppress. Silence is worse
 * than a redundant email.
 *
 * @param int $user_id Staff user ID.
 * @return bool
 */
function mankai_conv_staff_present_anywhere( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return false;
	}
	$raw = get_transient( 'mankai_conv_staff_seen_' . $user_id );
	if ( false === $raw || null === $raw || '' === $raw ) {
		return false;
	}
	if ( is_array( $raw ) ) {
		if ( empty( $raw['healthy'] ) ) {
			return false;
		}
		$at = (int) ( $raw['at'] ?? 0 );
		if ( $at < 1 ) {
			return false;
		}
		return ( time() - $at ) <= MANKAI_CONV_STAFF_SEEN_FRESH;
	}
	return (bool) $raw;
}

/*
-------------------------------------------------------------------------
 * Rule evaluation — NOTIFICATION_RULES.md §1
 * ----------------------------------------------------------------------
 */

/**
 * Idempotency key for a missed-message notification.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @return string
 */
function mankai_conv_notify_key( $conversation_id, $participant_id ) {
	return 'notify:' . absint( $conversation_id ) . ':' . absint( $participant_id );
}

/**
 * Idempotency key for a card/nudge notification.
 *
 * @param int $card_id        Action card ID.
 * @param int $participant_id Participant ID.
 * @return string
 */
function mankai_conv_card_notify_key( $card_id, $participant_id ) {
	return 'card:' . absint( $card_id ) . ':' . absint( $participant_id );
}

/**
 * Decide what to do about one notifying event for one recipient.
 *
 * The §1 table, evaluated top to bottom, first match wins.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $participant_id  Recipient participant ID.
 * @param int    $target_seq      Sequence number that triggered this.
 * @param string $trigger         'message' | 'nudge' | 'card' | 'escalation'.
 * @return array{action:string,delay:int,reason:string}
 */
function mankai_conv_notify_evaluate( $conversation_id, $participant_id, $target_seq, $trigger = 'message' ) {
	$skip  = static function ( $reason ) {
		return array(
			'action' => 'skip',
			'delay'  => 0,
			'reason' => $reason,
		);
	};
	$queue = static function ( $delay, $reason ) {
		return array(
			'action' => 'queue',
			'delay'  => (int) $delay,
			'reason' => $reason,
		);
	};

	$participant = mankai_conv_get_participant( $participant_id );
	if ( null === $participant ) {
		return $skip( 'no_participant' );
	}
	if ( ! mankai_conv_participant_is_live( $participant ) ) {
		return $skip( 'revoked' );
	}

	$now = time();

	// 1. Opted out.
	if ( 'none' === (string) $participant['notify_pref'] ) {
		return $skip( 'pref' );
	}

	// 2. Muted.
	if ( ! empty( $participant['muted_until'] ) && strtotime( (string) $participant['muted_until'] . ' UTC' ) > $now ) {
		return $skip( 'muted' );
	}

	// 3. Address is known bad. Staff UI surfaces this; sending again is pointless.
	if ( 'undeliverable' === (string) $participant['delivery_state'] ) {
		return $skip( 'undeliverable' );
	}

	// 4. Looking at this conversation — delay, never skip. Presence is a
	// reason to wait; only a read may forget the notification.
	$presence = function_exists( 'mankai_conv_participant_presence_state' )
		? mankai_conv_participant_presence_state( $participant )
		: '';
	if ( in_array( $presence, array( 'active', 'visible' ), true ) ) {
		$reason = ( 'active' === $presence ) ? 'present_active' : 'present_visible';
		return $queue( MANKAI_CONV_NOTIFY_PRESENT_WINDOW, $reason );
	}

	$is_staff = ( 'staff' === (string) $participant['party_type'] );

	if ( $is_staff ) {
		// 5. Active elsewhere in Mankai — only when the listener wrote a
		// fresh staff-seen signal (completion Phase 04).
		if ( mankai_conv_staff_presence_suppression_enabled()
			&& mankai_conv_staff_present_anywhere( absint( $participant['user_id'] ) ) ) {
			return $queue( 5 * MINUTE_IN_SECONDS, 'staff_present_elsewhere' );
		}

		// 6. First client message on a widget conversation — a stranger is
		// waiting, so this is the one case that gets a faster nudge.
		if ( mankai_conv_notify_is_first_widget_message( $conversation_id, $target_seq ) ) {
			return $queue( 60, 'staff_first_widget_message' );
		}

		// 7. Any other staff case.
		return $queue( 2 * MINUTE_IN_SECONDS, 'staff_default' );
	}

	// 8. Client who was here recently — likely to come back on their own.
	if ( ! empty( $participant['last_seen_at'] ) ) {
		$seen = strtotime( (string) $participant['last_seen_at'] . ' UTC' );
		if ( $seen && ( $now - $seen ) <= 10 * MINUTE_IN_SECONDS ) {
			return $queue( 10 * MINUTE_IN_SECONDS, 'client_recently_present' );
		}
	}

	// 9. Client, any other case.
	return $queue( 2 * MINUTE_IN_SECONDS, 'client_default' );
}

/**
 * Whether this is the first client message on a widget-origin conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $target_seq      Sequence that triggered the notification.
 * @return bool
 */
function mankai_conv_notify_is_first_widget_message( $conversation_id, $target_seq ) {
	global $wpdb;

	$conversation = mankai_conv_get( $conversation_id );
	if ( null === $conversation || 'widget' !== (string) $conversation['origin'] ) {
		return false;
	}
	$messages = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$earlier = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$messages}
			 WHERE conversation_id = %d AND author_type = 'client' AND kind = 'message'
			   AND deleted_at IS NULL AND seq < %d",
			absint( $conversation_id ),
			absint( $target_seq )
		)
	);
	return 0 === $earlier;
}

/**
 * Whether the recipient has hit the 24-hour cap.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return bool
 */
function mankai_conv_notify_capped( array $participant ) {
	$count = absint( $participant['notify_count_window'] ?? 0 );
	if ( $count < MANKAI_CONV_NOTIFY_CAP_24H ) {
		return false;
	}
	$start = (string) ( $participant['notify_window_start'] ?? '' );
	if ( '' === $start ) {
		return false;
	}
	$started = strtotime( $start . ' UTC' );
	return $started && ( time() - $started ) < DAY_IN_SECONDS;
}

/*
-------------------------------------------------------------------------
 * Queueing
 * ----------------------------------------------------------------------
 */

/**
 * Evaluate and queue (or fold into, or skip) a notification.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $participant_id  Recipient.
 * @param int    $target_seq      Sequence that triggered this.
 * @param string $trigger         Trigger label.
 * @return array{queued:bool,reason:string,job_id:int,folded:bool}
 */
function mankai_conv_notify_queue( $conversation_id, $participant_id, $target_seq, $trigger = 'message' ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$target_seq      = absint( $target_seq );

	$result = array(
		'queued' => false,
		'reason' => '',
		'job_id' => 0,
		'folded' => false,
	);

	if ( ! $conversation_id || ! $participant_id || ! function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		$result['reason'] = 'unavailable';
		return $result;
	}

	$decision = mankai_conv_notify_evaluate( $conversation_id, $participant_id, $target_seq, $trigger );
	if ( 'skip' === $decision['action'] ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'reason'         => $decision['reason'],
			)
		);
		$result['reason'] = $decision['reason'];
		return $result;
	}

	$participant = mankai_conv_get_participant( $participant_id );
	if ( null === $participant ) {
		$result['reason'] = 'no_participant';
		return $result;
	}

	if ( mankai_conv_notify_capped( $participant ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'reason'         => 'cap_24h',
			)
		);
		$result['reason'] = 'cap_24h';
		return $result;
	}

	$key   = mankai_conv_notify_key( $conversation_id, $participant_id );
	$delay = (int) $decision['delay'];

	// Cooldown: never sooner than 20 minutes after the last send.
	if ( ! empty( $participant['last_notified_at'] ) ) {
		$last = strtotime( (string) $participant['last_notified_at'] . ' UTC' );
		if ( $last ) {
			$earliest = $last + MANKAI_CONV_NOTIFY_COOLDOWN;
			$delay    = max( $delay, $earliest - time() );
		}
	}
	$delay = max( 0, (int) $delay );

	$payload = array(
		'conversation_id' => $conversation_id,
		'participant_id'  => $participant_id,
		'target_seq'      => $target_seq,
		'trigger'         => sanitize_key( $trigger ),
	);

	// Fold-in: a pending job for this recipient already covers this burst.
	$existing = mankai_conv_notify_pending_job( 'conv_notify', $key );
	if ( $existing ) {
		mankai_conv_notify_update_payload( $existing, $payload );
		mankai_conv_log_event(
			$conversation_id,
			'notify_queued',
			array(
				'participant_id' => $participant_id,
				'job_id'         => $existing,
				'folded'         => true,
				'reason'         => $decision['reason'],
			)
		);
		$result['queued'] = true;
		$result['job_id'] = $existing;
		$result['folded'] = true;
		$result['reason'] = 'folded';
		return $result;
	}

	$job_id = (int) mankai_portal_jobs_enqueue(
		'conv_notify',
		$payload,
		array(
			'delay_seconds'   => $delay,
			'idempotency_key' => $key,
			'max_attempts'    => 3,
			'entity_id'       => $conversation_id,
		)
	);

	mankai_conv_log_event(
		$conversation_id,
		'notify_queued',
		array(
			'participant_id' => $participant_id,
			'job_id'         => $job_id,
			'delay'          => $delay,
			'reason'         => $decision['reason'],
		)
	);

	$result['queued'] = (bool) $job_id;
	$result['job_id'] = $job_id;
	$result['reason'] = $decision['reason'];
	return $result;
}

/**
 * The pending job ID for a queue + idempotency key, or 0.
 *
 * @param string $queue Queue name.
 * @param string $key   Idempotency key.
 * @return int
 */
function mankai_conv_notify_pending_job( $queue, $key ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_portal_jobs_table' ) ) {
		return 0;
	}
	$table = mankai_portal_jobs_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE queue = %s AND idempotency_key = %s AND status = 'pending' LIMIT 1",
			(string) $queue,
			(string) $key
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Update a pending job's payload **without touching `scheduled_at`**.
 *
 * This is the whole point of the fold-in path: `mankai_portal_jobs_enqueue()` either
 * rewrites `scheduled_at` (`replace_pending = true`) or updates nothing at all
 * (`false`). Neither gives "same schedule, newer payload".
 *
 * @param int                 $job_id  Job ID.
 * @param array<string,mixed> $payload New payload.
 * @return bool
 */
function mankai_conv_notify_update_payload( $job_id, array $payload ) {
	global $wpdb;

	$job_id = absint( $job_id );
	if ( ! $job_id || ! function_exists( 'mankai_portal_jobs_table' ) ) {
		return false;
	}
	$updated = $wpdb->update(
		mankai_portal_jobs_table(),
		array(
			'payload'    => wp_json_encode( $payload ),
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $job_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Proactively cancel pending notifications for a recipient — §3(a).
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @return int Rows cancelled.
 */
function mankai_conv_notify_cancel( $conversation_id, $participant_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	if ( ! $conversation_id || ! $participant_id || ! function_exists( 'mankai_portal_jobs_table' ) ) {
		return 0;
	}

	$table = mankai_portal_jobs_table();
	$key   = mankai_conv_notify_key( $conversation_id, $participant_id );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (int) $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table}
			 SET status = 'cancelled', claim_token = '', updated_at = %s
			 WHERE queue IN ('conv_notify','conv_card_notify')
			   AND idempotency_key = %s AND status = 'pending'",
			gmdate( 'Y-m-d H:i:s' ),
			$key
		)
	);

	if ( $rows > 0 ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'reason'         => 'cancelled_on_read',
				'jobs'           => $rows,
			)
		);
	}
	return $rows;
}

/*
-------------------------------------------------------------------------
 * Fan-out from a posted message
 * ----------------------------------------------------------------------
 */

/**
 * Queue notifications for everyone who did not write the message.
 *
 * Notes and system events never notify (§6).
 *
 * @param int $conversation_id Conversation ID.
 * @param int $message_id      Message ID.
 * @param int $seq             Sequence number.
 * @return void
 */
function mankai_conv_notify_on_message( $conversation_id, $message_id, $seq ) {
	global $wpdb;

	if ( ! mankai_conv_schema_ready() ) {
		return;
	}
	$messages = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$message = $wpdb->get_row(
		$wpdb->prepare( "SELECT kind, author_type, author_participant_id, event_type FROM {$messages} WHERE id = %d", absint( $message_id ) ),
		ARRAY_A
	);
	// §6: only human messages notify, and never one that has its own email (a
	// staff reschedule's chat note: the reschedule email already went out).
	if ( ! is_array( $message ) || 'message' !== (string) $message['kind'] || 'assistant' === (string) $message['author_type'] || in_array( (string) ( $message['event_type'] ?? '' ), mankai_conv_notify_silent_event_types(), true ) ) { // The studio's assistant speaks for the studio: its lines never notify staff.
		return;
	}

	$author_participant = absint( $message['author_participant_id'] );
	$author_is_staff    = ( 'staff' === (string) $message['author_type'] );

	foreach ( mankai_conv_get_participants( $conversation_id ) as $participant ) {
		$pid = absint( $participant['id'] );
		if ( $pid === $author_participant ) {
			continue;
		}
		// Staff do not notify each other about their own side of the thread.
		if ( $author_is_staff && 'staff' === (string) $participant['party_type'] ) {
			continue;
		}
		if ( ! $author_is_staff && 'client' === (string) $participant['party_type'] ) {
			continue;
		}
		mankai_conv_notify_queue( $conversation_id, $pid, $seq, 'message' );
	}
}
add_action( 'mankai_conversation_message_received', 'mankai_conv_notify_on_message', 10, 3 );

/*
-------------------------------------------------------------------------
 * Worker
 * ----------------------------------------------------------------------
 */

/**
 * Drain the missed-message queue.
 *
 * @param int $limit Batch size.
 * @return int Jobs processed.
 */
function mankai_conv_notify_worker( $limit = 25 ) {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$batch = mankai_portal_jobs_claim( 'conv_notify', absint( $limit ) );
	$done  = 0;

	foreach ( $batch as $job ) {
		$payload         = is_array( $job['payload'] ) ? $job['payload'] : array();
		$conversation_id = absint( $payload['conversation_id'] ?? 0 );
		$participant_id  = absint( $payload['participant_id'] ?? 0 );
		$target_seq      = absint( $payload['target_seq'] ?? 0 );

		if ( ! $conversation_id || ! $participant_id ) {
			mankai_portal_jobs_fail( $job['id'], 'missing context', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		// §3(b) — re-read the participant NOW. The payload is stale by definition:
		// it was written when the message arrived, not when we are about to send.
		$recheck = mankai_conv_notify_recheck( $conversation_id, $participant_id, $target_seq );
		if ( 'send' !== $recheck['action'] ) {
			if ( 'reschedule' === $recheck['action'] ) {
				// Present right now — they may still wander off, so defer.
				mankai_portal_jobs_fail( $job['id'], 'recipient present; deferred', 5 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
			} else {
				mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
				mankai_conv_log_event(
					$conversation_id,
					'notify_suppressed',
					array(
						'participant_id' => $participant_id,
						'reason'         => $recheck['reason'],
						'stage'          => 'worker',
					)
				);
			}
			++$done;
			continue;
		}

		// Null: nothing left to report, or the email is switched off. That is
		// done, not a failed send that would mark the recipient undeliverable.
		$sent = mankai_conv_notify_send( $conversation_id, $participant_id, $target_seq );
		if ( null === $sent || $sent ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
		} else {
			$attempts  = (int) $job['attempts'];
			$exhausted = $attempts >= (int) $job['max_attempts'];
			$delay     = 1 === $attempts ? 5 * MINUTE_IN_SECONDS : ( 2 === $attempts ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
			mankai_conv_notify_mark_delivery_state( $participant_id, $exhausted ? 'undeliverable' : 'soft_fail' );
			mankai_portal_jobs_fail( $job['id'], 'notification send failed', $exhausted ? 0 : $delay, ! $exhausted, $job['claim_token'] ?? '' );
			mankai_conv_log_event(
				$conversation_id,
				'notify_failed',
				array(
					'participant_id' => $participant_id,
					'attempts'       => $attempts,
				)
			);
		}
		++$done;
	}

	return $done;
}

/**
 * The §3(b) pre-send re-check.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @param int $target_seq      Target sequence.
 * @return array{action:string,reason:string}
 */
function mankai_conv_notify_recheck( $conversation_id, $participant_id, $target_seq ) {
	$participant = mankai_conv_get_participant( $participant_id );
	if ( ! mankai_conv_participant_is_live( $participant ) ) {
		return array(
			'action' => 'drop',
			'reason' => 'no_participant',
		);
	}

	// Already read it — the whole reason for the notification is gone.
	// target_seq 0 is a card/nudge: there is no message cursor to compare.
	if ( $target_seq > 0 && absint( $participant['last_read_seq'] ) >= absint( $target_seq ) ) {
		return array(
			'action' => 'drop',
			'reason' => 'read',
		);
	}
	if ( 'none' === (string) $participant['notify_pref'] ) {
		return array(
			'action' => 'drop',
			'reason' => 'pref',
		);
	}
	if ( ! empty( $participant['muted_until'] ) && strtotime( (string) $participant['muted_until'] . ' UTC' ) > time() ) {
		return array(
			'action' => 'drop',
			'reason' => 'muted',
		);
	}
	if ( 'undeliverable' === (string) $participant['delivery_state'] ) {
		return array(
			'action' => 'drop',
			'reason' => 'undeliverable',
		);
	}
	if ( mankai_conv_notify_capped( $participant ) ) {
		return array(
			'action' => 'drop',
			'reason' => 'cap_24h',
		);
	}
	$presence = function_exists( 'mankai_conv_participant_presence_state' )
		? mankai_conv_participant_presence_state( $participant )
		: '';
	if ( 'active' === $presence ) {
		return array(
			'action' => 'reschedule',
			'reason' => 'present',
		);
	}
	return array(
		'action' => 'send',
		'reason' => 'ok',
	);
}

/**
 * Record a delivery problem against the recipient.
 *
 * @param int    $participant_id Participant ID.
 * @param string $state          'ok' | 'soft_fail' | 'undeliverable'.
 * @return void
 */
function mankai_conv_notify_mark_delivery_state( $participant_id, $state ) {
	global $wpdb;

	if ( ! in_array( $state, array( 'ok', 'soft_fail', 'undeliverable' ), true ) ) {
		return;
	}
	$wpdb->update(
		mankai_conv_participants_table(),
		array( 'delivery_state' => $state ),
		array( 'id' => absint( $participant_id ) ),
		array( '%s' ),
		array( '%d' )
	);
}

/*
-------------------------------------------------------------------------
 * Composition and send — §5
 * ----------------------------------------------------------------------
 */

/**
 * Build and send one missed-message notification.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient.
 * @param int $target_seq      Highest sequence to report.
 * @return bool|null True when sent, false when the send failed, null when
 *                   there was nothing to send (all read or already reported,
 *                   or the new-messages email is switched off).
 */
function mankai_conv_notify_send( $conversation_id, $participant_id, $target_seq ) {
	$participant  = mankai_conv_get_participant( $participant_id );
	$conversation = mankai_conv_get( $conversation_id );
	if ( null === $participant || null === $conversation || ! mankai_conv_mail_template_on( 'conversation_missed_messages' ) ) {
		return null;
	}
	$to = mankai_conv_notify_recipient_email( $participant );
	if ( '' === $to ) {
		mankai_conv_notify_mark_delivery_state( $participant_id, 'undeliverable' );
		return false;
	}

	// Everything unread since the last notification, up to the trigger.
	$floor = max( absint( $participant['last_notified_seq'] ), absint( $participant['last_read_seq'] ) );
	$rows  = mankai_conv_notify_unread_rows( $conversation_id, $floor, $target_seq );
	if ( empty( $rows ) ) {
		return null;
	}

	$count  = count( $rows );
	$latest = $rows[ $count - 1 ];
	$sender = trim( (string) $latest['author_label'] );
	if ( '' === $sender ) {
		$sender = function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' );
	}

	// Subject gains the project only when every folded message shares one.
	$projects = array_unique( array_map( 'absint', wp_list_pluck( $rows, 'ctx_project_id' ) ) );
	$suffix   = '';
	if ( 1 === count( $projects ) && (int) $projects[0] > 0 ) {
		// As typed: get_the_title() would texturize " - " into an en dash.
		$title = (string) get_post_field( 'post_title', (int) $projects[0], 'raw' );
		if ( '' !== $title ) {
			$suffix = ' · ' . $title;
		}
	}
	$preview = mankai_conv_notify_preview_text( (string) $latest['body_text'] );

	// Rotate so the link in the newest email is the freshest one; the previous
	// token keeps working for its grace period so older emails still open.
	$token = mankai_conv_token_rotate( $conversation_id, $participant_id );
	if ( is_wp_error( $token ) ) {
		return false;
	}
	$mute_url = mankai_conv_mute_url( $conversation_id, $participant_id );

	$html = mankai_conv_notify_render_html(
		array(
			'sender'      => $sender,
			'count'       => $count,
			'preview'     => $preview,
			'cta_url'     => $token['url'],
			'mute_url'    => $mute_url,
			'timestamp'   => mankai_conv_notify_local_time( (string) $latest['created_at'], (string) $participant['timezone'] ),
			'attachments' => function_exists( 'mankai_conv_attachment_email_lines' ) ? mankai_conv_attachment_email_lines( $rows ) : array(),
			'include_cta' => false,
		)
	);

	$sent = mankai_conv_send_client_mail(
		$to,
		mankai_conv_notify_first_subject( $sender, $count ) . $suffix,
		$html,
		array(
			'event_key'       => 'conversation_missed_messages',
			'subject_suffix'  => $suffix,
			'conversation_id' => $conversation_id,
			'cta_url'         => (string) $token['url'],
			'cta_label'       => __( 'Open conversation', 'mankai-crm' ),
			'mute_url'        => $mute_url,
			'event_context'   => array(
				'contact_name'     => mankai_conv_mail_contact_name( $participant ),
				'contact_email'    => $to,
				'sender_name'      => $sender,
				'conversation_url' => (string) $token['url'],
				'message'          => $preview,
			),
		)
	);

	if ( $sent ) {
		mankai_conv_notify_record_send( $participant, absint( $target_seq ) );
		mankai_conv_log_event(
			$conversation_id,
			'notify_sent',
			array(
				'participant_id' => $participant_id,
				'count'          => $count,
				'through_seq'    => absint( $target_seq ),
			)
		);
	}

	return (bool) $sent;
}

/**
 * Advance the recipient's notification bookkeeping after a successful send.
 *
 * @param array<string,mixed> $participant Participant row.
 * @param int                 $through_seq Sequence reported.
 * @return void
 */
function mankai_conv_notify_record_send( array $participant, $through_seq ) {
	global $wpdb;

	$now   = gmdate( 'Y-m-d H:i:s' );
	$start = (string) ( $participant['notify_window_start'] ?? '' );
	$count = absint( $participant['notify_count_window'] ?? 0 );

	$started = $start ? strtotime( $start . ' UTC' ) : 0;
	if ( ! $started || ( time() - $started ) >= DAY_IN_SECONDS ) {
		$start = $now;
		$count = 1;
	} else {
		++$count;
	}

	$wpdb->update(
		mankai_conv_participants_table(),
		array(
			'last_notified_at'    => $now,
			'last_notified_seq'   => absint( $through_seq ),
			'notify_window_start' => $start,
			'notify_count_window' => $count,
			'delivery_state'      => 'ok',
		),
		array( 'id' => absint( $participant['id'] ) ),
		array( '%s', '%d', '%s', '%d', '%s' ),
		array( '%d' )
	);
}

/**
 * Display name for a conversation email greeting.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return string
 */
function mankai_conv_mail_contact_name( array $participant ) {
	$name = trim( (string) ( $participant['display_name'] ?? '' ) );
	if ( '' !== $name ) {
		return $name;
	}
	$email = function_exists( 'sanitize_email' )
		? sanitize_email( (string) ( $participant['contact_email'] ?? '' ) )
		: trim( (string) ( $participant['contact_email'] ?? '' ) );
	return $email;
}

/**
 * Send a conversation email through the branded studio card.
 *
 * Conversation sends used to hand a bare <p> to mankai_mail(), so inboxes and
 * Mailpit showed an unstyled paragraph plus a black button. This always
 * wraps the copy — Email Customizer shell when it is loaded, otherwise a
 * self-contained table card that lives in this file. The subject, button,
 * sign-off and studio sender come from the email's Customizer template
 * (mail-template.php); the button always opens the conversation's own link.
 *
 * @param string              $to            Recipient.
 * @param string              $subject       Built-in subject.
 * @param string              $fragment_html Already-escaped body fragment.
 * @param array<string,mixed> $args          event_key, template (defaults to event_key), keep_subject,
 *                                           subject_suffix, conversation_id, cta_url, cta_label, mute_url, event_context.
 * @return bool
 */
function mankai_conv_send_client_mail( $to, $subject, $fragment_html, array $args = array() ) {
	$to              = function_exists( 'sanitize_email' ) ? sanitize_email( (string) $to ) : (string) $to;
	$mute_url        = (string) ( $args['mute_url'] ?? '' );
	$event_key       = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $args['event_key'] ?? '' ) ) : (string) ( $args['event_key'] ?? '' );
	$template        = (string) ( $args['template'] ?? $event_key );
	$conversation_id = absint( $args['conversation_id'] ?? 0 );
	$parts           = mankai_conv_mail_template_parts(
		$template,
		(array) ( $args['event_context'] ?? array() ),
		array(
			'subject'        => (string) $subject,
			'subject_suffix' => (string) ( $args['subject_suffix'] ?? '' ),
			'cta_label'      => (string) ( $args['cta_label'] ?? __( 'Open conversation', 'mankai-crm' ) ),
			'keep_subject'   => ! empty( $args['keep_subject'] ),
		)
	);

	$html = mankai_conv_mail_branded_html(
		(string) $fragment_html,
		array(
			'subject'      => $parts['subject'],
			'cta_label'    => $parts['cta_label'],
			'cta_url'      => (string) ( $args['cta_url'] ?? '' ),
			'mute_url'     => $mute_url,
			'event_key'    => $template,
			'closing_text' => $parts['closing_text'],
		)
	);

	return mankai_conv_mail_deliver(
		$to,
		$parts['subject'],
		$html,
		array(
			'event_key'        => $event_key,
			'context_type'     => 'conversation',
			'context_id'       => $conversation_id,
			'conversation_id'  => $conversation_id,
			'list_unsubscribe' => $mute_url ? ( '<' . $mute_url . '>' ) : '',
			'headers'          => $parts['headers'],
			'retry'            => false,
		)
	);
}

/**
 * Hand one finished conversation email to the transport.
 *
 * Retry stays off (the job queues retry, and a mail-retry payload would hold
 * the tokenized link). The mankai_conv_mail_send filter lets a test or an
 * extension take the send over.
 *
 * @param string              $to        Recipient.
 * @param string              $subject   Plain-text subject.
 * @param string              $html      Whole HTML document.
 * @param array<string,mixed> $mail_args mankai_mail() arguments.
 * @return bool
 */
function mankai_conv_mail_deliver( $to, $subject, $html, array $mail_args ) {
	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_conv_mail_send', null, $to, $subject, $html, $mail_args );
		if ( null !== $filtered ) {
			return (bool) $filtered;
		}
	}
	return function_exists( 'mankai_mail' ) ? (bool) mankai_mail( $to, $subject, $html, $mail_args ) : false;
}

/**
 * Escape text for an email document without assuming every WP helper is loaded.
 *
 * @param string $text Raw text.
 * @return string
 */
function mankai_conv_mail_esc_html( $text ) {
	return function_exists( 'esc_html' )
		? esc_html( (string) $text )
		: htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape a URL for an email document without assuming every WP helper is loaded.
 *
 * @param string $url Raw URL.
 * @return string
 */
function mankai_conv_mail_esc_url( $url ) {
	return function_exists( 'esc_url' )
		? esc_url( (string) $url )
		: htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape an attribute for an email document without assuming every WP helper is loaded.
 *
 * @param string $text Raw text.
 * @return string
 */
function mankai_conv_mail_esc_attr( $text ) {
	return function_exists( 'esc_attr' )
		? esc_attr( (string) $text )
		: htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Studio branding used by the conversation email fallback card.
 *
 * @return array{accent:string,logo:string,name:string,footer:string}
 */
function mankai_conv_mail_branding() {
	$brand = array(
		'accent' => '#262626',
		'logo'   => '',
		'name'   => '',
		'footer' => '',
	);

	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config = mankai_portal_email_events_get_config();
		$global = isset( $config['global'] ) && is_array( $config['global'] ) ? $config['global'] : array();
		$accent = function_exists( 'sanitize_text_field' )
			? sanitize_text_field( (string) ( $global['email_accent_color'] ?? '' ) )
			: trim( (string) ( $global['email_accent_color'] ?? '' ) );
		if ( '' !== $accent ) {
			$brand['accent'] = $accent;
		}
		$brand['logo']   = function_exists( 'esc_url' )
			? esc_url( (string) ( $global['email_logo_url'] ?? '' ) )
			: (string) ( $global['email_logo_url'] ?? '' );
		$brand['name']   = function_exists( 'sanitize_text_field' )
			? sanitize_text_field( (string) ( $global['email_business_name'] ?? '' ) )
			: trim( (string) ( $global['email_business_name'] ?? '' ) );
		$brand['footer'] = function_exists( 'sanitize_text_field' )
			? sanitize_text_field( (string) ( $global['email_footer_text'] ?? '' ) )
			: trim( (string) ( $global['email_footer_text'] ?? '' ) );
	}

	if ( '' === $brand['name'] && function_exists( 'get_bloginfo' ) ) {
		$brand['name'] = (string) get_bloginfo( 'name' );
	}
	if ( '' === $brand['logo'] && function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		$brand['logo'] = (string) mankai_portal_get_client_logo_url( 'light' );
	}

	return $brand;
}

/**
 * Full branded HTML for a conversation email.
 *
 * Uses the Email Customizer shell when it actually produces the studio card.
 * Otherwise builds the same shape here so a missing helper cannot send the
 * old bare fragment again.
 *
 * @param string              $fragment_html Already-escaped body fragment.
 * @param array<string,mixed> $args          subject, cta_label, cta_url, mute_url, event_key, closing_text (template HTML, values escaped).
 * @return string
 */
function mankai_conv_mail_branded_html( $fragment_html, array $args = array() ) {
	$fragment_html = (string) $fragment_html;
	$wrap_args     = array(
		'subject'               => (string) ( $args['subject'] ?? '' ),
		'cta_label'             => (string) ( $args['cta_label'] ?? '' ),
		'cta_url'               => (string) ( $args['cta_url'] ?? '' ),
		'closing_text'          => (string) ( $args['closing_text'] ?? '' ),
		'conversation_mute_url' => (string) ( $args['mute_url'] ?? '' ),
		// [ELB] Without the event key the wrapper cannot resolve a per-template
		// layout, so a conversation email would silently ignore a studio's
		// design for it while the editor preview showed that design applied.
		'event_key'             => (string) ( $args['event_key'] ?? '' ),
	);

	if ( function_exists( 'mankai_portal_email_wrap_fragment' ) ) {
		$wrapped = mankai_portal_email_wrap_fragment( $fragment_html, $wrap_args );
		if ( is_string( $wrapped ) && false !== strpos( $wrapped, 'ee-card' ) ) {
			return $wrapped;
		}
	}

	return mankai_conv_mail_fallback_shell( $fragment_html, $args );
}

/**
 * Self-contained table card used when the Email Customizer helper is absent.
 *
 * @param string              $fragment_html Already-escaped body fragment.
 * @param array<string,mixed> $args          subject, cta_label, cta_url, mute_url.
 * @return string
 */
function mankai_conv_mail_fallback_shell( $fragment_html, array $args = array() ) {
	$brand     = mankai_conv_mail_branding();
	$subject   = (string) ( $args['subject'] ?? '' );
	$cta_url   = (string) ( $args['cta_url'] ?? '' );
	$cta_label = (string) ( $args['cta_label'] ?? '' );
	$mute_url  = (string) ( $args['mute_url'] ?? '' );
	$accent    = $brand['accent'];
	$name      = $brand['name'];
	$year      = function_exists( 'gmdate' ) ? gmdate( 'Y' ) : date( 'Y' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- fallback when gmdate is unavailable.

	$out  = '<!doctype html><html lang="en"><head><meta charset="UTF-8" />';
	$out .= '<meta name="viewport" content="width=device-width,initial-scale=1" />';
	$out .= '<title>' . mankai_conv_mail_esc_html( $subject ) . '</title></head>';
	$out .= '<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Oxygen,Ubuntu,sans-serif;">';
	$out .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f4f5;"><tr>';
	$out .= '<td align="center" style="padding:32px 16px;">';
	$out .= '<table width="600" cellpadding="0" cellspacing="0" border="0" class="ee-card" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.07);">';
	$out .= '<tr><td height="6" style="background-color:' . mankai_conv_mail_esc_attr( $accent ) . ';font-size:0;line-height:0;">&nbsp;</td></tr>';
	$out .= '<tr><td align="center" style="padding:28px 40px 20px;">';
	if ( '' !== $brand['logo'] ) {
		$out .= '<img src="' . mankai_conv_mail_esc_url( $brand['logo'] ) . '" alt="' . mankai_conv_mail_esc_attr( $name ) . '" height="48" style="display:block;height:48px;width:auto;max-width:200px;background:transparent;" />';
	} elseif ( '' !== $name ) {
		$out .= '<span style="font-size:22px;font-weight:800;color:#0a0a0a;letter-spacing:-.5px;">' . mankai_conv_mail_esc_html( $name ) . '</span>';
	}
	$out .= '</td></tr>';
	$out .= '<tr><td style="padding:0 40px 32px;">';
	$out .= '<div style="font-size:14px;line-height:1.7;color:#404040;margin:0 0 20px;">' . (string) $fragment_html . '</div>';
	if ( '' !== $cta_label && '' !== $cta_url ) {
		$out .= '<table cellpadding="0" cellspacing="0" border="0" style="margin-bottom:20px;"><tr>';
		$out .= '<td align="left" style="border-radius:7px;background-color:' . mankai_conv_mail_esc_attr( $accent ) . ';">';
		$out .= '<a href="' . mankai_conv_mail_esc_url( $cta_url ) . '" style="display:inline-block;padding:12px 28px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:7px;background-color:' . mankai_conv_mail_esc_attr( $accent ) . ';">';
		$out .= mankai_conv_mail_esc_html( $cta_label ) . '</a></td></tr></table>';
	}
	if ( '' !== trim( (string) ( $args['closing_text'] ?? '' ) ) && function_exists( 'wp_kses_post' ) ) {
		$out .= '<div style="font-size:14px;line-height:1.7;color:#525252;margin:0;">' . wp_kses_post( (string) $args['closing_text'] ) . '</div>';
	}
	$out .= '</td></tr>';
	$out .= '<tr><td align="center" style="border-top:1px solid #e5e5e5;padding:18px 40px;text-align:center;">';
	if ( '' !== $brand['footer'] ) {
		$out .= '<div style="font-size:12px;color:#525252;margin:0 0 4px;text-align:center;">' . mankai_conv_mail_esc_html( $brand['footer'] ) . '</div>';
	}
	if ( '' !== $name ) {
		$out .= '<div style="font-size:11px;color:#737373;margin:8px 0 0;text-align:center;">&copy; ' . mankai_conv_mail_esc_html( $year ) . ' ' . mankai_conv_mail_esc_html( $name ) . '</div>';
	}
	if ( '' !== $mute_url ) {
		$label = function_exists( 'mankai_portal_email_conversation_opt_out_label' )
			? mankai_portal_email_conversation_opt_out_label()
			: __( 'Stop emails about this conversation. This pause lasts 30 days.', 'mankai-crm' );
		$out  .= '<div style="font-size:12px;color:#737373;margin:8px 0 0;text-align:center;"><a href="' . mankai_conv_mail_esc_url( $mute_url ) . '" style="color:#737373;">';
		$out  .= mankai_conv_mail_esc_html( $label ) . '</a></div>';
	}
	$out .= '</td></tr></table></td></tr></table></body></html>';

	return $out;
}

/**
 * Tokens for conversation fragment markup. Same resolver as wrap_fragment.
 *
 * @param string $palette Optional palette id.
 * @return array<string, mixed>
 */
function mankai_conv_mail_style_tokens( $palette = '' ) {
	if ( ! function_exists( 'mankai_portal_email_resolve_style' ) ) {
		$palettes_file = dirname( __DIR__ ) . '/email-customizer/palettes.php';
		if ( is_readable( $palettes_file ) ) {
			require_once $palettes_file;
		}
	}
	$global = array();
	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config = mankai_portal_email_events_get_config();
		$global = isset( $config['global'] ) && is_array( $config['global'] ) ? $config['global'] : array();
	}
	$palette = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $palette ) : (string) $palette;
	if ( '' !== $palette ) {
		$global['palette'] = $palette;
	}
	if ( function_exists( 'mankai_portal_email_resolve_style' ) ) {
		$resolved = mankai_portal_email_resolve_style( $global );
		return isset( $resolved['tokens'] ) && is_array( $resolved['tokens'] ) ? $resolved['tokens'] : array();
	}
	return array();
}

/**
 * Returns one mail style token value.
 *
 * @param array<string, mixed> $tokens Token map.
 * @param string               $key    Token key.
 * @return string
 */
function mankai_conv_mail_tk( array $tokens, $key ) {
	return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
}

/**
 * Body paragraph on tokens.
 *
 * @param string               $text   Escaped or plain text (escaped here).
 * @param array<string, mixed> $tokens Tokens.
 * @param string               $mb     Bottom margin px.
 * @return string
 */
function mankai_conv_mail_body_p( $text, array $tokens, $mb = '16' ) {
	$size = (int) mankai_conv_mail_tk( $tokens, 'size.body' );
	$lead = mankai_conv_mail_tk( $tokens, 'leading.body' );
	$ink  = mankai_conv_mail_tk( $tokens, 'ink.body' );
	$mb   = (string) $mb;
	return '<p style="font-size:' . $size . 'px;line-height:' . $lead . ';color:' . $ink . ';margin:0 0 ' . $mb . 'px;">'
		. ( function_exists( 'esc_html' ) ? esc_html( (string) $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ) )
		. '</p>';
}

/**
 * Sender line + timestamp.
 *
 * @param string               $sender    Sender name.
 * @param string               $timestamp Local timestamp.
 * @param array<string, mixed> $tokens    Tokens.
 * @return string
 */
function mankai_conv_mail_sender_line( $sender, $timestamp, array $tokens ) {
	$out    = '';
	$sender = trim( (string) $sender );
	if ( '' !== $sender ) {
		$out .= '<div style="font-size:' . (int) mankai_conv_mail_tk( $tokens, 'size.body' ) . 'px;font-weight:'
			. (int) mankai_conv_mail_tk( $tokens, 'weight.head' ) . ';color:' . mankai_conv_mail_tk( $tokens, 'ink.strong' )
			. ';margin:0 0 4px;">'
			. ( function_exists( 'esc_html' ) ? esc_html( $sender ) : htmlspecialchars( $sender, ENT_QUOTES, 'UTF-8' ) )
			. '</div>';
	}
	$timestamp = trim( (string) $timestamp );
	if ( '' !== $timestamp ) {
		$out .= '<div style="font-size:' . (int) mankai_conv_mail_tk( $tokens, 'size.small' ) . 'px;color:'
			. mankai_conv_mail_tk( $tokens, 'ink.muted' ) . ';margin:0 0 10px;">'
			. ( function_exists( 'esc_html' ) ? esc_html( $timestamp ) : htmlspecialchars( $timestamp, ENT_QUOTES, 'UTF-8' ) )
			. '</div>';
	}
	return $out;
}

/**
 * Quoted message: a solid surface.inset panel with even corners (no accent bar down its side), and the
 * rows.style border: a hairline box for bordered rows, a hairline under it for line rows.
 *
 * @param string               $preview Plain preview.
 * @param array<string, mixed> $tokens  Tokens.
 * @return string
 */
function mankai_conv_mail_quote_block( $preview, array $tokens ) {
	$preview = (string) $preview;
	if ( '' === $preview ) {
		return '';
	}
	$inset  = mankai_conv_mail_tk( $tokens, 'surface.inset' );
	$ink    = mankai_conv_mail_tk( $tokens, 'ink.body' );
	$hair   = mankai_conv_mail_tk( $tokens, 'surface.hairline' );
	$radius = (int) mankai_conv_mail_tk( $tokens, 'radius.inset' );
	$gap    = (int) mankai_conv_mail_tk( $tokens, 'space.block_gap' );
	$rows   = mankai_conv_mail_tk( $tokens, 'rows.style' );
	$extra  = '';
	if ( 'bordered' === $rows ) {
		$extra = 'border:1px solid ' . $hair . ';';
	} elseif ( 'line' === $rows ) {
		$extra = 'border-bottom:1px solid ' . $hair . ';';
	}
	$text = function_exists( 'esc_html' ) ? esc_html( $preview ) : htmlspecialchars( $preview, ENT_QUOTES, 'UTF-8' );
	return '<table width="100%" cellpadding="0" cellspacing="0" border="0" class="ee-msg-quote" style="margin:0 0 ' . $gap . 'px;border-collapse:collapse;"><tr><td style="background:'
		. $inset . ';padding:14px 16px;color:' . $ink
		. ';border-radius:' . $radius . 'px;' . $extra . '">'
		. $text . '</td></tr></table>';
}

/**
 * Attachments as filename + size on hairline-separated lines. No chips.
 *
 * @param array<int, string>   $lines  Display lines.
 * @param array<string, mixed> $tokens Tokens.
 * @return string
 */
function mankai_conv_mail_attachment_lines( array $lines, array $tokens ) {
	$clean = array();
	foreach ( $lines as $line ) {
		$line = trim( (string) $line );
		if ( '' !== $line ) {
			$clean[] = $line;
		}
	}
	if ( ! $clean ) {
		return '';
	}
	$hair = mankai_conv_mail_tk( $tokens, 'surface.hairline' );
	$ink  = mankai_conv_mail_tk( $tokens, 'ink.body' );
	$sm   = (int) mankai_conv_mail_tk( $tokens, 'size.small' );
	$gap  = (int) mankai_conv_mail_tk( $tokens, 'space.block_gap' );
	$out  = '<table width="100%" cellpadding="0" cellspacing="0" border="0" class="ee-msg-atts" style="margin:0 0 ' . $gap . 'px;border-collapse:collapse;">';
	$last = count( $clean ) - 1;
	foreach ( $clean as $i => $line ) {
		$border = ( $i === $last ) ? '0' : '1px solid ' . $hair;
		$esc    = function_exists( 'esc_html' ) ? esc_html( $line ) : htmlspecialchars( $line, ENT_QUOTES, 'UTF-8' );
		$out   .= '<tr><td style="border-bottom:' . $border . ';padding:8px 0;font-size:' . $sm . 'px;color:' . $ink . ';">' . $esc . '</td></tr>';
	}
	$out .= '</table>';
	return $out;
}

/**
 * Token-styled CTA used only when the wrapper does not own the button.
 *
 * @param string               $url    Href.
 * @param string               $label  Label.
 * @param array<string, mixed> $tokens Tokens.
 * @return string
 */
function mankai_conv_mail_fragment_cta( $url, $label, array $tokens ) {
	$url   = (string) $url;
	$label = (string) $label;
	if ( '' === $url || '' === $label ) {
		return '';
	}
	$href   = function_exists( 'esc_url' ) ? esc_url( $url ) : htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
	$text   = function_exists( 'esc_html' ) ? esc_html( $label ) : htmlspecialchars( $label, ENT_QUOTES, 'UTF-8' );
	$fill   = mankai_conv_mail_tk( $tokens, 'button.fill' );
	$accent = mankai_conv_mail_tk( $tokens, 'accent' );
	$size   = (int) mankai_conv_mail_tk( $tokens, 'size.body' );
	$weight = (int) ( mankai_conv_mail_tk( $tokens, 'weight.emphasis' ) ?: mankai_conv_mail_tk( $tokens, 'weight.head' ) );
	$radius = (int) mankai_conv_mail_tk( $tokens, 'radius.button' );
	$pad    = mankai_conv_mail_tk( $tokens, 'space.cta_pad' );
	$gap    = (int) mankai_conv_mail_tk( $tokens, 'space.block_gap' );
	if ( 'link' === $fill ) {
		return '<p style="margin:0 0 ' . $gap . 'px;"><a href="' . $href . '" style="font-size:' . $size . 'px;font-weight:'
			. $weight . ';color:' . $accent . ';text-decoration:none;">' . $text . '</a></p>';
	}
	if ( 'outline' === $fill ) {
		return '<p style="margin:0 0 ' . $gap . 'px;"><a href="' . $href . '" style="display:inline-block;padding:'
			. $pad . ';font-size:' . $size . 'px;font-weight:' . $weight . ';color:' . $accent
			. ';text-decoration:none;border-radius:' . $radius . 'px;border:1px solid ' . $accent
			. ';background-color:transparent;">' . $text . '</a></p>';
	}
	$ink = mankai_conv_mail_tk( $tokens, 'accent.ink' );
	return '<p style="margin:0 0 ' . $gap . 'px;"><a href="' . $href . '" style="display:inline-block;padding:'
		. $pad . ';font-size:' . $size . 'px;font-weight:' . $weight . ';color:' . $ink
		. ';text-decoration:none;border-radius:' . $radius . 'px;background-color:' . $accent . ';">' . $text . '</a></p>';
}

/**
 * Filename + size lines from message rows, or already-formatted strings.
 *
 * @param array<int, mixed> $raw Attachments arg.
 * @return string[]
 */
function mankai_conv_mail_format_attachment_lines( $raw ) {
	if ( ! is_array( $raw ) || ! $raw ) {
		return array();
	}
	$first = reset( $raw );
	if ( is_array( $first ) && function_exists( 'mankai_conv_attachment_records_from_row' ) ) {
		$lines = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( mankai_conv_attachment_records_from_row( $row ) as $item ) {
				if ( ! empty( $item['unavailable'] ) ) {
					continue;
				}
				$name = trim( (string) ( $item['filename'] ?? '' ) );
				$size = trim( (string) ( $item['size_label'] ?? '' ) );
				if ( '' === $name ) {
					continue;
				}
				$lines[] = ( '' !== $size ) ? ( $name . ' · ' . $size ) : $name;
			}
		}
		return $lines;
	}
	$lines = array();
	foreach ( $raw as $line ) {
		$line = trim( (string) $line );
		if ( '' !== $line ) {
			$lines[] = $line;
		}
	}
	return $lines;
}

/**
 * Render the notification body.
 *
 * Deliberately plain and self-contained: this email carries exactly two links and
 * no client-authored markup. When the branded wrapper will own the button,
 * callers pass include_cta=false so the card is not double-buttoned.
 *
 * @param array<string,mixed> $args sender, count, preview, cta_url, mute_url, timestamp, escalation, attachments, include_cta, palette.
 * @return string
 */
function mankai_conv_notify_render_html( array $args ) {
	$tokens      = mankai_conv_mail_style_tokens( (string) ( $args['palette'] ?? '' ) );
	$count       = absint( $args['count'] );
	$others      = $count > 1 ? $count - 1 : 0;
	$preview     = (string) $args['preview'];
	$include_cta = ! array_key_exists( 'include_cta', $args ) || ! empty( $args['include_cta'] );

	if ( ! empty( $args['escalation'] ) ) {
		$intro = __( 'You have unread messages in this conversation.', 'mankai-crm' );
	} else {
		$intro = sprintf(
			/* translators: %s: sender name */
			__( 'You have a new message from %s.', 'mankai-crm' ),
			(string) $args['sender']
		);
	}

	$out  = mankai_conv_mail_body_p( $intro, $tokens, '12' );
	$out .= mankai_conv_mail_sender_line( (string) ( $args['sender'] ?? '' ), (string) ( $args['timestamp'] ?? '' ), $tokens );
	$out .= mankai_conv_mail_quote_block( $preview, $tokens );
	if ( $others > 0 ) {
		$out .= mankai_conv_mail_body_p(
			sprintf(
				/* translators: %d: number of additional messages */
				_n( 'and %d earlier message.', 'and %d earlier messages.', $others, 'mankai-crm' ),
				$others
			),
			$tokens,
			'16'
		);
	}
	$out .= mankai_conv_mail_attachment_lines( mankai_conv_mail_format_attachment_lines( $args['attachments'] ?? array() ), $tokens );

	if ( $include_cta ) {
		$out .= mankai_conv_mail_fragment_cta( (string) ( $args['cta_url'] ?? '' ), __( 'Open conversation', 'mankai-crm' ), $tokens );
	}

	return $out;
}

/**
 * Format a UTC timestamp in the recipient's timezone.
 *
 * @param string $utc      UTC datetime.
 * @param string $timezone Recipient timezone, '' for site default.
 * @return string
 */
function mankai_conv_notify_local_time( $utc, $timezone = '' ) {
	$ts = strtotime( (string) $utc . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	$format = get_option( 'date_format', 'M j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' );

	if ( '' !== $timezone ) {
		try {
			$dt = new DateTime( '@' . $ts );
			$dt->setTimezone( new DateTimeZone( $timezone ) );
			return $dt->format( $format );
		} catch ( \Exception $e ) {
			unset( $e );
		}
	}
	return function_exists( 'wp_date' ) ? (string) wp_date( $format, $ts ) : gmdate( $format, $ts );
}

/**
 * Tokenized mute link for a recipient.
 *
 * The link sits in a query string (and List-Unsubscribe), so it carries a mute-only token.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @return string
 */
function mankai_conv_mute_url( $conversation_id, $participant_id ) {
	$token = mankai_conv_token_issue( $conversation_id, $participant_id, 'mute' );
	if ( is_wp_error( $token ) ) {
		return home_url( '/' );
	}
	return add_query_arg(
		array(
			'cp_conv_mute' => absint( $conversation_id ), // The query key is in mute and unsubscribe links already emailed: it keeps its name.
			's'            => $token['selector'],
			'v'            => $token['verifier'],
		),
		home_url( '/' )
	);
}

/*
-------------------------------------------------------------------------
 * Card / nudge queue — §4
 * ----------------------------------------------------------------------
 */

/**
 * Queue a card or nudge notification.
 *
 * Nudges bypass the ordinary message cooldown — that is the point of a nudge — but
 * still honour rules 1–4 (presence now delays, it does not skip) and carry their
 * own 1-per-card-per-6-hours limit.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $participant_id  Recipient.
 * @param int    $card_id         Action card ID.
 * @param string $kind            'card' or 'nudge'.
 * @return array{queued:bool,reason:string,job_id:int}
 */
function mankai_conv_card_notify_queue( $conversation_id, $participant_id, $card_id, $kind = 'card' ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$card_id         = absint( $card_id );
	$kind            = ( 'nudge' === $kind ) ? 'nudge' : 'card';

	$result = array(
		'queued' => false,
		'reason' => '',
		'job_id' => 0,
	);
	if ( ! $conversation_id || ! $participant_id || ! $card_id || ! function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		$result['reason'] = 'unavailable';
		return $result;
	}

	// Rules 1–4 still apply, cooldown does not.
	$decision = mankai_conv_notify_evaluate( $conversation_id, $participant_id, 0, $kind );
	if ( 'skip' === $decision['action'] ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'card_id'        => $card_id,
				'reason'         => $decision['reason'],
			)
		);
		$result['reason'] = $decision['reason'];
		return $result;
	}

	$participant = mankai_conv_get_participant( $participant_id );
	if ( null === $participant ) {
		$result['reason'] = 'no_participant';
		return $result;
	}
	// Nudges count toward the same per-recipient 24h cap.
	if ( mankai_conv_notify_capped( $participant ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'card_id'        => $card_id,
				'reason'         => 'cap_24h',
			)
		);
		$result['reason'] = 'cap_24h';
		return $result;
	}

	if ( 'nudge' === $kind ) {
		$guard = 'mankai_conv_nudge_' . $card_id . '_' . $participant_id;
		if ( get_transient( $guard ) ) {
			mankai_conv_log_event(
				$conversation_id,
				'notify_suppressed',
				array(
					'participant_id' => $participant_id,
					'card_id'        => $card_id,
					'reason'         => 'nudge_interval',
				)
			);
			$result['reason'] = 'nudge_interval';
			return $result;
		}
		set_transient( $guard, 1, MANKAI_CONV_NUDGE_INTERVAL );
	}

	$key      = mankai_conv_card_notify_key( $card_id, $participant_id );
	$existing = mankai_conv_notify_pending_job( 'conv_card_notify', $key );
	$payload  = array(
		'conversation_id' => $conversation_id,
		'participant_id'  => $participant_id,
		'card_id'         => $card_id,
		'kind'            => $kind,
	);

	if ( $existing ) {
		mankai_conv_notify_update_payload( $existing, $payload );
		$result['queued'] = true;
		$result['job_id'] = $existing;
		$result['reason'] = 'folded';
		return $result;
	}

	$job_id = (int) mankai_portal_jobs_enqueue(
		'conv_card_notify',
		$payload,
		array(
			'delay_seconds'   => (int) $decision['delay'],
			'idempotency_key' => $key,
			'max_attempts'    => 3,
			'entity_id'       => $conversation_id,
		)
	);

	$result['queued'] = (bool) $job_id;
	$result['job_id'] = $job_id;
	$result['reason'] = $decision['reason'];
	return $result;
}

/**
 * Drain the card/nudge queue.
 *
 * @param int $limit Batch size.
 * @return int Jobs processed.
 */
function mankai_conv_card_notify_worker( $limit = 25 ) {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$batch = mankai_portal_jobs_claim( 'conv_card_notify', absint( $limit ) );
	$done  = 0;

	foreach ( $batch as $job ) {
		$payload         = is_array( $job['payload'] ) ? $job['payload'] : array();
		$conversation_id = absint( $payload['conversation_id'] ?? 0 );
		$participant_id  = absint( $payload['participant_id'] ?? 0 );

		if ( ! $conversation_id || ! $participant_id ) {
			mankai_portal_jobs_fail( $job['id'], 'missing context', 0, false, $job['claim_token'] ?? '' );
			++$done;
			continue;
		}

		$recheck = mankai_conv_notify_recheck( $conversation_id, $participant_id, 0 );
		if ( 'reschedule' === $recheck['action'] ) {
			mankai_portal_jobs_fail( $job['id'], 'recipient present; deferred', 5 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
			++$done;
			continue;
		}
		if ( 'drop' === $recheck['action'] ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			++$done;
			continue;
		}

		/**
		 * Fires when a card notification is ready to be composed and sent.
		 *
		 * @param int                 $conversation_id Conversation ID.
		 * @param int                 $participant_id  Recipient.
		 * @param array<string,mixed> $payload         Job payload.
		 */
		do_action( 'mankai_conversation_card_notification_due', $conversation_id, $participant_id, $payload );

		// Done only when the email went out or there was nothing to send (the
		// card closed, the email is switched off). A failed send is retried,
		// up to the job's max_attempts (3); it used to be marked done anyway.
		$sent = mankai_conv_card_notify_send( $conversation_id, $participant_id, $payload );
		if ( null === $sent || $sent ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
		} else {
			mankai_portal_jobs_fail( $job['id'], 'card email send failed', 1 === (int) $job['attempts'] ? 5 * MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
		}
		++$done;
	}

	return $done;
}

/**
 * Compose and send a card or nudge email.
 *
 * Same rules as a missed-message notice: one tokenized conversation CTA, a mute
 * link, List-Unsubscribe, no client HTML, preview gated by email_previews.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $participant_id  Recipient.
 * @param array<string,mixed> $payload         Job payload (card_id, kind).
 * @return bool|null True when sent, false when the send failed, null when
 *                   there was nothing to send (the card is closed or gone, or
 *                   the action-card email is switched off).
 */
function mankai_conv_card_notify_send( $conversation_id, $participant_id, $payload = array() ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$card_id         = absint( $payload['card_id'] ?? 0 );
	$kind            = ( 'nudge' === ( $payload['kind'] ?? '' ) ) ? 'nudge' : 'card';

	$participant  = function_exists( 'mankai_conv_get_participant' ) ? mankai_conv_get_participant( $participant_id ) : null;
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	$card         = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( $card_id ) : null;
	$open         = is_array( $card ) && in_array( (string) ( $card['state'] ?? '' ), function_exists( 'mankai_conv_card_open_states' ) ? mankai_conv_card_open_states() : array( 'pending' ), true );
	if ( ! is_array( $participant ) || ! is_array( $conversation ) || ! $open || ! mankai_conv_mail_template_on( 'conversation_action_card' ) ) {
		return null;
	}
	$to = mankai_conv_notify_recipient_email( $participant );
	if ( '' === $to ) {
		mankai_conv_notify_mark_delivery_state( $participant_id, 'undeliverable' );
		return false;
	}

	$title = sanitize_text_field( (string) ( $card['title'] ?? '' ) );
	if ( 'nudge' === $kind ) {
		$subject = sprintf( /* translators: %s: card title */ __( 'Reminder: %s', 'mankai-crm' ), $title );
	} else {
		$subject = sprintf( /* translators: %s: card title */ __( 'Action needed: %s', 'mankai-crm' ), $title );
	}
	$preview = mankai_conv_notify_preview_text( (string) ( $card['body'] ?? $title ) );

	$token = function_exists( 'mankai_conv_token_rotate' ) ? mankai_conv_token_rotate( $conversation_id, $participant_id ) : new WP_Error( 'no_token' );
	if ( is_wp_error( $token ) || ! is_array( $token ) || empty( $token['url'] ) ) {
		return false;
	}
	$mute_url = function_exists( 'mankai_conv_mute_url' ) ? mankai_conv_mute_url( $conversation_id, $participant_id ) : '';

	$html = mankai_conv_card_notify_render_html(
		array(
			'title'       => $title,
			'kind'        => $kind,
			'preview'     => $preview,
			'cta_url'     => (string) $token['url'],
			'mute_url'    => $mute_url,
			'due_label'   => '',
			'include_cta' => false,
		)
	);

	// A nudge keeps its own "Reminder:" subject; the card email takes the template's.
	$sent = mankai_conv_send_client_mail(
		$to,
		$subject,
		$html,
		array(
			'event_key'       => 'conversation_action_card',
			'keep_subject'    => 'nudge' === $kind,
			'conversation_id' => $conversation_id,
			'cta_url'         => (string) $token['url'],
			'cta_label'       => __( 'Open conversation', 'mankai-crm' ),
			'mute_url'        => $mute_url,
			'event_context'   => array(
				'contact_name'     => mankai_conv_mail_contact_name( $participant ),
				'contact_email'    => $to,
				'card_title'       => $title,
				'conversation_url' => (string) $token['url'],
				'message'          => $preview,
			),
		)
	);

	if ( $sent ) {
		mankai_conv_notify_record_send( $participant, absint( $conversation['last_seq'] ?? 0 ) );
	}
	mankai_conv_log_event(
		$conversation_id,
		$sent ? 'notify_sent' : 'notify_failed',
		array(
			'participant_id' => $participant_id,
			'card_id'        => $card_id,
			'kind'           => $kind,
		)
	);
	return (bool) $sent;
}

/**
 * Card/nudge email body: exactly two links, no client markup.
 *
 * @param array<string,mixed> $args title, kind, preview, cta_url, mute_url, due_label.
 * @return string
 */
function mankai_conv_card_notify_render_html( array $args ) {
	$title   = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
	$preview = (string) ( $args['preview'] ?? '' );
	$nudge   = ( 'nudge' === ( $args['kind'] ?? '' ) );

	if ( $nudge ) {
		$intro = sprintf( /* translators: %s: card title */ __( 'Reminder: %s still needs a response.', 'mankai-crm' ), $title );
	} else {
		$intro = sprintf( /* translators: %s: card title */ __( 'You have an action waiting: %s.', 'mankai-crm' ), $title );
	}

	$include_cta = ! array_key_exists( 'include_cta', $args ) || ! empty( $args['include_cta'] );
	$tokens      = function_exists( 'mankai_conv_mail_style_tokens' )
		? mankai_conv_mail_style_tokens( (string) ( $args['palette'] ?? '' ) )
		: array();

	$out = mankai_conv_mail_body_p( $intro, $tokens, '16' );
	if ( '' !== $preview ) {
		$out .= mankai_conv_mail_quote_block( $preview, $tokens );
	}
	if ( $include_cta ) {
		$out .= mankai_conv_mail_fragment_cta( (string) ( $args['cta_url'] ?? '' ), __( 'Open conversation', 'mankai-crm' ), $tokens );
	}
	return $out;
}

/**
 * Drain maintenance work: archive abandoned guest chats, expire cards, reconcile open
 * cards, queue and send escalation digests.
 *
 * @param int $limit Batch size.
 * @return int Jobs processed.
 */
function mankai_conv_maint_worker( $limit = 50 ) {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	// Guest chats nobody ended explicitly are archived after a day of silence.
	global $wpdb;
	if ( function_exists( 'mankai_conv_auto_archive_abandoned' ) ) {
		mankai_conv_auto_archive_abandoned( absint( $limit ) );
	}

	if ( function_exists( 'mankai_conv_card_expire' ) ) {
		mankai_conv_card_expire( 0, absint( $limit ) );
	}
	if ( function_exists( 'mankai_conv_card_reconcile' ) ) {
		mankai_conv_card_reconcile( absint( $limit ) );
	}

	mankai_conv_escalation_sweep( absint( $limit ) );

	$batch = mankai_portal_jobs_claim( 'conv_maint', absint( $limit ) );
	foreach ( $batch as $job ) {
		$payload = is_array( $job['payload'] ?? null ) ? $job['payload'] : array();
		if ( 'escalation' === (string) ( $payload['kind'] ?? '' ) ) {
			$result = mankai_conv_escalation_handle( $payload, (int) ( $job['attempts'] ?? 0 ) >= (int) ( $job['max_attempts'] ?? 1 ) );
			if ( ! empty( $result['retry'] ) && function_exists( 'mankai_portal_jobs_fail' ) ) {
				mankai_portal_jobs_fail( $job['id'], (string) ( $result['reason'] ?? 'deferred' ), 5 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
			} elseif ( function_exists( 'mankai_portal_jobs_complete' ) ) {
				mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			}
			continue;
		}
		/**
		 * Fires for each queued maintenance job that is not an escalation.
		 *
		 * @param array<string,mixed> $job Claimed job row.
		 */
		do_action( 'mankai_conversation_maintenance_due', $job );
		if ( function_exists( 'mankai_portal_jobs_complete' ) ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
		}
	}

	return count( $batch );
}

/**
 * Subject for the first missed-message notification.
 *
 * @param string $sender Sender label.
 * @param int    $count  Folded message count.
 * @return string
 */
function mankai_conv_notify_first_subject( $sender, $count ) {
	$count  = max( 1, absint( $count ) );
	$sender = (string) $sender;
	if ( 1 === $count ) {
		/* translators: %s: sender name */
		return sprintf( __( 'New message from %s', 'mankai-crm' ), $sender );
	}
	/* translators: 1: message count, 2: sender name */
	return sprintf( __( '%1$d new messages from %2$s', 'mankai-crm' ), $count, $sender );
}
