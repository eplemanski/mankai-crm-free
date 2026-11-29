<?php
/**
 * SEC-001 — Protected media delivery service.
 *
 * Confidential CRM files (client photos, deliverables, receipts, session uploads) are
 * stored in the shared Media Library and previously exposed:
 *   1. their permanent public upload URL (saved in entity meta), and
 *   2. their `source_url` via the core `wp/v2/media` REST collection.
 *
 * This service provides deny-by-default delivery:
 *   - a signed, expiring, attachment+user-bound token endpoint (admin-ajax) that streams
 *     files (with HTTP Range support) ONLY after an ownership/capability check;
 *   - REST hardening that removes source_url/guid/link for private attachments from
 *     callers who cannot access them, and excludes them from anonymous media queries;
 *   - a public API (URL builder, private flag, access check) for portal code.
 *
 * Design invariants:
 *   - The URL/token is a LOCATOR, never authorization. Every delivery re-checks the live
 *     ownership/capability of the current request in addition to verifying the signature.
 *   - Signature failure, expiry, ownership failure, and unknown files are indistinguishable
 *     to an attacker (all deny without leaking existence beyond a generic status code).
 *   - Files are streamed in bounded chunks; never fully buffered in memory.
 *
 * Loading: required on demand from src/cpts/all.php (which runs on every request and is in
 * the bootstrap manifest). The integration manifest records the preferred bootstrap entry.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_FLAG_META  = '_mankai_private_media';
const MANKAI_PRIVATE_MEDIA_OWNER_META = '_mankai_private_media_owner';
const MANKAI_PRIVATE_MEDIA_ACTION     = 'mankai_private_media';

// The move of the private folder into uploads: its admin-ajax door and cron hook load on every request.
require_once __DIR__ . '/storage-move.php';

// ─────────────────────────────────────────────────────────────────────────────
// Registry / classification
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Whether an attachment is flagged confidential CRM media.
 *
 * @param int $attachment_id Attachment post ID.
 * @return bool
 */
function mankai_private_media_is_private( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return false;
	}
	return '1' === (string) get_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_FLAG_META, true );
}

/**
 * Flag/unflag an attachment as confidential, optionally binding an owner user.
 *
 * @param int      $attachment_id Attachment post ID.
 * @param bool     $make_private  Flag (true) or unflag (false).
 * @param int|null $owner_user_id Owner (client) user id, when known.
 * @return void
 */
function mankai_private_media_mark( $attachment_id, $make_private = true, $owner_user_id = null ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return;
	}
	if ( $make_private ) {
		update_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_FLAG_META, '1' );
		mankai_private_media_close_comments( $attachment_id );
		if ( null !== $owner_user_id ) {
			update_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_OWNER_META, absint( $owner_user_id ) );
		}
	} else {
		delete_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_FLAG_META );
		delete_post_meta( $attachment_id, MANKAI_PRIVATE_MEDIA_OWNER_META );
	}
}

/**
 * Recorded owner (client) user id for a private attachment, if any.
 *
 * @param int $attachment_id Attachment post ID.
 * @return int
 */
