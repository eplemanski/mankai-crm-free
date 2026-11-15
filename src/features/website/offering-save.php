<?php
/**
 * Saving a Session group page: the fields of the editor's form, as an array, written to the post. The editor's
 * form handlers (offerings.php) and the browser-drawn editor's save (src/app/resources/website-editors.php) both
 * call mankai_website_save_offering(), so the two store exactly the same thing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save the posted fields of a Session group page. The caller has checked the nonce (or the dispatcher has); this
 * checks the post and the person's right to edit it.
 *
 * @param int                 $post_id Session post ID.
 * @param array<string,mixed> $in      The form's fields as the editor posts them, not slashed.
 * @return true|\WP_Error
 */
function mankai_website_save_offering( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || 'mankai_session' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'invalid_post', __( 'Invalid Session group page.', 'mankai-crm' ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'forbidden', __( 'You cannot edit this Session group page.', 'mankai-crm' ) );
	}

	$title   = isset( $in['post_title'] ) ? sanitize_text_field( $in['post_title'] ) : '';
	$content = isset( $in['post_content'] ) ? wp_kses_post( $in['post_content'] ) : '';
	$excerpt = isset( $in['post_excerpt'] ) ? sanitize_textarea_field( $in['post_excerpt'] ) : '';
	$status  = isset( $in['post_status'] ) ? sanitize_key( $in['post_status'] ) : 'draft';
	if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
		$status = 'draft';
	}
	$status = mankai_website_permitted_post_status( $status, 'mankai_session', $post_id );

	$updated = wp_update_post(
		array(
			'ID'           => $post_id,
			'post_title'   => $title,
			'post_content' => $content,
			'post_excerpt' => $excerpt,
			'post_status'  => $status,
		),
		true
	);
	if ( is_wp_error( $updated ) ) {
		return $updated;
	}

	if ( isset( $in['_thumbnail_id'] ) ) {
		$tid = absint( $in['_thumbnail_id'] );
		if ( $tid ) {
			set_post_thumbnail( $post_id, $tid );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}

	if ( isset( $in['tax_mankai_session_type'] ) && is_array( $in['tax_mankai_session_type'] ) ) {
		wp_set_post_terms( $post_id, array_map( 'absint', $in['tax_mankai_session_type'] ), 'mankai_session_type', false );
	} else {
		wp_set_post_terms( $post_id, array(), 'mankai_session_type' );
	}

	mankai_website_persist_offering_meta( $post_id, $in );

	return true;
}

/**
 * Persist a Session group page's meta from the editor's fields. Caller has checked the person may edit the post.
 *
 * `_mankai_st_packages` is written with serialize() of `{ session_type_key, highlight }` rows. `_mankai_packages`
 * is not rewritten.
 *
 * @param int                 $post_id Offering post ID.
 * @param array<string,mixed> $in      The form's fields, not slashed.
 */
function mankai_website_persist_offering_meta( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return;
	}

	$simple_text = array( '_mankai_session_icon', '_mankai_nudge_cta_eyebrow', '_mankai_nudge_cta_heading', '_mankai_nudge_cta_label' );
	foreach ( $simple_text as $key ) {
		if ( isset( $in[ $key ] ) ) {
			update_post_meta( $post_id, $key, sanitize_text_field( $in[ $key ] ) );
		}
	}
	if ( isset( $in['_mankai_price_from'] ) ) {
		update_post_meta( $post_id, '_mankai_price_from', mankai_website_session_format_price_from( sanitize_text_field( $in['_mankai_price_from'] ) ) );
	}

	if ( isset( $in['_mankai_portfolio_gallery_id'] ) ) {
		$gallery_id = absint( $in['_mankai_portfolio_gallery_id'] );
		if ( $gallery_id && 'mankai_portfolio' !== get_post_type( $gallery_id ) ) {
			$gallery_id = 0;
		}

		if ( $gallery_id ) {
			update_post_meta( $post_id, '_mankai_portfolio_gallery_id', $gallery_id );
		} else {
			delete_post_meta( $post_id, '_mankai_portfolio_gallery_id' );
			delete_post_meta( $post_id, '_mankai_portfolio_tab' );
		}
	}

	if ( isset( $in['_mankai_session_gallery'] ) ) {
		$ids = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( $in['_mankai_session_gallery'] ) ) ) );
		update_post_meta( $post_id, '_mankai_session_gallery', implode( ',', $ids ) );
	}

	update_post_meta( $post_id, '_mankai_featured', ! empty( $in['_mankai_featured'] ) ? 1 : 0 );

	if ( isset( $in['_mankai_session_story'] ) ) {
		update_post_meta( $post_id, '_mankai_session_story', wp_kses_post( $in['_mankai_session_story'] ) );
	}

	if ( isset( $in['_mankai_story_label'] ) ) {
		update_post_meta( $post_id, '_mankai_story_label', sanitize_text_field( $in['_mankai_story_label'] ) );
	}

	if ( isset( $in['_mankai_nudge_cta_url'] ) ) {
		update_post_meta( $post_id, '_mankai_nudge_cta_url', esc_url_raw( $in['_mankai_nudge_cta_url'] ) );
	}

	if ( isset( $in['_mankai_nudge_cta_image'] ) ) {
		$nudge_img = absint( $in['_mankai_nudge_cta_image'] );
		if ( $nudge_img && 'attachment' !== get_post_type( $nudge_img ) ) {
			$nudge_img = 0;
		}
		if ( $nudge_img ) {
			update_post_meta( $post_id, '_mankai_nudge_cta_image', $nudge_img );
		} else {
			delete_post_meta( $post_id, '_mankai_nudge_cta_image' );
		}
	}

	mankai_website_persist_st_packages( $post_id, $in );
}
