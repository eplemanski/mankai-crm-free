<?php
/**
 * Gallery-scoped cascade delete (GOS-09 / G7 / G8).
 *
 * Deletes `{private}/galleries/{gallery_id}/` and gallery blob / image rows.
 * A Media Library copy goes with its gallery only when nothing else uses it
 * (gallery-delete.php). Does not touch `{private}/print-orders/`.
 *
 * Loaded from galleries/domain.php. Do not add to src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/gallery-delete.php';

/**
 * Whether any print-order line references this gallery blob.
 *
 * Print copies are Phase 10. Until that helper exists, "no print ref"
 * is treated as deletable (G8).
 *
 * @param int $blob_id `mankai_gallery_blobs.id`.
 * @return bool
 */
function mankai_gallery_blob_has_print_ref( $blob_id ) {
	$blob_id = absint( $blob_id );
	if ( ! $blob_id ) {
		return false;
	}
	if ( function_exists( 'mankai_print_blob_is_referenced' ) ) {
		return (bool) mankai_print_blob_is_referenced( $blob_id );
	}
	return false;
}

/**
 * Delete `{root}/galleries/{gallery_id}/` (safe-path only) and that
 * gallery's `mankai_gallery_images` + `mankai_gallery_blobs` rows.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_delete_gallery_storage( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}

	$dir = function_exists( 'mankai_gallery_gallery_dir' ) ? mankai_gallery_gallery_dir( $gallery_id ) : '';
	if ( $dir && function_exists( 'mankai_gallery_fail_closed_delete_dir' ) ) {
		mankai_gallery_fail_closed_delete_dir( $dir );
	}

	global $wpdb;
	if ( ! isset( $wpdb ) ) {
		return;
	}
	if ( function_exists( 'mankai_gallery_images_table' ) ) {
		$wpdb->delete( mankai_gallery_images_table(), array( 'gallery_id' => $gallery_id ), array( '%d' ) );
	}
	if ( function_exists( 'mankai_gallery_blobs_table' ) ) {
		$wpdb->delete( mankai_gallery_blobs_table(), array( 'gallery_id' => $gallery_id ), array( '%d' ) );
	}
}

/**
 * Everything that must happen when a gallery post goes away, minus deleting the
 * post itself: the watermark cache, the private blob tree, the `cp_gallery_*`
 * rows and the session back-link.
 *
 * B5-19: this used to sit inline in `mankai_portal_delete_gallery()`, whose only
 * caller was then the Galleries admin button. A gallery removed any other way — the
 * WordPress posts screen, `wp post delete --force`, another plugin, or the
 * 30-day trash purge — left its private files plus its `mankai_gallery_blobs` and
 * `mankai_gallery_images` rows behind, invisible to Studio Storage accounting and
 * with nothing to reclaim them. `mankai_portal_cascade_cleanup_on_delete()` in
 * src/cpts/all.php now runs this from `before_delete_post`, so every deletion
 * path is covered.
 *
 * Idempotent by construction: `mankai_portal_delete_gallery()` calls it directly and
 * the `before_delete_post` hook then calls it again for the same id. Must run
 * before the post row disappears — the image list and `session_id` meta are
 * still readable at `before_delete_post` time.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_portal_gallery_purge_for_deleted_post( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}

	if ( function_exists( 'mankai_portal_get_gallery_images' ) && function_exists( 'mankai_portal_delete_watermarked_cache' ) ) {
		foreach ( (array) mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
			$att = absint( is_array( $img ) ? ( $img['attachment_id'] ?? 0 ) : 0 );
			if ( $att ) {
				mankai_portal_delete_watermarked_cache( $gallery_id, $att );
			}
		}
	}

	// Media Library copies go with the gallery when nothing else uses them (gallery-delete.php).
	// Once per gallery: this runs again from before_delete_post, and the photo list is still there.
	static $media_done = array();
	if ( empty( $media_done[ $gallery_id ] ) && function_exists( 'mankai_portal_get_gallery_images' ) ) {
		$media_done[ $gallery_id ] = true;
		mankai_gallery_delete_media_report( $gallery_id, mankai_gallery_delete_legacy_media( $gallery_id, mankai_gallery_legacy_media_ids( $gallery_id ) ) );
	}

	mankai_gallery_delete_gallery_storage( $gallery_id );

	$session_id = absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	if ( $session_id ) {
		$current_link = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
		if ( $current_link === $gallery_id ) {
			delete_post_meta( $session_id, 'mankai_gallery_id' );
		}
	}
}

/**
 * Remove one image row. If its blob has no print-order ref, delete the
 * gallery blob directory and `mankai_gallery_blobs` row (G8).
 *
 * A proof of a gallery whose picks are in is held instead: its row leaves the list and its files
 * stay, so the client goes on seeing it until delivery and it can be put back (held-photos.php).
 * A held photo's files are never deleted from here, whatever ID is asked for.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Optional Media ID (legacy rows).
 * @param int $blob_id       Optional `mankai_gallery_blobs.id`.
 * @return bool False when ids are invalid.
 */
