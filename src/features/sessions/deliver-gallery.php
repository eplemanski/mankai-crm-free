<?php
/**
 * Delivering a session's gallery from the session page (the gallery card's Deliver button and its panel).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Delivers a session's gallery for staff: the gallery linked to the session (a gallery ID that is not the
 * session's is refused), not delivered yet and not blocked. The admin-ajax handler and the browser-drawn sessions
 * screen (src/app/resources/sessions.php) both call it.
 *
 * @param int $session_id Session ID.
 * @param int $gallery_id Gallery ID (0: the session's own).
 * @return array{message:string,gallery_id:int}|WP_Error
 */
function mankai_portal_session_deliver_gallery( $session_id, $gallery_id = 0 ) {
	$session_id = absint( $session_id );
	$linked     = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	$gallery_id = absint( $gallery_id ) ? absint( $gallery_id ) : $linked;
	if ( ! $gallery_id || $gallery_id !== $linked || ! function_exists( 'mankai_portal_deliver_gallery' ) ) {
		return new WP_Error( 'no_gallery', __( 'No gallery found for this session.', 'mankai-crm' ) );
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : null;
	if ( ! $gallery ) {
		return new WP_Error( 'not_found', __( 'Gallery not found.', 'mankai-crm' ) );
	}
	if ( 'delivered' === $gallery['gallery_status'] ) {
		return new WP_Error( 'delivered', __( 'Gallery has already been delivered.', 'mankai-crm' ) );
	}

	if ( function_exists( 'mankai_portal_gallery_staff_deliver_block_reason' ) ) {
		$block = mankai_portal_gallery_staff_deliver_block_reason( $gallery );
		if ( is_wp_error( $block ) ) {
			return $block;
		}
	}

	mankai_portal_deliver_gallery( $gallery_id );

	return array(
		'message'    => __( 'Gallery delivered! The client has been notified by email.', 'mankai-crm' ),
		'gallery_id' => $gallery_id,
	);
}
