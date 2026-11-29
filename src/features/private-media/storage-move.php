<?php
/**
 * Moving the private folder into the uploads folder: a background job the studio starts from
 * System Health (docs/implementation/wporg/private-storage.md).
 *
 * The job copies every file, checks each copy, switches the site to the new folder only when every
 * file is there, rewrites the absolute paths stored in the database, and leaves the old folder
 * exactly as it was. Undo runs the same job the other way. It works in short batches (the System
 * Health page while open, WP-Cron otherwise), one at a time under a lock, and picks up where a cut-off
 * batch stopped.
 *
 * States: idle, scanning, copying, checking, switching, catching_up (active); done, stopped, cancelled.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_MOVE_OPTION  = 'mankai_private_media_move';
const MANKAI_PRIVATE_MEDIA_MOVE_ROUNDS  = 5;
const MANKAI_PRIVATE_MEDIA_MOVE_SETTLE  = 120;
const MANKAI_PRIVATE_MEDIA_MOVE_LIST_AT = 20;

require_once __DIR__ . '/storage-move-work.php';
require_once __DIR__ . '/storage-move-copy.php';
require_once __DIR__ . '/storage-move-switch.php';
require_once __DIR__ . '/storage-move-admin.php';

/**
 * The move job as saved (status 'idle' when there has never been one).
 *
 * @return array<string,mixed>
 */
function mankai_private_media_move_state() {
	$job = function_exists( 'get_option' ) ? get_option( MANKAI_PRIVATE_MEDIA_MOVE_OPTION, array() ) : array();
	return is_array( $job ) && ! empty( $job['status'] ) ? $job : array( 'status' => 'idle' );
}

/**
 * Saves the job (never autoloaded: only System Health and the job read it).
 *
 * @param array<string,mixed> $job Job.
 * @return void
 */
function mankai_private_media_move_save( array $job ) {
	$job['updated'] = time();
	update_option( MANKAI_PRIVATE_MEDIA_MOVE_OPTION, $job, false );
}

/**
 * Whether the job still has work to do.
 *
 * @param array<string,mixed> $job Job.
 * @return bool
 */
function mankai_private_media_move_is_active( array $job ) {
	return in_array( (string) ( $job['status'] ?? '' ), array( 'scanning', 'copying', 'checking', 'switching', 'catching_up' ), true );
}

/**
 * Why a move (or an undo) can't start now.
 *
 * @param string $mode 'move' or 'undo'.
 * @return string Reason code, '' when it can start.
 */
function mankai_private_media_move_blocker( $mode ) {
	if ( function_exists( 'has_filter' ) && has_filter( 'mankai_private_media_storage_root' ) ) {
		return 'filtered';
	}
	if ( mankai_private_media_move_is_active( mankai_private_media_move_state() ) ) {
		return 'running';
	}
	$root = mankai_private_media_storage_root();
	if ( 'undo' === $mode ) {
		$previous = mankai_private_media_move_previous_root();
		// Undo copies into the folder the last move left; one outside uploads is never written to again.
		return ( '' === $root || '' === $previous || ! is_dir( $previous ) || ! mankai_private_media_root_in_uploads( $previous ) ) ? 'no_undo' : '';
	}
	if ( '' === mankai_private_media_legacy_root() ) {
		return 'already'; // Every file is in the folder in uploads.
	}
	return '' === $root || '' !== mankai_private_media_uploads_problem() || '' === mankai_private_media_uploads_home() ? 'uploads' : '';
}

/**
 * The folder the last move or undo left behind (absolute), or ''.
 *
 * @return string
 */
function mankai_private_media_move_previous_root() {
	$previous = (string) get_option( MANKAI_PRIVATE_MEDIA_PREVIOUS_OPTION, '' );
	return '' === $previous ? '' : rtrim( wp_normalize_path( $previous ), '/' );
}

/**
 * The uploads folder a site leaving an old folder outside uploads writes to: the one an earlier stopped, cancelled or undone move used
 * (so a retry never makes a second copy), else a new one.
 *
 * @param string $source The old folder (never picked).
 * @return string
 */
