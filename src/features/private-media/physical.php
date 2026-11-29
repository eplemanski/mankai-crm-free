<?php
/**
 * LB-001C / LB-001 final — Physical private-media storage + cutover helpers.
 *
 * Confidential bytes live under one storage root in the plugin's uploads folder
 * (uploads/mankai-crm/mankai-vault-<24 hex>/mankai-private/, storage-root.php); sites from
 * before 2026-11 keep their saved folder until they move it (storage-move.php).
 *
 * The deny files (.htaccess, web.config) are defense in depth only: nginx ignores them.
 * The portable boundary is an unguessable folder + signed streamer + URL emission filters.
 *
 * Legacy uploads/cp-private/ paths remain readable for dual-read / migration.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy uploads folder slug kept for dual-read.
 *
 * @deprecated Legacy slug under uploads, dual-read only.
 */
const MANKAI_PRIVATE_MEDIA_DIR_SLUG     = 'cp-private';
const MANKAI_PRIVATE_MEDIA_STORAGE_SLUG = 'mankai-private';
const MANKAI_PRIVATE_MEDIA_PHYS_META    = '_mankai_private_media_phys';

require_once __DIR__ . '/storage-root.php';

/**
 * Absolute filesystem root for confidential media: a random-named folder in the plugin's
 * uploads folder (storage-root.php picks and keeps it).
 *
 * @return string Normalized absolute path (no trailing slash) or empty.
 */
function mankai_private_media_storage_root() {
	/**
	 * Filter the confidential media storage root (hosting overrides, PHPUnit).
	 *
	 * @param string $root Absolute directory path.
	 */
	$root = (string) apply_filters( 'mankai_private_media_storage_root', mankai_private_media_auto_storage_root() );
	return $root ? wp_normalize_path( rtrim( $root, '/\\' ) ) : '';
}

/**
 * Whether the confidential-media vault sits inside the web document root.
 *
 * Audit A7-05: matters for a folder an older version saved beside WordPress. That
 * folder is outside the docroot only when ABSPATH *is* the docroot; on "WordPress
 * in its own directory" and Bedrock-style layouts it lands inside it, with
 * guessable integer paths and no random folder name. A vault in uploads is always
 * inside the docroot and relies on its random name instead (storage-guards.php).
 *
 * Nothing here relocates anything: the studio moves files from System Health
 * (storage-move.php). This only reports, via the check private_media_root.
 *
 * @return bool True when the vault is web-exposed, false when it is safe or
 *              cannot be determined.
 */
