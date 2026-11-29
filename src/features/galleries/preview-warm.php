<?php
/**
 * Making a gallery's photo sizes ahead of time, in the background, so a first visit reads files instead of making them.
 *
 * Besides its thumbnail and 1600 px preview (made on upload), a gallery photo is shown in the fit sizes a tile or the
 * viewer asks for (preview-sizes.php) and, while the gallery's watermark is on, in a stamped copy of each
 * (watermark-serve.php). Those used to be made the first time a browser asked for them, inside that request. The first
 * open of a big gallery asked for dozens at once, each request making its copy; on shared hosting that ran the PHP
 * workers out and got the visitor's address blocked by the host (a 114-photo gallery, 2026-11-15).
 *
 * Here they are made after an upload, when a gallery is published or its watermark is switched on, and when the
 * studio's mark changes: from WP-Cron, a few photos per run, one run at a time, never inside a page or a save. A request
 * that still finds a file missing makes it, as before, one request per photo at a time (mankai_gallery_build_once()).
 * The queue keeps each gallery's place (the last photo looked at), so a photo that stops a run is not tried again.
 *
 * Loaded from src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The galleries waiting to be prepared: gallery ID => the last photo (blob ID) looked at.
 */
const MANKAI_GALLERY_PREVIEW_WARM_OPTION = 'mankai_gallery_preview_warm';

/**
 * The WP-Cron event that runs one batch.
 */
const MANKAI_GALLERY_PREVIEW_WARM_EVENT = 'mankai_gallery_preview_warm_run';

/**
 * The widest fit size made ahead of time: a grid tile on a phone, a tablet or a desktop screen up to twice its density
 * asks for this one or a smaller one (preview-sizes.php, mankai_gallery_tile_sizes()).
 */
const MANKAI_GALLERY_PREVIEW_WARM_WIDEST = 800;

add_action( MANKAI_GALLERY_PREVIEW_WARM_EVENT, 'mankai_gallery_preview_warm_run' );
add_action( 'mankai_gallery_ingest_stored', 'mankai_gallery_preview_warm_add' );
add_action( 'mankai_portal_gallery_published', 'mankai_gallery_preview_warm_add' );
add_action( 'added_post_meta', 'mankai_gallery_preview_warm_on_meta', 10, 4 );
add_action( 'updated_post_meta', 'mankai_gallery_preview_warm_on_meta', 10, 4 );
add_action( 'update_option_' . ( defined( 'MANKAI_PORTAL_OPT_WATERMARK' ) ? MANKAI_PORTAL_OPT_WATERMARK : 'mankai_portal_watermark_settings' ), 'mankai_gallery_preview_warm_all' );
add_action( 'admin_init', 'mankai_gallery_preview_warm_seed' );

/**
 * Once, after the update that brought this job: the galleries clients may be looking at now (the 20 newest that are
 * published or delivered) join the queue, so a gallery shared before the update is prepared too. Later galleries
 * join as they are uploaded to and published.
 *
 * @return void
 */
function mankai_gallery_preview_warm_seed() {
	if ( get_option( 'mankai_gallery_preview_warm_seeded' ) ) {
		return;
	}
	update_option( 'mankai_gallery_preview_warm_seeded', 1, true );
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 20,
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once per site.
			'meta_query'     => array(
				array(
					'key'     => 'mankai_gallery_status',
					'value'   => array( 'published', 'delivered' ),
					'compare' => 'IN',
				),
			),
		)
	);
	foreach ( $ids as $gallery_id ) {
		mankai_gallery_preview_warm_add( (int) $gallery_id );
	}
}

/**
 * The queue as stored now: read past this request's cache, so a run that has been going a while sees the galleries an
 * upload added meanwhile.
 *
 * @return array<int,int> Gallery ID => last blob ID looked at.
 */
function mankai_gallery_preview_warm_queue() {
	wp_cache_delete( MANKAI_GALLERY_PREVIEW_WARM_OPTION, 'options' );
	$queue = get_option( MANKAI_GALLERY_PREVIEW_WARM_OPTION, array() );
	$out   = array();
	foreach ( is_array( $queue ) ? $queue : array() as $gallery_id => $cursor ) {
		if ( absint( $gallery_id ) ) {
			$out[ absint( $gallery_id ) ] = absint( $cursor );
		}
	}
	return $out;
}

/**
 * Set one gallery's place in the queue, or take it out (null).
 *
 * @param int      $gallery_id Gallery post ID.
 * @param int|null $cursor     Last blob ID looked at; null when the gallery is done.
 * @return void
 */
function mankai_gallery_preview_warm_set( $gallery_id, $cursor ) {
	$queue = mankai_gallery_preview_warm_queue();
	if ( null === $cursor ) {
		unset( $queue[ absint( $gallery_id ) ] );
	} else {
		$queue[ absint( $gallery_id ) ] = absint( $cursor );
	}
	if ( $queue ) {
		update_option( MANKAI_GALLERY_PREVIEW_WARM_OPTION, $queue, false );
	} else {
		delete_option( MANKAI_GALLERY_PREVIEW_WARM_OPTION );
	}
}

/**
 * Put a gallery in the queue (it keeps its place when it is there already) and make sure a run is coming.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_preview_warm_add( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}
	if ( ! array_key_exists( $gallery_id, mankai_gallery_preview_warm_queue() ) ) {
		mankai_gallery_preview_warm_set( $gallery_id, 0 );
	}
	mankai_gallery_preview_warm_schedule( 20 );
}

/**
 * Queue the next run when none is queued.
 *
 * @param int $delay Seconds from now.
 * @return void
 */
