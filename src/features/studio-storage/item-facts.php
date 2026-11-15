<?php
/**
 * Files: what the CRM knows about each stored thing besides what the disk holds.
 *
 * A stored thing is one photo or video with the smaller copies made from it, one print line, or one
 * message attachment (reader.php groups the files). Here it gets its own file name where the CRM
 * stored one, its pixels and length, and a flag only when something about it is off. The count
 * (index-rows.php) writes these into the index. Nothing here writes.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photo, video or file, from an extension.
 *
 * @param string $ext Extension without the dot, any case.
 * @return string photo|video|file
 */
function mankai_studio_storage_media_type( $ext ) {
	$ext = strtolower( (string) $ext );
	if ( in_array( $ext, array( 'mp4', 'm4v', 'mov', 'webm' ), true ) ) {
		return 'video';
	}
	if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'heic', 'heif', 'tif', 'tiff', 'bmp' ), true ) ) {
		return 'photo';
	}
	return 'file';
}

/**
 * A length in words: 0:25, 1:05, 1:02:10.
 *
 * @param int $ms Milliseconds.
 * @return string Empty when there is no length.
 */
function mankai_studio_storage_format_duration( $ms ) {
	$seconds = (int) round( max( 0, (int) $ms ) / 1000 );
	if ( $seconds < 1 ) {
		return '';
	}
	$hours   = intdiv( $seconds, 3600 );
	$minutes = intdiv( $seconds % 3600, 60 );
	$rest    = $seconds % 60;
	if ( $hours > 0 ) {
		return sprintf( '%d:%02d:%02d', $hours, $minutes, $rest );
	}
	return sprintf( '%d:%02d', $minutes, $rest );
}

/**
 * The name shown for an item that has no stored file name: "Photo 137", "Video 133", "Line 1" for a print order.
 *
 * @param string $kind gallery|print|orphan|conversation.
 * @param string $type photo|video|file.
 * @param string $key  The item's id (a blob or line number, or a file name).
 * @return string
 */
function mankai_studio_storage_item_fallback_name( $kind, $type, $key ) {
	if ( ! preg_match( '/^[1-9][0-9]*$/', (string) $key ) ) {
		return (string) $key;
	}
	if ( 'print' === $kind ) {
		/* translators: %s: the number of a line of a print order */
		return sprintf( __( 'Line %s', 'mankai-crm' ), $key );
	}
	if ( 'video' === $type ) {
		/* translators: %s: the video's number */
		return sprintf( __( 'Video %s', 'mankai-crm' ), $key );
	}
	if ( 'photo' === $type ) {
		/* translators: %s: the photo's number */
		return sprintf( __( 'Photo %s', 'mankai-crm' ), $key );
	}
	/* translators: %s: the file's number */
	return sprintf( __( 'File %s', 'mankai-crm' ), $key );
}

/**
 * "5184 × 3888" for a size in pixels, empty when either side is unknown.
 *
 * @param int $width  Pixels.
 * @param int $height Pixels.
 * @return string
 */
function mankai_studio_storage_format_pixels( $width, $height ) {
	$width  = (int) $width;
	$height = (int) $height;
	return ( $width > 0 && $height > 0 ) ? $width . ' × ' . $height : '';
}

/**
 * Pixels of an image file, read from its header only.
 *
 * @param string $path Absolute path.
 * @return array{0:int,1:int} Width and height, zeros when it is not an image.
 */
function mankai_studio_storage_image_pixels( $path ) {
	if ( '' === (string) $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		return array( 0, 0 );
	}
	$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $path ) : @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- only reached outside WordPress (unit tests).
	return is_array( $size ) ? array( (int) $size[0], (int) $size[1] ) : array( 0, 0 );
}

/**
 * What the CRM knows about a folder's items, looked up once per folder.
 *
 * @param string $kind gallery|print|orphan|conversation.
 * @param int    $id   Folder id.
 * @return array<string, mixed> Shape depends on the kind (see the three context functions); empty when unknown.
 */
function mankai_studio_storage_item_context( $kind, $id ) {
	$id = (int) $id;
	if ( 'print' === $kind ) {
		return mankai_studio_storage_print_context( $id );
	}
	if ( 'conversation' === $kind ) {
		return array(
			'names'        => mankai_studio_storage_conversation_names(),
			'conversation' => $id,
		);
	}
	return mankai_studio_storage_gallery_context( $id );
}

