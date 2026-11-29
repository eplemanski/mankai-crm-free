<?php
/**
 * The gallery editor's page script (route=galleries&cp_edit_gallery=<id>): assets/js/gallery-editor.js,
 * queued for the page footer with its data. It holds the Images / Client selections switch, the
 * Published and Public link switches, the module panels and their Save, the cover and
 * drag-to-reorder, and the small scripts that sit beside the Access and Gallery panes (the linked
 * session's Change button, the public link's Copy button, the gallery mode hint and its About popup).
 * It came out of the one-piece editor function (mankai_portal_admin_render_gallery_edit_screen(), sweep 5)
 * and was printed inline until sweep 9. Removing a photo is assets/js/gallery-editor-proofs.js
 * (edit-screen-proofs.php), which asks first in words that are true for that photo. Adding photos is
 * assets/js/gallery-editor-upload.js.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue the editor's page script for the page footer, with its data.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $ajax_nonce Nonce for the editor's AJAX actions (mankai_portal_gallery_nonce).
 * @param string $cur_status Gallery status.
 * @return void
 */
function mankai_portal_gallery_editor_enqueue_script( $gallery_id, $ajax_nonce, $cur_status ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || wp_script_is( 'mankai-gallery-editor', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-editor.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_script( 'mankai-gallery-editor', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
	// One assignment to a line, so the browser-drawn page can name the data without running anything (mankai_app_pane_data_only() in src/app/pane-scripts.php).
	wp_add_inline_script( 'mankai-gallery-editor', 'window.mankaiGalI18n = ' . wp_json_encode( mankai_portal_gallery_editor_strings( $cur_status ) ) . ';', 'before' );
	wp_add_inline_script( 'mankai-gallery-editor', 'window.mankaiGalleryEditor = ' . wp_json_encode( mankai_portal_gallery_editor_script_data( $gallery_id, $ajax_nonce ) ) . ';', 'before' );
}

/**
 * What the page script reads: the gallery, the editor's nonce, the AJAX address and the mode
 * picker's words.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $ajax_nonce Nonce for the editor's AJAX actions.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_editor_script_data( $gallery_id, $ajax_nonce ) {
	$mode = mankai_portal_gallery_editor_mode_words();
	return array(
		'galleryId' => (int) $gallery_id,
		'nonce'     => (string) $ajax_nonce,
		'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
		'modeHints' => $mode['hints'],
		'modePopup' => $mode['popup'],
	);
}
