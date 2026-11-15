<?php
/**
 * Where private media lives on this host: one folder under uploads, chosen once and then kept.
 *
 * New sites get <uploads>/mankai-crm/mankai-vault-<24 hex>/mankai-private (storage-guards.php puts
 * the deny files around it). The choice is saved twice: relative to the uploads folder, so a site
 * moved to another server still finds its files, and as an absolute path, which is also what older
 * versions saved. Sites from before 2026-11 keep the folder they saved (beside WordPress, or in
 * wp-content) until the studio moves it from System Health (storage-move.php); stored files point
 * into that folder, so a folder that holds files is never swapped for another here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_ROOT_OPTION     = 'mankai_private_media_root';
const MANKAI_PRIVATE_MEDIA_ROOT_REL_OPTION = 'mankai_private_media_root_rel';
const MANKAI_PRIVATE_MEDIA_PREVIOUS_OPTION = 'mankai_private_media_previous_root';
const MANKAI_PRIVATE_MEDIA_VAULT_PREFIX    = 'mankai-vault-';

require_once __DIR__ . '/storage-guards.php';
require_once __DIR__ . '/storage-guard-levels.php';
require_once __DIR__ . '/access-check.php';

/**
 * The private media folder for this site: the saved choice, else a new folder under uploads.
 *
 * Only reads the disk; the folder itself is made by mankai_private_media_ensure_protected_dir().
 *
 * @return string Normalized absolute path, or '' when the uploads folder can't hold private files.
 */
function mankai_private_media_auto_storage_root() {
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return '';
	}
	$saved = (string) get_option( MANKAI_PRIVATE_MEDIA_ROOT_OPTION, '' );
	$saved = '' !== $saved ? rtrim( wp_normalize_path( $saved ), '/' ) : '';
	$rel   = (string) get_option( MANKAI_PRIVATE_MEDIA_ROOT_REL_OPTION, '' );
	$base  = mankai_private_media_uploads_base();

	if ( '' !== $rel && '' !== $base && ! mankai_private_media_path_contains_dotdot( $rel ) ) {
		$here = $base . '/' . trim( wp_normalize_path( $rel ), '/' );
		// Another plugin can filter upload_dir: then the folder is still where it was saved.
		if ( ! is_dir( $here ) && '' !== $saved && $saved !== $here && is_dir( $saved ) ) {
			return $saved;
		}
		if ( $here !== $saved ) {
			update_option( MANKAI_PRIVATE_MEDIA_ROOT_OPTION, $here, true ); // The site moved: keep the absolute copy current.
		}
		return $here;
	}

	// A folder saved by an earlier version (outside uploads), kept until the studio moves it.
	if ( '' !== $saved && ( is_dir( $saved ) || mankai_private_media_root_is_usable( $saved ) ) ) {
		return $saved;
	}

	$legacy = mankai_private_media_unsaved_legacy_root();
	if ( '' !== $legacy ) {
		update_option( MANKAI_PRIVATE_MEDIA_ROOT_OPTION, $legacy, true );
		return $legacy;
	}

	$root = mankai_private_media_pick_storage_root( array( mankai_private_media_new_uploads_root() ), 'mankai_private_media_root_is_usable' );
	if ( '' === $root ) {
		return $saved; // Uploads can't be written: the upload error names the problem, nothing is saved.
	}
	update_option( MANKAI_PRIVATE_MEDIA_ROOT_OPTION, $root, true );
	update_option( MANKAI_PRIVATE_MEDIA_ROOT_REL_OPTION, mankai_private_media_uploads_relative( $root ), true );
	return $root;
}

/**
 * Files an older version kept beside the WordPress folder before it saved its choice (versions
 * before 2026-10-07 used that folder without saving it). Read only: when the folder holds files its
 * path is adopted, so they stay visible until the studio moves them; this code never picks the
 * folder for a site that has nothing there. Remove once no site from that time is left.
 *
 * @return string The folder when it holds files, else ''.
 */
function mankai_private_media_unsaved_legacy_root() {
	if ( ! defined( 'ABSPATH' ) || ! ABSPATH ) {
		return '';
	}
	$dir = wp_normalize_path( dirname( rtrim( (string) ABSPATH, '/\\' ) ) . '/' . MANKAI_PRIVATE_MEDIA_STORAGE_SLUG );
	if ( ! mankai_private_media_open_basedir_allows( $dir, (string) ini_get( 'open_basedir' ) ) || ! is_dir( $dir ) ) {
		return '';
	}
	return mankai_private_media_dir_has_files( $dir ) ? $dir : '';
}

/**
 * Maps a stored absolute path from the folder the site moved away from to the same place in the
 * folder in use, so a database row the move hasn't rewritten yet still finds its file.
 *
 * @param string $path Normalized absolute path.
 * @return string The path in the current folder, or $path unchanged.
 */
function mankai_private_media_translate_moved_path( $path ) {
	$path     = wp_normalize_path( (string) $path );
	$previous = function_exists( 'get_option' ) ? (string) get_option( MANKAI_PRIVATE_MEDIA_PREVIOUS_OPTION, '' ) : '';
	if ( '' === $previous || '' === $path ) {
		return $path;
	}
	$previous = rtrim( wp_normalize_path( $previous ), '/' ) . '/';
	$current  = function_exists( 'mankai_private_media_storage_root' ) ? (string) mankai_private_media_storage_root() : '';
	if ( '' === $current || rtrim( $previous, '/' ) === $current || 0 !== strpos( $path, $previous ) ) {
		return $path;
	}
	$rest = substr( $path, strlen( $previous ) );
	return mankai_private_media_path_contains_dotdot( $rest ) ? $path : $current . '/' . $rest;
}

