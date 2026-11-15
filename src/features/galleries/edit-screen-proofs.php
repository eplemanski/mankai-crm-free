<?php
/**
 * The gallery editor once the client's picks are in: what staff are told above the photos, the
 * held proofs under them, and the script that asks before anything that can't be undone or that
 * the client will notice.
 *
 *   - Above the photos: "Your client still sees the N proofs. Changes go live when you deliver",
 *     with one Remove proofs button while proofs are in the gallery (client-view.php).
 *   - On the photos: each tile is tagged Proof (it was there when the picks came in) or New, by
 *     the script, so tiles the uploader adds are tagged too.
 *   - Under the photos: the held proofs with the space they take, when they go, Put back, and once
 *     the gallery is delivered, Delete held photos (held-photos.php).
 *
 * Both blocks are drawn again after every change (proofs-actions.php sends them), so the page
 * never says something that stopped being true. The script is assets/js/gallery-editor-proofs.js:
 * it also owns Remove on a tile, Deliver (deliver-confirm.php) and Delete gallery, each of which
 * asks the server for its words first (proofs-words.php).
 *
 * Loaded from renderer.php, and from proofs-actions.php when a request needs the blocks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/staff-selections.php';

/**
 * The line above the photos once the picks are in: what the client sees until delivery, or after
 * it that proofs are still in the gallery; with Remove proofs while there are any.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string HTML, '' when there is nothing to say.
 */
function mankai_gallery_editor_proofs_bar_html( $gallery_id, array $gallery ) {
	$counts = mankai_gallery_proof_counts( $gallery_id );
	if ( ! $counts['record'] ) {
		return '';
	}
	$frozen = mankai_gallery_client_view_is_frozen( $gallery );
	if ( $frozen ) {
		$text = mankai_gallery_frozen_empty_notice( $gallery, true );
		$text = '' !== $text ? $text : mankai_gallery_frozen_notice( $gallery );
	} elseif ( $counts['proofs'] ) {
		/* translators: %d: number of proofs still in the delivered gallery */
		$text = sprintf( _n( '%d proof is still in this gallery. Your client sees it with everything else in it.', '%d proofs are still in this gallery. Your client sees them with everything else in it.', $counts['proofs'], 'mankai-crm' ), $counts['proofs'] );
	} else {
		return '';
	}
	$html = '<div class="cp-g-banner cp-g-banner--info cp-g-proofs-bar" role="status"><span class="cp-g-proofs-bar__text">' . esc_html( $text ) . '</span>';
	if ( $counts['proofs'] ) {
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-g-proofs="remove_proofs">' . esc_html__( 'Remove proofs', 'mankai-crm' ) . '</button>';
	}
	return $html . '</div>';
}

/**
 * When a gallery's held proofs go, in a sentence.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param int                 $count      How many are held (one reads "it", more "them").
 * @return string
 */
function mankai_gallery_editor_held_when_text( $gallery_id, array $gallery, $count = 2 ) {
	if ( ! mankai_gallery_was_delivered( $gallery ) ) {
		return _n( 'Removed from the gallery and kept on this site. Your client still sees it until you deliver; after that you can delete it.', 'Removed from the gallery and kept on this site. Your client still sees them until you deliver; after that you can delete them.', $count, 'mankai-crm' );
	}
	$at = mankai_gallery_held_purgeable_at( $gallery_id );
	if ( ! $at ) {
		return _n( 'Removed from the gallery and kept on this site until you delete it or the gallery. This gallery has no closing date, so it is never deleted by itself.', 'Removed from the gallery and kept on this site until you delete them or the gallery. This gallery has no closing date, so they are never deleted by themselves.', $count, 'mankai-crm' );
	}
	if ( $at <= time() ) {
		/* translators: %d: number of days a gallery stays closed before its held proofs are deleted */
		return sprintf( _n( 'Removed from the gallery and kept on this site. The gallery has been closed for more than %d days, so it is deleted within a few hours unless you give the gallery more time.', 'Removed from the gallery and kept on this site. The gallery has been closed for more than %d days, so they are deleted within a few hours unless you give the gallery more time.', $count, 'mankai-crm' ), MANKAI_GALLERY_HELD_DAYS );
	}
	/* translators: 1: a date, e.g. "December 14, 2026", 2: number of days */
	return sprintf( _n( 'Removed from the gallery and kept on this site. It is deleted by itself on %1$s, %2$d days after the gallery closes, unless you give the gallery more time.', 'Removed from the gallery and kept on this site. They are deleted by themselves on %1$s, %2$d days after the gallery closes, unless you give the gallery more time.', $count, 'mankai-crm' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ), $at ), MANKAI_GALLERY_HELD_DAYS );
}

