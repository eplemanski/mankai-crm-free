<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shadow attachment → blob copy (GOS-12 / G14).
 *
 * Copies attached files into `{private}/galleries/{id}/{blob_id}/`.
 * Sets `blob_id`, leaves `attachment_id`. Never deletes attachments.
 * Loaded from galleries/domain.php. Do not add to src/bootstrap.php.
 */

if ( ! defined( 'MANKAI_GALLERY_COVER_BLOB_META' ) ) {
	define( 'MANKAI_GALLERY_COVER_BLOB_META', 'mankai_gallery_cover_blob_id' );
}

/**
 * Absolute path of an attachment file (private-media filter aware).
 *
 * Source may live under uploads or mankai-private. Destination confinement
 * is applied when writing the blob copy.
 *
 * @param int $attachment_id Attachment post ID.
 * @return string Normalized readable path or empty.
 */
function mankai_gallery_attachment_source_path( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! function_exists( 'get_attached_file' ) ) {
		return '';
	}
	$path = get_attached_file( $attachment_id );
	$path = is_string( $path ) ? wp_normalize_path( $path ) : '';
	if ( '' === $path || false !== strpos( $path, "\0" ) || false !== strpos( $path, '..' ) ) {
		return '';
	}
	if ( ! is_file( $path ) || ! is_readable( $path ) ) {
		return '';
	}
	return $path;
}

/**
 * Whether an image row still needs an attachment → blob copy.
 *
 * @param array<string,mixed> $img Image row.
 * @return bool
 */
function mankai_gallery_image_needs_blob_migrate( array $img ) {
	$att  = absint( $img['attachment_id'] ?? 0 );
	$blob = absint( $img['blob_id'] ?? 0 );
	return ( $att > 0 && $blob < 1 );
}

/**
 * Persist blob_id on the existing attachment-backed row. Keeps attachment_id.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment ID.
 * @param int $blob_id       New blob PK.
 * @return bool
 */
function mankai_gallery_set_row_blob_id( $gallery_id, $attachment_id, $blob_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id || ! $attachment_id || ! $blob_id ) {
		return false;
	}

	$images  = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	$changed = false;
	$target  = null;
	foreach ( $images as $i => $img ) {
		if ( ! is_array( $img ) ) {
			continue;
		}
		if ( absint( $img['attachment_id'] ?? 0 ) !== $attachment_id ) {
			continue;
		}
		$images[ $i ]['blob_id'] = $blob_id;
		$target                  = $images[ $i ];
		$changed                 = true;
	}
	if ( ! $changed ) {
		return false;
	}

	if ( function_exists( 'mankai_portal_save_gallery_images' ) ) {
		mankai_portal_save_gallery_images( $gallery_id, $images );
	}
	if ( $target && function_exists( 'mankai_gallery_upsert_image_row' ) ) {
		mankai_gallery_upsert_image_row( $gallery_id, $target );
	}
	return true;
}

/**
 * Point cover at the matching blob when the cover attachment was migrated.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment that was copied.
 * @param int $blob_id       New blob PK.
 * @return void
 */
function mankai_gallery_maybe_set_cover_blob( $gallery_id, $attachment_id, $blob_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id || ! $attachment_id || ! $blob_id ) {
		return;
	}
	$cover = absint( get_post_meta( $gallery_id, 'mankai_gallery_cover_image', true ) );
	if ( $cover !== $attachment_id ) {
		return;
	}
	$existing = absint( get_post_meta( $gallery_id, MANKAI_GALLERY_COVER_BLOB_META, true ) );
	if ( $existing ) {
		return;
	}
	update_post_meta( $gallery_id, MANKAI_GALLERY_COVER_BLOB_META, $blob_id );
}

/**
 * Delete a blob copy we created. Does not touch attachments or image rows.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob PK.
 * @return void
 */
function mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id ) {
	$gallery_id = absint( $gallery_id );
	$blob_id    = absint( $blob_id );
	if ( ! $gallery_id || ! $blob_id ) {
		return;
	}
	if ( function_exists( 'mankai_gallery_blob_dir' ) && function_exists( 'mankai_gallery_fail_closed_delete_dir' ) ) {
		$dir = mankai_gallery_blob_dir( $gallery_id, $blob_id );
		if ( $dir ) {
			mankai_gallery_fail_closed_delete_dir( $dir );
		}
	}
	global $wpdb;
	if ( isset( $wpdb ) && function_exists( 'mankai_gallery_blobs_table' ) ) {
		$wpdb->delete( mankai_gallery_blobs_table(), array( 'id' => $blob_id ), array( '%d' ) );
	}
}

/**
 * Copy one attachment into a new blob dir and set blob_id on that row.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment ID.
 * @return int|WP_Error Blob id or error. Existing blob_id is returned as int.
 */
function mankai_gallery_migrate_attachment_to_blob( $gallery_id, $attachment_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	if ( ! $gallery_id || ! $attachment_id ) {
		return new WP_Error( 'invalid', 'Gallery and attachment are required.' );
	}
	$cpt  = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	$post = function_exists( 'get_post' ) ? get_post( $gallery_id ) : null;
	if ( ! $post || $cpt !== (string) ( $post->post_type ?? '' ) ) {
		return new WP_Error( 'unknown_gallery', 'Gallery not found.' );
	}

	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	$found  = false;
	foreach ( $images as $img ) {
		if ( ! is_array( $img ) || absint( $img['attachment_id'] ?? 0 ) !== $attachment_id ) {
			continue;
		}
		$found = true;
		if ( absint( $img['blob_id'] ?? 0 ) > 0 ) {
			return absint( $img['blob_id'] );
		}
		break;
	}
	if ( ! $found ) {
		return new WP_Error( 'not_in_gallery', 'Attachment is not a gallery image.' );
	}

	$src = mankai_gallery_attachment_source_path( $attachment_id );
	if ( '' === $src ) {
		return new WP_Error( 'missing_source', 'Attachment file is missing or unreadable.' );
	}

	$ext     = strtolower( (string) pathinfo( $src, PATHINFO_EXTENSION ) );
	$allowed = function_exists( 'mankai_gallery_ingest_allowed_mimes' ) ? mankai_gallery_ingest_allowed_mimes() : array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
	);
	$info    = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$mime    = ( is_array( $info ) && ! empty( $info['mime'] ) ) ? strtolower( (string) $info['mime'] ) : ( $allowed[ $ext ] ?? '' );
	if ( '' === $ext || ! isset( $allowed[ $ext ] ) ) {
		$from_mime = array_search( $mime, $allowed, true );
		$ext       = is_string( $from_mime ) ? $from_mime : $ext;
	}
	if ( '' === $ext || ! isset( $allowed[ $ext ] ) ) {
		return new WP_Error( 'mime_rejected', 'Attachment type is not allowed for gallery blobs.' );
	}

	if ( function_exists( 'mankai_gallery_images_install' ) ) {
		mankai_gallery_images_install();
	}
	if ( function_exists( 'mankai_gallery_blobs_install' ) ) {
		mankai_gallery_blobs_install();
	}

	$bytes = (int) filesize( $src );
	$sha   = hash_file( 'sha256', $src );
	if ( ! is_string( $sha ) || 64 !== strlen( $sha ) ) {
		return new WP_Error( 'checksum', 'Could not checksum the attachment file.' );
	}

	global $wpdb;
	if ( ! isset( $wpdb ) ) {
		return new WP_Error( 'wpdb', 'Database is not available.' );
	}
	$blobs_table = function_exists( 'mankai_gallery_blobs_table' ) ? mankai_gallery_blobs_table() : $wpdb->prefix . 'mankai_gallery_blobs';
	$created     = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
	$inserted    = $wpdb->insert(
		$blobs_table,
		array(
			'gallery_id' => $gallery_id,
			'sha256'     => $sha,
			'bytes'      => $bytes,
			'mime'       => $mime ? $mime : $allowed[ $ext ],
			'ext'        => $ext,
			'width'      => is_array( $info ) ? (int) ( $info[0] ?? 0 ) : 0,
			'height'     => is_array( $info ) ? (int) ( $info[1] ?? 0 ) : 0,
			'rel_dir'    => '',
			'status'     => 'pending',
			'created_at' => $created,
		),
		array( '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
	);
	$blob_id     = (int) $wpdb->insert_id;
	if ( ! $inserted || $blob_id < 1 ) {
		return new WP_Error( 'blob_insert', 'Could not create blob row.' );
	}

	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir ) {
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		return new WP_Error( 'unsafe_path', 'Blob directory is not confined to private storage.' );
	}
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $dir );
	}
	if ( ! is_dir( $dir ) || ( function_exists( 'mankai_gallery_path_is_safe' ) && ! mankai_gallery_path_is_safe( $dir ) ) ) {
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		return new WP_Error( 'mkdir_failed', 'Could not create blob directory.' );
	}

	$original = wp_normalize_path( $dir . '/original.' . $ext );
	if ( ! @copy( $src, $original ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		return new WP_Error( 'copy_failed', 'Could not copy the attachment into the blob store.' );
	}

	$rel_dir = 'galleries/' . $gallery_id . '/' . $blob_id;
	$updated = $wpdb->update(
		$blobs_table,
		array(
			'rel_dir' => $rel_dir,
			'status'  => 'ok',
		),
		array( 'id' => $blob_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		return new WP_Error( 'blob_update', 'Could not finalize blob row.' );
	}

	if ( ! mankai_gallery_set_row_blob_id( $gallery_id, $attachment_id, $blob_id ) ) {
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		return new WP_Error( 'image_update', 'Could not set blob_id on the image row.' );
	}

	mankai_gallery_maybe_set_cover_blob( $gallery_id, $attachment_id, $blob_id );

	if ( function_exists( 'mankai_gallery_ingest_write_derivatives' ) ) {
		mankai_gallery_ingest_write_derivatives( $original, $dir, $gallery_id, true );
	}

	return $blob_id;
}

/**
 * Gallery post IDs to consider (any status).
 *
 * @return array<int>
 */
function mankai_gallery_migrate_blobs_gallery_ids() {
	$cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	$ids = get_posts(
		array(
			'post_type'              => $cpt,
			'post_status'            => 'any',
			'posts_per_page'         => 200,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	return array_map( 'absint', (array) $ids );
}

/**
 * Copy attachment-backed rows in one gallery (up to $limit).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $limit      Max rows to copy this call.
 * @return array{gallery_id:int,migrated:int,skipped:int,failed:int,errors:array<int,string>}
 */
function mankai_gallery_migrate_blobs_gallery( $gallery_id, $limit = 50 ) {
	$gallery_id = absint( $gallery_id );
	$limit      = max( 1, absint( $limit ) );
	$out        = array(
		'gallery_id' => $gallery_id,
		'migrated'   => 0,
		'skipped'    => 0,
		'failed'     => 0,
		'errors'     => array(),
	);
	if ( ! $gallery_id ) {
		return $out;
	}

	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	foreach ( $images as $img ) {
		if ( ! is_array( $img ) ) {
			continue;
		}
		if ( ! mankai_gallery_image_needs_blob_migrate( $img ) ) {
			if ( absint( $img['attachment_id'] ?? 0 ) && absint( $img['blob_id'] ?? 0 ) ) {
				++$out['skipped'];
			}
			continue;
		}
		if ( $out['migrated'] >= $limit ) {
			break;
		}
		$result = mankai_gallery_migrate_attachment_to_blob( $gallery_id, absint( $img['attachment_id'] ) );
		if ( is_wp_error( $result ) ) {
			++$out['failed'];
			$out['errors'][] = (int) $img['attachment_id'] . ':' . $result->get_error_code();
			continue;
		}
		++$out['migrated'];
	}
	return $out;
}

/**
 * Resumable batch: skip rows that already have blob_id.
 *
 * @param array<string,mixed> $args gallery?: int, batch?: int.
 * @return array<string,mixed>
 */
function mankai_gallery_migrate_blobs_run( array $args = array() ) {
	$only  = absint( $args['gallery'] ?? 0 );
	$batch = isset( $args['batch'] ) ? max( 1, absint( $args['batch'] ) ) : 50;
	$ids   = $only ? array( $only ) : mankai_gallery_migrate_blobs_gallery_ids();

	$summary = array(
		'migrated'  => 0,
		'skipped'   => 0,
		'failed'    => 0,
		'galleries' => 0,
		'errors'    => array(),
	);

	foreach ( $ids as $gid ) {
		$remain = $batch - $summary['migrated'];
		if ( $remain < 1 ) {
			break;
		}
		$one = mankai_gallery_migrate_blobs_gallery( (int) $gid, $remain );
		if ( $one['migrated'] || $one['failed'] || $one['skipped'] ) {
			++$summary['galleries'];
		}
		$summary['migrated'] += $one['migrated'];
		$summary['skipped']  += $one['skipped'];
		$summary['failed']   += $one['failed'];
		foreach ( $one['errors'] as $err ) {
			$summary['errors'][] = $gid . '/' . $err;
		}
	}

	$summary['done'] = ( $summary['migrated'] < $batch );
	return $summary;
}

/**
 * Clear blob_id on dual-id rows and delete those blob copies.
 * Does not delete attachments. Does not delete blob-only ingest rows.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{gallery_id:int,cleared:int,deleted_dirs:int}
 */
function mankai_gallery_migrate_blobs_rollback_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$out        = array(
		'gallery_id'   => $gallery_id,
		'cleared'      => 0,
		'deleted_dirs' => 0,
	);
	if ( ! $gallery_id ) {
		return $out;
	}

	$images  = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	$cleared = array();
	foreach ( $images as $i => $img ) {
		if ( ! is_array( $img ) ) {
			continue;
		}
		$att  = absint( $img['attachment_id'] ?? 0 );
		$blob = absint( $img['blob_id'] ?? 0 );
		if ( ! $att || ! $blob ) {
			continue;
		}
		unset( $images[ $i ]['blob_id'] );
		$cleared[] = $blob;
	}
	if ( ! $cleared ) {
		return $out;
	}

	if ( function_exists( 'mankai_portal_save_gallery_images' ) ) {
		mankai_portal_save_gallery_images( $gallery_id, array_values( $images ) );
	}

	global $wpdb;
	$images_table = function_exists( 'mankai_gallery_images_table' ) ? mankai_gallery_images_table() : '';
	foreach ( $cleared as $blob_id ) {
		$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
		if ( $dir && is_dir( $dir ) ) {
			++$out['deleted_dirs'];
		}
		mankai_gallery_delete_migrated_blob_copy( $gallery_id, $blob_id );
		if ( $images_table && isset( $wpdb ) ) {
			$wpdb->update(
				$images_table,
				array( 'blob_id' => null ),
				array(
					'gallery_id' => $gallery_id,
					'blob_id'    => $blob_id,
				),
				array( '%s' ),
				array( '%d', '%d' )
			);
		}
		++$out['cleared'];
	}

	$cover_blob = absint( get_post_meta( $gallery_id, MANKAI_GALLERY_COVER_BLOB_META, true ) );
	if ( $cover_blob && in_array( $cover_blob, $cleared, true ) ) {
		delete_post_meta( $gallery_id, MANKAI_GALLERY_COVER_BLOB_META );
	}

	return $out;
}

/**
 * Rollback one gallery or every gallery (dual-id rows only).
 *
 * @param array<string,mixed> $args gallery?: int.
 * @return array<string,mixed>
 */
function mankai_gallery_migrate_blobs_rollback_run( array $args = array() ) {
	$only = absint( $args['gallery'] ?? 0 );
	$ids  = $only ? array( $only ) : mankai_gallery_migrate_blobs_gallery_ids();
	$out  = array(
		'cleared'      => 0,
		'deleted_dirs' => 0,
		'galleries'    => 0,
	);
	foreach ( $ids as $gid ) {
		$one = mankai_gallery_migrate_blobs_rollback_gallery( (int) $gid );
		if ( $one['cleared'] ) {
			++$out['galleries'];
		}
		$out['cleared']      += $one['cleared'];
		$out['deleted_dirs'] += $one['deleted_dirs'];
	}
	return $out;
}
