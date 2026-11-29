<?php
/**
 * Conversation satisfaction rating (CSAT).
 *
 * A closed conversation asks the client, once, how it went. The rating lives on
 * the conversation row rather than in an events-only trail because staff read it
 * back per-thread and it must survive event pruning.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- queries
// interpolate only table names built from $wpdb->prefix; values use prepare().

/**
 * Highest score on the rating scale. Scores run 1..N.
 *
 * @return int
 */
function mankai_conv_csat_scale_max() {
	return 5;
}

/**
 * Whether a score is on the scale.
 *
 * @param mixed $score Candidate score.
 * @return bool
 */
function mankai_conv_csat_score_valid( $score ) {
	$score = (int) $score;
	return $score >= 1 && $score <= mankai_conv_csat_scale_max();
}

/**
 * Rating state for a conversation row.
 *
 * 'needed' is the only state that makes the widget prompt: the thread is closed,
 * the client actually took part, and nobody has rated it yet. A client message
 * reopens a closed thread (mankai_conv_post_message), which drops the prompt back to
 * 'none' on its own — no separate teardown.
 *
 * @param array<string,mixed>|null $conv Conversation row from mankai_conv_get().
 * @return string none|needed|done
 */
function mankai_conv_csat_state( $conv ) {
	if ( ! is_array( $conv ) || empty( $conv['id'] ) ) {
		return 'none';
	}

	if ( ! empty( $conv['csat_at'] ) ) {
		return 'done';
	}

	// Closed (lead or client) and archived (guest) threads have both ended, and
	// either can be rated.
	if ( ! in_array( (string) ( $conv['status'] ?? '' ), array( 'closed', 'archived' ), true ) ) {
		return 'none';
	}

	// Never ask someone to rate a thread they never wrote in.
	if ( empty( $conv['last_client_at'] ) ) {
		return 'none';
	}

	return 'needed';
}

/**
 * Store a rating. First write wins — a rating is never overwritten.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $score           1..mankai_conv_csat_scale_max().
 * @param string $comment         Optional free-text, trimmed to 500 chars.
 * @return bool True when this call recorded the rating.
 */
function mankai_conv_csat_save( $conversation_id, $score, $comment = '' ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return false;
	}

	if ( ! mankai_conv_csat_score_valid( $score ) ) {
		return false;
	}
	$score = (int) $score;

	$comment = sanitize_textarea_field( (string) $comment );
	if ( function_exists( 'mb_substr' ) ) {
		$comment = mb_substr( $comment, 0, 500 );
	} else {
		$comment = substr( $comment, 0, 500 );
	}

	$conv = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conv ) || 'needed' !== mankai_conv_csat_state( $conv ) ) {
		return false;
	}

	$table = mankai_conv_table();

	/*
	 * `csat_at IS NULL` in the WHERE makes the first write win even when two
	 * requests race (double-tap on the rating buttons, or a retry after a
	 * timeout) — the second UPDATE matches no rows and reports false.
	 */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET csat_score = %d, csat_comment = %s, csat_at = %s, updated_at = %s WHERE id = %d AND csat_at IS NULL",
			$score,
			$comment,
			gmdate( 'Y-m-d H:i:s' ),
			gmdate( 'Y-m-d H:i:s' ),
			$conversation_id
		)
	);

	if ( ! $updated ) {
		return false;
	}

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'csat_submitted',
			array(
				'score'       => $score,
				'has_comment' => '' !== $comment,
			),
			array( 'actor_type' => 'client' )
		);
	}

	/**
	 * Fires once a conversation has been rated.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param int    $score           1..mankai_conv_csat_scale_max().
	 * @param string $comment         Free-text comment, possibly ''.
	 */
	do_action( 'mankai_conversation_csat_submitted', $conversation_id, $score, $comment );

	return true;
}

/**
 * Read a stored rating.
 *
 * @param int $conversation_id Conversation ID.
 * @return array{score:int,comment:string,at:string}|null Null when unrated.
 */
function mankai_conv_csat_get( $conversation_id ) {
	$conv = mankai_conv_get( absint( $conversation_id ) );
	if ( ! is_array( $conv ) || empty( $conv['csat_at'] ) ) {
		return null;
	}

	return array(
		'score'   => (int) ( $conv['csat_score'] ?? 0 ),
		'comment' => (string) ( $conv['csat_comment'] ?? '' ),
		'at'      => (string) $conv['csat_at'],
	);
}

