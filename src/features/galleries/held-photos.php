<?php
/**
 * Held photos: proofs taken out of a gallery after the client's picks came in.
 *
 * Remove used to delete a photo's files on the spot, whatever the gallery was in the middle of.
 * The rule now:
 *
 *   - Nothing picked yet (no pick record): Remove deletes the photo at once, as before.
 *   - Picks in: a proof (a photo that was in the gallery when the picks came in) that is removed
 *     leaves the gallery's list but keeps its files. It is held: the client goes on seeing it until
 *     the gallery is delivered (client-view.php), the Selections tab still shows it, and Put back
 *     returns it to the gallery where it was. A photo added after the picks came in is the
 *     studio's own work in progress and is deleted at once.
 *   - Held photos are deleted for good by Delete held photos (offered once the gallery is
 *     delivered), when the gallery is deleted, or by themselves once a delivered gallery has been
 *     closed for MANKAI_GALLERY_HELD_DAYS days: that long past its closing date without the date being
 *     moved. A gallery with no closing date keeps them until it is deleted.
 *
 * The held rows are the `gallery_held_images` post meta: gallery image rows as they left the list,
 * with when and by whom. A held photo's files stay in its own folder in the gallery's private
 * storage and its row stays in the blobs table, so nothing moves on disk.
 *
 * For the Files area: mankai_gallery_held_files() lists what is held (one gallery or all) with sizes,
 * and mankai_gallery_held_purgeable_at() says when a gallery's held photos go by themselves.
 *
 * Loaded from pick-record.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/gallery-delete.php'; // What deleting a photo for good takes with it, and what stays.

/**
 * The post meta the held rows are kept in.
 */
const MANKAI_GALLERY_HELD_META = 'mankai_gallery_held_images';

/**
 * Days a delivered gallery stays closed before its held photos are deleted.
 */
const MANKAI_GALLERY_HELD_DAYS = 30;

add_action( 'mankai_portal_webhook_cron', 'mankai_gallery_held_purge_due', 41 );
add_filter( 'mankai_filebase_usage_post_meta_scanners', 'mankai_gallery_held_usage_scanner' );

/**
 * A gallery's held photos, as gallery image rows (with held_at and held_by), oldest first.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_held_rows( $gallery_id ) {
	$rows = get_post_meta( absint( $gallery_id ), MANKAI_GALLERY_HELD_META, true );
	return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
}

/**
 * Store a gallery's held rows (none removes the meta).
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Held rows.
 * @return void
 */
function mankai_gallery_held_save( $gallery_id, array $rows ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $rows ) {
		delete_post_meta( $gallery_id, MANKAI_GALLERY_HELD_META );
		return;
	}
	update_post_meta( $gallery_id, MANKAI_GALLERY_HELD_META, function_exists( 'wp_slash' ) ? wp_slash( array_values( $rows ) ) : array_values( $rows ) );
}

/**
 * The blob IDs of a gallery's held photos. Their files must outlive the gallery's photo list.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int[]
 */
function mankai_gallery_held_blob_ids( $gallery_id ) {
	return array_values( array_filter( array_map( 'absint', array_column( mankai_gallery_held_rows( $gallery_id ), 'blob_id' ) ) ) );
}

/**
 * Whether a photo being removed is held instead of deleted: it is a proof of a gallery whose picks
 * are in (client-view.php).
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $row        Gallery image row.
 * @return bool
 */
function mankai_gallery_should_hold( $gallery_id, $row ) {
	return mankai_gallery_row_is_proof( $gallery_id, $row );
}

/**
 * Add rows that have just left a gallery's list to its held photos.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Gallery image rows.
 * @return int How many are held now that weren't.
 */
function mankai_gallery_hold_rows( $gallery_id, array $rows ) {
	$held  = mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) );
	$added = 0;
	foreach ( $rows as $row ) {
		$key = mankai_gallery_row_key( $row );
		if ( '' === $key || isset( $held[ $key ] ) ) {
			continue;
		}
		$held[ $key ] = array_merge(
			(array) mankai_portal_public_gallery_image_row( $row ),
			array(
				'held_at' => current_time( 'mysql' ),
				'held_by' => (int) get_current_user_id(),
			)
		);
		++$added;
	}
	mankai_gallery_held_save( $gallery_id, array_values( $held ) );
	return $added;
}

