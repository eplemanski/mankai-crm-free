<?php
/**
 * Files: the parts of the private disk that are not a gallery, a print order or a conversation, as rows for the
 * index (index-table.php): the uploads kept as media-library items ({ab}/{cd}/{id}/: form files, receipts,
 * session and client uploads, older gallery photos), the folders the CRM fills itself (watermark copies, a
 * backup, unfinished uploads) and anything else found there. With index-rows.php this covers every file under
 * the private root, so the index adds up to the disk.
 *
 * Nothing here writes to the disk or to the database.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The names in a folder, without the dots. Empty when it can't be read.
 *
 * @param string $dir Absolute folder.
 * @return string[]
 */
function mankai_portal_storage_list_dir( $dir ) {
	$names = is_dir( $dir ) ? @scandir( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable folder counts as empty.
	return is_array( $names ) ? array_values( array_diff( $names, array( '.', '..' ) ) ) : array();
}

/**
 * The two-letter folders of the private root that hold uploads.
 *
 * @return string[] Folder names.
 */
function mankai_portal_storage_upload_shards() {
	$root   = mankai_portal_storage_root();
	$shards = array();
	foreach ( '' === $root ? array() : mankai_portal_storage_list_dir( $root ) as $entry ) {
		if ( preg_match( '/^[0-9a-f]{2}$/', $entry ) && is_dir( $root . '/' . $entry ) ) {
			$shards[] = $entry;
		}
	}
	return $shards;
}

/**
 * The uploads in one two-letter folder: each upload whose media-library item still exists as one row, each
 * folder whose item is gone as a left-behind folder.
 *
 * @param string $shard The two-letter folder's name.
 * @return array{items:array<int,array<string,mixed>>,left:array<int,array{folder:array<string,mixed>,items:array<int,array<string,mixed>>}>}
 *         items carry area and folder_key (u:{what it is}); left folders are keyed lu:{id}.
 */
function mankai_portal_storage_read_upload_shard( $shard ) {
	$out  = array(
		'items' => array(),
		'left'  => array(),
	);
	$root = mankai_portal_storage_root();
	$dirs = '' === $root ? array() : mankai_portal_storage_upload_dirs( $root . '/' . $shard );
	if ( ! $dirs ) {
		return $out;
	}
	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_keys( $dirs ), false, true );
	}
	foreach ( $dirs as $id => $path ) {
		$prefix = substr( $path, strlen( $root ) + 1 ) . '/';
		$post   = function_exists( 'get_post' ) ? get_post( $id ) : null;
		if ( $post && 'attachment' === $post->post_type ) {
			$row = mankai_portal_storage_upload_row( $post, $path, $prefix );
			if ( $row ) {
				$out['items'][] = $row;
			}
			continue;
		}
		clearstatcache( true, $path );
		$out['left'][] = array(
			'folder' => array(
				'folder_key' => 'lu:' . $id,
				'area'       => 'left',
				'folder_id'  => $id,
				'dir_mtime'  => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder removed while it is being counted.
			),
			'items'  => mankai_portal_storage_read_plain_items( $path, $prefix ),
		);
	}
	return $out;
}

/**
 * The upload folders under one two-letter folder: number => absolute path.
 *
 * @param string $shard_dir Absolute path of the two-letter folder.
 * @return array<int,string>
 */
function mankai_portal_storage_upload_dirs( $shard_dir ) {
	$dirs = array();
	foreach ( mankai_portal_storage_list_dir( $shard_dir ) as $sub ) {
		if ( ! preg_match( '/^[0-9a-f]{2}$/', $sub ) || ! is_dir( $shard_dir . '/' . $sub ) ) {
			continue;
		}
		foreach ( mankai_portal_storage_list_dir( $shard_dir . '/' . $sub ) as $leaf ) {
			if ( mankai_studio_storage_is_integer_name( $leaf ) && is_dir( $shard_dir . '/' . $sub . '/' . $leaf ) ) {
				$dirs[ (int) $leaf ] = $shard_dir . '/' . $sub . '/' . $leaf;
			}
		}
	}
	return $dirs;
}

/**
 * One upload as an index row: the file that was uploaded, with the smaller sizes WordPress made of it.
 *
 * @param WP_Post $post   The media-library item.
 * @param string  $path   Its folder, absolute.
 * @param string  $prefix The folder's path from the private root, with a trailing slash.
 * @return array<string,mixed>|null Null when the folder holds no files.
 */
