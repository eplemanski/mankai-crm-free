<?php
/**
 * Makes the static mirror's copies of a new plugin version in the background (src/core/static-mirror.php).
 *
 * After an update or an activation the copies used to be made by the first page views: until the mirror's check
 * passed, pages loaded every file from its original address (a host cache that ignores `?ver=` then served old files
 * for a few minutes), and each page view made the copies it printed. Now:
 *
 * - The first request of a new version queues one WP-Cron event and starts WP-Cron without waiting for it. The event
 *   copies every CSS and JS file the plugin and the Mankai theme serve, and builds every route's staff CSS bundles, in
 *   batches that stop at a time limit and carry on from where they were (a second batch skips what exists).
 * - Only when the whole set is in place, and a request to a copy has come back as written (the check), is the set
 *   recorded as complete. A page view never builds a route's runtime bundle in the meantime.
 * - Until then a page uses this version's copy of every script and stylesheet it prints, made when the page asks (a
 *   plain copy of one file, cheap, and the previous set having passed its check shows the folder is served), so a page
 *   never runs or styles itself with the previous release's files against this release's server code (the update
 *   check, tools/update-check, found the previous release's stylesheets served in this window). Only a file whose copy
 *   cannot be made keeps the previous version's copy (a manifest, manifest.json in the version's folder, found by a
 *   scan the first time when the version's own build never wrote one, maps each file to its copy), and with none its
 *   original address. If the new set is not finished two hours after the version was first seen, the previous copies
 *   are dropped too and the original addresses are used, as before, so a site where WP-Cron never runs does not keep
 *   serving an old release.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The folder name of an older version's complete set to serve now, or '' when there is none to serve: the mirror is
 * off, no older set passed its check, the current version's set is already in use, or the new set has been missing
 * for more than two hours (WP-Cron is not running).
 *
 * @param bool $again Read the state again.
 * @return string
 */
function mankai_static_mirror_previous_key( $again = false ) {
	static $previous = null;
	if ( null !== $previous && ! $again ) {
		return $previous;
	}
	$previous = '';
	$state    = get_option( 'mankai_static_mirror', array() );
	if ( ! mankai_static_mirror_enabled() || ! is_array( $state ) || empty( $state['ok'] ) || ! isset( $state['key'] ) ) {
		return $previous;
	}
	$key     = (string) $state['key'];
	$current = mankai_static_mirror_key();
	$since   = time();
	if ( isset( $state['build']['since'] ) && ( $state['build']['key'] ?? '' ) === $current ) {
		$since = (int) $state['build']['since'];
	}
	if ( $key !== $current && 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $key ) && time() - $since <= 2 * HOUR_IN_SECONDS ) {
		$previous = $key;
	}
	return $previous;
}

/**
 * The previous version's copy of a file.
 *
 * @param string $rel A copy's path (mankai_static_mirror_rel()).
 * @return string The copy's address (no query), or '' when the previous version had none.
 */
function mankai_static_mirror_previous_url( $rel ) {
	$key  = mankai_static_mirror_previous_key();
	$base = mankai_static_mirror_base();
	$map  = '' !== $key && ! empty( $base['url'] ) ? mankai_static_mirror_set_map( $key ) : array();
	if ( ! isset( $map[ $rel ] ) || ! is_file( $base['dir'] . '/' . $key . '/' . $map[ $rel ] ) ) {
		return '';
	}
	return $base['url'] . '/' . $key . '/' . $map[ $rel ];
}

/**
 * A file's address while the new version's set is being made: this version's copy, made now, so the page runs and is
 * styled by this release's files; the previous version's copy only when this one cannot be made.
 *
 * @param string $rel A copy's path (mankai_static_mirror_rel()).
 * @return string The copy's address (no query), or '' for the original address.
 */
function mankai_static_mirror_waiting_url( $rel ) {
	$url = mankai_static_mirror_file_url( $rel );
	return '' !== $url ? $url : mankai_static_mirror_previous_url( $rel );
}

