<?php
/**
 * Dropping a JPEG's camera data without touching its picture.
 *
 * A JPEG starts with tagged blocks (APP segments) before its picture data. WordPress copies two of them into every
 * smaller copy it makes: Exif (camera, lens, settings, often the GPS place the photo was taken) and XMP (the editing
 * app's notes), together about 36 KB a copy. Here those blocks are cut out and every other byte is kept as it was:
 * the picture is not decoded or saved again, so it looks exactly the same. Kept: the colour profile (APP2), the
 * copyright block (APP13), Adobe's colour-transform flag (APP14), and an Exif block whose turn flag (orientation) asks
 * for a turn, or that can't be read, since a viewer would then show the copy turned the wrong way.
 *
 * Loaded from light-images.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The orientation an Exif block asks for (1 to 8), 0 when it has none, -1 when it can't be read.
 *
 * @param string $payload The APP1 segment's content, after its length.
 * @return int
 */
function mankai_light_jpeg_exif_orientation( $payload ) {
	$payload = (string) $payload;
	if ( 0 !== strncmp( $payload, "Exif\0\0", 6 ) ) {
		return -1;
	}
	$tiff  = substr( $payload, 6 );
	$order = substr( $tiff, 0, 2 );
	if ( strlen( $tiff ) < 8 || ( 'II' !== $order && 'MM' !== $order ) ) {
		return -1;
	}
	$short = 'II' === $order ? 'v' : 'n';
	$long  = 'II' === $order ? 'V' : 'N';
	$ifd   = (int) unpack( $long, substr( $tiff, 4, 4 ) )[1];
	if ( $ifd < 8 || $ifd + 2 > strlen( $tiff ) ) {
		return -1;
	}
	$count = (int) unpack( $short, substr( $tiff, $ifd, 2 ) )[1];
	for ( $k = 0; $k < $count; $k++ ) {
		$at = $ifd + 2 + 12 * $k;
		if ( $at + 12 > strlen( $tiff ) ) {
			return -1;
		}
		if ( 0x0112 === (int) unpack( $short, substr( $tiff, $at, 2 ) )[1] ) {
			$turn = (int) unpack( $short, substr( $tiff, $at + 8, 2 ) )[1];
			return $turn >= 1 && $turn <= 8 ? $turn : -1;
		}
	}
	return 0;
}

/**
 * Whether an APP1 block is one this file drops: XMP, or Exif that asks for no turn.
 *
 * @param string $payload The APP1 segment's content, after its length.
 * @return bool
 */
function mankai_light_jpeg_app1_droppable( $payload ) {
	$payload = (string) $payload;
	if ( 0 === strncmp( $payload, "http://ns.adobe.com/xap/1.0/\0", 29 ) || 0 === strncmp( $payload, "http://ns.adobe.com/xmp/extension/\0", 35 ) ) {
		return true;
	}
	if ( 0 === strncmp( $payload, "Exif\0\0", 6 ) ) {
		return in_array( mankai_light_jpeg_exif_orientation( $payload ), array( 0, 1 ), true );
	}
	return false;
}

/**
 * The same JPEG without its camera data, or '' when there is none to drop or the file isn't laid out as expected
 * (then it is left as it is).
 *
 * @param string $bytes The JPEG.
 * @return string
 */
function mankai_light_jpeg_strip( $bytes ) {
	$bytes = (string) $bytes;
	$len   = strlen( $bytes );
	if ( $len < 4 || "\xFF\xD8" !== substr( $bytes, 0, 2 ) ) {
		return '';
	}
	$out     = "\xFF\xD8";
	$dropped = false;
	$i       = 2;
	while ( $i + 4 <= $len ) {
		if ( "\xFF" !== $bytes[ $i ] ) {
			return '';
		}
		// Fill bytes: a marker may be preceded by extra 0xFF.
		while ( $i + 2 < $len && "\xFF" === $bytes[ $i + 1 ] ) {
			++$i;
		}
		$marker = ord( $bytes[ $i + 1 ] );
		if ( 0xDA === $marker ) {
			// The picture data starts here: everything from it on, and anything after the end, is kept as it is.
			return $dropped ? $out . substr( $bytes, $i ) : '';
		}
		if ( in_array( $marker, array( 0x01, 0xD8, 0xD9 ), true ) || ( $marker >= 0xD0 && $marker <= 0xD7 ) || $i + 4 > $len ) {
			return '';
		}
		$seg = (int) unpack( 'n', substr( $bytes, $i + 2, 2 ) )[1];
		if ( $seg < 2 || $i + 2 + $seg > $len ) {
			return '';
		}
		if ( 0xE1 === $marker && mankai_light_jpeg_app1_droppable( substr( $bytes, $i + 4, $seg - 2 ) ) ) {
			$dropped = true;
		} else {
			$out .= substr( $bytes, $i, $seg + 2 );
		}
		$i += $seg + 2;
	}
	return '';
}

/**
 * Drop the camera data from one JPEG file in place. The lighter file is written next to it and moved over it, and
 * only when it still reads as the same picture size, so a failure leaves the file as it was.
 *
 * @param string $path The file.
 * @return int Bytes saved (0 when the file was left as it was).
 */
function mankai_light_jpeg_strip_file( $path ) {
	$path = (string) $path;
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) || ! wp_is_writable( $path ) ) {
		return 0;
	}
	$size = (int) filesize( $path );
	if ( $size < 4 || $size > 32 * MB_IN_BYTES ) {
		return 0;
	}
	$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local upload, read whole to be rewritten.
	$out   = mankai_light_jpeg_strip( $bytes );
	if ( '' === $out ) {
		return 0;
	}
	$was = getimagesizefromstring( $bytes );
	$now = getimagesizefromstring( $out );
	if ( ! $was || ! $now || $was[0] !== $now[0] || $was[1] !== $now[1] ) {
		return 0;
	}
	$part = $path . '.mankai-part';
	if ( strlen( $out ) !== file_put_contents( $part, $out ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- written next to the copy it replaces, then moved over it.
		wp_delete_file( $part );
		return 0;
	}
	if ( ! @rename( $part, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- same folder; a failure leaves the copy as it was.
		wp_delete_file( $part );
		return 0;
	}
	clearstatcache( true, $path );
	return $size - strlen( $out );
}
