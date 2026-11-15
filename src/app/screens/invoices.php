<?php
/**
 * The invoices screen: what the browser needs to draw `route=invoices` (the invoices workspace, a rail of invoices
 * and session accounts beside the selected one's invoice sheet) and the `invoices` resource it reads and writes. The
 * rail is drawn from data; the selected invoice's view (the sheet in its frame, the Download button and the Actions
 * menu) and the panel root stay server-made (CONTRACT.md section 5e). The resource's callbacks are in
 * ../resources/invoices.php, read only when one of its operations is asked for; what every workspace resource
 * shares is ../workspace.php.
 *
 * Reads: `list` (the rail), `pane` (the selected invoice's view), `panels` (the panel root), `strings`. Writes, each
 * the function the view's admin-ajax handlers call: `cancel`, `reopen`, `delete` (mankai_invoice_staff_action()) and
 * `remind` (mankai_portal_invoice_reminder_send()). Every operation needs the finance permission and, for a record,
 * access to that record. (The PHP page's own list, detail and counts requests, workspace-ajax.php, check
 * `manage_options` only.)
 *
 * The old record links (`cp_invoice_account`, `cp_edit_invoice`, `cp_edit_general_invoice`) redirect before output to the
 * record's own address (`cp_invoice_id`, src/app/old-links/invoices.php), and so does the path form
 * (`/invoices/account/{id}`). A person the finance check refuses is refused by the screen's first operations
 * (`forbidden`, from the permission above), which carry the words the PHP page printed for them (the door's "This page
 * is unavailable." card); the screen draws that card (kit/refusal.js). No address of the route is handed back to PHP.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/workspace.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_invoices' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_invoices' );

/**
 * The invoices screen. The sheet keeps its fitting script.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_invoices( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array( 'list', 'pane', 'panels', 'strings' ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'invoices',
			'op'       => $op,
		);
	}
	$screens['invoices'] = array(
		'chunk'   => 'invoices',
		'scripts' => array( 'invoice-sheet-frame' ),
		'early'   => false,
		'first'   => $first,
	);
	return $screens;
}

/**
 * The `invoices` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_invoices( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	$view      = 'mankai_app_invoices_may_view';
	$read      = mankai_app_ws_args( 'cp_invoice_id' );
	// What the PHP page prints for a person the finance check refuses (the door's card), sent with `forbidden`.
	$refusal = __( 'This page is unavailable.', 'mankai-crm' );
	$ops     = array(
		'list'    => array(
			'callback'   => 'mankai_app_invoices_op_list',
			'permission' => $view,
			'refusal'    => $refusal,
			'args'       => $read,
		),
		'pane'    => array(
			'callback'   => 'mankai_app_invoices_op_pane',
			'permission' => $view,
			'refusal'    => $refusal,
			'args'       => $read,
		),
		'panels'  => array(
			'callback'   => 'mankai_app_invoices_op_panels',
			'permission' => $view,
			'refusal'    => $refusal,
		),
		'strings' => array(
			'callback'   => 'mankai_app_invoices_op_strings',
			'permission' => $view,
			'refusal'    => $refusal,
		),
	);
	foreach ( array( 'cancel', 'reopen', 'delete', 'remind' ) as $write ) {
		$ops[ $write ] = array(
			'callback'   => 'mankai_app_invoices_op_' . $write,
			'permission' => 'mankai_app_invoices_may_change',
			'write'      => true,
			'args'       => array(
				'id'      => 'int',
				'version' => 'key',
			) + ( 'remind' === $write ? array( 'pay_type' => 'key' ) : array() ),
		);
	}
	$resources['invoices'] = array(
		'file' => dirname( __DIR__ ) . '/resources/invoices.php',
		'ops'  => $ops,
	);
	return $resources;
}