/**
 * File names, pixels and states of a gallery's blobs.
 *
 * @param int $gallery_id Gallery id.
 * @return array{names:array<int,string>,blobs:array<int,array<string,mixed>>,listed:bool} names by blob id (what the
 *         gallery lists), blob rows by id, and whether the gallery lists any blob at all.
 */
function mankai_studio_storage_gallery_context( $gallery_id ) {
	$ctx = array(
		'names'  => array(),
		'blobs'  => array(),
		'listed' => false,
	);
	if ( function_exists( 'mankai_portal_get_gallery_images' ) ) {
		foreach ( (array) mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
			$blob = is_array( $img ) ? (int) ( $img['blob_id'] ?? 0 ) : 0;
			if ( $blob > 0 ) {
				$ctx['listed']         = true;
				$ctx['names'][ $blob ] = (string) ( $img['filename'] ?? '' );
			}
		}
	}
	foreach ( mankai_studio_storage_blob_rows( $gallery_id ) as $row ) {
		$ctx['blobs'][ (int) $row['id'] ] = $row;
	}
	return $ctx;
}

/**
 * The blob rows of one gallery (pixels, kind, length and state of each stored photo or video).
 *
 * @param int $gallery_id Gallery id.
 * @return array<int,array<string,mixed>>
 */
function mankai_studio_storage_blob_rows( $gallery_id ) {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! function_exists( 'mankai_gallery_blobs_table_exists' ) || ! mankai_gallery_blobs_table_exists() ) {
		return array();
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gallery_id = %d', mankai_gallery_blobs_table(), (int) $gallery_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a read of the gallery's own table, once per folder on a staff page.
	return is_array( $rows ) ? $rows : array();
}

/**
 * The lines of a print order, by line number: the product, how many, and the name of the photo it was made from.
 *
 * @param int $order_id Print order (payment post) id.
 * @return array{lines:array<int,array{product:string,qty:int,file:string}>}
 */
function mankai_studio_storage_print_context( $order_id ) {
	$ctx = array( 'lines' => array() );
	if ( ! function_exists( 'get_post_meta' ) ) {
		return $ctx;
	}
	foreach ( (array) get_post_meta( (int) $order_id, 'mankai_print_order_items', true ) as $idx => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$line                  = (int) ( $item['print_line_id'] ?? ( $idx + 1 ) );
		$ctx['lines'][ $line ] = array(
			'product' => sanitize_text_field( (string) ( $item['product_name'] ?? '' ) ),
			'qty'     => max( 1, (int) ( $item['qty'] ?? 1 ) ),
			'file'    => mankai_studio_storage_print_source_name( $item ),
		);
	}
	return $ctx;
}

/**
 * The file name of the photo a print line was made from, when the CRM still has it.
 *
 * @param array<string,mixed> $item One print order line.
 * @return string Empty when unknown.
 */
