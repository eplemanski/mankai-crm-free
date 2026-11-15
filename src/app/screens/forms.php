<?php
/**
 * The Forms hub screen: what the browser needs to draw `route=forms` (its chunk and its first operations) and the
 * `forms` resource it reads (the cards and the screen's words). The resource's callbacks are in
 * ../resources/forms.php, read only when one of its operations is asked for.
 *
 * The route is also the form builder (`cp_edit_form`, the forms-edit screen's address, which keeps its PHP page), and a
 * card's Edit and Build links are ordinary page loads. The
 * old new-form and delete links (`cp_new_form`, `cp_delete_form`) never reach a page: they redirect to the hub before
 * anything is drawn (src/app/old-links/forms.php, and the delete with its nonce in form-builder-page.php).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_forms' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_forms' );

/**
 * The Forms hub screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_forms( $screens ) {
	$screens          = is_array( $screens ) ? $screens : array();
	$screens['forms'] = array(
		'chunk' => 'forms',
		'early' => false,
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'forms',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'forms',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `forms` resource: the hub's cards and the screen's words.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_forms( $resources ) {
	$resources          = is_array( $resources ) ? $resources : array();
	$resources['forms'] = array(
		'file' => dirname( __DIR__ ) . '/resources/forms.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_forms_op_list',
				'permission' => 'mankai_app_forms_may_view',
			),
			'strings' => array(
				'callback'   => 'mankai_app_forms_op_strings',
				'permission' => 'mankai_app_forms_may_view',
			),
		),
	);
	return $resources;
}
