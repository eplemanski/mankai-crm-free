<?php
/**
 * The script that remaps leftover action-items bookmarks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remap leftover `#cp-portal-action-items` bookmarks to a live target (assets/js/portal-action-items-anchor.js).
 *
 * @return string
 */
function mankai_portal_obligation_dead_anchor_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-action-items-anchor', 'assets/js/portal-action-items-anchor.js' );
	$html = ob_get_clean();
	return (string) $html;
}
