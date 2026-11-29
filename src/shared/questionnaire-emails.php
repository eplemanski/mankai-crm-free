<?php
/**
 * The questionnaire email and its reminders (loaded by shared/client-obligation.php).
 *
 * Sent: a questionnaire attached to a session goes to its client as `questionnaire_sent`, in the
 * free plugin. Staff attaching one (Attach questionnaire, features/clients/entity-panel-ajax.php),
 * a new session that gets one from its type or its presets (mankai_portal_session_created, after the
 * presets), and the "Send questionnaire" workflow action an add-on adds (features/workflows/engine.php) all
 * send through mankai_portal_questionnaire_email_once(): once per session and questionnaire, under a
 * lock, so the workflow and the free send never both send it. Its link opens the questionnaire
 * without signing in; the token behind it is renewed when it has expired or is about to
 * (mankai_portal_questionnaire_token_is_fresh(), read by mankai_portal_questionnaire_get_tokenized_url()).
 *
 * Reminded: `questionnaire_reminder`, through the Remind facade (one Messages card, one email):
 * 3 days after it was sent, then every 7 days counting reminders sent by hand, 3 at most and
 * none 30 days after it was sent (the payment reminders' numbers). Never for a cancelled,
 * no-show, completed or delivered session, an unpublished one, a questionnaire already answered,
 * or one nobody sent: a questionnaire attached before this existed is reminded only if staff
 * reminded it by hand once, counting from that reminder. Staff can always remind by hand. The cron
 * is mankai_portal_email_events_run_questionnaire_reminders() (hooked in mankai-crm-email-events.php).
 *
 * Per session, `_mankai_questionnaire_email`: form (the questionnaire), since (when it went), first
 * (sent, skipped or legacy; '' while a refused first email is tried again), count and last (the
 * automatic reminders).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/scheduled-email-helpers.php';

add_action( 'mankai_portal_session_created', 'mankai_portal_questionnaire_send_on_session_created', 50, 2 );

/**
 * The questionnaire email state of a session.
 *
 * @param int $session_id Session post ID.
 * @return array{form:string,since:int,first:string,count:int,last:int}
 */
function mankai_portal_questionnaire_email_state( $session_id ) {
	$raw = get_post_meta( absint( $session_id ), '_mankai_questionnaire_email', true );
	$raw = is_array( $raw ) ? $raw : array();
	return array(
		'form'  => sanitize_key( (string) ( $raw['form'] ?? '' ) ),
		'since' => absint( $raw['since'] ?? 0 ),
		'first' => sanitize_key( (string) ( $raw['first'] ?? '' ) ),
		'count' => absint( $raw['count'] ?? 0 ),
		'last'  => absint( $raw['last'] ?? 0 ),
	);
}

/**
 * Store a session's questionnaire email state.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $state      See mankai_portal_questionnaire_email_state().
 * @return void
 */
function mankai_portal_questionnaire_email_save_state( $session_id, array $state ) {
	update_post_meta( absint( $session_id ), '_mankai_questionnaire_email', $state );
}

/**
 * Send `questionnaire_sent` for one record and questionnaire, at most once.
 *
 * A refused email (mail server) leaves the questionnaire unsent so the reminder cron tries it
 * again; a skip (the email switched off, the client opted out, no address) counts as sent.
 *
 * @param int                  $entity_id Session (or, from a workflow, lead) post ID.
 * @param string               $form_id   Questionnaire form ID.
 * @param array<string, mixed> $context   Email context (recipient, questionnaire_url, ...).
 * @return string sent, skipped, failed, already (sent before), busy (being sent now) or invalid.
 */
