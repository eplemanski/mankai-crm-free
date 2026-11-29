<?php
/**
 * The move's copying: the manifest (one "size<TAB>path" line per file, in the job's own folder) and
 * a copy that is checked piece by piece and can stop and carry on at any piece.
 *
 * Nothing here deletes or changes a file in the folder being copied from. A file already under the
 * same name in the folder being copied to is set aside (<name>.mankai-old-<job>), never deleted.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_MOVE_PIECE      = 4194304;
const MANKAI_PRIVATE_MEDIA_MOVE_HASH_UP_TO = 67108864;

/**
 * The job's manifest file.
 *
 * @param array<string,mixed> $job Job.
 * @return string
 */
function mankai_private_media_move_manifest_path( array $job ) {
	return (string) $job['work'] . '/manifest-' . preg_replace( '/[^0-9a-f]/', '', (string) $job['id'] ) . '.txt';
}

/**
 * Adds files to the end of the manifest.
 *
 * @param array<string,mixed> $job     Job.
 * @param array<string,int>   $entries Path => size.
 * @return bool
 */
function mankai_private_media_move_manifest_append( array $job, array $entries ) {
	$lines = '';
	foreach ( $entries as $rel => $size ) {
		$lines .= (int) $size . "\t" . $rel . "\n";
	}
	if ( ! is_dir( (string) $job['work'] ) && ! wp_mkdir_p( (string) $job['work'] ) ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the job's own list, in the vault.
	return false !== file_put_contents( mankai_private_media_move_manifest_path( $job ), $lines, FILE_APPEND | LOCK_EX );
}

/**
 * Reads manifest lines.
 *
 * @param array<string,mixed> $job   Job.
 * @param int                 $from  First line (0-based).
 * @param int                 $limit Most lines to read.
 * @return array<int,array{0:string,1:int}> Path and size per line.
 */
function mankai_private_media_move_manifest_read( array $job, $from = 0, $limit = PHP_INT_MAX ) {
	$path = mankai_private_media_move_manifest_path( $job );
	if ( ! is_file( $path ) ) {
		return array();
	}
	$out  = array();
	$file = new SplFileObject( $path, 'rb' );
	$file->seek( max( 0, (int) $from ) );
	$read = 0;
	while ( ! $file->eof() && $read < $limit ) {
		$line = rtrim( (string) $file->current(), "\r\n" );
		$file->next();
		$tab = strpos( $line, "\t" );
		if ( false === $tab ) {
			continue;
		}
		$out[] = array( substr( $line, $tab + 1 ), (int) substr( $line, 0, $tab ) );
		++$read;
	}
	return $out;
}

/**
 * Copies manifest files from the cursor on until the deadline.
 *
 * @param array<string,mixed> $job      Job (changed in place).
 * @param float               $deadline microtime() to stop by.
 * @return void
 */
function mankai_private_media_move_copy_batch( array &$job, $deadline ) {
	$entries = mankai_private_media_move_manifest_read( $job, (int) $job['cursor'], 500 );
	foreach ( $entries as $entry ) {
		if ( microtime( true ) >= $deadline ) {
			return;
		}
		list( $rel, $size ) = $entry;
		$merged             = ! empty( $job['merge'] ) && 0 === (int) $job['offset'] && is_file( $job['target'] . '/' . $rel );
		// In a merge a file the site already has in the folder in use (written or copied across since) is kept.
		$res = $merged ? array(
			'result' => 'already',
			'offset' => 0,
		) : mankai_private_media_move_copy_file( $job['source'] . '/' . $rel, $job['target'] . '/' . $rel, (int) $job['offset'], $deadline, (string) $job['id'] );
		if ( 'partial' === $res['result'] ) {
			$job['offset'] = $res['offset'];
			return;
		}
		if ( 0 === strpos( $res['result'], 'stop:' ) ) {
			mankai_private_media_move_stop( $job, substr( $res['result'], 5 ), (string) $job['target'] );
			return;
		}
		mankai_private_media_move_count( $job, $rel, (int) $size, $res['result'] );
		$job['offset'] = 0;
		++$job['cursor'];
		if ( 'copying' !== $job['status'] ) {
			return;
		}
	}
	if ( (int) $job['cursor'] >= (int) $job['lines'] ) {
		$job['status'] = empty( $job['switched'] ) ? 'checking' : 'catching_up';
	}
}

/**
 * Counts one file's result.
 *
 * @param array<string,mixed> $job    Job (changed in place).
 * @param string              $rel    Path inside the folder.
 * @param int                 $size   Listed size.
 * @param string              $result copied|already|vanished|failed:<why>.
 * @return void
 */
function mankai_private_media_move_count( array &$job, $rel, $size, $result ) {
	if ( 'copied' === $result || 'already' === $result ) {
		++$job[ $result ];
		$job['done_b'] = (int) $job['done_b'] + $size;
		return;
	}
	if ( 'vanished' === $result ) {
		++$job['vanished'];
		mankai_private_media_move_note( $job, 'vanished', $rel );
		return;
	}
	++$job['failed'];
	mankai_private_media_move_note( $job, 'failed', $rel, substr( $result, 7 ) );
	if ( ! empty( $job['switched'] ) && count( (array) ( $job['retry'] ?? array() ) ) < 1000 ) {
		$job['retry'][ $rel ] = $size; // After the switch there is no full check: remember it for Try again.
	}
	if ( ! empty( $job['switched'] ) ) {
		mankai_private_media_move_stop( $job, 'could_not_copy', (string) $job['failed'] ); // Try again copies it from the retry list.
	}
}

/**
 * Copies one file, checking each written piece against the bytes read from the source.
 *
 * @param string $src      Source file.
 * @param string $dest     Destination file.
 * @param int    $offset   Bytes already copied and checked by an earlier batch.
 * @param float  $deadline microtime() to stop by.
 * @param string $tag      Job id (names a set-aside file).
 * @return array{result:string,offset:int} result: copied|already|vanished|partial|failed:<why>|stop:<why>.
 */
function mankai_private_media_move_copy_file( $src, $dest, $offset, $deadline, $tag ) {
	clearstatcache();
	if ( ! is_file( $src ) ) {
		return array(
			'result' => 'vanished',
			'offset' => 0,
		);
	}
	$part = $dest . '.mankai-part';
	if ( 0 === $offset && is_file( $dest ) && mankai_private_media_move_files_match( $src, $dest ) ) {
		return array(
			'result' => 'already',
			'offset' => 0,
		);
	}
	if ( ! is_dir( dirname( $dest ) ) && ! mankai_private_media_mkdir( dirname( $dest ) ) ) {
		return array(
			'result' => 'stop:target_unwritable',
			'offset' => 0,
		);
	}
	$res = mankai_private_media_move_copy_pieces( $src, $part, $offset, $deadline );
	if ( 'done' !== $res['result'] ) {
		return $res;
	}
	clearstatcache();
	if ( filesize( $part ) !== filesize( $src ) ) {
		wp_delete_file( $part ); // The source changed while it was copied; the next round copies it again.
		return array(
			'result' => 'failed:changed',
			'offset' => 0,
		);
	}
	if ( is_file( $dest ) && ! mankai_private_media_move_set_aside( $dest, $tag ) ) {
		return array(
			'result' => 'failed:in_the_way',
			'offset' => 0,
		);
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- the checked copy takes its real name; a failure is counted and reported.
	$ok = @rename( $part, $dest );
	return array(
		'result' => $ok ? 'copied' : 'failed:rename',
		'offset' => 0,
	);
}

/**
 * Copies a file into its part file in pieces, from $offset; each piece is read back and compared.
 *
 * @param string $src      Source file.
 * @param string $part     Part file.
 * @param int    $offset   Bytes already in the part file and checked.
 * @param float  $deadline microtime() to stop by.
 * @return array{result:string,offset:int} result: done|partial|failed:<why>|stop:<why>.
 */
function mankai_private_media_move_copy_pieces( $src, $part, $offset, $deadline ) {
	// phpcs:disable WordPress.WP.AlternativeFunctions -- streamed copy of large client files, piece by piece.
	$in  = @fopen( $src, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is reported below.
	$out = $in ? @fopen( $part, 'c+b' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
	if ( ! $in || ! $out ) {
		if ( $in ) {
			fclose( $in );
		}
		return array(
			'result' => $in ? 'stop:target_unwritable' : 'failed:unreadable',
			'offset' => 0,
		);
	}
	$offset = ( $offset > 0 && filesize( $part ) >= $offset ) ? $offset : 0;
	ftruncate( $out, $offset ); // Drops anything written after the last checked piece.
	fseek( $in, $offset );
	fseek( $out, $offset );
	$result = 'done';
	while ( ! feof( $in ) ) {
		$piece = fread( $in, MANKAI_PRIVATE_MEDIA_MOVE_PIECE );
		if ( false === $piece ) {
			$result = 'failed:unreadable';
			break;
		}
		if ( '' === $piece ) {
			break;
		}
		$len = strlen( $piece );
		if ( fwrite( $out, $piece ) !== $len || ! fflush( $out ) ) {
			$result = mankai_private_media_move_disk_full( dirname( $part ) ) ? 'stop:disk_full' : 'failed:write';
			break;
		}
		fseek( $out, $offset );
		if ( ! hash_equals( md5( $piece ), md5( (string) fread( $out, $len ) ) ) ) {
			$result = 'failed:mismatch';
			break;
		}
		$offset += $len;
		if ( microtime( true ) >= $deadline && ! feof( $in ) ) {
			$result = 'partial';
			break;
		}
	}
	fclose( $in );
	fclose( $out );
	// phpcs:enable
	if ( 0 === strpos( $result, 'failed:' ) ) {
		wp_delete_file( $part );
		$offset = 0;
	}
	return array(
		'result' => $result,
		'offset' => $offset,
	);
}

/**
 * Whether two files hold the same bytes: same size, and the same SHA-256 when small enough to hash
 * in a batch (larger client files, originals and videos, are never changed in place).
 *
 * @param string $a File.
 * @param string $b File.
 * @return bool
 */
function mankai_private_media_move_files_match( $a, $b ) {
	$size = filesize( $a );
	if ( false === $size || filesize( $b ) !== $size ) {
		return false;
	}
	return $size > MANKAI_PRIVATE_MEDIA_MOVE_HASH_UP_TO || hash_file( 'sha256', $a ) === hash_file( 'sha256', $b );
}

/**
 * Renames a different file that is in the way to <name>.mankai-old-<job>[-n], so nothing is overwritten.
 *
 * @param string $dest File in the way.
 * @param string $tag  Job id.
 * @return bool
 */
function mankai_private_media_move_set_aside( $dest, $tag ) {
	$base  = $dest . '.mankai-old-' . preg_replace( '/[^0-9a-f]/', '', (string) $tag );
	$aside = $base;
	$n     = 2;
	while ( file_exists( $aside ) && $n < 50 ) {
		$aside = $base . '-' . $n;
		++$n;
	}
	if ( file_exists( $aside ) ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- keeps the other file under a new name.
	return rename( $dest, $aside );
}

/**
 * Whether the disk under a folder is (nearly) full.
 *
 * @param string $dir Folder.
 * @return bool
 */
function mankai_private_media_move_disk_full( $dir ) {
	$free = mankai_private_media_move_free_space( $dir );
	return null !== $free && $free < 2 * MANKAI_PRIVATE_MEDIA_MOVE_PIECE;
}