function mankai_private_media_root_is_web_exposed() {
	$root = '' !== mankai_private_media_legacy_root() ? mankai_private_media_legacy_root() : mankai_private_media_storage_root(); // Old files first: they are where exposure matters.
	if ( '' === $root ) {
		return false;
	}

	$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_normalize_path( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : '';
	if ( '' === $docroot ) {
		return false;
	}
	$real_docroot = realpath( $docroot );
	if ( false !== $real_docroot ) {
		$docroot = wp_normalize_path( $real_docroot );
	}
	$docroot = rtrim( $docroot, '/' );
	if ( '' === $docroot ) {
		return false;
	}

	$real_root = realpath( $root );
	$check     = ( false !== $real_root ) ? wp_normalize_path( $real_root ) : $root;

	return ( $check === $docroot || 0 === strpos( $check, $docroot . '/' ) );
}

/**
 * Legacy protected directory under uploads (pre-launch dual-read).
 *
 * @return string Normalized absolute path or empty.
 */
function mankai_private_media_legacy_protected_dir() {
	$upload  = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
	$basedir = isset( $upload['basedir'] ) ? wp_normalize_path( (string) $upload['basedir'] ) : '';
	if ( '' === $basedir ) {
		return '';
	}
	return wp_normalize_path( trailingslashit( $basedir ) . MANKAI_PRIVATE_MEDIA_DIR_SLUG );
}

/**
 * Ensure protected storage exists; write defense-in-depth guards.
 *
 * @return array{path:string,url:string} url is always empty (not publicly mapped).
 */
function mankai_private_media_ensure_protected_dir() {
	$path = mankai_private_media_storage_root();
	if ( '' === $path ) {
		return array(
			'path' => '',
			'url'  => '',
		);
	}

	// Makes the folder and writes index.php, .htaccess, web.config and README.txt (storage-guards.php).
	mankai_private_media_protect_layout( $path );

	return array(
		'path' => $path,
		'url'  => '', // Intentionally not web-addressable.
	);
}

/**
 * Whether a path is under the active or legacy protected storage tree.
 *
 * @param string $path Absolute path.
 * @return bool
 */
function mankai_private_media_path_is_protected( $path ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path || false !== strpos( $path, "\0" ) ) { // A NUL byte is never in a real file name; realpath() throws on one.
		return false;
	}

	$roots = array_filter(
		array(
			mankai_private_media_storage_root(),
			mankai_private_media_legacy_protected_dir(),
		)
	);

	foreach ( $roots as $base ) {
		$base = wp_normalize_path( (string) $base );
		if ( '' === $base ) {
			continue;
		}
		$real_base = realpath( $base );
		$real_path = realpath( $path );
		if ( false === $real_base || false === $real_path ) {
			if ( 0 === strpos( $path, trailingslashit( $base ) ) && ! mankai_private_media_path_contains_dotdot( substr( $path, strlen( trailingslashit( $base ) ) ) ) ) {
				return true;
			}
			continue;
		}
		if ( 0 === strpos( wp_normalize_path( $real_path ), trailingslashit( wp_normalize_path( $real_base ) ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Resolve a relative uploads path to an absolute path confined under uploads basedir.
 *
 * Rejects absolute paths outside uploads and any path that escapes via .. segments.
 *
 * @param string $relative Relative path under uploads (or absolute under uploads).
 * @return string Absolute normalized path, or empty string when unsafe/invalid.
 */
function mankai_private_media_resolve_under_uploads( $relative ) {
	$relative = wp_normalize_path( (string) $relative );
	if ( '' === $relative ) {
		return '';
	}

	$upload = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
	$base   = isset( $upload['basedir'] ) ? wp_normalize_path( (string) $upload['basedir'] ) : '';
	if ( '' === $base ) {
		return '';
	}

	// Disallow null bytes / empty segments that look like escape attempts.
	if ( false !== strpos( $relative, "\0" ) || mankai_private_media_path_contains_dotdot( $relative ) ) {
		return '';
	}

	if ( preg_match( '#^(?:[a-z]:)?/#i', $relative ) ) {
		$candidate = $relative;
	} else {
		// Strip leading ../ style escapes before join.
		$parts = array();
		foreach ( explode( '/', ltrim( $relative, '/' ) ) as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				return '';
			}
			$parts[] = $seg;
		}
		$candidate = trailingslashit( $base ) . implode( '/', $parts );
	}

	$candidate = wp_normalize_path( $candidate );
	$real_base = realpath( $base );
	$prefix    = trailingslashit( $real_base ? wp_normalize_path( $real_base ) : $base );
	if ( 0 !== strpos( $candidate, $prefix ) && 0 !== strpos( $candidate, trailingslashit( $base ) ) ) {
		return '';
	}

	return $candidate;
}

/**
 * Resolve a stored protected path (absolute, legacy cp-private/*, or relative under storage root).
 *
 * @param string $stored Stored path from phys meta / attached file.
 * @return string Absolute normalized path, or empty when unsafe.
 */
function mankai_private_media_resolve_protected_path( $stored ) {
	$stored = mankai_private_media_translate_moved_path( wp_normalize_path( (string) $stored ) ); // An old folder's path maps to the folder in use.
	if ( '' === $stored || false !== strpos( $stored, "\0" ) ) {
		return '';
	}

	if ( preg_match( '#^(?:[a-z]:)?/#i', $stored ) ) {
		return mankai_private_media_path_is_protected( $stored ) ? $stored : '';
	}

	// Legacy relative under uploads/cp-private/.
	if ( 0 === strpos( $stored, MANKAI_PRIVATE_MEDIA_DIR_SLUG . '/' ) || MANKAI_PRIVATE_MEDIA_DIR_SLUG === $stored ) {
		return mankai_private_media_resolve_under_uploads( $stored );
	}

	$root = mankai_private_media_storage_root();
	if ( '' === $root ) {
		return '';
	}

	$parts = array();
	foreach ( explode( '/', ltrim( $stored, '/' ) ) as $seg ) {
		if ( '' === $seg || '.' === $seg ) {
			continue;
		}
		if ( '..' === $seg ) {
			return '';
		}
		$parts[] = $seg;
	}
	$candidate = mankai_private_media_pull_legacy( wp_normalize_path( trailingslashit( $root ) . implode( '/', $parts ) ) );
	return mankai_private_media_path_is_protected( $candidate ) ? $candidate : '';
}

/**
 * Opaque relative directory for an attachment under the private storage root.
 *
 * @param int $attachment_id Attachment ID.
 * @return string Relative path (no trailing slash), e.g. ab/cd/123.
 */
function mankai_private_media_private_relative_dir( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$hash          = substr( hash_hmac( 'sha256', (string) $attachment_id, wp_salt( 'cp_private_media_path' ) ), 0, 8 );
	return substr( $hash, 0, 2 ) . '/' . substr( $hash, 2, 2 ) . '/' . $attachment_id;
}

/**
 * Persist an absolute attached-file path without WordPress mis-joining it under uploads.
 *
 * Core get_attached_file() only treats Windows paths as absolute when the drive letter
 * is followed by a backslash (`C:\…`). Forward-slash forms (`C:/…`) are wrongly
 * prefixed with the uploads basedir — which breaks outside-uploads private storage.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $abs_path      Absolute filesystem path.
 * @return void
 */
function mankai_private_media_set_attached_file( $attachment_id, $abs_path ) {
	$attachment_id = absint( $attachment_id );
	$abs_path      = (string) $abs_path;
	if ( ! $attachment_id || '' === $abs_path ) {
		return;
	}

	$store = $abs_path;
	if ( preg_match( '#^[a-zA-Z]:[\\\\/]#', $abs_path ) ) {
		// Prefer native Windows separators so core absolute-path detection works.
		$store = str_replace( '/', '\\', $abs_path );
	}

	// update_post_meta() unslashes, which would strip a Windows path's backslashes.
	update_post_meta( $attachment_id, '_wp_attached_file', function_exists( 'wp_slash' ) ? wp_slash( $store ) : $store );
}

/**
 * Filter get_attached_file so private storage paths resolve correctly on Windows.
 *
 * @param string|false $file          Path from core.
 * @param int          $attachment_id Attachment ID.
 * @return string|false
 */
function mankai_private_media_filter_get_attached_file( $file, $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return $file;
	}

	$raw = get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( is_string( $raw ) && '' !== $raw ) {
		// Absolute (drive letter with either slash, or Unix); one under the folder a move left maps to the current one.
		if ( preg_match( '#^[a-zA-Z]:[\\\\/]#', $raw ) || '/' === $raw[0] ) {
			return mankai_private_media_translate_moved_path( wp_normalize_path( $raw ) );
		}
	}

	if ( function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $attachment_id ) ) {
		$phys = mankai_private_media_get_phys_meta( $attachment_id );
		if ( ! empty( $phys['dest_file'] ) ) {
			$resolved = mankai_private_media_resolve_protected_path( (string) $phys['dest_file'] );
			if ( $resolved && file_exists( $resolved ) ) {
				return $resolved;
			}
		}
	}

	// Repair already-corrupted joins: uploadsBasedir + "C:/…"
	if ( is_string( $file ) && preg_match( '#^[a-zA-Z]:/.+[a-zA-Z]:/#', wp_normalize_path( $file ) ) ) {
		if ( preg_match( '#([a-zA-Z]:/.*)$#', wp_normalize_path( $file ), $m ) ) {
			$candidate = $m[1];
			if ( mankai_private_media_path_is_protected( $candidate ) || ( function_exists( 'mankai_private_media_path_is_safe' ) && mankai_private_media_path_is_safe( $candidate ) ) ) {
				return $candidate;
			}
		}
	}

	return $file;
}
add_filter( 'get_attached_file', 'mankai_private_media_filter_get_attached_file', 1, 2 );

/**
 * Read physical migration metadata for an attachment.
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string,mixed>
 */
function mankai_private_media_get_phys_meta( $attachment_id ) {
	$raw = get_post_meta( absint( $attachment_id ), MANKAI_PRIVATE_MEDIA_PHYS_META, true );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Persist physical migration metadata.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param array<string,mixed> $meta          Meta payload.
 * @return void
 */
function mankai_private_media_update_phys_meta( $attachment_id, array $meta ) {
	update_post_meta( absint( $attachment_id ), MANKAI_PRIVATE_MEDIA_PHYS_META, $meta );
}

/**
 * Fingerprint a file for verify (size + sha256 when available).
 *
 * @param string $path Absolute path.
 * @return array{size:int,sha256:string}|null
 */
function mankai_private_media_file_fingerprint( $path ) {
	$path = (string) $path;
	if ( '' === $path || ! file_exists( $path ) || ! is_readable( $path ) ) {
		return null;
	}
	$size = (int) filesize( $path );
	$hash = '';
	if ( function_exists( 'hash_file' ) ) {
		$hashed = hash_file( 'sha256', $path );
		$hash   = is_string( $hashed ) ? $hashed : '';
	}
	return array(
		'size'   => $size,
		'sha256' => $hash,
	);
}

/**
 * Whether two fingerprints match (size required; sha256 when both present).
 *
 * @param array{size?:int,sha256?:string}|null $a Fingerprint A.
 * @param array{size?:int,sha256?:string}|null $b Fingerprint B.
 * @return bool
 */
function mankai_private_media_fingerprints_match( $a, $b ) {
	if ( ! is_array( $a ) || ! is_array( $b ) ) {
		return false;
	}
	if ( (int) ( $a['size'] ?? -1 ) !== (int) ( $b['size'] ?? -2 ) ) {
		return false;
	}
	$ha = (string) ( $a['sha256'] ?? '' );
	$hb = (string) ( $b['sha256'] ?? '' );
	if ( '' !== $ha && '' !== $hb ) {
		return hash_equals( $ha, $hb );
	}
	return true;
}

/**
 * Candidate directories where WordPress may store attachment binaries for an ID.
 *
 * Includes the current attached-file directory AND the historical public uploads
 * directory (prev_file / metadata file). Required because large-image
 * `original_image` can remain under uploads after the scaled main file was
 * relocated into private storage.
 *
 * @param int $attachment_id Attachment ID.
 * @return array<int,string> Normalized absolute directories (deduped).
 */
function mankai_private_media_attachment_candidate_dirs( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$dirs          = array();

	$main = function_exists( 'get_attached_file' ) ? get_attached_file( $attachment_id ) : '';
	if ( is_string( $main ) && '' !== $main ) {
		$dirs[] = wp_normalize_path( dirname( $main ) );
	}

	$phys = mankai_private_media_get_phys_meta( $attachment_id );
	if ( ! empty( $phys['prev_file'] ) ) {
		$prev_abs = mankai_private_media_resolve_under_uploads( (string) $phys['prev_file'] );
		if ( $prev_abs ) {
			$dirs[] = wp_normalize_path( dirname( $prev_abs ) );
		}
	}

	$meta = function_exists( 'wp_get_attachment_metadata' )
		? wp_get_attachment_metadata( $attachment_id )
		: get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
	if ( is_array( $meta ) && ! empty( $meta['file'] ) && is_string( $meta['file'] ) ) {
		$meta_file = wp_normalize_path( (string) $meta['file'] );
		// Relative uploads path (e.g. 2026/07/IMG-scaled.jpg).
		if ( ! preg_match( '#^(?:[a-z]:)?/#i', $meta_file ) ) {
			$resolved = mankai_private_media_resolve_under_uploads( $meta_file );
			if ( $resolved ) {
				$dirs[] = wp_normalize_path( dirname( $resolved ) );
			}
		} else {
			$dirs[] = wp_normalize_path( dirname( $meta_file ) );
		}
	}

	$raw_attached = get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( is_string( $raw_attached ) && '' !== $raw_attached && ! preg_match( '#^(?:[a-z]:)?[\\\\/]#i', $raw_attached ) ) {
		$resolved = mankai_private_media_resolve_under_uploads( $raw_attached );
		if ( $resolved ) {
			$dirs[] = wp_normalize_path( dirname( $resolved ) );
		}
	}

	$dirs = array_values( array_unique( array_filter( $dirs ) ) );
	return $dirs;
}

/**
 * Resolve a metadata basename to the first existing absolute path under candidate dirs.
 *
 * @param string            $basename Filename only (no directories).
 * @param array<int,string> $dirs     Candidate directories.
 * @return string Absolute normalized path or empty.
 */
function mankai_private_media_resolve_basename_in_dirs( $basename, array $dirs ) {
	$basename = wp_basename( (string) $basename );
	if ( '' === $basename || false !== strpos( $basename, '..' ) || false !== strpos( $basename, '/' ) || false !== strpos( $basename, '\\' ) ) {
		return '';
	}
	foreach ( $dirs as $dir ) {
		$dir = wp_normalize_path( (string) $dir );
		if ( '' === $dir ) {
			continue;
		}
		$candidate = $dir . '/' . $basename;
		if ( file_exists( $candidate ) ) {
			return $candidate;
		}
	}
	return '';
}

/**
 * List EVERY physical file belonging to an attachment (main, sizes, original_image, backups).
 *
 * Uses WordPress attachment metadata authoritatively. Does not invent filenames.
 * Deduplicates by normalized path. Tolerates missing files (still listed when path
 * can be resolved next to a known sibling so relocate can report gaps).
 *
 * @param int $attachment_id Attachment ID.
 * @return array<int,array{role:string,path:string,basename:string}>
 */
function mankai_private_media_list_attachment_disk_files( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$out           = array();
	$seen          = array();

	$add = static function ( $role, $path ) use ( &$out, &$seen ) {
		$path = wp_normalize_path( (string) $path );
		if ( '' === $path ) {
			return;
		}
		$key = strtolower( $path );
		if ( isset( $seen[ $key ] ) ) {
			return;
		}
		$seen[ $key ] = true;
		$out[]        = array(
			'role'     => (string) $role,
			'path'     => $path,
			'basename' => wp_basename( $path ),
		);
	};

	$main = function_exists( 'get_attached_file' ) ? get_attached_file( $attachment_id ) : '';
	$main = is_string( $main ) && '' !== $main ? wp_normalize_path( $main ) : '';
	if ( '' === $main ) {
		return $out;
	}
	$add( 'full', $main );

	$dirs = mankai_private_media_attachment_candidate_dirs( $attachment_id );
	$meta = function_exists( 'wp_get_attachment_metadata' )
		? wp_get_attachment_metadata( $attachment_id )
		: get_post_meta( $attachment_id, '_wp_attachment_metadata', true );

	if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $size_name => $info ) {
			if ( ! is_array( $info ) || empty( $info['file'] ) ) {
				continue;
			}
			$base = wp_basename( (string) $info['file'] );
			$path = mankai_private_media_resolve_basename_in_dirs( $base, $dirs );
			if ( '' === $path ) {
				// Prefer sibling of current main for relocate bookkeeping.
				$path = wp_normalize_path( dirname( $main ) . '/' . $base );
			}
			$add( 'size:' . sanitize_key( (string) $size_name ), $path );
		}
	}

	// Large-image full-resolution original kept beside the -scaled main file.
	$original_name = '';
	if ( is_array( $meta ) && ! empty( $meta['original_image'] ) ) {
		$original_name = wp_basename( (string) $meta['original_image'] );
	}
	if ( '' !== $original_name ) {
		$path = mankai_private_media_resolve_basename_in_dirs( $original_name, $dirs );
		if ( '' === $path && function_exists( 'wp_get_original_image_path' ) ) {
			$wp_orig = wp_get_original_image_path( $attachment_id );
			if ( is_string( $wp_orig ) && '' !== $wp_orig && file_exists( $wp_orig ) ) {
				$path = wp_normalize_path( $wp_orig );
			}
		}
		if ( '' === $path ) {
			$path = wp_normalize_path( dirname( $main ) . '/' . $original_name );
		}
		$add( 'original_image', $path );
	}

	// Image-edit backups (e.g. full-orig, scaled prior versions).
	$backups = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
	if ( is_array( $backups ) ) {
		foreach ( $backups as $backup_key => $info ) {
			if ( ! is_array( $info ) || empty( $info['file'] ) ) {
				continue;
			}
			$base = wp_basename( (string) $info['file'] );
			$path = mankai_private_media_resolve_basename_in_dirs( $base, $dirs );
			if ( '' === $path ) {
				$path = wp_normalize_path( dirname( $main ) . '/' . $base );
			}
			$add( 'backup:' . sanitize_key( (string) $backup_key ), $path );
		}
	}

	return $out;
}

/**
 * Public uploads directories that may still hold confidential sidecars.
 *
 * @param int $attachment_id Attachment ID.
 * @return array<int,string>
 */
function mankai_private_media_public_candidate_dirs( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$upload        = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
	$base          = isset( $upload['basedir'] ) ? wp_normalize_path( (string) $upload['basedir'] ) : '';
	if ( '' === $base ) {
		return array();
	}
	$base_slash = trailingslashit( $base );
	$legacy     = function_exists( 'mankai_private_media_legacy_protected_dir' ) ? wp_normalize_path( (string) mankai_private_media_legacy_protected_dir() ) : '';
	$dirs       = array();

	foreach ( mankai_private_media_attachment_candidate_dirs( $attachment_id ) as $dir ) {
		$dir = wp_normalize_path( (string) $dir );
		if ( '' === $dir || 0 !== strpos( $dir, $base_slash ) ) {
			continue;
		}
		if ( $legacy && 0 === strpos( $dir, trailingslashit( $legacy ) ) ) {
			continue;
		}
		if ( function_exists( 'mankai_private_media_path_is_protected' ) && mankai_private_media_path_is_protected( $dir ) ) {
			continue;
		}
		$dirs[] = $dir;
	}

	return array_values( array_unique( $dirs ) );
}

/**
 * Basenames WordPress metadata associates with an attachment.
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string,string> Map of role => basename.
 */
function mankai_private_media_attachment_expected_basenames( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$map           = array();

	$phys = mankai_private_media_get_phys_meta( $attachment_id );
	if ( ! empty( $phys['prev_file'] ) ) {
		$map['full'] = wp_basename( (string) $phys['prev_file'] );
	}

	$raw = get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( is_string( $raw ) && '' !== $raw && ! preg_match( '#^(?:[a-z]:)?[\\\\/]#i', $raw ) ) {
		$map['full'] = wp_basename( $raw );
	}

	$meta = function_exists( 'wp_get_attachment_metadata' )
		? wp_get_attachment_metadata( $attachment_id )
		: get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
	if ( is_array( $meta ) ) {
		if ( ! empty( $meta['file'] ) && is_string( $meta['file'] ) && ! preg_match( '#^(?:[a-z]:)?/#i', wp_normalize_path( $meta['file'] ) ) ) {
			$map['full'] = wp_basename( (string) $meta['file'] );
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$map['original_image'] = wp_basename( (string) $meta['original_image'] );
		}
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_name => $info ) {
				if ( is_array( $info ) && ! empty( $info['file'] ) ) {
					$map[ 'size:' . sanitize_key( (string) $size_name ) ] = wp_basename( (string) $info['file'] );
				}
			}
		}
	}

	$backups = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
	if ( is_array( $backups ) ) {
		foreach ( $backups as $backup_key => $info ) {
			if ( is_array( $info ) && ! empty( $info['file'] ) ) {
				$map[ 'backup:' . sanitize_key( (string) $backup_key ) ] = wp_basename( (string) $info['file'] );
			}
		}
	}

	return $map;
}

