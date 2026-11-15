<?php
/**
 * Resource `tasks`: the words of the Today's Tasks route page (src/shell/minibrain-register.php registers
 * the route). The deck is not data of this resource: it is the overlay the shell prints and the
 * deck's scripts run, on its own endpoints.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every operation here: whoever may use the deck (`manage_options`, as its endpoints ask).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_tasks_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * `strings`: the page's words, the same calls the PHP page makes, and the title the shell's default bar shows.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_tasks_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'bar_title' => function_exists( 'mankai_admin_portal_get_route_title' ) ? (string) mankai_admin_portal_get_route_title( 'tasks' ) : __( 'Tasks', 'mankai-crm' ),
			'heading'   => __( 'Today’s Tasks', 'mankai-crm' ),
			'intro'     => __( 'The tasks that are waiting for you, one card at a time.', 'mankai-crm' ),
			'open'      => __( 'Open Today’s Tasks', 'mankai-crm' ),
		)
	);
}
