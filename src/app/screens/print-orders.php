<?php
/**
 * The print orders screen: what the browser needs to draw `route=print-orders` (the Print Shop workspace) and the
 * `print-orders` resource it reads and writes. The rail is drawn from data; the selected order's view, its side
 * panels and the panel root stay server-made (CONTRACT.md section 5e). The resource's callbacks are in
 * ../resources/print-orders.php, read only when one of its operations is asked for; what every workspace resource
 * shares is ../workspace.php.
 *
 * Reads: `list` (the rail), `pane` (the selected order's view), `panels` (the panel root), `panel` (one side panel:
 * notes, tracking, shipping, problem), `strings`. Writes, each the function the view's admin-ajax handler calls:
 * `set_status` (the stage picker, the next step and Cancel order; it emails the client when that email is on),
 * `set_flag` (rush, problem, archived), `save_panel` (tracking, shipping address, problem note) and `save_notes`.
 * Every operation needs the finance permission (the rows and the view show money); a write and a side panel also
 * need access to that order.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/workspace.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_print_orders' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_print_orders' );

/**
 * The print orders screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_print_orders( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array( 'list', 'pane', 'panels', 'strings' ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'print-orders',
			'op'       => $op,
		);
	}
	$screens['print-orders'] = array(
		'chunk'   => 'print-orders',
		'scripts' => array(),
		'early'   => false,
		'first'   => $first,
	);
	return $screens;
}

/**
 * The `print-orders` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_print_orders( $resources ) {
	$resources                 = is_array( $resources ) ? $resources : array();
	$view                      = 'mankai_app_print_orders_may_view';
	$change                    = 'mankai_app_print_orders_may_change';
	$read                      = mankai_app_ws_args( 'cp_print_order_id' );
	$record                    = array(
		'id'      => 'int',
		'version' => 'key',
	);
	$ops                       = array(
		'list'       => array(
			'callback'   => 'mankai_app_print_orders_op_list',
			'permission' => $view,
			'args'       => $read,
		),
		'pane'       => array(
			'callback'   => 'mankai_app_print_orders_op_pane',
			'permission' => $view,
			'args'       => $read,
		),
		'panels'     => array(
			'callback'   => 'mankai_app_print_orders_op_panels',
			'permission' => $view,
		),
		'panel'      => array(
			'callback'   => 'mankai_app_print_orders_op_panel',
			'permission' => $change,
			'args'       => array(
				'id'    => 'int',
				'panel' => 'key',
			),
		),
		'strings'    => array(
			'callback'   => 'mankai_app_print_orders_op_strings',
			'permission' => $view,
		),
		'set_status' => array(
			'callback'   => 'mankai_app_print_orders_op_set_status',
			'permission' => $change,
			'write'      => true,
			'args'       => $record + array( 'status' => 'key' ),
		),
		'set_flag'   => array(
			'callback'   => 'mankai_app_print_orders_op_set_flag',
			'permission' => $change,
			'write'      => true,
			'args'       => $record + array(
				'flag'  => 'key',
				'value' => 'bool',
				'note'  => 'text',
			),
		),
		'save_panel' => array(
			'callback'   => 'mankai_app_print_orders_op_save_panel',
			'permission' => $change,
			'write'      => true,
			'args'       => $record + array(
				'panel'                => 'key',
				'cp_pof_tracking_url'  => 'link',
				'cp_pof_tracking_note' => 'text',
				'cp_pof_addr_line1'    => 'text',
				'cp_pof_addr_line2'    => 'text',
				'cp_pof_addr_city'     => 'text',
				'cp_pof_addr_state'    => 'text',
				'cp_pof_addr_zip'      => 'text',
				'cp_pof_addr_country'  => 'text',
				'cp_pof_problem_note'  => 'text',
			),
		),
		'save_notes' => array(
			'callback'   => 'mankai_app_print_orders_op_save_notes',
			'permission' => $change,
			'write'      => true,
			'args'       => $record + array( 'notes' => 'textarea' ),
		),
	);
	$resources['print-orders'] = array(
		'file' => dirname( __DIR__ ) . '/resources/print-orders.php',
		'ops'  => $ops,
	);
	return $resources;
}
