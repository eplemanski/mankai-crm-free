<?php
/**
 * The list of tags and attributes the phone app's services may print around their own settings.
 *
 * The install prompt, the notification settings, "Sign out of other devices" and the offline section are
 * built as strings by helpers that escape every value where it is put in; they are printed through
 * wp_kses() with the plugin's shared list (src/shared/ui-markup.php), so a page shows nothing but those tags
 * and attributes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/shared/ui-markup.php';

/**
 * The allowed tags and attributes for the phone app's services: the shared base.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_phone_app_allowed_html() {
	return mankai_portal_ui_markup_base_html();
}
