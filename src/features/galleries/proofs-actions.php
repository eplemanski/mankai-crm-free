<?php
/**
 * The gallery editor's requests about proofs, held photos, delivery and deleting: each one asks
 * what an action will do (the words come from proofs-words.php, deliver-confirm.php and
 * gallery-delete.php, counted at that moment), or does it and says how it went.
 *
 * The actions: mankai_gallery_ask answers what would happen (what = remove for one photo,
 * remove_proofs, put_back, delete_held, or delete for the gallery); mankai_gallery_proofs_do does
 * remove_proofs, put_back or delete_held; mankai_gallery_proofs_state sends the editor's two blocks and
 * which tiles are proofs; mankai_gallery_deliver_dialog sends the Deliver dialog, or why the gallery
 * can't be delivered; mankai_gallery_deliver_now delivers, with the answer about the proofs and the
 * note for the delivery email (send-note.php); and
 * mankai_gallery_delete_ask says what deleting the galleries picked on the list would do (Select).
 *
 * Every one checks the editor's nonce (mankai_portal_gallery_nonce; the list's Select bar has its own)
 * and manage_options before anything else, and that the ID is a gallery. Script:
 * assets/js/gallery-editor-proofs.js.
 *
 * Loaded from pick-record.php, on every request, so the handlers are there.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_gallery_ask', 'mankai_gallery_ajax_ask' );
add_action( 'wp_ajax_mankai_gallery_proofs_do', 'mankai_gallery_ajax_proofs_do' );
add_action( 'wp_ajax_mankai_gallery_proofs_state', 'mankai_gallery_ajax_proofs_state' );
add_action( 'wp_ajax_mankai_gallery_deliver_dialog', 'mankai_gallery_ajax_deliver_dialog' );
add_action( 'wp_ajax_mankai_gallery_deliver_now', 'mankai_gallery_ajax_deliver_now' );
add_action( 'wp_ajax_mankai_gallery_delete_ask', 'mankai_gallery_ajax_delete_ask' );

/**
 * For every handler here: stops the request unless its nonce is good, the user may manage the CRM
 * and it names a gallery; returns that gallery's ID.
 *
 * @return int
 */
function mankai_gallery_ajax_request_gallery() {
	check_ajax_referer( 'mankai_portal_gallery_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change this gallery.', 'mankai-crm' ) ), 403 );
	}
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	if ( ! $gallery_id || ! mankai_portal_get_gallery( $gallery_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'mankai-crm' ) ), 404 );
	}
	return $gallery_id;
}

/**
 * The photos a request names, as row keys ("b12", "a34"). Call after the nonce check.
 *
 * @return string[]
 */
function mankai_gallery_ajax_request_keys() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller checked the nonce; each key is matched against a strict pattern below.
	$raw  = isset( $_POST['keys'] ) ? (array) wp_unslash( $_POST['keys'] ) : array();
	$keys = array();
	foreach ( $raw as $key ) {
		if ( is_scalar( $key ) && preg_match( '/^[ab][1-9][0-9]*$/', (string) $key ) ) {
			$keys[] = (string) $key;
		}
	}
	return array_values( array_unique( $keys ) );
}

/**
 * AJAX: what an action would do to this gallery now: the question, its rows, the same as a plain
 * message, and the dialog that shows them (confirm-dialog.php) unless there is nothing to ask.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_ask() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$what       = sanitize_key( (string) wp_unslash( $_POST['what'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_gallery_ajax_request_gallery() checked it.
	switch ( $what ) {
		case 'remove':
			$out = mankai_gallery_ask_remove_photo( $gallery_id, absint( wp_unslash( $_POST['blob_id'] ?? 0 ) ), absint( wp_unslash( $_POST['attachment_id'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			break;
		case 'remove_proofs':
			$out = mankai_gallery_ask_remove_proofs( $gallery_id );
			break;
		case 'put_back':
			$out = mankai_gallery_ask_put_back( $gallery_id, mankai_gallery_ajax_request_keys() );
			break;
		case 'delete_held':
			$out = mankai_gallery_ask_delete_held( $gallery_id );
			break;
		case 'delete':
			$out = mankai_gallery_delete_confirm( array( $gallery_id ) ) + array( 'danger' => true );
			break;
		default:
			wp_send_json_error( array( 'message' => __( 'That change isn’t possible.', 'mankai-crm' ) ), 400 );
	}
	if ( empty( $out['gone'] ) && empty( $out['skip'] ) ) {
		// The summary row names the gallery, so its dialog asks in fewer words than the list's confirm does.
		$out['dialog'] = mankai_gallery_ask_dialog_for( $gallery_id, $out, 'delete' === $what ? __( 'Delete this gallery?', 'mankai-crm' ) : '' );
	}
	unset( $out['photo'] ); // Only the dialog's summary row needed it.
	wp_send_json_success( $out );
}

/**
 * What the editor is told after one photo was removed: whether its file was kept, in words, and
 * the blocks as they are now (mankai_portal_ajax_gallery_remove_image(), domain.php).
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment ID the request named.
 * @param int $blob_id       Blob ID the request named.
 * @return array{held:bool,message:string,state:array<string,mixed>}
 */