function mankai_studio_storage_print_source_name( array $item ) {
	global $wpdb;
	$blob = (int) ( $item['blob_id'] ?? 0 );
	if ( $blob > 0 && isset( $wpdb ) && is_object( $wpdb ) && function_exists( 'mankai_gallery_images_table' ) ) {
		$name = $wpdb->get_var( $wpdb->prepare( 'SELECT filename FROM %i WHERE blob_id = %d LIMIT 1', mankai_gallery_images_table(), $blob ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a read of the gallery's own table, one line of an order.
		if ( is_string( $name ) && '' !== $name ) {
			return $name;
		}
	}
	$attachment = (int) ( $item['attachment_id'] ?? 0 );
	if ( $attachment > 0 && function_exists( 'get_post_meta' ) ) {
		$file = (string) get_post_meta( $attachment, '_wp_attached_file', true );
		if ( '' !== $file ) {
			return basename( $file );
		}
	}
	return '';
}

/**
 * The names senders gave the files of every conversation: stored path => original file name.
 *
 * One pair of queries for all conversations (each stored file's post carries its path and its name as post meta).
 *
 * @return array<string,string>
 */
function mankai_studio_storage_conversation_names() {
	static $names = null;
	if ( null !== $names ) {
		return $names;
	}
	$names = array();
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return $names;
	}
	$paths = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_mankai_conv_relpath' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of the conversation files' own meta for the whole page.
	$named = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_mankai_conv_original_name' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the same, for the names.
	$by_id = array();
	foreach ( (array) $named as $row ) {
		$by_id[ (int) $row['post_id'] ] = (string) $row['meta_value'];
	}
	foreach ( (array) $paths as $row ) {
		$name = $by_id[ (int) $row['post_id'] ] ?? '';
		if ( '' !== $name ) {
			$names[ (string) $row['meta_value'] ] = $name;
		}
	}
	return $names;
}

/**
 * The CRM's own facts about one item: its file name, what it is when the CRM says so (a print line's product),
 * its pixels and its length.
 *
 * @param string               $kind    gallery|print|orphan|conversation.
 * @param string               $key     Item id.
 * @param string               $primary Primary file, relative to the folder.
 * @param string               $type    photo|video|file.
 * @param array<string, mixed> $ctx     From mankai_studio_storage_item_context().
 * @param string               $dir     Absolute folder path.
 * @return array{name:string,what:string,w:int,h:int,ms:int}
 */
function mankai_studio_storage_item_facts( $kind, $key, $primary, $type, array $ctx, $dir = '' ) {
	$facts = array(
		'name' => '',
		'what' => '',
		'w'    => 0,
		'h'    => 0,
		'ms'   => 0,
	);
	$num   = ctype_digit( $key ) ? (int) $key : 0;
	if ( 'print' === $kind ) {
		$line          = $ctx['lines'][ $num ] ?? array();
		$facts['name'] = (string) ( $line['file'] ?? '' );
		if ( ! empty( $line['product'] ) ) {
			$facts['what'] = $line['product'] . ( (int) $line['qty'] > 1 ? ' × ' . (int) $line['qty'] : '' );
		}
		list( $facts['w'], $facts['h'] ) = mankai_studio_storage_image_pixels( '' === $dir ? '' : rtrim( $dir, '/' ) . '/' . $primary );
		return $facts;
	}
	if ( 'conversation' === $kind ) {
		$facts['name'] = (string) ( $ctx['names'][ 'conversations/' . (int) ( $ctx['conversation'] ?? 0 ) . '/' . $primary ] ?? '' );
		return $facts;
	}
	$facts['name'] = (string) ( $ctx['names'][ $num ] ?? '' );
	$blob          = $ctx['blobs'][ $num ] ?? array();
	$facts['w']    = (int) ( $blob['width'] ?? 0 );
	$facts['h']    = (int) ( $blob['height'] ?? 0 );
	if ( 'video' === $type ) {
		$facts['ms'] = (int) ( $blob['duration_ms'] ?? 0 );
	}
	return $facts;
}

/**
 * What is off about one item, as a word the Files index keeps (index-rows.php): no_print_file, original_missing,
 * pending (the upload never finished) or unlisted (stored, but the gallery no longer shows it). '' when nothing is.
 *
 * @param string               $kind  gallery|print|orphan|conversation.
 * @param array<string, mixed> $group The item (its stored label says whether the original is there).
 * @param string               $key   Item id.
 * @param array<string, mixed> $ctx   From mankai_studio_storage_item_context().
 * @return string
 */
function mankai_studio_storage_item_flag( $kind, array $group, $key, array $ctx ) {
	$stored = (string) ( $group['k'] ?? '' );
	if ( 'print' === $kind ) {
		return 'lab file' === $stored ? '' : 'no_print_file';
	}
	if ( 'gallery' !== $kind ) {
		return '';
	}
	if ( 'original' !== $stored ) {
		return 'original_missing';
	}
	$num  = ctype_digit( (string) $key ) ? (int) $key : 0;
	$blob = $ctx['blobs'][ $num ] ?? array();
	if ( $blob && 'ok' !== (string) ( $blob['status'] ?? 'ok' ) ) {
		return 'pending';
	}
	if ( ! empty( $ctx['listed'] ) && $num > 0 && ! isset( $ctx['names'][ $num ] ) ) {
		return 'unlisted';
	}
	return '';
}

/**
 * The words and the colour of each thing that can be off about an item, by its flag.
 *
 * @return array<string,array{text:string,tone:string}>
 */
function mankai_studio_storage_item_flag_notes() {
	return array(
		'no_print_file'    => array(
			'text' => __( 'No print file', 'mankai-crm' ),
			'tone' => 'danger',
		),
		'original_missing' => array(
			'text' => __( 'Original missing', 'mankai-crm' ),
			'tone' => 'danger',
		),
		'pending'          => array(
			'text' => __( 'Upload not finished', 'mankai-crm' ),
			'tone' => 'warning',
		),
		'unlisted'         => array(
			'text' => __( 'Not in the gallery', 'mankai-crm' ),
			'tone' => 'warning',
		),
	);
}
