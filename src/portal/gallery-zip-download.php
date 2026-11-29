<?php
/**
 * Download all for a delivered gallery: the gallery page's Download all button (gallery-page-parts.php)
 * links here (?cp_deliv_zip=<gallery>), and the photos stream to the browser as one ZIP, or in parts past
 * 2 GB. The parameter keeps its old name so links already sent keep working; the client's Galleries page
 * (dashboard-home.php) lists every gallery.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A photo's name inside the client's ZIP: the name it was uploaded with (new uploads are stored
 * as original.jpg on disk), made unique within the ZIP.
 *
 * @param array<string,mixed> $img   Gallery image row.
 * @param string              $path  File on disk.
 * @param array<string,bool>  $taken Names already in the ZIP, lowercased (updated).
 * @return string
 */
function mankai_portal_gallery_zip_name( $img, $path, array &$taken ) {
	$name = sanitize_file_name( (string) ( is_array( $img ) ? ( $img['filename'] ?? '' ) : '' ) );
	if ( '' === $name ) {
		$name = basename( (string) $path );
	}
	$base = pathinfo( $name, PATHINFO_FILENAME );
	$ext  = pathinfo( $name, PATHINFO_EXTENSION );
	for ( $n = 2; isset( $taken[ strtolower( $name ) ] ); $n++ ) {
		$name = $base . '-' . $n . ( '' !== $ext ? '.' . $ext : '' );
	}
	$taken[ strtolower( $name ) ] = true;
	return $name;
}

// ── ZIP download handler (fires on init for logged-in users) ──────────────────
add_action( 'init', 'mankai_portal_maybe_handle_gallery_zip_download', 5 );
add_action( 'mankai_portal_webhook_cron', 'mankai_portal_gallery_zip_sweep' );

/**
 * The client's "Download all": their delivered gallery's photos as one ZIP, or one part of it when
 * it is bigger than 2 GB (?part=N), streamed straight to the browser (galleries/zip-stream.php).
 * Only the gallery's own client, only once delivered, and never after its closing date. Videos are
 * downloaded one at a time, never in the ZIP.
 *
 * @return void Streams the ZIP and ends the request, or does nothing without ?cp_deliv_zip.
 */
