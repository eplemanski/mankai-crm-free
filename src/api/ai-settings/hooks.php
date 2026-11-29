<?php
/**
 * Settings > AI and apps (what connected apps may do on their own, ask first about, or not do at all, a switch that
 * pauses every app, and the emails) and Settings > Approvals (drafts waiting: send, change, or don't send). Free
 * pages: the API is free.
 *
 * Read on every request, it only adds the hooks; the pages and their saves are read when they are used.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two pages' slugs under Settings.
 *
 * @return array{ai:string,approvals:string}
 */
function mankai_api_ai_slugs() {
	return array(
		'ai'        => 'ai-and-apps',
		'approvals' => 'approvals',
	);
}

/**
 * Read the pages' files.
 *
 * @return void
 */
function mankai_api_ai_load() {
	mankai_api_load();
	require_once __DIR__ . '/page.php';
	require_once __DIR__ . '/approvals-page.php';
	require_once __DIR__ . '/save.php';
}

/**
 * The pages for the PHP-drawn Settings (`mankai_admin_portal_settings_module_pages`).
 *
 * @param mixed $pages Pages modules add, by slug.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_ai_settings_pages( $pages ) {
	$pages                        = is_array( $pages ) ? $pages : array();
	$slugs                        = mankai_api_ai_slugs();
	$pages[ $slugs['ai'] ]        = array(
		'label'  => __( 'AI and apps', 'mankai-crm' ),
		'render' => 'mankai_api_ai_render',
		'after'  => 'connected-apps',
		'icon'   => '<path d="M12 3l2.5 5.5L20 11l-5.5 2.5L12 19l-2.5-5.5L4 11l5.5-2.5z"/>',
	);
	$pages[ $slugs['approvals'] ] = array(
		'label'  => __( 'Approvals', 'mankai-crm' ),
		'render' => 'mankai_api_approvals_render',
		'after'  => $slugs['ai'],
		'icon'   => '<path d="M5 12l4 4L19 6"/>',
	);
	return $pages;
}

/**
 * The pages for the browser-drawn Settings (`mankai_app_settings_module_pages`).
 *
 * @param mixed $pages Module pages so far: slug => nodes builder.
 * @return array<string,callable>
 */
function mankai_api_ai_app_pages( $pages ) {
	$pages                        = is_array( $pages ) ? $pages : array();
	$slugs                        = mankai_api_ai_slugs();
	$pages[ $slugs['ai'] ]        = 'mankai_api_ai_nodes_lazy';
	$pages[ $slugs['approvals'] ] = 'mankai_api_approvals_nodes_lazy';
	return $pages;
}

/**
 * Print Settings > AI and apps (inside the shared Settings form).
 *
 * @return void
 */
function mankai_api_ai_render() {
	if ( current_user_can( 'manage_options' ) && function_exists( 'mankai_settings_print' ) ) {
		mankai_settings_print( mankai_api_ai_nodes_lazy() );
	}
}

/**
 * Print Settings > Approvals.
 *
 * @return void
 */
function mankai_api_approvals_render() {
	if ( current_user_can( 'manage_options' ) && function_exists( 'mankai_settings_print' ) ) {
		mankai_settings_print( mankai_api_approvals_nodes_lazy() );
	}
}

/**
 * Settings > AI and apps' nodes, read when asked for.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_ai_nodes_lazy() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	mankai_api_ai_load();
	return mankai_api_ai_nodes();
}

/**
 * Settings > Approvals' nodes, read when asked for.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_approvals_nodes_lazy() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	mankai_api_ai_load();
	return mankai_api_approvals_nodes();
}

/**
 * Save either page (the Settings save runs this for every page; it checked the form's nonce first).
 *
 * @param string              $tab   Posted page slug.
 * @param array<string,mixed> $data  The page's `cps` fields.
 * @param array<string,mixed> $extra The page's fields outside `cps`.
 * @return void
 */
function mankai_api_ai_save_hook( $tab, $data = array(), $extra = array() ) {
	unset( $data );
	$slugs = mankai_api_ai_slugs();
	if ( ! in_array( $tab, $slugs, true ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	mankai_api_ai_load();
	$extra = is_array( $extra ) ? $extra : array();
	if ( $slugs['ai'] === $tab ) {
		mankai_api_ai_save( $extra );
	} else {
		mankai_api_approvals_save_page( $extra );
	}
}

/**
 * The fields outside `cps` the pages post.
 *
 * @param mixed $keys Names so far.
 * @return string[]
 */
function mankai_api_ai_extra_keys( $keys ) {
	$keys   = is_array( $keys ) ? $keys : array();
	$keys[] = 'mankai_api_perm';
	$keys[] = 'mankai_api_decide';
	return $keys;
}

add_filter( 'mankai_admin_portal_settings_module_pages', 'mankai_api_ai_settings_pages' );
add_filter( 'mankai_app_settings_module_pages', 'mankai_api_ai_app_pages' );
add_action( 'mankai_admin_portal_settings_page_save', 'mankai_api_ai_save_hook', 10, 3 );
add_filter( 'mankai_admin_portal_settings_posted_extra_keys', 'mankai_api_ai_extra_keys' );
