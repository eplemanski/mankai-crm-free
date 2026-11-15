<?php
/**
 * The form builder screen: what the browser needs to draw the Forms route's builder page (`route=forms&cp_edit_form=`):
 * its chunk, the scripts it hosts and its first operations, and the `forms-builder` resource it reads and saves
 * through. The resource's callbacks are in ../resources/forms-builder.php, read only when one of its operations is
 * asked for.
 *
 * The builder already draws itself in the browser from a data object, with its own scripts (assets/js/forms-builder.js
 * and the paid modules' scripts); this screen draws the frame PHP prints around it (the command bar, the tabs, the
 * panels, the Pro card), starts those scripts on it with the data the resource answers, and stops them when the person
 * leaves. It is an editor with its own shell, so it is a screen of its own and a visit to it is a page load
 * (CONTRACT.md section 5c, "The frame"). The Forms hub (./forms.php) is the screen without `cp_edit_form`.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_forms_edit' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_forms_builder' );

/**
 * The form builder screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_forms_edit( $screens ) {
	$screens               = is_array( $screens ) ? $screens : array();
	$screens['forms-edit'] = array(
		'chunk'       => 'forms-edit',
		'css_route'   => 'forms',
		// The Forms route's page with `cp_edit_form` in the address, in the shell the route has for an editor.
		'page'        => array(
			'route' => 'forms',
			'query' => 'cp_edit_form',
		),
		'shell_route' => 'forms',
		'editor'      => true,
		'early'       => true,
		'scripts'     => array( 'form-builder' ),
		'first'       => array(
			array(
				'id'       => 'page',
				'resource' => 'forms-builder',
				'op'       => 'page',
			),
			array(
				'id'       => 'strings',
				'resource' => 'forms-builder',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `forms-builder` resource: the page (the form, the builder's data, the Pro card and the paid steps piece), the
 * screen's words, and the save.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_forms_builder( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$resources['forms-builder'] = array(
		'file' => dirname( __DIR__ ) . '/resources/forms-builder.php',
		'ops'  => array(
			'page'    => array(
				'callback'   => 'mankai_app_forms_builder_op_page',
				'permission' => 'mankai_app_forms_builder_may_use',
				'args'       => array( 'cp_edit_form' => 'key' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_forms_builder_op_strings',
				'permission' => 'mankai_app_forms_builder_may_use',
			),
			'save'    => array(
				'callback'   => 'mankai_app_forms_builder_op_save',
				'permission' => 'mankai_app_forms_builder_may_use',
				'write'      => true,
				'args'       => array(
					'form_data'        => 'json',
					'form_post_id'     => 'int',
					'session_type_key' => 'key',
					'version'          => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * Loads the builder's scripts on the page load that draws it (src/app/screen-data.php, the `form-builder` reused
 * script): the files the PHP page prints, and the scripts paid modules add through the filter.
 *
 * @return void
 */
function mankai_app_forms_edit_enqueue_scripts() {
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/forms/form-builder-page.php' );
	}
	if ( function_exists( 'mankai_fb_enqueue_builder_app_scripts' ) ) {
		mankai_fb_enqueue_builder_app_scripts();
	}
}
