<?php
/**
 * The `shell` resource's `first` operation: what a screen asks for when it starts, answered ahead of the visit.
 *
 * The browser asks for it when a pointer goes down on, or rests on, a link to a screen (assets/js/src/app/shell/intent.js),
 * so the click that follows finds the screen's first data in memory instead of waiting for it. It answers the operations
 * the screen declares as its first ones (the ones a page load of the route runs), for the plain address of the route (no
 * filter, no record), through the dispatcher with reads only: the same permissions, the same arguments check and the
 * same answers as the screen's own request, and an operation that writes is refused as it is on a page load. Nothing is
 * marked as read, seen or used up by it, and nothing is remembered: a filtered view is never asked for (it would be
 * remembered as the list's view, src/app/list-memory.php), and neither is a record.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_resources', 'mankai_app_resource_shell_first', 12 );

/**
 * Adds the `first` operation to the `shell` resource (src/app/screen-scripts.php registers the resource).
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_shell_first( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	if ( ! isset( $resources['shell'] ) || ! is_array( $resources['shell'] ) ) {
		return $resources;
	}
	$resources['shell']['also']         = array_merge( (array) ( $resources['shell']['also'] ?? array() ), array( __FILE__ ) );
	$resources['shell']['ops']['first'] = array(
		'callback'   => 'mankai_app_shell_op_first',
		'permission' => 'mankai_app_shell_may_ask_first',
		'args'       => array( 'route' => 'text' ), // A route name may hold a slash (settings/general); it must name a screen.
	);
	return $resources;
}

/**
 * Who may ask: staff, for a registered screen. Each operation it runs then checks its own permission.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_shell_may_ask_first( array $args ) {
	return mankai_app_is_staff() && isset( mankai_app_screens()[ (string) ( $args['route'] ?? '' ) ] );
}

/**
 * Runs a screen's first operations for its plain address.
 *
 * @param array<string,mixed> $args { route }.
 * @return array<string,mixed> mankai_app_ok( { ops: the operations asked, results: their answers by id } ).
 */
function mankai_app_shell_op_first( array $args ) {
	$screens   = mankai_app_screens();
	$route     = (string) $args['route'];
	$resources = mankai_app_resources();
	// The address of a plain visit to the route: its own name (a route read from it is an argument of some screens) and
	// what its path stands for, as a page load of the route has them (mankai_app_first()).
	$query = http_build_query( array( 'route' => $route ) + mankai_app_route_query( $route ) );
	$ops   = array();
	foreach ( (array) ( $screens[ $route ]['first'] ?? array() ) as $op ) {
		if ( is_array( $op ) && ! empty( $op['id'] ) && ! empty( $op['resource'] ) && ! empty( $op['op'] ) && empty( $op['args'] ) ) {
			$entry = mankai_app_op_entry( $op, $resources );
			$read  = mankai_app_query_args( $query, (array) ( $entry['args'] ?? array() ) ) + mankai_app_route_number_args( $route, $query );
			$next  = array(
				'id'       => (string) $op['id'],
				'resource' => (string) $op['resource'],
				'op'       => (string) $op['op'],
			);
			if ( $read ) {
				$next['args'] = $read;
			}
			$ops[] = $next;
		}
	}
	if ( ! $ops ) {
		return mankai_app_ok(
			array(
				'ops'     => array(),
				'results' => (object) array(),
			)
		);
	}
	$answer = mankai_app_dispatch( $ops, array( 'reads_only' => true ) );
	return mankai_app_ok(
		array(
			'ops'     => $ops,
			'results' => ! empty( $answer['ok'] ) && is_array( $answer['results'] ?? null ) ? (object) $answer['results'] : (object) array(),
		)
	);
}