// ─── Emailed rating request ─────────────────────────────────

/**
 * Shortest gap between closing a thread and asking about it.
 *
 * Staff routinely close and immediately reopen a thread; sending instantly would
 * mail a rating request for a conversation that is live again seconds later. The
 * worker re-checks eligibility when this elapses, so a reopen cancels the ask.
 */
if ( ! defined( 'MANKAI_CONV_CSAT_DELAY' ) ) {
	define( 'MANKAI_CONV_CSAT_DELAY', 30 * MINUTE_IN_SECONDS );
}

/**
 * Idempotency key: one pending rating request per conversation. The queue
 * only dedupes pending jobs; once per session is mankai_conv_csat_review_rule().
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_csat_notify_key( $conversation_id ) {
	return 'csat:' . absint( $conversation_id );
}

/**
 * Queue a rating request when staff close a conversation.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $status          New status.
 * @param string $previous        Prior status.
 * @return void
 */
function mankai_conv_csat_on_status_changed( $conversation_id, $status, $previous = '' ) {
	unset( $previous );
	if ( 'closed' !== (string) $status ) {
		return;
	}
	mankai_conv_csat_notify_queue( absint( $conversation_id ) );
}

/**
 * Enqueue one rating-request email per client participant.
 *
 * @param int $conversation_id Conversation ID.
 * @return int Jobs queued.
 */
function mankai_conv_csat_notify_queue( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_portal_jobs_enqueue' ) || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return 0;
	}

	// mankai_conv_csat_state() is the whole eligibility test: closed, the client
	// actually wrote something, and nobody has rated it yet. Nothing is queued
	// while the studio has the rating email switched off.
	if ( 'needed' !== mankai_conv_csat_state( mankai_conv_get( $conversation_id ) ) ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_mail_template_on' ) && ! mankai_conv_mail_template_on( 'conversation_csat_request' ) ) {
		return 0;
	}

	$queued = 0;
	foreach ( mankai_conv_get_participants( $conversation_id, 'client' ) as $participant ) {
		if ( ! is_array( $participant ) ) {
			continue;
		}
		$participant_id = absint( $participant['id'] ?? 0 );
		if ( ! $participant_id ) {
			continue;
		}

		// Honour pref / mute / undeliverable exactly as message notices do.
		$decision = function_exists( 'mankai_conv_notify_evaluate' )
			? mankai_conv_notify_evaluate( $conversation_id, $participant_id, 0, 'csat' )
			: array(
				'action' => 'queue',
				'delay'  => 0,
				'reason' => '',
			);

		$rule = mankai_conv_csat_review_rule( $participant );
		if ( '' !== $rule['block'] ) {
			$decision = array(
				'action' => 'skip',
				'reason' => 'session_' . $rule['block'],
			);
		}

		if ( 'skip' === ( $decision['action'] ?? '' ) ) {
			if ( function_exists( 'mankai_conv_log_event' ) ) {
				mankai_conv_log_event(
					$conversation_id,
					'notify_suppressed',
					array(
						'participant_id' => $participant_id,
						'reason'         => (string) $decision['reason'],
						'kind'           => 'csat',
					)
				);
			}
			continue;
		}

		$key = mankai_conv_csat_notify_key( $conversation_id );
		if ( function_exists( 'mankai_conv_notify_pending_job' ) && mankai_conv_notify_pending_job( 'conv_csat_notify', $key ) ) {
			continue;
		}

		$delay = max( MANKAI_CONV_CSAT_DELAY, (int) ( $decision['delay'] ?? 0 ) );

		$job_id = (int) mankai_portal_jobs_enqueue(
			'conv_csat_notify',
			array(
				'conversation_id' => $conversation_id,
				'participant_id'  => $participant_id,
			),
			array(
				'delay_seconds'   => $delay,
				'idempotency_key' => $key,
				'max_attempts'    => 3,
				'entity_id'       => $conversation_id,
			)
		);

		if ( $job_id ) {
			++$queued;
		}
	}

	return $queued;
}

/**
 * Drain the rating-request queue.
 *
 * @param int $limit Batch size.
 * @return int Jobs processed.
 */
