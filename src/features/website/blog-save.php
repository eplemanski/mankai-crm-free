<?php
/**
 * Saving a blog post: the fields of the editor's form, as an array, written to the post. The editor's form handlers
 * (blog.php) and the browser-drawn editor's save (src/app/resources/website-editors.php) both call
 * mankai_website_save_blog_post(), so the two store exactly the same thing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save the posted fields of a blog post. The caller has checked the nonce (or the dispatcher has); this checks the post
 * and the person's right to edit it.
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $in      The form's fields as the editor posts them, not slashed.
 * @return true|\WP_Error
 */
function mankai_website_save_blog_post( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || 'post' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'invalid_post', __( 'Invalid post.', 'mankai-crm' ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'forbidden', __( 'You cannot edit this post.', 'mankai-crm' ) );
	}

	$update = mankai_website_blog_post_fields( $post_id, $in );
	if ( is_wp_error( $update ) ) {
		return $update;
	}
	$updated = wp_update_post( $update, true );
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

	mankai_website_blog_save_terms( $post_id, $in );
	return true;
}

/**
 * The post fields a save writes: title, content, excerpt, status (as the person may set it), the slug when one is
 * given, and the date when the status is scheduled.
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $in      The form's fields, not slashed.
 * @return array<string,mixed>|\WP_Error The array for wp_update_post(), or the schedule's error.
 */
function mankai_website_blog_post_fields( $post_id, array $in ) {
	$title   = isset( $in['post_title'] ) ? sanitize_text_field( $in['post_title'] ) : '';
	$content = isset( $in['post_content'] ) ? wp_kses_post( $in['post_content'] ) : '';
	$excerpt = isset( $in['post_excerpt'] ) ? sanitize_textarea_field( $in['post_excerpt'] ) : '';
	$status  = isset( $in['post_status'] ) ? sanitize_key( $in['post_status'] ) : 'draft';
	if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
		$status = 'draft';
	}
	$status = mankai_website_permitted_post_status( $status, 'post', $post_id );
	$update = array(
		'ID'           => $post_id,
		'post_title'   => $title,
		'post_content' => $content,
		'post_excerpt' => $excerpt,
		'post_status'  => $status,
	);
	if ( isset( $in['post_name'] ) ) {
		$slug = sanitize_title( $in['post_name'] );
		if ( '' !== $slug ) {
			$update['post_name'] = $slug;
		}
	}

	if ( 'future' === $status ) {
		$raw_schedule = isset( $in['post_schedule'] ) ? sanitize_text_field( $in['post_schedule'] ) : '';
		$parsed       = mankai_website_blog_parse_schedule_datetime( $raw_schedule );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$update['post_date']     = $parsed['local'];
		$update['post_date_gmt'] = $parsed['gmt'];
		$update['edit_date']     = true;
	}
	return $update;
}

/**
 * The post's categories (the site's default when none is given) and tags (cleared when none is posted).
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $in      The form's fields, not slashed.
 * @return void
 */
function mankai_website_blog_save_terms( $post_id, array $in ) {
	$cat_ids = isset( $in['post_category'] ) ? array_map( 'absint', (array) $in['post_category'] ) : array();
	$cat_ids = array_filter( array_unique( $cat_ids ) );
	if ( empty( $cat_ids ) ) {
		$def = (int) get_option( 'default_category' );
		if ( $def ) {
			$cat_ids = array( $def );
		}
	}
	wp_set_post_categories( $post_id, $cat_ids );

	if ( isset( $in['tags_input'] ) ) {
		wp_set_post_tags( $post_id, sanitize_text_field( $in['tags_input'] ), false );
	} else {
		wp_set_post_tags( $post_id, array(), false );
	}
}
