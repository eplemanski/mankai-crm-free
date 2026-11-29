<?php
/**
 * Gallery-owned blob path helpers (GOS-04).
 *
 * Physical layout (G2):
 *   {mankai_private_media_storage_root()}/galleries/{gallery_id}/{blob_id}/
 *
 * Loaded from galleries/domain.php (same as storage.php). Do not add to
 * src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Photos and videos: which rows are videos, and the rules free code keeps for them.
require_once __DIR__ . '/media-kind.php';
// Videos already in a gallery: their files, the client tile and player, the editor tile (adding videos is an add-on's).
require_once __DIR__ . '/video-media.php';
require_once __DIR__ . '/video-client.php';
require_once __DIR__ . '/video-editor-tile.php';

/**
 * Absolute galleries storage root: private root + `/galleries`.
 *
 * Ensures mankai-private still has defense-in-depth deny files.
 *
 * @return string Normalized path with no trailing slash, or empty.
 */
function mankai_gallery_storage_root() {
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}

	$base = '';
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$base = (string) mankai_private_media_storage_root();
	}
	$base = $base ? wp_normalize_path( rtrim( $base, '/\\' ) ) : '';
	if ( '' === $base ) {
		return '';
	}

	$root = $base . '/galleries';
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $root );
	}

	return $root;
}

/**
 * Directory for one blob: {storage_root}/{gallery_id}/{blob_id}.
 *
 * IDs are coerced to positive integers so path segments cannot contain `..`.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    `mankai_gallery_blobs.id`.
 * @return string Normalized path or empty when unsafe / invalid.
 */
function mankai_gallery_blob_dir( $gallery_id, $blob_id ) {
	$gallery_id = absint( $gallery_id );
	$blob_id    = absint( $blob_id );
	if ( ! $gallery_id || ! $blob_id ) {
		return '';
	}

	$root = mankai_gallery_storage_root();
	if ( '' === $root ) {
		return '';
	}

	$path = wp_normalize_path( $root . '/' . $gallery_id . '/' . $blob_id );
	if ( ! mankai_gallery_path_is_safe( $path ) ) {
		return '';
	}

	// A photo still only in the folder an older version used outside uploads is copied across first (legacy-read.php).
	return function_exists( 'mankai_private_media_pull_legacy' ) ? mankai_private_media_pull_legacy( $path ) : $path;
}

/**
 * Directory for one gallery's blob tree: {storage_root}/{gallery_id}.
 *
 * Confined with {@see mankai_gallery_path_is_safe()}. Never returns the
 * print-orders tree or the private root itself.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Normalized path or empty when unsafe / invalid.
 */
function mankai_gallery_gallery_dir( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return '';
	}

	$root = mankai_gallery_storage_root();
	if ( '' === $root ) {
		return '';
	}

	$path = wp_normalize_path( $root . '/' . $gallery_id );
	if ( ! mankai_gallery_path_is_safe( $path ) ) {
		return '';
	}

	return $path;
}

/**
 * Resolve a blob variant file under the confined blob directory (G2 / G5).
 *
 * A missing preview (thumb, view) falls back to the original unless $allow_original is false.
 * These are the clean files: what a client is served, stamped when the gallery's watermark is on,
 * is decided by mankai_portal_gallery_blob_serve_path() (image-proxy.php, watermark-serve.php).
 *
 * @param int    $gallery_id     Gallery post ID.
 * @param int    $blob_id        Blob PK.
 * @param string $variant        thumb|view|full.
 * @param bool   $allow_original Whether a missing preview may fall back to the original.
 * @return string Absolute safe path or empty.
 */
