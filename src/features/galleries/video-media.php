<?php
/**
 * A gallery's videos: their files behind the gallery proxy (the stream and the download, the poster's thumb and
 * view) and their facts (length, codec, picture size, poster). Free on purpose (2026-11-12): videos a studio
 * already put in a gallery keep playing for its clients with or without the Pro plugin. Adding videos (the video
 * upload types, the size limit, the upload check, the poster tools) is the Pro video module's (src/pro/gallery-video/).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter mankai_gallery_proxy_variants: signed URLs may name "stream" (for a video blob).
 *
 * @param string[] $variants Variants added so far.
 * @return string[]
 */
function mankai_gallery_video_variants( $variants ) {
	$variants   = is_array( $variants ) ? $variants : array();
	$variants[] = 'stream';
	return $variants;
}

/**
 * Whether a blob of a gallery is a video.
 *
 * @param int $blob_id Blob ID.
 * @return bool
 */
function mankai_gallery_video_is_video_blob( $blob_id ) {
	return function_exists( 'mankai_gallery_image_is_video' ) && mankai_gallery_image_is_video( array( 'blob_id' => absint( $blob_id ) ) );
}

/**
 * A video blob's stored original (original.mp4, .mov or .webm), '' when missing.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob ID.
 * @return string
 */
function mankai_gallery_video_original( $gallery_id, $blob_id ) {
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir ) {
		return '';
	}
	foreach ( array_keys( mankai_gallery_video_types() ) as $ext ) {
		$path = wp_normalize_path( $dir . '/original.' . $ext );
		if ( is_file( $path ) && is_readable( $path ) && function_exists( 'mankai_gallery_path_is_safe' ) && mankai_gallery_path_is_safe( $path ) ) {
			return $path;
		}
	}
	return '';
}

/**
 * The plain poster a video shows until it has one of its own.
 *
 * @return string
 */
function mankai_gallery_video_placeholder_path() {
	return wp_normalize_path( dirname( __DIR__, 3 ) . '/assets/img/gallery-video-placeholder.png' );
}

/**
 * Filter mankai_gallery_blob_serve_path: answer for a video's files.
 *
 * @param string $path       What free code found ('' for anything but a photo's files).
 * @param int    $gallery_id Gallery post ID.
 * @param int    $blob_id    Blob ID.
 * @param string $variant    thumb|view|full|stream.
 * @return string
 */
function mankai_gallery_video_serve_path( $path, $gallery_id, $blob_id, $variant ) {
	if ( ! mankai_gallery_video_is_video_blob( $blob_id ) ) {
		return 'stream' === $variant ? '' : (string) $path; // Photos have no stream.
	}
	if ( 'stream' === $variant || 'full' === $variant ) {
		return mankai_gallery_video_original( $gallery_id, $blob_id );
	}
	if ( '' !== (string) $path ) {
		return (string) $path; // thumb.jpg or view.jpg, made from the poster.
	}
	if ( mankai_gallery_video_poster_derivatives( $gallery_id, $blob_id ) ) {
		$dir  = mankai_gallery_blob_dir( $gallery_id, $blob_id );
		$file = wp_normalize_path( $dir . '/' . ( 'thumb' === $variant ? 'thumb' : 'view' ) . '.jpg' );
		if ( is_file( $file ) ) {
			return $file;
		}
	}
	return mankai_gallery_video_placeholder_path();
}

/**
 * Filter mankai_gallery_serve_content_type: a streamed .mov goes out as video/mp4 (browsers other than
 * Safari refuse video/quicktime but play the same H.264 file as MP4).
 *
 * @param string $type       Type chosen so far ('' = by extension).
 * @param string $path       File about to be sent.
 * @param string $variant    Variant.
 * @param int    $gallery_id Gallery post ID.
 * @param int    $blob_id    Blob ID.
 * @return string
 */
function mankai_gallery_video_content_type( $type, $path, $variant, $gallery_id, $blob_id ) {
	unset( $gallery_id, $blob_id );
	if ( 'stream' !== $variant ) {
		return (string) $type;
	}
	$ext = strtolower( pathinfo( (string) $path, PATHINFO_EXTENSION ) );
	if ( 'webm' === $ext ) {
		return 'video/webm';
	}
	return in_array( $ext, array( 'mp4', 'mov' ), true ) ? 'video/mp4' : (string) $type;
}

/**
 * A video's facts for its tiles and cards: length, codec, picture size, poster state.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob ID.
 * @return array{duration_ms:int,codec:string,width:int,height:int,has_poster:bool}
 */
