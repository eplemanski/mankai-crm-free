<?php
/**
 * The Clients screen: what the browser needs to draw `route=users` on the desktop (the clients hub: the table of
 * people, its pages, its Type filter and Last activity order, the details drawer and the New client and Edit panes)
 * and the `clients` resource it reads and writes. The resource's callbacks are in ../resources/clients.php, read only
 * when one of its operations is asked for.
 *
 * The older views of the route stay PHP pages: `?cp_ws=1` (the workspace), `?cp_ws_classic=1` (the classic table),
 * a client's archive (`cp_user_archive`) and the `mankai_add_client` redirect. An address carrying one of them is
 * never drawn by the browser (mankai_app_users_stays_php()), and none of them is among the screen's `params`, so a
 * link to one is an ordinary page load.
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

add_filter( 'mankai_app_screens', 'mankai_app_screen_users' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_clients' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_users_stays_php', 10, 2 );

/**
 * The Clients screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_users( $screens ) {
	$screens          = is_array( $screens ) ? $screens : array();
	$screens['users'] = array(
		'chunk'   => 'users',
		// The Type column keeps its own script (CONTRACT.md 5c); the drawer's personal-data tools keep theirs
		// (assets/js/client-privacy.js), and the screen gives them the event they get today.
		'scripts' => array( 'column-filter', 'filter-menu', 'client-privacy' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'clients',
				'op'       => 'list',
			),
			array(
				'id'       => 'open',
				'resource' => 'clients',
				'op'       => 'open',
			),
			array(
				'id'       => 'strings',
				'resource' => 'clients',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `clients` resource: the list, one person's pane, the screen's words, and the writes of the panes.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_clients( $resources ) {
	$resources            = is_array( $resources ) ? $resources : array();
	$view                 = 'mankai_app_clients_may_view';
	$touch                = 'mankai_app_clients_may_touch';
	$person               = array(
		'first' => 'text',
		'last'  => 'text',
		'email' => 'email',
		'phone' => 'text',
		'notes' => 'textarea',
	);
	$resources['clients'] = array(
		'file' => dirname( __DIR__ ) . '/resources/clients.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_clients_op_list',
				'permission' => $view,
				'args'       => array(
					'cp_type'        => 'key',
					'cp_tag'         => 'text',
					'cp_search'      => 'text',
					'cp_users_sort'  => 'key',
					'cp_users_order' => 'key',
					'cp_cl_page'     => 'int',
					'filter'         => 'text',
					'from_list'      => 'bool',
				),
			),
			'open'    => array(
				'callback'   => 'mankai_app_clients_op_open',
				'permission' => $touch,
				'args'       => array(
					'kind'               => 'key',
					'id'                 => 'int',
					'cp_user_id'         => 'int',
					'cp_view_lead'       => 'int',
					'cp_edit_user'       => 'int',
					'cp_open_add_client' => 'bool',
				),
			),
			'invite'  => array(
				'callback'   => 'mankai_app_clients_op_invite',
				'permission' => $touch,
				'args'       => array( 'id' => 'int' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_clients_op_strings',
				'permission' => $view,
			),
			'save'    => array(
				'callback'   => 'mankai_app_clients_op_save',
				'permission' => $touch,
				'write'      => true,
				'args'       => $person + array(
					'kind'     => 'key',
					'id'       => 'int',
					'version'  => 'text',
					'password' => 'password',
					'language' => 'text',
				),
			),
			'create'  => array(
				'callback'   => 'mankai_app_clients_op_create',
				'permission' => $view,
				'write'      => true,
				'args'       => $person + array( 'type' => 'key' ),
			),
			'grant'   => array(
				'callback'   => 'mankai_app_clients_op_grant',
				'permission' => $touch,
				'write'      => true,
				'args'       => array(
					'id'      => 'int',
					'version' => 'text',
				),
			),
			'reset'   => array(
				'callback'   => 'mankai_app_clients_op_reset',
				'permission' => $touch,
				'write'      => true,
				'args'       => array(
					'kind'    => 'key',
					'id'      => 'int',
					'version' => 'text',
				),
			),
		) + mankai_app_clients_option_ops(),
	);
	return $resources;
}

/**
 * The writes of an account's own options on the drawer: `tag` (add or take off one tag) and `keep_from_ai` (the Keep
 * away from AI switch), each for someone who may edit the account (mankai_app_clients_may_change()).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_clients_option_ops() {
	return array(
		'tag'          => array(
			'callback'   => 'mankai_app_clients_op_tag',
			'permission' => 'mankai_app_clients_may_change',
			'write'      => true,
			'args'       => array(
				'id'      => 'int',
				'version' => 'text',
				'add'     => array(
					'type' => 'text',
					'max'  => 200,
				),
				'remove'  => array(
					'type' => 'text',
					'max'  => 200,
				),
			),
		),
		'keep_from_ai' => array(
			'callback'   => 'mankai_app_clients_op_keep_from_ai',
			'permission' => 'mankai_app_clients_may_change',
			'write'      => true,
			'args'       => array(
				'id'      => 'int',
				'version' => 'text',
				'keep'    => 'bool',
			),
		),
	);
}

/**
 * The route stays on PHP for the addresses of its older views and its redirect.
 *
 * @param bool   $on    The switch's answer.
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_users_stays_php( $on, $route ) {
	if ( ! $on || 'users' !== $route ) {
		return (bool) $on;
	}
	// The same tests as mankai_admin_portal_users_page() and mankai_admin_portal_clients_hub_should_render().
	foreach ( array( 'cp_ws', 'cp_ws_classic', 'mankai_add_client' ) as $key ) {
		if ( ! empty( mankai_request_get_text( $key ) ) ) {
			return false;
		}
	}
	return ! ( absint( mankai_request_get_text( 'cp_user_id' ) ) > 0 && '' !== sanitize_key( mankai_request_get_text( 'cp_user_archive' ) ) );
}

/**
 * The drawer's personal-data tools (assets/js/client-privacy.js) on an app page: loaded as the PHP pane loads them
 * (mankai_privacy_client_enqueue(), only for whoever may export or erase), without the PHP hub's script they wait
 * for there, since the screen draws the pane. Named `client-privacy` among the reused scripts (src/app/screen-data.php).
 *
 * @return void
 */
function mankai_app_clients_privacy_enqueue() {
	if ( ! function_exists( 'mankai_privacy_client_enqueue' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/privacy/client-actions.php' );
	}
	if ( function_exists( 'mankai_privacy_client_enqueue' ) ) {
		mankai_privacy_client_enqueue( array() );
	}
}
