<?php
/**
 * The Overview screen (the empty route, the CRM's own address; its screen name is mankai_app_home_screen(),
 * `_dashboard`): its chunk, the script it reuses, its first operations, the `dashboard` resource it reads, and the
 * address keys that belong to the Sessions page (an Overview address that carries one is redirected to the Sessions
 * route before the page starts: src/shell/staff-redirect-routes.php).
 *
 * Every card is its own operation, so one source that fails leaves the others drawn. The callbacks are in
 * ../resources/dashboard.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_dashboard' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_dashboard' );

/**
 * The cards, each one operation of the `dashboard` resource, in the order the page draws them.
 *
 * @return string[]
 */
function mankai_app_dashboard_cards() {
	return array( 'page', 'coming_up', 'todo', 'money', 'website', 'activity', 'actions' );
}

/**
 * The Overview screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_dashboard( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array_merge( mankai_app_dashboard_cards(), array( 'strings' ) ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'dashboard',
			'op'       => $op,
		);
	}
	$screens[ mankai_app_home_screen() ] = array(
		'chunk'      => '_dashboard',
		'css_route'  => '_dashboard',
		// The page's rules are scoped by the class the shell gives the Overview.
		'body_class' => 'cp-admin-portal--dashboard',
		'title'      => __( 'Overview', 'mankai-crm' ),
		// The New session choice keeps its own script (the shell loads it on every staff page too).
		'scripts'    => array( 'choice-dialog' ),
		'early'      => false,
		'first'      => $first,
	);
	return $screens;
}

/**
 * The `dashboard` resource: one read per card, and the screen's words. Money also needs the finance check.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_dashboard( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	$ops       = array();
	foreach ( array_merge( mankai_app_dashboard_cards(), array( 'strings' ) ) as $op ) {
		$ops[ $op ] = array(
			'callback'   => 'mankai_app_dashboard_op_' . $op,
			'permission' => 'money' === $op ? 'mankai_app_dashboard_may_see_money' : 'mankai_app_dashboard_may_view',
		);
	}
	$resources['dashboard'] = array(
		'file' => dirname( __DIR__ ) . '/resources/dashboard.php',
		'ops'  => $ops,
	);
	return $resources;
}