function mankai_gallery_video_facts( $gallery_id, $blob_id ) {
	$map = function_exists( 'mankai_gallery_blob_dimensions_map' ) ? mankai_gallery_blob_dimensions_map( array( absint( $blob_id ) ) ) : array();
	$row = $map[ absint( $blob_id ) ] ?? array();
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	return array(
		'duration_ms' => (int) ( $row['duration_ms'] ?? 0 ),
		'codec'       => (string) ( $row['codec'] ?? '' ),
		'width'       => (int) ( $row['width'] ?? 0 ),
		'height'      => (int) ( $row['height'] ?? 0 ),
		'has_poster'  => '' !== $dir && is_file( $dir . '/poster.jpg' ),
	);
}

/**
 * A video's length the way players write it: 0:42, 12:05, 1:02:03. '' when unknown.
 *
 * @param int $ms Milliseconds.
 * @return string
 */
function mankai_gallery_video_time_text( $ms ) {
	$secs = (int) round( max( 0, (int) $ms ) / 1000 );
	if ( $secs < 1 ) {
		return '';
	}
	$h = intdiv( $secs, 3600 );
	$m = intdiv( $secs % 3600, 60 );
	$s = $secs % 60;
	return $h > 0 ? sprintf( '%d:%02d:%02d', $h, $m, $s ) : sprintf( '%d:%02d', $m, $s );
}

/**
 * A video's length for screen readers: "1 minute 5 seconds".
 *
 * @param int $ms Milliseconds.
 * @return string
 */
function mankai_gallery_video_time_words( $ms ) {
	$secs  = (int) round( max( 0, (int) $ms ) / 1000 );
	$parts = array();
	$mins  = intdiv( $secs, 60 );
	if ( $mins > 0 ) {
		/* translators: %d: minutes */
		$parts[] = sprintf( _n( '%d minute', '%d minutes', $mins, 'mankai-crm' ), $mins );
	}
	if ( $secs % 60 > 0 || ! $parts ) {
		/* translators: %d: seconds */
		$parts[] = sprintf( _n( '%d second', '%d seconds', $secs % 60, 'mankai-crm' ), $secs % 60 );
	}
	return implode( ' ', $parts );
}

/**
 * The note a video gets when it may not play everywhere (HEVC), '' otherwise.
 *
 * @param string $codec Codec from the file (h264, hevc, ...).
 * @return string
 */
function mankai_gallery_video_codec_note( $codec ) {
	return 'hevc' === $codec ? __( 'May not play in Chrome, Firefox or on many Windows PCs. Re-export as H.264 MP4.', 'mankai-crm' ) : '';
}

/**
 * Picture shape for a tile's --ar, 16:9 while the video's size isn't known.
 *
 * @param int $width  Width.
 * @param int $height Height.
 * @return float
 */
function mankai_gallery_video_ratio( $width, $height ) {
	return ( $width > 0 && $height > 0 ) ? round( $width / $height, 4 ) : round( 16 / 9, 4 );
}

/**
 * The video files galleries take, by extension.
 *
 * @return array<string,string>
 */
function mankai_gallery_video_types() {
	return array(
		'mp4'  => 'video/mp4',
		'mov'  => 'video/quicktime',
		'webm' => 'video/webm',
	);
}

/**
 * Make a video's thumb.jpg (320) and view.jpg (1600) from its poster.jpg.
 *
 * @param int  $gallery_id Gallery post ID.
 * @param int  $blob_id    Blob ID.
 * @param bool $force      Rewrite them even when they exist.
 * @return bool Whether both exist afterwards.
 */
function mankai_gallery_video_poster_derivatives( $gallery_id, $blob_id, $force = false ) {
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir || ! is_file( $dir . '/poster.jpg' ) || ! function_exists( 'mankai_gallery_ingest_resize_to_jpeg' ) ) {
		return false;
	}
	$ok = true;
	foreach ( array(
		'thumb' => array( 320, 70 ),
		'view'  => array( 1600, 82 ),
	) as $name => $spec ) {
		$file = $dir . '/' . $name . '.jpg';
		if ( $force || ! is_file( $file ) ) {
			$ok = mankai_gallery_ingest_resize_to_jpeg( $dir . '/poster.jpg', $file, $spec[0], $spec[1] ) && $ok;
		}
	}
	return $ok && is_file( $dir . '/thumb.jpg' ) && is_file( $dir . '/view.jpg' );
}

add_filter( 'mankai_gallery_proxy_variants', 'mankai_gallery_video_variants' );
add_filter( 'mankai_gallery_blob_serve_path', 'mankai_gallery_video_serve_path', 10, 4 );
add_filter( 'mankai_gallery_serve_content_type', 'mankai_gallery_video_content_type', 10, 5 );
