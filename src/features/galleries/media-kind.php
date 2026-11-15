<?php
/**
 * Photos and videos in a gallery. A gallery row is a video when its blob's kind is 'video' (blobs
 * table 1.1.0); media-library rows and older blobs are photos. Adding videos is the Pro video module's
 * (src/pro/gallery-video/), which says so through the mankai_gallery_video_enabled filter; videos already in a
 * gallery are shown and played with or without it (video-media.php, video-client.php, video-editor-tile.php).
 *
 * The rules that hold with or without Pro live here, in free code:
 * - videos are never picked, printed, put in Download all, or counted as photos;
 * - client pages and the editor show every row, videos included (mankai_gallery_visible_rows()).
 *
 * Loaded from blobs.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Pro video module is on: it adds videos (upload types, size limit, poster tools). Videos already in a
 * gallery are shown either way.
 *
 * @return bool
 */
function mankai_gallery_video_enabled() {
	return function_exists( 'apply_filters' ) && (bool) apply_filters( 'mankai_gallery_video_enabled', false );
}

/**
 * Which of these blobs are videos, in one query (remembered for the rest of the request).
 *
 * @param int[] $blob_ids Blob PKs.
 * @return array<int,bool> Blob id => true for each video among them.
 */
function mankai_gallery_blob_video_ids( array $blob_ids ) {
	static $known = array();
	$blob_ids     = array_values( array_unique( array_filter( array_map( 'absint', $blob_ids ) ) ) );
	$ask          = array_values( array_diff( $blob_ids, array_keys( $known ) ) );
	if ( $ask && function_exists( 'mankai_gallery_blobs_has_media_columns' ) && mankai_gallery_blobs_has_media_columns() && mankai_gallery_blobs_table_exists() ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE kind = 'video' AND id IN (" . implode( ',', array_fill( 0, count( $ask ), '%d' ) ) . ')', array_merge( array( mankai_gallery_blobs_table() ), $ask ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- one %d placeholder per id.
		foreach ( $ask as $id ) {
			$known[ $id ] = false;
		}
		foreach ( (array) $rows as $id ) {
			$known[ absint( $id ) ] = true;
		}
	}
	$out = array();
	foreach ( $blob_ids as $id ) {
		if ( ! empty( $known[ $id ] ) ) {
			$out[ $id ] = true;
		}
	}
	return $out;
}

/**
 * A gallery's rows split into photos and videos, each in gallery order.
 *
 * @param array<int,array<string,mixed>> $images Gallery image rows.
 * @return array{photos:array<int,array<string,mixed>>,videos:array<int,array<string,mixed>>}
 */
function mankai_gallery_images_split( array $images ) {
	$videos = mankai_gallery_blob_video_ids( array_map( static fn( $img ) => is_array( $img ) ? absint( $img['blob_id'] ?? 0 ) : 0, $images ) );
	$out    = array(
		'photos' => array(),
		'videos' => array(),
	);
	foreach ( $images as $img ) {
		if ( ! is_array( $img ) ) {
			continue;
		}
		$out[ isset( $videos[ absint( $img['blob_id'] ?? 0 ) ] ) ? 'videos' : 'photos' ][] = $img;
	}
	return $out;
}

/**
 * Whether one gallery row is a video.
 *
 * @param array<string,mixed> $img Gallery image row.
 * @return bool
 */
function mankai_gallery_image_is_video( $img ) {
	$blob_id = is_array( $img ) ? absint( $img['blob_id'] ?? 0 ) : 0;
	return $blob_id > 0 && isset( mankai_gallery_blob_video_ids( array( $blob_id ) )[ $blob_id ] );
}

/**
 * The photos only: what picks, prints, Download all and photo counts go by.
 *
 * @param array<int,array<string,mixed>> $images Gallery image rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_photo_rows( array $images ) {
	return mankai_gallery_images_split( $images )['photos'];
}

/**
 * What client pages and the editor show: every row, photos and videos.
 *
 * @param array<int,array<string,mixed>> $images Gallery image rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_visible_rows( array $images ) {
	$split = mankai_gallery_images_split( $images ); // Also remembers every row's kind for the tiles drawn next.
	unset( $split );
	return array_values( $images );
}

/**
 * A file size in words, the way the editor's uploader writes it: 850 KB, 12.4 MB, 1.2 GB.
 *
 * @param int|float $bytes Bytes.
 * @return string
 */
function mankai_gallery_size_text( $bytes ) {
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
	$value = max( 0.0, (float) $bytes );
	$unit  = 0;
	while ( $value >= 1024 && $unit < 4 ) {
		$value /= 1024;
		++$unit;
	}
	$digits = ( $unit >= 2 && $value < 100 ) ? 1 : 0;
	$text   = function_exists( 'number_format_i18n' ) ? number_format_i18n( $value, $digits ) : number_format( $value, $digits );
	return preg_replace( '/[.,]0$/', '', (string) $text ) . ' ' . $units[ $unit ];
}

/**
 * How much a gallery holds, in words: "12 photos", "2 videos", "12 photos and 2 videos".
 *
 * @param array<int,array<string,mixed>> $images Gallery image rows.
 * @return string
 */
function mankai_gallery_media_count_text( array $images ) {
	$split  = mankai_gallery_images_split( $images );
	$photos = count( $split['photos'] );
	$videos = count( $split['videos'] );
	/* translators: %d: number of photos */
	$photo_text = sprintf( _n( '%d photo', '%d photos', $photos, 'mankai-crm' ), $photos );
	if ( $videos < 1 ) {
		return $photo_text;
	}
	/* translators: %d: number of videos */
	$video_text = sprintf( _n( '%d video', '%d videos', $videos, 'mankai-crm' ), $videos );
	if ( $photos < 1 ) {
		return $video_text;
	}
	/* translators: 1: "12 photos", 2: "2 videos" */
	return sprintf( __( '%1$s and %2$s', 'mankai-crm' ), $photo_text, $video_text );
}
