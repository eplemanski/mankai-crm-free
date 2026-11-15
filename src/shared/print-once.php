<?php
/**
 * Markup a page prints once (the account panel, the quick-create dialogs): the first call in a request prints it,
 * later calls print nothing. While the browser-drawn app draws a route's shell only to read it
 * (mankai_app_shell_facts(), src/app/screen-data.php), every call prints in full and counts for nothing, so each
 * route's shell is read whole whichever route this request drew first, and a real page still prints its copy once.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the markup named $name prints now.
 *
 * @param string $name What it is (account-panel, quick-create-client, ...).
 * @return bool
 */
function mankai_portal_print_once( $name ) {
	static $printed = array();
	if ( mankai_portal_reading_shell() ) {
		return true;
	}
	if ( isset( $printed[ $name ] ) ) {
		return false;
	}
	$printed[ $name ] = true;
	return true;
}

/**
 * Whether a shell is being drawn only to be read, or set that it is.
 *
 * @param bool|null $set True while drawing one, false after; null to ask.
 * @return bool
 */
function mankai_portal_reading_shell( $set = null ) {
	static $reading = false;
	if ( null !== $set ) {
		$reading = (bool) $set;
	}
	return $reading;
}
