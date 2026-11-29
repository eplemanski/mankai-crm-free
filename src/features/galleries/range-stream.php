<?php
/**
 * Byte-range streaming for gallery files: HEAD, one byte range (206) or the whole body (200), 416
 * for a range past the end, Accept-Ranges, validators (ETag, Last-Modified, If-Range), 304 when the
 * browser already has the file (If-None-Match, If-Modified-Since), a private one-hour cache lifetime,
 * and a 1 MB read loop that stops as soon as the browser goes away.
 *
 * A response body is a list of segments: bytes held in memory ('data'), bytes rendered on demand
 * ('call', a callback that returns exactly 'length' bytes) or a stretch of a file on disk ('file').
 * A single photo or video is one file segment; the client's Download all ZIP (zip-stream.php) is a
 * header, a file, a header, a file, ... and its central directory, so any byte range of it can be
 * answered too and a stopped download can resume.
 *
 * Loaded from image-proxy.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bytes read and written per step of the streaming loop.
 */
const MANKAI_GALLERY_RANGE_CHUNK = 1048576;

/**
 * Read a Range header against a body size. Only one range is honoured: several ranges, and a
 * header that isn't a byte range at all, get the whole body (a server may ignore Range).
 *
 * @param string $header Range header value ("bytes=0-499", "bytes=500-", "bytes=-500").
 * @param int    $size   Body size in bytes.
 * @return array{0:int,1:int}|null|false First and last byte (inclusive); null for the whole body; false when no byte of the range exists (416).
 */
function mankai_gallery_range_parse( $header, $size ) {
	$header = trim( (string) $header );
	$size   = max( 0, (int) $size );
	if ( '' === $header || ! preg_match( '/^bytes\s*=\s*(.+)$/i', $header, $m ) ) {
		return null;
	}
	$spec = trim( $m[1] );
	if ( false !== strpos( $spec, ',' ) || ! preg_match( '/^(\d*)\s*-\s*(\d*)$/', $spec, $r ) || ( '' === $r[1] && '' === $r[2] ) ) {
		return null;
	}
	if ( '' === $r[1] ) {
		// The last N bytes.
		$suffix = (int) $r[2];
		if ( $suffix < 1 || $size < 1 ) {
			return false;
		}
		return array( max( 0, $size - $suffix ), $size - 1 );
	}
	$start = (int) $r[1];
	if ( $start >= $size ) {
		return false;
	}
	$end = '' === $r[2] ? $size - 1 : min( (int) $r[2], $size - 1 );
	if ( $end < $start ) {
		// "bytes=9-5" is not a range at all: ignored.
		return null;
	}
	return array( $start, $end );
}

/**
 * Whether an If-Range value still names this body: its strong ETag, or its Last-Modified date.
 * When it doesn't, the Range is ignored and the whole (changed) body goes out.
 *
 * @param string $if_range      If-Range header value.
 * @param string $etag          The body's ETag, quoted ('' when it has none).
 * @param int    $last_modified The body's modification time (0 when unknown).
 * @return bool
 */
function mankai_gallery_range_if_range_matches( $if_range, $etag, $last_modified ) {
	$if_range = trim( (string) $if_range );
	if ( '' === $if_range ) {
		return true;
	}
	if ( '"' === $if_range[0] || 0 === strpos( $if_range, 'W/' ) ) {
		// A weak tag never matches for a range (RFC 9110, 13.1.5).
		return '' !== $etag && 0 !== strpos( $if_range, 'W/' ) && $if_range === $etag;
	}
	$when = strtotime( $if_range );
	return $last_modified > 0 && false !== $when && $when === (int) $last_modified;
}

/**
 * Whether the browser already has this body, so a 304 with no body answers: an If-None-Match that names its ETag (a
 * weak match is enough, RFC 9110 13.1.2), or, only when there is no If-None-Match, an If-Modified-Since no older than
 * its Last-Modified. Only GET and HEAD are answered this way.
 *
 * @param array<string,mixed> $request       method, if_none_match, if_modified_since (header values; missing = none).
 * @param string              $etag          The body's ETag, quoted ('' when it has none).
 * @param int                 $last_modified The body's modification time (0 when unknown).
 * @return bool
 */
