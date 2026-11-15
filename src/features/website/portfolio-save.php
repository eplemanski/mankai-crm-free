<?php
/**
 * Saving a portfolio item (public gallery): the fields of the editor's form, as an array, written to the post.
 * The editor's form handlers (portfolio.php) and the browser-drawn editor's save (src/app/resources/website-editors.php)
 * both call mankai_website_save_portfolio(), so the two store exactly the same thing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save the posted fields of a portfolio item. The caller has checked the nonce (or the dispatcher has); this checks
 * the post and the person's right to edit it.
 *
 * @param int                 $post_id Portfolio post ID.
 * @param array<string,mixed> $in      The form's fields as the editor posts them, not slashed.
 * @return true|\WP_Error
 */
function mankai_website_save_portfolio( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || 'mankai_portfolio' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'invalid_post', __( 'Invalid portfolio post.', 'mankai-crm' ) );
	}
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'forbidden', __( 'You cannot edit this gallery.', 'mankai-crm' ) );
	}

	$title  = isset( $in['post_title'] ) ? sanitize_text_field( $in['post_title'] ) : '';
	$status = isset( $in['post_status'] ) ? sanitize_key( $in['post_status'] ) : 'draft';
	if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
		$status = 'draft';
	}

	$updated = wp_update_post(
		array(
			'ID'          => $post_id,
			'post_title'  => $title,
			'post_status' => $status,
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

	if ( isset( $in['tax_mankai_session_type'] ) ) {
		$raw = map_deep( $in['tax_mankai_session_type'], 'absint' );
		if ( is_array( $raw ) ) {
			$term_ids = array_values( array_filter( array_map( 'absint', $raw ) ) );
		} else {
			$tid      = absint( $raw );
			$term_ids = $tid > 0 ? array( $tid ) : array();
		}
		wp_set_post_terms( $post_id, $term_ids, 'mankai_session_type', false );
	} else {
		wp_set_post_terms( $post_id, array(), 'mankai_session_type' );
	}

	mankai_website_persist_portfolio_meta( $post_id, $in );

	// One title only: keep legacy heading meta mirrored to the post title.
	update_post_meta( $post_id, '_mankai_gallery_heading', $title );

	return true;
}

/**
 * Persist a portfolio item's meta from the editor's fields. Caller has checked the person may edit the post.
 *
 * `_mankai_gallery_images` is stored only as a sanitized CSV of absint attachment IDs.
 *
 * @param int                 $post_id Portfolio post ID.
 * @param array<string,mixed> $in      The form's fields, not slashed.
 */
function mankai_website_persist_portfolio_meta( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return;
	}

	if ( isset( $in['_mankai_gallery_images'] ) ) {
		$ids = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( $in['_mankai_gallery_images'] ) ) ) );
		update_post_meta( $post_id, '_mankai_gallery_images', implode( ',', $ids ) );
	}

	if ( isset( $in['_mankai_gallery_layout'] ) ) {
		$layout = sanitize_text_field( $in['_mankai_gallery_layout'] );
		if ( in_array( $layout, array( 'masonry', 'grid' ), true ) ) {
			update_post_meta( $post_id, '_mankai_gallery_layout', $layout );
		}
	}

	$simple_text = array( '_mankai_gallery_cta_eyebrow', '_mankai_gallery_cta_heading', '_mankai_gallery_cta_text' );
	foreach ( $simple_text as $key ) {
		if ( isset( $in[ $key ] ) ) {
			update_post_meta( $post_id, $key, sanitize_text_field( $in[ $key ] ) );
		}
	}

	if ( isset( $in['_mankai_gallery_cta_url'] ) ) {
		update_post_meta( $post_id, '_mankai_gallery_cta_url', esc_url_raw( $in['_mankai_gallery_cta_url'] ) );
	}

	if ( isset( $in['_mankai_gallery_cta_image'] ) ) {
		$cta_img = absint( $in['_mankai_gallery_cta_image'] );
		if ( $cta_img && 'attachment' !== get_post_type( $cta_img ) ) {
			$cta_img = 0;
		}
		if ( $cta_img ) {
			update_post_meta( $post_id, '_mankai_gallery_cta_image', $cta_img );
		} else {
			delete_post_meta( $post_id, '_mankai_gallery_cta_image' );
		}
	}

	if ( isset( $in['_mankai_gallery_heading'] ) ) {
		update_post_meta( $post_id, '_mankai_gallery_heading', sanitize_text_field( $in['_mankai_gallery_heading'] ) );
	}
	if ( isset( $in['_mankai_gallery_description'] ) ) {
		update_post_meta( $post_id, '_mankai_gallery_description', wp_kses_post( $in['_mankai_gallery_description'] ) );
	}

	// D15: up to six {label, value} rows for a page builder's own fact list.
	// The rail keeps the fields in the DOM in every mode (hidden, not deleted),
	// so this always reads whatever the form posted.
	if ( isset( $in['_mankai_project_facts'] ) && is_array( $in['_mankai_project_facts'] ) ) {
		$clean = function_exists( 'mankai_website_sanitize_project_facts' ) ? mankai_website_sanitize_project_facts( $in['_mankai_project_facts'] ) : '';
		update_post_meta( $post_id, '_mankai_project_facts', wp_slash( $clean ) ); // JSON: slashed, since update_post_meta() unslashes.
	}
}
