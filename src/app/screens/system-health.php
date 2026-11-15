<?php
/**
 * The System Health screen: what the browser needs to draw `route=system-health` and the `system-health`
 * resource it reads (the checks, its words) and asks to run a connection test. The resource's callbacks are in
 * ../resources/system-health.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_system_health' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_system_health' );

/**
 * The System Health screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_system_health( $screens ) {
	$screens                  = is_array( $screens ) ? $screens : array();
	$screens['system-health'] = array(
		'chunk' => 'system-health',
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'system-health',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'system-health',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `system-health` resource: the checks, the screen's words, and the connection test.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_system_health( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$manage                     = 'mankai_app_system_health_may_manage';
	$resources['system-health'] = array(
		'file' => dirname( __DIR__ ) . '/resources/system-health.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_system_health_op_list',
				'permission' => $manage,
				'args'       => array(
					'cp_cache'     => 'key',
					'cp_job_retry' => 'key',
					'cp_job_id'    => 'int',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_system_health_op_strings',
				'permission' => $manage,
			),
			'test'    => array(
				'callback'   => 'mankai_app_system_health_op_test',
				'permission' => $manage,
				'write'      => true,
				'args'       => array( 'which' => 'key' ),
			),
		),
	);
	return $resources;
}
