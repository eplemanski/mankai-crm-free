<?php
/**
 * Staff gallery edit helpers (GOS-14).
 *
 * Cover / reorder / ZIP originals for blob + legacy rows.
 * Loaded from galleries/domain.php. Do not add to src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parse a reorder token. Bare integers are legacy attachment ids.
 *
 * @param mixed $token Token from POST `order[]`.
 * @return array{0:int,1:int} attachment_id, blob_id
 */
function mankai_gallery_staff_parse_order_token( $token ) {
	$s = is_scalar( $token ) ? trim( (string) $token ) : '';
	if ( '' === $s ) {
		return array( 0, 0 );
	}
	if ( false !== strpos( $s, ':' ) ) {
		$parts = explode( ':', $s, 2 );
		return array( absint( $parts[0] ), absint( $parts[1] ) );
	}
	return array( absint( $s ), 0 );
}

/**
 * Whether $img matches an attachment and/or blob id.
 *
 * @param mixed $img  Image row.
 * @param int   $att  Attachment ID (0 = ignore).
 * @param int   $blob Blob PK (0 = ignore).
 * @return bool
 */
function mankai_gallery_staff_image_matches( $img, $att, $blob ) {
	if ( ! is_array( $img ) ) {
		return false;
	}
	$ia   = absint( $img['attachment_id'] ?? 0 );
	$ib   = absint( $img['blob_id'] ?? 0 );
	$att  = absint( $att );
	$blob = absint( $blob );
	if ( $blob && $ib === $blob ) {
		return true;
	}
	if ( $att && $ia === $att ) {
		return true;
	}
	return false;
}

/**
 * Filesystem original for staff ZIP (blob original, else attachment file).
 * Never a public URL.
 *
 * @param int   $gallery_id Gallery post ID.
 * @param mixed $img        Image row.
 * @return string Absolute readable path or empty.
 */
function mankai_gallery_staff_original_path( $gallery_id, $img ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! is_array( $img ) ) {
		return '';
	}
	$blob = absint( $img['blob_id'] ?? 0 );
	if ( $blob && function_exists( 'mankai_gallery_blob_variant_path' ) ) {
		$path = mankai_gallery_blob_variant_path( $gallery_id, $blob, 'full' );
		if ( $path && is_file( $path ) && is_readable( $path ) ) {
			return $path;
		}
	}
	$att = absint( $img['attachment_id'] ?? 0 );
	if ( $att && function_exists( 'get_attached_file' ) ) {
		$path = get_attached_file( $att );
		if ( is_string( $path ) && $path && is_file( $path ) && is_readable( $path ) ) {
			return $path;
		}
	}
	return '';
}

/**
 * Locator written to CSV Original URL. Empty for blob rows (G20).
 *
 * @param mixed $img Image row.
 * @return string
 */
function mankai_gallery_staff_csv_original_locator( $img ) {
	if ( ! is_array( $img ) ) {
		return '';
	}
	if ( absint( $img['blob_id'] ?? 0 ) ) {
		return '';
	}
	$url = (string) ( $img['original_url'] ?? '' );
	if ( $url && function_exists( 'mankai_portal_gallery_url_is_public_upload' ) && mankai_portal_gallery_url_is_public_upload( $url ) ) {
		return '';
	}
	return $url;
}

/**
 * Set cover from an image already in this gallery. Writes
 * `gallery_cover_image` and `gallery_cover_blob_id` (R17 / G19).
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment ID (0 when blob-only).
 * @param int $blob_id       Blob PK (0 when legacy-only).
 * @return array{attachment_id:int,blob_id:int}|false
 */
