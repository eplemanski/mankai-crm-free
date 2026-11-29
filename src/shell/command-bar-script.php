<?php
/**
 * The context command bar's script (assets/js/shell-command-bar.js): one dropdown open at a time, and the scroll
 * "work mode" in the contexts mankai_admin_portal_get_context_command_bar_work_mode_contexts() lists. A PHP page
 * prints it right after its bar (mankai_admin_portal_echo_context_command_bar_work_mode_script()); a browser-drawn
 * page that draws a bar of its own loads it once and binds each bar it draws (window.mankaiShellCommandBarBind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The script's data: window.mankaiShellCommandBar.
 *
 * @return array{workModeContexts:array<string,int>}
 */
function mankai_admin_portal_command_bar_script_data() {
	$ok_js = array();
	foreach ( mankai_admin_portal_get_context_command_bar_work_mode_contexts() as $slug => $on ) {
		$key = sanitize_key( (string) $slug );
		if ( '' !== $key && $on ) {
			$ok_js[ $key ] = 1;
		}
	}
	return array( 'workModeContexts' => $ok_js );
}

/**
 * Loads the script in the footer with its data, for a page that draws its bars in the browser.
 *
 * @return void
 */
function mankai_admin_portal_enqueue_command_bar_script() {
	$rel = 'assets/js/shell-command-bar.js';
	wp_register_script( 'mankai-shell-command-bar', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . $rel ), true );
	wp_add_inline_script( 'mankai-shell-command-bar', mankai_portal_script_globals_js( array( 'mankaiShellCommandBar' => mankai_admin_portal_command_bar_script_data() ) ), 'before' );
	wp_enqueue_script( 'mankai-shell-command-bar' );
}
