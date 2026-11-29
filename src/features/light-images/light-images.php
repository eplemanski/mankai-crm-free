<?php
/**
 * Lighter copies of the studio's photos in the WordPress media library, with nothing lost that shows.
 *
 * WordPress keeps a photo's camera data (Exif: camera, lens, settings, often the GPS place it was taken; XMP: the
 * editing app's notes) in every smaller copy it makes, about 36 KB a copy: three quarters of a 150 px thumbnail and
 * more than half of a 300 px one, the copies the media library, the pickers and the CRM's lists show by the dozen.
 * Those copies are only ever shown on screens, so that data is dropped from them, byte for byte (strip.php: the
 * picture itself is not saved again). The uploaded original is never touched, nor the "-scaled" full-size copy, so a
 * download or a print keeps everything. Private client files are left as they are.
 *
 * New uploads are handled as WordPress finishes their copies; photos already in the library are handled in the
 * background, a batch a minute (backfill.php).
 *
 * The resized copies also get a WebP beside each JPEG, made in the background and printed in pages a browser opens
 * (webp.php, webp-queue.php, webp-serve.php); email and PDFs keep the JPEGs.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/strip.php';
require_once __DIR__ . '/backfill.php';
require_once __DIR__ . '/webp.php';
require_once __DIR__ . '/webp-queue.php';
require_once __DIR__ . '/webp-serve.php';

add_filter( 'wp_generate_attachment_metadata', 'mankai_light_images_on_new_copies', 20, 2 );

/**
 * Whether camera data is dropped from the library's smaller copies. A studio that wants it kept in them returns false.
 *
 * @return bool
 */
function mankai_light_images_enabled() {
	/**
	 * Filters whether the camera data (Exif, XMP) is dropped from the smaller copies WordPress makes of a photo.
	 *
	 * @param bool $drop Default true.
	 */
	return (bool) apply_filters( 'mankai_light_images_drop_camera_data', true );
}

/**
 * The files of an attachment's smaller JPEG copies: only the sizes WordPress made, never the original, the "-scaled"
 * copy or a size that names one of those, and nothing for a private client file or a file outside the uploads folder.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param array<string,mixed> $meta          Its metadata.
 * @return string[] Absolute paths.
 */
function mankai_light_images_copy_paths( $attachment_id, $meta ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! is_array( $meta ) || empty( $meta['file'] ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
		return array();
	}
	if ( function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $attachment_id ) ) {
		return array();
	}
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
		return array();
	}
	$base = trailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) );
	$main = wp_normalize_path( $base . ltrim( (string) $meta['file'], '/' ) );
	$dir  = dirname( $main );
	if ( 0 !== strpos( $main, $base ) || false !== strpos( (string) $meta['file'], '..' ) ) {
		return array();
	}
	$keep = array( wp_basename( $main ) => true );
	if ( ! empty( $meta['original_image'] ) ) {
		$keep[ wp_basename( (string) $meta['original_image'] ) ] = true;
	}
	$paths = array();
	foreach ( $meta['sizes'] as $row ) {
		$file = is_array( $row ) && isset( $row['file'] ) ? (string) $row['file'] : '';
		$mime = is_array( $row ) && isset( $row['mime-type'] ) ? (string) $row['mime-type'] : '';
		$jpeg = '' === $mime ? (bool) preg_match( '/\.jpe?g$/i', $file ) : 'image/jpeg' === $mime;
		if ( '' === $file || ! $jpeg || wp_basename( $file ) !== $file || isset( $keep[ $file ] ) ) {
			continue;
		}
		$paths[ $dir . '/' . $file ] = true;
	}
	return array_keys( $paths );
}

/**
 * Drop the camera data from an attachment's smaller JPEG copies.
 *
 * @param int                       $attachment_id Attachment ID.
 * @param array<string,mixed>|false $meta          Its metadata (read when not given).
 * @return array{files:int,bytes:int} Copies made lighter and bytes saved.
 */
function mankai_light_images_drop_camera_data( $attachment_id, $meta = false ) {
	$done = array(
		'files' => 0,
		'bytes' => 0,
	);
	if ( false === $meta ) {
		$meta = wp_get_attachment_metadata( absint( $attachment_id ) );
	}
	foreach ( mankai_light_images_copy_paths( $attachment_id, is_array( $meta ) ? $meta : array() ) as $path ) {
		$saved = mankai_light_jpeg_strip_file( $path );
		if ( $saved > 0 ) {
			++$done['files'];
			$done['bytes'] += $saved;
		}
	}
	return $done;
}

/**
 * A new upload (or copies made again): its smaller copies lose their camera data as WordPress finishes them.
 *
 * @param array<string,mixed>|mixed $meta          The metadata WordPress is about to save.
 * @param int                       $attachment_id Attachment ID.
 * @return array<string,mixed>|mixed The metadata, unchanged.
 */
function mankai_light_images_on_new_copies( $meta, $attachment_id ) {
	if ( is_array( $meta ) && mankai_light_images_enabled() ) {
		mankai_light_images_drop_camera_data( $attachment_id, $meta );
	}
	return $meta;
}