function mankai_private_media_owner( $attachment_id ) {
	return absint( get_post_meta( absint( $attachment_id ), MANKAI_PRIVATE_MEDIA_OWNER_META, true ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// Authorization
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Whether the given user may access a private attachment.
 *
 * Deny-by-default: an account with manage_options always passes;
 * otherwise the user must be the recorded owner. Extensible through the filter below for other
 * access models (none is built in), but the default never grants anonymous or cross-account access.
 *
 * @param int $attachment_id Attachment post ID.
 * @param int $user_id       User ID to authorize (0 = anonymous).
 * @return bool
 */
function mankai_private_media_can_access( $attachment_id, $user_id ) {
	$attachment_id = absint( $attachment_id );
	$user_id       = absint( $user_id );
	if ( ! $attachment_id ) {
		return false;
	}

	// Not classified private -> the caller should not be routing it here; treat as denied
	// so private-only delivery cannot be abused for arbitrary attachments.
	if ( ! mankai_private_media_is_private( $attachment_id ) ) {
		$allow_public = (bool) apply_filters( 'mankai_private_media_allow_nonprivate', false, $attachment_id, $user_id );
		if ( ! $allow_public ) {
			return false;
		}
	}

	if ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
		return true;
	}

	$owner = mankai_private_media_owner( $attachment_id );
	$allow = ( $owner > 0 && $owner === $user_id );

	/**
	 * Filter the private-media access decision (e.g. delegated staff, shared galleries).
	 *
	 * @param bool $allow
	 * @param int  $attachment_id
	 * @param int  $user_id
	 */
	return (bool) apply_filters( 'mankai_private_media_can_access', $allow, $attachment_id, $user_id );
}

// ─────────────────────────────────────────────────────────────────────────────
// Signed token (locator only)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Compute the HMAC signature for a private-media locator.
 *
 * @param int $attachment_id Attachment post ID.
 * @param int $user_id       Bound user ID (0 = anonymous share).
 * @param int $exp           Unix expiry timestamp.
 * @return string
 */
function mankai_private_media_sign( $attachment_id, $user_id, $exp ) {
	$payload = implode( '|', array( absint( $attachment_id ), absint( $user_id ), absint( $exp ) ) );
	// The scheme name is stored data: WordPress keeps the key and salt for it in the options cp_private_media_key and
	// cp_private_media_salt. It stays cp_private_media so every signed URL already issued (post content, emails) still verifies.
	return hash_hmac( 'sha256', $payload, wp_salt( 'cp_private_media' ) );
}

/**
 * Constant-time verification of a private-media locator signature + expiry.
 *
 * @param int    $attachment_id Attachment post ID.
 * @param int    $user_id       Bound user ID.
 * @param int    $exp           Unix expiry timestamp.
 * @param string $sig           Provided signature to verify.
 * @param int    $now           Injected current time for testability.
 * @return bool
 */
function mankai_private_media_verify( $attachment_id, $user_id, $exp, $sig, $now = null ) {
	$exp = absint( $exp );
	$now = ( null === $now ) ? time() : (int) $now;
	if ( $exp <= 0 || $now > $exp ) {
		return false;
	}
	$expected = mankai_private_media_sign( $attachment_id, $user_id, $exp );
	return hash_equals( $expected, (string) $sig );
}

/**
 * Whether a locator that has run out is genuine and is being used by the signed-in user it was made for.
 *
 * The expiry limits how long a copied link can be tried by someone else. The person it was made for
 * is recognised by their login, and a page left open, or a saved copy of one, holds links older than
 * a day: refusing them showed that person a bare "Forbidden". Such a request goes on to the live
 * access check in mankai_private_media_serve(), which still decides. Share links (user 0) never qualify.
 *
 * @param int    $attachment_id Attachment post ID.
 * @param int    $token_user    User the locator was signed for.
 * @param int    $exp           Expiry the locator claims.
 * @param string $sig           Signature from the locator.
 * @param int    $current_user  Signed-in user making the request.
 * @return bool
 */
function mankai_private_media_expired_for_its_user( $attachment_id, $token_user, $exp, $sig, $current_user ) {
	$token_user = absint( $token_user );
	$exp        = absint( $exp );
	if ( $token_user <= 0 || $exp <= 0 || absint( $current_user ) !== $token_user ) {
		return false;
	}
	return hash_equals( mankai_private_media_sign( $attachment_id, $token_user, $exp ), (string) $sig );
}

/**
 * Build a signed, expiring delivery URL for a private attachment.
 *
 * @param int      $attachment_id Attachment post ID.
 * @param int|null $user_id  Defaults to the current user.
 * @param int      $ttl      Lifetime in seconds.
 * @param bool     $download Force attachment disposition.
 * @return string Empty string when inputs are invalid.
 */
function mankai_private_media_url( $attachment_id, $user_id = null, $ttl = 0, $download = false ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return '';
	}
	if ( null === $user_id ) {
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}
	$user_id = absint( $user_id );
	$ttl     = $ttl > 0 ? (int) $ttl : ( defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
	$exp     = time() + $ttl;
	$sig     = mankai_private_media_sign( $attachment_id, $user_id, $exp );

	$args = array(
		'action' => MANKAI_PRIVATE_MEDIA_ACTION,
		'a'      => $attachment_id,
		'u'      => $user_id,
		'exp'    => $exp,
		'sig'    => $sig,
	);
	if ( $download ) {
		$args['dl'] = '1';
	}

	$base = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
	return add_query_arg( $args, $base );
}

/**
 * Delivery URL for an attachment (LB-001B).
 *
 * Private attachments never return a permanent public uploads URL — only a signed
 * private-media locator. Unmarked (public) attachments keep the normal WP URL.
 *
 * Physical files may still live under uploads/ (dual-read); only the emitted URL changes.
 *
 * @param int      $attachment_id Attachment post ID.
 * @param int|null $user_id       Bound user for signed URLs (default: current user).
 * @param int      $ttl           Signed URL lifetime in seconds.
 * @param bool     $download      Force Content-Disposition: attachment.
 * @return string Empty when invalid / unresolved.
 */
function mankai_private_media_delivery_url( $attachment_id, $user_id = null, $ttl = 0, $download = false ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return '';
	}
	if ( function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $attachment_id ) ) {
		return mankai_private_media_url( $attachment_id, $user_id, $ttl, $download );
	}
	$url = wp_get_attachment_url( $attachment_id );
	return $url ? (string) $url : '';
}