/**
 * List confidential attachment files that still exist under public uploads.
 *
 * Scans public directories for metadata basenames even when a protected copy already
 * exists (so a reintroduced public original_image leftover is still detected).
 *
 * @param int $attachment_id Attachment ID.
 * @return array<int,array{role:string,path:string,basename:string}>
 */
function mankai_private_media_list_public_leftover_files( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$out           = array();
	$seen          = array();
	$dirs          = mankai_private_media_public_candidate_dirs( $attachment_id );
	$basenames     = mankai_private_media_attachment_expected_basenames( $attachment_id );

	foreach ( $basenames as $role => $basename ) {
		$basename = wp_basename( (string) $basename );
		if ( '' === $basename || false !== strpos( $basename, '..' ) ) {
			continue;
		}
		foreach ( $dirs as $dir ) {
			$path = wp_normalize_path( trailingslashit( $dir ) . $basename );
			if ( ! file_exists( $path ) ) {
				continue;
			}
			if ( function_exists( 'mankai_private_media_path_is_protected' ) && mankai_private_media_path_is_protected( $path ) ) {
				continue;
			}
			if ( ! function_exists( 'mankai_private_media_path_is_safe' ) || ! mankai_private_media_path_is_safe( $path ) ) {
				continue;
			}
			$key = strtolower( $path );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'role'     => (string) $role,
				'path'     => $path,
				'basename' => $basename,
			);
		}
	}

	return $out;
}