function mankai_private_media_move_pick_target( $source ) {
	$job      = mankai_private_media_move_state();
	$previous = mankai_private_media_move_previous_root();
	$reuse    = array(
		'move' === ( $job['mode'] ?? '' ) ? (string) ( $job['target'] ?? '' ) : '',
		'undo' === ( $job['mode'] ?? '' ) ? (string) ( $job['source'] ?? '' ) : '',
		$previous,
	);
	foreach ( $reuse as $dir ) {
		if ( '' !== $dir && $dir !== $source && is_dir( $dir ) && mankai_private_media_root_in_uploads( $dir ) ) {
			return $dir;
		}
	}
	return mankai_private_media_new_uploads_root();
}

/**
 * Starts a move into the uploads folder, or an undo back to the folder the last move left.
 *
 * @param string $mode 'move' or 'undo'.
 * @return array<string,mixed> The new job, or array( 'error' => reason code ).
 */
function mankai_private_media_move_start( $mode = 'move' ) {
	$mode    = 'undo' === $mode ? 'undo' : 'move';
	$blocker = mankai_private_media_move_blocker( $mode );
	if ( '' !== $blocker ) {
		return array( 'error' => $blocker );
	}
	// A move copies the old folder outside uploads into the folder in use, whose own files (written since) win.
	$source = 'undo' === $mode ? mankai_private_media_storage_root() : mankai_private_media_legacy_root();
	$target = 'undo' === $mode ? mankai_private_media_move_previous_root() : mankai_private_media_storage_root();
	if ( '' === $target || ! mankai_private_media_protect_layout( $target ) ) {
		return array( 'error' => 'target_unwritable' );
	}
	$id  = bin2hex( random_bytes( 4 ) );
	$job = array(
		'id'       => $id,
		'mode'     => $mode,
		'merge'    => 'move' === $mode,
		'status'   => 'scanning',
		'source'   => $source,
		'target'   => $target,
		'work'     => mankai_private_media_move_work_path( 'move' === $mode ? $target : $source ),
		'started'  => time(),
		'round'    => 1,
		'cursor'   => 0,
		'offset'   => 0,
		'lines'    => 0,
		'total'    => 0,
		'bytes'    => 0,
		'done_b'   => 0,
		'copied'   => 0,
		'already'  => 0,
		'failed'   => 0,
		'vanished' => 0,
		'skipped'  => 0,
		'lists'    => array(),
	);
	mankai_private_media_move_work_clean( array( $source, $target ) );
	if ( ! mankai_private_media_move_work_create( $job['work'] ) ) {
		return array( 'error' => 'target_unwritable' );
	}
	mankai_private_media_move_save( $job );
	mankai_private_media_move_schedule( 0 );
	return $job;
}

/**
 * Carries on a stopped job: copying where it stopped, or checking everything again.
 *
 * @return array<string,mixed> The job, or array( 'error' => reason code ).
 */
function mankai_private_media_move_retry() {
	$job = mankai_private_media_move_state();
	return 'stopped' === ( $job['status'] ?? '' ) ? mankai_private_media_move_resume_stopped( $job ) : array( 'error' => 'not_stopped' );
}

/**
 * Puts a stopped job back to work in the state it stopped in (a retry after a full round restarts
 * the rounds).
 *
 * @param array<string,mixed> $job Stopped job.
 * @return array<string,mixed>
 */
