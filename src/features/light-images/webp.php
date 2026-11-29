<?php
/**
 * WebP copies of the media library's resized photos, kept beside the JPEGs.
 *
 * A browser shows a photo from one of the smaller copies WordPress made (300, 768, 1024, 1536 px wide). Each of those
 * is also made as a WebP, drawn fresh from the "-scaled" copy (or the original when there is none) at quality 82:
 * a WebP made from the JPEG copy would be compressed twice and look worse. A WebP is kept only when it is smaller
 * than its JPEG. Nothing is replaced: the JPEGs stay for email, PDFs, feeds and downloads, and the original and the
 * "-scaled" copy are never touched. Private client files are skipped (mankai_light_images_copy_paths()).
 *
 * Which copies have a WebP is kept in a post meta of the plugin's own, never in WordPress's size data. The work is
 * never done inside an upload or a page: webp-queue.php runs it from WP-Cron. webp-serve.php prints the WebP in
 * pages a browser opens.
 *
 * Loaded from light-images.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post meta that remembers a photo's WebP copies: sig (the JPEG copies they were made for), dir (the uploads
 * folder, relative), files (JPEG file name => WebP file name), jpeg and webp (bytes of those copies).
 */
const MANKAI_LIGHT_WEBP_META = '_mankai_light_webp';

/**
 * The quality the WebP copies are made at: it beats the JPEG copies' look at about a quarter fewer bytes.
 */
const MANKAI_LIGHT_WEBP_QUALITY = 82;

add_action( 'delete_attachment', 'mankai_light_webp_forget', 9 );
add_filter( 'wp_update_attachment_metadata', 'mankai_light_webp_on_metadata_update', 20, 2 );

/**
 * Whether the WebP copies are made and printed. A studio that wants only JPEGs returns false.
 *
 * @return bool
 */
function mankai_light_webp_enabled() {
	/**
	 * Filters whether the media library's resized photos also get WebP copies, and pages print them.
	 *
	 * @param bool $on Default true.
	 */
	return (bool) apply_filters( 'mankai_light_images_webp', true );
}

/**
 * Whether the server's image editor can write WebP.
 *
 * @return bool
 */
function mankai_light_webp_supported() {
	return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
}

/**
 * A photo's WebP record.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{sig:string,dir:string,files:array<string,string>,jpeg:int,webp:int}|array{} Empty when never tried.
 */
function mankai_light_webp_record( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$rec           = $attachment_id ? get_post_meta( $attachment_id, MANKAI_LIGHT_WEBP_META, true ) : '';
	if ( ! is_array( $rec ) ) {
		return array();
	}
	return array(
		'sig'   => (string) ( $rec['sig'] ?? '' ),
		'dir'   => (string) ( $rec['dir'] ?? '' ),
		'files' => is_array( $rec['files'] ?? null ) ? $rec['files'] : array(),
		'jpeg'  => absint( $rec['jpeg'] ?? 0 ),
		'webp'  => absint( $rec['webp'] ?? 0 ),
	);
}

/**
 * The JPEG copies of a photo that have a WebP: JPEG file name => WebP file name.
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string,string>
 */
function mankai_light_webp_files( $attachment_id ) {
	$rec = mankai_light_webp_record( $attachment_id );
	return $rec ? $rec['files'] : array();
}

/**
 * What the photo's JPEG copies look like to this feature: a change means the WebP copies are for other pictures.
 *
 * @param array<string,mixed> $meta Attachment metadata.
 * @return string
 */
function mankai_light_webp_signature( $meta ) {
	$parts = array( (string) ( $meta['file'] ?? '' ), (string) ( $meta['original_image'] ?? '' ) );
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $row ) {
		if ( is_array( $row ) ) {
			$parts[] = (string) ( $row['file'] ?? '' ) . ':' . absint( $row['width'] ?? 0 ) . 'x' . absint( $row['height'] ?? 0 );
		}
	}
	return md5( implode( '|', $parts ) );
}

/**
 * Keep a WebP only when it is smaller than its JPEG: otherwise it is deleted.
 *
 * @param string $webp_path Absolute path of the new WebP.
 * @param string $jpeg_path Absolute path of the JPEG it is a copy of.
 * @return int Bytes of the WebP kept, 0 when it was not smaller (or not there) and has been deleted.
 */
