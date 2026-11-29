<?php
/**
 * The gallery editor (route=galleries&cp_edit_gallery=<id>), section by section: its POST, the Close
 * link and command bar, the notices, the values the sections read, the form head, the left rail
 * and its module cards, the photo canvas and the side panel frames. Moved unchanged out of
 * mankai_portal_admin_render_gallery_edit_screen() (sweep 5), which now calls these in order.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Add photos and its uploader (the tray, chunked resumable uploads), the lightbox, and the cover chooser.
require_once __DIR__ . '/edit-screen-upload.php';
require_once __DIR__ . '/edit-screen-lightbox.php';
require_once __DIR__ . '/edit-screen-cover.php';

/**
 * Handle the editor form's POST: save one module (Access or Gallery settings). The nonce is
 * checked first; a failed check ends the request. Deliver is not a form post: its dialog asks
 * first (deliver-confirm.php) and the script sends it (mankai_gallery_ajax_deliver_now()).
 *
 * @param int                 $gallery_id    Gallery post ID.
 * @param array<string,mixed> $gallery       Gallery record.
 * @param string              $msg           Notice HTML so far.
 * @param string              $gal_notice_ok Extra classes for a success notice.
 * @return array{0:array<string,mixed>|false,1:string} The gallery record (read again after a save) and the notice HTML.
 */
function mankai_portal_gallery_editor_handle_post( $gallery_id, $gallery, $msg, $gal_notice_ok ) {
	if ( isset( $_POST['cp_gallery_save'] ) ) {
		check_admin_referer( 'mankai_portal_gallery_save_' . $gallery_id, 'cp_gallery_save_nonce' );
		$raw     = mankai_request_post_all( array( 'raw' => array( 'gallery_password_new' ) ) ); // The nonce is checked above; a new gallery password is kept exactly as typed.
		$section = sanitize_key( (string) ( $raw['cp_gallery_save'] ?? '' ) );
		if ( mankai_portal_admin_save_gallery_section( $gallery_id, $section, $raw ) ) {
			$gallery = mankai_portal_get_gallery( $gallery_id );
			$msg     = '<div class="notice notice-success is-dismissible' . esc_attr( $gal_notice_ok ) . '" role="status"><p>' . esc_html__( 'Saved.', 'mankai-crm' ) . '</p></div>';
		}
	}

	return array( $gallery, $msg );
}

/**
 * Where the editor's Close goes: the screen it was opened from (continuity context, else a safe
 * referer that isn't this editor), otherwise the galleries list.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $hub_url    The galleries list URL.
 * @return string
 */
function mankai_portal_gallery_editor_close_url( $gallery_id, $hub_url ) {
	$close_url = $hub_url;
	if ( function_exists( 'mankai_admin_portal_get_continuity_context' ) ) {
		$cont = mankai_admin_portal_get_continuity_context();
		if ( is_array( $cont ) && ! empty( $cont['url'] ) ) {
			$close_url = (string) $cont['url'];
		}
	}
	if ( $hub_url === $close_url ) {
		$referer = function_exists( 'wp_get_referer' ) ? wp_get_referer() : '';
		if ( $referer ) {
			$safe_ref = wp_validate_redirect( $referer, '' );
			if ( $safe_ref && ! preg_match( '/[?&]cp_edit_gallery=' . preg_quote( (string) $gallery_id, '/' ) . '(?:&|$)/', $safe_ref ) ) {
				$close_url = $safe_ref;
			}
		}
	}
	return $close_url;
}

/**
 * The editor header's Actions menu, as markup: Delete gallery, the destructive item. The click asks first, with
 * this gallery's counts (assets/js/gallery-editor-proofs.js, gallery-delete.php), then follows the link.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Escaped markup.
 */
function mankai_portal_gallery_editor_header_actions( $gallery_id ) {
	$delete_url = wp_nonce_url(
		add_query_arg( 'cp_gallery_delete', $gallery_id, mankai_admin_portal_url( 'galleries' ) ),
		'mankai_delete_gallery_' . $gallery_id
	);
	$items      = array(
		array(
			'tag'    => 'a',
			'label'  => __( 'Delete gallery', 'mankai-crm' ),
			'icon'   => 'trash',
			'danger' => true,
			'attrs'  => array(
				'id'   => 'cp-gs-delete-gallery',
				'href' => $delete_url,
			),
		),
	);
	/**
	 * Filters the items of the gallery editor's Actions menu (the format of mankai_workspace_header_actions_menu()).
	 *
	 * @param array<int,array<string,mixed>> $items      Menu items.
	 * @param int                            $gallery_id Gallery post ID.
	 */
	$items = apply_filters( 'mankai_portal_gallery_editor_header_actions', $items, $gallery_id );
	return mankai_workspace_header_actions_menu( is_array( $items ) ? $items : array() );
}

/**
 * Everything the editor's rail and canvas read, worked out once: photo and pick counts, the AJAX
 * nonce, the cover, access (password, public link), the linked session and its booking facts.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<string,mixed>            $gallery    Gallery record, after any save or delivery.
 * @param array<int,array<string,mixed>> $images     Its photos.
 * @return array<string,mixed> Keyed by the names the sections use; 'gallery' is the record with its cover blob filled in.
 */