function mankai_private_media_move_resume_stopped( array $job ) {
	$in           = (string) ( $job['stopped_in'] ?? 'scanning' );
	$job['merge'] = 'move' === ( $job['mode'] ?? '' ); // A move stopped by an earlier version: the site writes to its target now.
	if ( ! empty( $job['retry'] ) && mankai_private_media_move_manifest_append( $job, (array) $job['retry'] ) ) {
		$job['lines'] += count( $job['retry'] ); // Files that failed after the switch: never a full check then.
		$in            = 'copying';
	}
	unset( $job['retry'] );
	if ( 'copying' === $in && (int) $job['cursor'] >= (int) $job['lines'] ) {
		$in = empty( $job['switched'] ) ? 'checking' : 'catching_up';
	}
	$job['status'] = in_array( $in, array( 'scanning', 'copying', 'checking', 'switching', 'catching_up' ), true ) ? $in : 'checking';
	$job['round']  = 1;
	$job['failed'] = 0;
	unset( $job['reason'], $job['detail'], $job['stopped_at'], $job['lists']['failed'] );
	if ( 'checking' === $job['status'] ) {
		$job['check_cursor'] = 0;
		$job['pending']      = 0;
	}
	mankai_private_media_move_save( $job );
	mankai_private_media_move_schedule( 0 );
	return $job;
}

/**
 * Cancels a job that hasn't switched the site yet. Copies already made stay in the new folder.
 *
 * @return array<string,mixed> The job, or array( 'error' => reason code ).
 */
function mankai_private_media_move_cancel() {
	$job = mankai_private_media_move_state();
	if ( ! empty( $job['switched'] ) || ! ( mankai_private_media_move_is_active( $job ) || 'stopped' === ( $job['status'] ?? '' ) ) ) {
		return array( 'error' => 'not_cancellable' );
	}
	$job['status'] = 'cancelled';
	mankai_private_media_move_work_remove( (string) $job['work'] );
	mankai_private_media_move_save( $job );
	return $job;
}

/**
 * Stops the job with a reason the studio reads in System Health.
 *
 * @param array<string,mixed> $job    Job (changed in place).
 * @param string              $reason Reason code.
 * @param string              $detail Extra text (a path, a size).
 * @return void
 */
function mankai_private_media_move_stop( array &$job, $reason, $detail = '' ) {
	$job['stopped_in'] = (string) $job['status'];
	$job['stopped_at'] = time();
	$job['status']     = 'stopped';
	$job['reason']     = (string) $reason;
	$job['detail']     = (string) $detail;
}

/**
 * Adds an entry to one of the job's short lists (failed, skipped, vanished), keeping the first few.
 *
 * @param array<string,mixed> $job  Job (changed in place).
 * @param string              $name List name.
 * @param string              $rel  Path inside the folder.
 * @param string              $why  Reason code.
 * @return void
 */
function mankai_private_media_move_note( array &$job, $name, $rel, $why = '' ) {
	$items = isset( $job['lists'][ $name ] ) ? (array) $job['lists'][ $name ] : array();
	if ( count( $items ) < MANKAI_PRIVATE_MEDIA_MOVE_LIST_AT ) {
		$items[]               = array( (string) $rel, (string) $why );
		$job['lists'][ $name ] = $items;
	}
}

/**
 * Runs the job for up to $budget seconds. Only one batch runs at a time; a second caller gets the
 * current state back.
 *
 * @param int|null $budget Seconds of work (default 15, filterable).
 * @return array<string,mixed> The job afterwards.
 */
function mankai_private_media_move_run_batch( $budget = null ) {
	$budget = null === $budget ? (int) apply_filters( 'mankai_private_media_move_budget', 15 ) : (int) $budget;
	$locked = function_exists( 'mankai_portal_lock_acquire' ) ? mankai_portal_lock_acquire( 'private_media_move', max( 60, $budget + 90 ) ) : true;
	if ( ! $locked ) {
		return mankai_private_media_move_state();
	}
	$job      = mankai_private_media_move_state();
	$deadline = microtime( true ) + max( 1, $budget );
	while ( mankai_private_media_move_is_active( $job ) && microtime( true ) < $deadline ) {
		$before = $job['status'] . '|' . ( $job['cursor'] ?? 0 ) . '|' . ( $job['offset'] ?? 0 ) . '|' . ( $job['db_cursor'] ?? 0 ) . '|' . ( $job['check_cursor'] ?? 0 );
		mankai_private_media_move_step( $job, $deadline );
		mankai_private_media_move_save( $job );
		$after = $job['status'] . '|' . ( $job['cursor'] ?? 0 ) . '|' . ( $job['offset'] ?? 0 ) . '|' . ( $job['db_cursor'] ?? 0 ) . '|' . ( $job['check_cursor'] ?? 0 );
		if ( $before === $after ) {
			break; // Waiting (the settle time after the switch): nothing more to do in this batch.
		}
	}
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'private_media_move' );
	}
	if ( 'done' === $job['status'] ) {
		mankai_private_media_move_work_remove( (string) $job['work'] ); // The list of moved files goes with the job.
	}
	if ( mankai_private_media_move_is_active( $job ) ) {
		mankai_private_media_move_schedule( 20 );
	}
	return $job;
}

