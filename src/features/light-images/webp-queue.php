<?php
/**
 * Making the WebP copies in the background (webp.php does the making).
 *
 * A new upload's copies are queued as WordPress finishes them and made by a WP-Cron event about half a minute later,
 * never inside the upload. Photos already in the library are done a few at a time, newest first, a run a minute after
 * the last, remembering where it stopped. One runner at a time (a lock), a time limit per run, and the place is kept
 * before each photo is opened so one that stops a run cannot stop the next. Nothing runs when the server's image
 * editor cannot write WebP: the check is made again a day later.
 *
 * Loaded from light-images.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the job keeps its place: cursor (the last attachment looked at, going down), done, and the counts so far.
 */
const MANKAI_LIGHT_WEBP_BACKFILL_OPTION = 'mankai_light_images_webp_backfill';

/**
 * The WP-Cron event that runs one batch over the photos already in the library.
 */
const MANKAI_LIGHT_WEBP_BACKFILL_EVENT = 'mankai_light_images_webp_backfill_run';

/**
 * The WP-Cron event that makes one new photo's copies; its argument is the attachment ID.
 */
const MANKAI_LIGHT_WEBP_PHOTO_EVENT = 'mankai_light_images_webp_photo';

add_filter( 'wp_generate_attachment_metadata', 'mankai_light_webp_on_new_copies', 30, 2 );
add_action( MANKAI_LIGHT_WEBP_PHOTO_EVENT, 'mankai_light_webp_run_photo' );
add_action( MANKAI_LIGHT_WEBP_BACKFILL_EVENT, 'mankai_light_webp_backfill_run' );
add_action( 'admin_init', 'mankai_light_webp_backfill_queue' );
add_action( 'mankai_portal_webhook_cron', 'mankai_light_webp_backfill_queue' );

/**
 * Whether a run holds the lock.
 *
 * @return bool
 */
function mankai_light_webp_locked() {
	return (bool) get_transient( 'mankai_light_images_webp_lock' );
}

/**
 * Queue the making of one photo's copies, unless it is queued already.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $delay         Seconds from now.
 * @return void
 */
function mankai_light_webp_queue_photo( $attachment_id, $delay = 30 ) {
	$args = array( absint( $attachment_id ) );
	if ( $args[0] && ! wp_next_scheduled( MANKAI_LIGHT_WEBP_PHOTO_EVENT, $args ) ) {
		wp_schedule_single_event( time() + max( 1, (int) $delay ), MANKAI_LIGHT_WEBP_PHOTO_EVENT, $args );
	}
}

/**
 * The event for one new photo: make its copies, or try again in a minute when another run holds the lock.
 *
 * @param int $attachment_id Attachment ID.
 * @return void
 */
function mankai_light_webp_run_photo( $attachment_id ) {
	if ( ! mankai_light_webp_enabled() ) {
		return;
	}
	if ( mankai_light_webp_locked() ) {
		mankai_light_webp_queue_photo( $attachment_id, MINUTE_IN_SECONDS );
		return;
	}
	set_transient( 'mankai_light_images_webp_lock', 1, 2 * MINUTE_IN_SECONDS );
	mankai_light_webp_make( $attachment_id );
	delete_transient( 'mankai_light_images_webp_lock' );
}

/**
 * Where the backfill stands.
 *
 * @return array{cursor:int,done:int,photos:int,files:int,jpeg:int,webp:int}
 */
function mankai_light_webp_backfill_state() {
	$state = get_option( MANKAI_LIGHT_WEBP_BACKFILL_OPTION, array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'cursor' => absint( $state['cursor'] ?? 0 ),
		'done'   => empty( $state['done'] ) ? 0 : 1,
		'photos' => absint( $state['photos'] ?? 0 ),
		'files'  => absint( $state['files'] ?? 0 ),
		'jpeg'   => absint( $state['jpeg'] ?? 0 ),
		'webp'   => absint( $state['webp'] ?? 0 ),
	);
}

/**
 * Queue the next backfill run while photos are left. Does nothing once the job is done, while a run is queued, or
 * when the feature is off.
 *
 * @param int $delay Seconds from now.
 * @return void
 */
function mankai_light_webp_backfill_queue( $delay = MINUTE_IN_SECONDS ) {
	if ( mankai_light_webp_backfill_state()['done'] || wp_next_scheduled( MANKAI_LIGHT_WEBP_BACKFILL_EVENT ) || ! mankai_light_webp_enabled() ) {
		return;
	}
	wp_schedule_single_event( time() + max( 1, (int) $delay ), MANKAI_LIGHT_WEBP_BACKFILL_EVENT );
}

/**
 * One backfill run: a batch, then the next run is queued. A run that is still going keeps the next one out; a server
 * whose image editor cannot write WebP is asked again in a day.
 *
 * @return void
 */
function mankai_light_webp_backfill_run() {
	if ( ! mankai_light_webp_enabled() ) {
		return;
	}
	if ( ! mankai_light_webp_supported() ) {
		mankai_light_webp_backfill_queue( DAY_IN_SECONDS );
		return;
	}
	if ( mankai_light_webp_locked() ) {
		mankai_light_webp_backfill_queue();
		return;
	}
	set_transient( 'mankai_light_images_webp_lock', 1, 2 * MINUTE_IN_SECONDS );
	mankai_light_webp_backfill_batch();
	delete_transient( 'mankai_light_images_webp_lock' );
	mankai_light_webp_backfill_queue();
}

/**
 * Make the copies of up to $limit JPEG photos, for at most $seconds, going down from where the last batch stopped.
 *
 * @param int $limit   Most photos to do.
 * @param int $seconds Longest the batch may run (a photo that has begun is finished).
 * @return array{cursor:int,done:int,photos:int,files:int,jpeg:int,webp:int} Where the job stands afterwards.
 */
function mankai_light_webp_backfill_batch( $limit = 5, $seconds = 8 ) {
	global $wpdb;
	$state = mankai_light_webp_backfill_state();
	if ( $state['done'] || ! mankai_light_webp_enabled() ) {
		return $state;
	}
	$until = microtime( true ) + max( 1, (int) $seconds );
	$below = $state['cursor'] > 0 ? $state['cursor'] : PHP_INT_MAX;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one ID page per batch, read once.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/pjpeg','image/heic','image/heif') AND ID < %d ORDER BY ID DESC LIMIT %d", $below, max( 1, (int) $limit ) ) );
	if ( ! $ids ) {
		$state['done'] = 1;
		update_option( MANKAI_LIGHT_WEBP_BACKFILL_OPTION, $state, true ); // Finished: kept with the options every page loads anyway, so asking "is it done" costs no query from here on.
		return $state;
	}
	foreach ( $ids as $id ) {
		// The place is kept first: a photo that ends the run is not tried again by the next one.
		$state['cursor'] = absint( $id );
		update_option( MANKAI_LIGHT_WEBP_BACKFILL_OPTION, $state, false );
		$made = mankai_light_webp_record( $id ) ? array(
			'files' => 0,
			'jpeg'  => 0,
			'webp'  => 0,
		) : mankai_light_webp_make( absint( $id ) ); // A photo already looked at (by its own event) is not done twice.
		++$state['photos'];
		$state['files'] += $made['files'];
		$state['jpeg']  += $made['jpeg'];
		$state['webp']  += $made['webp'];
		update_option( MANKAI_LIGHT_WEBP_BACKFILL_OPTION, $state, false );
		if ( microtime( true ) >= $until ) {
			break;
		}
	}
	return $state;
}
