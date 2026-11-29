<?php
/**
 * Making the photos already in the media library lighter, in the background.
 *
 * New uploads lose their copies' camera data as WordPress makes them (light-images.php). This job does the photos
 * uploaded before: newest first, a batch per run, remembering where it stopped, until every JPEG has been looked at.
 * It never runs inside a page or a save: WP-Cron starts each run, a minute after the last, and a run stops after
 * ten seconds. The place is kept before each photo is opened, so one that stops a run can't stop the next.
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
const MANKAI_LIGHT_IMAGES_BACKFILL_OPTION = 'mankai_light_images_backfill';

/**
 * The WP-Cron event that runs one batch.
 */
const MANKAI_LIGHT_IMAGES_BACKFILL_EVENT = 'mankai_light_images_backfill_run';

add_action( MANKAI_LIGHT_IMAGES_BACKFILL_EVENT, 'mankai_light_images_backfill_run' );
add_action( 'admin_init', 'mankai_light_images_backfill_queue' );
add_action( 'mankai_portal_webhook_cron', 'mankai_light_images_backfill_queue' );

/**
 * Where the job stands.
 *
 * @return array{cursor:int,done:int,photos:int,files:int,bytes:int}
 */
function mankai_light_images_backfill_state() {
	$state = get_option( MANKAI_LIGHT_IMAGES_BACKFILL_OPTION, array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'cursor' => absint( $state['cursor'] ?? 0 ),
		'done'   => empty( $state['done'] ) ? 0 : 1,
		'photos' => absint( $state['photos'] ?? 0 ),
		'files'  => absint( $state['files'] ?? 0 ),
		'bytes'  => absint( $state['bytes'] ?? 0 ),
	);
}

/**
 * Queue the next run while photos are left to look at. Does nothing once the job is done, while a run is queued, or
 * when the studio keeps camera data in its copies.
 *
 * @return void
 */
function mankai_light_images_backfill_queue() {
	if ( mankai_light_images_backfill_state()['done'] || ! mankai_light_images_enabled() || wp_next_scheduled( MANKAI_LIGHT_IMAGES_BACKFILL_EVENT ) ) {
		return;
	}
	wp_schedule_single_event( time() + MINUTE_IN_SECONDS, MANKAI_LIGHT_IMAGES_BACKFILL_EVENT );
}

/**
 * One run: a batch, then the next run is queued. A run that is still going keeps the next one out.
 *
 * @return void
 */
function mankai_light_images_backfill_run() {
	if ( get_transient( 'mankai_light_images_backfill_lock' ) ) {
		mankai_light_images_backfill_queue();
		return;
	}
	set_transient( 'mankai_light_images_backfill_lock', 1, 2 * MINUTE_IN_SECONDS );
	mankai_light_images_backfill_batch();
	delete_transient( 'mankai_light_images_backfill_lock' );
	mankai_light_images_backfill_queue();
}

/**
 * Look at up to $limit JPEG photos, for at most $seconds, going down from where the last batch stopped, and drop the
 * camera data from their smaller copies.
 *
 * @param int $limit   Most photos to look at.
 * @param int $seconds Longest the batch may run.
 * @return array{cursor:int,done:int,photos:int,files:int,bytes:int} Where the job stands afterwards.
 */
function mankai_light_images_backfill_batch( $limit = 40, $seconds = 10 ) {
	global $wpdb;
	$state = mankai_light_images_backfill_state();
	if ( $state['done'] || ! mankai_light_images_enabled() ) {
		return $state;
	}
	$until = microtime( true ) + max( 1, (int) $seconds );
	$below = $state['cursor'] > 0 ? $state['cursor'] : PHP_INT_MAX;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one ID page per batch, read once.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/pjpeg','image/heic','image/heif') AND ID < %d ORDER BY ID DESC LIMIT %d", $below, max( 1, (int) $limit ) ) );
	if ( ! $ids ) {
		$state['done'] = 1;
		update_option( MANKAI_LIGHT_IMAGES_BACKFILL_OPTION, $state, true ); // Finished: kept with the options every page loads anyway, so asking "is it done" costs no query from here on.
		return $state;
	}
	foreach ( $ids as $id ) {
		// The place is kept first: a photo that ends the run is not tried again by the next one.
		$state['cursor'] = absint( $id );
		update_option( MANKAI_LIGHT_IMAGES_BACKFILL_OPTION, $state, false );
		$saved = mankai_light_images_drop_camera_data( absint( $id ) );
		++$state['photos'];
		$state['files'] += $saved['files'];
		$state['bytes'] += $saved['bytes'];
		update_option( MANKAI_LIGHT_IMAGES_BACKFILL_OPTION, $state, false );
		if ( microtime( true ) >= $until ) {
			break;
		}
	}
	return $state;
}
