<?php
/**
 * The one name the companion Photography Theme looks for in the CRM's website code.
 *
 * The theme asks `mankai_canvas_seo_is_portal_or_staff()` whether the request is
 * a client portal page or a staff screen, and keeps those pages out of search
 * engines when the answer is yes. The theme is installed on live sites and is
 * not changed with the plugin, so the name stays exactly as the theme spells it.
 * Nothing else in the plugin calls it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this request is a client portal page or a staff screen.
 *
 * @return bool
 */
function mankai_canvas_seo_is_portal_or_staff() {
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen() ) {
		return true;
	}
	if ( mankai_website_request_looks_like_staff() || mankai_website_is_client_portal_context() ) {
		return true;
	}
	$page = mankai_website_queried_page();
	return $page && function_exists( 'mankai_portal_is_managed_portal_page' ) && mankai_portal_is_managed_portal_page( $page );
}