function mankai_light_webp_keep_if_smaller( $webp_path, $jpeg_path ) {
	clearstatcache();
	$webp = is_file( $webp_path ) ? (int) filesize( $webp_path ) : 0;
	$jpeg = is_file( $jpeg_path ) ? (int) filesize( $jpeg_path ) : 0;
	if ( $webp > 0 && $jpeg > 0 && $webp < $jpeg ) {
		return $webp;
	}
	if ( $webp > 0 ) {
		wp_delete_file( $webp_path );
	}
	return 0;
}

/**
 * The copies to make: the JPEG copies WordPress made and the registered size each one is.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param array<string,mixed> $meta          Attachment metadata.
 * @return array{source:string,dir:string,items:array<int,array<string,mixed>>} Nothing for a private file or a photo with no copies.
 */
function mankai_light_webp_targets( $attachment_id, $meta ) {
	$none  = array(
		'source' => '',
		'dir'    => '',
		'items'  => array(),
	);
	$paths = mankai_light_images_copy_paths( $attachment_id, $meta );
	if ( ! $paths ) {
		return $none;
	}
	$dir        = dirname( $paths[0] );
	$source     = $dir . '/' . wp_basename( (string) $meta['file'] );
	$registered = function_exists( 'wp_get_registered_image_subsizes' ) ? wp_get_registered_image_subsizes() : array();
	$items      = array();
	foreach ( (array) $meta['sizes'] as $name => $row ) {
		$file = is_array( $row ) ? (string) ( $row['file'] ?? '' ) : '';
		if ( '' === $file || ! in_array( $dir . '/' . $file, $paths, true ) || isset( $items[ $file ] ) ) {
			continue;
		}
		$items[ $file ] = array(
			'jpeg'   => $dir . '/' . $file,
			'webp'   => $dir . '/' . preg_replace( '/\.[^.]+$/', '', $file ) . '.webp',
			'width'  => absint( $row['width'] ?? 0 ),
			'height' => absint( $row['height'] ?? 0 ),
			'crop'   => ! empty( $registered[ $name ]['crop'] ),
		);
	}
	return array(
		'source' => $source,
		'dir'    => $dir,
		'items'  => $items,
	);
}

/**
 * One WebP copy, drawn fresh from the source picture.
 *
 * @param string              $source Absolute path of the "-scaled" copy (or the original).
 * @param array<string,mixed> $item   One entry of mankai_light_webp_targets().
 * @return bool Whether the file was written at the size the JPEG has.
 */
function mankai_light_webp_write( $source, $item ) {
	if ( $item['width'] < 1 || $item['height'] < 1 || file_exists( $item['webp'] ) ) {
		return false; // A file that is already there is not ours (ours were cleared first): never overwritten.
	}
	$editor = wp_get_image_editor( $source );
	if ( is_wp_error( $editor ) || is_wp_error( $editor->resize( $item['width'], $item['height'], $item['crop'] ) ) ) {
		return false;
	}
	$size = $editor->get_size();
	if ( abs( (int) $size['width'] - $item['width'] ) > 1 || abs( (int) $size['height'] - $item['height'] ) > 1 ) {
		return false;
	}
	$saved = $editor->save( $item['webp'], 'image/webp' );
	if ( is_wp_error( $saved ) || ! is_array( $saved ) ) {
		return false;
	}
	if ( 'image/webp' !== ( $saved['mime-type'] ?? '' ) || wp_normalize_path( (string) ( $saved['path'] ?? '' ) ) !== wp_normalize_path( $item['webp'] ) ) {
		wp_delete_file( (string) ( $saved['path'] ?? '' ) ); // Another plugin changed the output format.
		return false;
	}
	return true;
}

/**
 * Make a photo's WebP copies (the old ones are cleared first) and remember which exist.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{files:int,jpeg:int,webp:int} Copies kept and the bytes of them and of their JPEGs.
 */
