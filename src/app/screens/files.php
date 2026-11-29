<?php
/**
 * The Files screens: what the browser needs to draw `route=studio-storage` (the home) and the screens under it, and
 * the `files` resource they read (the home's figures and cards, the count, the plan's size, and their words). The
 * resource's callbacks are in ../resources/files.php and the files it reads, only when one of its operations is
 * asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen" and docs/implementation/browser-app/screens/studio-storage.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_files_area' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_files' );

/**
 * The Files screens: route => the chunk that draws it.
 *
 * @return array<string,string>
 */
function mankai_app_files_routes() {
	return array(
		'studio-storage'         => 'files-home',
		'studio-storage/folders' => 'files-folders',
		'studio-storage/all'     => 'files-all',
		'studio-storage/clean'   => 'files-clean',
	);
}

/**
 * The Files screens.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_files_area( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	foreach ( mankai_app_files_routes() as $route => $chunk ) {
		$screens[ $route ] = array(
			'chunk'   => $chunk,
			// The small pictures of the rows are filled in by the page's own script (it asks for them in one request).
			'scripts' => array( 'files-thumbs', 'column-filter', 'column-filter-search', 'date-range', 'filter-menu' ),
			'early'   => false,
			'first'   => array(
				array(
					'id'       => 'view',
					'resource' => 'files',
					'op'       => $chunk,
				),
				array(
					'id'       => 'strings',
					'resource' => 'files',
					'op'       => 'strings',
				),
			),
		);
	}
	return $screens;
}

/**
 * The `files` resource: one operation per screen to read it, the count and the plan's size to change, and the words.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_files( $resources ) {
	$resources          = is_array( $resources ) ? $resources : array();
	$may                = 'mankai_app_files_may_manage';
	$resources['files'] = array(
		'file' => dirname( __DIR__ ) . '/resources/files.php',
		'ops'  => array(
			'files-home'    => array(
				'callback'   => 'mankai_app_files_op_home',
				'permission' => $may,
			),
			'files-folders' => array(
				'callback'   => 'mankai_app_files_op_folders',
				'permission' => $may,
				'args'       => array(
					'in'            => 'key',
					'order'         => 'key',
					'dir'           => 'key',
					'cp_files_page' => 'int',
					'folder'        => 'text',
					'view'          => 'key',
					'q'             => 'text',
				),
			),
			'files-all'     => array(
				'callback'   => 'mankai_app_files_op_all',
				'permission' => $may,
				'args'       => array(
					'q'             => 'text',
					'kind'          => 'key',
					'in'            => 'key',
					'client'        => 'int',
					'from'          => 'text',
					'to'            => 'text',
					'order'         => 'key',
					'dir'           => 'key',
					'cp_files_page' => 'int',
				),
			),
			'files-clean'   => array(
				'callback'   => 'mankai_app_files_op_clean_view',
				'permission' => $may,
			),
			'files-ticked'  => array(
				'callback'   => 'mankai_app_files_op_ticked',
				'permission' => $may,
				'args'       => array(
					'keys' => array(
						'type' => 'keys',
						'max'  => 5000,
					),
				),
			),
			'strings'       => array(
				'callback'   => 'mankai_app_files_op_strings',
				'permission' => $may,
			),
			'count'         => array(
				'callback'   => 'mankai_app_files_op_count',
				'permission' => $may,
				'write'      => true,
				'seconds'    => 5,
				'args'       => array( 'start' => 'bool' ),
			),
			'plan'          => array(
				'callback'   => 'mankai_app_files_op_plan',
				'permission' => $may,
				'write'      => true,
				'args'       => array( 'size' => 'text' ),
			),
			'clean'         => array(
				'callback'   => 'mankai_app_files_op_clean',
				'permission' => $may,
				'write'      => true,
				'seconds'    => 60,
				'args'       => array(
					'keys' => array(
						'type'     => 'keys',
						'required' => true,
						'max'      => 5000,
					),
				),
			),
		),
	);
	return $resources;
}

/**
 * Load the script that fills the rows' small pictures, with what it needs (the page prints the same through
 * mankai_portal_storage_print_thumbs_script()): its own endpoint, nonce and how many pictures one request carries.
 *
 * @return void
 */
function mankai_app_files_enqueue_thumbs() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/files-thumbs.js';
	wp_enqueue_script( 'mankai-files-thumbs', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-files-thumbs',
		'mankaiFilesThumbs',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mankai_portal_storage' ),
			'action'  => 'mankai_portal_storage_thumbs',
			'batch'   => defined( 'MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST' ) ? (int) MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST : 60,
		)
	);
}
