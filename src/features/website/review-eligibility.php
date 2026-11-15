<?php
/**
 * When a review or rating request may go out: the one rule every path uses.
 *
 * A request asks a client how their session went, so it only makes sense once
 * the session really happened: its status says the work is done (Shoot
 * completed or Delivered, mankai_testimonial_incentive_session_is_ready()) and its
 * date is before today. Booked, payment pending, cancelled and no-show
 * sessions never get one, and neither does a session without a date. A
 * session gets one ask: the review request or the rating, whichever goes
 * first. Never to a client who already left a review, and anything queued or
 * delayed is checked again at send time.
 *
 * The paths: the review request cron (review-request.php), any review_request
 * email the email events send, a workflow's Send email included
 * (mankai_portal_review_gate_live_recipient()), and the conversation rating
 * (src/features/conversations/csat.php, mankai_portal_review_client_block()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PORTAL_REVIEW_SENT_META = '_mankai_review_request_sent';
const MANKAI_PORTAL_RATING_SENT_META = '_mankai_rating_request_sent';

add_filter( 'mankai_portal_email_events_live_recipient', 'mankai_portal_review_gate_live_recipient', 10, 2 );
add_action( 'mankai_portal_email_event_send_result', 'mankai_portal_review_note_sent', 10, 4 );

/**
 * Why a session can't get a request now, or '' when it can.
 *
 * @param int    $session_id Session post ID.
 * @param int    $now        Unix time to judge "before today" by (0 = now).
 * @param string $sent_meta  The marker this request would set; any marker means the one-ask check runs ('' skips it).
 * @return string '' | no_session | not_done | not_past | already_asked | reviewed
 */
function mankai_portal_review_session_block( $session_id, $now = 0, $sent_meta = MANKAI_PORTAL_REVIEW_SENT_META ) {
	$session_id = absint( $session_id );
	$cpt        = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( $session_id < 1 || get_post_type( $session_id ) !== $cpt || 'publish' !== get_post_status( $session_id ) ) {
		return 'no_session';
	}
	if ( ! function_exists( 'mankai_testimonial_incentive_session_is_ready' ) || ! mankai_testimonial_incentive_session_is_ready( $session_id ) ) {
		return 'not_done';
	}
	$date = substr( (string) get_post_meta( $session_id, 'mankai_session_date', true ), 0, 10 );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date >= wp_date( 'Y-m-d', $now ? (int) $now : time() ) ) {
		return 'not_past';
	}
	if ( '' !== $sent_meta && mankai_portal_review_session_asked( $session_id ) ) {
		return 'already_asked';
	}
	$client_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	if ( $client_id && mankai_portal_review_client_reviewed( $client_id, $session_id ) ) {
		return 'reviewed';
	}
	return '';
}

/**
 * Whether the session already had its one ask: a review request or a rating
 * request, whichever went first.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_review_session_asked( $session_id ) {
	return (bool) get_post_meta( $session_id, MANKAI_PORTAL_REVIEW_SENT_META, true )
		|| (bool) get_post_meta( $session_id, MANKAI_PORTAL_RATING_SENT_META, true );
}

/**
 * Whether the client already left a review: for this session, or any session
 * when the studio takes one review per client.
 *
 * @param int $client_id  Client user ID.
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_review_client_reviewed( $client_id, $session_id ) {
	if ( ! function_exists( 'mankai_testimonial_incentive_find_for_client' ) ) {
		return false;
	}
	if ( mankai_testimonial_incentive_find_for_client( $client_id, $session_id ) > 0 ) {
		return true;
	}
	return ! empty( mankai_review_request_destination( $session_id, $client_id )['reviewed'] );
}

/**
 * The session a conversation rating is about, or why the client gets none.
 *
 * A client's messages are one thread for good, so the rating is tied to their
 * latest session that is done and past. None while any of their sessions,
 * other than a cancelled or no-show one, is not done and past (booked, waiting
 * on payment, or dated ahead), none without a finished session, and once per
 * finished session.
 *
 * @param int $client_id Client user ID.
 * @param int $now       Unix time (0 = now).
 * @return array{session_id:int,block:string}
 */
