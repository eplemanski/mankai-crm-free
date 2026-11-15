<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Attachment/media helpers.

/**
 * Resolves an attachment URL from a stored meta value.
 *
 * @param mixed  $value Meta value holding a URL, an attachment ID, an array, or JSON.
 * @param int    $depth Recursion depth, which stops after 4.
 * @param string $size  Image size to return for a public attachment ('' for the full image). A private attachment is always delivered whole.
 * @return string Attachment URL, or an empty string when none is found.
 */
function mankai_portal_resolve_attachment_url_from_meta_value( $value, $depth = 0, $size = '' ) {
	$depth = absint( $depth );
	if ( $depth > 4 || null === $value || '' === $value ) {
		return '';
	}

	if ( is_array( $value ) ) {
		$candidates = array();

		if ( isset( $value['url'] ) ) {
			$candidates[] = $value['url'];
		}
		if ( isset( $value['id'] ) ) {
			$candidates[] = $value['id'];
		}
		if ( isset( $value['ID'] ) ) {
			$candidates[] = $value['ID'];
		}
		if ( isset( $value[0] ) ) {
			$candidates[] = $value[0];
		}

		foreach ( $candidates as $candidate ) {
			$url = mankai_portal_resolve_attachment_url_from_meta_value( $candidate, $depth + 1, $size );
			if ( $url ) {
				return $url;
			}
		}

		foreach ( $value as $candidate ) {
			$url = mankai_portal_resolve_attachment_url_from_meta_value( $candidate, $depth + 1, $size );
			if ( $url ) {
				return $url;
			}
		}

		return '';
	}

	$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $raw ) {
		return '';
	}

	if ( is_numeric( $raw ) ) {
		$aid = absint( $raw );
		if ( '' !== $size && ! ( function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $aid ) ) ) {
			$sized = wp_get_attachment_image_url( $aid, $size );
			if ( $sized ) {
				return (string) $sized;
			}
		}
		if ( function_exists( 'mankai_private_media_delivery_url' ) ) {
			$url = mankai_private_media_delivery_url( $aid );
		} else {
			$url = wp_get_attachment_url( $aid );
		}
		return $url ? $url : '';
	}

	if ( ( '{' === $raw[0] || '[' === $raw[0] ) && $depth < 4 ) {
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return mankai_portal_resolve_attachment_url_from_meta_value( $decoded, $depth + 1, $size );
		}
	}

	$scheme = wp_parse_url( $raw, PHP_URL_SCHEME );
	if ( $scheme && in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
		// Stored permanent upload URLs for private attachments must not be re-emitted.
		if ( function_exists( 'attachment_url_to_postid' ) && function_exists( 'mankai_private_media_is_private' ) && function_exists( 'mankai_private_media_delivery_url' ) ) {
			$aid = absint( attachment_url_to_postid( $raw ) );
			if ( $aid && mankai_private_media_is_private( $aid ) ) {
				$signed = mankai_private_media_delivery_url( $aid );
				return $signed ? $signed : '';
			}
		}
		return esc_url_raw( $raw, array( 'http', 'https' ) );
	}

	return '';
}

// Removed (audit A6-48): cp_portal_is_image_asset_media(), cp_portal_asset_preview_should_contain() - no references.

/**
 * Returns the profile picture URL stored for a user (the thumbnail size for a public photo: it is shown as a small avatar).
 *
 * @param int $user_id User ID.
 * @return string Profile picture URL, or an empty string when none is stored.
 */
function mankai_portal_get_user_profile_picture_url( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}

	$portal_avatar = get_user_meta( $user_id, '_mankai_portal_avatar', true );
	if ( $portal_avatar ) {
		$url = mankai_portal_resolve_attachment_url_from_meta_value( $portal_avatar, 0, 'thumbnail' );
		if ( $url ) {
			return $url;
		}
	}

	$raw = get_user_meta( $user_id, 'profile-picture', true );
	if ( '' === $raw || null === $raw ) {
		$raw = get_user_meta( $user_id, 'profile picture', true );
	}

	return mankai_portal_resolve_attachment_url_from_meta_value( $raw, 0, 'thumbnail' );
}
