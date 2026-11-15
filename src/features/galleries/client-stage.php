<?php
/**
 * Where a gallery is, for its client: one reader for every client screen, so the home screen,
 * the session page and the gallery page never disagree (a proofing gallery used to say "Gallery
 * ready" on the home screen while the gallery said "We're editing your photos").
 *
 * Stages, and what the client reads:
 *   preparing  not published yet                     "Gallery · Not ready yet"
 *   choose     proofing, picks not sent yet           "Choose your favorites · Pick up to 25 photos"
 *   editing    picks sent, photographer is editing    "We're editing your photos · You picked 4 photos"
 *   viewing    finished photos to look at, no picks   "Your gallery is ready to view"
 *   ready      delivered                               "Your photos are ready · 6 photos to download"
 *   closed     past its closing date (expiry.php)      "This gallery has closed · Closed after Oct 28"
 *              (the second part is its pill's words: "Downloads ended Oct 28" in view-only mode)
 *
 * Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The gallery's stage for its client, with the words and the row tone the client screens show.
 *
 * @param array<string,mixed>|null $gallery Gallery record (mankai_portal_get_gallery()).
 * @return array{key: string, tone: string, title: string, sub: string, cta: string}
 */
function mankai_portal_gallery_client_stage( $gallery ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : 0 );
	$status     = is_array( $gallery ) ? (string) ( $gallery['gallery_status'] ?? '' ) : '';
	$stage      = static function ( $key, $tone, $title, $sub, $cta ) {
		return compact( 'key', 'tone', 'title', 'sub', 'cta' );
	};
	if ( ! $gallery_id || ! in_array( $status, array( 'published', 'delivered' ), true ) ) {
		return $stage( 'preparing', 'idle', __( 'Gallery', 'mankai-crm' ), __( 'Not ready yet', 'mankai-crm' ), '' );
	}
	// Past its closing date it is closed, whatever it was before: the closed page's heading and
	// the pill's words (expiry-client.php). View opens its closed page, or the view-only notice
	// in that mode, both with Ask for more time.
	if ( function_exists( 'mankai_portal_gallery_is_expired' ) && mankai_portal_gallery_is_expired( $gallery ) ) {
		$until = function_exists( 'mankai_portal_gallery_until_text' ) ? mankai_portal_gallery_until_text( $gallery ) : '';
		return $stage( 'closed', 'danger', __( 'This gallery has closed', 'mankai-crm' ), $until, __( 'View', 'mankai-crm' ) );
	}

	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? (array) mankai_portal_get_gallery_images( $gallery_id ) : array();
	$count  = function_exists( 'mankai_gallery_photo_rows' ) ? count( mankai_gallery_photo_rows( $images ) ) : count( $images ); // Photos: a video is never picked.
	$picked = count( array_filter( array_column( $images, 'client_selected' ) ) );
	/* translators: %d: number of photos */
	$media = function_exists( 'mankai_gallery_media_count_text' ) ? mankai_gallery_media_count_text( $images ) : sprintf( _n( '%d photo', '%d photos', $count, 'mankai-crm' ), $count ); // "7 photos and 1 video" with the video module.

	if ( 'delivered' === $status ) {
		/* translators: %s: what the gallery holds, e.g. "7 photos" or "7 photos and 1 video" */
		return $stage( 'ready', 'ok', __( 'Your photos are ready', 'mankai-crm' ), sprintf( __( '%s to download', 'mankai-crm' ), $media ), __( 'Open', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_gallery_needs_client_selections( $gallery ) ) {
		return $stage( 'viewing', 'info', __( 'Your gallery is ready to view', 'mankai-crm' ), $media, __( 'Open', 'mankai-crm' ) );
	}

	$sent = get_post_meta( $gallery_id, 'mankai_selections_locked', true )
		|| ( get_post_meta( $gallery_id, 'mankai_selections_submitted', true ) && mankai_portal_gallery_extras_owed( $gallery, $picked ) <= 0 );
	if ( $sent ) {
		// The number sent, whatever proofs the photographer has removed since (pick-record.php).
		$picked = mankai_portal_gallery_picks_sent( $gallery_id, $picked );
		/* translators: %d: number of photos the client picked */
		$sub = $picked > 0 ? sprintf( _n( 'You picked %d photo', 'You picked %d photos', $picked, 'mankai-crm' ), $picked ) : __( 'Your picks are in', 'mankai-crm' );
		return $stage( 'editing', 'wait', __( 'We’re editing your photos', 'mankai-crm' ), $sub, __( 'View', 'mankai-crm' ) );
	}

	$included = function_exists( 'mankai_portal_resolve_included_images_for_gallery' ) ? (int) mankai_portal_resolve_included_images_for_gallery( $gallery ) : 0;
	$sub      = $included > 0
		/* translators: %d: number of photos the client can pick */
		? sprintf( _n( 'Pick %d photo', 'Pick up to %d photos', $included, 'mankai-crm' ), $included )
		/* translators: %d: number of photos in the gallery */
		: sprintf( _n( '%d photo to choose from', '%d photos to choose from', $count, 'mankai-crm' ), $count );
	return $stage( 'choose', 'info', __( 'Choose your favorites', 'mankai-crm' ), $sub, __( 'Choose', 'mankai-crm' ) );
}