/**
 * One piece of work for the job's current state.
 *
 * @param array<string,mixed> $job      Job (changed in place).
 * @param float               $deadline microtime() to stop by.
 * @return void
 */
function mankai_private_media_move_step( array &$job, $deadline ) {
	if ( empty( $job['switched'] ) && ! is_dir( (string) $job['source'] ) ) {
		mankai_private_media_move_stop( $job, 'source_missing', (string) $job['source'] );
		return;
	}
	switch ( $job['status'] ) {
		case 'scanning':
			mankai_private_media_move_scan( $job );
			break;
		case 'copying':
			mankai_private_media_move_copy_batch( $job, $deadline );
			break;
		case 'checking':
			mankai_private_media_move_check( $job, $deadline );
			break;
		case 'switching':
			mankai_private_media_move_switch_batch( $job, $deadline );
			break;
		case 'catching_up':
			mankai_private_media_move_catch_up( $job );
			break;
	}
}

/**
 * Lists every file in the old folder into the manifest, then checks there is room for the copies.
 *
 * @param array<string,mixed> $job Job (changed in place).
 * @return void
 */
function mankai_private_media_move_scan( array &$job ) {
	$found = mankai_private_media_move_list( $job, (string) $job['source'] );
	if ( null === $found ) {
		mankai_private_media_move_stop( $job, 'source_unreadable', (string) $job['source'] );
		return;
	}
	$path = mankai_private_media_move_manifest_path( $job );
	if ( file_exists( $path ) ) {
		wp_delete_file( $path ); // This job's own list, from a scan cut short.
	}
	if ( ! mankai_private_media_move_manifest_append( $job, $found ) ) {
		mankai_private_media_move_stop( $job, 'target_unwritable', dirname( $path ) );
		return;
	}
	$job['lines'] = count( $found );
	$job['total'] = count( $found );
	$job['bytes'] = array_sum( $found );
	$need         = mankai_private_media_move_bytes_still_needed( $job, $found );
	$free         = mankai_private_media_move_free_space( (string) $job['target'] );
	if ( null !== $free && $free < $need * 1.05 + 50 * MB_IN_BYTES ) {
		mankai_private_media_move_stop( $job, 'disk_space', size_format( $need ) . '|' . size_format( $free ) );
		return;
	}
	$job['status'] = 'copying';
}

/**
 * Bytes of the listed files that aren't already in the new folder at the same size.
 *
 * @param array<string,mixed> $job   Job.
 * @param array<string,int>   $found Path => size.
 * @return int
 */
function mankai_private_media_move_bytes_still_needed( array $job, array $found ) {
	$need = 0;
	foreach ( $found as $rel => $size ) {
		$dest = $job['target'] . '/' . $rel;
		if ( ! is_file( $dest ) || filesize( $dest ) !== $size ) {
			$need += $size;
		}
	}
	return $need;
}

/**
 * Free bytes on the disk that holds a folder (or its nearest existing parent).
 *
 * @param string $dir Folder.
 * @return float|null Null when the host doesn't say.
 */