/**
 * Every copy in one version's folder: the file's path without its hash => the copy's path in the folder.
 *
 * @param string $dir The version's folder.
 * @return array<string,string>
 */
function mankai_static_mirror_scan( $dir ) {
	$map   = array();
	$times = array();
	if ( ! is_dir( $dir ) ) {
		return $map;
	}
	$dir = untrailingslashit( wp_normalize_path( $dir ) );
	$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = ltrim( substr( wp_normalize_path( $file->getPathname() ), strlen( $dir ) ), '/' );
		if ( 1 === preg_match( '/^(.+)\.[0-9a-f]{10}\.(css|js)$/', $path, $m ) ) {
			$rel = $m[1] . '.' . $m[2];
			if ( ! isset( $times[ $rel ] ) || $file->getMTime() >= $times[ $rel ] ) {
				$map[ $rel ]   = $path;
				$times[ $rel ] = $file->getMTime();
			}
		}
	}
	return $map;
}

/**
 * Writes a version's manifest from what is in its folder.
 *
 * @param string $dir The version's folder.
 * @return array<string,string> What was written (see mankai_static_mirror_scan()).
 */
function mankai_static_mirror_manifest_write( $dir ) {
	$files = mankai_static_mirror_scan( $dir );
	if ( array() !== $files ) {
		mankai_static_mirror_put( untrailingslashit( $dir ) . '/manifest.json', (string) wp_json_encode( array( 'files' => $files ) ) );
	}
	return $files;
}

/**
 * One version's copies by file, from its manifest (made by a scan, once, when it has none).
 *
 * @param string $key The version's folder name.
 * @return array<string,string> See mankai_static_mirror_scan().
 */
function mankai_static_mirror_set_map( $key ) {
	static $maps = array();
	if ( isset( $maps[ $key ] ) ) {
		return $maps[ $key ];
	}
	$maps[ $key ] = array();
	$base         = mankai_static_mirror_base();
	if ( empty( $base['dir'] ) ) {
		return $maps[ $key ];
	}
	$dir      = $base['dir'] . '/' . $key;
	$raw      = is_file( $dir . '/manifest.json' ) ? file_get_contents( $dir . '/manifest.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file this plugin wrote in uploads.
	$manifest = '' !== (string) $raw ? json_decode( (string) $raw, true ) : null;
	$files    = is_array( $manifest ) && isset( $manifest['files'] ) && is_array( $manifest['files'] ) ? $manifest['files'] : mankai_static_mirror_manifest_write( $dir );
	foreach ( $files as $rel => $path ) {
		if ( is_string( $path ) && 1 === preg_match( '#^(?!/)[A-Za-z0-9_./-]+$#', $path ) && false === strpos( $path, '..' ) ) {
			$maps[ $key ][ (string) $rel ] = $path;
		}
	}
	return $maps[ $key ];
}

/**
 * The paths (as mankai_static_mirror_rel() gives them) of every CSS and JS file the plugin and the Mankai theme can
 * serve: the plugin's assets/, src/ and includes/ and the theme's folder, without build sources, libraries and tests.
 *
 * @return string[]
 */
function mankai_static_mirror_build_files() {
	$files = array();
	foreach ( mankai_static_mirror_roots() as $prefix => $root ) {
		$dir  = wp_normalize_path( $root['dir'] );
		$tops = '' === $prefix ? array( 'assets', 'src', 'includes' ) : array( '' );
		foreach ( $tops as $top ) {
			$start = rtrim( $dir . $top, '/' );
			if ( ! is_dir( $start ) ) {
				continue;
			}
			$tree = new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $start, FilesystemIterator::SKIP_DOTS ),
				static function ( $current ) use ( $dir ) {
					$rel = ltrim( substr( wp_normalize_path( $current->getPathname() ), strlen( $dir ) ), '/' );
					return ! $current->isDir() || ( 1 !== preg_match( '#(?:^|/)(?:node_modules|vendor|js-src|tests?|\.[^/]*)$#', $rel ) && ! in_array( $rel, array( 'assets/js/src', 'assets/build' ), true ) );
				}
			);
			foreach ( new RecursiveIteratorIterator( $tree ) as $file ) {
				$rel = ltrim( substr( wp_normalize_path( $file->getPathname() ), strlen( $dir ) ), '/' );
				if ( mankai_static_mirror_safe_rel( $rel ) ) {
					$files[] = $prefix . $rel;
				}
			}
		}
	}
	sort( $files );
	return array_values( array_unique( $files ) );
}

