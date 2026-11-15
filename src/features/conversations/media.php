<?php
/**
 * Participant-bound attachment delivery signatures (SEC-10).
 *
 * The existing `mankai_private_media_delivery_url()`
 * (`src/features/private-media/service.php:348`) binds its signature to the
 * **logged-in user ID**. A token-authenticated conversation participant has no
 * user ID, so that function would reject them — and widening it to accept
 * user-less callers would weaken protection for every other private-media consumer
 * on the site.
 *
 * So this is a parallel signer, not a modification: same HMAC discipline, bound to
 * `participant_id` + `conversation_id` + `attachment_id` + `exp`, under its own
 * salt. `mankai_private_media_delivery_url()` is left untouched.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a signed attachment URL stays valid. */
if ( ! defined( 'MANKAI_CONV_MEDIA_TTL' ) ) {
	define( 'MANKAI_CONV_MEDIA_TTL', 15 * MINUTE_IN_SECONDS );
}

/**
 * Compute the delivery signature.
 *
 * Every field that scopes the grant is inside the HMAC, so changing any one of
 * them invalidates it.
 *
 * @param int    $attachment_id   Attachment ID.
 * @param int    $participant_id  Participant the URL is issued to.
 * @param int    $conversation_id Conversation the attachment belongs to.
 * @param int    $expires         Unix expiry.
 * @param string $mode            'preview' for the inline image, '' for the download.
 * @param int    $user_id         Signed-in user the link was shown to; 0 for a link that names no user.
 * @return string
 */
function mankai_conv_media_signature( $attachment_id, $participant_id, $conversation_id, $expires, $mode = '', $user_id = 0 ) {
	$parts = array(
		absint( $attachment_id ),
		absint( $participant_id ),
		absint( $conversation_id ),
		absint( $expires ),
	);
	if ( 'preview' === sanitize_key( (string) $mode ) ) {
		$parts[] = 'preview';
	}
	if ( absint( $user_id ) ) {
		$parts[] = 'u' . absint( $user_id );
	}
	return hash_hmac( 'sha256', implode( '|', $parts ), wp_salt( 'cp_conv_media_v1' ) );
}

/**
 * Build a signed, participant-bound delivery URL.
 *
 * A link shown to a signed-in person (a client in the portal, staff in the CRM or the phone app)
 * also names that person, and opens only for them and for staff. Only someone the server knows by
 * a Messages token rather than a login (a website chat visitor, a client reading by email link)
 * gets a link that names no user: the participant, conversation and expiry are its whole grant.
 *
 * @param int      $attachment_id   Attachment ID.
 * @param int      $participant_id  Participant ID.
 * @param int      $conversation_id Conversation ID.
 * @param string   $mode            'preview' for the inline image, '' for the download.
 * @param int|null $user_id         User to bind the link to; null for the signed-in user.
 * @return string Empty when the arguments are incomplete.
 */
function mankai_conv_media_delivery_url( $attachment_id, $participant_id, $conversation_id, $mode = '', $user_id = null ) {
	$attachment_id   = absint( $attachment_id );
	$participant_id  = absint( $participant_id );
	$conversation_id = absint( $conversation_id );
	$mode            = ( 'preview' === sanitize_key( (string) $mode ) ) ? 'preview' : '';
	if ( null === $user_id ) {
		$user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	}
	$user_id = absint( $user_id );

	if ( ! $attachment_id || ! $conversation_id ) {
		return '';
	}

	$expires = time() + MANKAI_CONV_MEDIA_TTL;
	$args    = array(
		'cp_conv_media' => $attachment_id,
		'p'             => $participant_id,
		'c'             => $conversation_id,
		'exp'           => $expires,
		'sig'           => mankai_conv_media_signature( $attachment_id, $participant_id, $conversation_id, $expires, $mode, $user_id ),
	);
	if ( 'preview' === $mode ) {
		$args['preview'] = 1;
	}
	if ( $user_id ) {
		$args['u'] = $user_id;
	}

	return add_query_arg( $args, home_url( '/' ) );
}

/**
 * Verify a delivery signature.
 *
 * Order matters: expiry is checked **after** the constant-time comparison so an
 * expired-but-valid signature and a forged one cost the same.
 *
 * @param int    $attachment_id   Attachment ID.
 * @param int    $participant_id  Participant ID claimed by the URL.
 * @param int    $conversation_id Conversation ID claimed by the URL.
 * @param int    $expires         Expiry claimed by the URL.
 * @param string $signature       Signature from the URL.
 * @param string $mode            'preview' or ''.
 * @param int    $user_id         User the URL names (its `u`), 0 when none.
 * @return bool
 */
