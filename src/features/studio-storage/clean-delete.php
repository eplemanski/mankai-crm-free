<?php
/**
 * Files › Clean out: deleting what was ticked. The only code in Files that removes anything from the disk.
 *
 * What may go, and nothing else:
 *   - a folder the index lists as left behind (keys lg:, lc:, lp: and lu:), unchanged for a week;
 *   - the watermark copies no gallery photo uses (s:watermarks);
 *   - gallery uploads that never finished, a day old (s:tmp).
 * A gallery's own folder, a print order's, a conversation's and an upload's cannot be named at all.
 *
 * Every rule is checked again at the moment of deleting, against the database and the disk, never against
 * what the page showed:
 *   1. the request carries the nonce and comes from someone who manages the site;
 *   2. the key is one of the kinds above, and the index still lists it that way;
 *   3. the record it once belonged to is still gone, by the same test the count uses: a folder that gained
 *      a gallery, an order, a conversation or a media-library item since is refused, and so is one whose
 *      owner cannot be told (a table that cannot be read);
 *   4. its place on the disk is where that kind of folder lives, inside the private folder after links are
 *      resolved, and is not a link itself;
 *   5. files are removed one by one; a link is unlinked and never followed; a folder goes only when empty.
 * What was removed, and what was not and why, goes back to the page, and each deletion is written to the
 * activity log (files_cleaned_out, src/shared/activity-types.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most things one request may delete. */
if ( ! defined( 'MANKAI_PORTAL_STORAGE_CLEAN_MAX' ) ) {
	define( 'MANKAI_PORTAL_STORAGE_CLEAN_MAX', 200 );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_portal_storage_clean_delete', 'mankai_portal_storage_ajax_clean_delete' );
}

/**
 * AJAX: delete what was ticked on Clean out.
 *
 * @return void
 */
function mankai_portal_storage_ajax_clean_delete() {
	check_ajax_referer( 'mankai_portal_storage_clean', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'mankai-crm' ) ), 403 );
	}
	$keys = isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['keys'] ) ) : array();
	$keys = array_slice( array_values( array_unique( array_filter( $keys ) ) ), 0, MANKAI_PORTAL_STORAGE_CLEAN_MAX );
	if ( ! $keys ) {
		wp_send_json_error( array( 'message' => __( 'Nothing was ticked.', 'mankai-crm' ) ), 400 );
	}
	wp_send_json_success( mankai_portal_storage_clean_delete( $keys ) );
}

/**
 * What a key asks to delete.
 *
 * @param string $key What the request named.
 * @return string left (a left-behind folder), copies (the unused watermark copies), unfinished (uploads that
 *                never finished) or '' for anything else: nothing else can be deleted from here.
 */
function mankai_portal_storage_clean_kind( $key ) {
	$key = (string) $key;
	if ( preg_match( '/^l[gcpu]:[1-9][0-9]{0,17}$/', $key ) ) {
		return 'left';
	}
	$sets = array(
		's:watermarks' => 'copies',
		's:tmp'        => 'unfinished',
	);
	return $sets[ $key ] ?? '';
}

/**
 * Why something was not deleted, in plain words, by reason.
 *
 * @return array<string,string>
 */
function mankai_portal_storage_clean_reasons() {
	return array(
		'not_allowed' => __( 'It is not something Clean out deletes.', 'mankai-crm' ),
		'not_listed'  => __( 'It is no longer on the Clean out list. Count the files again.', 'mankai-crm' ),
		'recent'      => __( 'It changed in the last week.', 'mankai-crm' ),
		'has_record'  => __( 'It belongs to something in the CRM again.', 'mankai-crm' ),
		'cannot_tell' => __( 'The CRM could not tell whether anything still uses it.', 'mankai-crm' ),
		'not_found'   => __( 'Its folder is not where it should be.', 'mankai-crm' ),
		'unsafe'      => __( 'Its folder is not inside private storage.', 'mankai-crm' ),
		'nothing'     => __( 'There was nothing to remove.', 'mankai-crm' ),
		'failed'      => __( 'Some of its files could not be removed.', 'mankai-crm' ),
	);
}