function mankai_conv_csat_notify_worker( $limit = 25 ) {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$batch = mankai_portal_jobs_claim( 'conv_csat_notify', absint( $limit ) );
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

		if ( function_exists( 'mankai_conv_notify_recheck' ) ) {
			$recheck = mankai_conv_notify_recheck( $conversation_id, $participant_id, 0 );
			// Rule 4: someone looking at the thread right now is not emailed —
			// deferred, not dropped, so the ask still happens once they leave.
			if ( 'reschedule' === ( $recheck['action'] ?? '' ) ) {
				mankai_portal_jobs_fail( $job['id'], 'recipient present; deferred', 5 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
				++$done;
				continue;
			}
			if ( 'drop' === ( $recheck['action'] ?? '' ) ) {
				mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
				++$done;
				continue;
			}
		}

		// Done when sent or when there is nothing to send; a failed send is
		// retried up to the job's max_attempts instead of being marked done.
		$sent = mankai_conv_csat_notify_send( $conversation_id, $participant_id );
		if ( null === $sent || $sent ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
		} else {
			mankai_portal_jobs_fail( $job['id'], 'rating email send failed', 15 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
		}
		++$done;
	}

	return $done;
}

/**
 * The tokenized rating link for one participant.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient participant.
 * @return string Empty on failure.
 */
function mankai_conv_csat_link( $conversation_id, $participant_id ) {
	if ( ! function_exists( 'mankai_conv_token_issue' ) ) {
		return '';
	}
	$token = mankai_conv_token_issue( absint( $conversation_id ), absint( $participant_id ), 'csat' );
	if ( is_wp_error( $token ) || ! is_array( $token ) || empty( $token['url'] ) ) {
		return '';
	}
	return (string) $token['url'];
}

/**
 * Email body for a rating request.
 *
 * @param array<string,mixed> $args cta_url, mute_url.
 * @return string
 */
function mankai_conv_csat_render_html( array $args ) {
	$tokens = function_exists( 'mankai_conv_mail_style_tokens' )
		? mankai_conv_mail_style_tokens( (string) ( $args['palette'] ?? '' ) )
		: array();

	$out  = function_exists( 'mankai_conv_mail_body_p' )
		? mankai_conv_mail_body_p( __( 'Thanks for talking with us. How did we do?', 'mankai-crm' ), $tokens, '12' )
		: '<p>' . esc_html__( 'Thanks for talking with us. How did we do?', 'mankai-crm' ) . '</p>';
	$out .= function_exists( 'mankai_conv_mail_body_p' )
		? mankai_conv_mail_body_p( __( 'It takes one click, and it helps us get better.', 'mankai-crm' ), $tokens, '16' )
		: '<p>' . esc_html__( 'It takes one click, and it helps us get better.', 'mankai-crm' ) . '</p>';

	$include_cta = ! array_key_exists( 'include_cta', $args ) || ! empty( $args['include_cta'] );
	if ( $include_cta && function_exists( 'mankai_conv_mail_fragment_cta' ) ) {
		$out .= mankai_conv_mail_fragment_cta( (string) ( $args['cta_url'] ?? '' ), __( 'Rate this conversation', 'mankai-crm' ), $tokens );
	} elseif ( $include_cta ) {
		$out .= '<p><a href="' . esc_url( (string) ( $args['cta_url'] ?? '' ) ) . '">' . esc_html__( 'Rate this conversation', 'mankai-crm' ) . '</a></p>';
	}

	return $out;
}

/**
 * The rating request, built from its Email customizer template.
 *
 * Unlike the other conversation emails it carries nothing from the thread, so
 * the whole template applies, exactly as the editor previews it: greeting,
 * text, button label, sign-off, subject and sender. It used to be written here
 * and ignore the template altogether. The button always opens the tokenized
 * rating link, never a URL typed into the template, and the footer carries the
 * conversation's mute link.
 *
 * @param array<string,mixed> $participant Recipient row.
 * @param string              $to          Recipient address.
 * @param string              $cta_url     Tokenized rating link.
 * @param string              $mute_url    Tokenized mute link.
 * @return array{subject:string,html:string,headers:string[]}
 */
function mankai_conv_csat_compose( array $participant, $to, $cta_url, $mute_url ) {
	$key   = 'conversation_csat_request';
	$cfg   = mankai_conv_mail_template_config( $key );
	$name  = mankai_conv_mail_contact_name( $participant );
	$label = trim( (string) ( $cfg['cta_label'] ?? '' ) );
	$label = '' !== $label ? $label : __( 'Rate this conversation', 'mankai-crm' );
	$merge = mankai_conv_mail_template_merge(
		$key,
		array(
			'contact_name'     => $name,
			'contact_email'    => $to,
			'client_name'      => $name,
			'client_email'     => $to,
			'conversation_url' => $cta_url,
		)
	);

	// An emptied subject sends the stock one, which is what the Customizer shows.
	$own     = trim( (string) ( $cfg['subject'] ?? '' ) );
	$own     = '' !== $own ? $own : mankai_conv_mail_template_default_subject( $key );
	$subject = function_exists( 'mankai_portal_email_events_replace_merge_tags' ) ? mankai_mail_plain_text( mankai_portal_email_events_replace_merge_tags( $own, $merge ) ) : '';
	if ( '' === $subject ) {
		/* translators: %s: site name */
		$subject = mankai_mail_plain_text( sprintf( __( 'How did we do? %s', 'mankai-crm' ), (string) get_bloginfo( 'name' ) ) );
	}

	$html = '';
	if ( array() !== $cfg && function_exists( 'mankai_portal_email_build_html' ) && function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config                         = mankai_portal_email_events_get_config();
		$cfg['cta_label']               = $label;
		$cfg['cta_url']                 = '{{conversation_url}}';
		$merge['conversation_mute_url'] = $mute_url;
		$html                           = (string) mankai_portal_email_build_html( $cfg, (array) ( $config['global'] ?? array() ), $merge, array( 'event_key' => $key ) );
	}
	if ( '' === trim( $html ) ) {
		$html = mankai_conv_mail_branded_html(
			mankai_conv_csat_render_html( array( 'include_cta' => false ) ),
			array(
				'subject'   => $subject,
				'cta_label' => $label,
				'cta_url'   => $cta_url,
				'mute_url'  => $mute_url,
				'event_key' => $key,
			)
		);
	}

	return array(
		'subject' => $subject,
		'html'    => $html,
		'headers' => mankai_conv_mail_sender_headers( $cfg ),
	);
}

/**
 * Compose and send one rating request.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Recipient participant.
 * @return bool|null True when sent, false when the send failed, null when
 *                   there was nothing to send (rated or reopened meanwhile,
 *                   the recipient is gone, or the rating email is off).
 */
function mankai_conv_csat_notify_send( $conversation_id, $participant_id ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );

	// Re-checked at send time, not only at queue time: the thread may have been
	// reopened, or already rated, or the client's session moved, during the delay.
	$conversation = mankai_conv_get( $conversation_id );
	$participant  = function_exists( 'mankai_conv_get_participant' ) ? mankai_conv_get_participant( $participant_id ) : null;
	if ( 'needed' !== mankai_conv_csat_state( $conversation ) || ! is_array( $participant ) || ! mankai_conv_mail_template_on( 'conversation_csat_request' ) ) {
		return null;
	}
	$rule = mankai_conv_csat_review_rule( $participant );
	if ( '' !== $rule['block'] ) {
		return null;
	}
	$to = mankai_conv_notify_recipient_email( $participant );
	if ( '' === $to ) {
		mankai_conv_notify_mark_delivery_state( $participant_id, 'undeliverable' );
		return false;
	}
	$cta_url = mankai_conv_csat_link( $conversation_id, $participant_id );
	if ( '' === $cta_url ) {
		return false;
	}
	$mute_url = function_exists( 'mankai_conv_mute_url' ) ? mankai_conv_mute_url( $conversation_id, $participant_id ) : '';
	$mail     = mankai_conv_csat_compose( $participant, $to, $cta_url, $mute_url );

	$sent = mankai_conv_mail_deliver(
		$to,
		$mail['subject'],
		$mail['html'],
		array(
			'event_key'        => 'conversation_csat_request',
			'context_type'     => 'conversation',
			'context_id'       => $conversation_id,
			'conversation_id'  => $conversation_id,
			'list_unsubscribe' => $mute_url ? ( '<' . $mute_url . '>' ) : '',
			'headers'          => $mail['headers'],
			'retry'            => false,
		)
	);

	mankai_conv_log_event(
		$conversation_id,
		$sent ? 'notify_sent' : 'notify_failed',
		array(
			'participant_id' => $participant_id,
			'kind'           => 'csat',
		)
	);
	if ( $sent ) {
		// Pass the conversation's real watermark, never 0: record_send writes this
		// straight into last_notified_seq, so a 0 would rewind the recipient's
		// notified-through position and re-notify them about old messages.
		mankai_conv_notify_record_send( $participant, absint( $conversation['last_seq'] ?? 0 ) );
		if ( $rule['session_id'] && defined( 'MANKAI_PORTAL_RATING_SENT_META' ) ) {
			update_post_meta( $rule['session_id'], MANKAI_PORTAL_RATING_SENT_META, current_time( 'mysql' ) );
		}
	}
	return (bool) $sent;
}