/**
 * The space some photos take on this site, in bytes: what deleting them frees. A privately stored
 * photo's is everything in its folder (the original, its previews and their stamped copies); a
 * media-library photo's is its file and the sizes WordPress made from it.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Gallery image rows.
 * @return int
 */
function mankai_gallery_rows_bytes( $gallery_id, array $rows ) {
	$bytes = 0;
	foreach ( $rows as $row ) {
		$blob   = absint( $row['blob_id'] ?? 0 );
		$bytes += $blob ? mankai_gallery_folder_bytes( (string) mankai_gallery_blob_dir( $gallery_id, $blob ) ) : mankai_gallery_attachment_bytes( absint( $row['attachment_id'] ?? 0 ) );
	}
	return $bytes;
}

/**
 * The size of some photos themselves, as the gallery editor's header adds up a gallery ("4 photos · 104 KB"): each
 * privately stored photo's own file (the size its blobs row keeps) and a Media Library photo's own file, without the
 * previews and sizes made from them. mankai_gallery_rows_bytes() is the space they take on disk, previews included.
 *
 * @param array<int,array<string,mixed>> $rows Gallery image rows.
 * @return int Bytes.
 */
function mankai_gallery_rows_file_bytes( array $rows ) {
	$facts = function_exists( 'mankai_gallery_blob_zip_facts' ) ? mankai_gallery_blob_zip_facts( array_column( $rows, 'blob_id' ) ) : array();
	$bytes = (int) array_sum( array_column( $facts, 'bytes' ) );
	foreach ( $rows as $row ) {
		$file   = absint( $row['blob_id'] ?? 0 ) ? '' : (string) get_attached_file( absint( $row['attachment_id'] ?? 0 ) );
		$bytes += '' !== $file && is_file( $file ) ? (int) filesize( $file ) : 0;
	}
	return $bytes;
}

/**
 * The size of every file in a folder and the folders inside it. Links are not followed.
 *
 * @param string $dir Folder path.
 * @return int Bytes; 0 for no folder.
 */
function mankai_gallery_folder_bytes( $dir ) {
	$items = '' !== $dir && is_dir( $dir ) ? scandir( $dir ) : false;
	$bytes = 0;
	foreach ( is_array( $items ) ? $items : array() as $item ) {
		$path = $dir . '/' . $item;
		if ( '.' === $item || '..' === $item || is_link( $path ) ) {
			continue;
		}
		$bytes += is_dir( $path ) ? mankai_gallery_folder_bytes( $path ) : (int) filesize( $path );
	}
	return $bytes;
}

/**
 * The size of a Media Library photo: its file and the sizes WordPress made from it.
 *
 * @param int $attachment_id Attachment ID.
 * @return int Bytes; 0 when its file isn't there.
 */
function mankai_gallery_attachment_bytes( $attachment_id ) {
	$file = $attachment_id ? (string) get_attached_file( $attachment_id ) : '';
	if ( '' === $file || ! is_file( $file ) ) {
		return 0;
	}
	$bytes = (int) filesize( $file );
	$meta  = wp_get_attachment_metadata( $attachment_id );
	foreach ( is_array( $meta ) && is_array( $meta['sizes'] ?? null ) ? $meta['sizes'] : array() as $size ) {
		$path   = dirname( $file ) . '/' . (string) ( $size['file'] ?? '' );
		$bytes += '' !== (string) ( $size['file'] ?? '' ) && is_file( $path ) ? (int) filesize( $path ) : 0;
	}
	return $bytes;
}

/**
 * Take every proof still in the gallery out of it, in one step: they are held, and whatever was
 * added since the picks came in stays. Nothing happens to a gallery whose picks aren't in.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{removed:int,bytes:int}
 */
