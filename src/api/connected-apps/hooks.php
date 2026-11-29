<?php
/**
 * Settings > Connected apps: every add-on, outside service and AI assistant that uses the Mankai API, what it asked
 * for, what it may touch, when it last did something, a pause switch and a remove switch, and a way to add one with
 * a new key (plan section 4.4). A free page: the API is free.
 *
 * Read on every request, it only adds the hooks; the page and its save are read when they are used (page.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page's slug under Settings.
 *
 * @return string
 */
function mankai_api_apps_slug() {
	return 'connected-apps';
}

/**
 * Read the page's file.
 *
 * @return void
 */
function mankai_api_apps_load() {
	mankai_api_load();
	require_once __DIR__ . '/page.php';
	require_once __DIR__ . '/save.php';
	require_once __DIR__ . '/rules.php';
}

/**
 * The page for the PHP-drawn Settings (`mankai_admin_portal_settings_module_pages`).
 *
 * @param mixed $pages Pages modules add, by slug.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_apps_settings_page( $pages ) {
	$pages                           = is_array( $pages ) ? $pages : array();
	$pages[ mankai_api_apps_slug() ] = array(
		'label'  => __( 'Connected apps', 'mankai-crm' ),
		'render' => 'mankai_api_apps_render',
		'after'  => 'payments',
		'icon'   => '<path d="M9 2v6M15 2v6"/><path d="M6 8h12v4a6 6 0 01-12 0z"/><path d="M12 18v4"/>',
	);
	return $pages;
}

/**
 * The page for the browser-drawn Settings (`mankai_app_settings_module_pages`).
 *
 * @param mixed $pages Module pages so far: slug => nodes builder.
 * @return array<string,callable>
 */
function mankai_api_apps_app_pages( $pages ) {
	$pages                           = is_array( $pages ) ? $pages : array();
	$pages[ mankai_api_apps_slug() ] = 'mankai_api_apps_nodes_lazy';
	return $pages;
}

/**
 * Print the page (inside the shared Settings form).
 *
 * @return void
 */
function mankai_api_apps_render() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'mankai_settings_print' ) ) {
		return;
	}
	mankai_api_apps_load();
	mankai_settings_print( mankai_api_apps_nodes() );
}

/**
 * The page's nodes, read when asked for.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_apps_nodes_lazy() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	mankai_api_apps_load();
	return mankai_api_apps_nodes();
}

/**
 * Save the page (the Settings save runs this for every page; it checked the form's nonce first).
 *
 * @param string              $tab   Posted page slug.
 * @param array<string,mixed> $data  The page's `cps` fields.
 * @param array<string,mixed> $extra The page's fields outside `cps`.
 * @return void
 */
function mankai_api_apps_save_hook( $tab, $data = array(), $extra = array() ) {
	unset( $data );
	if ( mankai_api_apps_slug() !== $tab || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	mankai_api_apps_load();
	mankai_api_apps_save( is_array( $extra ) ? $extra : array() );
}

/**
 * The fields outside `cps` the page posts.
 *
 * @param mixed $keys Names so far.
 * @return string[]
 */
function mankai_api_apps_extra_keys( $keys ) {
	$keys   = is_array( $keys ) ? $keys : array();
	$keys[] = 'mankai_api_conn';
	$keys[] = 'mankai_api_new';
	return $keys;
}

add_filter( 'mankai_admin_portal_settings_module_pages', 'mankai_api_apps_settings_page' );
add_filter( 'mankai_app_settings_module_pages', 'mankai_api_apps_app_pages' );
add_action( 'mankai_admin_portal_settings_page_save', 'mankai_api_apps_save_hook', 10, 3 );
add_filter( 'mankai_admin_portal_settings_posted_extra_keys', 'mankai_api_apps_extra_keys' );
