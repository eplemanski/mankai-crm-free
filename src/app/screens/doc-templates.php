<?php
/**
 * The Documents list screen: what the browser needs to draw `route=doc-templates` (its chunk, the scripts it reuses,
 * its first operations) and the `doc-templates` resource it reads (the templates, the dialog the New template button
 * opens, its words). The resource's callbacks are in ../resources/doc-templates.php, read only when one of its
 * operations is asked for.
 *
 * The route is also the template editor (`edit`, `new`, its own screen with its PHP page) and the starter library and its
 * preview (`library`, `starter_preview`, a module's screens): a row's Edit link and the dialog's cards are ordinary page
 * loads. An `edit` that names no template is this list's (src/app/old-links/doc-templates.php).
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

add_filter( 'mankai_app_screens', 'mankai_app_screen_doc_templates' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_doc_templates' );

/**
 * The Documents list screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_doc_templates( $screens ) {
	$screens                  = is_array( $screens ) ? $screens : array();
	$screens['doc-templates'] = array(
		'chunk'   => 'doc-templates',
		// The Category column filter and the New template dialog keep their own scripts (CONTRACT.md 5c). The
		// remembered view (list memory, an admin_init action) is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'filter-menu', 'choice-dialog' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'doc-templates',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'doc-templates',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `doc-templates` resource: the list and the screen's words. Deleting a template is the page's own link
 * (admin-post, with its nonce and the CRM's confirm), not an operation.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_doc_templates( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$resources['doc-templates'] = array(
		'file' => dirname( __DIR__ ) . '/resources/doc-templates.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_doc_templates_op_list',
				'permission' => 'mankai_app_doc_templates_may_view',
				'args'       => array(
					'cp_doc_search'         => 'text',
					'cp_doc_cat'            => 'key',
					'cp_dt_page'            => 'int',
					'cp_doc_entity'         => 'int',
					'cp_portal_doc_saved'   => 'text',
					'cp_portal_doc_deleted' => 'text',
					'from_list'             => 'bool',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_doc_templates_op_strings',
				'permission' => 'mankai_app_doc_templates_may_view',
			),
		),
	);
	return $resources;
}
