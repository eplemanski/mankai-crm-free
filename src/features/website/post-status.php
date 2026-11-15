<?php
/**
 * The status a Website editor save may give a post.
 *
 * The testimonial, blog post and Session group page editors post a status chosen on the page.
 * wp_insert_post() and wp_update_post() don't check it against the person's capabilities (only
 * WordPress's own editor screens do), so the editors call this first: publishing, scheduling
 * and making a post private take the post type's publish_posts capability, and without it
 * the post goes to review (pending) instead, as it does in the WordPress editor.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The status to save: the one asked for, or pending when the person may not publish.
 *
 * A post already in the asked-for status keeps it (saving it again changes nothing).
 *
 * @param string $status    Status asked for (a sanitized key).
 * @param string $post_type Post type being saved.
 * @param int    $post_id   Post ID, 0 for a new post.
 * @return string
 */
function mankai_website_permitted_post_status( $status, $post_type, $post_id = 0 ) {
	$status = (string) $status;
	if ( ! in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
		return $status;
	}
	$pto = get_post_type_object( (string) $post_type );
	if ( $pto && current_user_can( $pto->cap->publish_posts ) ) {
		return $status;
	}
	if ( $post_id > 0 && get_post_status( $post_id ) === $status ) {
		return $status;
	}
	return 'pending';
}
