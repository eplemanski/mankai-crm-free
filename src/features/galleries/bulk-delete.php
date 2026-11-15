<?php
/**
 * Deleting galleries from the list (route `galleries`): Select picks them (src/shell/list-select.php)
 * and this deletes each one for good with mankai_portal_delete_gallery() (domain.php): its photos and
 * held proofs in private storage, its photo rows with the client's picks, the session's link to it,
 * and its Media Library copies that nothing else uses. Galleries have no trash, so the confirm
 * says it can't be undone, with what goes counted for the galleries picked
 * (mankai_gallery_ajax_delete_ask(), proofs-actions.php); the toast says which copies stayed.
 *
 * The list (list-view.php) prints the Select button in its command bar and the bar under its cards;
 * this holds both, with the bar's words, and the handler. Loaded from domain.php, on every request,
 * so the AJAX handler is there.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AJAX action the select bar posts to, also its nonce action.
 */
const MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION = 'mankai_portal_gallery_bulk_delete';

/**
 * What the bar Select opens is made of: its id, the cards it picks from, the AJAX action, and its words
 * (mankai_admin_portal_list_select_bar_html()'s arguments).
 *
 * @param string $target Id of the element holding the cards.
 * @return array<string,string>
 */
function mankai_portal_gallery_select_bar_args( $target ) {
	return array(
		'id'           => 'cp-gal-select-bar',
		'target'       => (string) $target,
		'action'       => MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION,
		'nonce_action' => MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION,
		'summary'      => 'mankai_gallery_delete_ask', // How many photos, how much space and who it affects, counted for the galleries picked.
		/* translators: %d: 1 */
		'one'          => __( 'Delete %d gallery?', 'mankai-crm' ),
		/* translators: %d: how many galleries */
		'many'         => __( 'Delete %d galleries?', 'mankai-crm' ),
		'note'         => __( 'This can’t be undone. Their photos and held proofs, the client’s picks and the client’s access go with them, and so do copies in your Media Library that nothing else uses.', 'mankai-crm' ),
		/* translators: %d: 1 */
		'done_one'     => __( '%d gallery deleted.', 'mankai-crm' ),
		/* translators: %d: how many galleries */
		'done_many'    => __( '%d galleries deleted.', 'mankai-crm' ),
	);
}

/**
 * Delete one gallery for good, when the user may delete it.
 *
 * @param int $gallery_id Gallery post ID (from the request).
 * @return bool Whether it's gone: false for anything that isn't a gallery, a gallery the user may
 *              not delete, or one WordPress didn't delete.
 */
function mankai_portal_gallery_delete_if_allowed( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! current_user_can( 'delete_post', $gallery_id ) ) {
		return false;
	}
	// It checks the post is a gallery before anything goes.
	return mankai_portal_delete_gallery( $gallery_id );
}

/**
 * AJAX: delete the galleries Select picked on the list. The shared check stops a request without
 * the bar's nonce or manage_options; each gallery is then checked on its own before it goes.
 *
 * @return void
 */
function mankai_portal_ajax_gallery_bulk_delete() {
	$result = mankai_portal_gallery_bulk_delete( mankai_admin_portal_list_select_request_ids( MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION ) );
	mankai_admin_portal_list_select_send_result( $result['deleted'], $result['failed'], $result['note'] ); // With the Media Library copies that stayed, and why.
}

/**
 * Delete the galleries picked on the list, each for good when the user may delete it
 * (mankai_portal_gallery_delete_if_allowed()). The Select bar's handler and the browser-drawn list's
 * delete both come here.
 *
 * @param array<int,int|string> $ids Gallery post IDs.
 * @return array{deleted:int[],failed:int[],note:string} What went, what could not, and which Media Library copies stayed and why.
 */
function mankai_portal_gallery_bulk_delete( array $ids ) {
	$deleted = array();
	$failed  = array();
	foreach ( $ids as $id ) {
		if ( mankai_portal_gallery_delete_if_allowed( $id ) ) {
			$deleted[] = (int) $id;
		} else {
			$failed[] = (int) $id;
		}
	}
	return array(
		'deleted' => $deleted,
		'failed'  => $failed,
		'note'    => mankai_gallery_deleted_note( $deleted ),
	);
}
add_action( 'wp_ajax_' . MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION, 'mankai_portal_ajax_gallery_bulk_delete' );
