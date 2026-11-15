<?php
/**
 * Deleting an upload for good.
 *
 * A client's upload is a WordPress attachment, and its bytes live in private storage, which is
 * outside the uploads folder. wp_delete_attachment() removes the record, but WordPress only deletes
 * files that are inside uploads, so on its own it leaves the bytes behind. This finds every file
 * the private media feature knows for the attachment first (the record and its file list are gone
 * afterwards), lets WordPress delete the record, then deletes those files through the private
 * media feature's own path check.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every file on disk that belongs to an attachment: the main file, its sizes, a large-image original,
 * edit backups, public leftovers, and what the private storage move recorded.
 *
 * @param int $attachment_id Attachment id.
 * @return string[] Absolute paths.
 */
function mankai_privacy_upload_file_paths( $attachment_id ) {
	$paths = array();
	foreach ( array( 'mankai_private_media_list_attachment_disk_files', 'mankai_private_media_list_public_leftover_files' ) as $lister ) {
		if ( function_exists( $lister ) ) {
			foreach ( (array) call_user_func( $lister, $attachment_id ) as $file ) {
				$paths[] = (string) ( $file['path'] ?? '' );
			}
		}
	}
	if ( function_exists( 'mankai_private_media_get_phys_meta' ) && function_exists( 'mankai_private_media_resolve_protected_path' ) ) {
		$phys     = mankai_private_media_get_phys_meta( $attachment_id );
		$recorded = array( (string) ( $phys['dest_file'] ?? '' ) );
		foreach ( (array) ( $phys['sizes'] ?? array() ) as $size ) {
			$recorded[] = (string) ( is_array( $size ) ? ( $size['dest_rel'] ?? '' ) : '' );
		}
		foreach ( array_filter( $recorded ) as $stored ) {
			$paths[] = mankai_private_media_resolve_protected_path( $stored );
		}
	}
	return array_values( array_unique( array_filter( $paths ) ) );
}

/**
 * Deletes an upload: the attachment record and all of its files, in private storage too.
 *
 * @param int $attachment_id Attachment id.
 * @return bool Whether the record was deleted.
 */
function mankai_privacy_delete_upload( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$paths         = mankai_privacy_upload_file_paths( $attachment_id );
	if ( ! wp_delete_attachment( $attachment_id, true ) ) {
		return false;
	}
	foreach ( $paths as $path ) {
		// Only inside uploads or the private storage folders: never a path that merely looks like one.
		if ( is_file( $path ) && function_exists( 'mankai_private_media_path_is_safe' ) && mankai_private_media_path_is_safe( $path ) ) {
			wp_delete_file( $path );
		}
	}
	return true;
}