function mankai_gallery_remove_result( $gallery_id, $attachment_id, $blob_id ) {
	$key  = mankai_gallery_row_key(
		array(
			'blob_id'       => $blob_id,
			'attachment_id' => $attachment_id,
		)
	);
	$held = isset( mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) )[ $key ] );
	require_once __DIR__ . '/edit-screen-proofs.php';
	return array(
		'held'    => $held,
		'message' => $held ? __( 'Removed from the gallery. Its file is kept, and you can put it back.', 'mankai-crm' ) : __( 'Removed from the gallery.', 'mankai-crm' ),
		'state'   => mankai_gallery_editor_proofs_state( $gallery_id ),
	);
}

/**
 * AJAX: remove the proofs, put held proofs back, or delete the held proofs; then how it went and
 * the blocks as they are now.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_proofs_do() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$what       = sanitize_key( (string) wp_unslash( $_POST['what'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_gallery_ajax_request_gallery() checked it.
	$message    = '';
	if ( 'remove_proofs' === $what ) {
		$count = mankai_gallery_remove_proofs( $gallery_id )['removed'];
		/* translators: %d: number of proofs removed */
		$message = $count ? sprintf( _n( '%d proof removed. Its file is kept, and you can put it back.', '%d proofs removed. Their files are kept, and you can put them back.', $count, 'mankai-crm' ), $count ) : '';
	} elseif ( 'put_back' === $what ) {
		$count = mankai_gallery_put_back( $gallery_id, mankai_gallery_ajax_request_keys() );
		/* translators: %d: number of proofs put back */
		$message = $count ? sprintf( _n( '%d proof is back in the gallery.', '%d proofs are back in the gallery.', $count, 'mankai-crm' ), $count ) : '';
	} elseif ( 'delete_held' === $what ) {
		$out     = mankai_gallery_delete_held( $gallery_id );
		$said    = array(
			/* translators: 1: number of held proofs deleted, 2: the space freed, e.g. "1.4 GB" */
			$out['deleted'] ? sprintf( _n( '%1$d held proof deleted. %2$s freed.', '%1$d held proofs deleted. %2$s freed.', $out['deleted'], 'mankai-crm' ), $out['deleted'], mankai_gallery_size_text( $out['bytes'] ) ) : '',
			/* translators: %d: number of Media Library photos that were not deleted */
			$out['released'] ? sprintf( _n( '%d Media Library photo was not deleted: it is used elsewhere.', '%d Media Library photos were not deleted: they are used elsewhere.', $out['released'], 'mankai-crm' ), $out['released'] ) : '',
		);
		$message = implode( ' ', array_filter( $said, 'strlen' ) );
	}
	if ( '' === $message ) {
		wp_send_json_error( array( 'message' => __( 'Nothing was changed: the gallery isn’t as this page shows it any more. Reload the page.', 'mankai-crm' ) ), 409 );
	}
	require_once __DIR__ . '/edit-screen-proofs.php';
	wp_send_json_success(
		array(
			'message' => $message,
			'state'   => mankai_gallery_editor_proofs_state( $gallery_id ),
		)
	);
}

