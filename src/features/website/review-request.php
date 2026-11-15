<?php
/**
 * The review request email: where its button goes, and the cron that sends it.
 *
 * The button used to go to the site's home page. mankai_review_request_url()
 * sends the client where they can review, as the portal offers it
 * (mankai_testimonial_incentive_portal_surface()): the review form on their
 * session page (the portal link plus `?review=1`, which opens the dialog;
 * assets/js/portal-testimonial-review.js), else the studio's Google review
 * link. When both are offered the form comes first, and its thank-you screen
 * shows the Google link. A client who already reviewed gets no email.
 *
 * The cron (mankai_review_request_run(), every webhook tick) used to take 50
 * delivered galleries in no order and leave the ones it skipped in the queue,
 * so old galleries could keep newer ones out for good. It now takes the
 * oldest due galleries first, only within MANKAI_REVIEW_REQUEST_WINDOW_DAYS of the
 * send day (the studio sets it on Settings > Testimonials > Google review,
 * "Send N days after delivery": `review_email_days` in the incentive settings,
 * 1 to 60, default 7), so a gallery outside that window is never picked and
 * comes back if the send day moves. Only a request whose email went, a client
 * who already reviewed and one who can't be emailed (opted out) are final
 * (`_mankai_review_request_sent`, `_mankai_review_request_skipped`). A gallery with no
 * client yet, nothing to link to yet (the shoot isn't done), or an email the
 * mail server refused is looked at again the next day
 * (`_mankai_review_request_retry`) until its window closes, so it never blocks
 * the others either. While the email is switched off nothing is looked at.
 *
 * A gallery can be delivered while its session still says Booked, and the
 * Google link was offered whatever the session's state, so clients got a
 * review request before their shoot. A gallery with a session now waits until
 * that session is done and past (review-eligibility.php), looked at again
 * daily inside its window like any other gallery that isn't ready.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/review-eligibility.php';

const MANKAI_REVIEW_REQUEST_DEFAULT_DAYS = 7;
const MANKAI_REVIEW_REQUEST_WINDOW_DAYS  = 30;
const MANKAI_REVIEW_REQUEST_RETRY_HOURS  = 24;

add_action( 'mankai_portal_webhook_cron', 'mankai_review_request_run', 35 );

/**
 * A "Send N days after delivery" value, kept between 1 and 60 (7 when it is
 * not a number).
 *
 * @param mixed $raw Posted or stored value.
 * @return int
 */
function mankai_review_request_sanitize_days( $raw ) {
	if ( ! is_numeric( $raw ) ) {
		return MANKAI_REVIEW_REQUEST_DEFAULT_DAYS;
	}
	return max( 1, min( 60, (int) $raw ) );
}

/**
 * Where a client can review a session, for the review request email: the
 * review form on their session page, else the Google review link. $fallback
 * when neither applies (already reviewed, nothing offered, no client).
 *
 * @param int    $session_id Session post ID (0, or any other post, for no session).
 * @param int    $client_id  The client's user ID.
 * @param string $fallback   What to return when there is nothing to link to.
 * @return string
 */
function mankai_review_request_url( $session_id, $client_id, $fallback = '' ) {
	$url = mankai_review_request_destination( $session_id, $client_id )['url'];
	return '' !== $url ? $url : (string) $fallback;
}

/**
 * The review link for a session and client, and whether the client already
 * reviewed (then there is none, for good).
 *
 * @param int $session_id Session post ID (0, or any other post, for no session).
 * @param int $client_id  The client's user ID.
 * @return array{url:string,reviewed:bool}
 */
function mankai_review_request_destination( $session_id, $client_id ) {
	$session_id = absint( $session_id );
	$client_id  = absint( $client_id );
	$none       = array(
		'url'      => '',
		'reviewed' => false,
	);
	if ( ! $client_id || ! function_exists( 'mankai_testimonial_incentive_portal_surface' ) ) {
		return $none;
	}
	if ( $session_id && get_post_type( $session_id ) !== ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' ) ) {
		$session_id = 0; // An invoice or a quote email has no session form to open.
	}
	$surface = $session_id ? mankai_testimonial_incentive_portal_surface( $session_id, $client_id ) : array();
	$mode    = sanitize_key( (string) ( $surface['mode'] ?? '' ) );
	if ( 'form' === $mode ) {
		$none['url'] = (string) add_query_arg( 'review', '1', mankai_portal_get_view_project_url( $session_id ) );
		return $none;
	}
	if ( in_array( $mode, array( 'thanks', 'once' ), true ) ) {
		$none['reviewed'] = true;
		return $none;
	}
	$none['url'] = (string) mankai_testimonial_incentive_google_review_url();
	return $none;
}