/**
 * Copy one file into the protected tree. Does not delete the source.
 *
 * @param string $src_abs  Absolute source path (must be safe under uploads).
 * @param string $dest_abs Absolute destination path (must be under cp-private).
 * @return true|WP_Error
 */
function mankai_private_media_copy_into_protected( $src_abs, $dest_abs ) {
	$src_abs  = wp_normalize_path( (string) $src_abs );
	$dest_abs = wp_normalize_path( (string) $dest_abs );

	if ( '' === $src_abs || ! file_exists( $src_abs ) || ! is_readable( $src_abs ) ) {
		return new WP_Error( 'cp_private_media_src_missing', 'Source file missing or unreadable.' );
	}
	if ( ! function_exists( 'mankai_private_media_path_is_safe' ) || ! mankai_private_media_path_is_safe( $src_abs ) ) {
		return new WP_Error( 'cp_private_media_src_unsafe', 'Source path fails confinement.' );
	}

	mankai_private_media_ensure_protected_dir();
	if ( ! mankai_private_media_path_is_protected( $dest_abs ) ) {
		return new WP_Error( 'cp_private_media_dest_unsafe', 'Destination escapes protected directory.' );
	}

	$dest_dir = dirname( $dest_abs );
	if ( ! is_dir( $dest_dir ) ) {
		mankai_private_media_mkdir( $dest_dir );
	}
	if ( ! is_dir( $dest_dir ) ) {
		return new WP_Error( 'cp_private_media_dest_dir', 'Could not create destination directory.' );
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
	if ( ! copy( $src_abs, $dest_abs ) ) {
		return new WP_Error( 'cp_private_media_copy_failed', 'Copy into protected directory failed.' );
	}

	$src_fp  = mankai_private_media_file_fingerprint( $src_abs );
	$dest_fp = mankai_private_media_file_fingerprint( $dest_abs );
	if ( ! mankai_private_media_fingerprints_match( $src_fp, $dest_fp ) ) {
		if ( file_exists( $dest_abs ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $dest_abs );
		}
		return new WP_Error( 'cp_private_media_verify_copy', 'Destination fingerprint mismatch; copy discarded.' );
	}

	return true;
}

/**
 * Relocate any remaining public-upload sidecars for an already-protected attachment.
 *
 * Primary use: WordPress `original_image` left under /uploads/ after the scaled
 * main file was moved into mankai-private/.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{ok:bool,moved:int,error?:string}
 */
function mankai_private_media_relocate_public_leftovers( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$moved         = 0;
	if ( ! $attachment_id || ! mankai_private_media_is_private( $attachment_id ) ) {
		return array(
			'ok'    => true,
			'moved' => 0,
		);
	}

	$leftovers = mankai_private_media_list_public_leftover_files( $attachment_id );
	if ( empty( $leftovers ) ) {
		return array(
			'ok'    => true,
			'moved' => 0,
		);
	}

	mankai_private_media_ensure_protected_dir();
	$dest_rel_dir = mankai_private_media_private_relative_dir( $attachment_id );
	$phys         = mankai_private_media_get_phys_meta( $attachment_id );
	$sizes        = isset( $phys['sizes'] ) && is_array( $phys['sizes'] ) ? $phys['sizes'] : array();

	foreach ( $leftovers as $file ) {
		$src = (string) ( $file['path'] ?? '' );
		if ( '' === $src || ! file_exists( $src ) ) {
			continue;
		}
		$basename = wp_basename( (string) ( $file['basename'] ?? $src ) );
		if ( '' === $basename || false !== strpos( $basename, '..' ) ) {
			return array(
				'ok'    => false,
				'moved' => $moved,
				'error' => 'bad_basename',
			);
		}
		$dest_rel = $dest_rel_dir . '/' . $basename;
		$dest_abs = mankai_private_media_resolve_protected_path( $dest_rel );
		if ( '' === $dest_abs ) {
			return array(
				'ok'    => false,
				'moved' => $moved,
				'error' => 'dest_resolve_failed',
			);
		}

		if ( ! file_exists( $dest_abs ) ) {
			$result = mankai_private_media_copy_into_protected( $src, $dest_abs );
			if ( is_wp_error( $result ) ) {
				return array(
					'ok'    => false,
					'moved' => $moved,
					'error' => $result->get_error_code(),
				);
			}
		} else {
			$src_fp  = mankai_private_media_file_fingerprint( $src );
			$dest_fp = mankai_private_media_file_fingerprint( $dest_abs );
			if ( ! mankai_private_media_fingerprints_match( $src_fp, $dest_fp ) ) {
				// Refresh protected bytes from the public leftover, then remove the public copy.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink( $dest_abs );
				$result = mankai_private_media_copy_into_protected( $src, $dest_abs );
				if ( is_wp_error( $result ) ) {
					return array(
						'ok'    => false,
						'moved' => $moved,
						'error' => $result->get_error_code(),
					);
				}
			}
		}

		$fp = mankai_private_media_file_fingerprint( $dest_abs );
		if ( file_exists( $dest_abs ) && filesize( $dest_abs ) > 0 ) {
			@unlink( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- the protected copy exists; a wp_delete_file filter must not be able to keep the public one.
		}

		$row = array(
			'role'      => (string) ( $file['role'] ?? 'sidecar' ),
			'prev_path' => $src,
			'dest_rel'  => $dest_rel,
			'size'      => (int) ( $fp['size'] ?? 0 ),
			'sha256'    => (string) ( $fp['sha256'] ?? '' ),
		);
		// Replace any prior phys size row for this dest so verify fingerprints stay accurate.
		$replaced = false;
		foreach ( $sizes as $idx => $existing ) {
			if ( is_array( $existing ) && (string) ( $existing['dest_rel'] ?? '' ) === $dest_rel ) {
				$sizes[ $idx ] = $row;
				$replaced      = true;
				break;
			}
		}
		if ( ! $replaced ) {
			$sizes[] = $row;
		}
		++$moved;
	}

	if ( $moved > 0 ) {
		$phys['sizes']          = $sizes;
		$phys['source_removed'] = false; // Force verify pass to reconcile.
		if ( 'verified' === ( $phys['status'] ?? '' ) ) {
			$phys['status'] = 'copied';
		}
		$phys['leftovers_relocated_at'] = time();
		mankai_private_media_update_phys_meta( $attachment_id, $phys );
	}

	return array(
		'ok'    => true,
		'moved' => $moved,
	);
}

/**
 * Relocate a private attachment into cp-private/ (copy + meta rewrite).
 *
 * Non-destructive for sources: originals remain until verify deletes them.
 * Idempotent when already copied/verified and destination still matches.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param array<string,mixed> $args          Optional flags.
 * @return array{ok:bool,status:string,error?:string,skipped?:bool}
 */
function mankai_private_media_relocate_attachment( $attachment_id, $args = array() ) {
	$attachment_id = absint( $attachment_id );
	unset( $args );

	if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'invalid_attachment',
		);
	}
	if ( ! mankai_private_media_is_private( $attachment_id ) ) {
		return array(
			'ok'      => true,
			'status'  => 'skipped_public',
			'skipped' => true,
		);
	}

	$phys   = mankai_private_media_get_phys_meta( $attachment_id );
	$status = sanitize_key( (string) ( $phys['status'] ?? '' ) );

	$current = get_attached_file( $attachment_id );
	$current = $current ? wp_normalize_path( (string) $current ) : '';

	// Main already private: still relocate any public sidecars (esp. original_image leftovers).
	if ( $current && mankai_private_media_path_is_protected( $current ) && file_exists( $current ) ) {
		// During copied-but-not-verified, public sources remain intentionally until verify deletes them.
		if ( 'copied' === $status && empty( $phys['source_removed'] ) ) {
			return array(
				'ok'      => true,
				'status'  => 'copied',
				'skipped' => true,
			);
		}

		$sidecar = mankai_private_media_relocate_public_leftovers( $attachment_id );
		if ( empty( $sidecar['ok'] ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => (string) ( $sidecar['error'] ?? 'sidecar_relocate_failed' ),
			);
		}
		if ( in_array( $status, array( 'copied', 'verified' ), true ) && empty( $sidecar['moved'] ) ) {
			return array(
				'ok'      => true,
				'status'  => $status,
				'skipped' => true,
			);
		}
		if ( empty( $phys['dest_file'] ) ) {
			$fp       = mankai_private_media_file_fingerprint( $current );
			$rel_dest = (string) ( $phys['dest_file'] ?? '' );
			if ( '' === $rel_dest ) {
				$root     = mankai_private_media_storage_root();
				$norm     = wp_normalize_path( $current );
				$base     = $root ? trailingslashit( wp_normalize_path( $root ) ) : '';
				$rel_dest = ( $base && 0 === strpos( $norm, $base ) ) ? ltrim( substr( $norm, strlen( $base ) ), '/' ) : wp_basename( $current );
			}
			mankai_private_media_update_phys_meta(
				$attachment_id,
				array_merge(
					$phys,
					array(
						'status'       => 'copied',
						'dest_file'    => $rel_dest,
						'dest_size'    => (int) ( $fp['size'] ?? 0 ),
						'checksum'     => (string) ( $fp['sha256'] ?? '' ),
						'relocated_at' => time(),
					)
				)
			);
		}
		return array(
			'ok'     => true,
			'status' => 'copied',
		);
	}

	if ( '' === $current || ! file_exists( $current ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'source_missing',
		);
	}
	if ( ! function_exists( 'mankai_private_media_path_is_safe' ) || ! mankai_private_media_path_is_safe( $current ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'source_unsafe',
		);
	}

	mankai_private_media_ensure_protected_dir();
	$storage_root = mankai_private_media_storage_root();
	if ( '' === $storage_root ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'storage_root_missing',
		);
	}

	$prev_rel = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( '' === $prev_rel ) {
		$upload   = wp_upload_dir();
		$base     = trailingslashit( wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) ) );
		$prev_rel = ( $base && 0 === strpos( $current, $base ) )
			? ltrim( substr( $current, strlen( $base ) ), '/' )
			: wp_basename( $current );
	}

	$dest_rel_dir = mankai_private_media_private_relative_dir( $attachment_id );
	$files        = mankai_private_media_list_attachment_disk_files( $attachment_id );
	if ( empty( $files ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'no_files',
		);
	}

	$copied_sizes  = array();
	$main_dest_rel = '';
	$main_dest_abs = '';
	$main_fp       = null;

	foreach ( $files as $file ) {
		$src = (string) ( $file['path'] ?? '' );
		if ( '' === $src || ! file_exists( $src ) ) {
			if ( 'full' === ( $file['role'] ?? '' ) ) {
				return array(
					'ok'     => false,
					'status' => 'error',
					'error'  => 'source_missing',
				);
			}
			continue;
		}
		$basename = wp_basename( (string) ( $file['basename'] ?? $src ) );
		if ( '' === $basename || false !== strpos( $basename, '..' ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => 'bad_basename',
			);
		}
		$dest_rel = $dest_rel_dir . '/' . $basename;
		$dest_abs = mankai_private_media_resolve_protected_path( $dest_rel );
		if ( '' === $dest_abs || ! mankai_private_media_path_is_protected( $dest_abs ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => 'dest_resolve_failed',
			);
		}

		$result = mankai_private_media_copy_into_protected( $src, $dest_abs );
		if ( is_wp_error( $result ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => $result->get_error_code(),
			);
		}

		$fp = mankai_private_media_file_fingerprint( $dest_abs );
		if ( 'full' === ( $file['role'] ?? '' ) ) {
			$main_dest_rel = $dest_rel;
			$main_dest_abs = $dest_abs;
			$main_fp       = $fp;
		} else {
			$copied_sizes[] = array(
				'role'      => (string) ( $file['role'] ?? '' ),
				'prev_path' => $src,
				'dest_rel'  => $dest_rel,
				'size'      => (int) ( $fp['size'] ?? 0 ),
				'sha256'    => (string) ( $fp['sha256'] ?? '' ),
			);
		}
	}

	if ( '' === $main_dest_rel || '' === $main_dest_abs ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'main_copy_missing',
		);
	}

	// Store absolute path outside uploads (Windows-safe; see mankai_private_media_set_attached_file).
	mankai_private_media_set_attached_file( $attachment_id, $main_dest_abs );

	// Keep size basenames; file pointer is absolute under private storage.
	$meta = function_exists( 'wp_get_attachment_metadata' )
		? wp_get_attachment_metadata( $attachment_id )
		: get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
	if ( is_array( $meta ) ) {
		$meta['file'] = $main_dest_abs;
		update_post_meta( $attachment_id, '_wp_attachment_metadata', function_exists( 'wp_slash' ) ? wp_slash( $meta ) : $meta );
	}

	mankai_private_media_update_phys_meta(
		$attachment_id,
		array(
			'status'         => 'copied',
			'prev_file'      => $prev_rel,
			'dest_file'      => $main_dest_rel,
			'prev_size'      => (int) ( $main_fp['size'] ?? 0 ),
			'dest_size'      => (int) ( $main_fp['size'] ?? 0 ),
			'checksum'       => (string) ( $main_fp['sha256'] ?? '' ),
			'sizes'          => $copied_sizes,
			'source_removed' => false,
			'relocated_at'   => time(),
			'verified_at'    => 0,
		)
	);

	return array(
		'ok'     => true,
		'status' => 'copied',
	);
}

