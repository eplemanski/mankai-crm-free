<?php
/**
 * The Session types screen: what the browser needs to draw `route=session-types` (its chunk, the scripts it reuses,
 * its first operations) and the `session-types` resource it reads and writes (the list, the editor, its words and the
 * bulk archive). The resource's callbacks are in ../resources/session-types.php, read only when one of its operations is
 * asked for.
 *
 * The route is also the session type editor (`cp_edit_st`): the same screen draws it from the `editor` operation
 * (src/app/resources/session-types-editor.php), read only here (screens/session-types-edit.md).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/session-types.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_session_types' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_session_types' );

/**
 * The editor's hooks that a module has taken and the browser-drawn editor has no answer for yet. A module with an answer
 * names the hook in the `mankai_app_session_type_editor_answers` filter (the way its piece arrives is the module's:
 * CONTRACT.md 5e and 5f). Free code names no module: it reads its own hooks. A person who asks for the browser's
 * renderer in the address (`mankai_app=1`, a checking tool) is told none: they get the editor as it is.
 *
 * Nothing holds the editor back on this any more (the route is retired, src/app/retired.php, and the PHP editor page is
 * gone); it stays because the four paid modules still answer through the filter and the tests read it
 * (tests/AppSessionTypeEditorGateTest.php). Retire it together with those four answers.
 *
 * @return string[] Hook names.
 */
function mankai_app_session_types_editor_unanswered() {
	if ( true === mankai_app_request_override() ) {
		return array();
	}
	/**
	 * The editor hooks the browser-drawn editor answers for a module that uses them.
	 *
	 * @param string[] $answered Hook names.
	 */
	$answered = (array) apply_filters( 'mankai_app_session_type_editor_answers', array() );
	$open     = array();
	// The page's own list of the hooks (loaded with the page's renderer, always on a site; a harness without it has nothing to hold back).
	$pieces = function_exists( 'mankai_portal_session_type_editor_piece_hooks' ) ? mankai_portal_session_type_editor_piece_hooks() : array();
	foreach ( $pieces as $piece ) {
		$taken = 'action' === $piece[0] ? has_action( $piece[1] ) : has_filter( $piece[1] );
		if ( $taken && ! in_array( $piece[1], $answered, true ) ) {
			$open[] = $piece[1];
		}
	}
	return $open;
}

/**
 * The operations printed with the page: the list, the editor (read only when the address is the editor's, `cp_edit_st`)
 * and the words. The editor is always the browser's: the page that once drew it for a piece nobody had an answer for is
 * gone (the route is retired, src/app/retired.php). A module's piece arrives through its own answer, named in the
 * `mankai_app_session_type_editor_answers` filter (tests/AppSessionTypeEditorGateTest.php checks that each module names every
 * hook it takes); a piece a theme or another plugin prints into the editor with these hooks is not drawn.
 *
 * @return array<int,array<string,string>>
 */
function mankai_app_session_types_first_ops() {
	return array(
		array(
			'id'       => 'list',
			'resource' => 'session-types',
			'op'       => 'list',
		),
		array(
			'id'       => 'editor',
			'resource' => 'session-types',
			'op'       => 'editor',
		),
		array(
			'id'       => 'strings',
			'resource' => 'session-types',
			'op'       => 'strings',
		),
	);
}

/**
 * The Session types screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_session_types( $screens ) {
	$screens                  = is_array( $screens ) ? $screens : array();
	$screens['session-types'] = array(
		'chunk'   => 'session-types',
		// The Offering column filter and the More menu keep their own scripts (CONTRACT.md 5c). The remembered view
		// (list memory) is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'filter-menu', 'more-menu', 'actions-menu', 'media', 'type-rules' ),
		'early'   => false,
		'first'   => mankai_app_session_types_first_ops(),
	);
	return $screens;
}

/**
 * Queues the editor's value rules (assets/js/session-type-editor-rules.js, the file the PHP page's script uses) and the
 * script that words a length (assets/js/duration-words.js), without the words: the `editor` answer carries them.
 *
 * @return void
 */
function mankai_app_session_types_enqueue_rules() {
	wp_enqueue_script( mankai_portal_session_type_editor_rules_script() );
	$rel  = 'assets/js/duration-words.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	wp_enqueue_script( 'mankai-session-type-length-words', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), file_exists( $path ) ? (string) filemtime( $path ) : false, true );
}

/**
 * The `session-types` resource. Every operation is the page's permission: whoever may manage the CRM.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_session_types( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$may                        = 'mankai_app_session_types_may';
	$resources['session-types'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/session-types.php',
		'version' => 'mankai_app_session_types_version',
		'ops'     => array(
			'list'    => array(
				'callback'   => 'mankai_app_session_types_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_st_search' => 'text',
					'cp_st_window' => 'key',
					'cp_st_page'   => 'int',
					'cp_st_saved'  => 'key',
					'cp_edit_st'   => 'key',
					'from_list'    => 'bool',
				),
			),
			'editor'  => array(
				'callback'   => 'mankai_app_session_types_op_editor_read',
				'permission' => $may,
				'args'       => array(
					'cp_edit_st'  => 'key',
					'cp_st_saved' => 'key',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_session_types_op_strings',
				'permission' => $may,
			),
			'archive' => array(
				'callback'   => 'mankai_app_session_types_op_archive',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'keys'     => 'keys',
					'versions' => 'keys',
					'editor'   => 'bool',
				),
			),
			'save'    => array(
				'callback'   => 'mankai_app_session_types_op_save_write',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'fields'  => 'form',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}
