<?php
/**
 * Client galleries list: the gallery query and the pieces mankai_portal_render_galleries_list_page() (gallery-list.php)
 * prints: the empty state and one card per gallery, a locked one with its password form or an open one that links
 * to the gallery.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every gallery the gallery page opens for this client, newest first: proofing and delivered, with a
 * session of theirs or none (client-galleries.php). One past its closing date stays, marked closed: its
 * page says so and offers Ask for more time.
 *
 * @param int $user_id The signed-in client.
 * @return array<int,array<string,mixed>> Gallery records.
 */
function mankai_portal_gal_list_galleries( $user_id ) {
	return function_exists( 'mankai_portal_client_gallery_records' ) ? mankai_portal_client_gallery_records( $user_id, array( 'published', 'delivered' ) ) : array();
}

/**
 * The card shown when the client has no gallery yet. The card is left open at its end tag: the caller
 * closes the page.
 *
 * @return string HTML.
 */
function mankai_portal_gal_list_empty_html() {
	$html = '<div class="cp-card cp-gal-list-empty">';
	if ( function_exists( 'mankai_illust_markup' ) ) {
		$html .= mankai_illust_markup( 'empty-gallery', array( 'placement' => 'empty' ) );
	} else {
		$html .= '<svg class="cp-gal-list-empty__icon" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
	}
	$html .= '<p class="cp-muted cp-gal-list-empty__lead">' . esc_html__( 'No galleries available yet.', 'mankai-crm' ) . '</p>';
	$html .= '<p class="cp-muted cp-gal-list-empty__hint">' . esc_html__( 'Your photographer will share your galleries here when they are ready.', 'mankai-crm' ) . '</p>';
	$html .= '</div>';

	return $html;
}

/**
 * One gallery in the list: a list item holding its locked card (password form) or its open card (link).
 *
 * @param array<string,mixed> $g Gallery record.
 * @return string HTML.
 */
function mankai_portal_gal_list_item_html( $g ) {
	$gallery_id = (int) $g['ID'];
	$title      = $g['post_title'] ? $g['post_title'] : __( 'Gallery', 'mankai-crm' );
	$stored_pw  = (string) ( $g['gallery_password'] ?? '' );
	$is_locked  = '' !== $stored_pw && ! mankai_portal_gallery_is_unlocked( $gallery_id, $stored_pw );
	$g_images   = mankai_gallery_visible_rows( mankai_gallery_client_rows( $gallery_id, $g ) ); // What the client sees (galleries/client-view.php); videos only with the video module (media-kind.php).
	$img_count  = count( $g_images );
	// No photo where the image server would refuse this viewer (closed past its date, locked by a password, not
	// theirs): the card asks it the same question, so it never shows a broken picture (image-proxy.php).
	$may_see   = ! function_exists( 'mankai_portal_gallery_image_request_authorized' ) || mankai_portal_gallery_image_request_authorized( $gallery_id, get_current_user_id(), '' );
	$cover_url = $may_see ? mankai_portal_gallery_cover_image_url( $gallery_id, $g, 'thumb', false, '' ) : '';
	$cover_url = '' !== $cover_url || ! $may_see ? $cover_url : mankai_portal_gal_list_first_photo_url( $gallery_id, $g, $g_images );
	// Covers are gallery photos: protected like the gallery (a locked cover's blur is only CSS).
	$protect = mankai_portal_gallery_protect_photos( $g, '' !== $cover_url );

	// Session info.
	$session_id    = (int) ( $g['session_id'] ?? 0 );
	$session_title = $session_id ? get_the_title( $session_id ) : '';
	$session_date  = $session_id ? (string) get_post_meta( $session_id, 'mankai_session_date', true ) : '';
	$date_str      = $session_date ? date_i18n( get_option( 'date_format' ), strtotime( $session_date ) ) : '';

	$gallery_url = function_exists( 'mankai_portal_get_view_gallery_url' )
		? mankai_portal_get_view_gallery_url( $gallery_id )
		: home_url( '/galleries/view/?gallery_id=' . $gallery_id );

	$item = array(
		'gallery_id'    => $gallery_id,
		'title'         => $title,
		'g_images'      => $g_images,
		'img_count'     => $img_count,
		'cover_url'     => $cover_url,
		'protect'       => $protect,
		'session_title' => $session_title,
		'date_str'      => $date_str,
		'gallery_url'   => $gallery_url,
	);

	return '<li>' . ( $is_locked ? mankai_portal_gal_list_locked_card_html( $item ) : mankai_portal_gal_list_open_card_html( $g, $item ) ) . '</li>';
}

