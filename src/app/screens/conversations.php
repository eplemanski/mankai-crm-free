<?php
/**
 * The Messages screen: `route=conversations` hosted as it is. Messages already draws itself in the browser with its
 * own scripts and its own REST routes (assets/js/cp-conv-staff-workspace.js, cp-conversation-poll.js, cp-conv-draft.js
 * and the routes in src/features/conversations/); the browser-drawn app puts the markup PHP prints for it in the page,
 * starts those scripts on it (assets/js/cp-conv-page-host.js) and stops them when the person goes to another screen.
 * Its requests stay its own, each with the REST nonce and a permission check (docs/implementation/browser-app/
 * global-scripts.md lists them); the nonce and the open conversation's token are refreshed through Heartbeat
 * (../../features/conversations/nonce-refresh.php).
 *
 * The `conversations` resource (../resources/conversations.php): `page` (read) answers the workspace's markup and what
 * its scripts are started with, from the function the PHP page prints it with.
 *
 * A thread's address has the conversation in the route (`route=conversations/12`) or in `conversation=`: the screen
 * says which query key the route's number stands for (`path_param`), so both open the same thing.
 *
 * A live chat request notification opens `route=conversations&gchat_request=<id>` (with `gchat_answer=accept` and
 * `gchat_key=<key>` on its Accept button). The chat-request check (assets/js/guided-chat-staff.js) is global on every CRM
 * screen and reads those three keys from the page's own address when it loads, so the screen needs nothing of its own:
 * the address is a page load of the app, the script answers it and opens the thread (`conversations/<id>`) the same way
 * it does on the PHP page.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_conversations' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_conversations' );

/**
 * The Messages screen. Its scripts are loaded on every app page load, so a visit never fetches one.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_conversations( $screens ) {
	$screens                  = is_array( $screens ) ? $screens : array();
	$screens['conversations'] = array(
		'chunk'      => 'conversations',
		'scripts'    => array( 'conversations', 'choice-dialog', 'client-picker' ),
		'early'      => false,
		'path_param' => 'conversation',
		'first'      => array(
			array(
				'id'       => 'page',
				'resource' => 'conversations',
				'op'       => 'page',
			),
		),
	);
	return $screens;
}

/**
 * The `conversations` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_conversations( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$resources['conversations'] = array(
		'file' => dirname( __DIR__ ) . '/resources/conversations.php',
		'ops'  => array(
			'page' => array(
				'callback'   => 'mankai_app_conversations_op_page',
				'permission' => 'mankai_app_conversations_may_use',
				// The address keys the PHP page reads (mankai_conv_staff_workspace_request(), the open thread, its session).
				'args'       => array(
					'conversation'   => 'int',
					'bucket'         => 'key',
					'cp_conv_search' => 'text',
					'csearch'        => 'text',
					'cp_conv_status' => 'key',
					'cp_conv_paged'  => 'int',
					'cp_session_id'  => 'int',
					// Read by the workspace script from the address (it opens the Add task panel on it).
					'cp_conv_add'    => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * Loads Messages' scripts on an app page load (src/app/screen-data.php, the `conversations` reused script): the
 * poller, the workspace script, its draft scripts and the host that starts them, without a conversation's data.
 *
 * @return void
 */
function mankai_app_conversations_enqueue_scripts() {
	if ( function_exists( 'mankai_conv_staff_workspace_enqueue_app' ) ) {
		mankai_conv_staff_workspace_enqueue_app();
	}
}