function mankai_portal_storage_upload_row( $post, $path, $prefix ) {
	$files = mankai_studio_storage_collect_files( $path, 'gallery' );
	if ( ! $files ) {
		return null;
	}
	$id       = (int) $post->ID;
	$meta     = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $id ) : array();
	$meta     = is_array( $meta ) ? $meta : array();
	$attached = function_exists( 'get_attached_file' ) ? basename( str_replace( '\\', '/', (string) get_attached_file( $id ) ) ) : '';
	$original = ! empty( $meta['original_image'] ) ? (string) $meta['original_image'] : $attached;
	$main     = $files[0];
	$thumb    = null;
	$bytes    = 0;
	foreach ( $files as $file ) {
		$bytes += (int) $file['bytes'];
		if ( (string) $file['n'] === $original || ( (string) $main['n'] !== $original && (int) $file['bytes'] > (int) $main['bytes'] ) ) {
			$main = $file;
		}
		$small = mankai_portal_storage_is_small_picture( (string) $file['n'], (int) $file['bytes'] );
		if ( $small && ( null === $thumb || preg_match( '/-150x150\.[a-z]+$/i', (string) $file['n'] ) ) ) {
			$thumb = $file;
		}
	}
	$name = mankai_portal_storage_upload_name( $id, (string) $main['n'], (string) $post->post_title );
	$kind = mankai_portal_storage_kind_for_name( $name );
	if ( 'other' === $kind ) {
		$kind = mankai_portal_storage_kind_for_mime( (string) $post->post_mime_type );
	}
	$what = sanitize_key( (string) get_post_meta( $id, '_mankai_private_media_context', true ) );
	// An item with no date of its own (a draft's zero date, or none at all) is dated by its file.
	$date = (string) $post->post_date_gmt;
	$time = ( '' !== $date && 0 !== strpos( $date, '0000' ) ) ? (int) strtotime( $date . ' UTC' ) : 0;
	return array(
		'area'           => 'upload',
		'folder_key'     => 'u:' . ( '' !== $what ? substr( $what, 0, 36 ) : 'other' ),
		'item_key'       => (string) $id,
		'name'           => $name,
		'kind'           => $kind,
		'ext'            => strtolower( (string) pathinfo( (string) $main['n'], PATHINFO_EXTENSION ) ),
		'bytes'          => $bytes,
		'orig_bytes'     => (int) $main['bytes'],
		'files'          => count( $files ),
		'width'          => (int) ( $meta['width'] ?? 0 ),
		'height'         => (int) ( $meta['height'] ?? 0 ),
		'client_user_id' => absint( get_post_meta( $id, '_mankai_private_media_owner', true ) ),
		'added_ts'       => $time > 0 ? $time : (int) $main['mtime'],
		'thumb_rel'      => ( $thumb && strlen( $prefix . $thumb['n'] ) <= 191 ) ? $prefix . $thumb['n'] : '',
	);
}

/**
 * The name an upload is shown by: the one its sender gave it, else the stored file's.
 *
 * @param int    $id     The media-library item.
 * @param string $stored The stored main file's name.
 * @param string $title  The item's title.
 * @return string
 */
function mankai_portal_storage_upload_name( $id, $stored, $title ) {
	foreach ( array( '_mankai_fu_original_name', '_mankai_conv_original_name' ) as $key ) {
		$given = (string) get_post_meta( $id, $key, true );
		if ( '' !== $given ) {
			return $given;
		}
	}
	return '' !== $stored ? basename( $stored ) : $title;
}

/**
 * Photo, video, document or other, from a mime type (for an upload whose name says nothing).
 *
 * @param string $mime Mime type.
 * @return string
 */
function mankai_portal_storage_kind_for_mime( $mime ) {
	$mime = strtolower( (string) $mime );
	if ( 0 === strpos( $mime, 'image/' ) ) {
		return 'photo';
	}
	if ( 0 === strpos( $mime, 'video/' ) ) {
		return 'video';
	}
	return ( 'application/pdf' === $mime || 0 === strpos( $mime, 'text/' ) ) ? 'document' : 'other';
}

/**
 * The folders the CRM itself fills under the private root, by the key the index gives each.
 *
 * @return array<string,string> Folder key => path from the private root.
 */
function mankai_portal_storage_system_dirs() {
	return array(
		's:watermarks' => 'gallery-watermarks',
		's:backups'    => 'legacy-action-items',
		's:tmp'        => 'galleries/.tmp',
	);
}

/**
 * One of the CRM's own folders as the index stores it. A watermark copy that no gallery photo uses any more is
 * flagged unused.
 *
 * @param string $key s:watermarks, s:backups or s:tmp.
 * @return array{folder:array<string,mixed>,items:array<int,array<string,mixed>>}|null Null for an unknown key.
 */
function mankai_portal_storage_read_system_folder( $key ) {
	$dirs = mankai_portal_storage_system_dirs();
	$root = mankai_portal_storage_root();
	if ( ! isset( $dirs[ $key ] ) || '' === $root ) {
		return null;
	}
	$path  = $root . '/' . $dirs[ $key ];
	$items = is_dir( $path ) ? mankai_portal_storage_read_plain_items( $path, $dirs[ $key ] . '/' ) : array();
	if ( 's:watermarks' === $key && $items ) {
		$used = mankai_portal_storage_watermark_names_in_use();
		foreach ( $items as $i => $item ) {
			$items[ $i ]['flag'] = isset( $used[ (string) $item['name'] ] ) ? '' : 'unused';
		}
	}
	clearstatcache( true, $path );
	return array(
		'folder' => array(
			'folder_key' => $key,
			'area'       => 'system',
			'dir_mtime'  => is_dir( $path ) ? (int) @filemtime( $path ) : 0, // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder removed while it is being counted.
		),
		'items'  => $items,
	);
}