function mankai_gallery_blob_variant_path( $gallery_id, $blob_id, $variant, $allow_original = true ) {
	$dir = mankai_gallery_blob_dir( $gallery_id, $blob_id );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return '';
	}

	$variant = strtolower( preg_replace( '/[^a-z0-9_]/', '', (string) $variant ) );
	if ( ! in_array( $variant, array( 'thumb', 'view', 'full' ), true ) ) {
		$variant = 'view';
	}

	// preview.jpg is the 1600 px preview; view.jpg is the same thing from before serve-time watermarks.
	$candidates = 'thumb' === $variant ? array( $dir . '/thumb.jpg' ) : array();
	if ( 'thumb' === $variant || 'view' === $variant ) {
		$candidates[] = $dir . '/preview.jpg';
		$candidates[] = $dir . '/view.jpg';
	}
	if ( 'full' === $variant || $allow_original ) {
		foreach ( array( 'jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff' ) as $ext ) {
			$candidates[] = $dir . '/original.' . $ext;
		}
	}

	foreach ( $candidates as $path ) {
		$path = wp_normalize_path( $path );
		if ( is_file( $path ) && is_readable( $path ) && mankai_gallery_path_is_safe( $path ) ) {
			return $path;
		}
	}

	return '';
}

/**
 * Strict vault confinement, for destructive operations.
 *
 * Audit A7-25: mankai_gallery_path_is_safe() promises confinement to the vault, but
 * for any EXISTING path it delegates to mankai_private_media_path_is_safe(), which
 * legitimately includes the uploads basedir so that dual-read works. The jail
 * therefore silently widens to the whole of wp-content/uploads - harmless for a
 * read, wrong for a recursive delete walker.
 *
 * This variant applies only the narrow root check (storage root and legacy
 * protected dir), resolves symlinks, and refuses a path it cannot resolve. The
 * permissive function is deliberately left alone: read paths depend on the
 * wider allowance, and narrowing those without runtime evidence of where blobs
 * actually live would risk breaking retrieval.
 *
 * @param string $path Candidate absolute path.
 * @return bool
 */
function mankai_gallery_path_is_strictly_vaulted( $path ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path || false !== strpos( $path, "\0" ) || false !== strpos( $path, '..' ) ) {
		return false;
	}

	$real = realpath( $path );
	if ( false === $real ) {
		return false;
	}
	$check = wp_normalize_path( $real );

	$roots = array();
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$roots[] = (string) mankai_private_media_storage_root();
	}
	if ( function_exists( 'mankai_private_media_legacy_protected_dir' ) ) {
		$roots[] = (string) mankai_private_media_legacy_protected_dir();
	}

	foreach ( $roots as $base ) {
		$base = wp_normalize_path( rtrim( (string) $base, '/\\' ) );
		if ( '' === $base ) {
			continue;
		}
		$real_base = realpath( $base );
		if ( false === $real_base ) {
			continue;
		}
		$base   = wp_normalize_path( $real_base );
		$prefix = function_exists( 'trailingslashit' ) ? trailingslashit( $base ) : ( $base . '/' );
		if ( $check === $base || 0 === strpos( $check, $prefix ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether $path is confined to the private storage root or the legacy
 * protected dir. Refuses `..` and paths outside those roots (G13 / §7).
 *
 * Non-existent paths are allowed when their normalized form stays under a
 * known root (mkdir happens at ingest). Existing paths are realpath-checked.
 *
 * @param string $path Candidate absolute path.
 * @return bool
 */
function mankai_gallery_path_is_safe( $path ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path || false !== strpos( $path, "\0" ) || false !== strpos( $path, '..' ) ) {
		return false;
	}

	if ( function_exists( 'mankai_private_media_path_is_safe' ) && file_exists( $path ) ) {
		return (bool) mankai_private_media_path_is_safe( $path );
	}

	$check = $path;
	$real  = realpath( $path );
	if ( false !== $real ) {
		$check = wp_normalize_path( $real );
	}

	$roots = array();
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$roots[] = (string) mankai_private_media_storage_root();
	}
	if ( function_exists( 'mankai_private_media_legacy_protected_dir' ) ) {
		$roots[] = (string) mankai_private_media_legacy_protected_dir();
	}

	foreach ( $roots as $base ) {
		$base = wp_normalize_path( rtrim( (string) $base, '/\\' ) );
		if ( '' === $base ) {
			continue;
		}
		$real_base = realpath( $base );
		if ( false !== $real_base ) {
			$base = wp_normalize_path( $real_base );
		}
		$prefix = function_exists( 'trailingslashit' ) ? trailingslashit( $base ) : ( $base . '/' );
		if ( $check === $base || 0 === strpos( $check, $prefix ) ) {
			return true;
		}
	}

	return false;
}
