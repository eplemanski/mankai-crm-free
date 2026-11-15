<?php
/**
 * The Archived chats screen: what the browser needs to draw `route=conversations-archive` and the
 * `conversations-archive` resource it reads (the page of ended chats and its words). The resource's callbacks are in
 * ../resources/conversations-archive.php, read only when one of its operations is asked for. The page has no writes:
 * its only control on a row is a download link, which stays the PHP handler's.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_conversations_archive' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_conversations_archive' );

/**
 * The Archived chats screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_conversations_archive( $screens ) {
	$screens                          = is_array( $screens ) ? $screens : array();
	$screens['conversations-archive'] = array(
		'chunk' => 'conversations-archive',
		'first' => array(
			array(
				'id'       => 'list',
				'resource' => 'conversations-archive',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'conversations-archive',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `conversations-archive` resource: the page of ended chats, and the screen's words. Both are for Messages staff,
 * the page's own check.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_conversations_archive( $resources ) {
	$resources                          = is_array( $resources ) ? $resources : array();
	$staff                              = 'mankai_app_conversations_archive_may_view';
	$resources['conversations-archive'] = array(
		'file' => dirname( __DIR__ ) . '/resources/conversations-archive.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_conversations_archive_op_list',
				'permission' => $staff,
				// The address key the PHP page reads (MANKAI_CONV_ARCHIVE_PAGE_ARG).
				'args'       => array( 'cp_conv_archive_page' => 'int' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_conversations_archive_op_strings',
				'permission' => $staff,
			),
		),
	);
	return $resources;
}
