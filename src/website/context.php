<?php
/**
 * Request context for the plugin's public widgets and pages.
 *
 * Decides whether the current request is public output, where the widget
 * stylesheets, scripts and tokens belong, or a staff CRM / client portal screen,
 * where none of them may load. Fails closed when unsure.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Current request path without leading or trailing slashes.
 *
 * @return string
 */
function mankai_website_request_path() {
	$uri  = mankai_request_server_uri();
	$path = wp_parse_url( $uri, PHP_URL_PATH );
	return trim( (string) $path, '/' );
}

/**
 * Queried object when it is a page.
 *
 * @return WP_Post|null
 */
function mankai_website_queried_page() {
	if ( ! function_exists( 'get_queried_object' ) ) {
		return null;
	}
	$obj = get_queried_object();
	if ( is_object( $obj ) && isset( $obj->post_type ) && 'page' === $obj->post_type ) {
		return $obj;
	}
	return null;
}

/**
 * Client portal request. Fails closed on /account and managed portal pages.
 *
 * @return bool
 */
function mankai_website_is_client_portal_context() {
	$path = mankai_website_request_path();
	$base = 'account';
	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$base = trim( (string) mankai_portal_get_portal_base_slug(), '/' );
	}
	if ( '' === $base ) {
		$base = 'account';
	}
	if ( $path === $base || 0 === strpos( $path, $base . '/' ) ) {
		return true;
	}

	$page = mankai_website_queried_page();
	if ( $page ) {
		if ( function_exists( 'mankai_portal_is_managed_portal_page' ) && mankai_portal_is_managed_portal_page( $page ) ) {
			return true;
		}
		if ( function_exists( 'mankai_portal_is_account_tree_page' ) && mankai_portal_is_account_tree_page( $page ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Staff CRM host, from path or query. Fails closed.
 *
 * @return bool
 */
function mankai_website_request_looks_like_staff() {
	$path = mankai_website_request_path();
	if ( 'mkportal' === $path || 0 === strpos( $path, 'mkportal/' ) ) {
		return true;
	}
	if ( function_exists( 'get_query_var' ) ) {
		$qv = get_query_var( 'mankai_admin_portal' );
		if ( ! empty( $qv ) ) {
			return true;
		}
	}
	if ( mankai_request_has_get( 'page' ) ) {
		$page = mankai_request_get_key( 'page' );

		/*
		 * Audit A2-13. This used to be an exact `'mankai' === $page` match, but
		 * shell/enhanced-nav/enhanced-menu.php registers 28 staff screens:
		 * `mankai`, `mankai-license`, and 26 `cp-ledger-portal-*` slugs. On any of
		 * the other 27 this predicate answered "not staff", so a docblock that
		 * says "Fails closed" in fact failed OPEN and the website kit was permitted on a
		 * staff screen. Nothing loaded today only because an unrelated
		 * block-editor check also happened to return false - isolation by luck.
		 *
		 * Matched by prefix rather than by a hardcoded list of 28, so a screen
		 * added later is covered without this function having to be revisited.
		 */
		if ( 'mankai' === $page || 0 === strpos( $page, 'mankai-' ) || 0 === strpos( $page, 'cp-ledger-portal-' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Staff or client portal: the widget assets must not load.
 *
 * @return bool
 */
function mankai_website_context_forbidden() {
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen() ) {
		return true;
	}
	if ( mankai_website_request_looks_like_staff() ) {
		return true;
	}
	return mankai_website_is_client_portal_context();
}


/**
 * Whether this request renders one of the plugin's own public pages.
 *
 * The `/book/` services page is the one such page. It has no WordPress page
 * behind it, so nothing in the query says so; the route opts in through this
 * filter and the widget tokens, fonts and shell stylesheet follow.
 *
 * @return bool
 */
function mankai_website_is_public_region_request() {

	return (bool) apply_filters( 'mankai_website_is_public_region_request', false );
}

/**
 * Whether the current public page holds a Mankai widget.
 *
 * Only an Elementor page can: the widgets are Elementor widgets. With Elementor
 * deactivated an Elementor page renders blank, so the widgets cannot appear and
 * their assets must not load.
 *
 * @return bool
 */
function mankai_website_public_has_crm_widget() {

	if ( is_admin() || ! is_singular() ) {
		return false;
	}
	$id = (int) get_queried_object_id();
	if ( $id < 1 || ! function_exists( 'mankai_elementor_active' ) || ! mankai_elementor_active() ) {
		return false;
	}
	$data = get_post_meta( $id, '_elementor_data', true );
	return is_string( $data ) && '' !== $data && mankai_website_data_has_mankai_widget( $data );
}

/**
 * Whether serialised Elementor data instantiates a Mankai widget.
 *
 * Matches the `"widgetType":"mankai-…"` shape Elementor writes, not the bare
 * string `mankai-`, so an asset filename or a CSS class that mentions the brand
 * does not pull the widget stylesheets onto a page.
 *
 * @param string $data Serialised `_elementor_data` JSON.
 * @return bool
 */
function mankai_website_data_has_mankai_widget( $data ) {

	$data = (string) $data;
    if ( '' === $data ) {
		return false;
	}
	// Elementor escapes nothing inside the value, but the JSON may be slashed.
    $probe = str_replace( array( '\\"', '\/' ), array( '"', '/' ), $data );
    return 1 === preg_match( '/"widgetType"\s*:\s*"mankai-[a-z0-9-]+"/i', $probe );
}