function mankai_portal_questionnaire_email_once( $entity_id, $form_id, array $context ) {
	$entity_id = absint( $entity_id );
	$form_id   = sanitize_key( (string) $form_id );
	if ( $entity_id < 1 || '' === $form_id || ! function_exists( 'mankai_portal_email_events_trigger' ) ) {
		return 'invalid';
	}
	$lock = 'mankai_questionnaire_email_' . $entity_id;
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, MINUTE_IN_SECONDS ) ) {
		return 'busy';
	}
	try {
		$state = mankai_portal_questionnaire_email_state( $entity_id );
		$same  = $form_id === $state['form'];
		if ( $same && '' !== $state['first'] ) {
			return 'already';
		}
		if ( empty( $context['session_name'] ) ) {
			$context['session_name'] = mankai_portal_email_plain_title( $entity_id );
		}
		$outcome = mankai_portal_email_send_outcome( mankai_portal_email_events_trigger( 'questionnaire_sent', $context ) );
		mankai_portal_questionnaire_email_save_state(
			$entity_id,
			array(
				'form'  => $form_id,
				'since' => $same && $state['since'] > 0 ? $state['since'] : time(),
				'first' => 'failed' === $outcome ? '' : $outcome,
				'count' => $same ? $state['count'] : 0,
				'last'  => $same ? $state['last'] : 0,
			)
		);
		return $outcome;
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * Session statuses that end the questionnaire's emails.
 *
 * @return string[]
 */
function mankai_portal_questionnaire_closed_statuses() {
	return array( 'cancelled', 'canceled', 'no_show', 'completed', 'delivered' );
}

/**
 * Whether a session's questionnaire may be emailed: a published, open session with a questionnaire
 * attached that its client hasn't answered, not marked as imported history.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_questionnaire_can_email( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) || 'publish' !== get_post_status( $session_id ) ) {
		return false;
	}
	$form = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( '' === $form || '0' === $form || get_post_meta( $session_id, '_mankai_import_quiet', true ) ) {
		return false;
	}
	if ( in_array( sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ), mankai_portal_questionnaire_closed_statuses(), true ) ) {
		return false;
	}
	return ! mankai_portal_obligation_is_done( 'questionnaire', $session_id );
}

/**
 * Email a session's questionnaire to its client (once per questionnaire).
 *
 * @param int $session_id Session post ID.
 * @return string An outcome of mankai_portal_questionnaire_email_once(), or not_sendable / no_client.
 */
function mankai_portal_questionnaire_send_to_client( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! mankai_portal_questionnaire_can_email( $session_id ) ) {
		return 'not_sendable';
	}
	$uid  = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$user = $uid ? get_userdata( $uid ) : false;
	if ( ! $user || ! is_email( (string) $user->user_email ) ) {
		return 'no_client';
	}
	$form_id = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	return mankai_portal_questionnaire_email_once(
		$session_id,
		$form_id,
		array(
			'project_id'          => $session_id,
			'session_id'          => $session_id,
			'entity_id'           => $session_id,
			'entity_type'         => 'session',
			'client_user_id'      => $uid,
			'_override_recipient' => (string) $user->user_email,
			'client_name'         => $user->first_name ? $user->first_name : $user->display_name,
			'session_name'        => mankai_portal_email_plain_title( $session_id ),
			'questionnaire_url'   => function_exists( 'mankai_portal_questionnaire_get_tokenized_url' ) ? (string) mankai_portal_questionnaire_get_tokenized_url( $session_id, true ) : '',
			'form_id'             => $form_id,
		)
	);
}

/**
 * A new session with a questionnaire (from its type or its presets) emails it to the client.
 *
 * Runs after the presets (priority 30). A session staff add gets its type's questionnaire right
 * after this action (shell/actions.php), so it is attached here first; that later call then
 * finds it attached. A session dated in the past is a record being filled in, not a shoot to
 * prepare for, so it gets no email; a booking's questionnaire was answered while booking.
 *
 * @param int    $session_id Session post ID.
 * @param string $source     admin, booking, calendar_quick or quote.
 * @return void
 */
