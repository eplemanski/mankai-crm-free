<?php
/**
 * The Gift cards screen: what the browser needs to draw `route=gift-cards` (its chunk, the scripts it reuses, its first
 * operations) and the `gift-cards` resource it reads and writes (the list, its words, create and deactivate). The
 * resource's callbacks are in ../resources/gift-cards.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/gift-cards.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_gift_cards' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_gift_cards' );

/**
 * The Gift cards screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_gift_cards( $screens ) {
	$screens               = is_array( $screens ) ? $screens : array();
	$screens['gift-cards'] = array(
		'chunk'   => 'gift-cards',
		// The column filters and the Bound User column's people search keep their own scripts (CONTRACT.md 5c). The
		// remembered view (list memory, an admin_init action) is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'column-filter-search', 'filter-menu' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'gift-cards',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'gift-cards',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `gift-cards` resource. Every operation is the finance permission's, as the page and its handlers are.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_gift_cards( $resources ) {
	$resources               = is_array( $resources ) ? $resources : array();
	$may                     = 'mankai_app_gift_cards_may';
	$resources['gift-cards'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/gift-cards.php',
		'version' => 'mankai_app_gift_cards_version',
		'ops'     => array(
			'list'       => array(
				'callback'   => 'mankai_app_gift_cards_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_gc_search' => 'text',
					'cp_gc_status' => 'key',
					'cp_gc_bound'  => 'text',
					'cp_gc_page'   => 'int',
					'from_list'    => 'bool',
				),
			),
			'strings'    => array(
				'callback'   => 'mankai_app_gift_cards_op_strings',
				'permission' => $may,
			),
			'create'     => array(
				'callback'   => 'mankai_app_gift_cards_op_create',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'amount'          => 'text',
					'recipient_email' => 'email',
				),
			),
			'deactivate' => array(
				'callback'   => 'mankai_app_gift_cards_op_deactivate',
				'permission' => $may,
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
