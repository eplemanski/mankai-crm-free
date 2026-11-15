<?php
/**
 * The Coupons screen: what the browser needs to draw `route=coupons` (its chunk, the scripts it reuses, its first
 * operations) and the `coupons` resource it reads and writes (the list, its words, save and delete). The resource's
 * callbacks are in ../resources/coupons.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/coupons.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_coupons' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_coupons' );

/**
 * The Coupons screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_coupons( $screens ) {
	$screens            = is_array( $screens ) ? $screens : array();
	$screens['coupons'] = array(
		'chunk'   => 'coupons',
		// The column filters keep their own scripts (CONTRACT.md 5c). The remembered view (list memory, an admin_init
		// action) is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'filter-menu' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'coupons',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'coupons',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `coupons` resource. Every operation is the finance permission's, as the page and its handlers are.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_coupons( $resources ) {
	$resources            = is_array( $resources ) ? $resources : array();
	$may                  = 'mankai_app_coupons_may';
	$resources['coupons'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/coupons.php',
		'version' => 'mankai_app_coupons_version',
		'ops'     => array(
			'list'    => array(
				'callback'   => 'mankai_app_coupons_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_cpn_search'  => 'text',
					'cp_cpn_status'  => 'key',
					'cp_cpn_applies' => 'key',
					'cp_cpn_page'    => 'int',
					'from_list'      => 'bool',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_coupons_op_strings',
				'permission' => $may,
			),
			'save'    => array(
				'callback'   => 'mankai_app_coupons_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'id'            => 'text',
					'code'          => 'text',
					'discount_pct'  => 'text',
					'applies_to'    => 'key',
					'max_uses'      => 'text',
					'assigned_user' => 'text',
					'active'        => 'bool',
					'version'       => 'key',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_coupons_op_delete',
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