function mankai_private_media_move_free_space( $dir ) {
	while ( '' !== $dir && ! is_dir( $dir ) && dirname( $dir ) !== $dir ) {
		$dir = dirname( $dir );
	}
	if ( ! function_exists( 'disk_free_space' ) ) {
		return null;
	}
	$free = @disk_free_space( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- disabled on some hosts; then the copy itself reports a full disk.
	return false === $free ? null : (float) $free;
}

/**
 * Every file under a folder that the move copies, as path => size. Guard files, links, upload
 * staging (galleries/.tmp), the job's own folder and the copy's part files are left out; anything a
 * web server could run is never copied and is named in the report.
 *
 * @param array<string,mixed> $job  Job (skipped files are noted).
 * @param string              $root Folder.
 * @return array<string,int>|null Null when the folder can't be read.
 */
function mankai_private_media_move_list( array &$job, $root ) {
	$found = array();
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$rel = substr( wp_normalize_path( $file->getPathname() ), strlen( $root ) + 1 );
			if ( $file->isLink() || ! $file->isFile() || mankai_private_media_move_ignores( $rel ) ) {
				continue;
			}
			if ( ! mankai_private_media_name_is_copyable( $file->getFilename() ) || false !== strpos( $rel, "\t" ) ) {
				if ( ! isset( $job['seen_skipped'][ $rel ] ) ) {
					++$job['skipped'];
					$job['seen_skipped'][ $rel ] = 1;
					mankai_private_media_move_note( $job, 'skipped', $rel );
				}
				continue;
			}
			$found[ $rel ] = (int) $file->getSize();
		}
	} catch ( Exception $e ) {
		return null;
	}
	ksort( $found, SORT_STRING );
	return $found;
}

/**
 * Whether a path inside the vault is left out of the move entirely (not even reported).
 *
 * @param string $rel Path inside the folder.
 * @return bool
 */
function mankai_private_media_move_ignores( $rel ) {
	if ( 0 === strpos( $rel, 'galleries/.tmp/' ) || 0 === strpos( $rel, '.mankai-move' ) ) {
		return true;
	}
	if ( preg_match( '/\.mankai-(part|old-[0-9a-f]+(-\d+)?)$/', $rel ) ) {
		return true;
	}
	// Guards are rewritten at the new folder. A README.txt below the root is a client's file.
	return false === strpos( $rel, '/' ) ? mankai_private_media_is_guard_file( $rel ) : in_array( basename( $rel ), array( 'index.php', '.htaccess', 'web.config' ), true );
}

/**
 * Checks the copies against the old folder: files added to the old folder since the list was made,
 * and copies that are missing or differ, go back into the manifest for another round.
 *
 * @param array<string,mixed> $job      Job (changed in place).
 * @param float               $deadline microtime() to stop by.
 * @return void
 */
function mankai_private_media_move_check( array &$job, $deadline ) {
	$entries = mankai_private_media_move_manifest_read( $job );
	$latest  = array();
	foreach ( $entries as $entry ) {
		$latest[ $entry[0] ] = $entry[1];
	}
	$cursor = (int) ( $job['check_cursor'] ?? 0 );
	$redo   = array();
	$keys   = array_keys( $latest );
	for ( $n = count( $keys ); $cursor < $n; ++$cursor ) {
		if ( microtime( true ) >= $deadline ) {
			break;
		}
		$rel = $keys[ $cursor ];
		$src = $job['source'] . '/' . $rel;
		if ( ! is_file( $src ) ) {
			continue; // Counted as gone when its copy was attempted, or removed after its copy was made.
		}
		// Same size, and the same SHA-256 up to 64 MB (bigger files were checked piece by piece). In a merge the
		// site's own file in the folder in use is newer than the old one and stays.
		$there = is_file( $job['target'] . '/' . $rel );
		if ( ! $there || ( empty( $job['merge'] ) && ! mankai_private_media_move_files_match( $src, $job['target'] . '/' . $rel ) ) ) {
			$redo[ $rel ] = (int) filesize( $src );
		}
	}
	if ( $redo && ! mankai_private_media_move_manifest_append( $job, $redo ) ) {
		mankai_private_media_move_stop( $job, 'target_unwritable', (string) $job['work'] );
		return;
	}
	$job['check_cursor'] = $cursor;
	$job['pending']      = (int) ( $job['pending'] ?? 0 ) + count( $redo );
	$job['lines']       += count( $redo );
	if ( $cursor < count( $keys ) ) {
		return; // Carries on next step.
	}
	mankai_private_media_move_check_finish( $job, $latest );
}