/**
 * Delete what the keys name, each checked on its own, and say what happened.
 *
 * @param string[] $keys Folder keys of the index, as the page ticked them.
 * @return array{removed:array<int,array<string,mixed>>,skipped:array<int,array<string,mixed>>,folders:int,files:int,bytes:int,message:string}
 */
function mankai_portal_storage_clean_delete( array $keys ) {
	$out     = array(
		'removed' => array(),
		'skipped' => array(),
		'folders' => 0,
		'files'   => 0,
		'bytes'   => 0,
		'message' => '',
	);
	$reasons = mankai_portal_storage_clean_reasons();
	foreach ( array_slice( array_values( array_unique( array_map( 'strval', $keys ) ) ), 0, MANKAI_PORTAL_STORAGE_CLEAN_MAX ) as $key ) {
		$kind = mankai_portal_storage_clean_kind( $key );
		$done = 'left' === $kind ? mankai_portal_storage_clean_delete_folder( $key ) : ( '' !== $kind ? mankai_portal_storage_clean_delete_set( $key, $kind ) : mankai_portal_storage_clean_refusal( $key, 'not_allowed' ) );
		if ( ! empty( $done['gone'] ) ) {
			$out['removed'][] = $done;
			$out['files']    += (int) $done['files'];
			$out['bytes']    += (int) $done['bytes'];
			$out['folders']  += 'left' === $kind ? 1 : 0;
			mankai_portal_storage_clean_log( $done );
		}
		if ( '' !== $done['reason'] ) {
			$out['skipped'][] = array(
				'key'    => $done['key'],
				'name'   => $done['name'],
				'reason' => $done['reason'],
				'why'    => (string) ( $reasons[ $done['reason'] ] ?? '' ),
			);
		}
	}
	// The next look at the index catches up at once, not a minute later.
	delete_transient( 'mankai_portal_storage_checked' );
	$out['message'] = mankai_portal_storage_clean_message( $out );
	return $out;
}

/**
 * A refusal, in the shape every outcome has.
 *
 * @param string $key    What was named.
 * @param string $reason Why not (mankai_portal_storage_clean_reasons()).
 * @param string $name   What it is called, when it is known.
 * @return array{key:string,name:string,files:int,bytes:int,gone:bool,reason:string}
 */
function mankai_portal_storage_clean_refusal( $key, $reason, $name = '' ) {
	return array(
		'key'    => (string) $key,
		'name'   => '' !== (string) $name ? (string) $name : (string) $key,
		'files'  => 0,
		'bytes'  => 0,
		'gone'   => false,
		'reason' => (string) $reason,
	);
}

/**
 * Whether a left-behind folder has an owner again: the test the count uses, at this moment.
 *
 * @param string $key lg:, lc:, lp: or lu: and a number.
 * @return string '' while nothing owns it; has_record when something does; cannot_tell when the CRM cannot say.
 */
function mankai_portal_storage_clean_owner_now( $key ) {
	list( $prefix, $id ) = explode( ':', (string) $key, 2 );
	$id                  = absint( $id );
	if ( 'lu' === $prefix ) {
		if ( ! function_exists( 'get_post' ) ) {
			return 'cannot_tell';
		}
		$post = get_post( $id );
		return ( $post && 'attachment' === $post->post_type ) ? 'has_record' : '';
	}
	$roots = mankai_portal_storage_numbered_roots();
	$root  = $roots[ substr( $prefix, 1 ) ] ?? '';
	if ( '' === $root || ! function_exists( 'get_post_type' ) ) {
		return 'cannot_tell';
	}
	if ( 'conversations' === $root && 'unknown' === mankai_portal_storage_conversation_owner( $id )['state'] ) {
		return 'cannot_tell';
	}
	$now = mankai_portal_storage_classify_folder( $root, $id );
	return ( 'left' === $now['area'] && $now['folder_key'] === (string) $key ) ? '' : 'has_record';
}

/**
 * Where a left-behind folder lives, from the private root.
 *
 * @param string $key  lg:, lc:, lp: or lu: and a number.
 * @param string $root The private root.
 * @return string A relative folder, no slashes at its ends; '' when it cannot be found.
 */