function mankai_portal_gallery_remove_image( $gallery_id, $attachment_id = 0, $blob_id = 0 ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		return false;
	}

	$images        = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	$keep          = array();
	$hold          = array();
	$removed_blobs = array();
	$removed_atts  = array();

	foreach ( (array) $images as $img ) {
		$att  = absint( $img['attachment_id'] ?? 0 );
		$blob = absint( $img['blob_id'] ?? 0 );
		$hit  = ( $attachment_id && $att === $attachment_id ) || ( $blob_id && $blob === $blob_id );
		if ( $hit ) {
			if ( function_exists( 'mankai_gallery_should_hold' ) && mankai_gallery_should_hold( $gallery_id, $img ) ) {
				$hold[] = $img;
			}
			if ( $blob ) {
				$removed_blobs[] = $blob;
			}
			if ( $att ) {
				$removed_atts[] = $att;
			}
			continue;
		}
		$keep[] = $img;
	}

	if ( $hold ) {
		mankai_gallery_hold_rows( $gallery_id, $hold ); // Before the list is saved without them: a request that stops here loses nothing.
	}
	if ( function_exists( 'mankai_portal_save_gallery_images' ) ) {
		mankai_portal_save_gallery_images( $gallery_id, $keep );
	}

	global $wpdb;
	// A photo ID the request names counts only when this gallery has a row for it: it is not trusted to be one of this gallery's.
	$named_blob_is_here = false;
	if ( $blob_id && isset( $wpdb ) && function_exists( 'mankai_gallery_images_table' ) ) {
		$table              = mankai_gallery_images_table();
		$named_blob_is_here = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE gallery_id = %d AND blob_id = %d LIMIT 1", $gallery_id, $blob_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	if ( isset( $wpdb ) && function_exists( 'mankai_gallery_images_table' ) ) {
		$table = mankai_gallery_images_table();
		if ( $attachment_id ) {
			$wpdb->delete(
				$table,
				array(
					'gallery_id'    => $gallery_id,
					'attachment_id' => $attachment_id,
				),
				array( '%d', '%d' )
			);
		}
		$purge_blobs = $removed_blobs;
		if ( $blob_id ) {
			$purge_blobs[] = $blob_id;
		}
		foreach ( array_unique( array_map( 'absint', $purge_blobs ) ) as $bid ) {
			if ( ! $bid ) {
				continue;
			}
			$wpdb->delete(
				$table,
				array(
					'gallery_id' => $gallery_id,
					'blob_id'    => $bid,
				),
				array( '%d', '%d' )
			);
		}
	}

	foreach ( $removed_atts as $att ) {
		if ( $att && function_exists( 'mankai_portal_delete_watermarked_cache' ) ) {
			mankai_portal_delete_watermarked_cache( $gallery_id, $att );
		}
	}

	$purge_blobs = $removed_blobs;
	if ( $named_blob_is_here ) {
		$purge_blobs[] = $blob_id;
	}
	$held_blobs = function_exists( 'mankai_gallery_held_blob_ids' ) ? mankai_gallery_held_blob_ids( $gallery_id ) : array();
	foreach ( array_unique( array_map( 'absint', $purge_blobs ) ) as $bid ) {
		if ( ! $bid || in_array( $bid, $held_blobs, true ) || mankai_gallery_blob_has_print_ref( $bid ) ) {
			continue;
		}
		if ( function_exists( 'mankai_gallery_fail_closed_cleanup_blob' ) ) {
			mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $bid );
		}
	}

	return true;
}
