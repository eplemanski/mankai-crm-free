<?php
/**
 * Client portal pages may not be shown inside another site's frame.
 *
 * A page that can be framed by any site can be overlaid with a fake page that tricks a
 * signed-in client into clicking "Pay" or "Approve" (clickjacking). WordPress already sends
 * X-Frame-Options on wp-admin and the login page; the client portal is a front-end page, so it
 * sends the same here. Frames from this site itself (the staff preview) still work.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this request is a client portal page.
 *
 * @return bool
 */
function mankai_portal_frame_guard_applies() {
	if ( function_exists( 'mankai_website_is_client_portal_context' ) ) {
		return mankai_website_is_client_portal_context();
	}
	$page = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
	return $page instanceof WP_Post && 'page' === $page->post_type && function_exists( 'mankai_portal_is_managed_portal_page' ) && mankai_portal_is_managed_portal_page( $page );
}

/**
 * Send the same-site-only framing headers on client portal pages.
 *
 * @return void
 */
function mankai_portal_send_frame_guard_headers() {
	if ( headers_sent() || ! mankai_portal_frame_guard_applies() ) {
		return;
	}
	/**
	 * Whether client portal pages refuse to be framed by other sites.
	 *
	 * @param bool $guard True to send the headers.
	 */
	if ( ! apply_filters( 'mankai_portal_frame_guard', true ) ) {
		return;
	}
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( "Content-Security-Policy: frame-ancestors 'self'" );
}
// Before mankai_portal_render_managed_route_template() (priority 0), which prints the managed portal pages and exits.
add_action( 'template_redirect', 'mankai_portal_send_frame_guard_headers', -10 );