function mankai_gallery_remove_proofs( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$record     = mankai_gallery_pick_record( $gallery_id );
	$keep       = array();
	$proofs     = array();
	foreach ( $record ? (array) mankai_portal_get_gallery_images( $gallery_id ) : array() as $row ) {
		if ( mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) {
			$proofs[] = $row;
		} else {
			$keep[] = $row;
		}
	}
	if ( ! $proofs ) {
		return array(
			'removed' => 0,
			'bytes'   => 0,
		);
	}
	// Held first: a request that stops here leaves a proof both in the list and held, never in neither.
	mankai_gallery_hold_rows( $gallery_id, $proofs );
	mankai_portal_save_gallery_images( $gallery_id, $keep );
	mankai_gallery_forget_list_rows( $gallery_id, $proofs );
	foreach ( $proofs as $row ) {
		mankai_portal_gallery_clear_cover_if_removed( $gallery_id, absint( $row['attachment_id'] ?? 0 ), absint( $row['blob_id'] ?? 0 ) );
	}
	$out = array(
		'removed' => count( $proofs ),
		'bytes'   => mankai_gallery_rows_bytes( $gallery_id, $proofs ),
	);
	/* translators: 1: number of proofs, 2: the space they take, e.g. "1.4 GB" */
	mankai_gallery_held_log( 'gallery_proofs_removed', __( 'Proofs removed from gallery', 'mankai-crm' ), $gallery_id, $out, sprintf( _n( '%1$d proof removed from the gallery and kept on this site (%2$s).', '%1$d proofs removed from the gallery and kept on this site (%2$s).', $out['removed'], 'mankai-crm' ), $out['removed'], mankai_gallery_size_text( $out['bytes'] ) ) );
	return $out;
}

/**
 * Drop photos' rows from the gallery's indexed list table (the list itself is saved by the
 * caller). The private files and their blobs rows are left alone.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Gallery image rows.
 * @return void
 */
function mankai_gallery_forget_list_rows( $gallery_id, array $rows ) {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! function_exists( 'mankai_gallery_images_table' ) ) {
		return;
	}
	foreach ( $rows as $row ) {
		$blob  = absint( $row['blob_id'] ?? 0 );
		$att   = absint( $row['attachment_id'] ?? 0 );
		$where = $blob ? array( 'blob_id' => $blob ) : ( $att ? array( 'attachment_id' => $att ) : array() );
		if ( $where ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
			$wpdb->delete( mankai_gallery_images_table(), array( 'gallery_id' => absint( $gallery_id ) ) + $where, array( '%d', '%d' ) );
		}
	}
}

/**
 * Put held photos back into the gallery, each where it was in the order.
 *
 * @param int      $gallery_id Gallery post ID.
 * @param string[] $keys       Which ones (mankai_gallery_row_key(): "b12", "a34"); none for all of them.
 * @return int How many went back.
 */
function mankai_gallery_put_back( $gallery_id, array $keys = array() ) {
	$gallery_id = absint( $gallery_id );
	$held       = mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) );
	$live       = (array) mankai_portal_get_gallery_images( $gallery_id );
	$in_gallery = mankai_gallery_rows_by_key( $live );
	$back       = 0;
	foreach ( $keys ? array_map( 'strval', $keys ) : array_keys( $held ) as $key ) {
		if ( ! isset( $held[ $key ] ) ) {
			continue;
		}
		if ( ! isset( $in_gallery[ $key ] ) ) {
			$live[] = array_diff_key( $held[ $key ], array_flip( array( 'held_at', 'held_by' ) ) );
			++$back;
		}
		unset( $held[ $key ] );
	}
	if ( $back ) {
		mankai_portal_save_gallery_images( $gallery_id, $live ); // Sorted by each row's own place in the order.
	}
	mankai_gallery_held_save( $gallery_id, array_values( $held ) );
	return $back;
}

/**
 * The held photos that Delete held photos would delete, and the ones it would leave: a photo a
 * print order still points at stays held.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{gone:array<int,array<string,mixed>>,keep:array<int,array<string,mixed>>}
 */
function mankai_gallery_held_split( $gallery_id ) {
	$out = array(
		'gone' => array(),
		'keep' => array(),
	);
	foreach ( mankai_gallery_held_rows( $gallery_id ) as $row ) {
		$blob = absint( $row['blob_id'] ?? 0 );
		$out[ $blob && function_exists( 'mankai_gallery_blob_has_print_ref' ) && mankai_gallery_blob_has_print_ref( $blob ) ? 'keep' : 'gone' ][] = $row;
	}
	return $out;
}

