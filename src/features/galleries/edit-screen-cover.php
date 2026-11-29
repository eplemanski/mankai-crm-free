<?php
/**
 * The gallery editor's cover chooser: the dialog that opens from the Featured image box and lists
 * the gallery's photos to pick the cover from.
 *
 * It is on the shared dialog frame (assets/css/popups/shell-popup.css): the title with the round X
 * and one plain line under it, a body that is the only thing that scrolls (the photos, in rows
 * that wrap, inside the dialog's own padding), and a footer bar with Cancel. The page prints it
 * once, hidden; the script (assets/js/gallery-editor-cover.js) fills it from the tiles on the page
 * each time it opens, so photos added or removed since the page loaded are right. Its own styles
 * are assets/css/popups/gallery-cover-picker.css.
 *
 * Until 2026-10-12 the editor's inline script built this dialog on the confirm dialog's panel.
 * That panel has no padding of its own (its title and buttons bring theirs), so the row of photos
 * ran from the dialog's left edge to its right edge.
 *
 * Loaded from edit-screen-sections.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue the cover chooser's script with its words.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_editor_cover_picker_enqueue( $gallery_id ) {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_script_is( 'mankai-gallery-editor-cover', 'enqueued' ) ) {
		return;
	}
	$js = 'assets/js/gallery-editor-cover.js';
	wp_enqueue_script( 'mankai-gallery-editor-cover', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-gallery-editor-cover',
		'mankaiGalleryEditorCover',
		array(
			'galleryId' => absint( $gallery_id ),
			'i18n'      => array(
				'error'    => __( 'Error', 'mankai-crm' ),
				'noPhotos' => __( 'Add photos first, then pick a cover from this gallery.', 'mankai-crm' ),
				/* translators: %s: a photo's file name */
				'use'      => __( 'Use %s as the cover', 'mankai-crm' ),
				'current'  => __( 'Cover', 'mankai-crm' ),
			),
		)
	);
}
