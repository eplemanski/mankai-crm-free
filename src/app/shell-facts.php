<?php
/**
 * The `shell` resource: the facts of the screens the page was printed without.
 *
 * A screen's facts (stylesheet, body classes, top bar section, address keys, shell key) are worked out by drawing the
 * shell once for it, which takes a request of its own, so a page printed after an update carries them for at most
 * mankai_app_facts_per_request() screens (src/app/screen-data.php). Until the browser has a screen's shell key a visit
 * to it is a page load. `facts` works out the next few and sends the entries it now has, and the preparing step in the
 * browser (assets/js/src/app/shell/warm.js) asks for them in the background until none is missing, so the first click
 * on any screen is drawn in place. It is the same function the page's own list is made with.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_resources', 'mankai_app_resource_shell_facts', 11 );

/**
 * The `facts` operation of the `shell` resource (src/app/screen-scripts.php registers the resource and its `scripts`
 * operation; this file is loaded with it and named in its `also` list).
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_shell_facts( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	if ( ! isset( $resources['shell'] ) || ! is_array( $resources['shell'] ) ) {
		$resources['shell'] = array(
			'file' => __FILE__,
			'ops'  => array(),
		);
	}
	$resources['shell']['also']         = array_merge( (array) ( $resources['shell']['also'] ?? array() ), array( __FILE__ ) );
	$resources['shell']['ops']['facts'] = array(
		'callback'   => 'mankai_app_shell_op_facts',
		'permission' => 'mankai_app_shell_may_ask',
		'args'       => array( 'route' => 'text' ), // A route name may hold a slash (settings/general); it must name a screen.
	);
	return $resources;
}

/**
 * Permission: any staff member, who is the person the page was printed for.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_shell_may_ask( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Works out the next screens' facts and sends every entry that has its shell key now. With a `route` (the router is
 * about to visit a screen the page was printed without, and asks before deciding, so the visit is drawn in place and
 * not loaded), that screen's facts are worked out first and alone, and only its entry is sent.
 *
 * @param array<string,mixed> $args The operation's arguments: `route`, optional.
 * @return array<string,mixed> mankai_app_ok( route => entry ) with `missing`, how many screens still have none.
 */
function mankai_app_shell_op_facts( array $args ) {
	$wanted  = (string) ( $args['route'] ?? '' );
	$screens = mankai_app_browser_screens( isset( mankai_app_screens()[ $wanted ] ) ? $wanted : '' );
	$ready   = array();
	$missing = 0;
	foreach ( $screens as $route => $screen ) {
		if ( '' === (string) $screen['shell'] ) {
			++$missing;
		} elseif ( '' === $wanted || $route === $wanted ) {
			$ready[ $route ] = $screen;
		}
	}
	return mankai_app_ok( (object) $ready, array( 'missing' => $missing ) );
}