function mankai_gallery_preview_warm_schedule( $delay ) {
	if ( ! wp_next_scheduled( MANKAI_GALLERY_PREVIEW_WARM_EVENT ) ) {
		wp_schedule_single_event( time() + max( 1, (int) $delay ), MANKAI_GALLERY_PREVIEW_WARM_EVENT );
	}
}

/**
 * A gallery's watermark switched on: its stamped copies are needed now.
 *
 * @param int    $meta_id    Meta row ID (unused).
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value New value.
 * @return void
 */
function mankai_gallery_preview_warm_on_meta( $meta_id, $post_id, $meta_key, $meta_value ) {
	unset( $meta_id );
	if ( 'mankai_watermark_enabled' === $meta_key && ! empty( $meta_value ) && MANKAI_PORTAL_GALLERY_CPT === get_post_type( $post_id ) ) {
		mankai_gallery_preview_warm_add( $post_id );
	}
}

/**
 * The studio's mark changed: every published gallery with its watermark on needs new stamped copies.
 *
 * @return void
 */
function mankai_gallery_preview_warm_all() {
	for ( $page = 1; $page <= 50; $page++ ) {
		$ids = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 100,
				'paged'          => $page,
				'orderby'        => 'ID',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once, when the studio saves its watermark.
				'meta_query'     => array(
					array(
						'key'   => 'mankai_watermark_enabled',
						'value' => '1',
					),
					array(
						'key'   => 'mankai_gallery_status',
						'value' => 'published',
					),
				),
			)
		);
		foreach ( $ids as $gallery_id ) {
			mankai_gallery_preview_warm_add( (int) $gallery_id );
		}
		if ( count( $ids ) < 100 ) {
			return;
		}
	}
}

/**
 * One run: a batch, then the next run is queued while galleries are left. A run that is still going keeps the next one
 * out.
 *
 * @return void
 */
function mankai_gallery_preview_warm_run() {
	if ( get_transient( 'mankai_gallery_preview_warm_lock' ) ) {
		mankai_gallery_preview_warm_schedule( 60 );
		return;
	}
	set_transient( 'mankai_gallery_preview_warm_lock', 1, 2 * MINUTE_IN_SECONDS );
	mankai_gallery_preview_warm_batch();
	delete_transient( 'mankai_gallery_preview_warm_lock' );
	if ( mankai_gallery_preview_warm_queue() ) {
		mankai_gallery_preview_warm_schedule( 10 ); // A pause between runs, so the site keeps room for its visitors.
	}
}

/**
 * Prepare photos from the queue, gallery by gallery from where each stopped, for at most $seconds.
 *
 * @param int $seconds Longest the batch may run.
 * @return int How many photos were looked at.
 */
function mankai_gallery_preview_warm_batch( $seconds = 20 ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_gallery_blobs_table_exists' ) || ! mankai_gallery_blobs_table_exists() ) {
		return 0;
	}
	$until  = microtime( true ) + max( 1, (int) $seconds );
	$looked = 0;
	foreach ( mankai_gallery_preview_warm_queue() as $gallery_id => $cursor ) {
		$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : null;
		while ( is_array( $gallery ) && microtime( true ) < $until ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, one row per photo prepared.
			$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE gallery_id = %d AND id > %d ORDER BY id ASC LIMIT 1', mankai_gallery_blobs_table(), $gallery_id, $cursor ) );
			if ( ! $next ) {
				break;
			}
			// The place is kept first: a photo that ends the run is not tried again by the next one.
			$cursor = $next;
			mankai_gallery_preview_warm_set( $gallery_id, $cursor );
			mankai_gallery_preview_warm_photo( $gallery_id, $cursor, $gallery );
			++$looked;
		}
		if ( microtime( true ) >= $until ) {
			break;
		}
		mankai_gallery_preview_warm_set( $gallery_id, null ); // Every photo looked at, or the gallery is gone.
	}
	return $looked;
}

/**
 * Make one photo's sizes: its thumbnail and preview when missing, the fit sizes a grid tile asks for (up to
 * MANKAI_GALLERY_PREVIEW_WARM_WIDEST), and, while the gallery's watermark applies to its clients, the stamped copy of
 * each. What is there and current already is left as it is, so a photo prepared before costs a few file checks.
 *
 * The wider fit sizes (1000 and 1280 px) are left to be made when asked for: the viewer asks for them one photo at a
 * time, and making them for every photo cost about 40% of this job's disk (crm-tester, 56 photos, 2026-11-25).
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param int                 $blob_id    Blob ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return int How many sizes the photo has (0 for a video or a photo that can't be read).
 */
function mankai_gallery_preview_warm_photo( $gallery_id, $blob_id, array $gallery ) {
	$preview = mankai_gallery_clean_preview_path( $gallery_id, $blob_id, 'view' );
	if ( '' === $preview || ! in_array( basename( $preview ), array( 'preview.jpg', 'view.jpg' ), true ) ) {
		return 0; // A video's poster, or nothing that can be read.
	}
	$sizes = array(
		array( 'thumb', mankai_gallery_clean_preview_path( $gallery_id, $blob_id, 'thumb' ) ),
		array( 'view', $preview ),
	);
	foreach ( MANKAI_GALLERY_FIT_WIDTHS as $width ) {
		if ( $width > MANKAI_GALLERY_PREVIEW_WARM_WIDEST ) {
			break;
		}
		$fit = mankai_gallery_fit_clean_path( $preview, $width );
		if ( $fit !== $preview ) {
			$sizes[] = array( 'fit', $fit );
		}
	}
	if ( mankai_gallery_wm_applies( $gallery, true ) ) {
		foreach ( $sizes as $size ) {
			mankai_gallery_wm_preview_for_viewer( $size[1], $size[0], $gallery_id, $blob_id, $gallery, true );
		}
	}
	return count( $sizes );
}
