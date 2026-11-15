<?php
/**
 * The gallery editor (`route=galleries&cp_edit_gallery=<id>`): what the browser needs to draw it, and the
 * `gallery_editor` resource it reads (src/app/resources/gallery-editor.php). The editor shares the Client Galleries
 * route with the list, so the list screen (screens/galleries.php) asks for it in its first operations and draws it
 * when the address names a gallery.
 *
 * The editor draws whenever the browser draws the Galleries route (one route, two views of one screen), so no address of
 * the route goes to PHP for a gallery; the route is retired, so it always draws.
 *
 * Loaded from ../screens/galleries.php (a file in screens/ is a screen of its own). See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_resources', 'mankai_app_resource_gallery_editor' );

/**
 * Whether the browser draws the editor on this request: the Galleries route is on, which it always is (the route is
 * retired, src/app/retired.php, and `mankai_app=0` in the address no longer gives the PHP page).
 *
 * @return bool
 */
function mankai_app_gallery_editor_is_on() {
	return mankai_app_route_is_on( 'galleries' );
}

/**
 * The `gallery_editor` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_gallery_editor( $resources ) {
	$resources                   = is_array( $resources ) ? $resources : array();
	$staff                       = 'mankai_app_galleries_may';
	$resources['gallery_editor'] = array(
		'file' => __DIR__ . '/gallery-editor.php',
		'ops'  => array(
			'open'    => array(
				'callback'   => 'mankai_app_gallery_editor_op_open',
				'permission' => $staff,
				'args'       => array(
					'cp_edit_gallery'      => 'int',
					'cp_gallery_created'   => 'bool',
					'cp_gallery_delivered' => 'bool',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_gallery_editor_op_strings',
				'permission' => $staff,
			),
		),
	);
	return $resources;
}