function mankai_gallery_range_not_modified( array $request, $etag, $last_modified ) {
	if ( ! in_array( strtoupper( (string) ( $request['method'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true ) ) {
		return false;
	}
	$none_match = trim( (string) ( $request['if_none_match'] ?? '' ) );
	if ( '' !== $none_match ) {
		$bare = preg_replace( '#^W/#', '', (string) $etag );
		if ( '' === $bare ) {
			return false;
		}
		foreach ( explode( ',', $none_match ) as $tag ) {
			$tag = trim( $tag );
			if ( '*' === $tag || preg_replace( '#^W/#', '', $tag ) === $bare ) {
				return true;
			}
		}
		return false;
	}
	$since = trim( (string) ( $request['if_modified_since'] ?? '' ) );
	$when  = '' !== $since ? strtotime( $since ) : false;
	return (int) $last_modified > 0 && false !== $when && (int) $last_modified <= $when;
}

/**
 * What to answer: status, the byte span of the body to send, and the range headers. Pure: the
 * request comes in as values, so it can be checked without a web server.
 *
 * @param int                 $size    Body size in bytes.
 * @param array<string,mixed> $request method, range, if_range, if_none_match, if_modified_since (header values; missing = none).
 * @param array<string,mixed> $args    etag (quoted), last_modified (Unix time).
 * @return array{status:int,start:int,length:int,headers:array<string,string>,body:bool}
 */
function mankai_gallery_range_plan( $size, array $request, array $args = array() ) {
	if ( mankai_gallery_range_not_modified( $request, (string) ( $args['etag'] ?? '' ), (int) ( $args['last_modified'] ?? 0 ) ) ) {
		return array(
			'status'  => 304,
			'start'   => 0,
			'length'  => 0,
			'headers' => array(),
			'body'    => false,
		);
	}
	$size    = max( 0, (int) $size );
	$method  = strtoupper( (string) ( $request['method'] ?? 'GET' ) );
	$range   = mankai_gallery_range_parse( (string) ( $request['range'] ?? '' ), $size );
	$headers = array( 'Accept-Ranges' => 'bytes' );
	if ( null !== $range && ! mankai_gallery_range_if_range_matches( (string) ( $request['if_range'] ?? '' ), (string) ( $args['etag'] ?? '' ), (int) ( $args['last_modified'] ?? 0 ) ) ) {
		$range = null;
	}
	if ( false === $range ) {
		$headers['Content-Range']  = 'bytes */' . $size;
		$headers['Content-Length'] = '0';
		return array(
			'status'  => 416,
			'start'   => 0,
			'length'  => 0,
			'headers' => $headers,
			'body'    => false,
		);
	}
	$start  = null === $range ? 0 : $range[0];
	$length = null === $range ? $size : $range[1] - $range[0] + 1;
	if ( null !== $range ) {
		$headers['Content-Range'] = 'bytes ' . $range[0] . '-' . $range[1] . '/' . $size;
	}
	$headers['Content-Length'] = (string) $length;
	return array(
		'status'  => null === $range ? 200 : 206,
		'start'   => $start,
		'length'  => $length,
		'headers' => $headers,
		'body'    => 'HEAD' !== $method && $length > 0,
	);
}

/**
 * The request's method, range headers and validators.
 *
 * @return array{method:string,range:string,if_range:string,if_none_match:string,if_modified_since:string}
 */
function mankai_gallery_range_request() {
	return array(
		'method'            => mankai_request_method(),
		'range'             => mankai_request_server_text( 'HTTP_RANGE' ),
		'if_range'          => mankai_request_server_text( 'HTTP_IF_RANGE' ),
		'if_none_match'     => mankai_request_server_text( 'HTTP_IF_NONE_MATCH' ),
		'if_modified_since' => mankai_request_server_text( 'HTTP_IF_MODIFIED_SINCE' ),
	);
}

/**
 * A segment's length in bytes.
 *
 * @param array<string,mixed> $segment Segment.
 * @return int
 */
function mankai_gallery_range_segment_length( array $segment ) {
	if ( 'data' === ( $segment['type'] ?? '' ) ) {
		return strlen( (string) ( $segment['data'] ?? '' ) );
	}
	return max( 0, (int) ( $segment['length'] ?? 0 ) );
}

/**
 * Write bytes to the browser (or to $out) and say whether the browser is still there.
 *
 * @param string        $bytes Bytes.
 * @param resource|null $out   Stream to write to instead of the browser (tests).
 * @return bool False once the browser has gone away.
 */
function mankai_gallery_range_write( $bytes, $out = null ) {
	if ( '' === $bytes ) {
		return true;
	}
	if ( is_resource( $out ) ) {
		return false !== fwrite( $out, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the caller's stream, not a file on disk.
	}
	// File bytes sent as the response body: written to the output stream as they are, not printed as text.
	static $body = null;
	if ( null === $body ) {
		$body = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response body, not a file on disk.
	}
	fwrite( $body, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the response body, not a file on disk.
	flush();
	return ! connection_aborted();
}

/**
 * Stream part of a file segment in 1 MB steps. A file that has become shorter than planned is
 * padded with zero bytes, so the response still has the length it promised.
 *
 * @param array<string,mixed> $segment Segment: path, offset (default 0), length.
 * @param int                 $from    First byte of the segment to send.
 * @param int                 $count   Bytes to send.
 * @param resource|null       $out     Stream for tests.
 * @return bool False once the browser has gone away.
 */
function mankai_gallery_range_emit_file( array $segment, $from, $count, $out = null ) {
	$handle = fopen( (string) ( $segment['path'] ?? '' ), 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams a byte range of a large file; WP_Filesystem reads whole files only.
	if ( ! $handle ) {
		return mankai_gallery_range_emit_zeros( (int) $count, $out );
	}
	fseek( $handle, (int) ( $segment['offset'] ?? 0 ) + (int) $from );
	$left = (int) $count;
	$ok   = true;
	while ( $left > 0 && $ok ) {
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- each step of a long download gets its own limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
			set_time_limit( 60 ); // Each step gets its own minute; a long download is many steps.
		}
		$bytes = fread( $handle, (int) min( MANKAI_GALLERY_RANGE_CHUNK, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see fopen above.
		if ( false === $bytes || '' === $bytes ) {
			$bytes = str_repeat( "\0", (int) min( MANKAI_GALLERY_RANGE_CHUNK, $left ) );
		}
		$left -= strlen( $bytes );
		$ok    = mankai_gallery_range_write( $bytes, $out );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
	return $ok;
}

/**
 * Send zero bytes in 1 MB steps (the padding for a file that got shorter or can't be opened), each
 * step with its own time limit, stopping when the browser goes away.
 *
 * @param int           $count Bytes.
 * @param resource|null $out   Stream for tests.
 * @return bool False once the browser has gone away.
 */
function mankai_gallery_range_emit_zeros( $count, $out = null ) {
	$left = max( 0, (int) $count );
	$ok   = true;
	while ( $left > 0 && $ok ) {
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- each step of a long download gets its own limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
			set_time_limit( 60 );
		}
		$step  = (int) min( MANKAI_GALLERY_RANGE_CHUNK, $left );
		$left -= $step;
		$ok    = mankai_gallery_range_write( str_repeat( "\0", $step ), $out );
	}
	return $ok;
}

/**
 * Send bytes [$start, $start + $length) of a segment list.
 *
 * @param array<int,array<string,mixed>> $segments Segments, in order.
 * @param int                            $start    First byte.
 * @param int                            $length   Bytes to send.
 * @param resource|null                  $out      Stream to write to instead of the browser (tests).
 * @return bool False when the browser went away before the end.
 */
function mankai_gallery_range_emit( array $segments, $start, $length, $out = null ) {
	$start = max( 0, (int) $start );
	$end   = $start + max( 0, (int) $length );
	$pos   = 0;
	foreach ( $segments as $segment ) {
		$seg_start = $pos;
		$pos      += mankai_gallery_range_segment_length( $segment );
		if ( $pos <= $start || $seg_start === $pos ) {
			continue;
		}
		if ( $seg_start >= $end ) {
			break;
		}
		$from  = max( $start, $seg_start ) - $seg_start;
		$count = min( $end, $pos ) - $seg_start - $from;
		$type  = (string) ( $segment['type'] ?? '' );
		if ( 'file' === $type ) {
			$ok = mankai_gallery_range_emit_file( $segment, $from, $count, $out );
		} else {
			$bytes = 'call' === $type ? (string) call_user_func( $segment['fn'] ) : (string) ( $segment['data'] ?? '' );
			$ok    = mankai_gallery_range_write( str_pad( substr( $bytes, $from, $count ), $count, "\0" ), $out );
		}
		if ( ! $ok ) {
			return false;
		}
	}
	return true;
}

/**
 * Answer the current request with a body made of segments: status, headers, then the bytes asked
 * for (none for HEAD or a 416). Ends any output buffering first so nothing is held in memory. The
 * caller ends the request.
 *
 * @param array<int,array<string,mixed>> $segments Segments, in order.
 * @param int                            $size     Total body size.
 * @param array<string,mixed>            $args     {
 *     type: Content-Type,
 *     disposition: inline|attachment,
 *     filename: name to save as,
 *     etag: quoted ETag ('' for none),
 *     last_modified: Unix time (0 for none),
 *     cache: Cache-Control value (default "private, max-age=3600").
 * }.
 * @return bool False when the browser went away before the end.
 */
function mankai_gallery_range_send( array $segments, $size, array $args ) {
	$plan = mankai_gallery_range_plan( $size, mankai_gallery_range_request(), $args );
	// This request answers with the file and ends: an original or a video can be gigabytes, which an output buffer would
	// hold in memory, and anything a buffer already holds would corrupt the file. So the buffers are ended before the
	// first byte, the one place the plugin ends buffers it did not open; the request ends right after the file
	// (mankai_gallery_range_send()'s callers exit).
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	if ( headers_sent() ) {
		return false;
	}
	// A session or another plugin may have asked for no caching; these files carry their own rule.
	header_remove( 'Pragma' );
	header_remove( 'Expires' );
	status_header( $plan['status'] );
	header( 'Cache-Control: ' . ( '' !== (string) ( $args['cache'] ?? '' ) ? (string) $args['cache'] : 'private, max-age=3600' ) );
	if ( '' !== (string) ( $args['etag'] ?? '' ) ) {
		header( 'ETag: ' . (string) $args['etag'] );
	}
	if ( (int) ( $args['last_modified'] ?? 0 ) > 0 ) {
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) $args['last_modified'] ) . ' GMT' );
	}
	if ( 304 === $plan['status'] ) {
		return true; // The browser keeps its copy: the validators and the cache rule, no body.
	}
	header( 'Content-Type: ' . ( '' !== (string) ( $args['type'] ?? '' ) ? (string) $args['type'] : 'application/octet-stream' ) );
	header( 'X-Content-Type-Options: nosniff' );
	$name = str_replace( array( '"', "\r", "\n", '\\' ), '', (string) ( $args['filename'] ?? '' ) );
	if ( '' !== $name ) {
		header( 'Content-Disposition: ' . ( 'attachment' === ( $args['disposition'] ?? '' ) ? 'attachment' : 'inline' ) . '; filename="' . $name . '"' );
	}
	foreach ( $plan['headers'] as $header => $value ) {
		header( $header . ': ' . $value );
	}
	if ( ! $plan['body'] ) {
		return true;
	}
	return mankai_gallery_range_emit( $segments, $plan['start'], $plan['length'] );
}

/**
 * Answer the current request with one file: ranges, HEAD and validators included.
 *
 * @param string              $path Absolute path (already checked by the caller).
 * @param array<string,mixed> $args type, disposition, filename, cache (see mankai_gallery_range_send()).
 * @return bool False when the file is gone or the browser went away before the end.
 */
function mankai_gallery_range_send_file( $path, array $args ) {
	$path = (string) $path;
	$size = is_file( $path ) ? (int) filesize( $path ) : -1;
	if ( $size < 0 ) {
		return false;
	}
	$mtime = (int) filemtime( $path );
	$args += array(
		'etag'          => '"' . dechex( $size ) . '-' . dechex( $mtime ) . '"',
		'last_modified' => $mtime,
	);
	return mankai_gallery_range_send(
		array(
			array(
				'type'   => 'file',
				'path'   => $path,
				'length' => $size,
			),
		),
		$size,
		$args
	);
}
