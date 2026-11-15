<?php
/**
 * The move's working folder: the manifest that lists every file being moved (client file names included).
 *
 * It lives in a folder with a random name inside the store being written, with its guard files from the moment it is
 * made, and is removed when the job is done or cancelled, and when the next job starts. A job that stopped and was
 * left alone is closed after MANKAI_PRIVATE_MEDIA_MOVE_WORK_DAYS days and its folder removed, which is as long as
 * "Try again" is offered. Undo needs no manifest (it lists the folder fresh), so nothing of the move stays in a file.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_MOVE_WORK_PREFIX = '.mankai-move-';
const MANKAI_PRIVATE_MEDIA_MOVE_WORK_DAYS   = 7;

/**
 * A new working folder path inside a store.
 *
 * @param string $store Absolute vault folder.
 * @return string
 */
function mankai_private_media_move_work_path( $store ) {
	return rtrim( (string) $store, '/\\' ) . '/' . MANKAI_PRIVATE_MEDIA_MOVE_WORK_PREFIX . bin2hex( random_bytes( 12 ) );
}

/**
 * Makes the working folder with its guard files.
 *
 * @param string $dir Absolute folder from mankai_private_media_move_work_path().
 * @return bool
 */
function mankai_private_media_move_work_create( $dir ) {
	return wp_mkdir_p( $dir ) && mankai_private_media_write_guards( $dir );
}

/**
 * Removes a working folder: its files, then the folder. Only a folder named like a working folder is touched, and
 * nothing below it is followed.
 *
 * @param string $dir Absolute folder.
 * @return void
 */
function mankai_private_media_move_work_remove( $dir ) {
	$dir = rtrim( (string) $dir, '/\\' );
	if ( '' === $dir || 0 !== strpos( basename( $dir ), '.mankai-move' ) || ! is_dir( $dir ) || is_link( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $name ) {
		if ( '.' !== $name && '..' !== $name && is_file( $dir . '/' . $name ) ) {
			wp_delete_file( $dir . '/' . $name );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the move's own working folder, emptied above.
	@rmdir( $dir );
}

/**
 * Removes every working folder in the given stores (an earlier job's leftovers) except one.
 *
 * @param string[] $stores Absolute vault folders.
 * @param string   $keep   Working folder to leave alone.
 * @return void
 */
function mankai_private_media_move_work_clean( array $stores, $keep = '' ) {
	foreach ( $stores as $store ) {
		$store = rtrim( (string) $store, '/\\' );
		if ( '' === $store || ! is_dir( $store ) ) {
			continue;
		}
		foreach ( (array) scandir( $store ) as $name ) {
			$path = $store . '/' . $name;
			if ( 0 === strpos( (string) $name, '.mankai-move' ) && $path !== $keep && is_dir( $path ) ) {
				mankai_private_media_move_work_remove( $path );
			}
		}
	}
}

/**
 * Closes a job that stopped and was left for MANKAI_PRIVATE_MEDIA_MOVE_WORK_DAYS days, and removes its folder: a job
 * before the switch is cancelled (the site never changed), one after it is finished (what could not be copied stays
 * in its list). Called from System Health.
 *
 * @return void
 */
function mankai_private_media_move_work_expire() {
	$job = mankai_private_media_move_state();
	if ( 'stopped' !== ( $job['status'] ?? '' ) || empty( $job['stopped_at'] ) || (int) $job['stopped_at'] > time() - MANKAI_PRIVATE_MEDIA_MOVE_WORK_DAYS * DAY_IN_SECONDS ) {
		return;
	}
	mankai_private_media_move_work_remove( (string) ( $job['work'] ?? '' ) );
	$job['status'] = empty( $job['switched'] ) ? 'cancelled' : 'done';
	mankai_private_media_move_save( $job );
}