/**
 * The held proofs under the photos: how many and the space they take, when they go, Put all back,
 * Delete held photos once delivered, and each one with its own Put back.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string HTML, '' when nothing is held.
 */
function mankai_gallery_editor_held_html( $gallery_id, array $gallery ) {
	$rows = mankai_gallery_held_rows( $gallery_id );
	if ( ! $rows ) {
		return '';
	}
	$count     = count( $rows );
	$delivered = mankai_gallery_was_delivered( $gallery );
	$originals = 'delivered' === (string) ( $gallery['gallery_status'] ?? '' ); // What a signed address may ask for (image-proxy.php).
	/* translators: 1: number of held proofs, 2: the space they take, e.g. "1.4 GB" */
	$title = sprintf( _n( '%1$d held proof · %2$s', '%1$d held proofs · %2$s', $count, 'mankai-crm' ), $count, mankai_gallery_size_text( mankai_gallery_rows_bytes( $gallery_id, $rows ) ) );

	$html  = '<section class="cp-g-held" aria-label="' . esc_attr__( 'Held proofs', 'mankai-crm' ) . '">';
	$html .= '<div class="cp-g-held__head"><div class="cp-g-held__text">';
	$html .= '<h3 class="cp-g-held__title">' . esc_html( $title ) . '</h3>';
	$html .= '<p class="cp-g-held__desc">' . esc_html( mankai_gallery_editor_held_when_text( $gallery_id, $gallery, $count ) ) . '</p>';
	$html .= '</div><div class="cp-g-held__acts">';
	$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-g-proofs="put_back">' . esc_html( 1 === $count ? __( 'Put back', 'mankai-crm' ) : __( 'Put all back', 'mankai-crm' ) ) . '</button>';
	if ( $delivered ) {
		$html .= '<button type="button" class="crm-btn crm-btn--danger crm-btn--sm" data-cp-g-proofs="delete_held">' . esc_html__( 'Delete held photos', 'mankai-crm' ) . '</button>';
	}
	$html .= '</div></div>';
	$html .= '<details class="cp-g-held__more"><summary class="cp-g-held__toggle"><span class="cp-g-held__chev" aria-hidden="true"></span>' . esc_html__( 'Show held proofs', 'mankai-crm' ) . '</summary>';
	$html .= '<ul class="cp-g-held__list">';
	foreach ( $rows as $row ) {
		$key  = mankai_gallery_row_key( $row );
		$urls = mankai_gallery_staff_row_urls( $gallery_id, $row, $originals );
		/* translators: %s: image number */
		$name  = '' !== (string) ( $row['filename'] ?? '' ) ? (string) $row['filename'] : sprintf( __( 'Image #%s', 'mankai-crm' ), ltrim( $key, 'ab' ) );
		$html .= '<li class="cp-g-held__item">';
		$html .= $urls['thumb']
			? '<img class="cp-g-held__photo" src="' . esc_url( $urls['thumb'] ) . '" alt="" width="44" height="44" loading="lazy" decoding="async" />'
			: '<span class="cp-g-held__photo cp-g-held__photo--empty" aria-hidden="true"></span>';
		$html .= '<span class="cp-g-held__name">' . esc_html( $name ) . '</span>';
		if ( ! empty( $row['client_selected'] ) ) {
			$html .= '<span class="cp-admin-status cp-admin-status--success">' . esc_html__( 'Picked', 'mankai-crm' ) . '</span>';
		}
		/* translators: %s: a file name */
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-g-proofs="put_back" data-key="' . esc_attr( $key ) . '" aria-label="' . esc_attr( sprintf( __( 'Put %s back', 'mankai-crm' ), $name ) ) . '">' . esc_html__( 'Put back', 'mankai-crm' ) . '</button>';
		$html .= '</li>';
	}
	return $html . '</ul></details></section>';
}

