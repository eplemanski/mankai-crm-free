<?php
/**
 * The scheduled reminder emails the cron sends (mankai_portal_webhook_cron, every three hours,
 * hooked in mankai-crm-email-events.php, which loads this file): the session reminder the day
 * before, the quote follow-up and the gallery selection reminder. The contract reminders are in
 * document-sign-reminders.php, the questionnaire reminders in src/shared/questionnaire-emails.php,
 * the review request in src/features/website/review-request.php and the payment reminders in
 * src/shared/payment-reminder-runner.php.
 *
 * A reminder counts as sent only once its email went: a mail error leaves it for the next run, so
 * a mail-server blip doesn't lose it. The quote and gallery reminders go through the Remind facade
 * (src/shared/client-obligation.php, one Messages card and one email), which handles a skip (the
 * email switched off, the client opted out) and retries a mail error by email only.
 *
 * Timing comes from when the client was sent the thing, not from the record's last edit: a quote
 * from its `sent_at` (shared with Resend, which also lets the follow-up go again), a gallery from
 * when it was published or its photos-ready email went. Each walks every candidate, oldest first,
 * up to mankai_portal_email_reminder_run_cap() sends a run.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/scheduled-email-helpers.php';
require_once __DIR__ . '/document-sign-reminders.php';

/**
 * Visit every post a query finds, 100 a page, oldest first, until $cap visits returned 'sent'.
 *
 * @param array<string, mixed> $query get_posts() arguments (type, status, meta_query).
 * @param callable             $visit Called with each post ID; returns sent or why not.
 * @param int                  $cap   Most sends; 0 for no limit.
 * @return int Sent.
 */
function mankai_portal_email_events_walk( array $query, callable $visit, $cap = 0 ) {
	$sent = 0;
	for ( $page = 0; $page < 50; $page++ ) {
		$page_query = array(
			'posts_per_page' => 100,
			'offset'         => $page * 100,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);
		$ids        = (array) get_posts( array_merge( $query, $page_query ) );
		if ( $ids && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $ids ); // One query for the page's meta, not one per post.
		}
		foreach ( $ids as $post_id ) {
			if ( $cap > 0 && $sent >= $cap ) {
				return $sent;
			}
			if ( 'sent' === $visit( (int) $post_id ) ) {
				++$sent;
			}
		}
		if ( count( $ids ) < 100 ) {
			break;
		}
	}
	return $sent;
}

/**
 * Cron: the reminder for every booked or confirmed session tomorrow (site timezone), once a day
 * each (`_mankai_session_reminder_sent_<day>`, written only once the email went). One run at a time:
 * two overlapping cron requests would both find a session not yet marked and both email it. A
 * run that dies holds the lock for 15 minutes at most.
 *
 * @return void
 */
function mankai_portal_email_events_run_session_reminders() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return;
	}
	if ( ! mankai_portal_lock_acquire( 'mankai_portal_session_reminders_run', 15 * MINUTE_IN_SECONDS ) ) {
		return;
	}
	try {
		mankai_portal_email_events_walk_session_reminders( mankai_portal_local_ymd_plus_days( 1 ) );
	} finally {
		mankai_portal_lock_release( 'mankai_portal_session_reminders_run' );
	}
}

/**
 * Send the reminder for each booked or confirmed session on $tomorrow.
 *
 * @param string $tomorrow Y-m-d.
 * @return void
 */
function mankai_portal_email_events_walk_session_reminders( $tomorrow ) {
	mankai_portal_email_events_walk(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_status' => 'publish',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron; one day's sessions.
				array(
					'key'     => 'mankai_session_date',
					'value'   => $tomorrow,
					'type'    => 'DATE', // A date stored with its time ("2026-10-05 10:00:00") is that day too.
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_session_status',
					'value'   => array( 'booked', 'confirmed' ),
					'compare' => 'IN',
				),
			),
		),
		static function ( $session_id ) use ( $tomorrow ) {
			return mankai_portal_email_events_send_session_reminder( $session_id, $tomorrow );
		}
	);
}

/**
 * Send one session's reminder for $day, unless it already went.
 *
 * @param int    $session_id Session post ID.
 * @param string $day        The session's day, Y-m-d.
 * @return string sent, sent_before, no_client, skipped (tried again next run) or failed (likewise).
 */