function mankai_portal_questionnaire_send_on_session_created( $session_id, $source = '' ) {
	$session_id = absint( $session_id );
	// A booking answered it while booking; a session made with the client's email held back sends nothing (the questionnaire is still attached).
	if ( $session_id < 1 || 'booking' === $source || ( function_exists( 'mankai_portal_session_client_mail_held' ) && mankai_portal_session_client_mail_held() ) ) {
		return;
	}
	if ( 'admin' === $source && function_exists( 'mankai_portal_session_sync_questionnaire_form_from_type' ) ) {
		mankai_portal_session_sync_questionnaire_form_from_type( $session_id );
	}
	$day = function_exists( 'mankai_portal_normalize_stored_civil_ymd' ) ? mankai_portal_normalize_stored_civil_ymd( get_post_meta( $session_id, 'mankai_session_date', true ) ) : '';
	if ( '' !== $day && function_exists( 'mankai_portal_local_ymd_plus_days' ) && $day < mankai_portal_local_ymd_plus_days( 0 ) ) {
		return;
	}
	mankai_portal_questionnaire_send_to_client( $session_id );
}

/**
 * Give an edited session its type's questionnaire when it has none (a new session type, say), and
 * email it when the edit attached it, like one attached by hand: same rules as a new session (not
 * for one dated in the past), once per questionnaire. An edit that leaves the questionnaire as it
 * was sends nothing, so editing a session never emails a questionnaire attached before this existed.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_questionnaire_sync_from_type_and_send( $session_id ) {
	if ( ! function_exists( 'mankai_portal_session_sync_questionnaire_form_from_type' ) ) {
		return;
	}
	$session_id = absint( $session_id );
	$had        = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	mankai_portal_session_sync_questionnaire_form_from_type( $session_id );
	if ( '' === $had || '0' === $had ) {
		mankai_portal_questionnaire_send_on_session_created( $session_id, 'edit' );
	}
}

/**
 * Whether a session's questionnaire link will still open for a while: not expired, with at least a
 * week left (half its life when that is shorter). Links that never expire are always fresh.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_questionnaire_token_is_fresh( $session_id ) {
	$max_age = function_exists( 'mankai_portal_questionnaire_token_max_age' ) ? (int) mankai_portal_questionnaire_token_max_age() : 0;
	$issued  = (int) get_post_meta( absint( $session_id ), '_mankai_questionnaire_token_issued', true );
	if ( $max_age < 1 || $issued < 1 ) {
		return true;
	}
	return ( $issued + $max_age - time() ) >= min( WEEK_IN_SECONDS, (int) floor( $max_age / 2 ) );
}

/**
 * Most automatic questionnaire reminders.
 *
 * @return int
 */
function mankai_portal_questionnaire_max_reminders() {
	/**
	 * Most automatic reminders for one questionnaire. Staff can always remind by hand.
	 *
	 * @param int $max Default 3, as the payment reminders.
	 */
	return max( 1, (int) apply_filters( 'mankai_portal_questionnaire_max_reminders', 3 ) );
}

/**
 * Whether the next automatic reminder is due: 3 days after the questionnaire went, then 7 days
 * after the last reminder (automatic or by hand), up to the cap, never 30 days after it went.
 *
 * @param array<string, mixed> $state    See mankai_portal_questionnaire_email_state().
 * @param int                  $last_any Last reminder of any kind (the Remind facade's clock).
 * @param int                  $now      Unix time.
 * @return bool
 */
function mankai_portal_questionnaire_reminder_due( array $state, $last_any, $now ) {
	$since = (int) ( $state['since'] ?? 0 );
	if ( $since < 1 || (int) ( $state['count'] ?? 0 ) >= mankai_portal_questionnaire_max_reminders() ) {
		return false;
	}
	$age = (int) $now - $since;
	if ( $age < 3 * DAY_IN_SECONDS || $age > 30 * DAY_IN_SECONDS ) {
		return false;
	}
	$last = max( (int) ( $state['last'] ?? 0 ), (int) $last_any );
	return $last < 1 || ( (int) $now - $last ) >= WEEK_IN_SECONDS;
}

/**
 * The state the reminders work from, or null for a questionnaire nobody sent. One attached before
 * this existed and reminded by hand counts from that reminder (its link's issue time).
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed>|null
 */
