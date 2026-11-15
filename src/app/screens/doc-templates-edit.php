<?php
/**
 * The document template editor screen: what the browser needs to draw the Documents route's editor page
 * (`route=doc-templates&edit=` or `&new=`): its chunk, the rich-text editor script it hosts and its first operations,
 * and the `doc-template-editor` resource it reads and saves through. The resource's callbacks are in
 * ../resources/doc-template-editor.php, read only when one of its operations is asked for.
 *
 * The editor is an editor with its own shell, so it is a screen of its own and a visit to it is a page load
 * (CONTRACT.md section 5c, "An editor on a list's route"). The Documents list (./doc-templates.php) is the screen
 * without `edit` and `new`. A template started from a starter (`new` with `starter`) is this screen's: the `editor`
 * operation seeds it through the free filter the PHP editor uses (mankai_portal_doc_new_template_start()), which a module
 * with starters answers; without one the template is blank, as on the PHP page. The starter library and its preview are
 * the module's own screen (`doc-starter`), and an `edit` that names no template is the list's.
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

add_filter( 'mankai_app_screens', 'mankai_app_screen_doc_templates_edit' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_doc_template_editor' );
add_filter( 'mankai_app_reused_scripts', 'mankai_app_doc_editor_reused_scripts' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_doc_template_edit_is_on', 10, 2 );

/**
 * The template editor screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_doc_templates_edit( $screens ) {
	$screens                       = is_array( $screens ) ? $screens : array();
	$screens['doc-templates-edit'] = array(
		'chunk'       => 'doc-templates-edit',
		'css_route'   => 'doc-templates',
		// The Documents route's page with `edit` or `new` in the address, in the shell the route has for an editor.
		'page'        => array(
			'route' => 'doc-templates',
			'query' => array( 'edit', 'new' ),
		),
		'shell_route' => 'doc-templates',
		'editor'      => true,
		'early'       => true,
		'scripts'     => array( 'doc-tiptap' ),
		'first'       => array(
			array(
				'id'       => 'editor',
				'resource' => 'doc-template-editor',
				'op'       => 'editor',
			),
			array(
				'id'       => 'editor_words',
				'resource' => 'doc-template-editor',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `doc-template-editor` resource: the template an editor address names, its words, and Save.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_doc_template_editor( $resources ) {
	$resources                        = is_array( $resources ) ? $resources : array();
	$resources['doc-template-editor'] = array(
		'file' => dirname( __DIR__ ) . '/resources/doc-template-editor.php',
		'ops'  => array(
			'editor'  => array(
				'callback'   => 'mankai_app_doc_editor_op_editor',
				'permission' => 'mankai_app_doc_editor_may_edit',
				'args'       => array(
					'edit'                => 'key',
					'new'                 => 'bool',
					'starter'             => 'key',
					'cp_doc_entity'       => 'int',
					'cp_portal_doc_saved' => 'text',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_doc_editor_op_strings',
				'permission' => 'mankai_app_doc_editor_may_edit',
			),
			'save'    => array(
				'callback'   => 'mankai_app_doc_editor_op_save',
				'permission' => 'mankai_app_doc_editor_may_edit',
				'write'      => true,
				'args'       => array(
					'id'            => 'key',
					'title'         => 'text',
					'body'          => array(
						'type' => 'html',
						'max'  => 500000,
					),
					'category'      => 'key',
					'version'       => 'key',
					'cp_doc_entity' => 'int',
				),
			),
		),
	);
	return $resources;
}

/**
 * The editor script, which the screen hosts, among the reused scripts: the function the PHP editor loads it with and
 * its handle. It carries no data.
 *
 * @param array<string,array<string,mixed>> $scripts Reused scripts so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_doc_editor_reused_scripts( $scripts ) {
	$scripts               = is_array( $scripts ) ? $scripts : array();
	$scripts['doc-tiptap'] = array(
		'enqueue' => 'mankai_app_doc_editor_enqueue_script',
		'args'    => array(),
		'handles' => array( 'mankai-doc-tiptap-editor' ),
	);
	return $scripts;
}

/**
 * Loads the editor script as the PHP editor's page does.
 *
 * @return void
 */
function mankai_app_doc_editor_enqueue_script() {
	mankai_portal_lazy_require( 'features/doc-templates/renderer.php' );
	mankai_portal_enqueue_tiptap_editor_script();
}

/**
 * Whether the editor screen draws this request: an `edit` that names a stored template, or `new` (with or without a
 * `starter`). An `edit` that names nothing is the list's, by the page's own rule
 * (mankai_portal_doc_templates_resolve_surface()), and the starter library and its preview are the module's screen.
 *
 * @param bool   $on    The switch's answer.
 * @param string $route The screen's name.
 * @return bool
 */
function mankai_app_doc_template_edit_is_on( $on, $route ) {
	if ( 'doc-templates-edit' !== $route || ! $on ) {
		return $on;
	}
	// Only which page this is; nothing is saved here.
	mankai_portal_lazy_require( 'features/doc-templates/renderer.php' );
	$edit = mankai_request_get_key( 'edit' );
	$has  = '' !== $edit && null !== mankai_portal_doc_get_template( $edit );
	// The editor is the same page whether or not the starter library is paid for, so the answer needs no licence check.
	return in_array( mankai_portal_doc_templates_resolve_surface( mankai_request_get_source(), $has ), array( 'edit', 'new' ), true );
}
