<?php
/**
 * The tags and attributes the Messages markup uses, for wp_kses().
 *
 * The thread, the drawer, the workspace and the cards are assembled from helpers that return markup
 * strings. Where such a string is printed, it passes wp_kses() with the plugin's shared list
 * (src/shared/ui-markup.php): structure and text tags, forms and their fields, links, images and
 * the inline drawings (svg) of its icons. Scripts, styles and event handlers are not on the list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/ui-markup.php';

/**
 * Every tag and attribute the Messages markup may print: the shared base, which holds everything Messages draws.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_conv_allowed_html() {
	return mankai_portal_ui_markup_base_html();
}
