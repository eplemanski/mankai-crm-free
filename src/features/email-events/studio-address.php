<?php
/**
 * The studio's own address, for the emails the CRM sends the studio.
 *
 * A contact form message, a client's answer to a quote, a gallery more-time request and a booking
 * whose payment couldn't be saved go to the Studio email the studio set in Settings > General (the
 * setup wizard asks for it too), not to the site's WordPress admin email, which is often the web
 * developer's.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The studio's own email address: the Studio email from Settings > General, else the site admin email.
 *
 * @return string Email address, or '' when neither is a valid address.
 */
function mankai_portal_studio_email() {
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$email  = sanitize_email( (string) ( $config['global']['admin_test_email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	}
	return is_email( $email ) ? $email : '';
}
