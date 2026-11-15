<?php
/**
 * Messages: the reply box keeps a draft per conversation.
 *
 * The script assets/js/cp-conv-draft.js (with the small helper assets/js/cp-draft.js) saves what is typed
 * in the reply box under the conversation's number and puts it back when that conversation is opened again.
 * It loads wherever the Messages workspace script (assets/js/cp-conv-staff-workspace.js) does.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue the draft scripts when the page prints the Messages workspace script.
 *
 * @return void
 */
function mankai_conv_staff_draft_enqueue() {
	if ( ! wp_script_is( 'mankai-conv-staff-workspace', 'enqueued' ) || wp_script_is( 'mankai-conv-draft', 'enqueued' ) ) {
		return;
	}
	foreach ( array(
		'mankai-draft'      => 'assets/js/cp-draft.js',
		'mankai-conv-draft' => 'assets/js/cp-conv-draft.js',
	) as $handle => $rel ) {
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( ! file_exists( $path ) ) {
			return;
		}
		wp_enqueue_script(
			$handle,
			trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			'mankai-conv-draft' === $handle ? array( 'mankai-draft', 'mankai-conv-staff-workspace' ) : array(),
			(string) filemtime( $path ),
			true
		);
	}
}

add_action( 'wp_print_footer_scripts', 'mankai_conv_staff_draft_enqueue', 5 );
add_action( 'admin_print_footer_scripts', 'mankai_conv_staff_draft_enqueue', 5 );
