<?php
/**
 * Galleries: the editor's Delete gallery link is answered before anything is printed, then the person goes to the list
 * the browser draws.
 *
 * `?route=galleries&cp_gallery_delete=<id>&_wpnonce=<nonce>` deleted from the PHP page's callback, which runs after the
 * page has begun and could only redirect with a script. It is now an early action: the same function
 * (mankai_portal_gallery_delete_by_link(), src/features/galleries/delete-link.php: manage_options, the nonce of that
 * gallery, the delete and its note) runs first and the person goes to the list, where the note is drawn once. A link
 * with no valid nonce deletes nothing and shows the list, as it always did. With the route off, or for a person the
 * screen does not serve, the PHP page's callback answers as it always did.
 *
 * The create and deliver addresses (`cp_add_gallery`, `cp_deliver_gallery`) need no redirect: their handler runs early
 * already (mankai_portal_maybe_handle_gallery_create_redirect()), and what is left of them is the list, drawn by the
 * browser (screens/galleries.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_galleries', 6 );

/**
 * Early action: a Delete gallery link deletes, then goes to the Galleries list.
 *
 * @return void
 */
function mankai_app_old_link_galleries() {
	if ( 'galleries' !== mankai_app_old_link_route() || ! mankai_request_has_get( 'cp_gallery_delete' ) || ! mankai_app_old_link_goes_to( 'galleries' ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/galleries/renderer.php' ); // The delete, its note and the helpers they use.
	}
	if ( function_exists( 'mankai_portal_gallery_delete_by_link' ) && mankai_portal_gallery_delete_by_link() ) {
		mankai_app_old_link_go( 'galleries' );
	}
}