/**
 * A card's cover when staff chose none: the gallery's first photo, served the way its client sees it
 * (watermarked when the gallery is), as the gallery page's own header does.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<string,mixed>            $g          Gallery record.
 * @param array<int,array<string,mixed>> $images     The rows the client sees.
 * @return string '' when it has no photo.
 */
function mankai_portal_gal_list_first_photo_url( $gallery_id, array $g, array $images ) {
	$photos = function_exists( 'mankai_gallery_photo_rows' ) ? mankai_gallery_photo_rows( $images ) : $images;
	if ( ! $photos || ! function_exists( 'mankai_portal_gallery_images_for_client_ui' ) ) {
		return '';
	}
	$rows = mankai_portal_gallery_images_for_client_ui( array( reset( $photos ) ), $gallery_id, $g, false, '' );
	return (string) ( $rows[0]['client_thumb_url'] ?? '' );
}

/**
 * The card of a password-protected gallery that is still locked: its blurred cover, a lock and the
 * password form, with no link to the gallery.
 *
 * @param array<string,mixed> $item mankai_portal_gal_list_item_html()'s values for this gallery.
 * @return string HTML.
 */
function mankai_portal_gal_list_locked_card_html( array $item ) {
	$gallery_id = $item['gallery_id'];
	$title      = $item['title'];
	$cover_url  = $item['cover_url'];
	$protect    = $item['protect'];

	// Locked card: show form, no link.
	$html  = '<div class="cp-doc-hub-card cp-gal-card cp-gal-card--locked">';
	$html .= '<div class="cp-gal-card__thumb"' . mankai_portal_gallery_protect_attr( $protect ) . ' aria-hidden="true">';
	$html .= '<div class="cp-gal-card__thumb-inner cp-gal-card__cover">';
	if ( $cover_url ) {
		$html .= '<img class="cp-gal-card__img cp-gal-card__img--locked" src="' . esc_url( $cover_url ) . '" alt="" loading="lazy"' . ( 'on' === $protect ? ' draggable="false"' : '' ) . ' />';
	} else {
		$html .= '<div class="cp-gal-card__cover-placeholder"><svg class="cp-gal-card__placeholder-graphic cp-gal-card__placeholder-graphic--muted" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></div>';
	}
	$html .= '<div class="cp-gal-card__lock">';
	$html .= '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
	$html .= '<p>' . esc_html__( 'Locked', 'mankai-crm' ) . '</p>';
	$html .= '</div>';
	$html .= '</div></div>';

	$html .= '<div class="cp-doc-hub-card__body">';
	$html .= '<span class="cp-doc-hub-card__title">' . esc_html( $title ) . '</span>';
	$html .= '<span class="cp-doc-hub-card__subtitle">' . esc_html__( 'Password protected', 'mankai-crm' ) . '</span>';
	$html .= '<div class="cp-gal-card__unlock">';
	$html .= '<form class="cp-gal-pw-form" method="post">';
	$html .= wp_nonce_field( 'mankai_gallery_pw_' . $gallery_id, 'cp_gal_pw_nonce', false, false );
	$html .= '<input type="hidden" name="cp_gallery_id" value="' . esc_attr( (string) $gallery_id ) . '" />';
	$html .= '<p>' . esc_html__( 'Enter the gallery password to unlock.', 'mankai-crm' ) . '</p>';
	$html .= '<div class="cp-gal-pw-row">';
	$html .= '<input class="cp-gal-pw-input" type="password" name="cp_gallery_password" placeholder="' . esc_attr__( 'Gallery password', 'mankai-crm' ) . '" required />';
	$html .= '<button class="cp-gal-pw-btn" type="submit" name="cp_gallery_pw_submit" value="1">' . esc_html__( 'Unlock', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '</form>';
	$html .= '</div>';
	$html .= '</div>';

	$html .= '</div>';

	return $html;
}

/**
 * The card of a gallery the client can open: its cover, status pills, name, a line of what it holds,
 * and a link to the gallery.
 *
 * @param array<string,mixed> $g    Gallery record.
 * @param array<string,mixed> $item mankai_portal_gal_list_item_html()'s values for this gallery.
 * @return string HTML.
 */
function mankai_portal_gal_list_open_card_html( array $g, array $item ) {
	$title       = $item['title'];
	$cover_url   = $item['cover_url'];
	$protect     = $item['protect'];
	$gallery_url = $item['gallery_url'];

	$subtitle  = mankai_portal_gal_list_subtitle( $item );
	$pill_html = mankai_portal_gal_list_pills_html( $g, $item['gallery_id'] );

	$html  = '<a class="cp-doc-hub-card cp-gal-card" href="' . esc_url( $gallery_url ) . '" aria-label="' . esc_attr( $title ) . '">';
	$html .= '<div class="cp-gal-card__thumb"' . mankai_portal_gallery_protect_attr( $protect ) . ' aria-hidden="true">';
	$html .= '<div class="cp-gal-card__thumb-inner cp-gal-card__cover">';
	if ( $cover_url ) {
		$show_prot = 'on' === $protect;
		$img_attrs = 'class="cp-gal-card__img" src="' . esc_url( $cover_url ) . '" alt="' . esc_attr( $title ) . '" loading="lazy"';
		if ( $show_prot ) {
			$img_attrs .= ' draggable="false"';
		}
		$html .= '<img ' . $img_attrs . ' />';
		if ( $show_prot ) {
			$html .= '<div class="cp-gal-cover-protect" aria-hidden="true"></div>';
		}
	} else {
		$html .= '<div class="cp-gal-card__cover-placeholder"><svg class="cp-gal-card__placeholder-graphic cp-gal-card__placeholder-graphic--soft" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></div>';
	}
	$html .= '</div></div>';

	$html .= '<span class="cp-doc-hub-card__body">';
	if ( '' !== $pill_html ) {
		$html .= '<span class="cp-doc-hub-card__pills">' . $pill_html . '</span>';
	}
	$html .= '<span class="cp-doc-hub-card__title">' . esc_html( $title ) . '</span>';
	$html .= '<span class="cp-doc-hub-card__subtitle">' . esc_html( $subtitle ) . '</span>';
	$html .= '<span class="cp-doc-hub-card__cta">' . esc_html__( 'View gallery', 'mankai-crm' ) . ' <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></span>';
	$html .= '</span>';

	$html .= '</a>';

	return $html;
}

/**
 * The line under an open gallery's name: how many photos and videos, the session and its date.
 *
 * @param array<string,mixed> $item mankai_portal_gal_list_item_html()'s values for this gallery.
 * @return string
 */
function mankai_portal_gal_list_subtitle( array $item ) {
	$sub_parts = array();
	if ( $item['img_count'] > 0 ) {
		$sub_parts[] = mankai_gallery_media_count_text( $item['g_images'] ); // "12 photos", or "12 photos and 2 videos".
	}
	if ( $item['session_title'] ) {
		$sub_parts[] = $item['session_title'];
	}
	if ( $item['date_str'] ) {
		$sub_parts[] = $item['date_str'];
	}

	return $sub_parts ? implode( ' · ', $sub_parts ) : __( 'Proofing gallery', 'mankai-crm' );
}

/**
 * The status pills on an open gallery's card: Ready to download, Editing in progress or Proofing, and
 * how long it is available. Past its closing date only that last pill shows, saying it has closed.
 *
 * @param array<string,mixed> $g          Gallery record.
 * @param int                 $gallery_id Gallery post ID.
 * @return string HTML, '' when there is nothing to show.
 */
function mankai_portal_gal_list_pills_html( array $g, $gallery_id ) {
	$g_status = mankai_portal_gallery_is_expired( $g ) ? 'closed' : (string) ( $g['gallery_status'] ?? '' );

	$pill_html = '';
	if ( 'delivered' === $g_status ) {
		$pill_html = '<span class="cp-doc-hub-card__pill cp-doc-hub-card__pill--status"><span class="cp-pill cp-pill--g-ready">' . esc_html__( 'Ready to download', 'mankai-crm' ) . '</span></span>';
	} elseif ( 'published' === $g_status ) {
		// Submitting never delivers, so any submitted gallery is mid-edit.
		$is_submitted = (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );
		if ( $is_submitted ) {
			$pill_html = '<span class="cp-doc-hub-card__pill cp-doc-hub-card__pill--status"><span class="cp-pill cp-pill--pending">' . esc_html__( 'Editing in progress', 'mankai-crm' ) . '</span></span>';
		} else {
			$pill_html = '<span class="cp-doc-hub-card__pill cp-doc-hub-card__pill--status"><span class="cp-pill cp-pill--doc-type">' . esc_html__( 'Proofing', 'mankai-crm' ) . '</span></span>';
		}
	}
	$until_pill = mankai_portal_gallery_until_pill( $g ); // "Available until Oct 28" (galleries/expiry-client.php).
	$pill_html .= '' !== $until_pill ? '<span class="cp-doc-hub-card__pill">' . $until_pill . '</span>' : '';

	return $pill_html;
}
