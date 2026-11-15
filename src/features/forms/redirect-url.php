<?php
/**
 * The address a booking form sends people to after they book.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form settings with the "after booking" address cleaned: a web address (http or https) or nothing.
 *
 * @param array $settings Form settings.
 * @return array The settings; redirect_url is '' unless it is an http or https address.
 */
function mankai_fb_safe_settings_redirect( array $settings ) {
	if ( isset( $settings['redirect_url'] ) ) {
		$url                      = is_string( $settings['redirect_url'] ) ? wp_specialchars_decode( $settings['redirect_url'] ) : '';
		$settings['redirect_url'] = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
	}
	return $settings;
}
