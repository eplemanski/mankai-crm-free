<?php
/**
 * The Emails screen: what the browser needs to draw `route=email-customizer` (its chunk, its first operations) and the
 * `email-customizer` resource it reads and writes (the list, its words, and each email's on/off switch). The resource's
 * callbacks are in ../resources/email-customizer.php, read only when one of its operations is asked for.
 *
 * The editor the Pro module adds (`ec_design`, `ec_edit`, `ec_new`) shares the route's address and is a screen of the
 * module's own (email-editor, registered while the editor is licensed), which keeps its PHP page for mankai_app=0 and a
 * build that is not on disk.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/email-customizer.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_email_customizer' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_email_customizer' );

/**
 * The Emails screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_email_customizer( $screens ) {
	$screens                     = is_array( $screens ) ? $screens : array();
	$screens['email-customizer'] = array(
		'chunk'   => 'email-customizer',
		// The column filter keeps its own script (CONTRACT 5c). The remembered view (list memory, an admin_init action)
		// is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'filter-menu' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'email-customizer',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'email-customizer',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `email-customizer` resource. Every operation is the page's and its handler's permission: staff who manage the
 * studio.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_email_customizer( $resources ) {
	$resources                     = is_array( $resources ) ? $resources : array();
	$may                           = 'mankai_app_email_customizer_may';
	$resources['email-customizer'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/email-customizer.php',
		'version' => 'mankai_app_email_customizer_version',
		'ops'     => array(
			'list'    => array(
				'callback'   => 'mankai_app_email_customizer_op_list',
				'permission' => $may,
				'args'       => array(
					'ec_tab'        => 'key',
					'cp_ec_enabled' => 'key',
					'cp_ec_search'  => 'text',
					'cp_ec_page'    => 'int',
					'from_list'     => 'bool',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_email_customizer_op_strings',
				'permission' => $may,
			),
			'toggle'  => array(
				'callback'   => 'mankai_app_email_customizer_op_toggle',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'key'     => 'key',
					'wp'      => 'bool',
					'enabled' => 'bool',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}
