<?php
/**
 * The session type archive screen: what the browser needs to draw `route=session-type-archive` and the
 * `session-type-archive` resource it reads and writes (the list, its words, restore and delete). The resource's
 * callbacks are in ../resources/session-type-archive.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_session_type_archive' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_session_type_archive' );

/**
 * The session type archive screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_session_type_archive( $screens ) {
	$screens                         = is_array( $screens ) ? $screens : array();
	$screens['session-type-archive'] = array(
		'chunk' => 'session-type-archive',
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'session-type-archive',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'session-type-archive',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `session-type-archive` resource: the list, the screen's words, and the two writes.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_session_type_archive( $resources ) {
	$resources                         = is_array( $resources ) ? $resources : array();
	$manage                            = 'mankai_app_archive_may_manage';
	$one                               = array(
		'key'     => 'key',
		'version' => 'key',
	);
	$resources['session-type-archive'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/session-type-archive.php',
		'version' => 'mankai_app_archive_version',
		'ops'     => array(
			'list'    => array(
				'callback'   => 'mankai_app_archive_op_list',
				'permission' => $manage,
				'args'       => array( 'cp_st_arch' => 'key' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_archive_op_strings',
				'permission' => $manage,
			),
			'restore' => array(
				'callback'   => 'mankai_app_archive_op_restore',
				'permission' => $manage,
				'write'      => true,
				'args'       => $one,
			),
			'delete'  => array(
				'callback'   => 'mankai_app_archive_op_delete',
				'permission' => $manage,
				'write'      => true,
				'args'       => $one,
			),
		),
	);
	return $resources;
}
