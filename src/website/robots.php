<?php
/**
 * Client portal pages stay out of search engines.
 *
 * The portal is private. A client who opens a portal page, or a crawler that
 * reaches the sign-in screen, is told not to index or follow it, whichever theme
 * draws the page and whether or not an SEO plugin is active.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add noindex and nofollow to the robots meta of a client portal page.
 *
 * The site visibility option is never written.
 *
 * @param mixed $robots Robots directives.
 * @return array<string,mixed>
 */
function mankai_website_robots_for_portal( $robots ) {
	if ( ! is_array( $robots ) ) {
		$robots = array();
	}
	if ( mankai_website_is_client_portal_context() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'mankai_website_robots_for_portal' );
