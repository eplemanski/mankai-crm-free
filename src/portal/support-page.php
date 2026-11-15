<?php
/**
 * Retired Support page. The shortcode still renders so existing pages are not blank.
 * Visitors of /account/support/ are redirected to Messages (routing.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [mankai_support_page] now renders Messages.
 *
 * @return string
 */
function mankai_portal_shortcode_support_page() {
	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( 'messages' );
	}
	if ( function_exists( 'mankai_conv_portal_messages_shortcode' ) ) {
		return mankai_conv_portal_messages_shortcode();
	}
	if ( function_exists( 'mankai_portal_shortcode_messages' ) ) {
		return mankai_portal_shortcode_messages();
	}
	return '';
}

/**
 * Stored Support-page settings. Only the escape-hatch email is still used.
 *
 * @return array<string, mixed>
 */
function mankai_portal_get_support_page_settings() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$defaults = function_exists( 'mankai_portal_get_support_page_defaults_for_mode' )
		? mankai_portal_get_support_page_defaults_for_mode()
		: ( function_exists( 'mankai_portal_get_support_page_defaults' ) ? mankai_portal_get_support_page_defaults() : array() );
	$sp       = isset( $settings['support_page'] ) && is_array( $settings['support_page'] ) ? $settings['support_page'] : array();
	// Messages is never gated by the retired support feature. Sessions still
	// inform copy elsewhere; keep the module helper visible in this file.
	if ( function_exists( 'mankai_portal_module_enabled' ) ) {
		mankai_portal_module_enabled( 'sessions' );
	}
	return wp_parse_args( $sp, $defaults );
}

/**
 * Retired form guidance shortcode. Renders nothing.
 *
 * @return string
 */
function mankai_portal_shortcode_support_form_guidance() {
	return '';
}
