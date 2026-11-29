<?php
/**
 * The Communications pages of Settings the browser draws, beside the ones settings.php registers: the Delivery log
 * (`settings/comm-log`, a list: its own `mail-log` resource, ../resources/mail-log.php) and what Email delivery
 * (`settings/comm-smtp`, a page of nodes the `settings` resource builds) needs besides its nodes: the script behind
 * its Send test email button.
 *
 * Both routes are one chunk with the other Settings pages (chunk `settings`, assets/js/src/app/screens/settings/),
 * whose start() hands the Delivery log to its own list screen.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/settings-comm.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_settings_comm', 20 );
add_filter( 'mankai_app_resources', 'mankai_app_resource_mail_log' );
add_filter( 'mankai_app_route_query', 'mankai_app_settings_comm_route_query', 10, 2 );
add_filter( 'mankai_app_reused_scripts', 'mankai_app_settings_comm_reused_scripts' );

/**
 * The Delivery log's screen, and the script Email delivery's screen reuses.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_settings_comm( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	if ( isset( $screens['settings/comm-smtp'] ) ) {
		$screens['settings/comm-smtp']['scripts'][] = 'comm-connection';
	}
	return array_merge( $screens, mankai_app_settings_comm_routes() );
}

/**
 * The routes this file registers (a family: one module for several routes; the Email delivery route is a page of
 * nodes and is registered with the other Settings pages in settings.php).
 *
 * @return array<string,array<string,mixed>> Route => screen.
 */
function mankai_app_settings_comm_routes() {
	return array(
		'settings/comm-log' => array(
			'chunk'     => 'settings',
			'css_route' => 'settings',
			// The column filters keep their own scripts (CONTRACT.md 5c).
			'scripts'   => array( 'column-filter', 'filter-menu' ),
			'first'     => array(
				array(
					'id'       => 'list',
					'resource' => 'mail-log',
					'op'       => 'list',
				),
				array(
					'id'       => 'strings',
					'resource' => 'mail-log',
					'op'       => 'strings',
				),
			),
		),
	);
}

/**
 * The `mail-log` resource: the log's list and its words. It only reads.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_mail_log( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$may                   = 'mankai_app_mail_log_may';
	$resources['mail-log'] = array(
		'file' => dirname( __DIR__ ) . '/resources/mail-log.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_mail_log_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_mail_status' => 'key',
					'cp_mail_event'  => 'text',
					'cp_mail_q'      => 'text',
					'cp_mail_page'   => 'int',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_mail_log_op_strings',
				'permission' => $may,
			),
		),
	);
	return $resources;
}

/**
 * The Delivery log's page, as its page load has it in the query (src/shell/router.php sets `cps_tab` from the path),
 * so its shell is drawn with its rail row lit.
 *
 * @param array<string,string> $query Query arguments so far.
 * @param string               $route Route name.
 * @return array<string,string>
 */
function mankai_app_settings_comm_route_query( $query, $route ) {
	$query = is_array( $query ) ? $query : array();
	if ( 'settings/comm-log' === (string) $route ) {
		$query['cps_tab'] = 'comm-log';
	}
	return $query;
}

/**
 * The script behind Email delivery's Send test email button, started with the page (it registers its start in
 * window.mankaiPageScripts), and the words it prints.
 *
 * @param array<string,array<string,mixed>> $scripts The reused scripts so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_settings_comm_reused_scripts( $scripts ) {
	$scripts                    = is_array( $scripts ) ? $scripts : array();
	$scripts['comm-connection'] = array(
		'enqueue' => 'mankai_app_settings_comm_enqueue_connection_script',
		'args'    => array(),
		'handles' => array( 'mankai-comm-connection-form' ),
	);
	return $scripts;
}

/**
 * Queues Email delivery's script, on a page that has the Settings rail only (from anywhere else a visit to Settings
 * is a page load, which prints the script itself): the communications code is read then, not on every page load.
 *
 * @return void
 */
function mankai_app_settings_comm_enqueue_connection_script() {
	$route = function_exists( 'mankai_app_mounted_route' ) ? (string) strtok( mankai_app_mounted_route(), '/' ) : 'settings';
	if ( ! function_exists( 'mankai_admin_portal_is_settings_layout_route' ) || ! mankai_admin_portal_is_settings_layout_route( $route ) ) {
		return;
	}
	mankai_portal_lazy_require( 'features/comm-settings/renderer.php' );
	if ( function_exists( 'mankai_comm_connection_enqueue_script' ) ) {
		mankai_comm_connection_enqueue_script();
	}
}
