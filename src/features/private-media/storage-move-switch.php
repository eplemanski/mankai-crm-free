<?php
/**
 * The move's switch: point the site at the new folder, then rewrite the absolute folder paths the
 * database holds for private attachments (_wp_attached_file and _wp_attachment_metadata['file']).
 *
 * The folder the site leaves is saved as mankai_private_media_previous_root first, so while rows are
 * being rewritten (and for any row missed) get_attached_file maps an old path to the new folder
 * (mankai_private_media_translate_moved_path()). Gallery photos, print-order copies, quote PDFs and
 * conversation files are found from ids or paths relative to the folder, so they need no change.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switches the site (once), then rewrites stored paths in batches until none is left.
 *
 * @param array<string,mixed> $job      Job (changed in place).
 * @param float               $deadline microtime() to stop by.
 * @return void
 */
function mankai_private_media_move_switch_batch( array &$job, $deadline ) {
	if ( empty( $job['switched'] ) ) {
		if ( ! is_dir( (string) $job['target'] ) || ! mankai_private_media_protect_layout( (string) $job['target'] ) ) {
			mankai_private_media_move_stop( $job, 'target_unwritable', (string) $job['target'] );
			return;
		}
		mankai_private_media_move_point_root( $job );
		$job['switched']  = time();
		$job['db_cursor'] = 0;
	}
	while ( microtime( true ) < $deadline ) {
		$done = mankai_private_media_move_rewrite_paths( (string) $job['source'], (string) $job['target'], (int) $job['db_cursor'], 200 );
		if ( null === $done ) {
			$job['status'] = 'catching_up';
			return;
		}
		$job['db_cursor'] = $done['last'];
		$job['rewritten'] = (int) ( $job['rewritten'] ?? 0 ) + $done['changed'];
	}
}

/**
 * Points the folder options at the job's target and remembers the folder left behind.
 *
 * @param array<string,mixed> $job Job.
 * @return void
 */
function mankai_private_media_move_point_root( array $job ) {
	update_option( MANKAI_PRIVATE_MEDIA_PREVIOUS_OPTION, (string) $job['source'], true );
	delete_option( MANKAI_PRIVATE_MEDIA_LEGACY_OPTION ); // Every old file is in uploads now: nothing is read from the old folder again.
	update_option( MANKAI_PRIVATE_MEDIA_ROOT_OPTION, (string) $job['target'], true );
	$rel = mankai_private_media_uploads_relative( (string) $job['target'] );
	if ( '' !== $rel ) {
		update_option( MANKAI_PRIVATE_MEDIA_ROOT_REL_OPTION, $rel, true );
	} else {
		delete_option( MANKAI_PRIVATE_MEDIA_ROOT_REL_OPTION );
	}
}

/**
 * Rewrites one batch of attachment paths from one folder to another.
 *
 * @param string $from  Folder the paths start with now.
 * @param string $to    Folder they should start with.
 * @param int    $after Attachment id to continue after.
 * @param int    $limit Rows per batch.
 * @return array{last:int,changed:int}|null Null when no row is left.
 */
function mankai_private_media_move_rewrite_paths( $from, $to, $after, $limit ) {
	global $wpdb;
	// Every vault folder ends in the storage slug, so the LIKE narrows to private files of either slash style.
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-time batched rewrite, keyed on post_id.
		$wpdb->prepare(
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s AND post_id > %d ORDER BY post_id ASC LIMIT %d",
			'%' . $wpdb->esc_like( MANKAI_PRIVATE_MEDIA_STORAGE_SLUG ) . '%',
			(int) $after,
			(int) $limit
		),
		ARRAY_A
	);
	if ( empty( $rows ) ) {
		return null;
	}
	$changed = 0;
	$last    = (int) $after;
	foreach ( $rows as $row ) {
		$last = max( $last, (int) $row['post_id'] );
		if ( mankai_private_media_move_rewrite_one( (int) $row['post_id'], (string) $row['meta_value'], $from, $to ) ) {
			++$changed;
		}
	}
	return array(
		'last'    => $last,
		'changed' => $changed,
	);
}

/**
 * Rewrites one attachment's two path values when they start with $from.
 *
 * @param int    $id   Attachment id.
 * @param string $file Its _wp_attached_file value.
 * @param string $from Old folder.
 * @param string $to   New folder.
 * @return bool Whether anything changed.
 */
function mankai_private_media_move_rewrite_one( $id, $file, $from, $to ) {
	$changed = false;
	$new     = mankai_private_media_move_swap_prefix( $file, $from, $to );
	if ( null !== $new ) {
		mankai_private_media_set_attached_file( $id, $new );
		$changed = true;
	}
	$meta = get_post_meta( $id, '_wp_attachment_metadata', true );
	if ( is_array( $meta ) && isset( $meta['file'] ) ) {
		$new_meta = mankai_private_media_move_swap_prefix( (string) $meta['file'], $from, $to );
		if ( null !== $new_meta ) {
			$meta['file'] = $new_meta;
			update_post_meta( $id, '_wp_attachment_metadata', wp_slash( $meta ) ); // update_post_meta() unslashes.
			$changed = true;
		}
	}
	return $changed;
}

/**
 * A path with its folder swapped, comparing in forward-slash form.
 *
 * @param string $path Stored path (either slash style).
 * @param string $from Old folder.
 * @param string $to   New folder.
 * @return string|null The new path, or null when it doesn't start with $from.
 */
function mankai_private_media_move_swap_prefix( $path, $from, $to ) {
	$path = wp_normalize_path( (string) $path );
	$from = rtrim( wp_normalize_path( (string) $from ), '/' ) . '/';
	$nc   = (bool) preg_match( '#^[a-z]:/#i', $from ); // Windows paths compare without case.
	if ( '/' === $from || 0 !== ( $nc ? stripos( $path, $from ) : strpos( $path, $from ) ) ) {
		return null;
	}
	return rtrim( wp_normalize_path( (string) $to ), '/' ) . '/' . substr( $path, strlen( $from ) );
}
