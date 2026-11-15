<?php
/**
 * The streaming ZIP behind the client's Download all: stored, not compressed (photos are
 * compressed already), written straight to the browser with its exact size up front and no file
 * on disk. Each photo's CRC-32 comes from its blob row (worked out at ingest, ingest.php); one
 * that isn't known yet is worked out when its header is sent and kept for next time. ZIP64 records
 * are added only when an archive needs them (a file or the archive past 4 GB, or more than 65,535
 * files). A gallery past 2 GB is split into parts (filter mankai_portal_gallery_zip_part_bytes).
 *
 * The archive is described as byte segments (range-stream.php), so a Range request for any part
 * of it can be answered and a stopped download can resume.
 *
 * Loaded from image-proxy.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The most a 32-bit ZIP field holds; a bigger value moves to a ZIP64 record.
 */
const MANKAI_GALLERY_ZIP_MAX32 = 0xFFFFFFFF;

/**
 * DOS date and time (as a ZIP header stores them) of a Unix time, in UTC; 1980 at the earliest.
 *
 * @param int $mtime Unix time.
 * @return array{0:int,1:int} Time, date.
 */
function mankai_gallery_zip_dos_time( $mtime ) {
	$mtime = max( 315532800, (int) $mtime ); // 1980-01-01, the first DOS date.
	$parts = array_map( 'intval', explode( ' ', gmdate( 'Y n j G i s', $mtime ) ) );
	$time  = ( $parts[3] << 11 ) | ( $parts[4] << 5 ) | intdiv( $parts[5], 2 );
	$date  = ( ( $parts[0] - 1980 ) << 9 ) | ( $parts[1] << 5 ) | $parts[2];
	return array( $time, $date );
}

/**
 * An entry's CRC-32: the one it came with, else read from its file (and handed to its on_crc
 * callback, which keeps it on the blob row).
 *
 * @param array<string,mixed> $entry Entry (see mankai_gallery_zip_layout()), updated in place.
 * @return int
 */
function mankai_gallery_zip_entry_crc( array &$entry ) {
	if ( null === ( $entry['crc'] ?? null ) ) {
		if ( isset( $entry['data'] ) ) {
			$entry['crc'] = (int) hexdec( hash( 'crc32b', (string) $entry['data'] ) );
		} else {
			$crc          = mankai_gallery_zip_file_crc( (string) $entry['path'] );
			$entry['crc'] = null === $crc ? 0 : $crc;
			if ( null !== $crc && isset( $entry['on_crc'] ) && is_callable( $entry['on_crc'] ) ) {
				call_user_func( $entry['on_crc'], $entry['crc'] );
			}
		}
	}
	return (int) $entry['crc'];
}

/**
 * A file's CRC-32, read in 8 MB steps with a fresh time limit for each, so working out many missing
 * CRCs (a range that starts past the files, say) never runs into the request's limit.
 *
 * @param string $path File.
 * @return int|null Null when the file can't be read.
 */