function mankai_portal_gallery_apply_cover( $gallery_id, $attachment_id = 0, $blob_id = 0 ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		return false;
	}
	$post = function_exists( 'get_post' ) ? get_post( $gallery_id ) : null;
	if ( ! $post ) {
		return false;
	}
	if ( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) && isset( $post->post_type ) && MANKAI_PORTAL_GALLERY_CPT !== $post->post_type ) {
		return false;
	}

	$hit = null;
	foreach ( (array) mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
		if ( mankai_gallery_staff_image_matches( $img, $attachment_id, $blob_id ) ) {
			$hit = $img;
			break;
		}
	}
	if ( ! is_array( $hit ) ) {
		return false;
	}

	$att  = absint( $hit['attachment_id'] ?? 0 );
	$blob = absint( $hit['blob_id'] ?? 0 );
	update_post_meta( $gallery_id, 'mankai_gallery_cover_image', $att );
	$key = defined( 'MANKAI_GALLERY_COVER_BLOB_META' ) ? MANKAI_GALLERY_COVER_BLOB_META : 'mankai_gallery_cover_blob_id';
	if ( $blob ) {
		update_post_meta( $gallery_id, $key, $blob );
	} else {
		delete_post_meta( $gallery_id, $key );
	}

	return array(
		'attachment_id' => $att,
		'blob_id'       => $blob,
	);
}

/**
 * Persist drag-reorder. Tokens are `att:blob` (or legacy att-only).
 * Unmatched rows are appended so blob-only images are not dropped.
 *
 * @param int      $gallery_id Gallery post ID.
 * @param string[] $tokens     Order tokens.
 * @return bool
 */
function mankai_portal_gallery_apply_reorder( $gallery_id, $tokens ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! function_exists( 'mankai_portal_get_gallery_images' ) || ! function_exists( 'mankai_portal_save_gallery_images' ) ) {
		return false;
	}

	$images = mankai_portal_get_gallery_images( $gallery_id );
	if ( empty( $images ) ) {
		return false;
	}

	$used      = array();
	$reordered = array();
	$i         = 0;
	foreach ( (array) $tokens as $token ) {
		list( $att, $blob ) = mankai_gallery_staff_parse_order_token( $token );
		if ( ! $att && ! $blob ) {
			continue;
		}
		foreach ( $images as $idx => $img ) {
			if ( isset( $used[ $idx ] ) ) {
				continue;
			}
			if ( ! mankai_gallery_staff_image_matches( $img, $att, $blob ) ) {
				continue;
			}
			$img['sort_order'] = $i;
			$reordered[]       = $img;
			$used[ $idx ]      = true;
			++$i;
			break;
		}
	}
	foreach ( $images as $idx => $img ) {
		if ( isset( $used[ $idx ] ) ) {
			continue;
		}
		$img['sort_order'] = $i;
		$reordered[]       = $img;
		++$i;
	}

	return (bool) mankai_portal_save_gallery_images( $gallery_id, $reordered );
}

/*
 * Removed (2026-10): cp_portal_refresh_gallery_blob_views(), which rewrote every photo's thumb and
 * preview inside the Save or Deliver request (1.3 s per 24 MP photo, so a big gallery ended half
 * done). Previews are stored clean and stamped when served (watermark-serve.php). Before deleting:
 * its callers were the gallery Save (renderer.php), mankai_portal_deliver_gallery() and the settings
 * page's "Update galleries" (domain.php), all removed with it; no test, lazy map or string names it.
 */

/**
 * A name for a file in a ZIP that no earlier file has: "IMG_1.jpg", then "IMG_1-1.jpg".
 *
 * @param string             $base Wanted name.
 * @param array<string,bool> $used Names taken so far (lowercase), added to.
 * @return string
 */
function mankai_gallery_zip_unique_name( $base, array &$used ) {
	$name = $base;
	$dup  = 1;
	while ( isset( $used[ strtolower( $name ) ] ) ) {
		$pi   = pathinfo( $base );
		$stem = isset( $pi['filename'] ) ? (string) $pi['filename'] : 'file';
		$name = $stem . '-' . $dup . ( ! empty( $pi['extension'] ) ? '.' . $pi['extension'] : '' );
		++$dup;
	}
	$used[ strtolower( $name ) ] = true;
	return $name;
}

/**
 * Build a ZIP of the photos the client picked: the pick record's once the picks are in
 * (pick-record.php), so a pick is in it after its proof has left the gallery. Each pick's file is
 * its proof while that is on this site (in the gallery or held), else the finished file that has
 * its name. Picks with neither are named in a text file inside the ZIP.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{ok:bool,path:string,added:int,error:string}
 */
