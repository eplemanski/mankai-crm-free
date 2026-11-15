<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Session-type featured image for the email hero slot (ESS-05 / MEDIA_CONTRACT.md).
 *
 * Never emits a private-media URL or a placeholder. Missing or uncertain → omit.
 */

/**
 * Events that may render a hero (MEDIA_CONTRACT.md Sect. 4).
 *
 * @return string[]
 */
function mankai_portal_email_hero_eligible_events() {
	return array(
		'booking_confirmed',
		'session_reminder',
		'session_status_change',
		'lead_appointment_scheduled',
	);
}

/**
 * Session type row from event context, or empty.
 *
 * @param string               $event_key Event key.
 * @param array<string, mixed> $context   Send context.
 * @return array<string, mixed>
 */
function mankai_portal_email_hero_session_type( $event_key, $context ) {
	$context = is_array( $context ) ? $context : array();

	if ( isset( $context['session_type'] ) && is_array( $context['session_type'] ) ) {
		return $context['session_type'];
	}

	$key = '';
	if ( ! empty( $context['session_type_key'] ) ) {
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $context['session_type_key'] ) : (string) $context['session_type_key'];
	}

	$session_id = function_exists( 'absint' ) ? absint( $context['session_id'] ?? 0 ) : (int) ( $context['session_id'] ?? 0 );
	if ( $session_id < 1 ) {
		$session_id = function_exists( 'absint' ) ? absint( $context['project_id'] ?? 0 ) : (int) ( $context['project_id'] ?? 0 );
	}
	if ( $session_id < 1 ) {
		$session_id = function_exists( 'absint' ) ? absint( $context['entity_id'] ?? 0 ) : (int) ( $context['entity_id'] ?? 0 );
	}
	if ( $session_id > 0 && function_exists( 'get_post_meta' ) ) {
		$from_meta = function_exists( 'sanitize_key' )
			? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) )
			: (string) get_post_meta( $session_id, 'mankai_session_type', true );
		if ( '' !== $from_meta ) {
			$key = $from_meta;
		}
	}

	if ( 'lead_appointment_scheduled' === $event_key ) {
		if ( ! empty( $context['appointment_type_key'] ) ) {
			$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $context['appointment_type_key'] ) : (string) $context['appointment_type_key'];
		} elseif ( ! empty( $context['appointment_type'] ) && is_string( $context['appointment_type'] ) ) {
			$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $context['appointment_type'] ) : (string) $context['appointment_type'];
		}
		$lead_id = function_exists( 'absint' ) ? absint( $context['lead_id'] ?? 0 ) : (int) ( $context['lead_id'] ?? 0 );
		if ( $lead_id > 0 && function_exists( 'get_post_meta' ) && '' === $key ) {
			foreach ( array( 'session_type_key', 'session_type', 'appointment_type' ) as $meta ) {
				$from_lead = function_exists( 'sanitize_key' )
					? sanitize_key( (string) get_post_meta( $lead_id, mankai_portal_meta_key( $meta ), true ) )
					: (string) get_post_meta( $lead_id, mankai_portal_meta_key( $meta ), true );
				if ( '' !== $from_lead ) {
					$key = $from_lead;
					break;
				}
			}
		}
	}

	if ( '' === $key && isset( $context['session_type'] ) && is_string( $context['session_type'] ) ) {
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $context['session_type'] ) : (string) $context['session_type'];
	}

	if ( '' === $key || ! function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
		return array();
	}
	$row = mankai_portal_get_session_type_by_key( $key );
	return is_array( $row ) ? $row : array();
}

/**
 * Whether the URL is a plain public uploads URL (no ajax, no tokens).
 *
 * @param string $url Candidate URL.
 * @return bool
 */
