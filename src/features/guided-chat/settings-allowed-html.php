<?php
/**
 * The tags and attributes the guided chat settings print through wp_kses(): its inline icons and the team picker.
 *
 * Both are the plugin's shared list (src/shared/ui-markup.php); the two names stay so each print line says what
 * it prints.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/ui-markup.php';

/**
 * Tags and attributes of the settings page's inline icons: the assistant's mark, the camera badge and the chevrons.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_gchat_svg_allowed_html() {
	return mankai_portal_ui_markup_base_html();
}

/**
 * Tags and attributes of the team picker (mankai_admin_portal_person_picker_multi_html()): the chosen people as
 * pills, the search field, and the list of everyone else, each with an avatar.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_gchat_picker_allowed_html() {
	return mankai_portal_ui_markup_base_html();
}