function mankai_portal_questionnaire_reminder_state( $session_id ) {
	$form  = sanitize_key( (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true ) );
	$state = mankai_portal_questionnaire_email_state( $session_id );
	if ( '' !== $state['form'] ) {
		return ( $form === $state['form'] && $state['since'] > 0 ) ? $state : null;
	}
	$issued = (int) get_post_meta( $session_id, '_mankai_questionnaire_token_issued', true );
	if ( $issued < 1 ) {
		return null;
	}
	$state = array(
		'form'  => $form,
		'since' => $issued,
		'first' => 'legacy',
		'count' => 0,
		'last'  => 0,
	);
	mankai_portal_questionnaire_email_save_state( $session_id, $state );
	return $state;
}

/**
 * Send one session's questionnaire reminder when it is due (or its first email, when that was
 * refused and is still recent).
 *
 * @param int $session_id Session post ID.
 * @param int $now        Unix time.
 * @return string sent, or why not.
 */
function mankai_portal_questionnaire_remind_one( $session_id, $now ) {
	if ( ! mankai_portal_questionnaire_can_email( $session_id ) ) {
		return 'closed';
	}
	$state = mankai_portal_questionnaire_reminder_state( $session_id );
	if ( null === $state ) {
		return 'not_sent';
	}
	if ( '' === $state['first'] && $now - $state['since'] < 3 * DAY_IN_SECONDS ) {
		return mankai_portal_questionnaire_send_to_client( $session_id );
	}
	$fp = mankai_portal_obligation_fingerprint( 'questionnaire', $session_id );
	if ( ! mankai_portal_questionnaire_reminder_due( $state, mankai_portal_obligation_last_sent( 'questionnaire', $session_id, $fp ), $now ) ) {
		return 'not_due';
	}
	if ( '' === mankai_portal_obligation_mail_recipient( 'questionnaire', $session_id )['email'] ) {
		return 'no_client';
	}
	if ( mankai_portal_obligation_cron_should_skip( 'questionnaire', $session_id ) ) {
		return 'cooldown';
	}
	$result = mankai_portal_obligation_remind_from_cron( 'questionnaire', $session_id );
	$reason = (string) ( $result['reason'] ?? '' );
	if ( ! empty( $result['emailed'] ) || in_array( $reason, array( 'skipped', 'gave_up' ), true ) ) {
		$state['count'] = (int) $state['count'] + 1;
		$state['last']  = (int) $now;
		mankai_portal_questionnaire_email_save_state( $session_id, $state );
	}
	return ! empty( $result['emailed'] ) ? 'sent' : ( '' !== $reason ? $reason : 'not_sent' );
}

/**
 * Cron (mankai_portal_webhook_cron, every three hours): the questionnaire reminders that are due.
 *
 * @return void
 */
function mankai_portal_email_events_run_questionnaire_reminders() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return;
	}
	$cap  = mankai_portal_email_reminder_run_cap( 'questionnaire' );
	$sent = 0;
	$now  = time();
	for ( $page = 0; $page < 50; $page++ ) {
		$ids = (array) get_posts( mankai_portal_questionnaire_reminder_query( $page ) );
		if ( $ids && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $ids );
		}
		foreach ( $ids as $session_id ) {
			if ( $sent >= $cap ) {
				return;
			}
			if ( 'sent' === mankai_portal_questionnaire_remind_one( (int) $session_id, $now ) ) {
				++$sent;
			}
		}
		if ( count( $ids ) < 100 ) {
			return;
		}
	}
}

/**
 * One page (100) of the sessions the reminders look at: a questionnaire attached and not marked
 * answered, and either sent from here or reminded by hand before.
 *
 * @param int $page 0-based page.
 * @return array<string, mixed> get_posts() arguments.
 */
function mankai_portal_questionnaire_reminder_query( $page ) {
	return array(
		'post_type'      => MANKAI_PORTAL_SESSION_CPT,
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'offset'         => max( 0, (int) $page ) * 100,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron, 100 a page; only sessions with a questionnaire out.
			array(
				'key'     => '_mankai_questionnaire_form_id',
				'compare' => 'EXISTS',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_questionnaire_completed',
					'value'   => '1',
					'compare' => '!=',
				),
				array(
					'key'     => 'mankai_questionnaire_completed',
					'compare' => 'NOT EXISTS',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_mankai_questionnaire_email',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_mankai_questionnaire_token_issued',
					'compare' => 'EXISTS',
				),
			),
		),
	);
}
