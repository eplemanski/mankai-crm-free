<?php
/**
 * The gallery editor's lightbox (assets/js/gallery-editor-lightbox.js): a photo or a video opens in
 * one frame with Previous and Next across the gallery, instead of the photo opening in a new tab.
 * Its styles are assets/css/surfaces/galleries-lightbox.css (galleries route bundle).
 *
 * Loaded from edit-screen-sections.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue the lightbox for the page footer, with its words.
 *
 * @return void
 */
function mankai_portal_gallery_editor_enqueue_lightbox() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || wp_script_is( 'mankai-gallery-editor-lightbox', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-editor-lightbox.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_script( 'mankai-gallery-editor-lightbox', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
	$data = array(
		'i18n' => array(
			'close' => __( 'Close', 'mankai-crm' ),
			'prev'  => __( 'Previous', 'mankai-crm' ),
			'next'  => __( 'Next', 'mankai-crm' ),
			/* translators: 1: this item's number, 2: number of photos and videos */
			'of'    => __( '%1$d / %2$d', 'mankai-crm' ),
		),
	);
	wp_add_inline_script( 'mankai-gallery-editor-lightbox', 'window.mankaiGalleryLightbox = ' . wp_json_encode( $data ) . ';', 'before' );
}
