<?php
/**
 * The thread pop-ups' script (assets/js/cp-conv-thread-pops.js): the image viewer and the context pop-up of a
 * conversation thread, cut out of cp-conversation-poll.js. Every place that loads the poll script (the staff workspace,
 * the client portal, the guest widget) names this handle as its dependency.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The thread pop-ups' script (the image viewer and the context pop-up, assets/js/cp-conv-thread-pops.js), registered
 * once: every place that loads cp-conversation-poll.js names it as that script's dependency.
 *
 * @return string The handle.
 */
function mankai_conv_thread_pops_handle() {
	$handle = 'mankai-conv-thread-pops';
	if ( function_exists( 'wp_script_is' ) && ! wp_script_is( $handle, 'registered' ) && defined( 'MANKAI_PORTAL_FILE' ) ) {
		$rel = 'assets/js/cp-conv-thread-pops.js';
		$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : false;
		if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
			$ver = mankai_portal_get_asset_version( $rel, is_string( $ver ) ? $ver : '' );
		}
		wp_register_script( $handle, plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
	}
	return $handle;
}