/**
 * Verify relocated bytes; optionally remove public originals after success.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param array<string,mixed> $args          { delete_source?: bool }.
 * @return array{ok:bool,status:string,error?:string,skipped?:bool}
 */
function mankai_private_media_verify_attachment( $attachment_id, $args = array() ) {
	$attachment_id = absint( $attachment_id );
	$delete_source = ! array_key_exists( 'delete_source', $args ) || ! empty( $args['delete_source'] );

	if ( ! $attachment_id || ! mankai_private_media_is_private( $attachment_id ) ) {
		return array(
			'ok'      => true,
			'status'  => 'skipped',
			'skipped' => true,
		);
	}

	$phys = mankai_private_media_get_phys_meta( $attachment_id );
	if ( empty( $phys ) || empty( $phys['dest_file'] ) ) {
		// Attempt relocate first (resume after partial pipeline).
		$reloc = mankai_private_media_relocate_attachment( $attachment_id );
		if ( empty( $reloc['ok'] ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => (string) ( $reloc['error'] ?? 'relocate_required' ),
			);
		}
		$phys = mankai_private_media_get_phys_meta( $attachment_id );
	}

	if ( 'verified' === ( $phys['status'] ?? '' ) && ! empty( $phys['source_removed'] ) ) {
		$dest        = mankai_private_media_resolve_protected_path( (string) $phys['dest_file'] );
		$public_left = mankai_private_media_list_public_leftover_files( $attachment_id );
		if ( $dest && file_exists( $dest ) && empty( $public_left ) ) {
			return array(
				'ok'      => true,
				'status'  => 'verified',
				'skipped' => true,
			);
		}
		if ( ! empty( $public_left ) ) {
			$sidecar = mankai_private_media_relocate_public_leftovers( $attachment_id );
			if ( empty( $sidecar['ok'] ) ) {
				return array(
					'ok'     => false,
					'status' => 'error',
					'error'  => (string) ( $sidecar['error'] ?? 'leftover_relocate_failed' ),
				);
			}
			$phys = mankai_private_media_get_phys_meta( $attachment_id );
		}
	}

	$dest_rel = (string) ( $phys['dest_file'] ?? '' );
	$dest_abs = mankai_private_media_resolve_protected_path( $dest_rel );
	if ( '' === $dest_abs || ! mankai_private_media_path_is_protected( $dest_abs ) || ! file_exists( $dest_abs ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'dest_missing',
		);
	}

	$fp       = mankai_private_media_file_fingerprint( $dest_abs );
	$expected = array(
		'size'   => (int) ( $phys['dest_size'] ?? $phys['prev_size'] ?? 0 ),
		'sha256' => (string) ( $phys['checksum'] ?? '' ),
	);
	if ( $expected['size'] > 0 && ! mankai_private_media_fingerprints_match( $fp, $expected ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'fingerprint_mismatch',
		);
	}

	// Confirm WP path resolution points at the protected file (streamer dual-read).
	$resolved = get_attached_file( $attachment_id );
	$resolved = $resolved ? wp_normalize_path( (string) $resolved ) : '';
	if ( '' === $resolved || ! file_exists( $resolved ) || ! mankai_private_media_path_is_protected( $resolved ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'meta_not_pointing_private',
		);
	}
	if ( function_exists( 'mankai_private_media_path_is_safe' ) && ! mankai_private_media_path_is_safe( $resolved ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'resolved_unsafe',
		);
	}

	// Verify intermediate sizes when recorded.
	if ( ! empty( $phys['sizes'] ) && is_array( $phys['sizes'] ) ) {
		foreach ( $phys['sizes'] as $size_row ) {
			if ( ! is_array( $size_row ) || empty( $size_row['dest_rel'] ) ) {
				continue;
			}
			$size_abs = mankai_private_media_resolve_protected_path( (string) $size_row['dest_rel'] );
			if ( '' === $size_abs || ! file_exists( $size_abs ) ) {
				return array(
					'ok'     => false,
					'status' => 'error',
					'error'  => 'size_missing',
				);
			}
			$size_fp = mankai_private_media_file_fingerprint( $size_abs );
			$want    = array(
				'size'   => (int) ( $size_row['size'] ?? 0 ),
				'sha256' => (string) ( $size_row['sha256'] ?? '' ),
			);
			if ( $want['size'] > 0 && ! mankai_private_media_fingerprints_match( $size_fp, $want ) ) {
				return array(
					'ok'     => false,
					'status' => 'error',
					'error'  => 'size_fingerprint_mismatch',
				);
			}
		}
	}

	$source_removed = ! empty( $phys['source_removed'] );
	if ( $delete_source && ! $source_removed ) {
		$prev_rel = (string) ( $phys['prev_file'] ?? '' );
		$prev_abs = $prev_rel ? mankai_private_media_resolve_under_uploads( $prev_rel ) : '';
		if ( $prev_abs && file_exists( $prev_abs ) && function_exists( 'mankai_private_media_path_is_safe' ) && mankai_private_media_path_is_safe( $prev_abs )
			&& ! mankai_private_media_path_is_protected( $prev_abs ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $prev_abs );
		}
		if ( ! empty( $phys['sizes'] ) && is_array( $phys['sizes'] ) ) {
			foreach ( $phys['sizes'] as $size_row ) {
				if ( ! is_array( $size_row ) || empty( $size_row['prev_path'] ) ) {
					continue;
				}
				$prev_size = wp_normalize_path( (string) $size_row['prev_path'] );
				if ( $prev_size && file_exists( $prev_size ) && function_exists( 'mankai_private_media_path_is_safe' ) && mankai_private_media_path_is_safe( $prev_size )
					&& ! mankai_private_media_path_is_protected( $prev_size ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					@unlink( $prev_size );
				}
			}
		}
		$source_removed = true;
	}

	// Fail closed: no confidential bytes may remain under public uploads after verify.
	$still_public = mankai_private_media_list_public_leftover_files( $attachment_id );
	if ( ! empty( $still_public ) ) {
		$sidecar = mankai_private_media_relocate_public_leftovers( $attachment_id );
		if ( empty( $sidecar['ok'] ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => (string) ( $sidecar['error'] ?? 'public_leftover_remain' ),
			);
		}
		$still_public = mankai_private_media_list_public_leftover_files( $attachment_id );
		if ( ! empty( $still_public ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => 'public_leftover_remain',
			);
		}
		$phys           = mankai_private_media_get_phys_meta( $attachment_id );
		$source_removed = true;
	}

	$phys['status']         = 'verified';
	$phys['source_removed'] = $source_removed;
	$phys['verified_at']    = time();
	$phys['dest_size']      = (int) ( $fp['size'] ?? $phys['dest_size'] ?? 0 );
	if ( ! empty( $fp['sha256'] ) ) {
		$phys['checksum'] = (string) $fp['sha256'];
	}
	mankai_private_media_update_phys_meta( $attachment_id, $phys );

	return array(
		'ok'     => true,
		'status' => 'verified',
	);
}

/**
 * Restore previous public path from protected copy when practical.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{ok:bool,status:string,error?:string,skipped?:bool}
 */
function mankai_private_media_rollback_attachment_physical( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$phys          = mankai_private_media_get_phys_meta( $attachment_id );
	if ( empty( $phys ) || empty( $phys['prev_file'] ) || empty( $phys['dest_file'] ) ) {
		return array(
			'ok'      => true,
			'status'  => 'skipped',
			'skipped' => true,
		);
	}

	$dest_abs = mankai_private_media_resolve_protected_path( (string) $phys['dest_file'] );
	$prev_abs = mankai_private_media_resolve_under_uploads( (string) $phys['prev_file'] );
	if ( '' === $dest_abs || '' === $prev_abs ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'path_resolve_failed',
		);
	}
	if ( ! file_exists( $dest_abs ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'dest_missing_for_rollback',
		);
	}
	if ( ! function_exists( 'mankai_private_media_path_is_safe' ) || ! mankai_private_media_path_is_safe( $prev_abs ) ) {
		// Allow restore target under uploads even if file missing (realpath fails).
		$upload = wp_upload_dir();
		$base   = isset( $upload['basedir'] ) ? wp_normalize_path( (string) $upload['basedir'] ) : '';
		if ( '' === $base || 0 !== strpos( $prev_abs, trailingslashit( $base ) ) ) {
			return array(
				'ok'     => false,
				'status' => 'error',
				'error'  => 'prev_unsafe',
			);
		}
	}

	$prev_dir = dirname( $prev_abs );
	if ( ! is_dir( $prev_dir ) ) {
		mankai_private_media_mkdir( $prev_dir );
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
	if ( ! copy( $dest_abs, $prev_abs ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'rollback_copy_failed',
		);
	}
	if ( ! mankai_private_media_fingerprints_match( mankai_private_media_file_fingerprint( $dest_abs ), mankai_private_media_file_fingerprint( $prev_abs ) ) ) {
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => 'rollback_verify_failed',
		);
	}

	// Restore intermediate sizes when we still have dest copies.
	if ( ! empty( $phys['sizes'] ) && is_array( $phys['sizes'] ) ) {
		foreach ( $phys['sizes'] as $size_row ) {
			if ( ! is_array( $size_row ) ) {
				continue;
			}
			$size_dest = ! empty( $size_row['dest_rel'] ) ? mankai_private_media_resolve_protected_path( (string) $size_row['dest_rel'] ) : '';
			$size_prev = ! empty( $size_row['prev_path'] ) ? wp_normalize_path( (string) $size_row['prev_path'] ) : '';
			if ( ! $size_dest || ! $size_prev || ! file_exists( $size_dest ) ) {
				continue;
			}
			$size_dir = dirname( $size_prev );
			if ( ! is_dir( $size_dir ) ) {
				mankai_private_media_mkdir( $size_dir );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
			@copy( $size_dest, $size_prev );
		}
	}

	// Restore previous public relative path via core helper (under uploads).
	if ( function_exists( 'update_attached_file' ) ) {
		update_attached_file( $attachment_id, $prev_abs );
	} else {
		update_post_meta( $attachment_id, '_wp_attached_file', (string) $phys['prev_file'] );
	}

	$meta = function_exists( 'wp_get_attachment_metadata' )
		? wp_get_attachment_metadata( $attachment_id )
		: get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
	if ( is_array( $meta ) ) {
		$meta['file'] = (string) $phys['prev_file'];
		update_post_meta( $attachment_id, '_wp_attachment_metadata', $meta );
	}

	// Remove protected copies after successful restore (optional cleanup).
	// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	@unlink( $dest_abs );
	if ( ! empty( $phys['sizes'] ) && is_array( $phys['sizes'] ) ) {
		foreach ( $phys['sizes'] as $size_row ) {
			if ( ! is_array( $size_row ) || empty( $size_row['dest_rel'] ) ) {
				continue;
			}
			$sd = mankai_private_media_resolve_protected_path( (string) $size_row['dest_rel'] );
			if ( $sd && file_exists( $sd ) && mankai_private_media_path_is_protected( $sd ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink( $sd );
			}
		}
	}

	$phys['status']         = 'rolled_back';
	$phys['source_removed'] = false;
	$phys['rolled_back_at'] = time();
	mankai_private_media_update_phys_meta( $attachment_id, $phys );

	return array(
		'ok'     => true,
		'status' => 'rolled_back',
	);
}

/**
 * Fail-closed cleanup: remove public originals and partial protected copies.
 *
 * Keeps the confidential flag so URL filters continue to suppress public URLs.
 *
 * @param int $attachment_id Attachment ID.
 * @return void
 */
function mankai_private_media_fail_closed_cleanup( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return;
	}

	$files = mankai_private_media_list_attachment_disk_files( $attachment_id );
	foreach ( $files as $file ) {
		$path = isset( $file['path'] ) ? wp_normalize_path( (string) $file['path'] ) : '';
		if ( '' === $path || ! file_exists( $path ) ) {
			continue;
		}
		// Remove public uploads copies; also discard partial protected copies on failure.
		if ( function_exists( 'mankai_private_media_path_is_safe' ) && mankai_private_media_path_is_safe( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $path );
			continue;
		}
		if ( mankai_private_media_path_is_protected( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $path );
		}
	}

	$phys = mankai_private_media_get_phys_meta( $attachment_id );
	if ( ! empty( $phys['dest_file'] ) ) {
		$dest = mankai_private_media_resolve_protected_path( (string) $phys['dest_file'] );
		if ( $dest && file_exists( $dest ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $dest );
		}
	}
	if ( ! empty( $phys['sizes'] ) && is_array( $phys['sizes'] ) ) {
		foreach ( $phys['sizes'] as $size_row ) {
			if ( ! is_array( $size_row ) || empty( $size_row['dest_rel'] ) ) {
				continue;
			}
			$sd = mankai_private_media_resolve_protected_path( (string) $size_row['dest_rel'] );
			if ( $sd && file_exists( $sd ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink( $sd );
			}
		}
	}

	$phys['status']         = 'failed_closed';
	$phys['failed_at']      = time();
	$phys['source_removed'] = true;
	mankai_private_media_update_phys_meta( $attachment_id, $phys );

	// Clear public path pointer so WP cannot reconstruct a uploads URL.
	update_post_meta( $attachment_id, '_wp_attached_file', '' );
}

/**
 * Synchronously relocate + verify (delete public source) for a confidential attachment.
 *
 * Used at mark time so new confidential uploads never remain anonymously fetchable.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{ok:bool,status:string,error?:string,skipped?:bool}
 */
function mankai_private_media_protect_attachment_now( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! mankai_private_media_is_private( $attachment_id ) ) {
		return array(
			'ok'      => true,
			'status'  => 'skipped',
			'skipped' => true,
		);
	}

	$reloc = mankai_private_media_relocate_attachment( $attachment_id );
	if ( empty( $reloc['ok'] ) ) {
		mankai_private_media_fail_closed_cleanup( $attachment_id );
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => (string) ( $reloc['error'] ?? 'relocate_failed' ),
		);
	}

	$verify = mankai_private_media_verify_attachment( $attachment_id, array( 'delete_source' => true ) );
	if ( empty( $verify['ok'] ) ) {
		mankai_private_media_fail_closed_cleanup( $attachment_id );
		return array(
			'ok'     => false,
			'status' => 'error',
			'error'  => (string) ( $verify['error'] ?? 'verify_failed' ),
		);
	}

	return $verify;
}
