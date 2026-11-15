<?php
/**
 * Files: counting private storage into the index (index-table.php) and keeping it current.
 *
 * A whole count goes folder by folder in short slices, so a big studio never holds a page up: the page that
 * starts it does the first slice, then the page's script and one-off cron events finish it. Between whole
 * counts the index follows the disk five ways:
 *   1. a gallery that just took an upload is marked, and counted again on the next look (mankai_gallery_ingest_stored);
 *   2. a gallery that is deleted loses its rows in the same request, and one whose held photos are deleted
 *      (in the gallery, or by themselves) is marked and counted again on the next look, before anything is
 *      shown (mankai_portal_storage_on_post_deleted(), mankai_portal_storage_on_held_changed());
 *   3. each look at Files compares every folder's modified time with the one it was counted at and counts again
 *      the folders that changed, are new or are gone (mankai_portal_storage_quick_check(), at most once a minute;
 *      a mark from 1 or 2 lifts that minute);
 *   4. a whole count runs when the last one is more than a day old (on mankai_portal_webhook_cron);
 *   5. "Count again" on the page.
 * Every screen says when the files were last counted (the `counted` time of mankai_portal_storage_scan_state()).
 *
 * Reads the disk through index-rows.php and index-rows-uploads.php. Writes only the index tables and one option.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PORTAL_STORAGE_SCAN_OPT   = 'mankai_portal_storage_scan';
const MANKAI_PORTAL_STORAGE_SCAN_EVENT = 'mankai_portal_storage_scan_tick';

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_gallery_ingest_stored', 'mankai_portal_storage_on_gallery_stored', 20, 1 );
	add_action( 'deleted_post', 'mankai_portal_storage_on_post_deleted', 20, 2 );
	add_action( 'added_post_meta', 'mankai_portal_storage_on_held_changed', 20, 3 );
	add_action( 'updated_post_meta', 'mankai_portal_storage_on_held_changed', 20, 3 );
	add_action( 'deleted_post_meta', 'mankai_portal_storage_on_held_changed', 20, 3 );
	add_action( MANKAI_PORTAL_STORAGE_SCAN_EVENT, 'mankai_portal_storage_scan_tick' );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_storage_scan_when_old' );
	add_action( 'wp_ajax_mankai_portal_storage_scan_step', 'mankai_portal_storage_ajax_scan_step' );
}

/**
 * Where the count stands.
 *
 * @return array{run:int,status:string,scope:string,units:string[],done:int,started:int,counted:int,uploads:string}
 *         status is idle|running; scope is all|uploads; counted is when the last whole count finished (0: never).
 */
function mankai_portal_storage_scan_state() {
	$state = get_option( MANKAI_PORTAL_STORAGE_SCAN_OPT, array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'run'     => (int) ( $state['run'] ?? 0 ),
		'status'  => 'running' === ( $state['status'] ?? '' ) ? 'running' : 'idle',
		'scope'   => 'uploads' === ( $state['scope'] ?? '' ) ? 'uploads' : 'all',
		'units'   => array_values( array_map( 'strval', (array) ( $state['units'] ?? array() ) ) ),
		'done'    => (int) ( $state['done'] ?? 0 ),
		'started' => (int) ( $state['started'] ?? 0 ),
		'counted' => (int) ( $state['counted'] ?? 0 ),
		'uploads' => (string) ( $state['uploads'] ?? '' ),
	);
}

/**
 * How far a running count is, for the page.
 *
 * @param array<string,mixed>|null $state From mankai_portal_storage_scan_state(); null to read it.
 * @return array{running:bool,done:int,total:int,percent:int,counted:int}
 */
function mankai_portal_storage_scan_progress( $state = null ) {
	$state   = is_array( $state ) ? $state : mankai_portal_storage_scan_state();
	$total   = count( $state['units'] );
	$running = 'running' === $state['status'];
	return array(
		'running' => $running,
		'done'    => $running ? (int) $state['done'] : $total,
		'total'   => $total,
		'percent' => ( $running && $total > 0 ) ? (int) floor( 100 * $state['done'] / $total ) : 100,
		'counted' => (int) $state['counted'],
	);
}