function mankai_portal_gallery_editor_view_state( $gallery_id, $gallery, $images ) {
	$sel_count = mankai_portal_gallery_picks_sent( $gallery_id, count( array_filter( $images, fn( $i ) => ! empty( $i['client_selected'] ) ) ) ); // The pick record's once the picks are in (pick-record.php).

	// ── Nonce for AJAX actions ────────────────────────────────
	$ajax_nonce = wp_create_nonce( 'mankai_portal_gallery_nonce' );

	// ── Layout: left rail + full-bleed main (inbox-style) ──

	$img_count           = count( $images );
	$mankai_g_has_images = ! empty( $images );
	$cover_id_grid       = (int) $gallery['gallery_cover_image'];
	$cover_blob_id       = function_exists( 'mankai_portal_gallery_cover_blob_id' )
		? mankai_portal_gallery_cover_blob_id( $gallery_id, $gallery )
		: absint( $gallery['gallery_cover_blob_id'] ?? 0 );
	if ( $cover_blob_id ) {
		$gallery['gallery_cover_blob_id'] = $cover_blob_id;
	}
	$cur_status     = (string) $gallery['gallery_status'];
	$cur_mode       = (string) ( $gallery['gallery_mode'] ?? 'standard' );
	$has_gallery_pw = '' !== trim( (string) ( $gallery['gallery_password'] ?? '' ) );
	$has_token      = ! empty( $gallery['gallery_public_token'] );
	$public_url     = $has_token && function_exists( 'mankai_portal_gallery_get_public_url' )
		? mankai_portal_gallery_get_public_url( $gallery_id )
		: '';
	$cover_id       = $cover_id_grid;
	$cover_url      = function_exists( 'mankai_portal_gallery_cover_image_url' )
		? (string) mankai_portal_gallery_cover_image_url( $gallery_id, $gallery, 'view', false, '', true )
		: '';
	if ( '' === $cover_url && $cover_id && ! $cover_blob_id ) {
		$cover_src = wp_get_attachment_image_src( $cover_id, 'large' );
		if ( ! $cover_src ) {
			$cover_src = wp_get_attachment_image_src( $cover_id, 'medium' );
		}
		$cover_url = $cover_src ? (string) $cover_src[0] : '';
	}
	$linked_session_id    = (int) ( $gallery['session_id'] ?? 0 );
	$linked_session_title = $linked_session_id ? mankai_gallery_nonempty_or( get_the_title( $linked_session_id ), sprintf( /* translators: %d: session ID */ __( 'Session #%d', 'mankai-crm' ), $linked_session_id ) ) : '';
	$expiry_label         = mankai_portal_gallery_expiry_staff_summary( $gallery );
	$details_preview      = $gallery['post_title'] ? (string) $gallery['post_title'] : __( 'Untitled gallery', 'mankai-crm' );
	$booking              = function_exists( 'mankai_portal_gallery_editor_booking_facts' )
		? mankai_portal_gallery_editor_booking_facts( $linked_session_id, $gallery )
		: array( 'preview' => __( 'No session linked', 'mankai-crm' ) );

	return array(
		'gallery'              => $gallery,
		'sel_count'            => $sel_count,
		'ajax_nonce'           => $ajax_nonce,
		'img_count'            => $img_count,
		'cp_g_has_images'      => $mankai_g_has_images,
		'cover_id_grid'        => $cover_id_grid,
		'cover_blob_id'        => $cover_blob_id,
		'cur_status'           => $cur_status,
		'cur_mode'             => $cur_mode,
		'has_gallery_pw'       => $has_gallery_pw,
		'has_token'            => $has_token,
		'public_url'           => $public_url,
		'cover_id'             => $cover_id,
		'cover_url'            => $cover_url,
		'linked_session_id'    => $linked_session_id,
		'linked_session_title' => $linked_session_title,
		'expiry_label'         => $expiry_label,
		'details_preview'      => $details_preview,
		'booking'              => $booking,
	);
}

/**
 * Preview lines for the Booking details card: the client, and the session with its type when the
 * title doesn't say it.
 *
 * @param array<string,mixed> $booking Booking facts (mankai_portal_gallery_editor_booking_facts()).
 * @return array<int,array<string,mixed>> Card lines (text, and a dot for the session).
 */
function mankai_portal_gallery_editor_booking_card_lines( $booking ) {
	$book_lines = array();
	if ( ! empty( $booking['has_session'] ) ) {
		if ( ! empty( $booking['client'] ) ) {
			$book_lines[] = array( 'text' => (string) $booking['client'] );
		}
		$book_title = (string) ( $booking['session_title'] ?? '' );
		$book_type  = (string) ( $booking['session_type'] ?? '' );
		if ( '' !== $book_type && ! preg_match( '/\b' . preg_quote( $book_type, '/' ) . '\b/i', $book_title ) ) {
			$book_title = $book_title ? $book_title . ' (' . $book_type . ')' : $book_type;
		}
		if ( '' !== $book_title ) {
			$book_lines[] = array(
				'text' => $book_title,
				'dot'  => true,
			);
		}
	} else {
		$book_lines[] = array( 'text' => __( 'No session linked', 'mankai-crm' ) );
	}
	return $book_lines;
}

