<?php
/**
 * The private folder an older version used outside uploads (beside WordPress, or in wp-content), read only.
 *
 * Every write goes to the folder in uploads (storage-root.php). Sites from before 2026-11 may still have client files
 * in the folder they saved then; that folder is remembered here and never written to. When code asks for a file or a
 * folder in the folder in use that is only in the old one, it is copied across first (the old copy stays as it is),
 * so whatever reads it, and anything it then writes beside it (a preview, a stamped copy), works inside uploads. The
 * studio moves the rest from System Health (storage-move.php); the switch at the end forgets the old folder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_LEGACY_OPTION = 'mankai_private_media_legacy_root';
const MANKAI_PRIVATE_MEDIA_PULL_MAX      = 2000;

/**
 * The old folder outside uploads that still holds client files, or ''.
 *
 * @return string Normalized absolute path without a trailing slash.
 */
function mankai_private_media_legacy_root() {
	if ( ! function_exists( 'get_option' ) || ( function_exists( 'has_filter' ) && has_filter( 'mankai_private_media_storage_root' ) ) ) {
		return ''; // A site whose code sets the folder never had it chosen by the plugin.
	}
	mankai_private_media_auto_storage_root(); // A folder saved outside uploads becomes the old folder here, once.
	$dir = rtrim( wp_normalize_path( (string) get_option( MANKAI_PRIVATE_MEDIA_LEGACY_OPTION, '' ) ), '/' );
	if ( '' === $dir || ! mankai_private_media_open_basedir_allows( $dir, (string) ini_get( 'open_basedir' ) ) ) {
		return '';
	}
	return is_dir( $dir ) ? $dir : '';
}

/**
 * Remembers a folder an earlier version saved outside uploads, when it is still there (read only from now on).
 *
 * @param string $dir Absolute folder.
 * @return void
 */
function mankai_private_media_keep_legacy_root( $dir ) {
	$dir = rtrim( wp_normalize_path( (string) $dir ), '/' );
	if ( '' === $dir || '' !== (string) get_option( MANKAI_PRIVATE_MEDIA_LEGACY_OPTION, '' ) ) {
		return;
	}
	if ( mankai_private_media_open_basedir_allows( $dir, (string) ini_get( 'open_basedir' ) ) && is_dir( $dir ) && mankai_private_media_dir_has_files( $dir ) ) {
		update_option( MANKAI_PRIVATE_MEDIA_LEGACY_OPTION, $dir, true );
	}
}

/**
 * The same place in the old folder as a path in the folder in use.
 *
 * @param string $path Absolute path inside the folder in use.
 * @return string '' when there is no old folder or the path is not inside the folder in use.
 */
function mankai_private_media_legacy_twin( $path ) {
	$old = mankai_private_media_legacy_root();
	if ( '' === $old ) {
		return '';
	}
	$root = (string) mankai_private_media_storage_root();
	$path = rtrim( wp_normalize_path( (string) $path ), '/' );
	if ( '' === $root || '' === $path || 0 !== strpos( $path . '/', $root . '/' ) ) {
		return '';
	}
	$rest = substr( $path, strlen( $root ) );
	return mankai_private_media_path_contains_dotdot( $rest ) ? '' : $old . $rest;
}

/**
 * A path in the old folder as the same place in the folder in use, with its folder copied across when it is not
 * there yet.
 *
 * @param string $path Absolute path inside the old folder.
 * @return string The path in the folder in use, or $path unchanged when it is not inside the old folder.
 */
function mankai_private_media_from_legacy( $path ) {
	$old  = mankai_private_media_legacy_root();
	$path = wp_normalize_path( (string) $path );
	$root = '' !== $old ? (string) mankai_private_media_storage_root() : '';
	if ( '' === $root || false !== strpos( $path, "\0" ) || 0 !== strpos( $path, $old . '/' ) ) {
		return $path;
	}
	$rest = substr( $path, strlen( $old ) );
	if ( mankai_private_media_path_contains_dotdot( $rest ) ) {
		return $path;
	}
	mankai_private_media_pull_legacy( dirname( $root . $rest ) );
	return mankai_private_media_pull_legacy( $root . $rest );
}

