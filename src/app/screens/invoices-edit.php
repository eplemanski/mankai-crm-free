<?php
/**
 * The invoice editor screen: what the browser needs to draw `route=invoices-edit` (the full-screen invoice editor:
 * the Close bar with Save, the tabbed fields and the live preview of the invoice sheet) and the `invoice-editor`
 * resource it reads and writes. The fields are drawn from data; the sheet in the preview stays server-made, the same
 * sheet the PDF and the client's page are made from (CONTRACT.md section 5e), and every figure on it is PHP's. The
 * resource's callbacks are in ../resources/invoice-editor.php, read only when one of its operations is asked for.
 *
 * Reads: `editor` (the fields and the first sheet), `preview` (the sheet for the unsaved fields), `strings`. Write:
 * `save`, the function the old admin-ajax save calls (mankai_portal_invoice_editor_save()). Every operation needs the
 * finance permission and, for an existing invoice, access to it.
 *
 * A person the finance check refuses keeps the PHP page (it prints its own notice). The editor's early redirects
 * (old editor links, an invoice that cannot be edited) run before either renderer, so the screen is marked `early`:
 * a visit to it is a page load, as a visit to any editor is (its shell is an editor's, src/app/frame.php).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_invoices_edit' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_invoice_editor' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_invoices_edit_route_is_on', 10, 2 );

/**
 * The invoice editor screen. The sheet keeps its fitting script.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_invoices_edit( $screens ) {
	$screens                  = is_array( $screens ) ? $screens : array();
	$screens['invoices-edit'] = array(
		'chunk'   => 'invoices-edit',
		'scripts' => array( 'invoice-sheet-frame' ),
		'early'   => true,
		'first'   => array(
			array(
				'id'       => 'editor',
				'resource' => 'invoice-editor',
				'op'       => 'editor',
			),
			array(
				'id'       => 'strings',
				'resource' => 'invoice-editor',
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
function mankai_app_invoice_editor_form_args() {
	return array(
		'id'         => 'int',
		'title'      => 'text',
		'client'     => 'text',
		'mode'       => 'key',
		'preset'     => 'key',
		'deposit'    => 'text',
		'months'     => 'text',
		'fee'        => 'text',
		'due_day'    => 'text',
		'start'      => 'text',
		'due'        => 'text',
		'draft'      => 'bool',
		'tax'        => 'bool',
		'tax_recalc' => 'bool',
		'notes'      => 'textarea',
		'rows'       => array(
			'rows' => array(
				'key'        => 'int',
				'id'         => 'key',
				'label'      => 'text',
				'qty'        => 'text',
				'unit_price' => 'text',
				'note'       => 'textarea',
			),
			'max'  => 500,
		),
	);
}

/**
 * The `invoice-editor` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_invoice_editor( $resources ) {
	$resources                   = is_array( $resources ) ? $resources : array();
	$may                         = 'mankai_app_invoice_editor_may';
	$form                        = mankai_app_invoice_editor_form_args();
	$resources['invoice-editor'] = array(
		'file' => dirname( __DIR__ ) . '/resources/invoice-editor.php',
		'ops'  => array(
			'editor'  => array(
				'callback'   => 'mankai_app_invoice_editor_op_editor',
				'permission' => $may,
				'args'       => array(
					'invoice' => 'key',
					'client'  => 'int',
				),
			),
			'preview' => array(
				'callback'   => 'mankai_app_invoice_editor_op_preview',
				'permission' => $may,
				'args'       => $form,
			),
			'strings' => array(
				'callback'   => 'mankai_app_invoice_editor_op_strings',
				'permission' => $may,
			),
			'save'    => array(
				'callback'   => 'mankai_app_invoice_editor_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => $form + array( 'version' => 'key' ),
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
function mankai_app_invoices_edit_route_is_on( $on, $route ) {
	if ( ! $on || 'invoices-edit' !== $route ) {
		return (bool) $on;
	}
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
}