/**
 * Every folder a whole count visits, in order: g:{id}, p:{id}, c:{id} for the numbered folders, u:{ab} for
 * each two-letter folder of uploads, then the CRM's own folders and the strays.
 *
 * @return string[]
 */
function mankai_portal_storage_scan_units() {
	$root  = mankai_portal_storage_root();
	$units = array();
	if ( '' === $root ) {
		return $units;
	}
	foreach ( mankai_portal_storage_numbered_roots() as $letter => $name ) {
		foreach ( array_keys( mankai_studio_storage_list_integer_dirs( $root . '/' . $name ) ) as $id ) {
			$units[] = $letter . ':' . $id;
		}
	}
	foreach ( mankai_portal_storage_upload_shards() as $shard ) {
		$units[] = 'u:' . $shard;
	}
	return array_merge( $units, array_keys( mankai_portal_storage_system_dirs() ), array( 's:other' ) );
}

/**
 * The three folders of numbered folders, by the letter the index gives each.
 *
 * @return array<string,string>
 */
function mankai_portal_storage_numbered_roots() {
	return array(
		'g' => 'galleries',
		'p' => 'print-orders',
		'c' => 'conversations',
	);
}

/**
 * Begin a count: a whole one, or the uploads alone. One that is already running carries on instead.
 *
 * @param string $scope all|uploads.
 * @return array<string,mixed> The state.
 */
function mankai_portal_storage_scan_start( $scope = 'all' ) {
	$state = mankai_portal_storage_scan_state();
	if ( 'running' === $state['status'] && time() - $state['started'] < HOUR_IN_SECONDS ) {
		return $state;
	}
	if ( function_exists( 'mankai_portal_storage_index_install' ) ) {
		mankai_portal_storage_index_install();
	}
	$units = mankai_portal_storage_scan_units();
	if ( 'uploads' === $scope ) {
		$units = array_values(
			array_filter(
				$units,
				static function ( $unit ) {
					return 0 === strpos( $unit, 'u:' );
				}
			)
		);
	}
	$state['run']     = $state['run'] + 1;
	$state['status']  = 'running';
	$state['scope']   = 'uploads' === $scope ? 'uploads' : 'all';
	$state['units']   = $units;
	$state['done']    = 0;
	$state['started'] = time();
	update_option( MANKAI_PORTAL_STORAGE_SCAN_OPT, $state, false );
	return $state;
}

/**
 * Carry a running count on for a moment, and finish it when the last folder is done.
 *
 * @param float $seconds How long this slice may take.
 * @return array<string,mixed> The state after the slice.
 */
function mankai_portal_storage_scan_run( $seconds = 1.5 ) {
	$state = mankai_portal_storage_scan_state();
	if ( 'running' !== $state['status'] || get_transient( 'mankai_portal_storage_scan_lock' ) ) {
		return $state;
	}
	set_transient( 'mankai_portal_storage_scan_lock', 1, 30 );
	$deadline = microtime( true ) + max( 0.2, (float) $seconds );
	$total    = count( $state['units'] );
	while ( $state['done'] < $total ) {
		mankai_portal_storage_scan_unit( $state['units'][ $state['done'] ], $state['run'] );
		++$state['done'];
		if ( microtime( true ) >= $deadline ) {
			break;
		}
	}
	if ( $state['done'] >= $total ) {
		$state = mankai_portal_storage_scan_finish( $state );
	} elseif ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( MANKAI_PORTAL_STORAGE_SCAN_EVENT ) ) {
		wp_schedule_single_event( time() + 15, MANKAI_PORTAL_STORAGE_SCAN_EVENT );
	}
	update_option( MANKAI_PORTAL_STORAGE_SCAN_OPT, $state, false );
	delete_transient( 'mankai_portal_storage_scan_lock' );
	return $state;
}

/**
 * Count one folder into the index.
 *
 * @param string $unit g:{id}, p:{id}, c:{id}, u:{ab}, s:watermarks, s:backups, s:tmp or s:other.
 * @param int    $run  The count this belongs to.
 * @return void
 */