/**
 * The review request rule for a rating request (review-eligibility.php): the
 * session it is about, or why the participant gets none. A client's thread
 * stays one thread, so closing it again used to ask again every time; now it
 * asks once per finished session, never while a session is still to come.
 * When the rule isn't loaded nothing is held back.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return array{session_id:int,block:string}
 */
function mankai_conv_csat_review_rule( array $participant ) {
	if ( ! function_exists( 'mankai_portal_review_client_block' ) ) {
		return array(
			'session_id' => 0,
			'block'      => '',
		);
	}
	return mankai_portal_review_client_block( absint( $participant['user_id'] ?? 0 ) );
}

/**
 * Register the rating email so it appears in the Email Customizer and mail log.
 *
 * Registered through the filter rather than by editing the events file. The
 * live email is built from this template (mankai_conv_csat_compose()), so every
 * field the editor shows is the one the client gets.
 *
 * @param array<string,mixed> $defs Event definitions.
 * @return array<string,mixed>
 */
function mankai_conv_csat_register_email_event( $defs ) {
	if ( ! is_array( $defs ) ) {
		return $defs;
	}
	$defs['conversation_csat_request'] = array(
		'label'              => __( 'Conversation - Rating Request', 'mankai-crm' ),
		'subject_default'    => __( 'How did we do?', 'mankai-crm' ),
		'greeting_default'   => __( 'Hi,', 'mankai-crm' ),
		'body_default'       => __( 'Thanks for talking with us. How did we do? It takes one click, and it helps us get better.', 'mankai-crm' ),
		'data_rows_default'  => '',
		'next_steps_default' => '',
		'cta_label_default'  => __( 'Rate this conversation', 'mankai-crm' ),
		// The send always points the button at the rating link; this tag only
		// lets the editor preview show the button.
		'cta_url_default'    => '{{conversation_url}}',
		'closing_default'    => __( 'You can mute this conversation from the link in the email.', 'mankai-crm' ),
		'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email' ),
	);
	return $defs;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conversation_status_changed', 'mankai_conv_csat_on_status_changed', 20, 3 );
	add_filter( 'mankai_portal_email_events_definitions', 'mankai_conv_csat_register_email_event' );
}

