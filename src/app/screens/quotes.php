<?php
/**
 * The quotes screen: what the browser needs to draw `route=quotes` (the quotes workspace) and the `quotes` resource
 * it reads and writes. The rail is drawn from data; the selected quote's view and the panel root stay server-made
 * (CONTRACT.md section 5e). The resource's callbacks are in ../resources/quotes.php, read only when one of its
 * operations is asked for; what every workspace resource shares is ../workspace.php.
 *
 * Reads: `list` (the rail), `pane` (the selected quote's view), `panels` (the panel root), `strings`. Writes, each
 * the quote view's own action (mankai_quote_staff_action()): `send`, `resend`, `extend`, `accept`, `decline` (with
 * `reason`), `delete` (with `confirm`). Every operation needs the finance permission (quotes carry prices, and
 * accepting one books a paid session); a write also needs access to that quote.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/workspace.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_quotes' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_quotes' );

/**
 * The quotes screen. The sheet keeps its fitting script.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_quotes( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array( 'list', 'pane', 'panels', 'strings' ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'quotes',
			'op'       => $op,
		);
	}
	$screens['quotes'] = array(
		'chunk'   => 'quotes',
		'scripts' => array( 'invoice-sheet-frame' ),
		'early'   => false,
		'first'   => $first,
	);
	return $screens;
}

/**
 * The `quotes` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_quotes( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	$view      = 'mankai_app_quotes_may_view';
	$read      = mankai_app_ws_args( 'cp_quote_id' );
	$ops       = array(
		'list'    => array(
			'callback'   => 'mankai_app_quotes_op_list',
			'permission' => $view,
			'args'       => $read,
		),
		'pane'    => array(
			'callback'   => 'mankai_app_quotes_op_pane',
			'permission' => $view,
			'args'       => $read,
		),
		'panels'  => array(
			'callback'   => 'mankai_app_quotes_op_panels',
			'permission' => $view,
		),
		'strings' => array(
			'callback'   => 'mankai_app_quotes_op_strings',
			'permission' => $view,
		),
	);
	$own       = array(
		'decline' => array( 'reason' => 'textarea' ),
		'delete'  => array( 'confirm' => 'bool' ),
	);
	foreach ( array( 'send', 'resend', 'extend', 'accept', 'decline', 'delete' ) as $write ) {
		$ops[ $write ] = array(
			'callback'   => 'mankai_app_quotes_op_' . $write,
			'permission' => 'mankai_app_quotes_may_change',
			'write'      => true,
			'args'       => array(
				'id'      => 'int',
				'version' => 'key',
			) + ( $own[ $write ] ?? array() ),
		);
	}
	$resources['quotes'] = array(
		'file' => dirname( __DIR__ ) . '/resources/quotes.php',
		'ops'  => $ops,
	);
	return $resources;
}