/**
 * Delete a gallery's held photos for good: their private files and blobs rows, and a photo's
 * Media Library copy when nothing else uses it (gallery-delete.php). A Media Library photo that
 * something else uses is not deleted: it only stops being held. A photo a print order still points
 * at stays held. Only a delivered gallery's: until then they are what the client is looking at.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $why        'staff' (Delete held photos) or 'closed' (the gallery stayed closed).
 * @return array{deleted:int,bytes:int,kept:int,released:int} deleted: photos deleted for good, and
 *         bytes the space that freed; kept: still held (print orders); released: Media Library
 *         photos no longer held and not deleted.
 */
function mankai_gallery_delete_held( $gallery_id, $why = 'staff' ) {
	$gallery_id = absint( $gallery_id );
	$in_gallery = mankai_gallery_rows_by_key( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	$split      = mankai_gallery_was_delivered( $gallery_id ) ? mankai_gallery_held_split( $gallery_id ) : array(
		'gone' => array(),
		'keep' => mankai_gallery_held_rows( $gallery_id ),
	);
	$keep       = $split['keep'];
	$mine       = array(); // Leaving the held list, and not back in the gallery as well (a request that stopped between the two lists): those files are the gallery's.
	foreach ( $split['gone'] as $row ) {
		if ( ! isset( $in_gallery[ mankai_gallery_row_key( $row ) ] ) ) {
			$mine[] = $row;
		}
	}
	$fates = mankai_gallery_delete_fates( $gallery_id, $mine );
	$out   = array(
		'deleted'  => count( $fates['gone'] ),
		'bytes'    => mankai_gallery_delete_fates_bytes( $gallery_id, $fates ),
		'kept'     => count( $keep ),
		'released' => count( $fates['stay'] ),
	);
	if ( ! $split['gone'] ) {
		return $out;
	}
	// The list first: a request that stops part-way never leaves a row that points at deleted files.
	mankai_gallery_held_save( $gallery_id, $keep );
	foreach ( $fates['gone'] as $row ) {
		$blob = absint( $row['blob_id'] ?? 0 );
		if ( $blob ) {
			mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $blob );
		}
	}
	mankai_gallery_delete_legacy_media( $gallery_id, $fates['media_gone'] ); // Each is checked again there: only a copy nothing else uses goes.
	if ( ! $out['deleted'] ) {
		return $out;
	}
	/* translators: 1: number of held proofs, 2: the space they took, e.g. "1.4 GB" */
	$said = sprintf( _n( '%1$d held proof deleted for good (%2$s).', '%1$d held proofs deleted for good (%2$s).', $out['deleted'], 'mankai-crm' ), $out['deleted'], mankai_gallery_size_text( $out['bytes'] ) );
	if ( 'closed' === $why ) {
		/* translators: %d: number of days */
		$said .= ' ' . sprintf( __( 'The gallery had been closed for %d days.', 'mankai-crm' ), MANKAI_GALLERY_HELD_DAYS );
	}
	mankai_gallery_held_log( 'gallery_held_photos_deleted', __( 'Held photos deleted', 'mankai-crm' ), $gallery_id, $out + array( 'why' => 'closed' === $why ? 'closed' : 'staff' ), $said );
	return $out;
}

/**
 * When a gallery's held photos are deleted by themselves: MANKAI_GALLERY_HELD_DAYS days after a
 * delivered gallery's closing date (the end of its last open day, expiry.php). Moving the date
 * moves this with it.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int Unix time; 0 for never: the gallery isn't delivered (its client still sees the
 *             proofs) or has no closing date. Held photos then go only with the gallery, or by
 *             Delete held photos.
 */
function mankai_gallery_held_purgeable_at( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! mankai_gallery_was_delivered( $gallery_id ) ) {
		return 0;
	}
	$date  = function_exists( 'mankai_portal_gallery_expiry_sanitize_date' ) ? mankai_portal_gallery_expiry_sanitize_date( get_post_meta( $gallery_id, 'mankai_expiry_date', true ) ) : '';
	$close = '' !== $date ? (int) mankai_portal_gallery_expiry_close_timestamp( $date ) : 0;
	return $close ? $close + MANKAI_GALLERY_HELD_DAYS * DAY_IN_SECONDS : 0;
}

