<?php
/**
 * The Today's Tasks screen: what the browser needs to draw `route=tasks` (its chunk and its first operation) and the
 * `tasks` resource it reads (its words). The route's page is a card with a button; the deck itself is the overlay the
 * shell prints on every page, run by the deck's own scripts (see docs/implementation/browser-app/screens/tasks.md). The
 * resource's callbacks are in ../resources/tasks.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_tasks' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_tasks' );

/**
 * The Today's Tasks screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_tasks( $screens ) {
	$screens          = is_array( $screens ) ? $screens : array();
	$screens['tasks'] = array(
		'chunk' => 'tasks',
		'early' => false,
		'first' => array(
			array(
				'id'       => 'strings',
				'resource' => 'tasks',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `tasks` resource: the route page's words, for staff. The deck's own requests are not here: they stay on the
 * deck's endpoints (admin-ajax actions mankai_minibrain_*), each checking its nonce and `manage_options`.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_tasks( $resources ) {
	$resources          = is_array( $resources ) ? $resources : array();
	$resources['tasks'] = array(
		'file' => dirname( __DIR__ ) . '/resources/tasks.php',
		'ops'  => array(
			'strings' => array(
				'callback'   => 'mankai_app_tasks_op_strings',
				'permission' => 'mankai_app_tasks_may_view',
			),
		),
	);
	return $resources;
}
