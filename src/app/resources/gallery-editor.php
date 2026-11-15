<?php
/**
 * Resource `gallery_editor`: the gallery editor (`route=galleries&cp_edit_gallery=<id>`, src/features/galleries/
 * edit-screen-sections.php and edit-screen-panes.php) as data.
 *
 * `open` reads what the page prints, from the same functions: the bar's facts, the one-time notices, the rail (the
 * Published and Public link switches, the featured image, the Images and Selections counts, the module cards and
 * their panes), the status row, the tiles with the picture addresses PHP signs, and the Selections panel. Pieces that
 * the old scripts replace with markup the server answers (the proofs bar and held photos, the expiry field, the
 * proofs-ready hint, the watermark warning, the stage lines, the Selections panel, the pick names pane, the
 * questionnaire's answers, the Actions menu, and what an add-on prints into the Client options) stay server-made:
 * each arrives as `{ html }` from mankai_app_pane_html(), which refuses markup that carries a script or a handler.
 * Nothing secret is sent: the gallery password stays on the server (only that there is one), and the share token only
 * as the public link PHP prints.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

if ( ! function_exists( 'mankai_portal_gallery_editor_view_state' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/galleries/renderer.php' );
}
require_once __DIR__ . '/gallery-editor-shapes.php';

/**
 * `open`: the editor of the gallery the address names, or `null` data when it names none (the PHP page then draws the
 * list).
 *
 * @param array<string,mixed> $args `cp_edit_gallery` (the gallery), `cp_gallery_created` and `cp_gallery_delivered`
 *                                  (the flags the redirects after a create and a deliver carry).
 * @return array<string,mixed>
 */
function mankai_app_gallery_editor_op_open( array $args ) {
	$id      = absint( $args['cp_edit_gallery'] ?? 0 );
	$gallery = $id ? mankai_portal_get_gallery( $id ) : false;
	if ( ! $gallery || ! mankai_app_gallery_editor_is_on() ) {
		return mankai_app_ok( null, array( 'editor' => false ) ); // No such gallery (the PHP page draws the list), or the editor is not switched on here.
	}
	$args['saved'] = mankai_app_gallery_editor_take_form( $id );
	if ( $args['saved'] ) {
		$gallery = mankai_portal_get_gallery( $id ); // Read again after the save.
	}
	$data = mankai_app_gallery_editor_shape_open( $id, $gallery, $args );
	if ( null === $data ) {
		return mankai_app_fail( 'server', __( 'This gallery could not be shown here. Open it from the Galleries list instead.', 'mankai-crm' ) );
	}
	return mankai_app_ok(
		$data,
		array(
			'editor'  => true,
			'version' => $data['version'],
		)
	);
}

/**
 * The editor's own form post, as the PHP page takes it before it prints: a click on Save in the Access or Gallery pane posts
 * the whole form to the page's address (assets/js/gallery-editor.js), and the page's handler checks the nonce and saves
 * the section. A request that is not that post (the browser's reads, a REST call) changes nothing.
 *
 * @param int $id Gallery post ID.
 * @return bool Whether a section was saved.
 */
function mankai_app_gallery_editor_take_form( $id ) {
	$method = mankai_request_method();
	if ( 'POST' !== $method || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! isset( $_POST['cp_gallery_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_portal_gallery_editor_handle_post() checks it.
		return false;
	}
	$saved = mankai_portal_gallery_editor_handle_post( absint( $id ), array(), '', '' );
	return '' !== $saved[1];
}

/**
 * The version of the gallery as the editor shows it: what is stored, never an address that is signed again later.
 * The password counts only as a keyed hash, so the version never carries it.
 *
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Its photos.
 * @return string
 */
function mankai_app_gallery_editor_version( array $gallery, array $images ) {
	$gallery['gallery_password'] = '' === trim( (string) ( $gallery['gallery_password'] ?? '' ) ) ? '' : wp_hash( (string) $gallery['gallery_password'] );
	$rows                        = array();
	foreach ( $images as $img ) {
		$rows[] = array(
			(int) ( $img['attachment_id'] ?? 0 ),
			(int) ( $img['blob_id'] ?? 0 ),
			! empty( $img['client_selected'] ),
		);
	}
	return mankai_app_version_of( array( $gallery, $rows ) );
}

/**
 * `strings`: the words the editor prints around its data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_gallery_editor_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		mankai_app_gallery_editor_words(),
		array( 'writes' => mankai_app_resource_writes( 'gallery_editor' ) )
	);
}