function mankai_portal_storage_scan_unit( $unit, $run ) {
	$parts  = explode( ':', (string) $unit, 2 );
	$letter = $parts[0];
	$name   = $parts[1] ?? '';
	$roots  = mankai_portal_storage_numbered_roots();
	if ( isset( $roots[ $letter ] ) ) {
		mankai_portal_storage_scan_numbered( $letter, absint( $name ), $run );
		return;
	}
	if ( 'u' === $letter && preg_match( '/^[0-9a-f]{2}$/', $name ) ) {
		$read = mankai_portal_storage_read_upload_shard( $name );
		foreach ( $read['items'] as $i => $item ) {
			$read['items'][ $i ]['seen_run'] = (int) $run;
		}
		mankai_portal_storage_index_insert_items( $read['items'] );
		foreach ( $read['left'] as $left ) {
			mankai_portal_storage_index_write_folder( $left['folder'], $left['items'], $run );
		}
		return;
	}
	$read = 's:other' === $unit ? mankai_portal_storage_read_strays() : mankai_portal_storage_read_system_folder( $unit );
	if ( $read ) {
		mankai_portal_storage_index_write_folder( $read['folder'], $read['items'], $run );
	}
}

/**
 * Count one numbered folder. A folder that changed sides since the last count (its gallery was deleted, so it
 * is left behind now) loses its old row.
 *
 * @param string $letter g, p or c.
 * @param int    $id     The folder's number.
 * @param int    $run    The count this belongs to.
 * @return void
 */
function mankai_portal_storage_scan_numbered( $letter, $id, $run ) {
	$roots = mankai_portal_storage_numbered_roots();
	$root  = mankai_portal_storage_root();
	$path  = $root . '/' . $roots[ $letter ] . '/' . $id;
	$keys  = array( $letter . ':' . $id, 'l' . $letter . ':' . $id );
	if ( ! $id || '' === $root || ! is_dir( $path ) ) {
		array_map( 'mankai_portal_storage_index_delete_folder', $keys );
		return;
	}
	$read = mankai_portal_storage_read_folder( $roots[ $letter ], $id, $path );
	foreach ( $keys as $key ) {
		if ( $key !== $read['folder']['folder_key'] ) {
			mankai_portal_storage_index_delete_folder( $key );
		}
	}
	mankai_portal_storage_index_write_folder( $read['folder'], $read['items'], $run );
}

/**
 * The last folder is counted: forget what this count did not see, and work the upload groups' sums out.
 *
 * @param array<string,mixed> $state The running state.
 * @return array<string,mixed> The idle state.
 */
function mankai_portal_storage_scan_finish( array $state ) {
	global $wpdb;
	$run = (int) $state['run'];
	if ( 'uploads' === $state['scope'] ) {
		$items   = mankai_portal_storage_items_table();
		$folders = mankai_portal_storage_folders_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE seen_run < %d AND ( area = 'upload' OR folder_key LIKE %s )", $items, $run, 'lu:%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seen_run < %d AND folder_key LIKE %s', $folders, $run, 'lu:%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	} else {
		mankai_portal_storage_index_forget_unseen( $run );
		$state['counted'] = time();
	}
	mankai_portal_storage_index_resum_area( 'upload', $run );
	$state['status']  = 'idle';
	$state['uploads'] = mankai_portal_storage_uploads_signature();
	delete_transient( 'mankai_portal_storage_checked' );
	return $state;
}

/**
 * A cheap sign that the uploads changed: how many media-library items are kept private, and the newest.
 *
 * @return string
 */
function mankai_portal_storage_uploads_signature() {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE( MAX( post_id ), 0 ) AS newest FROM {$wpdb->postmeta} WHERE meta_key = %s", '_mankai_private_media' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one count, compared with the last one.
	return is_array( $row ) ? (int) $row['n'] . ':' . (int) $row['newest'] : '';
}

/**
 * Between whole counts: count again the numbered folders that changed, are new or are gone, and the uploads when
 * their sign changed. Runs at most once a minute, and only for as long as it is given.
 *
 * @param float $seconds How long it may take.
 * @return void
 */