function mankai_portal_gallery_build_selections_zip( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$fail       = static function ( $msg ) {
		return array(
			'ok'    => false,
			'path'  => '',
			'added' => 0,
			'error' => (string) $msg,
		);
	};
	if ( ! $gallery_id || ! function_exists( 'mankai_portal_get_gallery' ) || ! mankai_portal_get_gallery( $gallery_id ) ) {
		return $fail( 'invalid_gallery' );
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		return $fail( 'zip_extension' );
	}
	$picks = function_exists( 'mankai_gallery_picks_with_status' ) ? mankai_gallery_picks_with_status( $gallery_id ) : array();
	if ( empty( $picks ) ) {
		return $fail( 'no_selections' );
	}
	// Built in the private staging folder, so client photos never pass through the system temp folder;
	// the zip-* name lets the daily sweep (mankai_portal_gallery_zip_sweep) remove one a crash left.
	$root = function_exists( 'mankai_gallery_storage_root' ) ? (string) mankai_gallery_storage_root() : '';
	if ( '' === $root || ! mankai_private_media_mkdir( $root . '/.tmp' ) ) {
		return $fail( 'temp' );
	}
	$tmp = $root . '/.tmp/zip-selections-' . bin2hex( random_bytes( 10 ) ) . '.zip';

	$zip = new ZipArchive();
	if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE ) ) {
		wp_delete_file( $tmp );
		return $fail( 'zip_open' );
	}

	$used_names = array();
	$added      = 0;
	$missing    = array();
	foreach ( $picks as $pick ) {
		$img  = (array) $pick['row'];
		$path = ! empty( $pick['stored'] ) ? mankai_gallery_staff_original_path( $gallery_id, $img ) : '';
		if ( '' === $path && ! empty( $pick['final'] ) ) {
			$img  = (array) $pick['final'];
			$path = mankai_gallery_staff_original_path( $gallery_id, $img );
		}
		if ( '' === $path ) {
			$missing[] = (string) ( $pick['row']['filename'] ?? '' );
			continue;
		}
		$base = ! empty( $img['filename'] ) ? sanitize_file_name( (string) $img['filename'] ) : basename( $path );
		if ( '' === $base ) {
			$base = 'image-' . ( absint( $img['blob_id'] ?? 0 ) ? absint( $img['blob_id'] ) : absint( $img['attachment_id'] ?? 0 ) );
		}
		if ( $zip->addFile( $path, mankai_gallery_zip_unique_name( $base, $used_names ) ) ) {
			++$added;
		}
	}
	if ( $added && $missing ) {
		/* translators: a text file inside the ZIP of picked photos; the file names follow, one per line */
		$zip->addFromString( mankai_gallery_zip_unique_name( 'not-in-this-zip.txt', $used_names ), __( 'These picks are not in this ZIP: their photos are no longer on the site and no finished file has their name.', 'mankai-crm' ) . "\r\n\r\n" . implode( "\r\n", array_filter( $missing, 'strlen' ) ) . "\r\n" );
	}
	$zip->close();
	if ( $added < 1 ) {
		wp_delete_file( $tmp );
		return $fail( 'no_files' );
	}
	return array(
		'ok'    => true,
		'path'  => $tmp,
		'added' => $added,
		'error' => '',
	);
}

/**
 * Clear cover meta when the cover image was removed.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Removed attachment.
 * @param int $blob_id       Removed blob.
 * @return void
 */
function mankai_portal_gallery_clear_cover_if_removed( $gallery_id, $attachment_id, $blob_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id ) {
		return;
	}
	$cover_att  = absint( get_post_meta( $gallery_id, 'mankai_gallery_cover_image', true ) );
	$cover_key  = defined( 'MANKAI_GALLERY_COVER_BLOB_META' ) ? MANKAI_GALLERY_COVER_BLOB_META : 'mankai_gallery_cover_blob_id';
	$cover_blob = absint( get_post_meta( $gallery_id, $cover_key, true ) );
	$hit        = ( $blob_id && $cover_blob && $blob_id === $cover_blob )
		|| ( $attachment_id && $cover_att && $attachment_id === $cover_att );
	if ( ! $hit ) {
		return;
	}
	delete_post_meta( $gallery_id, 'mankai_gallery_cover_image' );
	delete_post_meta( $gallery_id, $cover_key );
}
