<?php
/**
 * The galleries route's early (admin_init) flows that end in a redirect: old GET links to the
 * session's Deliver panel or the create flow, and the Deliver form's POST, which delivers the
 * session's gallery in place. Called from mankai_portal_maybe_handle_gallery_create_redirect() in renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Old GET links go to the session's Deliver panel (?cp_deliver_gallery=<session>) or the create flow
 * (?cp_add_gallery=1&cp_from_session=<session>). Runs at admin_init: the route callback runs after the page
 * has started, where a redirect only prints warnings.
 *
 * @return void
 */
function mankai_portal_gallery_legacy_link_redirect() {
	// Navigation only: these read the link's parameters to build a URL; nothing is saved.
	$dsid  = absint( wp_unslash( $_GET['cp_deliver_gallery'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only, nothing is saved.
	$url   = $dsid ? mankai_portal_admin_session_view_url_with_panel( $dsid, 'deliver_gallery' ) : '';
	$froms = absint( wp_unslash( $_GET['cp_from_session'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only, nothing is saved.
	$add   = ! empty( $_GET['cp_add_gallery'] ) && empty( $_GET['cp_edit_gallery'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only, nothing is saved.
	if ( ! $url && $froms && $add && function_exists( 'mankai_portal_session_create_gallery_url' ) ) {
		$url = (string) mankai_portal_session_create_gallery_url( $froms );
	}
	if ( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Deliver the session's existing gallery in place (the Deliver form's POST). One gallery, one delivery:
 * never create a replacement and never delete the proofs.
 *
 * @param int    $deliver_gal_id Gallery post ID.
 * @param string $title          New gallery title, or '' to keep it.
 * @return void
 */
function mankai_portal_gallery_deliver_in_place( $deliver_gal_id, $title ) {
	if ( ! function_exists( 'mankai_portal_deliver_gallery' ) ) {
		return;
	}
	if ( ! mankai_portal_deliver_gallery( $deliver_gal_id ) ) {
		$block = function_exists( 'mankai_portal_gallery_staff_deliver_block_reason' )
			? mankai_portal_gallery_staff_deliver_block_reason( $deliver_gal_id )
			: null;
		set_transient(
			'mankai_gallery_create_error',
			is_wp_error( $block )
				? $block->get_error_message()
				: __( 'This gallery could not be delivered.', 'mankai-crm' ),
			30
		);
		return;
	}
	if ( '' !== $title ) {
		wp_update_post(
			array(
				'ID'         => $deliver_gal_id,
				'post_title' => $title,
			)
		);
	}
	$redirect_url = mankai_admin_portal_url(
		'galleries',
		array(
			'cp_edit_gallery'      => $deliver_gal_id,
			'cp_gallery_delivered' => '1',
		)
	);

	if ( ! headers_sent() ) {
		wp_safe_redirect( $redirect_url );
		exit;
	}
	set_transient( 'mankai_gallery_create_redirect', $redirect_url, 30 );
}