/**
 * Label for a score, for staff-facing display.
 *
 * @param int $score Score.
 * @return string
 */
function mankai_conv_csat_score_label( $score ) {
	$score  = (int) $score;
	$labels = array(
		1 => __( 'Bad', 'mankai-crm' ),
		2 => __( 'Poor', 'mankai-crm' ),
		3 => _x( 'OK', 'satisfaction rating between Poor and Good', 'mankai-crm' ),
		4 => __( 'Good', 'mankai-crm' ),
		5 => __( 'Great', 'mankai-crm' ),
	);
	return isset( $labels[ $score ] ) ? $labels[ $score ] : '';
}

// ─── Client profile: latest rating + history panel ──────────

/**
 * Rated chats for a contact, newest rating first.
 *
 * Merge tombstones and deleted threads are left out, the same as the rest of the
 * per-contact conversation reads.
 *
 * @param int $contact_id Contact ID.
 * @param int $limit      Max rows (capped at 200).
 * @return array<int,array<string,mixed>>
 */
function mankai_conv_csat_history_for_contact( $contact_id, $limit = 200 ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	if ( ! $contact_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$limit = max( 1, min( 200, absint( $limit ) ) );
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, subject, status, created_at, ended_at, csat_score, csat_comment, csat_at
			 FROM {$table}
			 WHERE contact_id = %d AND merged_into_conversation_id = 0 AND deleted_at IS NULL AND csat_at IS NOT NULL
			 ORDER BY csat_at DESC, id DESC LIMIT %d",
			$contact_id,
			$limit
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Rating summary for a client (WP user): count, average, latest, and the rows.
 *
 * @param int $user_id WP user ID.
 * @return array{contact_id:int,count:int,average:float,latest:array<string,mixed>|null,rows:array<int,array<string,mixed>>}
 */
function mankai_conv_csat_client_summary( $user_id ) {
	$out = array(
		'contact_id' => 0,
		'count'      => 0,
		'average'    => 0.0,
		'latest'     => null,
		'rows'       => array(),
	);

	$user_id = absint( $user_id );
	if ( ! $user_id || ! function_exists( 'mankai_contact_for_wp_user' ) ) {
		return $out;
	}
	$contact_id = (int) mankai_contact_for_wp_user( $user_id );
	if ( ! $contact_id ) {
		return $out;
	}

	$rows              = mankai_conv_csat_history_for_contact( $contact_id );
	$out['contact_id'] = $contact_id;
	$out['rows']       = $rows;
	$out['count']      = count( $rows );
	if ( $rows ) {
		$sum = 0;
		foreach ( $rows as $row ) {
			$sum += (int) ( $row['csat_score'] ?? 0 );
		}
		$out['average'] = round( $sum / count( $rows ), 1 );
		$out['latest']  = $rows[0];
	}
	return $out;
}

/**
 * Star row for a score. The stars are decoration; the label carries the value.
 *
 * @param int $score Score on the 1..N scale (0 draws all empty).
 * @return void
 */
function mankai_conv_csat_echo_stars( $score ) {
	$scale = mankai_conv_csat_scale_max();
	$score = max( 0, min( $scale, (int) $score ) );
	$label = sprintf(
		/* translators: 1: score, 2: highest score */
		__( '%1$d out of %2$d', 'mankai-crm' ),
		$score,
		$scale
	);
	echo '<span class="cp-csat-stars" role="img" aria-label="' . esc_attr( $label ) . '">';
	echo '<span class="cp-csat-stars__on" aria-hidden="true">' . esc_html( str_repeat( '★', $score ) ) . '</span>';
	echo '<span class="cp-csat-stars__off" aria-hidden="true">' . esc_html( str_repeat( '★', $scale - $score ) ) . '</span>';
	echo '</span>';
}

/**
 * A stored UTC datetime as the site's date, or ''.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_csat_local_date( $utc ) {
	$ts = strtotime( trim( (string) $utc ) . ' UTC' );
	if ( ! $ts || ! function_exists( 'wp_date' ) ) {
		return '';
	}
	return (string) mankai_portal_client_date( 'long', $ts );
}

/**
 * "3 days ago" for a stored UTC datetime, or ''.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_csat_ago( $utc ) {
	$ts = strtotime( trim( (string) $utc ) . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	return mankai_portal_time_ago( $ts, time() );
}

/**
 * Client profile row: the latest rating, and a button that opens the history.
 *
 * Reuses the Internal notes row styling so it sits in the client card the same
 * way. The button is a standard side-panel trigger (panel key "ratings").
 *
 * @param int $user_id WP user ID.
 * @return void
 */
function mankai_conv_csat_echo_profile_row( $user_id ) {
	$summary = mankai_conv_csat_client_summary( $user_id );
	$latest  = $summary['latest'];

	echo '<div class="cp-up-user-notes-row cp-up-rating-row' . ( $latest ? '' : ' cp-up-user-notes-row--empty' ) . '">';
	echo '<span class="cp-up-user-notes-label">' . esc_html__( 'Latest chat rating', 'mankai-crm' ) . '</span>';
	echo '<div class="cp-up-user-notes-text cp-up-rating-row__body">';

	if ( ! is_array( $latest ) ) {
		echo '<span class="cp-up-user-notes-empty">' . esc_html__( 'No chat ratings yet.', 'mankai-crm' ) . '</span>';
		echo '</div></div>';
		return;
	}

	$score = (int) ( $latest['csat_score'] ?? 0 );
	$ago   = mankai_conv_csat_ago( (string) ( $latest['csat_at'] ?? '' ) );

	echo '<span class="cp-up-rating-row__score">';
	mankai_conv_csat_echo_stars( $score );
	echo '<b>' . esc_html( mankai_conv_csat_score_label( $score ) ) . '</b>';
	if ( '' !== $ago ) {
		echo '<span class="cp-up-rating-row__when">' . esc_html( $ago ) . '</span>';
	}
	echo '</span>';

	$comment = trim( (string) ( $latest['csat_comment'] ?? '' ) );
	if ( '' !== $comment ) {
		echo '<q class="cp-up-rating-row__comment">' . esc_html( $comment ) . '</q>';
	}

	$count = (int) $summary['count'];
	$more  = $count > 1
		/* translators: %d: number of rated chats */
		? sprintf( _n( 'See all %d rating', 'See all %d ratings', $count, 'mankai-crm' ), $count )
		: __( 'See details', 'mankai-crm' );
	echo '<button type="button" class="cp-sv-panel-trigger cp-up-rating-row__more" data-cp-panel="ratings" data-cp-panel-title="' . esc_attr__( 'Chat ratings', 'mankai-crm' ) . '">' . esc_html( $more ) . '</button>';

	echo '</div></div>';
}

/**
 * Side panel body: every rated chat for a client, newest first.
 *
 * @param int $user_id WP user ID.
 * @return void
 */
function mankai_conv_csat_render_client_history_panel( $user_id ) {
	$summary = mankai_conv_csat_client_summary( $user_id );
	$count   = (int) $summary['count'];

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--ratings">';
	echo '<div class="cp-ep-ratings-panel">';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';

	if ( ! $count ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html__( "This client hasn't rated a chat yet. When a chat with them ends, they're asked once for a quick 1 to 5 rating.", 'mankai-crm' ) . '</p>';
		echo '</div></div></div>';
		return;
	}

	$average = (float) $summary['average'];
	echo '<div class="cp-ep-ratings-summary">';
	echo '<span class="cp-ep-ratings-summary__avg">' . esc_html( number_format_i18n( $average, 1 ) ) . '</span>';
	echo '<div class="cp-ep-ratings-summary__text">';
	mankai_conv_csat_echo_stars( (int) round( $average ) );
	/* translators: %d: number of rated chats */
	echo '<p>' . esc_html( sprintf( _n( 'Average from %d rated chat.', 'Average from %d rated chats.', $count, 'mankai-crm' ), $count ) ) . '</p>';
	echo '</div>';
	echo '</div>';

	echo '<ol class="cp-ep-ratings-list">';
	foreach ( $summary['rows'] as $row ) {
		$cid     = absint( $row['id'] ?? 0 );
		$score   = (int) ( $row['csat_score'] ?? 0 );
		$tone    = $score <= 2 ? 'low' : ( $score >= 4 ? 'high' : 'mid' );
		$rated   = mankai_conv_csat_local_date( (string) ( $row['csat_at'] ?? '' ) );
		$started = mankai_conv_csat_local_date( (string) ( $row['created_at'] ?? '' ) );
		$subject = trim( (string) ( $row['subject'] ?? '' ) );
		if ( '' === $subject ) {
			$subject = '' !== $started
				/* translators: %s: date the chat started */
				? sprintf( __( 'Chat from %s', 'mankai-crm' ), $started )
				/* translators: %d: conversation ID */
				: sprintf( __( 'Conversation #%d', 'mankai-crm' ), $cid );
		}
		$url = '';
		if ( $cid && function_exists( 'mankai_conv_staff_thread_url' ) ) {
			$url = mankai_conv_staff_thread_url( $cid );
		} elseif ( $cid && function_exists( 'mankai_admin_portal_url' ) ) {
			$url = mankai_admin_portal_url( 'conversations/' . $cid );
		}

		echo '<li class="cp-ep-ratings-item cp-ep-ratings-item--' . esc_attr( $tone ) . '">';
		echo '<div class="cp-ep-ratings-item__top">';
		mankai_conv_csat_echo_stars( $score );
		echo '<b>' . esc_html( mankai_conv_csat_score_label( $score ) ) . '</b>';
		if ( '' !== $rated ) {
			echo '<time datetime="' . esc_attr( (string) ( $row['csat_at'] ?? '' ) ) . '">' . esc_html( $rated ) . '</time>';
		}
		echo '</div>';
		echo '<p class="cp-ep-ratings-item__chat">' . esc_html( $subject ) . '</p>';
		$comment = trim( (string) ( $row['csat_comment'] ?? '' ) );
		if ( '' !== $comment ) {
			echo '<q class="cp-ep-ratings-item__comment">' . esc_html( $comment ) . '</q>';
		} else {
			echo '<p class="cp-ep-ratings-item__none">' . esc_html__( 'No comment left.', 'mankai-crm' ) . '</p>';
		}
		if ( '' !== $url ) {
			echo '<a class="cp-ep-ratings-item__link" href="' . esc_url( $url ) . '">' . esc_html__( 'Open chat', 'mankai-crm' ) . '</a>';
		}
		echo '</li>';
	}
	echo '</ol>';

	echo '</div></div></div>';
}