function mankai_portal_storage_clean_folder_rel( $key, $root ) {
	list( $prefix, $id ) = explode( ':', (string) $key, 2 );
	$id                  = absint( $id );
	$roots               = mankai_portal_storage_numbered_roots();
	if ( 'lu' !== $prefix ) {
		return isset( $roots[ substr( $prefix, 1 ) ] ) ? $roots[ substr( $prefix, 1 ) ] . '/' . $id : '';
	}
	// An upload's folder is two two-letter folders deep, named from a keyed hash of its number.
	$named = function_exists( 'mankai_private_media_private_relative_dir' ) ? (string) mankai_private_media_private_relative_dir( $id ) : '';
	if ( preg_match( '#^[0-9a-f]{2}/[0-9a-f]{2}/' . $id . '$#', $named ) && is_dir( $root . '/' . $named ) ) {
		return $named;
	}
	// The site's keys changed since it was stored: look for it.
	foreach ( mankai_portal_storage_upload_shards() as $shard ) {
		$dirs = mankai_portal_storage_upload_dirs( $root . '/' . $shard );
		if ( isset( $dirs[ $id ] ) ) {
			return ltrim( substr( $dirs[ $id ], strlen( $root ) ), '/' );
		}
	}
	return '';
}

/**
 * The real place of something named from the private root, or '' unless it is exactly there: inside the root
 * once every link on the way is resolved, at the path that was named, and not a link itself.
 *
 * @param string $rel  A path from the private root.
 * @param string $root The private root.
 * @param bool   $file Whether a file is meant (a folder otherwise).
 * @return string Absolute path, forward slashes.
 */
function mankai_portal_storage_clean_jail( $rel, $root, $file = false ) {
	$rel  = trim( str_replace( '\\', '/', (string) $rel ), '/' );
	$root = rtrim( str_replace( '\\', '/', (string) $root ), '/' );
	if ( '' === $rel || '' === $root || preg_match( '#(^|/)\.\.?(/|$)|[:\0]#', $rel ) ) {
		return '';
	}
	$path = $root . '/' . $rel;
	if ( is_link( $path ) || ( $file ? ! is_file( $path ) : ! is_dir( $path ) ) ) {
		return '';
	}
	$real_root = realpath( $root );
	$real      = realpath( $path );
	if ( false === $real_root || false === $real ) {
		return '';
	}
	$real_root = rtrim( str_replace( '\\', '/', $real_root ), '/' );
	$real      = str_replace( '\\', '/', $real );
	// A link somewhere on the way (a junction, a linked folder) would resolve to another place: refused.
	return $real === $real_root . '/' . $rel ? $real : '';
}

/**
 * Remove everything in a folder, then the folder. Links are unlinked, never followed.
 *
 * @param string $dir Absolute folder, already checked by mankai_portal_storage_clean_jail().
 * @return array{files:int,bytes:int,failed:int}
 */
