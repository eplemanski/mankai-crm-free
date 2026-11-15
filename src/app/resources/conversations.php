<?php
/**
 * Resource `conversations`: Messages (route `conversations`, src/features/conversations/staff-workspace.php) hosted as
 * it is.
 *
 * `page` answers what the PHP page prints for the workspace, from the same function
 * (mankai_conv_staff_workspace_echo_page()): the markup of the three columns and the New message dialog for the
 * address the visit is for, refused like any server-made pane that would hold code (mankai_app_pane_html()), and the
 * data its scripts are started with (the poller's REST address and nonce, as the PHP page prints them in
 * window.mankaiConversationPoll). Reading changes nothing a PHP page load would not.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/conversations/staff-workspace.php' );
}

/**
 * Permission for every operation here: the Messages page's (staff who manage the studio, and the conversation module's
 * own staff test).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_conversations_may_use( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && function_exists( 'mankai_conv_user_is_staff' ) && mankai_conv_user_is_staff();
}

/**
 * Runs a renderer of the PHP page with the address's query and route as the page itself reads them.
 *
 * @param array<string,mixed> $query  The address's query keys.
 * @param callable            $render Prints.
 * @return string|null What it printed, or null when the markup is refused.
 */
function mankai_app_conversations_capture( array $query, $render ) {
	$route = array_key_exists( 'mankai_admin_portal_current_route', $GLOBALS ) ? $GLOBALS['mankai_admin_portal_current_route'] : null;
	// The renderers read their query from the request, as the PHP page's: this one's for the length of the render.
	$get = mankai_request_get_replace( array_map( 'strval', $query ) );
	$GLOBALS['mankai_admin_portal_current_route'] = 'conversations';
	try {
		// The markup only: the scripts it names are Messages' own, enqueued on every app page load
		// (mankai_conv_staff_workspace_enqueue_app()) and started by the screen's host.
		$pane = mankai_app_pane_html( $render );
		return null === $pane ? null : (string) $pane['html'];
	} finally {
		mankai_request_get_restore( $get );
		if ( null === $route ) {
			unset( $GLOBALS['mankai_admin_portal_current_route'] );
		} else {
			$GLOBALS['mankai_admin_portal_current_route'] = $route;
		}
	}
}

/**
 * The page: the workspace's markup and what its scripts are started with, for the address the visit is for.
 *
 * @param array<string,mixed> $args The address's keys the page reads (see the screen's declaration).
 * @return array<string,mixed> mankai_app_ok( { body, poll } ) or `server` when the markup cannot be hosted.
 */
function mankai_app_conversations_op_page( array $args ) {
	$query = array();
	foreach ( array( 'conversation', 'bucket', 'cp_conv_search', 'csearch', 'cp_conv_status', 'cp_conv_paged', 'cp_session_id' ) as $key ) {
		if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] && 0 !== $args[ $key ] ) {
			$query[ $key ] = $args[ $key ];
		}
	}
	$body = mankai_app_conversations_capture(
		$query,
		static function () {
			mankai_conv_staff_workspace_echo_page(
				mankai_conv_staff_resolve_conversation_id(),
				mankai_conv_staff_workspace_request()
			);
		}
	);
	if ( null === $body ) {
		return mankai_app_fail( 'server' );
	}
	return mankai_app_ok(
		array(
			'body' => $body,
			'poll' => mankai_conv_staff_workspace_poll_data( 0 ),
		)
	);
}
