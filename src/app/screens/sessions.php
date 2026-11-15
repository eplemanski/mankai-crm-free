<?php
/**
 * The sessions screen: what the browser needs to draw `route=sessions` (the sessions workspace, three panes: the
 * rail, the work chrome with the selected session's title, status and Actions, and the session's view) and the
 * `sessions` resource it reads and writes. The rail and the chrome are drawn from data; the session's view, its
 * Actions menu (it holds the rows paid modules add through `mankai_portal_session_actions_menu`), its side panels and
 * the panel root stay server-made (CONTRACT.md section 5e). The callbacks are in ../resources/sessions.php, read
 * only when one of its operations is asked for.
 *
 * Reads: `list` (the rail), `pane` (the session's view, with the chrome's words), `panels` (the panel root), `panel`
 * (one side panel, through the function the entity panel endpoint calls), `strings`. Writes, each the function the
 * old handler calls: `notes` (internal notes), `deliver` (deliver the gallery), `workflow` (run a custom workflow),
 * `remind` (the Balance due dialog's payment reminder) and `status` (the status pill, which asks first for a change the
 * client hears about).
 * Every operation needs staff; anything about one session also needs access to that session.
 *
 * The route hands its old deep links to other PHP screens before the workspace (sessions-page.php): those addresses
 * are never drawn by the browser (mankai_app_sessions_route_is_on()).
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

require_once dirname( __DIR__ ) . '/workspace.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_sessions' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_sessions' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_sessions_route_is_on', 10, 2 );

/**
 * The address keys the sessions route hands to another PHP screen (or redirects) before its workspace: the
 * session's documents and document view, the payments and updates archive, the update page, the delete
 * confirmation, the old edit link and the old add link (mankai_portal_admin_sessions_page()).
 *
 * @return string[]
 */
function mankai_app_sessions_php_keys() {
	return array( 'cp_doc_manage', 'cp_doc_view', 'cp_session_archive', 'cp_session_payment', 'cp_session_post_update', 'cp_manage_session', 'cp_delete_session', 'cp_edit_session', 'cp_add_session' );
}

/**
 * The browser never draws an address the route hands to another PHP screen.
 *
 * @param bool   $on    Whether the route is on.
 * @param string $route Route.
 * @return bool
 */
function mankai_app_sessions_route_is_on( $on, $route ) {
	if ( ! $on || 'sessions' !== $route ) {
		return (bool) $on;
	}
	foreach ( mankai_app_sessions_php_keys() as $key ) {
		if ( mankai_request_has_get( $key ) && '' !== mankai_request_get_scalar( $key ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The sessions screen. The session's view and panels keep the scripts that own their behaviour on the PHP page.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_sessions( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array( 'list', 'pane', 'panels', 'strings' ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'sessions',
			'op'       => $op,
		);
	}
	$screens['sessions'] = array(
		'chunk'   => 'sessions',
		'scripts' => array( 'session-view' ),
		'early'   => false,
		'first'   => $first,
	);
	return $screens;
}

/**
 * The writes of the session view's parts drawn from data (the value card, the Balance dialog, the post-sign banner,
 * Move to another client, the status picker): each calls the function its old handler calls, with that handler's
 * permission behind the door's staff check.
 *
 * @param array<string,string> $record The record's arguments (`id`, `version`).
 * @param string               $one    The per-session permission callback.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_sessions_view_write_ops( array $record, $one ) {
	return array(
		'bill'     => array(
			'callback'   => 'mankai_app_sessions_op_bill',
			'permission' => 'mankai_app_sessions_may_bill',
			'write'      => true,
			'args'       => $record,
		),
		'remind'   => array(
			'callback'   => 'mankai_app_sessions_op_remind',
			'permission' => 'mankai_app_sessions_may_remind',
			'write'      => true,
			'args'       => $record + array( 'pay_type' => 'key' ),
		),
		'notices_seen' => array(
			'callback'   => 'mankai_app_sessions_op_notices_seen',
			'permission' => $one,
			'write'      => true,
			'args'       => array(
				'id'    => 'int',
				'names' => 'keys',
			),
		),
		'reassign' => array(
			'callback'   => 'mankai_app_sessions_op_reassign',
			'permission' => 'mankai_app_sessions_may_reassign',
			'write'      => true,
			'args'       => $record + array(
				'client'     => 'int',
				'send_email' => 'bool',
			),
		),
		'status'   => array(
			'callback'   => 'mankai_app_sessions_op_status',
			'permission' => $one,
			'write'      => true,
			'args'       => $record + array(
				'status'    => 'key',
				'confirmed' => 'bool',
			),
		),
	);
}

/**
 * The `sessions` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_sessions( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$staff                 = 'mankai_app_sessions_may_view';
	$one                   = 'mankai_app_sessions_may_touch';
	$read                  = mankai_app_ws_args( 'cp_session_id' );
	$record                = array(
		'id'      => 'int',
		'version' => 'key',
	);
	$ops                   = array(
		'list'     => array(
			'callback'   => 'mankai_app_sessions_op_list',
			'permission' => $staff,
			'args'       => $read,
		),
		'pane'     => array(
			'callback'   => 'mankai_app_sessions_op_pane',
			'permission' => $staff,
			'args'       => $read,
		),
		'panels'   => array(
			'callback'   => 'mankai_app_sessions_op_panels',
			'permission' => $staff,
		),
		'panel'    => array(
			'callback'   => 'mankai_app_sessions_op_panel',
			'permission' => $one,
			'args'       => array(
				'id'        => 'int',
				'panel'     => 'key',
				'panel_arg' => 'key',
			),
		),
		'strings'  => array(
			'callback'   => 'mankai_app_sessions_op_strings',
			'permission' => $staff,
		),
		'notes'    => array(
			'callback'   => 'mankai_app_sessions_op_notes',
			'permission' => $one,
			'write'      => true,
			'args'       => $record + array( 'notes' => 'html' ),
		),
		'deliver'  => array(
			'callback'   => 'mankai_app_sessions_op_deliver',
			'permission' => $one,
			'write'      => true,
			'args'       => $record + array( 'gallery' => 'int' ),
		),
		'workflow' => array(
			'callback'   => 'mankai_app_sessions_op_workflow',
			'permission' => $one,
			'write'      => true,
			'args'       => $record + array( 'workflow' => 'key' ),
		),
	);
	$resources['sessions'] = array(
		'file' => dirname( __DIR__ ) . '/resources/sessions.php',
		'ops'  => $ops + mankai_app_sessions_view_write_ops( $record, $one ),
	);
	return $resources;
}

/**
 * What the session view needs on the page that its markup does not bring (mankai_workspace_render_page() loads them
 * for the PHP page): the media library (adding files to a session) and, on another route's page (a visit to Sessions may then be drawn in place) the scripts and styles the sessions route
 * loads: the free and paid modules give them through `mankai_app_route_assets`, with the route they ask about set
 * to sessions while they run.
 *
 * @return void
 */
function mankai_app_sessions_enqueue_view_scripts() {
	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( 'sessions' );
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	if ( 'sessions' !== $route ) {
		$GLOBALS['mankai_admin_portal_current_route'] = 'sessions'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- set back below.
		do_action( 'mankai_app_route_assets', 'sessions' );
		$GLOBALS['mankai_admin_portal_current_route'] = $route; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the page's own route again.
	}
	if ( function_exists( 'mankai_admin_portal_client_picker_enqueue' ) ) {
		mankai_admin_portal_client_picker_enqueue(); // Move to another client's picker.
	}
	wp_enqueue_media();
}
