<?php
/**
 * The session type categories screen: what the browser needs to draw `route=session-type-categories` and the
 * `session-type-categories` resource it reads and writes (the list, its words, save, delete and move). The resource's
 * callbacks are in ../resources/session-type-categories.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_session_type_categories' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_session_type_categories' );

/**
 * The session type categories screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_session_type_categories( $screens ) {
	$screens                            = is_array( $screens ) ? $screens : array();
	$screens['session-type-categories'] = array(
		'chunk' => 'session-type-categories',
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'session-type-categories',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'session-type-categories',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `session-type-categories` resource: the list, the screen's words, and the three writes.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_session_type_categories( $resources ) {
	$resources                            = is_array( $resources ) ? $resources : array();
	$manage                               = 'mankai_app_categories_may_manage';
	$resources['session-type-categories'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/session-type-categories.php',
		'version' => 'mankai_app_categories_version',
		'ops'     => array(
			'list'    => array(
				'callback'   => 'mankai_app_categories_op_list',
				'permission' => $manage,
				'args'       => array( 'cp_stc_saved' => 'key' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_categories_op_strings',
				'permission' => $manage,
			),
			'save'    => array(
				'callback'   => 'mankai_app_categories_op_save',
				'permission' => $manage,
				'write'      => true,
				'args'       => array(
					'key'     => 'key',
					'name'    => 'text',
					'active'  => 'bool',
					'version' => 'key',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_categories_op_delete',
				'permission' => $manage,
				'write'      => true,
				'args'       => array(
					'key'     => 'key',
					'version' => 'key',
				),
			),
			'move'    => array(
				'callback'   => 'mankai_app_categories_op_move',
				'permission' => $manage,
				'write'      => true,
				'args'       => array(
					'key'     => 'key',
					'dir'     => 'key',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}
