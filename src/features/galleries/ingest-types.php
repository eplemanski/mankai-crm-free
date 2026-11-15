<?php
/**
 * What may be uploaded to a gallery: the file types (photos here; the Pro video module adds videos
 * through mankai_gallery_ingest_allowed_types), how big each kind may be, and the check that a file on
 * disk is what its name says. Used by the one-request upload (ingest.php) and the chunked upload
 * (ingest-chunked.php) alike.
 *
 * Loaded from ingest.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option: the largest photo staff may upload, in MB (Settings > Gallery > Uploads).
 */
const MANKAI_GALLERY_MAX_PHOTO_MB_OPT = 'mankai_portal_gallery_max_photo_mb';

/**
 * Default for the largest photo, in MB.
 */
const MANKAI_GALLERY_MAX_PHOTO_MB_DEFAULT = 200;

/**
 * Every type a gallery takes, by extension: the photos (jpeg, png, webp, tiff) and whatever videos
 * the mankai_gallery_ingest_allowed_types filter adds. A filter may drop a photo type but never change
 * one, and anything it adds must be a video.
 *
 * @return array<string,array{mime:string,kind:string}>
 */
function mankai_gallery_ingest_allowed_types() {
	$photos = array();
	foreach ( mankai_gallery_ingest_allowed_mimes() as $ext => $mime ) {
		$photos[ $ext ] = array(
			'mime' => $mime,
			'kind' => 'photo',
		);
	}
	$filtered = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_gallery_ingest_allowed_types', $photos ) : $photos;
	$types    = array();
	foreach ( (array) $filtered as $ext => $type ) {
		$ext = strtolower( (string) $ext );
		if ( isset( $photos[ $ext ] ) ) {
			$types[ $ext ] = $photos[ $ext ];
		} elseif ( preg_match( '/^[a-z0-9]{2,5}$/', $ext ) && is_array( $type ) && 'video' === ( $type['kind'] ?? '' ) && preg_match( '#^video/[a-z0-9.+-]+$#', (string) ( $type['mime'] ?? '' ) ) ) {
			$types[ $ext ] = array(
				'mime' => (string) $type['mime'],
				'kind' => 'video',
			);
		}
	}
	return $types;
}

/**
 * The largest file of a kind staff may upload, in bytes: photos from Settings > Gallery > Uploads
 * (200 MB by default); videos only what the video module allows (none without it).
 *
 * @param string $kind photo|video.
 * @return int
 */
function mankai_gallery_ingest_max_bytes( $kind ) {
	if ( 'video' === $kind ) {
		$max = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_gallery_ingest_max_bytes', 0, 'video' ) : 0;
		return max( 0, (int) $max );
	}
	$mb  = function_exists( 'get_option' ) ? absint( get_option( MANKAI_GALLERY_MAX_PHOTO_MB_OPT, MANKAI_GALLERY_MAX_PHOTO_MB_DEFAULT ) ) : MANKAI_GALLERY_MAX_PHOTO_MB_DEFAULT;
	$mb  = $mb > 0 ? min( $mb, 4096 ) : MANKAI_GALLERY_MAX_PHOTO_MB_DEFAULT;
	$max = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_gallery_ingest_max_bytes', $mb * 1048576, 'photo' ) : $mb * 1048576;
	return max( 0, (int) $max );
}

/**
 * The type a file name claims, or null when galleries don't take it.
 *
 * @param string $name File name as uploaded.
 * @return array{ext:string,mime:string,kind:string}|null
 */
function mankai_gallery_ingest_type_for_name( $name ) {
	$ext   = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
	$types = mankai_gallery_ingest_allowed_types();
	if ( '' === $ext || ! isset( $types[ $ext ] ) ) {
		return null;
	}
	return array(
		'ext'  => $ext,
		'mime' => $types[ $ext ]['mime'],
		'kind' => $types[ $ext ]['kind'],
	);
}

/**
 * The refusal for a file galleries don't take, naming the types they do ("JPG, PNG, WEBP, TIF").
 *
 * @return WP_Error
 */
function mankai_gallery_ingest_type_refusal() {
	$exts = array_diff( array_keys( mankai_gallery_ingest_allowed_types() ), array( 'jpeg', 'tiff' ) );
	/* translators: %s: file types, e.g. "JPG, PNG, WEBP, TIF" */
	return new WP_Error( 'mime_rejected', sprintf( __( 'Galleries take %s files.', 'mankai-crm' ), strtoupper( implode( ', ', $exts ) ) ), array( 'status' => 400 ) );
}

/**
 * The refusal for a file over its kind's size limit.
 *
 * @param int $max Largest size allowed, in bytes (0 when the kind isn't taken at all).
 * @return WP_Error
 */
