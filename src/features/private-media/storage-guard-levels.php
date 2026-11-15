<?php
/**
 * An index.php in every folder of the private store, not only the top ones.
 *
 * A folder the plugin makes under the store gets its guard when it is made (mankai_private_media_mkdir()). System
 * Health's check writes back any that went missing, a bounded few hundred folders per run with a saved place to
 * resume from, so a store of tens of thousands of folders is never walked on one page load
 * (mankai_private_media_guard_sweep()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_SWEEP_OPTION  = 'mankai_private_media_guard_sweep';
const MANKAI_PRIVATE_MEDIA_SWEEP_FOLDERS = 400;
const MANKAI_PRIVATE_MEDIA_SWEEP_SECONDS = 0.25;

/**
 * Makes a folder in the private store (like wp_mkdir_p()) and puts an index.php in it and in every level above it
 * that is inside the store.
 *
 * @param string $dir Absolute folder.
 * @return bool Whether the folder exists afterwards.
 */
function mankai_private_media_mkdir( $dir ) {
	$dir = rtrim( wp_normalize_path( (string) $dir ), '/' );
	if ( '' === $dir || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
		return false;
	}
	mankai_private_media_guard_levels( $dir );
	return is_dir( $dir );
}

/**
 * Writes an index.php into a folder and each folder above it, up to (not including) the store's root.
 *
 * @param string $dir Absolute folder inside the store.
 * @return void
 */
function mankai_private_media_guard_levels( $dir ) {
	$root = rtrim( wp_normalize_path( (string) mankai_private_media_storage_root() ), '/' );
	$dir  = rtrim( wp_normalize_path( (string) $dir ), '/' );
	if ( '' === $root || 0 !== strpos( $dir . '/', $root . '/' ) ) {
		// Not in the folder in use: a move's new folder is still a vault, found by its name.
		$root = mankai_private_media_vault_root_of( $dir );
	}
	if ( '' === $root ) {
		return;
	}
	for ( $depth = 0; $depth < 12 && 0 === strpos( $dir, $root . '/' ); $depth++ ) {
		mankai_private_media_write_index_guard( $dir );
		$dir = dirname( $dir );
	}
}

/**
 * Walks part of the store and writes an index.php into every folder that lacks one, resuming where the last run
 * stopped. One pass over the whole store is repeated at most once a day. A run looks at no more than
 * MANKAI_PRIVATE_MEDIA_SWEEP_FOLDERS folders and stops after MANKAI_PRIVATE_MEDIA_SWEEP_SECONDS, whichever comes first.
 *
 * @param string $root Absolute vault folder.
 * @return array{checked:int,finished:bool} Folders looked at in this run, and whether a pass is complete.
 */
function mankai_private_media_guard_sweep( $root ) {
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return array(
			'checked'  => 0,
			'finished' => false,
		);
	}
	$root  = rtrim( wp_normalize_path( (string) $root ), '/' );
	$state = (array) get_option( MANKAI_PRIVATE_MEDIA_SWEEP_OPTION, array() );
	$at    = isset( $state['cursor'] ) ? trim( (string) $state['cursor'], '/' ) : '';
	$done  = isset( $state['done'] ) ? (int) $state['done'] : 0;
	if ( '' === $root || ! is_dir( $root ) || ( '' === $at && $done > time() - DAY_IN_SECONDS ) || mankai_private_media_path_contains_dotdot( $at ) ) {
		return array(
			'checked'  => 0,
			'finished' => '' === $at,
		);
	}
	$run      = array(
		'left'  => MANKAI_PRIVATE_MEDIA_SWEEP_FOLDERS,
		'until' => microtime( true ) + MANKAI_PRIVATE_MEDIA_SWEEP_SECONDS,
		'stop'  => '',
	);
	$finished = mankai_private_media_guard_walk( $root, '' === $at ? array() : explode( '/', $at ), $run, '' );
	update_option(
		MANKAI_PRIVATE_MEDIA_SWEEP_OPTION,
		array(
			'cursor' => $finished ? '' : $run['stop'],
			'done'   => $finished ? time() : $done,
		),
		false
	);
	return array(
		'checked'  => MANKAI_PRIVATE_MEDIA_SWEEP_FOLDERS - $run['left'],
		'finished' => $finished,
	);
}

/**
 * One level of the sweep: the folders in $dir in name order, each guarded and then walked. A cursor (the folder the
 * last run stopped at, as path segments) skips what an earlier run did.
 *
 * @param string              $dir    Absolute folder.
 * @param string[]            $cursor Path segments from this level down to the folder to resume at, or none.
 * @param array<string,mixed> $run    Budget left ('left', 'until') and where it ran out ('stop'); changed in place.
 * @param string              $rel    This folder's path below the root.
 * @return bool False when the budget ran out before every folder below was seen.
 */
function mankai_private_media_guard_walk( $dir, array $cursor, array &$run, $rel ) {
	$names = scandir( $dir );
	if ( ! is_array( $names ) ) {
		return true;
	}
	$first = array_shift( $cursor );
	foreach ( $names as $name ) {
		if ( '.' === $name || '..' === $name || ( null !== $first && strcmp( $name, $first ) < 0 ) ) {
			continue;
		}
		$path = $dir . '/' . $name;
		if ( is_link( $path ) || ! is_dir( $path ) ) {
			continue;
		}
		$inside = ( null === $first || $name !== $first ) ? array() : $cursor;
		if ( ! $inside ) {
			if ( $run['left'] <= 0 || microtime( true ) > $run['until'] ) {
				$run['stop'] = ltrim( $rel . '/' . $name, '/' );
				return false;
			}
			--$run['left'];
			mankai_private_media_write_index_guard( $path );
		}
		if ( ! mankai_private_media_guard_walk( $path, $inside, $run, ltrim( $rel . '/' . $name, '/' ) ) ) {
			return false;
		}
	}
	return true;
}