function mankai_portal_email_events_send_session_reminder( $session_id, $day ) {
	$marker = '_mankai_session_reminder_sent_' . $day;
	if ( get_post_meta( $session_id, $marker, true ) ) {
		return 'sent_before';
	}
	$uid  = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$user = $uid ? get_userdata( $uid ) : false;
	if ( ! $user || ! is_email( (string) $user->user_email ) ) {
		return 'no_client';
	}
	$context = mankai_portal_email_events_session_reminder_context( $session_id, $user, $day );
	$outcome = mankai_portal_email_send_outcome( mankai_portal_email_events_trigger( 'session_reminder', $context ) );
	if ( 'sent' === $outcome ) {
		update_post_meta( $session_id, $marker, current_time( 'mysql' ) );
	}
	return $outcome;
}

/**
 * The session reminder's merge values: the plain title, the date in the site's format, and the
 * time when it is stored with the date rather than on its own.
 *
 * @param int    $session_id Session post ID.
 * @param object $user       The client (WP_User).
 * @param string $day        The session's day, Y-m-d.
 * @return array<string, mixed>
 */
function mankai_portal_email_events_session_reminder_context( $session_id, $user, $day ) {
	$context = array(
		'project_id'          => $session_id,
		'_override_recipient' => (string) $user->user_email,
		'client_name'         => $user->first_name ? $user->first_name : $user->display_name,
		'session_name'        => mankai_portal_email_plain_title( $session_id ),
		'session_date'        => mankai_portal_email_date_label( $day ),
	);
	$hi      = mankai_portal_normalize_stored_civil_hi( get_post_meta( $session_id, 'mankai_session_date', true ), get_post_meta( $session_id, 'mankai_session_time', true ) );
	if ( '' !== $hi && '' === trim( (string) get_post_meta( $session_id, 'mankai_session_time', true ) ) && function_exists( 'mankai_portal_format_session_time_range' ) ) {
		$context['session_time'] = (string) mankai_portal_format_session_time_range( $hi, absint( get_post_meta( $session_id, 'mankai_session_duration', true ) ), $day );
	}
	return $context;
}

/**
 * Cron: the follow-up for each quote still waiting on the client 3 days after it was sent.
 *
 * @return void
 */
function mankai_portal_email_events_run_quote_follow_ups() {
	$cpt = mankai_portal_obligation_quote_cpt();
	if ( ! post_type_exists( $cpt ) ) {
		return;
	}
	$now = time();
	mankai_portal_email_events_walk(
		array(
			'post_type'   => $cpt,
			'post_status' => 'publish',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron; sent quotes only.
				array(
					'key'   => 'mankai_quote_status',
					'value' => 'sent',
				),
			),
		),
		static function ( $quote_id ) use ( $now ) {
			mankai_portal_email_events_announce_quote_expiry( $quote_id, $now );
			return mankai_portal_email_events_follow_up_quote( $quote_id, $now );
		},
		mankai_portal_email_reminder_run_cap( 'quote' )
	);
}

/**
 * Announces, once, that a sent quote's last valid day (mankai_quote_valid_until()) has passed:
 * do_action( 'mankai_quote_expired', $quote_id ), then quote meta _mankai_quote_expired_announced so it never fires
 * again for that quote. Nothing else about the quote changes: it stays sent, and the client sees it as expired as
 * before. The Mankai API bridges the hook to the event quote.expired.
 *
 * @param int $quote_id Quote post ID.
 * @param int $now      Unix time.
 * @return bool Whether it was announced now.
 */
function mankai_portal_email_events_announce_quote_expiry( $quote_id, $now ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id || ! function_exists( 'mankai_quote_get' ) || ! function_exists( 'mankai_quote_is_expired' ) || get_post_meta( $quote_id, '_mankai_quote_expired_announced', true ) ) {
		return false;
	}
	$quote = mankai_quote_get( $quote_id );
	if ( ! is_array( $quote ) || ! mankai_quote_is_expired( $quote, (int) $now ) ) {
		return false;
	}
	update_post_meta( $quote_id, '_mankai_quote_expired_announced', gmdate( 'Y-m-d H:i:s', (int) $now ) );
	/**
	 * A sent quote's last valid day has passed (once per quote).
	 *
	 * @param int $quote_id Quote post ID.
	 */
	do_action( 'mankai_quote_expired', $quote_id );
	return true;
}

