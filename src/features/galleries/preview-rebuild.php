<?php
/**
 * Giving photos stored before serve-time watermarks a clean preview, in the background.
 *
 * Until 2026-10 a photo's 1600 px preview (view.jpg) was stamped once, when it was stored, if the
 * gallery's watermark was on and the stamp worked; nothing says which of those files carry a mark.
 * A clean preview.jpg is made from the original the first time one is needed (watermark-serve.php),
 * so no client waits on this. This job does the rest ahead of time: a few photos per run, in blob
 * order, remembering where it stopped, until every photo has been looked at. It never runs inside
 * a page or a save: WP-Cron starts each run, a minute after the last.
 *
 * A photo that can't be read (or a video, which has no photo original) is skipped and keeps what
 * it has. The cursor moves on before each photo is opened, so one that stops the run can't stop
 * the next.
 *
 * Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the job keeps its place: cursor (last blob looked at), done, and the counts so far.
 */
const MANKAI_GALLERY_PREVIEW_REBUILD_OPTION = 'mankai_gallery_preview_rebuild';

/**
 * The WP-Cron event that runs one batch.
 */
const MANKAI_GALLERY_PREVIEW_REBUILD_EVENT = 'mankai_gallery_preview_rebuild_run';

add_action( MANKAI_GALLERY_PREVIEW_REBUILD_EVENT, 'mankai_gallery_preview_rebuild_run' );
add_action( 'admin_init', 'mankai_gallery_preview_rebuild_queue' );
add_action( 'mankai_portal_webhook_cron', 'mankai_gallery_preview_rebuild_queue' );

/**
 * Where the job stands.
 *
 * @return array{cursor:int,done:int,built:int,skipped:int}
 */
function mankai_gallery_preview_rebuild_state() {
	$state = get_option( MANKAI_GALLERY_PREVIEW_REBUILD_OPTION, array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'cursor'  => absint( $state['cursor'] ?? 0 ),
		'done'    => empty( $state['done'] ) ? 0 : 1,
		'built'   => absint( $state['built'] ?? 0 ),
		'skipped' => absint( $state['skipped'] ?? 0 ),
	);
}

/**
 * Queue the next run while photos are left to look at. Does nothing once the job is done or a
 * run is already queued.
 *
 * @return void
 */
function mankai_gallery_preview_rebuild_queue() {
	if ( mankai_gallery_preview_rebuild_state()['done'] || wp_next_scheduled( MANKAI_GALLERY_PREVIEW_REBUILD_EVENT ) ) {
		return;
	}
	wp_schedule_single_event( time() + MINUTE_IN_SECONDS, MANKAI_GALLERY_PREVIEW_REBUILD_EVENT );
}

/**
 * One run: a batch, then the next run is queued. A run that is still going keeps the next one out.
 *
 * @return void
 */
function mankai_gallery_preview_rebuild_run() {
	if ( get_transient( 'mankai_gallery_preview_rebuild_lock' ) ) {
		mankai_gallery_preview_rebuild_queue();
		return;
	}
	set_transient( 'mankai_gallery_preview_rebuild_lock', 1, 2 * MINUTE_IN_SECONDS );
	mankai_gallery_preview_rebuild_batch();
	delete_transient( 'mankai_gallery_preview_rebuild_lock' );
	mankai_gallery_preview_rebuild_queue();
}

/**
 * Look at up to $limit photos, for at most $seconds, from where the last batch stopped, and give
 * each one that lacks it a clean preview made from its original.
 *
 * @param int $limit   Most photos to look at.
 * @param int $seconds Longest the batch may run.
 * @return array{cursor:int,done:int,built:int,skipped:int} Where the job stands afterwards.
 */
function mankai_gallery_preview_rebuild_batch( $limit = 25, $seconds = 20 ) {
	global $wpdb;
	$state = mankai_gallery_preview_rebuild_state();
	if ( $state['done'] || ! function_exists( 'mankai_gallery_blobs_table_exists' ) || ! mankai_gallery_blobs_table_exists() ) {
		return $state;
	}
	$until = microtime( true ) + max( 1, (int) $seconds );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read once per batch.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, gallery_id FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', mankai_gallery_blobs_table(), $state['cursor'], max( 1, (int) $limit ) ), ARRAY_A );
	if ( ! $rows ) {
		$state['done'] = 1;
		update_option( MANKAI_GALLERY_PREVIEW_REBUILD_OPTION, $state, true ); // Finished: kept with the options every page loads anyway, so asking "is it done" costs no query from here on.
		return $state;
	}
	foreach ( $rows as $row ) {
		// The place is kept first: a photo that ends the run is not tried again by the next one.
		$state['cursor'] = absint( $row['id'] );
		update_option( MANKAI_GALLERY_PREVIEW_REBUILD_OPTION, $state, false );
		$built = mankai_gallery_preview_rebuild_one( absint( $row['gallery_id'] ), absint( $row['id'] ) );
		++$state[ $built ? 'built' : 'skipped' ];
		update_option( MANKAI_GALLERY_PREVIEW_REBUILD_OPTION, $state, false );
		if ( microtime( true ) >= $until ) {
			break;
		}
	}
	return $state;
}

/**
 * Give one photo its clean preview when it has none, and drop the preview stored before
 * serve-time watermarks once the clean one is there.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob ID.
 * @return bool Whether a clean preview was made now.
 */
function mankai_gallery_preview_rebuild_one( $gallery_id, $blob_id ) {
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir || ! is_dir( $dir ) || ! function_exists( 'mankai_gallery_ensure_blob_derivatives' ) ) {
		return false;
	}
	$had = is_file( $dir . '/preview.jpg' );
	if ( ! $had ) {
		mankai_gallery_ensure_blob_derivatives( $gallery_id, $blob_id );
		clearstatcache( true, $dir . '/preview.jpg' );
	}
	$has = is_file( $dir . '/preview.jpg' );
	if ( $has && is_file( $dir . '/view.jpg' ) ) {
		wp_delete_file( $dir . '/view.jpg' );
	}
	return $has && ! $had;
}

/**
 * The job's progress in words for the watermark setting, '' once every photo has been looked at.
 *
 * @return string
 */
function mankai_gallery_preview_rebuild_status_text() {
	$state = mankai_gallery_preview_rebuild_state();
	if ( $state['done'] ) {
		return '';
	}
	$looked = $state['built'] + $state['skipped'];
	if ( $looked < 1 ) {
		return __( 'Photos uploaded before this update are getting new previews in the background. Nothing to do: every gallery is already protected.', 'mankai-crm' );
	}
	/* translators: %s: number of photos looked at so far, e.g. "1,240" */
	return sprintf( __( 'Photos uploaded before this update are getting new previews in the background: %s done so far. Every gallery is already protected.', 'mankai-crm' ), number_format_i18n( $looked ) );
}