function mankai_portal_review_client_block( $client_id, $now = 0 ) {
	$out       = array(
		'session_id' => 0,
		'block'      => 'no_session',
	);
	$client_id = absint( $client_id );
	if ( $client_id < 1 || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return $out;
	}
	$sessions = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one client's sessions, ids only.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one client's sessions, when a rating is due.
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => (string) $client_id,
				),
			),
		)
	);
	$latest   = array( '', 0 );
	foreach ( (array) $sessions as $session_id ) {
		$session_id = absint( $session_id );
		$block      = mankai_portal_review_session_block( $session_id, $now, '' );
		if ( in_array( $block, array( 'not_done', 'not_past' ), true ) && ! mankai_portal_review_session_closed( $session_id ) ) {
			$out['block'] = 'not_done';
			return $out;
		}
		$date = substr( (string) get_post_meta( $session_id, 'mankai_session_date', true ), 0, 10 );
		if ( in_array( $block, array( '', 'reviewed' ), true ) && $date > $latest[0] ) {
			$latest = array( $date, $session_id );
		}
	}
	if ( $latest[1] < 1 ) {
		return $out;
	}
	$out['session_id'] = $latest[1];
	$out['block']      = mankai_portal_review_session_block( $latest[1], $now, MANKAI_PORTAL_RATING_SENT_META );
	return $out;
}

/**
 * Whether a session ended without happening (cancelled, no-show): it neither
 * holds a request back nor gets one.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_review_session_closed( $session_id ) {
	$raw  = (string) get_post_meta( absint( $session_id ), 'mankai_session_status', true );
	$slug = function_exists( 'mankai_portal_session_status_display_slug' ) ? mankai_portal_session_status_display_slug( $raw ) : sanitize_key( $raw );
	return in_array( $slug, array( 'cancelled', 'no_show' ), true );
}

/**
 * The session an email's context is about, or 0.
 *
 * @param array<string,mixed> $context Send context.
 * @return int
 */
function mankai_portal_review_context_session( array $context ) {
	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	foreach ( array( 'session_id', 'project_id', 'entity_id' ) as $key ) {
		$id = absint( $context[ $key ] ?? 0 );
		if ( $id && get_post_type( $id ) === $cpt ) {
			return $id;
		}
	}
	return 0;
}

/**
 * A review request about no session (a gallery delivered on its own, a workflow
 * on the client): held while any of the client's sessions is still to happen,
 * and never after they reviewed. A client with no sessions at all is asked.
 *
 * @param int $client_id Client user ID (0 = unknown, not held).
 * @param int $now       Unix time (0 = now).
 * @return string not_done | reviewed | ''.
 */
function mankai_portal_review_sessionless_block( $client_id, $now = 0 ) {
	if ( absint( $client_id ) < 1 ) {
		return '';
	}
	$block = mankai_portal_review_client_block( $client_id, $now )['block'];
	return in_array( $block, array( 'not_done', 'reviewed' ), true ) ? $block : '';
}

/**
 * Hold back a review_request email whose session isn't ready for one, however
 * it was sent (the cron, a workflow's Send email, a retry). One with no session
 * in its context goes by the client's sessions.
 *
 * @param string|array<string,mixed> $recipient Address, or a result that already stops the send.
 * @param array<string,mixed>        $context   Send context, with event_key.
 * @return string|array<string,mixed>
 */
function mankai_portal_review_gate_live_recipient( $recipient, $context ) {
	$context = is_array( $context ) ? $context : array();
	if ( is_array( $recipient ) || 'review_request' !== ( $context['event_key'] ?? '' ) ) {
		return $recipient;
	}
	$session_id = mankai_portal_review_context_session( $context );
	$block      = $session_id
		? mankai_portal_review_session_block( $session_id )
		: mankai_portal_review_sessionless_block( absint( $context['client_user_id'] ?? 0 ) );
	if ( '' === $block ) {
		return $recipient;
	}
	return array(
		'ok'      => false,
		'skipped' => true,
		'block'   => $block,
		/* translators: %s: reason code, e.g. not_done */
		'message' => sprintf( __( 'Review request not sent: the session is not ready for one (%s).', 'mankai-crm' ), $block ),
	);
}

/**
 * Mark a session once its review request went, whoever sent it.
 *
 * @param string              $event_key Email event key.
 * @param array<string,mixed> $result    Send result.
 * @param array<string,mixed> $context   Send context.
 * @param bool                $is_test   Test send.
 * @return void
 */
function mankai_portal_review_note_sent( $event_key, $result, $context, $is_test = false ) {
	if ( $is_test || 'review_request' !== $event_key || empty( $result['ok'] ) || ! is_array( $context ) ) {
		return;
	}
	$session_id = mankai_portal_review_context_session( $context );
	if ( $session_id ) {
		update_post_meta( $session_id, MANKAI_PORTAL_REVIEW_SENT_META, current_time( 'mysql' ) );
	}
}
