<?php
/**
 * Files: turning what is on the private disk into rows for the index (index-table.php).
 *
 * One folder at a time: a gallery, a print order or a conversation becomes its items (a photo or video with
 * the smaller copies made from it, a print line, a message file), each with the name, kind, pixels, length,
 * size and date the storage page already works out (reader.php, item-facts.php). A folder whose record is gone
 * becomes a left-behind folder. Uploads kept as media-library items, the watermark copies and anything else
 * found under the private folder are read here too, so the index adds up to the whole disk.
 *
 * Nothing here writes to the disk or to the database.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The biggest small picture the index offers as a thumbnail (a gallery thumbnail is about 6 KB). */
if ( ! defined( 'MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES' ) ) {
	define( 'MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES', 61440 );
}

/**
 * The private folder everything is counted under, or '' when the site has none.
 *
 * @return string Normalized, no trailing slash.
 */
function mankai_portal_storage_root() {
	$root = function_exists( 'mankai_private_media_storage_root' ) ? (string) mankai_private_media_storage_root() : '';
	$root = '' !== $root ? rtrim( wp_normalize_path( $root ), '/' ) : '';
	return ( '' !== $root && is_dir( $root ) ) ? $root : '';
}

/**
 * Photo, video, document or other, from a file name's extension.
 *
 * @param string $name File name or extension.
 * @return string photo|video|document|other
 */
function mankai_portal_storage_kind_for_name( $name ) {
	$name = strtolower( (string) $name );
	$ext  = false !== strpos( $name, '.' ) ? (string) pathinfo( $name, PATHINFO_EXTENSION ) : $name;
	$type = mankai_studio_storage_media_type( $ext );
	if ( 'file' !== $type ) {
		return $type;
	}
	return in_array( $ext, array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'rtf', 'ppt', 'pptx', 'odt', 'ods', 'pages', 'numbers', 'key' ), true ) ? 'document' : 'other';
}

/**
 * Whether a file can be a row's small picture: a browser image, small enough to travel in a batch.
 *
 * @param string $name  File name.
 * @param int    $bytes Its size.
 * @return bool
 */
function mankai_portal_storage_is_small_picture( $name, $bytes ) {
	return mankai_studio_storage_is_preview_ext( (string) $name ) && (int) $bytes > 0 && (int) $bytes <= MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES;
}

/**
 * Who a conversation's folder belongs to now. Only a conversation with no row at all has left its files behind:
 * one merged into another still shows them in that thread, and one deleted softly can still be read.
 *
 * @param int $id The folder's number.
 * @return array{state:string,id:int} state is live|merged|deleted|gone|unknown (the table can't be read: never
 *         called gone); id is the conversation that owns the files (the merge target for merged).
 */
function mankai_portal_storage_conversation_owner( $id ) {
	global $wpdb;
	$id      = absint( $id );
	$unknown = array(
		'state' => 'unknown',
		'id'    => $id,
	);
	if ( ! $id || ! function_exists( 'mankai_conv_table' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $unknown;
	}
	$owner = $id;
	for ( $hop = 0; $hop < 5; $hop++ ) {
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, merged_into_conversation_id, deleted_at FROM %i WHERE id = %d', mankai_conv_table(), $owner ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one row of the conversations table, while counting files.
		if ( null !== $row && ! is_array( $row ) ) {
			return $unknown;
		}
		if ( ! $row ) {
			return '' !== (string) $wpdb->last_error ? $unknown : array(
				'state' => 'gone',
				'id'    => $id,
			);
		}
		$target = absint( $row['merged_into_conversation_id'] ?? 0 );
		if ( $target && $target !== $owner ) {
			$owner = $target;
			continue;
		}
		$state = $owner !== $id ? 'merged' : ( empty( $row['deleted_at'] ) ? 'live' : 'deleted' );
		return array(
			'state' => $state,
			'id'    => $owner,
		);
	}
	return $unknown;
}

/**
 * The client a folder belongs to, as the index keeps it for filters.
 *
 * @param string $area gallery|print|message.
 * @param int    $id   Gallery, print order or conversation number.
 * @return int User id, 0 when nobody.
 */
function mankai_portal_storage_folder_client_id( $area, $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return 0;
	}
	if ( 'message' === $area ) {
		$people = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $id, 'client' ) : array();
		return ( is_array( $people ) && $people ) ? absint( $people[0]['user_id'] ?? 0 ) : 0;
	}
	return function_exists( 'get_post_meta' ) ? absint( get_post_meta( $id, 'mankai_client_user_id', true ) ) : 0;
}