/**
 * Builds every route's staff CSS bundles (src/shell/staff-css-runtime-bundles.php) when the release ships none.
 *
 * @param float $deadline The time (microtime) to stop at.
 * @return bool False when it stopped at the deadline with bundles left.
 */
function mankai_static_mirror_build_bundles( $deadline ) {
	$ready  = function_exists( 'mankai_portal_get_staff_css_bundle_config' ) && function_exists( 'mankai_portal_staff_css_runtime_groups' )
		&& function_exists( 'mankai_portal_get_staff_css_dist_manifest' ) && ! mankai_portal_get_staff_css_dist_manifest();
	$config = $ready ? mankai_portal_get_staff_css_bundle_config() : null;
	foreach ( is_array( $config ) ? array_keys( (array) ( $config['routes'] ?? array() ) ) : array() as $route ) {
		if ( microtime( true ) > $deadline ) {
			return false;
		}
		foreach ( (array) mankai_portal_staff_css_runtime_groups( $config, (string) $route ) as $name => $handles ) {
			mankai_portal_staff_css_runtime_bundle( $config, (string) $name, $handles );
		}
	}
	return true;
}

/**
 * One batch of the build: copies what is still missing until the time is up; when nothing is left, writes the manifest
 * and runs the check, which switches pages to this version's copies.
 *
 * @param int $seconds Time the batch may take before it stops.
 * @return bool True when files are left for another batch.
 */
function mankai_static_mirror_build_run( $seconds ) {
	$deadline = microtime( true ) + $seconds;
	$base     = mankai_static_mirror_base();
	$made     = 0;
	$failed   = 0;
	foreach ( empty( $base['dir'] ) ? array() : mankai_static_mirror_build_files() as $rel ) {
		if ( microtime( true ) > $deadline ) {
			return true;
		}
		'' !== mankai_static_mirror_file_url( $rel ) ? ++$made : ++$failed;
		if ( $failed >= 20 && 0 === $made ) {
			break; // Nothing can be written here.
		}
	}
	// With nothing written the check below records the failure, and the original addresses stay.
	if ( $made > 0 ) {
		if ( ! mankai_static_mirror_build_bundles( $deadline ) ) {
			return true;
		}
		mankai_static_mirror_manifest_write( $base['dir'] . '/' . mankai_static_mirror_key() );
	}
	mankai_static_mirror_check( 5 );
	return false;
}

/**
 * The WP-Cron event (mankai_static_mirror_check): one batch of the build, one at a time, and the next batch queued
 * when files are left.
 *
 * @return void
 */
function mankai_static_mirror_build_step() {
	$state = get_option( 'mankai_static_mirror', array() );
	$state = is_array( $state ) ? $state : array();
	if ( ! mankai_static_mirror_enabled() || ( ( $state['key'] ?? '' ) === mankai_static_mirror_key() && ( ! empty( $state['ok'] ) || time() - (int) ( $state['at'] ?? 0 ) <= DAY_IN_SECONDS ) ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_portal_lock_acquire' ) || ! mankai_portal_lock_acquire( 'mankai_static_mirror_build', 120 ) ) {
		return;
	}
	ignore_user_abort( true );
	$limit = (int) ini_get( 'max_execution_time' );
	$more  = mankai_static_mirror_build_run( $limit > 0 ? max( 3, min( 20, (int) floor( $limit / 2 ) ) ) : 20 );
	mankai_portal_lock_release( 'mankai_static_mirror_build' );
	if ( $more && ! wp_next_scheduled( 'mankai_static_mirror_check' ) ) {
		wp_schedule_single_event( time() + 5, 'mankai_static_mirror_check' );
	}
}