function mankai_gallery_ingest_size_refusal( $max ) {
	$limit = function_exists( 'size_format' ) ? (string) size_format( (int) $max ) : ( (int) round( $max / 1048576 ) ) . ' MB';
	/* translators: %s: a file size, e.g. "200 MB" */
	return new WP_Error( 'file_too_large', sprintf( __( 'This file is bigger than the %s limit.', 'mankai-crm' ), $limit ), array( 'status' => 400 ) );
}

/**
 * Check a file on disk against the name it came with: an allowed type, within that kind's size
 * limit, and really that type (photos by getimagesize(); videos by the video module's check on
 * the mankai_gallery_ingest_inspect_video filter, which refuses them when nothing checks).
 *
 * @param string $path    Absolute path of the file.
 * @param string $name    File name as uploaded.
 * @param string $claimed MIME type the browser sent ('' when none).
 * @return array{tmp_name:string,name:string,mime:string,ext:string,bytes:int,width:int,height:int,kind:string,duration_ms:int,codec:string}|WP_Error
 */
function mankai_gallery_ingest_inspect_path( $path, $name, $claimed = '' ) {
	$path  = (string) $path;
	$type  = mankai_gallery_ingest_type_for_name( $name );
	$bytes = is_file( $path ) ? (int) filesize( $path ) : 0;
	if ( $bytes < 1 ) {
		return new WP_Error( 'empty_file', __( 'This file is empty.', 'mankai-crm' ), array( 'status' => 400 ) );
	}
	if ( null === $type ) {
		return mankai_gallery_ingest_type_refusal();
	}
	$claimed = strtolower( (string) $claimed );
	if ( '' !== $claimed && 'application/octet-stream' !== $claimed && ! in_array( $claimed, array_column( mankai_gallery_ingest_allowed_types(), 'mime' ), true ) ) {
		return mankai_gallery_ingest_type_refusal();
	}
	$max = mankai_gallery_ingest_max_bytes( $type['kind'] );
	if ( $max < 1 || $bytes > $max ) {
		return mankai_gallery_ingest_size_refusal( $max );
	}
	$base = array(
		'tmp_name'    => $path,
		'name'        => (string) $name,
		'bytes'       => $bytes,
		'kind'        => $type['kind'],
		'duration_ms' => 0,
		'codec'       => '',
	);
	if ( 'video' === $type['kind'] ) {
		$refused = mankai_gallery_ingest_type_refusal();
		$video   = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_gallery_ingest_inspect_video', $refused, $path, $type ) : $refused;
		if ( ! is_array( $video ) || 'video' !== ( $video['kind'] ?? '' ) || '' === (string) ( $video['mime'] ?? '' ) || '' === (string) ( $video['ext'] ?? '' ) ) {
			return is_wp_error( $video ) ? $video : $refused;
		}
		return array_merge( $base, array_intersect_key( $video, array_flip( array( 'mime', 'ext', 'width', 'height', 'duration_ms', 'codec' ) ) ) ) + array(
			'width'  => 0,
			'height' => 0,
		);
	}
	return mankai_gallery_ingest_inspect_photo( $base );
}

/**
 * A photo's real type and size in pixels (getimagesize()), which must be an allowed photo type.
 *
 * @param array<string,mixed> $base What mankai_gallery_ingest_inspect_path() knows so far.
 * @return array<string,mixed>|WP_Error
 */
function mankai_gallery_ingest_inspect_photo( array $base ) {
	$allowed = mankai_gallery_ingest_allowed_mimes();
	$info    = @getimagesize( (string) $base['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a non-image answers false, which is the check.
	if ( ! is_array( $info ) || empty( $info['mime'] ) ) {
		return mankai_gallery_ingest_type_refusal();
	}
	$real_mime = strtolower( (string) $info['mime'] );
	if ( ! in_array( $real_mime, $allowed, true ) ) {
		return mankai_gallery_ingest_type_refusal();
	}
	$canonical_ext = array_search( $real_mime, $allowed, true );
	if ( ! is_string( $canonical_ext ) || '' === $canonical_ext ) {
		$canonical_ext = strtolower( pathinfo( (string) $base['name'], PATHINFO_EXTENSION ) );
	}
	if ( 'jpeg' === $canonical_ext ) {
		$canonical_ext = 'jpg';
	}
	return array_merge(
		$base,
		array(
			'mime'   => $real_mime,
			'ext'    => $canonical_ext,
			'width'  => isset( $info[0] ) ? (int) $info[0] : 0,
			'height' => isset( $info[1] ) ? (int) $info[1] : 0,
		)
	);
}
