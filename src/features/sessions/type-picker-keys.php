<?php
/**
 * The keys of the session type pickers (colour palette, add-on effects) without their labels.
 *
 * The labelled lists (mankai_portal_session_type_color_options(), mankai_portal_session_type_addon_effect_options())
 * translate every label, so they must not run before `init`. The settings sanitizer needs only the keys, and it
 * runs while the plugin is still loading (the Enhanced Navigation check reads the stored settings); a translation
 * call that early makes WordPress print "Translation loading for the mankai-crm domain was triggered too early"
 * on every request. tests/SessionTypeColorKeysTest.php keeps these lists and the labelled ones together.
 *
 * Loaded from type-addons.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The palette keys a session type can be tagged with.
 *
 * @return string[] Keys, in the order of mankai_portal_session_type_color_options(); '' is "no color".
 */
function mankai_portal_session_type_color_keys() {
	return array( '', 'red', 'orange', 'amber', 'green', 'teal', 'blue', 'purple', 'pink', 'gray' );
}

/**
 * The add-on effect keys.
 *
 * @return string[] Keys, in the order of mankai_portal_session_type_addon_effect_options().
 */
function mankai_portal_session_type_addon_effect_keys() {
	return array( 'none', 'extra_time', 'extra_location', 'extra_shooter' );
}