// ─────────────────────────────────────────────────────────────────────────────
// Range parsing + streaming (bounded memory)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Parse a single HTTP Range header against a known file size.
 *
 * @param string $header Raw Range header value (e.g. "bytes=0-1023").
 * @param int    $size   Total file size.
 * @return array{0:int,1:int}|false [start, end] inclusive, or false when absent/invalid.
 */
function mankai_private_media_parse_range( $header, $size ) {
	$size   = (int) $size;
	$header = trim( (string) $header );
	if ( '' === $header || $size <= 0 || 0 !== stripos( $header, 'bytes=' ) ) {
		return false;
	}
	$spec = substr( $header, 6 );
	// Only a single range is supported; multi-range requests fall back to full body.
	if ( false !== strpos( $spec, ',' ) ) {
		return false;
	}
	if ( ! preg_match( '/^(\d*)-(\d*)$/', $spec, $m ) ) {
		return false;
	}
	$start_s = $m[1];
	$end_s   = $m[2];
	if ( '' === $start_s && '' === $end_s ) {
		return false;
	}
	if ( '' === $start_s ) {
		// Suffix range: last N bytes.
		$len = (int) $end_s;
		if ( $len <= 0 ) {
			return false;
		}
		$start = max( 0, $size - $len );
		$end   = $size - 1;
	} else {
		$start = (int) $start_s;
		$end   = ( '' === $end_s ) ? ( $size - 1 ) : (int) $end_s;
	}
	$end = min( $end, $size - 1 );
	if ( $start > $end || $start < 0 ) {
		return false;
	}
	return array( $start, $end );
}

/**
 * Stream a byte range of a file in bounded chunks (never fully buffered).
 *
 * @param string $path  Absolute file path.
 * @param int    $start Start byte offset.
 * @param int    $end   End byte offset (inclusive).
 * @return void
 */