/**
 * The end of a check: new files in the old folder join the manifest; then another copy round, a stop,
 * or the switch.
 *
 * @param array<string,mixed> $job    Job (changed in place).
 * @param array<string,int>   $listed Every path already in the manifest.
 * @return void
 */
function mankai_private_media_move_check_finish( array &$job, array $listed ) {
	$now = mankai_private_media_move_list( $job, (string) $job['source'] );
	if ( null === $now ) {
		mankai_private_media_move_stop( $job, 'source_unreadable', (string) $job['source'] );
		return;
	}
	$new = array_diff_key( $now, $listed );
	if ( $new && ! mankai_private_media_move_manifest_append( $job, $new ) ) {
		mankai_private_media_move_stop( $job, 'target_unwritable', (string) $job['work'] );
		return;
	}
	$pending             = (int) ( $job['pending'] ?? 0 ) + count( $new );
	$job['lines']       += count( $new );
	$job['total']       += count( $new );
	$job['bytes']       += array_sum( $new );
	$job['check_cursor'] = 0;
	$job['pending']      = 0;
	$vanished_limit      = max( 20, (int) ceil( count( $listed ) * 0.1 ) );
	if ( (int) $job['vanished'] > $vanished_limit ) {
		mankai_private_media_move_stop( $job, 'source_shrinking', (string) $job['vanished'] );
		return;
	}
	if ( 0 === $pending && 0 === (int) $job['failed'] ) {
		$job['status'] = 'switching';
		return;
	}
	if ( (int) $job['round'] >= MANKAI_PRIVATE_MEDIA_MOVE_ROUNDS ) {
		mankai_private_media_move_stop( $job, 'could_not_copy', (string) $pending );
		return;
	}
	++$job['round'];
	$job['failed'] = 0;
	unset( $job['lists']['failed'] );
	$job['status'] = 'copying'; // The cursor already sits at the first added line.
}

/**
 * After the switch has settled, copies anything a request that began before the switch wrote into
 * the old folder; then the job is done.
 *
 * @param array<string,mixed> $job Job (changed in place).
 * @return void
 */
function mankai_private_media_move_catch_up( array &$job ) {
	if ( time() - (int) $job['switched'] < (int) apply_filters( 'mankai_private_media_move_settle', MANKAI_PRIVATE_MEDIA_MOVE_SETTLE ) ) {
		return;
	}
	if ( ! empty( $job['caught_up'] ) || ! is_dir( (string) $job['source'] ) ) {
		$job['status']   = 'done';
		$job['finished'] = time();
		return;
	}
	$listed = array();
	foreach ( mankai_private_media_move_manifest_read( $job ) as $entry ) {
		$listed[ $entry[0] ] = 1;
	}
	$now = mankai_private_media_move_list( $job, (string) $job['source'] );
	$new = null === $now ? array() : array_diff_key( $now, $listed );
	foreach ( $new as $rel => $size ) {
		if ( is_file( $job['target'] . '/' . $rel ) ) {
			unset( $new[ $rel ] ); // Already in the new folder: the site's own newer file wins.
		}
	}
	$job['caught_up'] = 1;
	if ( $new && mankai_private_media_move_manifest_append( $job, $new ) ) {
		$job['lines'] += count( $new );
		$job['total'] += count( $new );
		$job['bytes'] += array_sum( $new );
		$job['status'] = 'copying';
		return;
	}
	$job['status']   = 'done';
	$job['finished'] = time();
}