function mankai_portal_maybe_handle_gallery_zip_download() {
	if ( empty( $_GET['cp_deliv_zip'] ) ) {
		return;
	}

	$gallery_id = absint( $_GET['cp_deliv_zip'] );
	$nonce      = sanitize_text_field( wp_unslash( $_GET['_nonce'] ?? '' ) );

	if ( ! is_user_logged_in() ) {
		wp_die( esc_html__( 'Please log in to download your photos.', 'mankai-crm' ), esc_html__( 'Login required', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	if ( ! wp_verify_nonce( $nonce, 'mankai_deliv_zip_' . $gallery_id ) ) {
		wp_die( esc_html__( 'This link is invalid or has expired. Please refresh the page and try again.', 'mankai-crm' ), esc_html__( 'Security error', 'mankai-crm' ), array( 'response' => 403 ) );
	}

	// Confirm this gallery belongs to the current user.
	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		wp_die( esc_html__( 'We couldn’t find this gallery.', 'mankai-crm' ), esc_html__( 'Not found', 'mankai-crm' ), array( 'response' => 404 ) );
	}
	$user_id         = get_current_user_id();
	$gallery_user_id = absint( $gallery['client_user_id'] );

	if ( function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id ) ) {
		wp_die(
			function_exists( 'mankai_portal_gallery_staff_view_only_message' )
				? esc_html( mankai_portal_gallery_staff_view_only_message() )
				: esc_html__( 'Preview is view-only. Only the client can do that.', 'mankai-crm' ),
			esc_html__( 'View only', 'mankai-crm' ),
			array( 'response' => 403 )
		);
	}
	if ( $gallery_user_id !== $user_id ) {
		wp_die( esc_html__( 'You don’t have access to this gallery.', 'mankai-crm' ), esc_html__( 'Access denied', 'mankai-crm' ), array( 'response' => 403 ) );
	}

	if ( 'delivered' !== $gallery['gallery_status'] ) {
		wp_die( esc_html__( 'These files aren’t available for download yet.', 'mankai-crm' ), esc_html__( 'Not available', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	// Past the end of its last day (site time, galleries/expiry.php): no downloads, in either expired mode.
	if ( mankai_portal_gallery_is_expired( $gallery ) ) {
		$label = mankai_portal_gallery_expiry_label( (string) $gallery['expiry_date'], true ); // '' when the saved date couldn't be read.
		$text  = '' !== $label
			/* translators: %s: the gallery's last day, e.g. "October 28, 2026" */
			? sprintf( __( 'This gallery closed after %s, so its photos can’t be downloaded any more. Ask your photographer if you need more time.', 'mankai-crm' ), $label )
			: __( 'This gallery has closed, so its photos can’t be downloaded any more. Ask your photographer if you need more time.', 'mankai-crm' );
		wp_die( esc_html( $text ), esc_html__( 'Gallery closed', 'mankai-crm' ), array( 'response' => 403 ) );
	}

	$parts = mankai_portal_gallery_zip_parts( $gallery_id, mankai_portal_get_gallery_images( $gallery_id ) );
	if ( ! $parts ) {
		wp_die( esc_html__( 'No files could be added to the ZIP. Please try downloading individually.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 500 ) );
	}
	$part = max( 1, absint( $_GET['part'] ?? 1 ) );
	if ( $part > count( $parts ) ) {
		wp_die( esc_html__( 'This part of the download isn’t there any more. Refresh the page and try again.', 'mankai-crm' ), esc_html__( 'Not found', 'mankai-crm' ), array( 'response' => 404 ) );
	}
	mankai_gallery_zip_send( $parts[ $part - 1 ], mankai_portal_gallery_zip_filename( $gallery, $part, count( $parts ) ) );
	exit;
}

/**
 * The name a Download all is saved as: the gallery's title, and which part when there are several.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param int                 $part    Part number (from 1).
 * @param int                 $parts   How many parts.
 * @return string
 */
function mankai_portal_gallery_zip_filename( $gallery, $part, $parts ) {
	$title = sanitize_file_name( '' !== (string) ( $gallery['post_title'] ?? '' ) ? (string) $gallery['post_title'] : 'gallery-' . absint( $gallery['ID'] ?? 0 ) );
	return $title . ( $parts > 1 ? '-part-' . (int) $part . '-of-' . (int) $parts : '' ) . '.zip';
}

/**
 * The gallery's photos as ZIP entries (videos never go in), each read from disk under the name it
 * was uploaded with, with the size on disk and the CRC its blob row keeps. A media-library photo
 * whose file isn't on this server (offloaded media) is fetched from its address instead, up to
 * 64 MB in all, as the ZIP used to.
 *
 * @param int                            $gallery_id   Gallery post ID.
 * @param array<int,array<string,mixed>> $images       Gallery image rows.
 * @param bool                           $fetch_remote Whether offloaded files may be fetched (not while a page is drawn).
 * @return array<int,array<string,mixed>> Entries for mankai_gallery_zip_layout().
 */
function mankai_portal_gallery_zip_entries( $gallery_id, $images, $fetch_remote = true ) {
	$photos  = function_exists( 'mankai_gallery_photo_rows' ) ? mankai_gallery_photo_rows( (array) $images ) : (array) $images;
	$facts   = function_exists( 'mankai_gallery_blob_zip_facts' ) ? mankai_gallery_blob_zip_facts( array_column( $photos, 'blob_id' ) ) : array();
	$entries = array();
	$names   = array();
	$budget  = 67108864;
	foreach ( $photos as $img ) {
		$path = function_exists( 'mankai_gallery_staff_original_path' ) ? mankai_gallery_staff_original_path( $gallery_id, $img ) : '';
		if ( '' === $path ) {
			$entry = $fetch_remote ? mankai_portal_gallery_zip_remote_entry( $img, $budget, $names ) : null;
			if ( $entry ) {
				$entries[] = $entry;
			}
			continue;
		}
		$blob      = absint( $img['blob_id'] ?? 0 );
		$entries[] = array(
			'name'   => mankai_portal_gallery_zip_name( $img, $path, $names ),
			'path'   => $path,
			'size'   => (int) filesize( $path ),
			'mtime'  => (int) filemtime( $path ),
			'crc'    => $facts[ $blob ]['crc'] ?? null,
			'on_crc' => $blob && function_exists( 'mankai_gallery_blob_keep_crc' ) ? static function ( $crc ) use ( $blob ) {
				mankai_gallery_blob_keep_crc( $blob, $crc );
			} : null,
		);
	}
	return $entries;
}

/**
 * A photo fetched from its address for the ZIP (a media-library file offloaded from this server),
 * within what is left of the in-memory budget.
 *
 * @param array<string,mixed> $img    Gallery image row.
 * @param int                 $budget Bytes still allowed (reduced by what is fetched).
 * @param array<string,bool>  $names  Names already in the ZIP (see mankai_portal_gallery_zip_name()).
 * @return array<string,mixed>|null Entry, or null when there is nothing to add.
 */
function mankai_portal_gallery_zip_remote_entry( $img, &$budget, array &$names ) {
	$url = (string) ( is_array( $img ) ? ( $img['original_url'] ?? '' ) : '' );
	if ( '' === $url || $budget < 1 ) {
		return null;
	}
	$response = wp_safe_remote_get( $url, array( 'timeout' => 30 ) );
	$data     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	if ( '' === $data || strlen( $data ) > $budget ) {
		return null;
	}
	$budget -= strlen( $data );
	$att     = absint( $img['attachment_id'] ?? 0 );
	$when    = $att ? strtotime( (string) get_post_field( 'post_modified_gmt', $att ) . ' UTC' ) : false;
	$fname   = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	return array(
		'name'  => mankai_portal_gallery_zip_name( $img, '' !== $fname ? $fname : 'image-' . $att . '.jpg', $names ),
		'data'  => $data,
		'size'  => strlen( $data ),
		'mtime' => false === $when ? 0 : (int) $when,
		'crc'   => null,
	);
}

/**
 * The gallery's Download all in parts of at most 2 GB each (filter
 * mankai_portal_gallery_zip_part_bytes): one part for most galleries.
 *
 * @param int                            $gallery_id   Gallery post ID.
 * @param array<int,array<string,mixed>> $images       Gallery image rows.
 * @param bool                           $fetch_remote Whether offloaded files may be fetched (not while a page is drawn).
 * @return array<int,array<int,array<string,mixed>>> Entries per part; empty when there is no photo.
 */
function mankai_portal_gallery_zip_parts( $gallery_id, $images, $fetch_remote = true ) {
	$entries = mankai_portal_gallery_zip_entries( $gallery_id, $images, $fetch_remote );
	if ( ! $entries ) {
		return array();
	}
	$limit = (int) apply_filters( 'mankai_portal_gallery_zip_part_bytes', 2147483648, (int) $gallery_id );
	return mankai_gallery_zip_split( $entries, max( 1048576, $limit ) );
}

/**
 * The Download all links for a delivered gallery: one for most, one per part when it is past
 * 2 GB, each with its size. Empty when the gallery has no photo to put in a ZIP.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $images     Gallery image rows.
 * @return array<int,array{url:string,label:string,size:string}>
 */
function mankai_portal_gallery_zip_links( $gallery_id, $images ) {
	$g_id  = (int) $gallery_id;
	$parts = mankai_portal_gallery_zip_parts( $g_id, $images, false );
	$links = array();
	$nonce = wp_create_nonce( 'mankai_deliv_zip_' . $g_id );
	foreach ( $parts as $i => $entries ) {
		$args = array(
			'cp_deliv_zip' => $g_id,
			'_nonce'       => $nonce,
		);
		if ( count( $parts ) > 1 ) {
			$args['part'] = $i + 1;
		}
		$links[] = array(
			'url'   => add_query_arg( $args, home_url( '/' ) ),
			/* translators: 1: part number, 2: number of parts */
			'label' => count( $parts ) > 1 ? sprintf( __( 'Part %1$d of %2$d', 'mankai-crm' ), $i + 1, count( $parts ) ) : __( 'Download all', 'mankai-crm' ),
			'size'  => mankai_gallery_size_text( array_sum( array_column( $entries, 'size' ) ) ),
		);
	}
	return $links;
}

/**
 * Cron: remove client ZIPs older versions wrote to disk before Download all streamed (2026-09-29):
 * private ones ({gallery storage}/.tmp/zip-*) older than a day, and every one from before that,
 * when they were staged in public uploads (uploads/cp-portal-tmp/deliv_*).
 *
 * @return void
 */
function mankai_portal_gallery_zip_sweep() {
	$root   = function_exists( 'mankai_gallery_storage_root' ) ? (string) mankai_gallery_storage_root() : '';
	$upload = wp_upload_dir( null, false );
	$legacy = ! empty( $upload['basedir'] ) ? trailingslashit( (string) $upload['basedir'] ) . 'cp-portal-tmp' : '';
	foreach ( '' !== $root ? (array) glob( $root . '/.tmp/zip-*' ) : array() as $file ) {
		if ( is_string( $file ) && is_file( $file ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
			wp_delete_file( $file );
		}
	}
	if ( '' === $legacy || ! is_dir( $legacy ) ) {
		return;
	}
	foreach ( (array) glob( $legacy . '/deliv_*', GLOB_ONLYDIR ) as $dir ) {
		if ( ! is_string( $dir ) ) {
			continue;
		}
		// The ZIP, and the guard files the old code wrote beside it.
		$files = array_merge( (array) glob( $dir . '/*.zip' ), array( $dir . '/index.php', $dir . '/.htaccess', $dir . '/web.config', $dir . '/README.txt' ) );
		foreach ( $files as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( ! (array) glob( $dir . '/*' ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- an emptied staging folder.
		}
	}
}

/**
 * The stylesheet for Download all in parts (assets/css/portal-downloads.css), on the gallery page
 * (its Download all in parts). Client routes draw before wp_head, so this queues it while drawing.
 *
 * @return void
 */
function mankai_portal_downloads_enqueue_style() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_style_is( 'mankai-portal-downloads', 'enqueued' ) ) {
		return;
	}
	$rel = 'assets/css/portal-downloads.css';
	wp_enqueue_style( 'mankai-portal-downloads', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION );
}