/**
 * Copies a file or folder that is only in the old folder to its place in the folder in use. The old folder is read,
 * never changed; anything a web server could run is never copied.
 *
 * @param string $path Absolute file or folder path inside the folder in use.
 * @return string $path, which exists afterwards when the old folder had it and the copy worked.
 */
function mankai_private_media_pull_legacy( $path ) {
	$path = rtrim( wp_normalize_path( (string) $path ), '/' );
	if ( '' === $path || false !== strpos( $path, "\0" ) || file_exists( $path ) ) {
		return $path;
	}
	$twin = mankai_private_media_legacy_twin( $path );
	if ( '' === $twin || is_link( $twin ) || ! mankai_private_media_mkdir( dirname( $path ) ) ) {
		return $path;
	}
	if ( is_file( $twin ) ) {
		mankai_private_media_pull_file( $twin, $path );
	} elseif ( is_dir( $twin ) ) {
		mankai_private_media_pull_folder( $twin, $path );
	}
	clearstatcache();
	return $path;
}

/**
 * Copies one file under a temporary name and renames it into place, so no reader sees half of it.
 *
 * @param string $src  File in the old folder.
 * @param string $dest File in the folder in use (its folder exists).
 * @return bool
 */
function mankai_private_media_pull_file( $src, $dest ) {
	if ( ! mankai_private_media_name_is_copyable( basename( $dest ) ) ) {
		return false;
	}
	$part = $dest . '.' . bin2hex( random_bytes( 4 ) ) . '.mankai-part';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- a whole copy takes its real name; a failure leaves the file missing, as before.
	$ok = @copy( $src, $part ) && @rename( $part, $dest );
	if ( ! $ok && is_file( $part ) ) {
		wp_delete_file( $part );
	}
	return $ok;
}

/**
 * Copies a folder (a photo's, an attachment's) into a temporary folder beside its place, then renames it into place.
 *
 * @param string $src  Folder in the old folder.
 * @param string $dest Folder in the folder in use (its parent exists).
 * @return bool
 */
function mankai_private_media_pull_folder( $src, $dest ) {
	$tmp   = dirname( $dest ) . '/.' . basename( $dest ) . '.mankai-pull-' . bin2hex( random_bytes( 4 ) );
	$ok    = wp_mkdir_p( $tmp );
	$count = 0;
	try {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $ok ? $files : array() as $file ) {
			$rel = substr( wp_normalize_path( $file->getPathname() ), strlen( $src ) + 1 );
			if ( $file->isLink() ) {
				continue;
			}
			if ( mankai_private_media_path_contains_dotdot( $rel ) || ++$count > MANKAI_PRIVATE_MEDIA_PULL_MAX ) {
				$ok = false; // Too big to copy in one request: the move from System Health carries it.
				break;
			}
			if ( $file->isDir() ) {
				$ok = wp_mkdir_p( $tmp . '/' . $rel ) && $ok;
			} elseif ( mankai_private_media_name_is_copyable( $file->getFilename() ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed copy is counted below.
				$ok = @copy( $file->getPathname(), $tmp . '/' . $rel ) && $ok;
			}
		}
	} catch ( Exception $e ) {
		$ok = false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- the whole folder takes its real name at once.
	$ok = $ok && @rename( $tmp, $dest );
	if ( ! $ok ) {
		mankai_private_media_remove_folder( $tmp );
		return false;
	}
	mankai_private_media_guard_levels( $dest );
	return true;
}

/**
 * Removes a temporary folder this file made inside the folder in use.
 *
 * @param string $dir Absolute folder.
 * @return void
 */
function mankai_private_media_remove_folder( $dir ) {
	if ( ! is_dir( $dir ) || false === strpos( basename( $dir ), '.mankai-pull-' ) ) {
		return;
	}
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $files as $file ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own temporary folder.
		$file->isDir() && ! $file->isLink() ? rmdir( $file->getPathname() ) : wp_delete_file( $file->getPathname() );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own temporary folder.
	rmdir( $dir );
}