/**
 * Where one numbered folder of a storage root belongs: the area, the folder's key and who owns it.
 *
 * @param string $root_name galleries|print-orders|conversations.
 * @param int    $id        The folder's number.
 * @return array{area:string,folder_key:string,folder_id:int,kind:string} kind is what reader.php calls it.
 */
function mankai_portal_storage_classify_folder( $root_name, $id ) {
	$id = absint( $id );
	if ( 'print-orders' === $root_name ) {
		$live = mankai_studio_storage_is_print_order_post( $id );
		return array(
			'area'       => $live ? 'print' : 'left',
			'folder_key' => ( $live ? 'p:' : 'lp:' ) . $id,
			'folder_id'  => $id,
			'kind'       => 'print',
		);
	}
	if ( 'conversations' === $root_name ) {
		$owner = mankai_portal_storage_conversation_owner( $id );
		$gone  = 'gone' === $owner['state'];
		return array(
			'area'       => $gone ? 'left' : 'message',
			'folder_key' => ( $gone ? 'lc:' : 'c:' ) . $id,
			'folder_id'  => (int) $owner['id'],
			'kind'       => 'conversation',
		);
	}
	$live = mankai_studio_storage_is_gallery_post( $id );
	return array(
		'area'       => $live ? 'gallery' : 'left',
		'folder_key' => ( $live ? 'g:' : 'lg:' ) . $id,
		'folder_id'  => $id,
		'kind'       => $live ? 'gallery' : 'orphan',
	);
}

/**
 * One numbered folder of a storage root as the index stores it: the folder and its items.
 *
 * @param string $root_name galleries|print-orders|conversations.
 * @param int    $id        The folder's number.
 * @param string $path      Its absolute path.
 * @return array{folder:array<string,mixed>,items:array<int,array<string,mixed>>}
 */
function mankai_portal_storage_read_folder( $root_name, $id, $path ) {
	$path  = rtrim( wp_normalize_path( (string) $path ), '/' );
	$where = mankai_portal_storage_classify_folder( $root_name, $id );
	$owned = 'left' !== $where['area'];
	// A conversation's files keep the names their senders gave them even after it is deleted, so they are read as
	// a conversation's either way.
	$kind   = ( ! $owned && 'print' === $where['kind'] ) ? 'orphan' : $where['kind'];
	$client = $owned ? mankai_portal_storage_folder_client_id( $where['area'], $where['folder_id'] ) : 0;
	$items  = mankai_portal_storage_read_grouped_items( $kind, (int) $id, $path, $client );
	clearstatcache( true, $path );
	return array(
		'folder' => array(
			'folder_key'     => $where['folder_key'],
			'area'           => $where['area'],
			'folder_id'      => $where['folder_id'],
			'client_user_id' => $client,
			'dir_mtime'      => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder removed while it is being counted.
		),
		'items'  => $items,
	);
}

/**
 * The items of one folder: its files grouped as the storage page groups them (a photo with its smaller copies,
 * a print line, a single file), each with what the CRM knows about it.
 *
 * @param string $kind   gallery|print|conversation|orphan (reader.php's names).
 * @param int    $id     The folder's number.
 * @param string $path   Its absolute path.
 * @param int    $client The client the folder belongs to.
 * @return array<int,array<string,mixed>> Item rows without area, folder_key and seen_run.
 */
function mankai_portal_storage_read_grouped_items( $kind, $id, $path, $client ) {
	$files = mankai_studio_storage_collect_files( $path, 'conversation' === $kind ? 'conversation' : 'gallery' );
	if ( ! $files ) {
		return array();
	}
	$root   = mankai_portal_storage_root();
	$prefix = ( '' !== $root && 0 === strpos( $path, $root . '/' ) ) ? substr( $path, strlen( $root ) + 1 ) . '/' : '';
	$sizes  = array();
	foreach ( $files as $file ) {
		$sizes[ (string) $file['n'] ] = (int) $file['bytes'];
	}
	$ctx  = mankai_studio_storage_item_context( $kind, $id );
	$rows = array();
	foreach ( mankai_studio_storage_group_items( $files ) as $group ) {
		$rows[] = mankai_portal_storage_group_row( $kind, $group, $ctx, $path, $prefix, $sizes, $client );
	}
	return $rows;
}

/**
 * One grouped item as an index row.
 *
 * @param string              $kind   gallery|print|conversation|orphan.
 * @param array<string,mixed> $group  From mankai_studio_storage_group_items().
 * @param array<string,mixed> $ctx    From mankai_studio_storage_item_context().
 * @param string              $path   The folder's absolute path.
 * @param string              $prefix The folder's path from the private root, with a trailing slash ('' when unknown).
 * @param array<string,int>   $sizes  Size of every file of the folder, by its path inside the folder.
 * @param int                 $client The client the folder belongs to.
 * @return array<string,mixed>
 */
