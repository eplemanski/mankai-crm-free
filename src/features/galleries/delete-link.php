<?php
/**
 * The gallery editor's Delete gallery link: `?route=galleries&cp_gallery_delete=<id>&_wpnonce=<nonce>`, a link with a
 * nonce of its own (`mankai_delete_gallery_<id>`). One function does the delete: the early action of the browser-drawn
 * list (src/app/old-links/galleries.php) calls it, with the checks and the note the old PHP page used.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

/**
 * Deletes the gallery a Delete gallery link names, when its nonce is the one made for that gallery, and leaves the
 * note the list shows once: "Gallery deleted." with the Media Library copies that stayed, and why.
 *
 * Only a person who manages the studio; a link with no gallery, no nonce or another gallery's nonce does nothing.
 * What is deleted is whatever mankai_portal_delete_gallery() deletes (a gallery post only, with its stored photos).
 *
 * @return bool True when the link was a valid one (the gallery is gone, or could not be deleted) and the person goes
 *              back to the list; false when it asked for nothing and the page is shown as it is.
 */
function mankai_portal_gallery_delete_by_link() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$gallery_id = mankai_request_get_int( 'cp_gallery_delete' );
	$nonce      = mankai_request_get_text( '_wpnonce' );
	if ( ! $gallery_id || '' === $nonce || ! wp_verify_nonce( $nonce, 'mankai_delete_gallery_' . $gallery_id ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_delete_gallery' ) && mankai_portal_delete_gallery( $gallery_id ) ) {
		set_transient( 'mankai_gallery_deleted_note_' . get_current_user_id(), trim( __( 'Gallery deleted.', 'mankai-crm' ) . ' ' . mankai_gallery_deleted_note( array( $gallery_id ) ) ), 60 ); // With the Media Library copies that stayed, and why.
	}
	return true;
}