function mankai_portal_email_hero_url_is_public_uploads( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return false;
	}
	if ( ! function_exists( 'wp_upload_dir' ) ) {
		return false;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return false;
	}
	$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return false;
	}
	if ( ! empty( $parts['query'] ) ) {
		return false;
	}
	$path = (string) ( $parts['path'] ?? '' );
	if ( false !== stripos( $path, 'admin-ajax.php' ) ) {
		return false;
	}
	// The action name is in the URL; URLs saved before the prefix rename carry cp_private_media.
	if ( false !== stripos( $url, 'mankai_private_media' ) || false !== stripos( $url, 'cp_private_media' ) || false !== stripos( $url, 'cp_portal_private_media' ) ) {
		return false;
	}

	$uploads = wp_upload_dir();
	if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['baseurl'] ) ) {
		return false;
	}
	$base = (string) $uploads['baseurl'];
	$base = function_exists( 'trailingslashit' ) ? trailingslashit( $base ) : ( rtrim( $base, '/' ) . '/' );
	$alts = array(
		$base,
		preg_replace( '#^http:#i', 'https:', $base ),
		preg_replace( '#^https:#i', 'http:', $base ),
	);
	foreach ( $alts as $prefix ) {
		if ( is_string( $prefix ) && '' !== $prefix && 0 === strpos( $url, $prefix ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the attachment is claimed by the private store. Uncertain → true.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function mankai_portal_email_hero_attachment_is_private( $attachment_id ) {
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return true;
	}
	if ( function_exists( 'mankai_private_media_is_private' ) ) {
		return (bool) mankai_private_media_is_private( $attachment_id );
	}
	if ( function_exists( 'get_post_meta' ) ) {
		$flag = defined( 'MANKAI_PRIVATE_MEDIA_FLAG_META' ) ? MANKAI_PRIVATE_MEDIA_FLAG_META : '_mankai_private_media';
		return '1' === (string) get_post_meta( $attachment_id, $flag, true );
	}
	return true;
}

/**
 * Byte size of one attachment size, or null when unknown.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $size          Size name.
 * @return int|null
 */
function mankai_portal_email_hero_bytes_for_size( $attachment_id, $size ) {
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : (int) $attachment_id;
	$size          = (string) $size;
	if ( $attachment_id < 1 ) {
		return null;
	}

	$file = '';
	if ( function_exists( 'get_attached_file' ) ) {
		$got  = get_attached_file( $attachment_id );
		$file = is_string( $got ) ? $got : '';
	} elseif ( function_exists( 'get_post_meta' ) ) {
		$raw  = get_post_meta( $attachment_id, '_wp_attached_file', true );
		$file = is_string( $raw ) ? $raw : '';
	}
	if ( '' === $file ) {
		return null;
	}

	$path = $file;
	if ( 'full' !== $size && function_exists( 'wp_get_attachment_metadata' ) ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) ) {
			$dir  = str_replace( '\\', '/', (string) dirname( $file ) );
			$path = rtrim( $dir, '/' ) . '/' . ltrim( (string) $meta['sizes'][ $size ]['file'], '/\\' );
		}
	}

	if ( ! is_readable( $path ) && $path !== $file && is_readable( $file ) ) {
		$path = $file;
	}
	if ( ! is_readable( $path ) ) {
		return null;
	}
	$bytes = filesize( $path );
	return false === $bytes ? null : (int) $bytes;
}

/**
 * Session-type featured image for an eligible event. Empty = omit.
 *
 * Never returns a private-media URL or a placeholder.
 *
 * @param string               $event_key Event key.
 * @param array<string, mixed> $context   Event context.
 * @return array{url?:string,alt?:string}
 */
function mankai_portal_email_resolve_hero_image( $event_key, $context ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	$context   = is_array( $context ) ? $context : array();
	if ( '' === $event_key || ! in_array( $event_key, mankai_portal_email_hero_eligible_events(), true ) ) {
		return array();
	}

	$st = mankai_portal_email_hero_session_type( $event_key, $context );
	if ( ! is_array( $st ) || array() === $st ) {
		return array();
	}

	$id = function_exists( 'absint' ) ? absint( $st['featured_image'] ?? 0 ) : (int) ( $st['featured_image'] ?? 0 );
	if ( $id < 1 ) {
		return array();
	}

	$alt = trim( (string) ( $st['label'] ?? '' ) );
	if ( '' === $alt ) {
		$alt = trim( (string) ( $st['name'] ?? '' ) );
	}
	if ( '' === $alt ) {
		return array();
	}

	$limit = 300 * 1024;
	$try   = array( 'large', 'medium_large' );
	foreach ( $try as $size ) {
		if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
			return array();
		}
		$url = (string) wp_get_attachment_image_url( $id, $size );
		if ( '' === $url || ! mankai_portal_email_hero_url_is_public_uploads( $url ) ) {
			continue;
		}
		if ( mankai_portal_email_hero_attachment_is_private( $id ) ) {
			return array();
		}
		$bytes = mankai_portal_email_hero_bytes_for_size( $id, $size );
		if ( null === $bytes ) {
			return array();
		}
		if ( $bytes > $limit ) {
			continue;
		}
		return array(
			'url' => $url,
			'alt' => $alt,
		);
	}

	return array();
}