function mankai_light_webp_make( $attachment_id ) {
	$done          = array(
		'files' => 0,
		'jpeg'  => 0,
		'webp'  => 0,
	);
	$attachment_id = absint( $attachment_id );
	$meta          = $attachment_id ? wp_get_attachment_metadata( $attachment_id ) : false;
	if ( ! $attachment_id || ! is_array( $meta ) || ! mankai_light_webp_enabled() || ! mankai_light_webp_supported() ) {
		return $done;
	}
	$targets = mankai_light_webp_targets( $attachment_id, $meta );
	mankai_light_webp_forget( $attachment_id );
	$files = array();
	if ( $targets['items'] && is_file( $targets['source'] ) ) {
		wp_raise_memory_limit( 'image' );
		$quality = static function ( $quality, $mime ) {
			return 'image/webp' === $mime ? MANKAI_LIGHT_WEBP_QUALITY : $quality;
		};
		add_filter( 'wp_editor_set_quality', $quality, 99, 2 );
		foreach ( $targets['items'] as $jpeg_name => $item ) {
			if ( mankai_light_webp_write( $targets['source'], $item ) ) {
				$bytes = mankai_light_webp_keep_if_smaller( $item['webp'], $item['jpeg'] );
				if ( $bytes > 0 ) {
					$files[ $jpeg_name ] = wp_basename( $item['webp'] );
					++$done['files'];
					$done['webp'] += $bytes;
					$done['jpeg'] += (int) filesize( $item['jpeg'] );
				}
			}
		}
		remove_filter( 'wp_editor_set_quality', $quality, 99 );
	}
	update_post_meta(
		$attachment_id,
		MANKAI_LIGHT_WEBP_META,
		array(
			'sig'   => mankai_light_webp_signature( $meta ),
			'dir'   => $targets['dir'] ? dirname( (string) $meta['file'] ) : '',
			'files' => $files,
			'jpeg'  => $done['jpeg'],
			'webp'  => $done['webp'],
		)
	);
	return $done;
}

/**
 * Delete a photo's WebP copies and forget them. Runs when the photo is deleted, when its copies are made again and
 * before new WebPs are made.
 *
 * @param int $attachment_id Attachment ID.
 * @return void
 */
function mankai_light_webp_forget( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$rec           = mankai_light_webp_record( $attachment_id );
	if ( ! $rec ) {
		return;
	}
	$uploads = wp_get_upload_dir();
	$dir     = empty( $uploads['basedir'] ) || false !== strpos( $rec['dir'], '..' ) ? '' : untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . '/' . trim( $rec['dir'], '/' );
	foreach ( $rec['files'] as $webp ) {
		$webp = (string) $webp;
		if ( '' !== $dir && wp_basename( $webp ) === $webp && preg_match( '/\.webp$/', $webp ) ) {
			wp_delete_file( $dir . '/' . $webp );
		}
	}
	delete_post_meta( $attachment_id, MANKAI_LIGHT_WEBP_META );
}

/**
 * A photo's copies were made again (a new upload, or thumbnails regenerated): the old WebPs are for the old pictures,
 * so they go and new ones are queued.
 *
 * @param array<string,mixed>|mixed $meta          The metadata WordPress is about to save.
 * @param int                       $attachment_id Attachment ID.
 * @return array<string,mixed>|mixed The metadata, unchanged.
 */
function mankai_light_webp_on_new_copies( $meta, $attachment_id ) {
	if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && mankai_light_webp_enabled() ) {
		mankai_light_webp_forget( $attachment_id );
		mankai_light_webp_queue_photo( $attachment_id );
	}
	return $meta;
}

/**
 * The photo's copies changed under it (an image edit saves new copies): redo the WebPs when they were made for others.
 *
 * @param array<string,mixed>|mixed $meta          The metadata being saved.
 * @param int                       $attachment_id Attachment ID.
 * @return array<string,mixed>|mixed The metadata, unchanged.
 */
function mankai_light_webp_on_metadata_update( $meta, $attachment_id ) {
	$rec = is_array( $meta ) ? mankai_light_webp_record( $attachment_id ) : array();
	if ( $rec && mankai_light_webp_signature( $meta ) !== $rec['sig'] ) {
		mankai_light_webp_forget( $attachment_id );
		mankai_light_webp_queue_photo( $attachment_id );
	}
	return $meta;
}
