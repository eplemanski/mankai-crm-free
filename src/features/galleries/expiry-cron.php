<?php
/**
 * Gallery closing reminders: an email 7 days and 1 day before a delivered gallery closes.
 *
 * Runs on the 3-hourly mankai_portal_webhook_cron at priority 37, after the other lifecycle
 * reminders. For each delivered gallery closing within the reminder window it works out which
 * reminders are due (every reminder day at or above the days left). Only the nearest one is
 * sent and every due one is marked, so a gallery closing tomorrow gets the 1-day reminder and
 * never the 7-day one after it. The marks (`_mankai_gallery_expiry_reminders`: expiry, sent[]) count
 * only for the date they were sent for, so a new closing date re-arms them; the meta watcher in
 * expiry-hooks.php deletes them too. A reminder is marked before it is sent, so an overlapping run
 * can't send it twice, and unmarked again when the send fails, so the next run tries again. One
 * the studio switched off in Emails stays marked: it counts as done rather than being tried every
 * three hours. (Gallery closing still sends when the client opted out of other reminders.)
 *
 * The reminder carries an unsubscribe link (mankai_portal_email_events_unsubscribable), and test
 * sends get a sample closing date.
 *
 * Loaded from expiry-hooks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'mankai_portal_webhook_cron', 'mankai_portal_gallery_expiry_run_reminders', 37 );
add_filter( 'mankai_portal_email_events_unsubscribable', 'mankai_portal_gallery_expiry_unsubscribable' );
add_filter( 'mankai_portal_email_events_test_data', 'mankai_portal_gallery_expiry_email_test_data' );

/**
 * Days before a gallery closes that its client is reminded, largest first.
 *
 * @return int[]
 */
function mankai_portal_gallery_expiry_reminder_days() {
	/**
	 * Days before a gallery closes that its client gets a reminder (0 = its last day).
	 *
	 * @param int[] $days Default 7 and 1.
	 */
	$days = array_map( 'intval', (array) apply_filters( 'mankai_portal_gallery_expiry_reminder_days', array( 7, 1 ) ) );
	$days = array_values(
		array_unique(
			array_filter(
				$days,
				static function ( $day ) {
					return $day >= 0 && $day <= 365;
				}
			)
		)
	);
	rsort( $days );
	return $days;
}

/**
 * The reminder to send now for a closing date, if any.
 *
 * @param string   $expiry Closing date (YYYY-MM-DD).
 * @param int[]    $sent   Reminder days already sent for this date.
 * @param int|null $now    Unix time (tests); null for now.
 * @return array{send:int,mark:int[]}|null The nearest due reminder and every due day, or null.
 */
function mankai_portal_gallery_expiry_reminder_due( $expiry, array $sent, $now = null ) {
	$left = mankai_portal_gallery_expiry_days_left( $expiry, $now );
	if ( null === $left || $left < 0 ) {
		return null;
	}
	$due = array();
	foreach ( mankai_portal_gallery_expiry_reminder_days() as $day ) {
		if ( $left <= $day ) {
			$due[] = $day;
		}
	}
	if ( ! $due || in_array( min( $due ), array_map( 'intval', $sent ), true ) ) {
		return null;
	}
	return array(
		'send' => min( $due ),
		'mark' => $due,
	);
}

/**
 * The reminders already sent for the gallery's current closing date.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $expiry     Current closing date.
 * @return int[]
 */
function mankai_portal_gallery_expiry_reminders_sent( $gallery_id, $expiry ) {
	$meta = get_post_meta( absint( $gallery_id ), '_mankai_gallery_expiry_reminders', true );
	if ( ! is_array( $meta ) || (string) ( $meta['expiry'] ?? '' ) !== (string) $expiry ) {
		return array();
	}
	return array_values( array_map( 'intval', (array) ( $meta['sent'] ?? array() ) ) );
}

/**
 * Record which reminders count as sent for a closing date.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $expiry     Closing date.
 * @param int[]  $sent       Reminder days.
 * @return void
 */