/**
 * The file names of the watermark copies that a gallery photo still maps to (the cache keeps one per photo
 * that came from the media library, under a current name and an older one).
 *
 * @return array<string,bool> File name => true.
 */
function mankai_portal_storage_watermark_names_in_use() {
	$names = array();
	if ( ! function_exists( 'get_posts' ) || ! function_exists( 'mankai_portal_get_gallery_images' ) || ! function_exists( 'mankai_portal_watermark_output_basename' ) ) {
		return $names;
	}
	$galleries = get_posts(
		array(
			'post_type'      => defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( (array) $galleries as $gallery_id ) {
		foreach ( (array) mankai_portal_get_gallery_images( $gallery_id ) as $image ) {
			$attachment = is_array( $image ) ? absint( $image['attachment_id'] ?? 0 ) : 0;
			if ( ! $attachment ) {
				continue;
			}
			foreach ( array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ) as $ext ) {
				$names[ mankai_portal_watermark_output_basename( $gallery_id, $attachment, $ext ) ] = true;
				$names[ 'g' . (int) $gallery_id . '-a' . $attachment . '-wm.' . $ext ]              = true;
			}
		}
	}
	return $names;
}

/**
 * Everything under the private root that belongs to none of the folders above: a file dropped in by hand, a
 * folder the CRM does not know. Counted so the index adds up to the disk.
 *
 * @return array{folder:array<string,mixed>,items:array<int,array<string,mixed>>}
 */
function mankai_portal_storage_read_strays() {
	$root  = mankai_portal_storage_root();
	$items = array();
	foreach ( '' === $root ? array() : mankai_portal_storage_list_dir( $root ) as $entry ) {
		$path = $root . '/' . $entry;
		if ( in_array( $entry, array( 'gallery-watermarks', 'legacy-action-items' ), true ) ) {
			continue;
		}
		$numbered = in_array( $entry, array( 'galleries', 'print-orders', 'conversations' ), true );
		$shard    = (bool) preg_match( '/^[0-9a-f]{2}$/', $entry );
		if ( ! is_dir( $path ) || ( ! $numbered && ! $shard ) ) {
			$items = array_merge( $items, mankai_portal_storage_stray_rows( $path, $entry ) );
			continue;
		}
		$items = array_merge( $items, mankai_portal_storage_strays_inside( $path, $entry, $numbered ) );
	}
	return array(
		'folder' => array(
			'folder_key' => 's:other',
			'area'       => 'system',
		),
		'items'  => $items,
	);
}

/**
 * The strays inside one of the folders the index reads by its own rules: whatever is not a numbered folder in
 * galleries, print-orders or conversations, and whatever is not {cd}/{id}/ in a two-letter folder.
 *
 * @param string $path     Absolute path of the folder.
 * @param string $entry    Its name under the private root.
 * @param bool   $numbered True for galleries, print-orders and conversations; false for a two-letter folder.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_storage_strays_inside( $path, $entry, $numbered ) {
	$items = array();
	foreach ( mankai_portal_storage_list_dir( $path ) as $child ) {
		$child_path = $path . '/' . $child;
		$expected   = $numbered
			? ( ( mankai_studio_storage_is_integer_name( $child ) && is_dir( $child_path ) ) || ( 'galleries' === $entry && '.tmp' === $child ) )
			: ( preg_match( '/^[0-9a-f]{2}$/', $child ) && is_dir( $child_path ) );
		if ( ! $expected ) {
			$items = array_merge( $items, mankai_portal_storage_stray_rows( $child_path, $entry . '/' . $child ) );
			continue;
		}
		if ( $numbered ) {
			continue;
		}
		foreach ( mankai_portal_storage_list_dir( $child_path ) as $leaf ) {
			if ( ! mankai_studio_storage_is_integer_name( $leaf ) || ! is_dir( $child_path . '/' . $leaf ) ) {
				$items = array_merge( $items, mankai_portal_storage_stray_rows( $child_path . '/' . $leaf, $entry . '/' . $child . '/' . $leaf ) );
			}
		}
	}
	return $items;
}

/**
 * A stray file, or every file under a stray folder, as index rows keyed by their path from the private root.
 *
 * @param string $path Absolute path of the file or folder.
 * @param string $rel  Its path from the private root.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_storage_stray_rows( $path, $rel ) {
	if ( is_dir( $path ) ) {
		$rows = mankai_portal_storage_read_plain_items( $path, $rel . '/' );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['item_key'] = $rel . '/' . $row['item_key'];
		}
		return $rows;
	}
	if ( ! is_file( $path ) || in_array( basename( $path ), array( '.htaccess', 'index.php', 'README.txt' ), true ) ) {
		return array();
	}
	$bytes = (int) filesize( $path );
	return array(
		array(
			'item_key'   => $rel,
			'name'       => basename( $rel ),
			'kind'       => mankai_portal_storage_kind_for_name( $rel ),
			'ext'        => strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ),
			'bytes'      => $bytes,
			'orig_bytes' => $bytes,
			'files'      => 1,
			'added_ts'   => (int) filemtime( $path ),
		),
	);
}
