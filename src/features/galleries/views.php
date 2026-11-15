<?php
/**
 * The first time a client opens their gallery. Kept so the studio can see that the photos
 * were looked at; nothing is kept about later visits, or about which photos were viewed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Record that the gallery's client opened it, once per client per gallery. Staff looking at
 * the client view never count, nor does anyone who isn't the gallery's own client (a share
 * link visitor has no account to count).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $viewer_id  The signed-in user looking at it.
 * @return bool True when this was the client's first view.
 */
function mankai_portal_gallery_record_view( $gallery_id, $viewer_id ) {
	$gallery_id = absint( $gallery_id );
	$viewer_id  = absint( $viewer_id );
	$cpt        = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	if ( ! $gallery_id || ! $viewer_id || get_post_type( $gallery_id ) !== $cpt ) {
		return false;
	}
	if ( user_can( $viewer_id, 'manage_options' ) || user_can( $viewer_id, 'edit_posts' ) ) {
		return false;
	}
	if ( absint( get_post_meta( $gallery_id, 'mankai_client_user_id', true ) ) !== $viewer_id ) {
		return false;
	}

	// One marker per client, so a gallery handed to someone else counts their first look too.
	$key = '_mankai_first_view_' . $viewer_id;
	if ( '' !== (string) get_post_meta( $gallery_id, $key, true ) ) {
		return false;
	}
	// Two tabs opening at once: only one of them records it.
	$lock = 'mankai_portal_gallery_view_' . $gallery_id . '_' . $viewer_id;
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, 30 ) ) {
		return false;
	}
	$first = add_post_meta( $gallery_id, $key, current_time( 'mysql' ), true );
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( $lock );
	}
	if ( ! $first ) {
		return false;
	}

	/**
	 * The gallery's client opened it for the first time.
	 *
	 * @param int $gallery_id Gallery post ID.
	 * @param int $viewer_id  The client's user ID.
	 */
	do_action( 'mankai_portal_gallery_viewed', $gallery_id, $viewer_id );
	return true;
}