function mankai_portal_gallery_expiry_mark_reminders( $gallery_id, $expiry, array $sent ) {
	update_post_meta(
		absint( $gallery_id ),
		'_mankai_gallery_expiry_reminders',
		array(
			'expiry' => (string) $expiry,
			'sent'   => array_values( array_unique( array_map( 'intval', $sent ) ) ),
		)
	);
}

/**
 * Send one gallery the reminder that is due, if one is.
 *
 * @param int      $gallery_id Gallery post ID.
 * @param int|null $now        Unix time (tests); null for now.
 * @return bool Whether a reminder went out.
 */
function mankai_portal_gallery_expiry_remind( $gallery_id, $now = null ) {
	$gallery_id = absint( $gallery_id );
	$expiry     = mankai_portal_gallery_expiry_sanitize_date( get_post_meta( $gallery_id, 'mankai_expiry_date', true ) );
	if ( '' === $expiry || mankai_portal_gallery_is_expired( $gallery_id, $now ) ) {
		return false;
	}
	$sent = mankai_portal_gallery_expiry_reminders_sent( $gallery_id, $expiry );
	$due  = mankai_portal_gallery_expiry_reminder_due( $expiry, $sent, $now );
	if ( ! $due || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return false;
	}
	$context = mankai_portal_gallery_expiry_email_context( $gallery_id );
	if ( ! $context ) {
		return false;
	}
	mankai_portal_gallery_expiry_mark_reminders( $gallery_id, $expiry, array_merge( $sent, $due['mark'] ) );
	$result = mankai_portal_email_events_send_event( 'gallery_expiry_reminder', $context );
	if ( ! empty( $result['ok'] ) ) {
		/**
		 * The client was emailed that this gallery closes soon.
		 *
		 * @param int    $gallery_id  Gallery post ID.
		 * @param string $expiry_date Closing date, Y-m-d.
		 * @param int    $days_left   Whole days until it closes.
		 */
		do_action( 'mankai_portal_gallery_expiring', $gallery_id, $expiry, (int) mankai_portal_gallery_expiry_days_left( $expiry, $now ) );
		return true;
	}
	if ( empty( $result['skipped'] ) ) {
		mankai_portal_gallery_expiry_mark_reminders( $gallery_id, $expiry, $sent ); // Failed: the next run tries again.
	}
	return false;
}

/**
 * Cron: remind the clients of delivered galleries closing within the reminder window.
 *
 * @param int|null $now Unix time (tests); null for now.
 * @return int Reminders sent.
 */
function mankai_portal_gallery_expiry_run_reminders( $now = null ) {
	$days = mankai_portal_gallery_expiry_reminder_days();
	if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) || ! $days ) {
		return 0;
	}
	$now   = is_numeric( $now ) ? (int) $now : null;
	$today = mankai_portal_gallery_expiry_today( $now );
	$ids   = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- IDs of galleries closing this week.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 3-hourly cron over delivered galleries closing this week.
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'delivered',
				),
				array(
					'key'     => 'mankai_expiry_date',
					'value'   => array( $today, mankai_portal_gallery_expiry_add_days( $today, max( $days ) ) ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);
	$sent  = 0;
	foreach ( $ids as $gallery_id ) {
		$sent += mankai_portal_gallery_expiry_remind( (int) $gallery_id, $now ) ? 1 : 0;
	}
	return $sent;
}

/**
 * The closing reminder carries an unsubscribe link (a nudge, not a record of something done).
 *
 * @param string[] $keys Opt-out event keys.
 * @return string[]
 */
function mankai_portal_gallery_expiry_unsubscribable( $keys ) {
	$keys   = is_array( $keys ) ? $keys : array();
	$keys[] = 'gallery_expiry_reminder';
	return array_values( array_unique( $keys ) );
}

/**
 * Test sends of the expiry emails show a closing date a week from today.
 *
 * @param array<string,mixed> $data Test merge data.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_expiry_email_test_data( $data ) {
	$data = is_array( $data ) ? $data : array();
	if ( empty( $data['expiry_date'] ) ) {
		$data['expiry_date'] = mankai_portal_gallery_expiry_label( mankai_portal_gallery_expiry_add_days( mankai_portal_gallery_expiry_today(), 7 ), true );
	}
	return $data;
}
