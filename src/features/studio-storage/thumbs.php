<?php
/**
 * Files: the small pictures of a screenful of rows, in one request.
 *
 * Each picture used to be its own request to admin-ajax.php, and each of those starts WordPress: fourteen
 * thumbnails took 7 to 38 seconds on the test site, one after the other, and some never came. A page now asks
 * once for the rows it shows (up to 60 a request) and gets their small pictures back as data URIs.
 *
 * What may be sent: only the small picture the index recorded for a row (index-rows.php: a gallery thumbnail,
 * an order card, the 150 px copy of an upload, or the file itself when it is a small image). The path never
 * comes from the request, and it is checked again here: inside the private folder after links are resolved,
 * a browser image, no bigger than MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES. Staff only. Nothing here writes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How many pictures one request may ask for. */
if ( ! defined( 'MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST' ) ) {
	define( 'MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST', 60 );
}

/** A picture with a side shorter than this many pixels is no preview of anything (a 1 x 1 test image is a dot). */
if ( ! defined( 'MANKAI_PORTAL_STORAGE_THUMB_MIN_SIDE' ) ) {
	define( 'MANKAI_PORTAL_STORAGE_THUMB_MIN_SIDE', 24 );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_portal_storage_thumbs', 'mankai_portal_storage_ajax_thumbs' );
}

/**
 * Whether a row of the index has a small picture worth showing: one was recorded, and the file is not so
 * small that its picture would be a blot of one colour. A row without one shows its kind's icon.
 *
 * @param array<string,mixed> $item An index row (thumb_rel, width, height).
 * @return bool
 */
function mankai_portal_storage_has_preview( array $item ) {
	if ( '' === (string) ( $item['thumb_rel'] ?? '' ) ) {
		return false;
	}
	$width  = (int) ( $item['width'] ?? 0 );
	$height = (int) ( $item['height'] ?? 0 );
	return ! ( $width > 0 && $height > 0 && min( $width, $height ) < MANKAI_PORTAL_STORAGE_THUMB_MIN_SIDE );
}

/**
 * The image type a small picture is sent as, from its extension. '' for anything a browser can't show.
 *
 * @param string $path File path or name.
 * @return string
 */
function mankai_portal_storage_thumb_mime( $path ) {
	$mimes = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
	);
	return $mimes[ strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) ) ] ?? '';
}

/**
 * The file behind a row's small picture, or '' when the row has none or the path is not safely inside the
 * private folder.
 *
 * @param string $thumb_rel The row's thumb_rel: a path from the private root.
 * @param string $root      The private root (mankai_portal_storage_root()).
 * @return string Absolute path.
 */
function mankai_portal_storage_thumb_path( $thumb_rel, $root ) {
	$rel  = (string) $thumb_rel;
	$root = rtrim( str_replace( '\\', '/', (string) $root ), '/' );
	if ( '' === $rel || '' === $root || '/' === $rel[0] || preg_match( '#(^|/)\.\.(/|$)|[\\\\:\0]#', $rel ) || '' === mankai_portal_storage_thumb_mime( $rel ) ) {
		return '';
	}
	$real_root = realpath( $root );
	$real      = realpath( $root . '/' . $rel );
	if ( false === $real_root || false === $real || ! is_file( $real ) ) {
		return '';
	}
	$real_root = rtrim( str_replace( '\\', '/', $real_root ), '/' );
	$real      = str_replace( '\\', '/', $real );
	if ( 0 !== strpos( $real, $real_root . '/' ) || '' === mankai_portal_storage_thumb_mime( $real ) ) {
		return '';
	}
	$bytes = (int) filesize( $real );
	return ( $bytes > 0 && $bytes <= MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES ) ? $real : '';
}

/**
 * A small picture as a data URI.
 *
 * @param string $path Absolute path from mankai_portal_storage_thumb_path().
 * @return string '' when it can't be read.
 */
function mankai_portal_storage_thumb_data_uri( $path ) {
	$mime = mankai_portal_storage_thumb_mime( $path );
	if ( '' === (string) $path || '' === $mime ) {
		return '';
	}
	$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small picture on the local disk, read whole.
	return false === $bytes ? '' : 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the picture's own bytes in a data URI, not obfuscation.
}

/**
 * The small pictures of some rows of the index.
 *
 * @param int[] $ids Index row ids (the id of mankai_portal_storage_items() rows).
 * @return array<int,string> Row id => data URI. Rows with no small picture, or one that is refused, are left out.
 */
function mankai_portal_storage_thumbs_for( array $ids ) {
	global $wpdb;
	$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST );
	$out = array();
	if ( ! $ids || ! mankai_portal_storage_index_ready() ) {
		return $out;
	}
	$root = mankai_portal_storage_root();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, thumb_rel, width, height FROM %i WHERE thumb_rel <> '' AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( mankai_portal_storage_items_table() ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- the index's own table; the list is placeholders.
	foreach ( (array) $rows as $row ) {
		if ( ! mankai_portal_storage_has_preview( $row ) ) {
			continue;
		}
		$uri = mankai_portal_storage_thumb_data_uri( mankai_portal_storage_thumb_path( (string) $row['thumb_rel'], $root ) );
		if ( '' !== $uri ) {
			$out[ (int) $row['id'] ] = $uri;
		}
	}
	return $out;
}

/**
 * AJAX: the small pictures of the rows a page shows, as { row id: data URI }.
 *
 * @return void
 */
function mankai_portal_storage_ajax_thumbs() {
	check_ajax_referer( 'mankai_portal_storage', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
	wp_send_json_success( array( 'thumbs' => (object) mankai_portal_storage_thumbs_for( $ids ) ) );
}