function mankai_portal_storage_quick_check( $seconds = 1.0 ) {
	$state = mankai_portal_storage_scan_state();
	if ( 'running' === $state['status'] || ! $state['counted'] || get_transient( 'mankai_portal_storage_checked' ) ) {
		return;
	}
	$deadline = microtime( true ) + max( 0.2, (float) $seconds );
	$left     = 0;
	foreach ( mankai_portal_storage_changed_units() as $unit ) {
		if ( microtime( true ) >= $deadline ) {
			++$left;
			continue;
		}
		mankai_portal_storage_scan_unit( $unit, $state['run'] );
	}
	if ( mankai_portal_storage_uploads_signature() !== $state['uploads'] ) {
		mankai_portal_storage_scan_start( 'uploads' );
		mankai_portal_storage_scan_run( max( 0.2, $deadline - microtime( true ) ) );
	}
	if ( ! $left ) {
		set_transient( 'mankai_portal_storage_checked', 1, MINUTE_IN_SECONDS );
	}
}

/**
 * The folders whose count no longer matches the disk: changed since they were counted, never counted, or gone.
 *
 * @return string[] Units for mankai_portal_storage_scan_unit().
 */
function mankai_portal_storage_changed_units() {
	global $wpdb;
	$root  = mankai_portal_storage_root();
	$units = array();
	if ( '' === $root ) {
		return $units;
	}
	$known = array();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT folder_key, dir_mtime FROM %i WHERE area <> 'upload' AND folder_key NOT LIKE %s", mankai_portal_storage_folders_table(), 'lu:%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	foreach ( (array) $rows as $row ) {
		$known[ (string) $row['folder_key'] ] = (int) $row['dir_mtime'];
	}
	clearstatcache();
	foreach ( mankai_portal_storage_numbered_roots() as $letter => $name ) {
		foreach ( mankai_studio_storage_list_integer_dirs( $root . '/' . $name ) as $id => $path ) {
			$key = isset( $known[ $letter . ':' . $id ] ) ? $letter . ':' . $id : 'l' . $letter . ':' . $id;
			if ( ! isset( $known[ $key ] ) || (int) @filemtime( $path ) !== $known[ $key ] ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder removed between the listing and this line.
				$units[] = $letter . ':' . $id;
			}
			unset( $known[ $key ] );
		}
	}
	foreach ( mankai_portal_storage_system_dirs() as $key => $rel ) {
		$now = is_dir( $root . '/' . $rel ) ? (int) @filemtime( $root . '/' . $rel ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
		if ( ( $known[ $key ] ?? -1 ) !== $now ) {
			$units[] = $key;
		}
		unset( $known[ $key ] );
	}
	// What is still known was not found on the disk: counting it again removes it.
	foreach ( array_keys( $known ) as $key ) {
		if ( preg_match( '/^l?([gpc]):(\d+)$/', $key, $m ) ) {
			$units[] = $m[1] . ':' . $m[2];
		}
	}
	return array_values( array_unique( $units ) );
}

/**
 * What a Files page calls before it reads the index: make sure the tables are there, begin the first count,
 * carry a running one on, or catch up with what changed.
 *
 * @param float $seconds How long this may hold the page.
 * @return array{running:bool,done:int,total:int,percent:int,counted:int}
 */
function mankai_portal_storage_index_refresh( $seconds = 1.5 ) {
	if ( function_exists( 'mankai_portal_storage_index_install' ) ) {
		mankai_portal_storage_index_install();
	}
	$state = mankai_portal_storage_scan_state();
	if ( ! $state['counted'] && 'running' !== $state['status'] ) {
		mankai_portal_storage_scan_start();
	}
	if ( 'running' === mankai_portal_storage_scan_state()['status'] ) {
		return mankai_portal_storage_scan_progress( mankai_portal_storage_scan_run( $seconds ) );
	}
	mankai_portal_storage_quick_check( $seconds );
	return mankai_portal_storage_scan_progress();
}

/**
 * A gallery stored a new photo or video: its folder is counted again on the next look.
 *
 * @param int $gallery_id The gallery.
 * @return void
 */