function mankai_conv_media_verify( $attachment_id, $participant_id, $conversation_id, $expires, $signature, $mode = '', $user_id = 0 ) {
	$expected = mankai_conv_media_signature( $attachment_id, $participant_id, $conversation_id, $expires, $mode, $user_id );
	$matches  = hash_equals( $expected, (string) $signature );
	if ( ! $matches ) {
		return false;
	}
	return absint( $expires ) >= time() || mankai_conv_media_expiry_waived( $user_id );
}

/**
 * Whether a genuine link that has run out may still be used: by signed-in Messages staff, and by
 * the signed-in user a link names.
 *
 * The 15 minutes limit how long a copied link works for someone the server cannot otherwise
 * recognise. Staff are recognised by their login and may open every attachment anyway
 * (mankai_conv_media_authorize_request()), and a thread left open on the phone, or a saved copy of it,
 * holds links far older than that: each one answered an empty 403. A link that names a user opens
 * for nobody else, so for that user it is only a locator too (as private media links are,
 * mankai_private_media_expired_for_its_user()).
 *
 * @param int $user_id User the link names, 0 when none.
 * @return bool
 */
function mankai_conv_media_expiry_waived( $user_id = 0 ) {
	if ( function_exists( 'mankai_conv_user_is_staff' ) && mankai_conv_user_is_staff() ) {
		return true;
	}
	$user_id = absint( $user_id );
	return $user_id > 0 && function_exists( 'get_current_user_id' ) && absint( get_current_user_id() ) === $user_id;
}

/**
 * Whether the current requester may use a URL bound to this participant.
 *
 * Staff always may. A URL that names a signed-in user (its `u`) opens only for that user: signed
 * out, or signed in as anyone else, is refused. Otherwise a live participant must match the URL,
 * and a request with no live identity (a Messages token session's cookie never leaves the portal
 * path) is granted by the already-verified signature and the unrevoked participant.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $bound_pid       Participant encoded in the URL.
 * @param int $bound_user      User encoded in the URL, 0 when none.
 * @return bool
 */
function mankai_conv_media_authorize_request( $conversation_id, $bound_pid, $bound_user = 0 ) {
	$bound_pid = absint( $bound_pid );
	if ( ! $bound_pid ) {
		return false;
	}
	if ( absint( $bound_user ) ) {
		return mankai_conv_user_is_staff() || absint( get_current_user_id() ) === absint( $bound_user );
	}
	$who = mankai_conv_media_live_identity( $conversation_id );
	if ( ! empty( $who['staff'] ) ) {
		return true;
	}
	$live_pid = absint( $who['participant_id'] ?? 0 );
	return $live_pid ? $live_pid === $bound_pid : true;
}

/**
 * Whether this extension can be shown as an in-thread image tile.
 *
 * @param string $type Extension.
 * @return bool
 */
function mankai_conv_attachment_is_image( $type ) {
	return in_array( sanitize_key( (string) $type ), array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true );
}

/**
 * Safe image MIME for a previewable extension.
 *
 * @param string $type Extension.
 * @return string
 */
function mankai_conv_attachment_image_mime( $type ) {
	$map = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);
	$key = sanitize_key( (string) $type );
	return isset( $map[ $key ] ) ? $map[ $key ] : '';
}

/**
 * File extensions that may be attached to a conversation (SEC-9).
 *
 * An allowlist, not a denylist: anything not named here is refused, so a novel
 * dangerous type is refused by default rather than after someone notices.
 *
 * @return string[]
 */
function mankai_conv_attachment_allowed_extensions() {
	/**
	 * Filter the conversation attachment allowlist.
	 *
	 * @param string[] $extensions Allowed lowercase extensions.
	 */
	return (array) apply_filters(
		'mankai_conv_attachment_allowed_extensions',
		array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'mp4', 'mov' )
	);
}

/**
 * Extensions that are always refused, whatever the allowlist says.
 *
 * SVG and the XML family carry script; the PHP family executes; `.js`/`.mjs`
 * execute in a browser if ever served inline.
 *
 * @return string[]
 */