/**
 * What is held, for one gallery or for every gallery that holds something: each photo with its
 * file name, the space it takes on this site (mankai_gallery_rows_bytes(): everything in its folder),
 * its folder in private storage ('' for a Media Library photo) and when it was removed, with the
 * gallery's totals and when they are deleted by themselves (0: never by themselves).
 *
 * @param int $gallery_id Gallery post ID; 0 for every gallery.
 * @return array<int,array{count:int,bytes:int,purgeable_at:int,files:array<int,array{blob_id:int,attachment_id:int,filename:string,bytes:int,dir:string,held_at:string}>}> By gallery ID.
 */
function mankai_gallery_held_files( $gallery_id = 0 ) {
	$gallery_id = absint( $gallery_id );
	$ids        = $gallery_id ? array( $gallery_id ) : mankai_gallery_held_gallery_ids();
	$out        = array();
	foreach ( $ids as $id ) {
		$rows = mankai_gallery_held_rows( $id );
		if ( ! $rows ) {
			continue;
		}
		$files = array();
		foreach ( $rows as $row ) {
			$blob    = absint( $row['blob_id'] ?? 0 );
			$files[] = array(
				'blob_id'       => $blob,
				'attachment_id' => absint( $row['attachment_id'] ?? 0 ),
				'filename'      => (string) ( $row['filename'] ?? '' ),
				'bytes'         => mankai_gallery_rows_bytes( $id, array( $row ) ),
				'dir'           => $blob ? (string) mankai_gallery_blob_dir( $id, $blob ) : '',
				'held_at'       => (string) ( $row['held_at'] ?? '' ),
			);
		}
		$out[ (int) $id ] = array(
			'count'        => count( $files ),
			'bytes'        => (int) array_sum( array_column( $files, 'bytes' ) ),
			'purgeable_at' => mankai_gallery_held_purgeable_at( $id ),
			'files'        => $files,
		);
	}
	return $out;
}

/**
 * The galleries that hold photos.
 *
 * @return int[]
 */
function mankai_gallery_held_gallery_ids() {
	return array_map(
		'intval',
		(array) get_posts(
			array(
				'post_type'      => defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery',
				'post_status'    => 'any',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- IDs of the galleries that hold photos.
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => MANKAI_GALLERY_HELD_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only galleries with held photos have the key.
			)
		)
	);
}

/**
 * Cron: delete the held photos of delivered galleries that have stayed closed long enough.
 *
 * @param int|null $now Unix time (tests); null for now.
 * @return int Galleries whose held photos were deleted.
 */
function mankai_gallery_held_purge_due( $now = null ) {
	$now  = is_numeric( $now ) ? (int) $now : time();
	$done = 0;
	foreach ( mankai_gallery_held_gallery_ids() as $gallery_id ) {
		$at = mankai_gallery_held_purgeable_at( $gallery_id );
		if ( $at && $now >= $at && mankai_gallery_delete_held( $gallery_id, 'closed' )['deleted'] ) {
			++$done;
		}
	}
	return $done;
}

/**
 * Note in the activity log what was done to a gallery's proofs or held photos.
 *
 * @param string              $type        Activity type (registered in shared/activity-types.php).
 * @param string              $title       Title.
 * @param int                 $gallery_id  Gallery post ID.
 * @param array<string,mixed> $facts       Counts and sizes to keep with it.
 * @param string              $description What happened, in a sentence.
 * @return void
 */
function mankai_gallery_held_log( $type, $title, $gallery_id, array $facts, $description = '' ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	mankai_portal_log_activity(
		array(
			'type'        => $type,
			'title'       => $title,
			'description' => (string) $description,
			'session_id'  => absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) ),
			'metadata'    => array( 'gallery_id' => absint( $gallery_id ) ) + $facts,
		) + ( 'closed' === ( $facts['why'] ?? '' ) ? array( 'actor_type' => 'system' ) : array() )
	);
}

/**
 * Filter mankai_filebase_usage_post_meta_scanners: a held media-library photo still counts as used by
 * its gallery in the media usage index (features/filebase/usage.php).
 *
 * @param array<string,array{shape:string,context:string}> $scanners Meta key => how to read it.
 * @return array<string,array{shape:string,context:string}>
 */
function mankai_gallery_held_usage_scanner( $scanners ) {
	$scanners                             = is_array( $scanners ) ? $scanners : array();
	$scanners[ MANKAI_GALLERY_HELD_META ] = array(
		'shape'   => 'rows',
		'context' => 'gallery',
	);
	return $scanners;
}
