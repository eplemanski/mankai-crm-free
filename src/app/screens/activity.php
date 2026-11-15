<?php
/**
 * The Activity screen: what the browser needs to draw `route=activity` (its chunk, the scripts it reuses, its first
 * operations) and the `activity` resource it reads (the list, the people search for its Client filter, its words).
 * The resource's callbacks are in ../resources/activity.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_activity' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_activity' );

/**
 * The Activity screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_activity( $screens ) {
	$screens             = is_array( $screens ) ? $screens : array();
	$screens['activity'] = array(
		'chunk'   => 'activity',
		// The column filters, their people search and the date range keep their own scripts (CONTRACT.md 5c). The
		// remembered view (list memory, an admin_init action) is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'column-filter-search', 'date-range', 'filter-menu' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'activity',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'activity',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `activity` resource: the list, the people search and the screen's words.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_activity( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$resources['activity'] = array(
		'file' => dirname( __DIR__ ) . '/resources/activity.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_activity_op_list',
				'permission' => 'mankai_app_activity_may_view',
				'args'       => array(
					'cp_act_q'      => 'text',
					'cp_act_from'   => 'text',
					'cp_act_to'     => 'text',
					'cp_act_kind'   => 'key',
					'cp_act_by'     => 'key',
					'cp_act_client' => 'int',
					'cp_act_page'   => 'int',
					'from_list'     => 'bool',
				),
			),
			'people'  => array(
				'callback'   => 'mankai_app_activity_op_people',
				'permission' => 'mankai_app_activity_may_view',
				'args'       => array( 'q' => 'text' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_activity_op_strings',
				'permission' => 'mankai_app_activity_may_view',
			),
		),
	);
	return $resources;
}
