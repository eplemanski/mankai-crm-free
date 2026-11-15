<?php
/**
 * The quote editor screen: what the browser needs to draw `route=quotes-edit` (the full-screen quote editor: the
 * Close bar with Save & send and Save, the tabbed fields and the live preview of the quote sheet) and the
 * `quote-editor` resource it reads and writes. The fields are drawn from data with the editors' shared parts
 * (assets/js/src/app/screens/doc-editor/); the sheet in the preview stays server-made (CONTRACT.md section 5e). The
 * resource's callbacks are in ../resources/quote-editor.php, read only when one of its operations is asked for.
 *
 * Reads: `editor`, `preview`, `strings`. Write: `save` (with `send`), the function the old admin-ajax save calls
 * (mankai_quote_editor_save()). Every operation needs the finance permission and, for an existing quote, access
 * to it. A person the finance check refuses keeps the PHP page; the editor's early redirects run before either
 * renderer, so the screen is marked `early` (a visit to an editor is a page load in any case, src/app/frame.php).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_quotes_edit' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_quote_editor' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_quotes_edit_route_is_on', 10, 2 );

/**
 * The quote editor screen. The sheet keeps its fitting script.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_quotes_edit( $screens ) {
	$screens                = is_array( $screens ) ? $screens : array();
	$screens['quotes-edit'] = array(
		'chunk'   => 'quotes-edit',
		'scripts' => array( 'invoice-sheet-frame' ),
		'early'   => true,
		'first'   => array(
			array(
				'id'       => 'editor',
				'resource' => 'quote-editor',
				'op'       => 'editor',
			),
			array(
				'id'       => 'strings',
				'resource' => 'quote-editor',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The fields the form posts, as the operations declare them: each as the text typed (the save reads and checks each
 * one as it does for the PHP page), and the line rows as a list of records (type `rows`, CONTRACT 5c).
 *
 * @return array<string,string|array<string,string>>
 */
function mankai_app_quote_editor_form_args() {
	return array(
		'id'            => 'int',
		'title'         => 'text',
		'client'        => 'text',
		'valid'         => 'text',
		'discount_type' => 'key',
		'discount'      => 'text',
		'type'          => 'key',
		'date'          => 'text',
		'time'          => 'text',
		'duration'      => 'text',
		'location'      => 'text',
		'retainer'      => 'text',
		'notes'         => 'textarea',
		'internal'      => 'textarea',
		'rows'          => array(
			'rows' => array(
				'key'         => 'int',
				'id'          => 'key',
				'description' => 'text',
				'qty'         => 'text',
				'unit_price'  => 'text',
				'note'        => 'textarea',
				'optional'    => 'bool',
				'default_on'  => 'bool',
			),
			'max'  => 500,
		),
	);
}

/**
 * The `quote-editor` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_quote_editor( $resources ) {
	$resources                 = is_array( $resources ) ? $resources : array();
	$may                       = 'mankai_app_quote_editor_may';
	$form                      = mankai_app_quote_editor_form_args();
	$resources['quote-editor'] = array(
		'file' => dirname( __DIR__ ) . '/resources/quote-editor.php',
		'ops'  => array(
			'editor'  => array(
				'callback'   => 'mankai_app_quote_editor_op_editor',
				'permission' => $may,
				'args'       => array(
					'quote'  => 'key',
					'from'   => 'int',
					'client' => 'int',
					'lead'   => 'int',
				),
			),
			'preview' => array(
				'callback'   => 'mankai_app_quote_editor_op_preview',
				'permission' => $may,
				'args'       => $form,
			),
			'strings' => array(
				'callback'   => 'mankai_app_quote_editor_op_strings',
				'permission' => $may,
			),
			'save'    => array(
				'callback'   => 'mankai_app_quote_editor_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => $form + array(
					'send'    => 'bool',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * The editor stays on its PHP page for a person the finance check refuses (the page says so in its own words).
 *
 * @param bool   $on    The switch's answer.
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_quotes_edit_route_is_on( $on, $route ) {
	if ( ! $on || 'quotes-edit' !== $route ) {
		return (bool) $on;
	}
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
}