/**
 * The first usable folder in order. A folder that already holds files wins even when it
 * can't be written now: moving on would strand those files.
 *
 * @param string[] $picks     Candidate folders, best first.
 * @param callable $is_usable Whether a folder exists writable or can be made.
 * @return string Chosen folder, or '' when none works.
 */
function mankai_private_media_pick_storage_root( array $picks, $is_usable ) {
	foreach ( $picks as $dir ) {
		$dir = (string) $dir;
		if ( '' === $dir ) {
			continue;
		}
		if ( call_user_func( $is_usable, $dir ) ) {
			return $dir;
		}
		if ( mankai_private_media_open_basedir_allows( $dir, (string) ini_get( 'open_basedir' ) ) && is_dir( $dir ) && mankai_private_media_dir_has_files( $dir ) ) {
			return $dir;
		}
	}
	return '';
}

/**
 * Whether PHP can write the folder, or make it in a parent it can write.
 *
 * @param string $dir Absolute folder path.
 * @return bool
 */
function mankai_private_media_root_is_usable( $dir ) {
	$dir = rtrim( wp_normalize_path( (string) $dir ), '/' );
	if ( '' === $dir || ! mankai_private_media_open_basedir_allows( $dir, (string) ini_get( 'open_basedir' ) ) ) {
		return false;
	}
	if ( is_dir( $dir ) ) {
		return mankai_private_media_is_writable( $dir );
	}
	if ( file_exists( $dir ) ) {
		return false; // A file is in the way.
	}
	// Walk up to the nearest folder that exists; wp_mkdir_p() makes the rest.
	$parent = dirname( $dir );
	while ( '' !== $parent && ! is_dir( $parent ) && dirname( $parent ) !== $parent ) {
		if ( ! mankai_private_media_open_basedir_allows( $parent, (string) ini_get( 'open_basedir' ) ) || file_exists( $parent ) ) {
			return false;
		}
		$parent = dirname( $parent );
	}
	return is_dir( $parent ) && mankai_private_media_is_writable( $parent );
}

/**
 * Whether an open_basedir list lets PHP touch a path (checked first, so a blocked path
 * never reaches is_dir() and its warning).
 *
 * @param string $path  Absolute path.
 * @param string $rules The open_basedir value ('' = no limit).
 * @return bool
 */
function mankai_private_media_open_basedir_allows( $path, $rules ) {
	if ( '' === trim( $rules ) ) {
		return true;
	}
	$nocase = '\\' === DIRECTORY_SEPARATOR;
	$path   = rtrim( wp_normalize_path( (string) $path ), '/' ) . '/';
	foreach ( explode( PATH_SEPARATOR, $rules ) as $allowed ) {
		$allowed = trim( $allowed );
		if ( '' === $allowed || '.' === $allowed ) {
			continue;
		}
		// PHP treats each entry as a plain prefix ("/home/a" also allows "/home/ab").
		$allowed = wp_normalize_path( $allowed );
		if ( 0 === ( $nocase ? stripos( $path, $allowed ) : strpos( $path, $allowed ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a folder holds any file besides the guard files this plugin writes.
 *
 * @param string $dir Absolute folder path.
 * @return bool True when it does, or when it can't be read (assume it does).
 */
function mankai_private_media_dir_has_files( $dir ) {
	$guards = array( 'index.php', '.htaccess', 'README.txt' );
	try {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( $file->isFile() && ! in_array( $file->getFilename(), $guards, true ) ) {
				return true;
			}
		}
	} catch ( Exception $e ) {
		return true;
	}
	return false;
}

/**
 * Whether a folder sits in a random-named vault folder (uploads/mankai-crm/mankai-vault-…, or the
 * wp-content one older versions made), for System Health.
 *
 * @param string $root Absolute folder path.
 * @return bool
 */
function mankai_private_media_root_is_fallback( $root ) {
	return 0 === strpos( basename( dirname( wp_normalize_path( (string) $root ) ) ), MANKAI_PRIVATE_MEDIA_VAULT_PREFIX );
}

/**
 * Whether PHP can write a folder (WordPress's check when loaded; it handles Windows ACLs).
 *
 * @param string $dir Absolute folder path.
 * @return bool
 */
function mankai_private_media_is_writable( $dir ) {
	if ( function_exists( 'wp_is_writable' ) ) {
		return wp_is_writable( $dir );
	}
	return is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- only before WordPress loads (tests).
}

/**
 * Whether a path has a `..` segment (either slash style). Stored paths are checked by string
 * prefix where realpath() can fail (a file not written yet), and `/root/../elsewhere` passes a
 * prefix check while pointing outside the root, so a stored path with `..` is refused.
 *
 * @param string $path Any path.
 * @return bool
 */
function mankai_private_media_path_contains_dotdot( $path ) {
	return in_array( '..', preg_split( '#[\\\\/]+#', (string) $path ), true );
}