/**
 * AJAX: the editor's two blocks and which tiles are proofs, as they are now.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_proofs_state() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	require_once __DIR__ . '/edit-screen-proofs.php';
	wp_send_json_success( array( 'state' => mankai_gallery_editor_proofs_state( $gallery_id ) ) );
}

/**
 * AJAX: the Deliver dialog for this gallery as it is now, or why it can't be delivered.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_deliver_dialog() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$block      = mankai_portal_gallery_staff_deliver_block_reason( $gallery_id, 'keep' ); // Every reason but the question the dialog itself asks.
	if ( is_wp_error( $block ) ) {
		wp_send_json_success( array( 'blocked' => $block->get_error_message() ) );
	}
	wp_send_json_success( array( 'html' => mankai_gallery_deliver_dialog_html( $gallery_id ) ) );
}

/**
 * AJAX: deliver the gallery. A gallery that turned out to need the question about its proofs
 * (something was added while the dialog was open) answers 'proofs_question' and nothing is
 * delivered: the script opens the dialog again.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_deliver_now() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$proofs     = sanitize_key( (string) wp_unslash( $_POST['proofs'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_gallery_ajax_request_gallery() checked it.
	$block      = mankai_portal_gallery_staff_deliver_block_reason( $gallery_id, $proofs );
	if ( is_wp_error( $block ) ) {
		wp_send_json_error(
			array(
				'message' => $block->get_error_message(),
				'code'    => (string) $block->get_error_code(),
			),
			409
		);
	}
	$deliver = array(
		'proofs' => $proofs,
		'note'   => mankai_gallery_send_note_from_request(), // For the top of the delivery email (send-note.php).
	);
	if ( ! mankai_portal_deliver_gallery( $gallery_id, $deliver ) ) {
		wp_send_json_error( array( 'message' => __( 'This gallery could not be delivered.', 'mankai-crm' ) ), 409 );
	}
	wp_send_json_success(
		array(
			// What the editor says once it has reloaded: whether the client was emailed, and that the note went too. The script
			// keeps it across the reload (a page notice would be hidden behind the shell's own "delivered" toast).
			'message'  => __( 'Gallery delivered.', 'mankai-crm' ) . ' ' . mankai_gallery_delivered_notice_text( $gallery_id ),
			'redirect' => mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gallery_id ) ),
		)
	);
}

/**
 * AJAX: what deleting the galleries picked on the list would do (the Select bar asks before its
 * confirm, src/shell/list-select.php). The bar's own nonce and capability check stop anyone else.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_ajax_delete_ask() {
	$words = mankai_gallery_delete_ask_words( mankai_admin_portal_list_select_request_ids( MANKAI_PORTAL_GALLERY_BULK_DELETE_ACTION ) );
	if ( null === $words ) {
		wp_send_json_error( array( 'message' => __( 'Those galleries are no longer there. Reload the page.', 'mankai-crm' ) ), 404 );
	}
	wp_send_json_success( $words );
}

/**
 * The confirm's words for deleting the galleries picked on the list: its title, what deleting them does,
 * and the button's word, counted for those still there.
 *
 * @param array<int,int|string> $ids Gallery post IDs.
 * @return array{title:string,message:string,verb:string}|null Null when none of them is a gallery any more.
 */
function mankai_gallery_delete_ask_words( array $ids ) {
	$found = array();
	foreach ( $ids as $id ) {
		if ( mankai_portal_get_gallery( (int) $id ) ) {
			$found[] = (int) $id;
		}
	}
	if ( ! $found ) {
		return null;
	}
	$words = mankai_gallery_delete_confirm( $found );
	return array(
		'title'   => $words['title'],
		'message' => $words['message'],
		'verb'    => $words['confirm'],
	);
}

/**
 * What to say after galleries were deleted: which Media Library copies stayed, and why. '' when
 * none did.
 *
 * @param int[] $gallery_ids The galleries deleted in this request.
 * @return string
 */
function mankai_gallery_deleted_note( array $gallery_ids ) {
	$kept = array();
	foreach ( $gallery_ids as $gallery_id ) {
		$kept += mankai_gallery_delete_media_report( $gallery_id )['kept'];
	}
	return mankai_gallery_delete_kept_text( $kept );
}
