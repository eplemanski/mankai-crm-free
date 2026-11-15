<?php
/**
 * The Quick responses screen: what the browser needs to draw `route=quick-emails` and the `quick-emails`
 * resource it reads and writes (the templates, its words, save and delete). The resource's callbacks are in
 * ../resources/quick-emails.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_quick_emails' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_quick_emails' );

/**
 * The Quick responses screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_quick_emails( $screens ) {
	$screens                 = is_array( $screens ) ? $screens : array();
	$screens['quick-emails'] = array(
		'chunk' => 'quick-emails',
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'quick-emails',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'quick-emails',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `quick-emails` resource: the list, the screen's words, and the two writes.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_quick_emails( $resources ) {
	$resources                 = is_array( $resources ) ? $resources : array();
	$manage                    = 'mankai_app_quick_emails_may_manage';
	$view                      = array(
		'cp_qe_search' => 'text',
		'cp_qe_page'   => 'int',
	);
	$resources['quick-emails'] = array(
		'file' => dirname( __DIR__ ) . '/resources/quick-emails.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_quick_emails_op_list',
				'permission' => $manage,
				'args'       => $view,
			),
			'strings' => array(
				'callback'   => 'mankai_app_quick_emails_op_strings',
				'permission' => $manage,
			),
			'save'    => array(
				'callback'   => 'mankai_app_quick_emails_op_save',
				'permission' => $manage,
				'write'      => true,
				'args'       => $view + array(
					'id'      => 'text',
					'title'   => 'text',
					'body'    => 'textarea',
					'version' => 'text',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_quick_emails_op_delete',
				'permission' => $manage,
				'write'      => true,
				'args'       => $view + array(
					'id'      => 'text',
					'version' => 'text',
				),
			),
		),
	);
	return $resources;
}