/**
 * What the script needs to redraw after a change: both blocks, and which tiles are proofs.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{bar:string,held:string,proofs:string[],tags:bool}
 */
function mankai_gallery_editor_proofs_state( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	$gallery    = is_array( $gallery ) ? $gallery : array();
	$record     = mankai_gallery_pick_record( $gallery_id );
	$proofs     = array();
	foreach ( $record ? (array) mankai_portal_get_gallery_images( $gallery_id ) : array() as $row ) {
		if ( mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) {
			$proofs[] = mankai_gallery_row_key( $row );
		}
	}
	return array(
		'bar'    => $gallery ? mankai_gallery_editor_proofs_bar_html( $gallery_id, $gallery ) : '',
		'held'   => $gallery ? mankai_gallery_editor_held_html( $gallery_id, $gallery ) : '',
		'proofs' => $proofs,
		'tags'   => (bool) $proofs, // With no proof left in it, every tile is new: nothing to tell apart.
	);
}

/**
 * Echo one of the two blocks' holders (the script redraws inside them) with its first drawing.
 *
 * @param string              $which      'bar' (above the photos) or 'held' (under them).
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return void
 */
function mankai_gallery_editor_echo_proofs_block( $which, $gallery_id, array $gallery ) {
	$html = 'held' === $which ? mankai_gallery_editor_held_html( $gallery_id, $gallery ) : mankai_gallery_editor_proofs_bar_html( $gallery_id, $gallery );
	echo '<div class="cp-g-proofs-slot" data-cp-g-proofs-slot="' . esc_attr( 'held' === $which ? 'held' : 'bar' ) . '">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both builders escape every part.
}

/**
 * Queue the editor's proofs script for the page footer, with its data.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $ajax_nonce Nonce for the editor's AJAX actions (mankai_portal_gallery_nonce).
 * @return void
 */
function mankai_gallery_editor_proofs_enqueue( $gallery_id, $ajax_nonce ) {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_script_is( 'mankai-gallery-editor-proofs', 'enqueued' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue(); // Deliver's dialog arrives by AJAX.
	}
	$state = mankai_gallery_editor_proofs_state( $gallery_id );
	$js    = 'assets/js/gallery-editor-proofs.js';
	wp_enqueue_script( 'mankai-gallery-editor-proofs', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-gallery-editor-proofs',
		'cpGalleryEditorProofs',
		array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => (string) $ajax_nonce,
			'galleryId' => absint( $gallery_id ),
			'proofs'    => $state['proofs'],
			'tags'      => $state['tags'],
			'i18n'      => array(
				'proof'       => __( 'Proof', 'mankai-crm' ),
				'added'       => __( 'New', 'mankai-crm' ),
				'cancel'      => __( 'Cancel', 'mankai-crm' ),
				'ok'          => __( 'OK', 'mankai-crm' ),
				'done'        => __( 'Done', 'mankai-crm' ),
				'error'       => __( 'Not done', 'mankai-crm' ),
				'failed'      => __( 'Couldn’t reach the site. Check your connection and try again.', 'mankai-crm' ),
				'working'     => __( 'Working…', 'mankai-crm' ),
				'featureHint' => __( 'Hover over an image and click the star icon to select your featured image.', 'mankai-crm' ),
			),
		)
	);
}
