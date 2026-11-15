<?php
/**
 * The markup the phone app prints from its own helpers, and the one list of tags and attributes it may carry.
 *
 * Icons, button insides, avatars, record rows and the message thread are built as strings by the helpers
 * next to the pages that use them, and every value in them is escaped where it is put in. Printing goes
 * through wp_kses() with this list so a page shows nothing but these tags and attributes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/shared/ui-markup.php';

/**
 * The phone app's allowed tags and attributes: the plugin's shared list (src/shared/ui-markup.php) plus what
 * WordPress allows in a post, since the thread and record rows show text people wrote.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_mobile_allowed_html() {
	static $allowed = null; // Built once per request: a phone list prints it for every avatar and icon.
	if ( null === $allowed ) {
		$allowed = mankai_portal_ui_markup_with( function_exists( 'wp_kses_allowed_html' ) ? (array) wp_kses_allowed_html( 'post' ) : array() );
	}
	return $allowed;
}