function mankai_portal_storage_on_gallery_stored( $gallery_id ) {
	mankai_portal_storage_index_mark_stale( 'g:' . absint( $gallery_id ) );
}

/**
 * A post was deleted. A gallery's folder goes with it (the galleries feature removes it before the post
 * does), so the gallery leaves the index now, not at the next look. Should its folder still be on the disk,
 * it is nobody's from here on: it is marked, and the next look counts it as left behind.
 *
 * @param int          $post_id The deleted post.
 * @param WP_Post|null $post    The post as it was.
 * @return void
 */
function mankai_portal_storage_on_post_deleted( $post_id, $post = null ) {
	$post_id = absint( $post_id );
	$cpt     = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	if ( ! $post_id || ! is_object( $post ) || ! isset( $post->post_type ) || $cpt !== $post->post_type || ! mankai_portal_storage_index_tables_exist() ) {
		return;
	}
	$roots = mankai_portal_storage_numbered_roots();
	$root  = mankai_portal_storage_root();
	clearstatcache();
	if ( '' !== $root && is_dir( $root . '/' . $roots['g'] . '/' . $post_id ) ) {
		mankai_portal_storage_index_mark_stale( 'g:' . $post_id );
		return;
	}
	mankai_portal_storage_index_delete_folder( 'g:' . $post_id );
	mankai_portal_storage_index_delete_folder( 'lg:' . $post_id );
}

/**
 * A gallery's list of held photos was written, saved again or removed (galleries/held-photos.php keeps it in
 * one post meta). When photos leave that list to be deleted, their files go right after the list is saved,
 * so the gallery's folder is marked here and counted again on the next look, before anything is shown. It is
 * not counted here: the same save runs each time one proof is taken out of a gallery, and a count walks the
 * whole folder. What the home says about held photos (held.php) is worked out afresh as well.
 *
 * @param int|int[] $meta_id  The meta row, or rows.
 * @param int       $post_id  The gallery.
 * @param string    $meta_key The meta's key.
 * @return void
 */
function mankai_portal_storage_on_held_changed( $meta_id, $post_id, $meta_key ) {
	if ( ( defined( 'MANKAI_GALLERY_HELD_META' ) ? MANKAI_GALLERY_HELD_META : 'mankai_gallery_held_images' ) !== $meta_key ) {
		return;
	}
	delete_transient( 'mankai_portal_storage_held_sum' );
	mankai_portal_storage_index_mark_stale( 'g:' . absint( $post_id ) );
}

/**
 * One-off cron event: carry the count on.
 *
 * @return void
 */
function mankai_portal_storage_scan_tick() {
	mankai_portal_storage_scan_run( 8.0 );
}

/**
 * On the plugin's recurring cron: begin a whole count when the last one is more than a day old.
 *
 * @return void
 */
function mankai_portal_storage_scan_when_old() {
	$state = mankai_portal_storage_scan_state();
	if ( ! $state['counted'] || time() - $state['counted'] < DAY_IN_SECONDS ) {
		return;
	}
	mankai_portal_storage_scan_start();
	mankai_portal_storage_scan_run( 5.0 );
}

/**
 * One step of a count: begin it ("Count again") or carry the running one on, and say how far it is. The AJAX
 * handler below and the app's count operation (src/app/resources/files-home.php) both answer with this.
 *
 * @param bool $start Begin a whole count first.
 * @return array{running:bool,done:int,total:int,percent:int,counted:int}
 */
function mankai_portal_storage_scan_step( $start = false ) {
	if ( $start ) {
		mankai_portal_storage_scan_start();
	}
	return mankai_portal_storage_scan_progress( mankai_portal_storage_scan_run( 2.0 ) );
}

/**
 * AJAX: begin a count ("Count again") or carry the running one on, and say how far it is.
 *
 * @return void
 */
function mankai_portal_storage_ajax_scan_step() {
	check_ajax_referer( 'mankai_portal_storage', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	wp_send_json_success( mankai_portal_storage_scan_step( ! empty( $_POST['start'] ) ) );
}
