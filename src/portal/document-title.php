<?php
/**
 * The client portal's browser tab titles: the page's name, then the studio's name as its emails sign it
 * (mankai_mail_studio_name()), e.g. "Galleries - Mankai Studio". Before, the Overview used the site title,
 * the other pages the theme's own studio name and the page's WordPress title ("My Galleries",
 * "Notifications"), so one portal named the studio three ways.
 *
 * Loaded from routing.php, which hooks both filters at priority 99 (after the theme's title, priority 20).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The name of the client portal page being drawn: Overview on the hub, else its route's title. '' when
 * this is not a client portal page.
 *
 * @return string
 */
function mankai_portal_document_title_page_name() {
	if ( function_exists( 'mankai_portal_is_sessions_hub_request' ) && mankai_portal_is_sessions_hub_request() ) {
		return __( 'Overview', 'mankai-crm' );
	}
	$context = function_exists( 'mankai_portal_get_current_managed_route_context' ) ? mankai_portal_get_current_managed_route_context() : array();
	$route   = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	$def     = '' !== $route && function_exists( 'mankai_portal_get_portal_route_definition' ) ? mankai_portal_get_portal_route_definition( $route ) : array();
	return sanitize_text_field( (string) ( $def['title'] ?? '' ) );
}

/**
 * The tab title of a client portal page: "Galleries - Mankai Studio" (filter pre_get_document_title).
 *
 * @param string $title Title so far (the theme's, say).
 * @return string Left alone off the client portal.
 */
function mankai_portal_document_title( $title ) {
	$name = mankai_portal_document_title_page_name();
	if ( '' === $name ) {
		return $title;
	}
	$studio = function_exists( 'mankai_mail_studio_name' ) ? (string) mankai_mail_studio_name() : (string) get_bloginfo( 'name', 'display' );
	return esc_html( '' !== $studio ? $name . ' - ' . $studio : $name ); // Short-circuits wp_get_document_title(), which prints this as it is.
}

/**
 * The page's name as the title part, for code that builds the title from its parts (filter
 * document_title_parts).
 *
 * @param array<string,string> $parts Title parts.
 * @return array<string,string>
 */
function mankai_portal_document_title_parts( $parts ) {
	$name = is_array( $parts ) ? mankai_portal_document_title_page_name() : '';
	if ( '' !== $name ) {
		$parts['title'] = wp_strip_all_tags( $name ); // wp_get_document_title() escapes the parts, so plain text.
	}
	return $parts;
}