function mankai_private_media_stream_range( $path, $start, $end ) {
	// Low-level file handles are required for byte-range streaming; WP_Filesystem cannot
	// stream partial ranges without buffering the whole file into memory.
	$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( false === $fh ) {
		return;
	}
	if ( $start > 0 ) {
		fseek( $fh, $start );
	}
	$remaining = ( $end - $start ) + 1;
	$chunk     = 512 * 1024;
	while ( $remaining > 0 && ! feof( $fh ) ) {
		$read = ( $remaining > $chunk ) ? $chunk : $remaining;
		$buf  = fread( $fh, $read ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === $buf || '' === $buf ) {
			break;
		}
		echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary file body.
		$remaining -= strlen( $buf );
		if ( function_exists( 'flush' ) ) {
			flush();
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
}

// ─────────────────────────────────────────────────────────────────────────────
// Delivery endpoint
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_' . MANKAI_PRIVATE_MEDIA_ACTION, 'mankai_private_media_serve' );
add_action( 'wp_ajax_nopriv_' . MANKAI_PRIVATE_MEDIA_ACTION, 'mankai_private_media_serve' );

/**
 * Handle a signed private-media delivery request.
 *
 * @return void
 */
function mankai_private_media_serve() {
	$attachment_id = absint( $_GET['a'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signature-authenticated locator, not a form.
	$token_user    = absint( $_GET['u'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$exp           = absint( $_GET['exp'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sig           = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$download      = ! empty( $_GET['dl'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	// 1. Signature + expiry (locator integrity). A genuine locator that has only run out still
	// counts for the signed-in user it was made for.
	$current = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( ! $attachment_id || ( ! mankai_private_media_verify( $attachment_id, $token_user, $exp, $sig ) && ! mankai_private_media_expired_for_its_user( $attachment_id, $token_user, $exp, $sig, $current ) ) ) {
		mankai_private_media_deny( 403, $attachment_id, 'bad_signature' );
	}

	// 2. Live authorization (URL is a locator, not authorization). The token is bound to a
	// user id; that user must be the current request AND still authorized right now.
	if ( $token_user > 0 && $current !== $token_user ) {
		mankai_private_media_deny( 403, $attachment_id, 'user_mismatch' );
	}
	if ( ! mankai_private_media_can_access( $attachment_id, $current ) ) {
		mankai_private_media_deny( 403, $attachment_id, 'forbidden' );
	}

	// 3. Resolve file on disk.
	if ( 'attachment' !== get_post_type( $attachment_id ) ) {
		mankai_private_media_deny( 404, $attachment_id, 'not_attachment' );
	}
	$path = get_attached_file( $attachment_id );
	$path = $path ? wp_normalize_path( (string) $path ) : '';
	if ( '' === $path || ! mankai_private_media_path_is_safe( $path ) || ! file_exists( $path ) || ! is_readable( $path ) ) {
		mankai_private_media_deny( 404, $attachment_id, 'missing_file' );
	}

	mankai_private_media_log_access( $attachment_id, $current, 'granted' );
	mankai_private_media_send( $attachment_id, $path, $download );
	exit;
}

/**
 * Confine a resolved path to uploads basedir and/or private storage roots.
 *
 * Allows streaming of files relocated outside the public uploads tree.
 * Rejects path traversal / symlink escape outside those roots.
 *
 * @param string $path Normalized absolute path.
 * @return bool
 */
function mankai_private_media_path_is_safe( $path ) {
	// A NUL byte is never part of a real file name, and realpath() throws on one.
	if ( false !== strpos( (string) $path, "\0" ) ) {
		return false;
	}
	$real_path = realpath( $path );
	if ( false === $real_path ) {
		return false;
	}
	$real_path = wp_normalize_path( $real_path );

	$roots  = array();
	$upload = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : ( function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array() );
	if ( ! empty( $upload['basedir'] ) ) {
		$roots[] = (string) $upload['basedir'];
	}
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$roots[] = (string) mankai_private_media_storage_root();
	}
	if ( function_exists( 'mankai_private_media_legacy_protected_dir' ) ) {
		$roots[] = (string) mankai_private_media_legacy_protected_dir();
	}

	foreach ( $roots as $base ) {
		$base = wp_normalize_path( (string) $base );
		if ( '' === $base ) {
			continue;
		}
		$real_base = realpath( $base );
		if ( false === $real_base ) {
			continue;
		}
		$real_base = wp_normalize_path( $real_base );
		if ( 0 === strpos( $real_path, trailingslashit( $real_base ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Emit a denial with a uniform, low-signal response and log it.
 *
 * @param int    $code          HTTP status code.
 * @param int    $attachment_id Attachment post ID (for logging).
 * @param string $reason        Short machine reason for the denial log.
 * @return void
 */
function mankai_private_media_deny( $code, $attachment_id, $reason ) {
	mankai_private_media_log_access( $attachment_id, function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0, 'denied:' . $reason );
	if ( ! headers_sent() ) {
		status_header( (int) $code );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'Content-Type: text/plain; charset=utf-8' );
	}
	echo esc_html__( 'Forbidden', 'mankai-crm' );
	exit;
}

/**
 * Whether a file can carry script (SVG, HTML, XML), so it is only ever downloaded, never shown
 * in the browser where its script would run on this site.
 *
 * @param string $path Absolute file path.
 * @param string $type Content type being sent.
 * @return bool
 */
function mankai_private_media_must_download( $path, $type ) {
	$ext = strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) );
	return in_array( $ext, array( 'svg', 'svgz', 'html', 'htm', 'shtml', 'xhtml', 'xht', 'xml', 'xsl' ), true )
		|| 1 === preg_match( '#^(?:image/svg|text/html|application/xhtml|text/xml|application/xml|text/xsl)#i', (string) $type );
}

/**
 * Send the file with correct type/length/disposition and single-range support.
 *
 * @param int    $attachment_id Attachment post ID.
 * @param string $path          Absolute file path.
 * @param bool   $download      Force attachment (download) disposition.
 * @return void
 */
function mankai_private_media_send( $attachment_id, $path, $download ) {
	$size = (int) filesize( $path );
	$mime = wp_check_filetype( $path );
	$type = ! empty( $mime['type'] ) ? $mime['type'] : 'application/octet-stream';

	$name  = basename( $path );
	$title = get_the_title( $attachment_id );
	if ( $title ) {
		$ext  = pathinfo( $path, PATHINFO_EXTENSION );
		$name = sanitize_file_name( $title . ( $ext ? '.' . $ext : '' ) );
	}

	$download = $download || mankai_private_media_must_download( $path, $type );

	if ( ! headers_sent() ) {
		header( 'Content-Type: ' . $type );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Disposition: ' . ( $download ? 'attachment' : 'inline' ) . '; filename="' . $name . '"' );
	}

	$range = mankai_private_media_parse_range( isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '', $size );
	if ( false !== $range ) {
		list( $start, $end ) = $range;
		if ( ! headers_sent() ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
			header( 'Content-Length: ' . ( ( $end - $start ) + 1 ) );
		}
		mankai_private_media_stream_range( $path, $start, $end );
		return;
	}

	if ( ! headers_sent() ) {
		status_header( 200 );
		header( 'Content-Length: ' . $size );
	}
	mankai_private_media_stream_range( $path, 0, $size - 1 );
}

/**
 * Access log (no PII / no tokens). Uses the activity log when available.
 *
 * @param int    $attachment_id Attachment post ID.
 * @param int    $user_id       Acting user ID.
 * @param string $status        Outcome: "granted" or "denied:<reason>".
 * @return void
 */
function mankai_private_media_log_access( $attachment_id, $user_id, $status ) {
	$attachment_id = absint( $attachment_id );
	$user_id       = absint( $user_id );
	/**
	 * Fires on every private-media access decision (for auditing/observability).
	 *
	 * @param int    $attachment_id
	 * @param int    $user_id
	 * @param string $status granted | denied:<reason>
	 */
	if ( function_exists( 'do_action' ) ) {
		do_action( 'mankai_private_media_access', $attachment_id, $user_id, $status );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Core REST hardening
// ─────────────────────────────────────────────────────────────────────────────

add_filter( 'rest_prepare_attachment', 'mankai_private_media_filter_rest_response', 5, 3 );
/**
 * Deny confidential attachment REST payloads to unauthorized callers.
 *
 * LB-001: a sanitized HTTP 200 that still exposes filename/date/filesize is an
 * enumeration oracle (attackers reconstruct /uploads/YYYY/MM/{filename}).
 * Unauthorized viewers receive a non-enumerable 404 error instead.
 *
 * @param mixed $response WP_REST_Response|WP_Error.
 * @param mixed $post     WP_Post attachment.
 * @param mixed $request  WP_REST_Request (optional).
 * @return mixed
 */
function mankai_private_media_filter_rest_response( $response, $post, $request = null ) {
	unset( $request );
	$att_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
	if ( ! $att_id || ! mankai_private_media_is_private( $att_id ) ) {
		return $response;
	}
	$viewer = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

	if ( ! mankai_private_media_can_access( $att_id, $viewer ) ) {
		return new WP_Error(
			'rest_post_invalid_id',
			__( 'Invalid post ID.', 'mankai-crm' ),
			array( 'status' => 404 )
		);
	}

	if ( ! is_object( $response ) || ! isset( $response->data ) || ! is_array( $response->data ) ) {
		return $response;
	}

	// Authorized: never emit public upload URLs — signed delivery only.
	$signed                       = mankai_private_media_url( $att_id, $viewer > 0 ? $viewer : null );
	$response->data['source_url'] = $signed;
	if ( isset( $response->data['guid'] ) ) {
		if ( is_array( $response->data['guid'] ) ) {
			$response->data['guid']['rendered'] = $signed;
		} else {
			$response->data['guid'] = $signed;
		}
	}
	// Do not leak reconstructable path metadata even to authorized REST clients.
	foreach ( array( 'filename', 'filesize', 'media_details', 'description', 'caption', 'alt_text' ) as $scrub ) {
		unset( $response->data[ $scrub ] );
	}
	if ( isset( $response->data['title'] ) && is_array( $response->data['title'] ) ) {
		$response->data['title']['rendered'] = '';
	}
	if ( isset( $response->data['date'] ) ) {
		$response->data['date'] = '';
	}
	if ( isset( $response->data['date_gmt'] ) ) {
		$response->data['date_gmt'] = '';
	}
	return $response;
}

// The media collection (REST), the picker window and the Media Library list leave private files out
// for everyone, staff included: library-hide.php.
require_once __DIR__ . '/library-hide.php';
// No public attachment page, search or feed listing, sitemap entry, REST search hit or oEmbed for them either.
require_once __DIR__ . '/public-pages.php';

add_filter( 'rest_pre_dispatch', 'mankai_private_media_rest_pre_dispatch', 10, 3 );
/**
 * Block direct confidential media item routes before controllers emit metadata.
 *
 * Covers /wp/v2/media/{id} and equivalent rest_route forms for unauthorized viewers.
 *
 * @param mixed           $result  Dispatch result.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function mankai_private_media_rest_pre_dispatch( $result, $server, $request ) {
	unset( $server );
	if ( null !== $result ) {
		return $result;
	}
	if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
		return $result;
	}
	$route = (string) $request->get_route();
	if ( ! preg_match( '#^/wp/v2/media/(?P<id>\d+)(?:/|$)#', $route, $m ) ) {
		return $result;
	}
	$att_id = absint( $m['id'] );
	if ( ! $att_id || ! mankai_private_media_is_private( $att_id ) ) {
		return $result;
	}
	$viewer = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( mankai_private_media_can_access( $att_id, $viewer ) ) {
		return $result;
	}
	return new WP_Error(
		'rest_post_invalid_id',
		__( 'Invalid post ID.', 'mankai-crm' ),
		array( 'status' => 404 )
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Public URL / srcset emission hardening (confidential never reach the browser)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Rewrite or suppress wp_get_attachment_url for confidential attachments.
 *
 * @param string $url     Candidate URL.
 * @param int    $post_id Attachment ID.
 * @return string
 */
function mankai_private_media_filter_attachment_url( $url, $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! mankai_private_media_is_private( $post_id ) ) {
		return $url;
	}

	static $busy = false;
	if ( $busy ) {
		return '';
	}
	$busy = true;

	$viewer = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( ! mankai_private_media_can_access( $post_id, $viewer ) ) {
		$busy = false;
		return '';
	}

	$signed = mankai_private_media_url( $post_id, $viewer > 0 ? $viewer : null );
	$busy   = false;
	return $signed ? (string) $signed : '';
}
add_filter( 'wp_get_attachment_url', 'mankai_private_media_filter_attachment_url', 5, 2 );

/**
 * Rewrite wp_get_attachment_image_src for confidential attachments.
 *
 * @param array|false  $image         Image data.
 * @param int          $attachment_id Attachment ID.
 * @param string|int[] $size          Size.
 * @param bool         $icon          Icon flag.
 * @return array|false
 */
function mankai_private_media_filter_image_src( $image, $attachment_id, $size = 'thumbnail', $icon = false ) {
	unset( $size, $icon );
	$attachment_id = absint( $attachment_id );
	if ( ! $image || ! $attachment_id || ! mankai_private_media_is_private( $attachment_id ) ) {
		return $image;
	}
	if ( ! is_array( $image ) || empty( $image[0] ) ) {
		return false;
	}
	$rewritten = mankai_private_media_filter_attachment_url( (string) $image[0], $attachment_id );
	if ( '' === $rewritten ) {
		return false;
	}
	$image[0] = $rewritten;
	return $image;
}
add_filter( 'wp_get_attachment_image_src', 'mankai_private_media_filter_image_src', 5, 4 );

/**
 * Sanitize incomplete attachment meta before WP builds srcset.
 *
 * Core `wp_calculate_image_srcset()` reads `$image_meta['width']` /
 * `['height']` and per-size width/height without isset checks. Probe leftovers
 * and partial uploads can store `sizes` + `file` without dimensions, which
 * surfaces as "Undefined array key width/height" notices in media.php.
 *
 * @param array  $image_meta    Attachment meta.
 * @param int[]  $size_array    Requested size.
 * @param string $image_src     Image src.
 * @param int    $attachment_id Attachment ID.
 * @return array
 */
function mankai_private_media_sanitize_srcset_meta( $image_meta, $size_array = array(), $image_src = '', $attachment_id = 0 ) {
	unset( $size_array, $image_src, $attachment_id );
	if ( ! is_array( $image_meta ) ) {
		return array();
	}

	if ( ! empty( $image_meta['sizes'] ) && is_array( $image_meta['sizes'] ) ) {
		foreach ( $image_meta['sizes'] as $size_key => $size_row ) {
			if ( ! is_array( $size_row ) || ! isset( $size_row['width'], $size_row['height'], $size_row['file'] ) ) {
				unset( $image_meta['sizes'][ $size_key ] );
				continue;
			}
			if ( (int) $size_row['width'] < 1 || (int) $size_row['height'] < 1 ) {
				unset( $image_meta['sizes'][ $size_key ] );
			}
		}
	}

	$has_dims = isset( $image_meta['width'], $image_meta['height'] )
		&& (int) $image_meta['width'] > 0
		&& (int) $image_meta['height'] > 0;

	if ( ! $has_dims && ! empty( $image_meta['sizes'] ) && is_array( $image_meta['sizes'] ) ) {
		foreach ( $image_meta['sizes'] as $size_row ) {
			if ( is_array( $size_row ) && ! empty( $size_row['width'] ) && ! empty( $size_row['height'] ) ) {
				$image_meta['width']  = (int) $size_row['width'];
				$image_meta['height'] = (int) $size_row['height'];
				$has_dims             = true;
				break;
			}
		}
	}

	// Force the early-return path in wp_calculate_image_srcset() when dims are unknown.
	if ( ! $has_dims ) {
		$image_meta['sizes'] = array();
	}

	return $image_meta;
}
add_filter( 'wp_calculate_image_srcset_meta', 'mankai_private_media_sanitize_srcset_meta', 5, 4 );

/**
 * Suppress public srcset candidates for confidential attachments.
 *
 * @param array|false $sources       Srcset sources.
 * @param array       $size_array    Requested size.
 * @param string      $image_src     Image src.
 * @param array       $image_meta    Attachment meta.
 * @param int         $attachment_id Attachment ID.
 * @return array|false
 */
function mankai_private_media_filter_image_srcset( $sources, $size_array = array(), $image_src = '', $image_meta = array(), $attachment_id = 0 ) {
	unset( $size_array, $image_src, $image_meta );
	$attachment_id = absint( $attachment_id );
	if ( $attachment_id && mankai_private_media_is_private( $attachment_id ) ) {
		return false;
	}
	return $sources;
}
add_filter( 'wp_calculate_image_srcset', 'mankai_private_media_filter_image_srcset', 5, 5 );

/**
 * Strip srcset/sizes attributes from confidential <img> tags as a backstop.
 *
 * @param array $attr       Attributes.
 * @param mixed $attachment Attachment post.
 * @param mixed $size       Size.
 * @return array
 */
function mankai_private_media_filter_image_attributes( $attr, $attachment = null, $size = null ) {
	unset( $size );
	$att_id = 0;
	if ( is_object( $attachment ) && isset( $attachment->ID ) ) {
		$att_id = (int) $attachment->ID;
	} elseif ( is_numeric( $attachment ) ) {
		$att_id = (int) $attachment;
	}
	if ( ! $att_id || ! mankai_private_media_is_private( $att_id ) ) {
		return is_array( $attr ) ? $attr : array();
	}
	if ( ! is_array( $attr ) ) {
		$attr = array();
	}
	unset( $attr['srcset'], $attr['sizes'] );
	if ( ! empty( $attr['src'] ) ) {
		$attr['src'] = mankai_private_media_filter_attachment_url( (string) $attr['src'], $att_id );
	}
	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'mankai_private_media_filter_image_attributes', 5, 3 );