function mankai_gallery_zip_file_crc( $path ) {
	$handle = is_file( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads a large file in steps.
	if ( ! $handle ) {
		return null;
	}
	$hash = hash_init( 'crc32b' );
	while ( ! feof( $handle ) ) {
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- each step of a long download gets its own limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
			set_time_limit( 60 );
		}
		$bytes = fread( $handle, 8388608 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see fopen above.
		if ( false === $bytes ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
			return null;
		}
		hash_update( $hash, $bytes );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
	return (int) hexdec( hash_final( $hash ) );
}

/**
 * One entry's local file header (sent right before its bytes).
 *
 * @param array<string,mixed> $entry Entry, with its crc known.
 * @param bool                $big   Whether its sizes go in a ZIP64 record.
 * @return string
 */
function mankai_gallery_zip_local_header( array $entry, $big ) {
	list( $time, $date ) = mankai_gallery_zip_dos_time( (int) $entry['mtime'] );
	$size                = (int) $entry['size'];
	$name                = (string) $entry['name'];
	$extra               = $big ? pack( 'vvPP', 0x0001, 16, $size, $size ) : '';
	return pack( 'VvvvvvVVVvv', 0x04034b50, $big ? 45 : 20, 0x0800, 0, $time, $date, (int) $entry['crc'], $big ? MANKAI_GALLERY_ZIP_MAX32 : $size, $big ? MANKAI_GALLERY_ZIP_MAX32 : $size, strlen( $name ), strlen( $extra ) ) . $name . $extra;
}

/**
 * One entry's central directory header.
 *
 * @param array<string,mixed> $entry  Entry, with its crc known.
 * @param int                 $offset Where its local header starts.
 * @param bool                $big    Whether its sizes are ZIP64.
 * @param bool                $far    Whether its offset is ZIP64.
 * @return string
 */
function mankai_gallery_zip_central_header( array $entry, $offset, $big, $far ) {
	list( $time, $date ) = mankai_gallery_zip_dos_time( (int) $entry['mtime'] );
	$size                = (int) $entry['size'];
	$name                = (string) $entry['name'];
	$fields              = ( $big ? pack( 'PP', $size, $size ) : '' ) . ( $far ? pack( 'P', (int) $offset ) : '' );
	$extra               = '' === $fields ? '' : pack( 'vv', 0x0001, strlen( $fields ) ) . $fields;
	$version             = ( $big || $far ) ? 45 : 20;
	return pack(
		'VvvvvvvVVVvvvvvVV',
		0x02014b50,
		$version,
		$version,
		0x0800,
		0,
		$time,
		$date,
		(int) $entry['crc'],
		$big ? MANKAI_GALLERY_ZIP_MAX32 : $size,
		$big ? MANKAI_GALLERY_ZIP_MAX32 : $size,
		strlen( $name ),
		strlen( $extra ),
		0,
		0,
		0,
		0,
		$far ? MANKAI_GALLERY_ZIP_MAX32 : (int) $offset
	) . $name . $extra;
}

/**
 * The end of the archive: the ZIP64 end record and locator when needed, then the end record.
 *
 * @param int  $count     Entries.
 * @param int  $cd_offset Where the central directory starts.
 * @param int  $cd_size   Its length.
 * @param bool $zip64     Whether the ZIP64 records are written.
 * @return string
 */
function mankai_gallery_zip_end_records( $count, $cd_offset, $cd_size, $zip64 ) {
	$out = '';
	if ( $zip64 ) {
		$out .= pack( 'VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $cd_size, $cd_offset );
		$out .= pack( 'VVPV', 0x07064b50, 0, $cd_offset + $cd_size, 1 );
	}
	return $out . pack( 'VvvvvVVv', 0x06054b50, 0, 0, min( $count, 0xFFFF ), min( $count, 0xFFFF ), min( $cd_size, MANKAI_GALLERY_ZIP_MAX32 ), min( $cd_offset, MANKAI_GALLERY_ZIP_MAX32 ), 0 );
}

/**
 * Lay an archive out as byte segments with its exact size. Headers are rendered when they are
 * sent, so a CRC that isn't known yet is read from its file just before that file goes out.
 *
 * @param array<int,array<string,mixed>> $entries {
 *     name: name in the archive (UTF-8), size: bytes, mtime: Unix time, crc: int|null,
 *     path: file on disk (or data: the bytes), on_crc?: callable( int $crc ) to keep a CRC worked out.
 * }.
 * @param bool                           $force_zip64 Write ZIP64 records even when not needed (tests).
 * @return array{segments:array<int,array<string,mixed>>,size:int,zip64:bool,count:int}
 */
function mankai_gallery_zip_layout( array $entries, $force_zip64 = false ) {
	$entries = array_values( $entries );
	$box     = new ArrayObject( $entries );
	$count   = count( $entries );
	$seg     = array();
	$pos     = 0;
	$places  = array();
	$zip64   = (bool) $force_zip64 || $count >= 0xFFFF;
	foreach ( $entries as $i => $entry ) {
		$big        = $force_zip64 || (int) $entry['size'] >= MANKAI_GALLERY_ZIP_MAX32;
		$places[]   = array( $pos, $big, $force_zip64 || $pos >= MANKAI_GALLERY_ZIP_MAX32 );
		$zip64      = $zip64 || $big || $pos >= MANKAI_GALLERY_ZIP_MAX32;
		$header_len = 30 + strlen( (string) $entry['name'] ) + ( $big ? 20 : 0 );
		$seg[]      = array(
			'type'   => 'call',
			'length' => $header_len,
			'fn'     => static function () use ( $box, $i, $big ) {
				$item = $box[ $i ];
				mankai_gallery_zip_entry_crc( $item );
				$box[ $i ] = $item;
				return mankai_gallery_zip_local_header( $item, $big );
			},
		);
		$seg[]      = isset( $entry['data'] ) ? array(
			'type' => 'data',
			'data' => (string) $entry['data'],
		) : array(
			'type'   => 'file',
			'path'   => (string) $entry['path'],
			'length' => (int) $entry['size'],
		);
		$pos       += $header_len + (int) $entry['size'];
	}
	$cd_offset = $pos;
	$cd_size   = 0;
	foreach ( $entries as $i => $entry ) {
		$cd_size += 46 + strlen( (string) $entry['name'] ) + ( $places[ $i ][1] ? 16 : 0 ) + ( $places[ $i ][2] ? 8 : 0 ) + ( $places[ $i ][1] || $places[ $i ][2] ? 4 : 0 );
	}
	$zip64 = $zip64 || $cd_offset >= MANKAI_GALLERY_ZIP_MAX32 || $cd_size >= MANKAI_GALLERY_ZIP_MAX32;
	$tail  = ( $zip64 ? 76 : 0 ) + 22;
	$seg[] = array(
		'type'   => 'call',
		'length' => $cd_size + $tail,
		'fn'     => static function () use ( $box, $places, $count, $cd_offset, $cd_size, $zip64 ) {
			$out = '';
			foreach ( $places as $i => $place ) {
				$item = $box[ $i ];
				mankai_gallery_zip_entry_crc( $item );
				$box[ $i ] = $item;
				$out      .= mankai_gallery_zip_central_header( $item, $place[0], $place[1], $place[2] );
			}
			return $out . mankai_gallery_zip_end_records( $count, $cd_offset, $cd_size, $zip64 );
		},
	);
	return array(
		'segments' => $seg,
		'size'     => $cd_offset + $cd_size + $tail,
		'zip64'    => $zip64,
		'count'    => $count,
	);
}

/**
 * Split entries into parts of at most $limit bytes of files each (a file bigger than that gets a
 * part of its own), keeping their order.
 *
 * @param array<int,array<string,mixed>> $entries Entries.
 * @param int                            $limit   Bytes per part.
 * @return array<int,array<int,array<string,mixed>>>
 */
function mankai_gallery_zip_split( array $entries, $limit ) {
	$parts = array();
	$part  = array();
	$bytes = 0;
	foreach ( $entries as $entry ) {
		$size = (int) $entry['size'];
		if ( $part && $bytes + $size > (int) $limit ) {
			$parts[] = $part;
			$part    = array();
			$bytes   = 0;
		}
		$part[] = $entry;
		$bytes += $size;
	}
	if ( $part ) {
		$parts[] = $part;
	}
	return $parts;
}

/**
 * Send an archive of these entries as the response and say whether it all went. HEAD, ranges and
 * If-Range work as for any gallery file; the ETag follows the names, sizes and times, so a resumed
 * download picks up only while the archive is still the same.
 *
 * @param array<int,array<string,mixed>> $entries  Entries (see mankai_gallery_zip_layout()).
 * @param string                         $filename Name to save it as.
 * @return bool False when the browser went away before the end.
 */
function mankai_gallery_zip_send( array $entries, $filename ) {
	$layout = mankai_gallery_zip_layout( $entries );
	$stamp  = array();
	$newest = 0;
	foreach ( $entries as $entry ) {
		$stamp[] = array( (string) $entry['name'], (int) $entry['size'], (int) $entry['mtime'] );
		$newest  = max( $newest, (int) $entry['mtime'] );
	}
	return mankai_gallery_range_send(
		$layout['segments'],
		$layout['size'],
		array(
			'type'          => 'application/zip',
			'disposition'   => 'attachment',
			'filename'      => (string) $filename,
			'etag'          => '"z' . md5( (string) wp_json_encode( $stamp ) ) . '"',
			'last_modified' => $newest,
			'cache'         => 'private, no-cache',
		)
	);
}