/**
 * ` data-cp-tm-autoopen="1"` for the review dialog of the session a review
 * link asked for (?session_id=<id>&review=1), else ''. The server decides:
 * the page may show another session (the Overview shows the viewer's first
 * slide when the asked-for one isn't theirs), and its script rewrites
 * session_id to the slide it shows before the dialog script runs.
 *
 * @param int $session_id The dialog's session.
 * @return string
 */
function mankai_review_request_autoopen_attr( $session_id ) {
	$asked  = isset( $_GET['session_id'] ) ? absint( wp_unslash( $_GET['session_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which dialog a review link opens.
	$review = isset( $_GET['review'] ) ? sanitize_key( wp_unslash( $_GET['review'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which dialog a review link opens.
	return ( '1' === $review && $asked > 0 && absint( $session_id ) === $asked ) ? ' data-cp-tm-autoopen="1"' : '';
}

/**
 * The review link a test email shows: a sample session's review form, else
 * the Google review link, else the home page.
 *
 * @return string
 */
function mankai_review_request_sample_url() {
	$settings = mankai_testimonial_incentive_settings();
	if ( ! empty( $settings['enabled'] ) ) {
		return (string) add_query_arg( 'review', '1', mankai_portal_get_view_session_url( 123 ) );
	}
	$google = mankai_testimonial_incentive_google_review_url( $settings );
	return '' !== $google ? $google : home_url( '/' );
}

/**
 * Send the review requests that are due. Runs on every webhook tick.
 *
 * @param int|string $now Unix time to run as (tests); the cron passes nothing.
 * @return void
 */
function mankai_review_request_run( $now = '' ) {
	if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) || ! function_exists( 'mankai_portal_email_events_trigger' ) ) {
		return;
	}
	$settings = mankai_testimonial_incentive_settings();
	if ( empty( $settings['enabled'] ) && '' === mankai_testimonial_incentive_google_review_url( $settings ) ) {
		return; // Nothing to link to: leave the galleries for when there is.
	}
	if ( function_exists( 'mankai_portal_email_events_get_event_config' ) && empty( mankai_portal_email_events_get_event_config( 'review_request' )['enabled'] ) ) {
		return; // The email is switched off: leave the galleries for when it is on.
	}

	$now    = is_numeric( $now ) ? (int) $now : time();
	$days   = mankai_review_request_sanitize_days( $settings['review_email_days'] ?? MANKAI_REVIEW_REQUEST_DEFAULT_DAYS );
	$due    = wp_date( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
	$oldest = wp_date( 'Y-m-d H:i:s', $now - ( $days + MANKAI_REVIEW_REQUEST_WINDOW_DAYS ) * DAY_IN_SECONDS );

	foreach ( mankai_review_request_due_galleries( $oldest, $due, wp_date( 'Y-m-d H:i:s', $now ) ) as $gallery_id ) {
		mankai_review_request_handle_gallery( absint( $gallery_id ), $now );
	}
}

/**
 * Delivered galleries due a review request, the oldest delivery first: at
 * most 50 a run, delivered inside the window, never one that was sent or
 * whose client already reviewed, and not one waiting for its next look.
 *
 * @param string $oldest Earliest delivery time still sent (site time, Y-m-d H:i:s).
 * @param string $due    Latest delivery time that is due (site time).
 * @param string $now    Now (site time): a gallery waiting until later is left out.
 * @return int[]
 */
function mankai_review_request_due_galleries( $oldest, $due, $now ) {
	return get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- delivered galleries inside a 30-day window only, 50 a run, oldest first; the markers take handled ones out.
			'meta_query'     => array(
				'relation'  => 'AND',
				'delivered' => array(
					'key'     => 'mankai_delivered_at',
					'value'   => array( (string) $oldest, (string) $due ),
					'compare' => 'BETWEEN',
					'type'    => 'DATETIME',
				),
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'delivered',
				),
				array(
					'key'     => '_mankai_review_request_sent',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_mankai_review_request_skipped',
					'compare' => 'NOT EXISTS',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_mankai_review_request_retry',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_mankai_review_request_retry',
						'value'   => (string) $now,
						'compare' => '<=',
						'type'    => 'DATETIME',
					),
				),
			),
			'orderby'        => array(
				'delivered' => 'ASC',
				'ID'        => 'ASC',
			),
		)
	);
}

/**
 * Send one gallery's review request, or note why it gets none: for good when
 * its client already reviewed, else until the next day's look.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $now        Unix time of this run.
 * @return string What happened: sent, session_sent, reviewed, no_client, session_not_ready,
 *                no_review_link, send_failed (tried again tomorrow) or not_emailed.
 */
function mankai_review_request_handle_gallery( $gallery_id, $now ) {
	$session_id = absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	$client_id  = absint( get_post_meta( $gallery_id, 'mankai_client_user_id', true ) );
	if ( ! $client_id && $session_id ) {
		$client_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	}
	$user = $client_id ? get_userdata( $client_id ) : false;
	if ( ! $user || ! is_email( (string) $user->user_email ) ) {
		return mankai_review_request_retry( $gallery_id, 'no_client', $now );
	}
	$block = $session_id ? mankai_portal_review_session_block( $session_id, $now ) : mankai_portal_review_sessionless_block( $client_id, $now );
	if ( 'already_asked' === $block ) {
		update_post_meta( $gallery_id, '_mankai_review_request_sent', current_time( 'mysql' ) );
		return 'session_sent';
	}
	if ( 'reviewed' === $block ) {
		update_post_meta( $gallery_id, '_mankai_review_request_skipped', 'reviewed' );
		return 'reviewed';
	}
	if ( '' !== $block ) {
		return mankai_review_request_retry( $gallery_id, 'session_not_ready', $now );
	}

	$destination = mankai_review_request_destination( $session_id, $client_id );
	$review_url  = $destination['url'];
	if ( $destination['reviewed'] ) {
		update_post_meta( $gallery_id, '_mankai_review_request_skipped', 'reviewed' );
		return 'reviewed';
	}
	if ( '' === $review_url ) {
		return mankai_review_request_retry( $gallery_id, 'no_review_link', $now );
	}

	$result = mankai_portal_email_events_trigger(
		'review_request',
		array(
			'project_id'          => $session_id ? $session_id : $gallery_id,
			'_override_recipient' => $user->user_email,
			'client_name'         => $user->first_name ? $user->first_name : $user->display_name,
			'client_email'        => $user->user_email,
			'project_name'        => $session_id ? get_the_title( $session_id ) : get_the_title( $gallery_id ),
			'gallery_title'       => get_the_title( $gallery_id ),
			'review_url'          => $review_url,
		)
	);
	if ( empty( $result['ok'] ) ) {
		return mankai_review_request_not_sent( $gallery_id, $result, $now );
	}
	update_post_meta( $gallery_id, '_mankai_review_request_sent', current_time( 'mysql' ) );
	if ( $session_id ) {
		update_post_meta( $session_id, '_mankai_review_request_sent', current_time( 'mysql' ) );
	}
	return 'sent';
}

/**
 * Leave a gallery for the next day's look: it has no client yet, its session
 * isn't done and past yet, or there is nothing to link to yet. Its window
 * still closes as usual.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $reason     no_client, session_not_ready, no_review_link or send_failed.
 * @param int    $now        Unix time of this run.
 * @return string The reason.
 */
function mankai_review_request_retry( $gallery_id, $reason, $now ) {
	update_post_meta( $gallery_id, '_mankai_review_request_retry', wp_date( 'Y-m-d H:i:s', $now + MANKAI_REVIEW_REQUEST_RETRY_HOURS * HOUR_IN_SECONDS ) );
	return $reason;
}

/**
 * A review request whose email didn't go. A mail error is tried again the next day, inside the
 * window as usual. Anything else (the client opted out, ...) won't change by trying again, so it
 * is final (`_mankai_review_request_skipped` = not_emailed) and the gallery stops coming back.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $result     The mankai_portal_email_events_trigger() result.
 * @param int                 $now        Unix time of this run.
 * @return string send_failed or not_emailed.
 */
function mankai_review_request_not_sent( $gallery_id, $result, $now ) {
	if ( ! empty( $result['retryable'] ) ) {
		return mankai_review_request_retry( $gallery_id, 'send_failed', $now );
	}
	update_post_meta( $gallery_id, '_mankai_review_request_skipped', 'not_emailed' );
	return 'not_emailed';
}
