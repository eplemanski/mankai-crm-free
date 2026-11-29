<?php
/**
 * Overview hub: a slide for each gallery the client may open that no session slide shows (one made
 * without a session, or kept on a session that is not one of theirs). Such a gallery appeared
 * nowhere on the Overview. The slide is the leftover quote and invoice slide
 * (mankai_portal_home_render_bill_slide(), dashboard-home.php) with the gallery's stage as its facts.
 *
 * Loaded from dashboard-home.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slides for the client's published and delivered galleries that no session slide holds, newest first.
 *
 * @param int            $user_id    Client user ID.
 * @param array<int,int> $slide_sids The sessions that have a slide.
 * @param int            $index      Starting slide index.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_collect_gallery_slides( $user_id, $slide_sids, $index ) {
	$index = absint( $index );
	$held  = array_flip( array_map( 'absint', (array) $slide_sids ) );
	$out   = array();
	if ( ! function_exists( 'mankai_portal_client_gallery_records' ) || ( function_exists( 'mankai_portal_module_enabled' ) && ! mankai_portal_module_enabled( 'galleries' ) ) ) {
		return $out;
	}
	foreach ( mankai_portal_client_gallery_records( $user_id, array( 'published', 'delivered' ), 100 ) as $gallery ) {
		if ( isset( $held[ absint( $gallery['session_id'] ?? 0 ) ] ) ) {
			continue;
		}
		$slide = mankai_portal_home_render_gallery_slide( $gallery, $index );
		if ( empty( $slide['html'] ) ) {
			continue;
		}
		$out[] = $slide;
		++$index;
	}
	return $out;
}

/**
 * One gallery's slide: its name, where it is for the client (mankai_portal_gallery_client_stage(), the
 * words the session slide's gallery row uses) and Open gallery.
 *
 * @param array<string,mixed> $gallery Gallery record (mankai_portal_get_gallery()).
 * @param int                 $index   Slide index.
 * @return array<string, mixed> The slide, empty when the gallery has no page to open.
 */
function mankai_portal_home_render_gallery_slide( array $gallery, $index ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$url        = $gallery_id && function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $gallery_id ) : '';
	if ( '' === $url ) {
		return array();
	}
	$stage = function_exists( 'mankai_portal_gallery_client_stage' ) ? mankai_portal_gallery_client_stage( $gallery ) : array();
	$title = mankai_portal_home_plain_copy( (string) ( $gallery['post_title'] ?? '' ) );
	return mankai_portal_home_render_bill_slide(
		'gallery',
		array(
			'title'      => '' !== $title ? $title : __( 'Gallery', 'mankai-crm' ),
			'kicker'     => __( 'Gallery', 'mankai-crm' ),
			'cta'        => __( 'Open gallery', 'mankai-crm' ),
			'icon'       => 'gallery',
			'fact_a'     => (string) ( $stage['title'] ?? '' ),
			'fact_b'     => (string) ( $stage['sub'] ?? '' ),
			'url'        => mankai_portal_home_with_surface( $url ),
			'cover'      => mankai_portal_home_bill_cover_url(),
			'gallery_id' => $gallery_id,
		),
		$index
	);
}
