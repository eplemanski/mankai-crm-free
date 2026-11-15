<?php
/**
 * The print catalog screens: what the browser needs to draw `route=print-products` (the studio's print shops as cards)
 * and `route=print-products-edit` (one print shop's editor), and the two resources they read and write:
 * `print-products` (the list, its words and the bulk delete) and `print-shop-editor` (one shop, its words, save and
 * delete). Both routes are drawn by one chunk. The callbacks are in ../resources/print-products.php and
 * ../resources/print-shop-editor.php, read only when one of their operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/print-products.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_print_products' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_print_products' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_print_shop_editor' );

/**
 * The routes the print catalog's browser screens draw, each with its screen: the first operations that make its page load
 * one request. A family file names its routes this way (tests/AppDispatchTest.php).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_print_products_routes() {
	return array(
		'print-products'      => array(
			// A broken shop picture shows its placeholder (website-card-media.js, as on the PHP page).
			'scripts' => array( 'website-card-media' ),
			'first'   => array(
				array(
					'id'       => 'list',
					'resource' => 'print-products',
					'op'       => 'list',
				),
				array(
					'id'       => 'strings',
					'resource' => 'print-products',
					'op'       => 'strings',
				),
			),
		),
		'print-products-edit' => array(
			// The shop image picker is WordPress's media library chooser (kit/media-picker.js); a broken picture shows
			// its placeholder (website-card-media.js).
			'scripts' => array( 'media', 'actions-menu', 'website-card-media' ),
			'first'   => array(
				array(
					'id'       => 'shop',
					'resource' => 'print-shop-editor',
					'op'       => 'shop',
				),
				array(
					'id'       => 'strings',
					'resource' => 'print-shop-editor',
					'op'       => 'strings',
				),
			),
		),
	);
}

/**
 * The two print catalog screens, drawn by one chunk. The page's own redirect of an unknown shop runs on admin_init, for
 * a page load; an in-place visit to one is answered `not_found` and the screen goes to the list.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_print_products( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	foreach ( mankai_app_print_products_routes() as $route => $screen ) {
		$screens[ $route ] = $screen + array(
			'chunk' => 'print-products',
			'early' => false,
		);
	}
	return $screens;
}

/**
 * The `print-products` resource: the list and its words (staff), and the bulk delete (the administrator, as the
 * select bar's handler is).
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_print_products( $resources ) {
	$resources                   = is_array( $resources ) ? $resources : array();
	$resources['print-products'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/print-products.php',
		'version' => 'mankai_app_print_products_version',
		'ops'     => array(
			'list'        => array(
				'callback'   => 'mankai_app_print_products_op_list',
				'permission' => 'mankai_app_print_products_may_view',
				'args'       => array(
					'cp_shop_state' => 'key',
					'from_list'     => 'bool',
				),
			),
			'strings'     => array(
				'callback'   => 'mankai_app_print_products_op_strings',
				'permission' => 'mankai_app_print_products_may_view',
			),
			'delete_many' => array(
				'callback'   => 'mankai_app_print_products_op_delete_many',
				'permission' => 'mankai_app_print_products_may_edit',
				'write'      => true,
				'args'       => array(
					'ids'           => 'keys',
					'versions'      => 'keys',
					'cp_shop_state' => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * The `print-shop-editor` resource: one shop and its words (staff, as the page is), save and delete (the
 * administrator, as the page's handlers are).
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_print_shop_editor( $resources ) {
	$resources                      = is_array( $resources ) ? $resources : array();
	$resources['print-shop-editor'] = array(
		'file' => dirname( __DIR__ ) . '/resources/print-shop-editor.php',
		'ops'  => array(
			'shop'    => array(
				'callback'   => 'mankai_app_print_shop_editor_op_shop',
				'permission' => 'mankai_app_print_products_may_view',
				'args'       => array( 'shop' => 'text' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_print_shop_editor_op_strings',
				'permission' => 'mankai_app_print_products_may_view',
			),
			'save'    => array(
				'callback'   => 'mankai_app_print_shop_editor_op_save',
				'permission' => 'mankai_app_print_products_may_edit',
				'write'      => true,
				'args'       => array(
					'version' => 'key',
					// Kept as sent; mankai_portal_print_shop_save() sanitizes every field it keeps (CONTRACT 5c).
					'shop'    => 'data',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_print_shop_editor_op_delete',
				'permission' => 'mankai_app_print_products_may_edit',
				'write'      => true,
				'args'       => array(
					'id'      => 'text',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}
