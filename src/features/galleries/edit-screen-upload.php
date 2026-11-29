<?php
/**
 * The gallery editor's Add photos button and its uploader: the button, the hidden file input
 * (every type galleries take, so videos too when the video module adds them), and
 * assets/js/gallery-editor-upload.js with its data (window.mankaiGalleryUpload). The script uploads one
 * file after another, big ones in resumable pieces (ingest-chunked.php), and shows them in a tray
 * with a progress bar, Pause and Cancel.
 *
 * Loaded from edit-screen-sections.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue assets/js/gallery-editor-upload.js for the page footer, with its data.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_portal_gallery_editor_enqueue_upload( $gallery_id ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || wp_script_is( 'mankai-gallery-editor-upload', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-editor-upload.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	// The tiles and counts the uploader draws are a file of their own (it loads first).
	$tiles_rel  = 'assets/js/gallery-editor-upload-tiles.js';
	$tiles_path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $tiles_rel;
	$tiles_ver  = file_exists( $tiles_path ) ? (string) filemtime( $tiles_path ) : $ver;
	wp_enqueue_script( 'mankai-gallery-editor-upload-tiles', plugins_url( $tiles_rel, MANKAI_PORTAL_FILE ), array(), $tiles_ver, true );
	wp_enqueue_script( 'mankai-gallery-editor-upload', plugins_url( $rel, MANKAI_PORTAL_FILE ), array( 'mankai-gallery-editor-upload-tiles' ), $ver, true );
	wp_add_inline_script( 'mankai-gallery-editor-upload', 'window.mankaiGalleryUpload = ' . wp_json_encode( mankai_portal_gallery_editor_upload_data( $gallery_id ) ) . ';', 'before' );
	// The video module queues its poster maker here (it listens for cp-gallery-uploaded).
	do_action( 'mankai_gallery_editor_upload_ready', (int) $gallery_id );
}

/**
 * What the uploader reads: the gallery, the AJAX address and nonce, the chunk size, the types
 * and size limits (checked again on the server), and its words.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_editor_upload_data( $gallery_id ) {
	$types = mankai_gallery_ingest_allowed_types();
	$exts  = array_diff( array_keys( $types ), array( 'jpeg', 'tiff' ) );
	return array(
		'galleryId' => (int) $gallery_id,
		'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
		'nonce'     => wp_create_nonce( 'mankai_gallery_ingest' ),
		'chunk'     => mankai_gallery_upload_chunk_size(),
		'kinds'     => array_map( static fn( $type ) => (string) $type['kind'], $types ),
		'max'       => array(
			'photo' => mankai_gallery_ingest_max_bytes( 'photo' ),
			'video' => mankai_gallery_ingest_max_bytes( 'video' ),
		),
		'typesText' => strtoupper( implode( ', ', $exts ) ),
		'i18n'      => mankai_portal_gallery_editor_upload_i18n(),
	);
}

/**
 * The uploader's words (JS strings can't be translated otherwise yet).
 *
 * @return array<string,string>
 */
function mankai_portal_gallery_editor_upload_i18n() {
	return array(
		'uploads'       => __( 'Uploads', 'mankai-crm' ),
		/* translators: 1: this file's number, 2: number of files */
		'uploadingOf'   => __( 'Uploading %1$d of %2$d', 'mankai-crm' ),
		/* translators: %d: number of files uploaded */
		'doneMany'      => __( '%d files added', 'mankai-crm' ),
		'doneOne'       => __( '1 file added', 'mankai-crm' ),
		/* translators: %d: number of files that didn't upload */
		'failedMany'    => __( '%d didn’t upload', 'mankai-crm' ),
		'waiting'       => __( 'Waiting', 'mankai-crm' ),
		'uploading'     => __( 'Uploading', 'mankai-crm' ),
		'saving'        => __( 'Saving', 'mankai-crm' ),
		'paused'        => __( 'Paused', 'mankai-crm' ),
		'done'          => __( 'Added', 'mankai-crm' ),
		'failed'        => __( 'Didn’t upload', 'mankai-crm' ),
		'retrying'      => __( 'Connection lost. Trying again…', 'mankai-crm' ),
		'pause'         => __( 'Pause', 'mankai-crm' ),
		'resume'        => __( 'Resume', 'mankai-crm' ),
		'cancel'        => __( 'Cancel', 'mankai-crm' ),
		'remove'        => __( 'Remove', 'mankai-crm' ),
		'retry'         => __( 'Try again', 'mankai-crm' ),
		'hide'          => __( 'Hide uploads', 'mankai-crm' ),
		'show'          => __( 'Show uploads', 'mankai-crm' ),
		'close'         => __( 'Close', 'mankai-crm' ),
		/* translators: %s: a file size, e.g. "200 MB" */
		'tooBig'        => __( 'This file is bigger than the %s limit.', 'mankai-crm' ),
		/* translators: %s: file types, e.g. "JPG, PNG, WEBP, TIF" */
		'badType'       => __( 'Galleries take %s files.', 'mankai-crm' ),
		'hostTooSmall'  => __( 'This server won’t take a piece of the file. Ask your host to raise the upload limit.', 'mankai-crm' ),
		'requestFailed' => __( 'The upload stopped. Check your connection and try again.', 'mankai-crm' ),
		'leave'         => __( 'Files are still uploading. Leave anyway?', 'mankai-crm' ),
		/* translators: %d: number of photos */
		'photoMany'     => __( '%d photos', 'mankai-crm' ),
		'photoOne'      => __( '1 photo', 'mankai-crm' ),
		/* translators: %d: number of videos */
		'videoMany'     => __( '%d videos', 'mankai-crm' ),
		'videoOne'      => __( '1 video', 'mankai-crm' ),
		/* translators: 1: "12 photos", 2: "2 videos" */
		'andJoin'       => __( '%1$s and %2$s', 'mankai-crm' ),
		'cover'         => __( 'Cover', 'mankai-crm' ),
		'setCover'      => __( 'Set as featured image', 'mankai-crm' ),
		'viewImage'     => __( 'View image', 'mankai-crm' ),
		'removeImage'   => __( 'Remove image', 'mankai-crm' ),
		'imageActions'  => __( 'Image actions', 'mankai-crm' ),
	);
}
