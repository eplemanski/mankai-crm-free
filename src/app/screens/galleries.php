<?php
/**
 * The Client Galleries list (`route=galleries`, the card grid): what the browser needs to draw it, and the `galleries`
 * resource it reads and writes (the cards, its words, the New gallery dialog, the delete question and the delete).
 * The callbacks are in ../resources/galleries.php, read only when one of its operations is asked for.
 *
 * The route shares its address with the gallery editor (`cp_edit_gallery`, drawn by the browser: gallery-editor-screen.php),
 * the editor's delete link (`cp_gallery_delete`: answered early, then the list; src/app/old-links/galleries.php) and the
 * create and deliver forms (`cp_add_gallery`, `cp_deliver_gallery`): their handler answers early as it always did
 * (mankai_portal_maybe_handle_gallery_create_redirect()), and what is left of the address is the list, which opens the New
 * gallery dialog for `cp_add_gallery` and shows a failed create's notice. The route is retired (src/app/retired.php): the
 * old PHP page is gone, so no address goes to PHP. A card's badges come from the `mankai_app_gallery_card_badges` filter
 * (the paid marketing module answers it); what a theme or another plugin echoed on the old
 * `mankai_portal_gallery_list_card_badges` hook is not drawn.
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

require_once dirname( __DIR__ ) . '/resources/gallery-editor-screen.php'; // The editor of a gallery, drawn on this route when its address names one.

add_filter( 'mankai_app_screens', 'mankai_app_screen_galleries' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_galleries' );

/**
 * The galleries screen. The New gallery dialog keeps its scripts: the choice dialog's, the client picker's and its
 * own (the form sends once, and a name typed but not picked is not a choice); "Show N more" in the filters keeps the
 * filter menu's.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_galleries( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	$first   = array();
	foreach ( array( 'list', 'strings', 'dialog' ) as $op ) {
		$first[] = array(
			'id'       => $op,
			'resource' => 'galleries',
			'op'       => $op,
		);
	}
	// The editor (`cp_edit_gallery`): its data and words come in the same request as the page, and cost nothing on the list.
	foreach ( array(
		'editor'         => 'open',
		'editor_strings' => 'strings',
	) as $id => $op ) {
		$first[] = array(
			'id'       => $id,
			'resource' => 'gallery_editor',
			'op'       => $op,
		);
	}
	$screens['galleries'] = array(
		'chunk'   => 'galleries',
		'scripts' => array( 'choice-dialog', 'client-picker', 'gallery-new', 'filter-menu', 'more-menu' ),
		'first'   => $first,
	);
	return $screens;
}

/**
 * The `galleries` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_galleries( $resources ) {
	$resources              = is_array( $resources ) ? $resources : array();
	$staff                  = 'mankai_app_galleries_may';
	$resources['galleries'] = array(
		'file' => dirname( __DIR__ ) . '/resources/galleries.php',
		'ops'  => array(
			'list'         => array(
				'callback'   => 'mankai_app_galleries_op_list',
				'permission' => $staff,
				'args'       => array(
					'cp_gal_search'      => 'text',
					'cp_gal_stage'       => 'key',
					'cp_gal_mode'        => 'key',
					'cp_gal_type'        => 'key',
					'cp_gal_sort'        => 'key',
					'from_list'          => 'bool',
					'cp_edit_gallery'    => 'int', // An address that names the editor: the list is not built.
					// An address that names something is that view: no remembered view replaces it (as on the PHP page, whose list memory leaves these addresses alone).
					'cp_add_gallery'     => 'text',
					'cp_deliver_gallery' => 'text',
					'cp_gallery_delete'  => 'text',
				),
			),
			'strings'      => array(
				'callback'   => 'mankai_app_galleries_op_strings',
				'permission' => $staff,
				'args'       => array( 'cp_edit_gallery' => 'int' ),
			),
			'dialog'       => array(
				'callback'   => 'mankai_app_galleries_op_dialog',
				'permission' => $staff,
				'args'       => array( 'cp_edit_gallery' => 'int' ),
			),
			'delete_ask'   => array(
				'callback'   => 'mankai_app_galleries_op_delete_ask',
				'permission' => $staff,
				'args'       => array( 'ids' => 'ints' ),
			),
			'notices_seen' => array(
				'callback'   => 'mankai_app_galleries_op_notices_seen',
				'permission' => $staff,
				'write'      => true,
				'args'       => array( 'names' => 'keys' ),
			),
			'delete'       => array(
				'callback'   => 'mankai_app_galleries_op_delete',
				'permission' => $staff,
				'write'      => true,
				'args'       => array(
					'ids'      => 'ints',
					'versions' => 'keys',
				),
			),
		),
	);
	return $resources;
}

/**
 * Permission for every operation: the list page's own (its handlers check
 * manage_options), through the one definition of staff. The delete checks each gallery again.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_galleries_may( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && current_user_can( 'manage_options' );
}

/**
 * Load the New gallery dialog's own script on a page the browser draws (the dialog's PHP helper loads it on a PHP page).
 *
 * @return void
 */
function mankai_app_galleries_enqueue_new_script() {
	if ( ! function_exists( 'mankai_portal_gallery_new_enqueue_script' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/galleries/renderer.php' );
	}
	if ( function_exists( 'mankai_portal_gallery_new_enqueue_script' ) ) {
		mankai_portal_gallery_new_enqueue_script();
	}
}