function mankai_portal_storage_group_row( $kind, array $group, array $ctx, $path, $prefix, array $sizes, $client ) {
	$key     = (string) ( $group['id'] ?? '' );
	$primary = (string) ( $group['n'] ?? '' );
	$ext     = strtolower( (string) pathinfo( $primary, PATHINFO_EXTENSION ) );
	$type    = mankai_studio_storage_media_type( $ext );
	$facts   = mankai_studio_storage_item_facts( $kind, $key, $primary, $type, $ctx, $path );
	$name    = '' !== $facts['name'] ? $facts['name'] : mankai_studio_storage_item_fallback_name( $kind, $type, $key );
	$thumb   = '';
	if ( '' !== $prefix ) {
		$small = mankai_portal_storage_group_small_picture( $group, $sizes );
		$thumb = '' !== $small ? $prefix . $small : '';
	}
	return array(
		'item_key'       => $key,
		'name'           => $name,
		// A print line is a picture whatever its product is called; anything else is what its own name says.
		'kind'           => 'file' !== $type ? $type : mankai_portal_storage_kind_for_name( false !== strpos( $name, '.' ) ? $name : $primary ),
		'ext'            => $ext,
		'bytes'          => (int) ( $group['groupBytes'] ?? 0 ),
		'orig_bytes'     => (int) ( $group['bytes'] ?? 0 ),
		'files'          => 1 + count( (array) ( $group['children'] ?? array() ) ),
		'width'          => (int) $facts['w'],
		'height'         => (int) $facts['h'],
		'duration_ms'    => (int) $facts['ms'],
		'client_user_id' => (int) $client,
		'added_ts'       => (int) ( $group['ts'] ?? 0 ),
		'flag'           => mankai_studio_storage_item_flag( $kind, $group, $key, $ctx ),
		'thumb_rel'      => strlen( $thumb ) <= 191 ? $thumb : '',
	);
}

/**
 * The small picture of a grouped item: its thumbnail or order card, else the item itself when it is a small image.
 *
 * @param array<string,mixed> $group From mankai_studio_storage_group_items().
 * @param array<string,int>   $sizes Size of every file of the folder, by its path inside the folder.
 * @return string Path inside the folder, '' when the item has no small picture.
 */
function mankai_portal_storage_group_small_picture( array $group, array $sizes ) {
	$wanted = array( 'thumb', 'order card', 'poster' );
	foreach ( $wanted as $want ) {
		foreach ( (array) ( $group['children'] ?? array() ) as $child ) {
			$rel = (string) ( $child['n'] ?? '' );
			if ( (string) ( $child['k'] ?? '' ) === $want && mankai_portal_storage_is_small_picture( $rel, (int) ( $child['bytes'] ?? 0 ) ) ) {
				return $rel;
			}
		}
	}
	$primary = (string) ( $group['n'] ?? '' );
	return mankai_portal_storage_is_small_picture( $primary, (int) ( $sizes[ $primary ] ?? 0 ) ) ? $primary : '';
}

/**
 * Every file under a folder as an item of its own: for folders that are not a gallery, an order or a
 * conversation (left-behind uploads, the watermark copies, backups, strays).
 *
 * @param string $dir    Absolute folder.
 * @param string $prefix The folder's path from the private root, with a trailing slash.
 * @param string $flag   A flag for every row ('' for none).
 * @return array<int,array<string,mixed>> Item rows without area, folder_key and seen_run.
 */
function mankai_portal_storage_read_plain_items( $dir, $prefix, $flag = '' ) {
	$rows = array();
	foreach ( mankai_studio_storage_collect_files( $dir, 'gallery' ) as $file ) {
		$rel    = (string) $file['n'];
		$bytes  = (int) $file['bytes'];
		$thumb  = mankai_portal_storage_is_small_picture( $rel, $bytes ) ? $prefix . $rel : '';
		$rows[] = array(
			'item_key'   => $rel,
			'name'       => basename( $rel ),
			'kind'       => mankai_portal_storage_kind_for_name( $rel ),
			'ext'        => strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ),
			'bytes'      => $bytes,
			'orig_bytes' => $bytes,
			'files'      => 1,
			'added_ts'   => (int) $file['mtime'],
			'flag'       => (string) $flag,
			'thumb_rel'  => strlen( $thumb ) <= 191 ? $thumb : '',
		);
	}
	return $rows;
}
