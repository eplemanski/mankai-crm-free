<?php
/**
 * A screen's reused behaviour scripts (CONTRACT.md section 5c) load only where that screen is drawn: on a page load of
 * its route they are queued as its page would queue them, and on an in-place arrival the router asks the `shell`
 * resource's `scripts` operation for them and runs them through the one pane model (src/app/pane-scripts.php,
 * kit/pane-host.js runScripts()): the plugin's own files, with data only for the window properties declared by name.
 * Scripts that need the page around them (WordPress's media library prints its templates in the footer) or that the
 * pane model refuses cannot arrive that way: the answer says `page`, and the arrival is a page load.
 *
 * A script loaded for one screen stays on the page after that screen is left, as it would after a page load of it
 * followed by in-place visits; a reused script therefore leaves alone what is not its own (cp-actions-menu.js and the
 * workspace's menus).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_resources', 'mankai_app_resource_shell' );

/**
 * The reused script names one screen gives (mankai_app_reused_scripts()).
 *
 * @param string $route The screen's route.
 * @return string[]
 */
function mankai_app_screen_script_names( $route ) {
	$screens = mankai_app_screens();
	return isset( $screens[ $route ] ) ? array_values( array_unique( array_map( 'strval', (array) $screens[ $route ]['scripts'] ) ) ) : array();
}

/**
 * Queue the reused scripts of the screen a page load is for, the way their markup helpers load them, without the
 * markup. No other screen's scripts are queued: a script loaded on a page that does not draw its screen can change
 * what that page does (a menu script closing another screen's menus).
 *
 * @param string $route The screen's route.
 * @return void
 */
function mankai_app_enqueue_reused_scripts( $route ) {
	$known = mankai_app_reused_scripts();
	foreach ( mankai_app_screen_script_names( (string) $route ) as $name ) {
		if ( isset( $known[ $name ] ) && is_callable( $known[ $name ]['enqueue'] ) ) {
			call_user_func_array( $known[ $name ]['enqueue'], $known[ $name ]['args'] );
		}
	}
}

/**
 * The `shell` resource: what the router itself asks for.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_shell( $resources ) {
	$resources          = is_array( $resources ) ? $resources : array();
	$resources['shell'] = array(
		'file' => __FILE__,
		'ops'  => array(
			'scripts' => array(
				'callback'   => 'mankai_app_shell_op_scripts',
				'permission' => 'mankai_app_shell_may_ask_scripts',
				'args'       => array( 'route' => 'text' ), // A route name may hold a slash (settings/general); it must name a screen.
			),
		),
	);
	return $resources;
}

/**
 * Who may ask for a screen's scripts: staff, for a registered screen (a page load of that route queues the same
 * scripts with the same data for them). Whether the route is switched on is the page's question, not this one's: the
 * door's request does not carry the address's renderer switch.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_shell_may_ask_scripts( array $args ) {
	return mankai_app_is_staff() && isset( mankai_app_screens()[ (string) ( $args['route'] ?? '' ) ] );
}

/**
 * A screen's reused scripts as pane-model entries, for an in-place arrival.
 *
 * @param array<string,mixed> $args { route }.
 * @return array<string,mixed> The answer: { page: bool, why: what needs the page ('' when nothing), scripts: entries }.
 */
function mankai_app_shell_op_scripts( array $args ) {
	$known  = mankai_app_reused_scripts();
	$before = (array) wp_scripts()->queue;
	$hooks  = mankai_app_shell_footer_count();
	$media  = did_action( 'wp_enqueue_media' );
	foreach ( mankai_app_screen_script_names( (string) $args['route'] ) as $name ) {
		if ( isset( $known[ $name ] ) && is_callable( $known[ $name ]['enqueue'] ) ) {
			call_user_func_array( $known[ $name ]['enqueue'], $known[ $name ]['args'] );
		}
	}
	$scripts = mankai_app_pane_queued_scripts( $before );
	$why     = mankai_app_pane_scripts_refusal( $scripts );
	if ( did_action( 'wp_enqueue_media' ) !== $media ) {
		$why = 'the media library (its templates print in the footer)';
	} elseif ( mankai_app_shell_footer_count() !== $hooks ) {
		$why = 'markup printed in the footer';
	}
	$page = '' !== $why;
	return mankai_app_ok(
		array(
			'page'    => $page,
			'why'     => $why,
			'scripts' => $page ? array() : $scripts,
		)
	);
}

/**
 * How many callbacks print in the page's footer now: a script whose loading adds one needs that markup, which an
 * in-place arrival does not have.
 *
 * @return int
 */
function mankai_app_shell_footer_count() {
	$count = 0;
	foreach ( array( 'admin_footer', 'admin_print_footer_scripts', 'wp_footer', 'print_media_templates' ) as $hook ) {
		$count += isset( $GLOBALS['wp_filter'][ $hook ] ) ? count( $GLOBALS['wp_filter'][ $hook ]->callbacks, COUNT_RECURSIVE ) : 0;
	}
	return $count;
}