function mankai_conv_attachment_denied_extensions() {
	return array( 'svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'js', 'mjs', 'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar' );
}

/**
 * Maximum attachment size in bytes.
 *
 * @return int
 */
function mankai_conv_attachment_max_bytes() {
	$mb = defined( 'MB_IN_BYTES' ) ? MB_IN_BYTES : 1048576;
	return (int) apply_filters( 'mankai_conv_attachment_max_bytes', 10 * $mb );
}

/**
 * Decide whether an uploaded file may be stored.
 *
 * The client-supplied MIME type is never trusted: `wp_check_filetype_and_ext()`
 * sniffs the real content and is authoritative.
 *
 * @param string $filename Original filename.
 * @param string $tmp_path Path to the uploaded temp file.
 * @param int    $size     Size in bytes.
 * @return true|WP_Error
 */
function mankai_conv_attachment_validate( $filename, $tmp_path, $size ) {
	$filename = (string) $filename;
	$ext      = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );

	if ( '' === $ext ) {
		return new WP_Error( 'cp_conv_att_ext', __( 'That file type is not supported.', 'mankai-crm' ) );
	}
	if ( in_array( $ext, mankai_conv_attachment_denied_extensions(), true ) ) {
		return new WP_Error( 'cp_conv_att_denied', __( 'That file type is not supported.', 'mankai-crm' ) );
	}
	if ( ! in_array( $ext, mankai_conv_attachment_allowed_extensions(), true ) ) {
		return new WP_Error( 'cp_conv_att_ext', __( 'That file type is not supported.', 'mankai-crm' ) );
	}
	if ( absint( $size ) > mankai_conv_attachment_max_bytes() ) {
		return new WP_Error(
			'cp_conv_att_size',
			sprintf(
				/* translators: %s: human-readable size limit */
				__( 'That file is larger than the %s limit.', 'mankai-crm' ),
				size_format( mankai_conv_attachment_max_bytes() )
			)
		);
	}

	// Content sniffing is the authority, not the extension or the posted MIME.
	if ( $tmp_path && file_exists( $tmp_path ) && function_exists( 'wp_check_filetype_and_ext' ) ) {
		$checked = wp_check_filetype_and_ext( $tmp_path, $filename );
		$real    = strtolower( (string) ( $checked['ext'] ?? '' ) );
		if ( '' === $real || in_array( $real, mankai_conv_attachment_denied_extensions(), true ) ) {
			return new WP_Error( 'cp_conv_att_sniff', __( 'That file type is not supported.', 'mankai-crm' ) );
		}
		if ( ! in_array( $real, mankai_conv_attachment_allowed_extensions(), true ) ) {
			return new WP_Error( 'cp_conv_att_sniff', __( 'That file type is not supported.', 'mankai-crm' ) );
		}
	}

	return true;
}

/**
 * Public attachment list for a message. Filenames only; URLs are signed.
 *
 * @param array<string,mixed> $row             Message row.
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $participant_id  Viewer participant ID.
 * @param bool                $can_delete      Staff may remove a live image.
 * @return array<int, array{id:int,filename:string,type:string,size:int,size_label:string,url:string,unavailable:bool}>
 */
function mankai_conv_public_message_attachments( array $row, $conversation_id, $participant_id, $can_delete = false ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$out             = array();
	foreach ( mankai_conv_attachment_records_from_row( $row ) as $item ) {
		$id                  = (int) $item['id'];
		$unavailable         = ! empty( $item['unavailable'] )
			|| ( function_exists( 'mankai_conv_attachment_is_deleted' ) && mankai_conv_attachment_is_deleted( $id ) );
		$is_image            = function_exists( 'mankai_conv_attachment_is_image' ) && mankai_conv_attachment_is_image( (string) ( $item['type'] ?? '' ) );
		$item['is_image']    = $is_image;
		$item['unavailable'] = $unavailable;
		if ( $unavailable ) {
			$item['url']         = '';
			$item['preview_url'] = '';
			$item['can_delete']  = false;
		} else {
			$item['url']         = ( $conversation_id && $participant_id )
				? mankai_conv_media_delivery_url( $id, $participant_id, $conversation_id )
				: '';
			$item['preview_url'] = ( $is_image && $conversation_id && $participant_id )
				? mankai_conv_media_delivery_url( $id, $participant_id, $conversation_id, 'preview' )
				: '';
			$item['can_delete']  = $can_delete && $is_image;
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * A randomized storage filename that keeps only the validated extension.
 *
 * The original name is display metadata; using it on disk invites traversal and
 * collision problems for no benefit.
 *
 * @param string $filename Original filename.
 * @return string
 */
function mankai_conv_attachment_storage_name( $filename ) {
	$ext = strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
	$ext = preg_replace( '/[^a-z0-9]/', '', $ext );
	return 'conv-' . bin2hex( random_bytes( 16 ) ) . ( $ext ? '.' . $ext : '' );
}

require_once __DIR__ . '/media-store.php';
require_once __DIR__ . '/media-guest-limits.php';
