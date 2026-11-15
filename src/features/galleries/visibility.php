<?php
/**
 * A gallery's Published and Public link switches in its editor, saved the moment they change
 * (AJAX mankai_portal_gallery_set_visibility: nonce mankai_portal_gallery_nonce, staff only). Switching
 * Published on is the exception: it asks first, and the confirmed request publishes
 * (mankai_gallery_ajax_publish_now(), publish-confirm.php).
 *
 * Switching Published off and on again keeps a delivered gallery delivered
 * (mankai_portal_gallery_set_published_flag()).
 *
 * Moved out of domain.php. Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_portal_gallery_set_visibility', 'mankai_portal_ajax_gallery_set_visibility' );

/**
 * Published UI is on for published and delivered galleries.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{status:string,published:bool,can_deliver:bool,public_link:bool,public_url:string}
 */
function mankai_portal_gallery_visibility_payload( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$status     = (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	$token      = (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
	$url        = '';
	if ( $token && function_exists( 'mankai_portal_gallery_get_public_url' ) ) {
		$got = mankai_portal_gallery_get_public_url( $gallery_id );
		$url = $got ? (string) $got : '';
	}

	return array(
		'status'      => $status,
		'published'   => in_array( $status, array( 'published', 'delivered' ), true ),
		'can_deliver' => 'published' === $status && ! mankai_portal_gallery_requires_selection_submit_before_deliver( $gallery_id ),
		'public_link' => '' !== $token,
		'public_url'  => $url,
	);
}

/**
 * The Published switch. Off makes the gallery a draft and remembers what it was. On publishes a
 * draft, except a gallery that was delivered: that goes straight back to delivered, without the
 * publish hook, so it never reopens for picks or emails "your photos are ready to pick". A
 * published or delivered gallery stays as it is.
 *
 * "Was delivered" is the status the switch remembered (`_mankai_gallery_unpublished_from`), or a
 * delivered_at, for galleries switched off before it remembered.
 *
 * @param int  $gallery_id     Gallery post ID.
 * @param bool $want_published Whether the Published switch is on.
 * @return void
 */
function mankai_portal_gallery_set_published_flag( $gallery_id, $want_published ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}

	$current = (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	if ( ! $want_published ) {
		if ( in_array( $current, array( 'published', 'delivered', 'archived' ), true ) ) {
			update_post_meta( $gallery_id, '_mankai_gallery_unpublished_from', $current );
			update_post_meta( $gallery_id, 'mankai_gallery_status', 'draft' );
		}
		return;
	}
	if ( 'delivered' === $current || 'published' === $current ) {
		return;
	}
	$was = (string) get_post_meta( $gallery_id, '_mankai_gallery_unpublished_from', true );
	delete_post_meta( $gallery_id, '_mankai_gallery_unpublished_from' );
	if ( 'delivered' === $was || '' !== (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true ) ) {
		update_post_meta( $gallery_id, 'mankai_gallery_status', 'delivered' );
		return;
	}
	if ( function_exists( 'mankai_portal_publish_gallery' ) ) {
		mankai_portal_publish_gallery( $gallery_id );
	}
}

/**
 * Mint or drop the public-link token.
 *
 * @param int  $gallery_id   Gallery post ID.
 * @param bool $wants_public Whether the Public link switch is on.
 */
function mankai_portal_gallery_set_public_link_flag( $gallery_id, $wants_public ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}

	$has_token = '' !== (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
	if ( $wants_public && ! $has_token && function_exists( 'mankai_portal_gallery_ensure_public_token' ) ) {
		mankai_portal_gallery_ensure_public_token( $gallery_id );
	} elseif ( ! $wants_public && $has_token ) {
		delete_post_meta( $gallery_id, 'mankai_gallery_public_token' );
	}
}

/**
 * AJAX handler: save Published or Public link immediately.
 */
function mankai_portal_ajax_gallery_set_visibility() {
	check_ajax_referer( 'mankai_portal_gallery_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change this gallery.', 'mankai-crm' ) ), 403 );
	}

	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$field      = sanitize_key( (string) wp_unslash( $_POST['field'] ?? '' ) );
	$raw_value  = sanitize_text_field( (string) wp_unslash( $_POST['value'] ?? '0' ) );
	$value      = in_array( $raw_value, array( '1', 'true', 'on' ), true );

	if ( ! $gallery_id || ! in_array( $field, array( 'published', 'public_link' ), true ) ) {
		wp_send_json_error( array( 'message' => __( 'That change isn’t possible.', 'mankai-crm' ) ), 400 );
	}

	if ( ! mankai_portal_get_gallery( $gallery_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'mankai-crm' ) ), 404 );
	}

	if ( 'published' === $field ) {
		// Switching on shows the gallery to its client and may email them, so it asks first and is done by the confirmed request (publish-confirm.php). A page from before that still sends this one.
		if ( $value && ! in_array( (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ), array( 'published', 'delivered' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Publishing asks first now. Reload this page, then switch Published on again.', 'mankai-crm' ) ), 409 );
		}
		mankai_portal_gallery_set_published_flag( $gallery_id, $value );
	} else {
		mankai_portal_gallery_set_public_link_flag( $gallery_id, $value );
	}

	wp_send_json_success( mankai_portal_gallery_visibility_payload( $gallery_id ) );
}
