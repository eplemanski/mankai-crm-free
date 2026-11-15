<?php
/**
 * Settings > Gallery > Image protection: "Apply package access to N delivered galleries".
 *
 * Galleries delivered before closing dates were set on delivery have none. This opt-in tool gives
 * each delivered gallery with no closing date (unless staff chose No expiry) the date its
 * session's package promises, counted from its delivery day. A gallery that would close sooner
 * than a week from today (its time is up, or nearly) gets a week from today instead, so its client
 * is reminded before it closes. The tool sends no email itself; reminders follow on their own
 * schedule (expiry-cron.php).
 *
 * AJAX mankai_gallery_expiry_backfill (nonce mankai_gallery_expiry, staff only) sets 100 per request and
 * answers how many are left; assets/js/gallery-expiry.js repeats it until none are.
 *
 * Loaded from expiry-hooks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_gallery_expiry_backfill', 'mankai_portal_ajax_gallery_expiry_backfill' );

/**
 * Whether the tool would give this gallery its package's closing date: delivered, nothing saved as
 * its closing date (a value that isn't a date is staff's to replace), staff didn't choose No
 * expiry, and its package sets a number of days.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_portal_gallery_expiry_backfill_applies( $gallery_id ) {
	return 'delivered' === (string) get_post_meta( absint( $gallery_id ), 'mankai_gallery_status', true )
		&& '' === trim( (string) get_post_meta( absint( $gallery_id ), 'mankai_expiry_date', true ) )
		&& 'none' !== mankai_portal_gallery_expiry_source( $gallery_id )
		&& mankai_portal_gallery_package_access_days( $gallery_id ) > 0;
}

/**
 * Delivered galleries the tool would change, oldest first.
 *
 * @param int $limit Most to return.
 * @return int[]
 */
function mankai_portal_gallery_expiry_backfill_candidates( $limit = 100 ) {
	if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- staff tool, IDs only.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- staff tool; delivered galleries with no closing date.
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'delivered',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_expiry_date',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => 'mankai_expiry_date',
						'value' => '',
					),
				),
			),
		)
	);
	$out = array();
	foreach ( $ids as $gallery_id ) {
		if ( count( $out ) >= $limit ) {
			break;
		}
		if ( mankai_portal_gallery_expiry_backfill_applies( (int) $gallery_id ) ) {
			$out[] = (int) $gallery_id;
		}
	}
	return $out;
}

/**
 * How many delivered galleries the tool would change.
 *
 * @return int
 */
function mankai_portal_gallery_expiry_backfill_count() {
	return count( mankai_portal_gallery_expiry_backfill_candidates( 1000 ) );
}

/**
 * The closing date the tool gives a gallery: its package's date, but never sooner than the
 * longest reminder (a week) from today.
 *
 * @param int      $gallery_id Gallery post ID.
 * @param int|null $now        Unix time (tests); null for now.
 * @return string YYYY-MM-DD, or '' when its package sets no limit.
 */
function mankai_portal_gallery_expiry_backfill_date( $gallery_id, $now = null ) {
	$date = mankai_portal_gallery_package_expiry_date( $gallery_id );
	if ( '' === $date ) {
		return '';
	}
	$days  = mankai_portal_gallery_expiry_reminder_days();
	$floor = mankai_portal_gallery_expiry_add_days( mankai_portal_gallery_expiry_today( $now ), $days ? max( $days ) : 0 );
	return $date < $floor ? $floor : $date;
}

/**
 * AJAX (staff): give up to 100 delivered galleries their package's closing date.
 *
 * @return void Sends JSON: done, left, message.
 */
function mankai_portal_ajax_gallery_expiry_backfill() {
	check_ajax_referer( 'mankai_gallery_expiry', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change galleries.', 'mankai-crm' ) ), 403 );
	}
	$done = 0;
	foreach ( mankai_portal_gallery_expiry_backfill_candidates( 100 ) as $gallery_id ) {
		$date = mankai_portal_gallery_expiry_backfill_date( $gallery_id );
		if ( '' !== $date ) {
			mankai_portal_gallery_write_expiry( $gallery_id, $date, 'package' );
			++$done;
		}
	}
	$left = mankai_portal_gallery_expiry_backfill_count();
	wp_send_json_success(
		array(
			'done'    => $done,
			'left'    => $left,
			/* translators: %d: number of galleries still to update */
			'message' => $left ? sprintf( _n( '%d gallery left…', '%d galleries left…', $left, 'mankai-crm' ), $left ) : __( 'Done. Those galleries now close on their package’s date.', 'mankai-crm' ),
		)
	);
}