/**
 * When a quote went to the client: its `sent_at` (sending and Resend set it), else, for a quote
 * sent before that was kept, its last edit.
 *
 * @param int $quote_id Quote post ID.
 * @return int Unix time, 0 when unknown.
 */
function mankai_portal_email_events_quote_sent_ts( $quote_id ) {
	$sent = mankai_portal_email_local_ts( get_post_meta( $quote_id, 'mankai_sent_at', true ) );
	return $sent > 0 ? $sent : mankai_portal_email_local_ts( get_post_field( 'post_modified', $quote_id, 'raw' ) );
}

/**
 * Follow up one quote when it is due and hasn't been followed up since it was sent.
 *
 * @param int $quote_id Quote post ID.
 * @param int $now      Unix time.
 * @return string sent, or why not.
 */
function mankai_portal_email_events_follow_up_quote( $quote_id, $now ) {
	$sent = mankai_portal_email_events_quote_sent_ts( $quote_id );
	if ( $sent < 1 || $now - $sent < 3 * DAY_IN_SECONDS ) {
		return 'not_due';
	}
	if ( mankai_portal_obligation_cron_should_skip( 'quote', $quote_id ) ) {
		return 'sent_before';
	}
	if ( ! is_email( (string) get_post_meta( $quote_id, 'mankai_client_email', true ) ) ) {
		return 'no_client';
	}
	$result = mankai_portal_obligation_remind_from_cron( 'quote', $quote_id );
	return ! empty( $result['emailed'] ) ? 'sent' : (string) ( $result['reason'] ?? 'not_sent' );
}

/**
 * Cron: the reminder for each published gallery still waiting for the client's picks 7 days after
 * the client was shown it.
 *
 * @return void
 */
function mankai_portal_email_events_run_gallery_selection_reminders() {
	if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		return;
	}
	$now = time();
	mankai_portal_email_events_walk(
		array(
			'post_type'   => MANKAI_PORTAL_GALLERY_CPT,
			'post_status' => 'publish',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron; galleries waiting for picks only.
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'published',
				),
				array(
					'key'   => 'mankai_selection_enabled',
					'value' => '1',
				),
				array(
					'key'     => 'mankai_selections_submitted',
					'compare' => 'NOT EXISTS',
				),
			),
		),
		static function ( $gallery_id ) use ( $now ) {
			return mankai_portal_email_events_remind_gallery_selection( $gallery_id, $now );
		},
		mankai_portal_email_reminder_run_cap( 'gallery' )
	);
}

/**
 * When the client was shown a gallery: the later of its publishing (`published_at`) and its
 * photos-ready email (`_mankai_proofs_ready_sent_at`), else when it was made. Not its last edit, which
 * any change of a caption moved.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int Unix time, 0 when unknown.
 */
function mankai_portal_email_events_gallery_shown_ts( $gallery_id ) {
	$shown = max(
		mankai_portal_email_local_ts( get_post_meta( $gallery_id, 'mankai_published_at', true ) ),
		mankai_portal_email_local_ts( get_post_meta( $gallery_id, '_mankai_proofs_ready_sent_at', true ) )
	);
	if ( $shown < 1 ) {
		$shown = mankai_portal_email_local_ts( get_post_meta( $gallery_id, 'mankai_created_at', true ) );
	}
	return $shown > 0 ? $shown : mankai_portal_email_local_ts( get_post_field( 'post_date', $gallery_id, 'raw' ) );
}

/**
 * Remind one gallery's client to pick, when it is due and wasn't reminded before.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $now        Unix time.
 * @return string sent, or why not.
 */
function mankai_portal_email_events_remind_gallery_selection( $gallery_id, $now ) {
	$shown = mankai_portal_email_events_gallery_shown_ts( $gallery_id );
	if ( $shown < 1 || $now - $shown < 7 * DAY_IN_SECONDS ) {
		return 'not_due';
	}
	if ( mankai_portal_obligation_session_is_cancelled( absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) ) ) ) {
		return 'cancelled';
	}
	if ( mankai_portal_obligation_cron_should_skip( 'gallery', $gallery_id ) ) {
		return 'sent_before';
	}
	if ( '' === mankai_portal_obligation_mail_recipient( 'gallery', $gallery_id )['email'] ) {
		return 'no_client';
	}
	$result = mankai_portal_obligation_remind_from_cron( 'gallery', $gallery_id );
	return ! empty( $result['emailed'] ) ? 'sent' : (string) ( $result['reason'] ?? 'not_sent' );
}