function mankai_portal_storage_clean_remove_tree( $dir ) {
	$out  = array(
		'files'  => 0,
		'bytes'  => 0,
		'failed' => 0,
	);
	$dir  = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
	$real = str_replace( '\\', '/', (string) realpath( $dir ) );
	foreach ( mankai_portal_storage_list_dir( $dir ) as $name ) {
		$path = $dir . '/' . $name;
		// A link, or a folder that resolves to anywhere but itself (a junction): the link goes, its target stays.
		if ( is_link( $path ) || ( is_dir( $path ) && str_replace( '\\', '/', (string) realpath( $path ) ) !== $real . '/' . $name ) ) {
			if ( ! @unlink( $path ) && ! @rmdir( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- a link inside a folder being cleared; wp_delete_file() would follow it on some systems.
				++$out['failed'];
			}
			continue;
		}
		if ( is_dir( $path ) ) {
			$inner = mankai_portal_storage_clean_remove_tree( $path );
			foreach ( $inner as $what => $count ) {
				$out[ $what ] += $count;
			}
			continue;
		}
		$bytes = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that went while the folder was being cleared.
		wp_delete_file( $path );
		clearstatcache( true, $path );
		if ( file_exists( $path ) ) {
			++$out['failed'];
		} else {
			++$out['files'];
			$out['bytes'] += $bytes;
		}
	}
	if ( ! $out['failed'] && ! @rmdir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the emptied folder itself.
		++$out['failed'];
	}
	return $out;
}

/**
 * Delete one left-behind folder, if every rule still holds.
 *
 * @param string $key lg:, lc:, lp: or lu: and a number.
 * @return array{key:string,name:string,files:int,bytes:int,gone:bool,reason:string} gone says something was
 *         removed; reason is '' when all of it went.
 */
function mankai_portal_storage_clean_delete_folder( $key ) {
	$folder = mankai_portal_storage_folder( $key );
	if ( ! $folder || 'left' !== (string) $folder['area'] ) {
		return mankai_portal_storage_clean_refusal( $key, 'not_listed' );
	}
	$name = mankai_portal_storage_folder_identity( $folder )['name'];
	$edge = time() - MANKAI_PORTAL_STORAGE_LEFT_AFTER;
	if ( max( (int) $folder['last_added'], (int) $folder['dir_mtime'] ) >= $edge ) {
		return mankai_portal_storage_clean_refusal( $key, 'recent', $name );
	}
	$owner = mankai_portal_storage_clean_owner_now( $key );
	if ( '' !== $owner ) {
		return mankai_portal_storage_clean_refusal( $key, $owner, $name );
	}
	$root = mankai_portal_storage_root();
	$rel  = '' !== $root ? mankai_portal_storage_clean_folder_rel( $key, $root ) : '';
	if ( '' === $rel || ! file_exists( $root . '/' . $rel ) ) {
		return mankai_portal_storage_clean_refusal( $key, 'not_found', $name );
	}
	$dir = mankai_portal_storage_clean_jail( $rel, $root );
	if ( '' === $dir ) {
		return mankai_portal_storage_clean_refusal( $key, 'unsafe', $name );
	}
	clearstatcache( true, $dir );
	if ( (int) @filemtime( $dir ) >= $edge ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that went since the line above.
		return mankai_portal_storage_clean_refusal( $key, 'recent', $name );
	}
	$gone = mankai_portal_storage_clean_remove_tree( $dir );
	// The index follows the disk: the folder's rows go, or are counted again if part of it stayed.
	$unit = substr( $key, 1, 1 ) . ':' . absint( substr( $key, 3 ) );
	if ( 'lu' === substr( $key, 0, 2 ) ) {
		if ( $gone['failed'] ) {
			mankai_portal_storage_index_mark_stale( $key );
		} else {
			mankai_portal_storage_index_delete_folder( $key );
		}
	} else {
		mankai_portal_storage_scan_unit( $unit, mankai_portal_storage_scan_state()['run'] );
	}
	clearstatcache( true, $dir );
	return array(
		'key'    => (string) $key,
		'name'   => (string) $name,
		'files'  => (int) $gone['files'],
		'bytes'  => (int) $gone['bytes'],
		'gone'   => $gone['files'] > 0 || ! is_dir( $dir ),
		'reason' => $gone['failed'] ? 'failed' : '',
	);
}

/**
 * Delete the copies the CRM can make again: watermark copies no gallery photo uses, or uploads that never
 * finished. Each file is checked again: still unused, or still a day old.
 *
 * @param string $key  s:watermarks or s:tmp.
 * @param string $kind copies or unfinished.
 * @return array{key:string,name:string,files:int,bytes:int,gone:bool,reason:string}
 */
function mankai_portal_storage_clean_delete_set( $key, $kind ) {
	$name = mankai_portal_storage_unowned_folder_words( $key, 0 )['name'];
	$root = mankai_portal_storage_root();
	$dirs = mankai_portal_storage_system_dirs();
	if ( '' === $root || ! isset( $dirs[ $key ] ) ) {
		return mankai_portal_storage_clean_refusal( $key, 'not_found', $name );
	}
	$used = array();
	if ( 'copies' === $kind ) {
		if ( ! function_exists( 'mankai_portal_get_gallery_images' ) || ! function_exists( 'mankai_portal_watermark_output_basename' ) ) {
			return mankai_portal_storage_clean_refusal( $key, 'cannot_tell', $name );
		}
		$used = mankai_portal_storage_watermark_names_in_use();
	}
	$rows = mankai_portal_storage_items(
		array(
			'folder_key' => $key,
			'flag'       => 'copies' === $kind ? 'unused' : '',
			'per_page'   => 200,
		)
	);
	$out  = array(
		'key'    => (string) $key,
		'name'   => (string) $name,
		'files'  => 0,
		'bytes'  => 0,
		'gone'   => false,
		'reason' => '',
	);
	$edge = time() - DAY_IN_SECONDS;
	foreach ( $rows['rows'] as $row ) {
		$file = mankai_portal_storage_clean_jail( $dirs[ $key ] . '/' . (string) $row['item_key'], $root, true );
		if ( '' === $file || isset( $used[ basename( $file ) ] ) || ( 'unfinished' === $kind && (int) @filemtime( $file ) >= $edge ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that went since it was listed.
			continue;
		}
		$bytes = (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
		wp_delete_file( $file );
		clearstatcache( true, $file );
		if ( file_exists( $file ) ) {
			$out['reason'] = 'failed';
			continue;
		}
		++$out['files'];
		$out['bytes'] += $bytes;
	}
	mankai_portal_storage_scan_unit( $key, mankai_portal_storage_scan_state()['run'] );
	$out['gone'] = $out['files'] > 0;
	if ( ! $out['files'] && '' === $out['reason'] ) {
		$out['reason'] = 'nothing';
	}
	return $out;
}

/**
 * What a deletion did, in a sentence.
 *
 * @param array<string,mixed> $out From mankai_portal_storage_clean_delete().
 * @return string
 */
function mankai_portal_storage_clean_message( array $out ) {
	if ( (int) $out['files'] <= 0 && (int) $out['folders'] <= 0 ) {
		return __( 'Nothing was removed.', 'mankai-crm' );
	}
	$files = mankai_portal_storage_count_words( (int) $out['files'], 'other' );
	$size  = mankai_studio_storage_format_bytes( (int) $out['bytes'] );
	if ( (int) $out['folders'] > 0 ) {
		/* translators: 1: number of folders, 2: number of files with the word ("12 files"), 3: a size, e.g. 20 MB */
		return sprintf( _n( 'Removed %1$s folder: %2$s, %3$s.', 'Removed %1$s folders: %2$s, %3$s.', (int) $out['folders'], 'mankai-crm' ), number_format_i18n( (int) $out['folders'] ), $files, $size );
	}
	/* translators: 1: number of files with the word ("12 files"), 2: a size, e.g. 20 MB */
	return sprintf( __( 'Removed %1$s, %2$s.', 'mankai-crm' ), $files, $size );
}

/**
 * Write one deletion to the activity log.
 *
 * @param array<string,mixed> $done One outcome with files removed.
 * @return void
 */
function mankai_portal_storage_clean_log( array $done ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	mankai_portal_log_activity(
		array(
			'type'        => 'files_cleaned_out',
			/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
			'title'       => sprintf( __( 'Cleaned out %1$s: %2$s, %3$s', 'mankai-crm' ), (string) $done['name'], mankai_portal_storage_count_words( (int) $done['files'], 'other' ), mankai_studio_storage_format_bytes( (int) $done['bytes'] ) ),
			/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
			'description' => sprintf( __( '%1$s was deleted from private storage: %2$s, %3$s.', 'mankai-crm' ), (string) $done['name'], mankai_portal_storage_count_words( (int) $done['files'], 'other' ), mankai_studio_storage_format_bytes( (int) $done['bytes'] ) ),
			'metadata'    => array(
				'folder_key' => (string) $done['key'],
				'files'      => (int) $done['files'],
				'bytes'      => (int) $done['bytes'],
				'partial'    => '' !== (string) $done['reason'],
			),
		)
	);
}
