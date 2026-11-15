<?php
/**
 * The studio's own name and address on its email, where the email settings still hold the site's.
 *
 * A new install stores the email settings with the WordPress site title and admin email as the From name,
 * From address, Reply-To and footer address (src/core/settings.php writes the defaults once). The setup wizard
 * and Settings > General then ask for the studio name and the email clients see, and keep them as the business
 * name and the studio email; nothing moved the sender over, so every email still went out as
 * "Site title <admin@...>". A sender field that still holds the site's value (or nothing) now follows the
 * studio; one the studio typed itself is kept. A mailer plugin that forces its own From (FluentSMTP, WP Mail
 * SMTP...) still replaces this one when it sends, as it does any From.
 *
 * Loaded by sender.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The global email settings with the studio's name and address where they still hold the site's.
 *
 * @param array<string,mixed> $config mankai_portal_email_events_get_config() result.
 * @return array<string,mixed>
 */
function mankai_portal_email_events_apply_studio_identity( $config ) {
	if ( ! is_array( $config ) || ! is_array( $config['global'] ?? null ) ) {
		return $config;
	}
	$global    = $config['global'];
	$site_name = mankai_portal_email_events_site_sender_name();
	$name      = mankai_mail_header_name( (string) ( $global['email_business_name'] ?? '' ) );
	$from_name = mankai_mail_header_name( (string) ( $global['default_from_name'] ?? '' ) );
	if ( '' !== $name && in_array( $from_name, array( '', 'WordPress', $site_name ), true ) ) {
		$global['default_from_name'] = $name;
	}

	$site_addresses = mankai_portal_email_events_site_sender_addresses();
	$email          = strtolower( sanitize_email( (string) ( $global['admin_test_email'] ?? '' ) ) );
	if ( is_email( $email ) && ! in_array( $email, $site_addresses, true ) ) {
		foreach ( array( 'default_from_email', 'default_reply_to', 'support_email' ) as $key ) {
			$current = strtolower( sanitize_email( (string) ( $global[ $key ] ?? '' ) ) );
			if ( '' === $current || in_array( $current, $site_addresses, true ) ) {
				$global[ $key ] = $email;
			}
		}
	}

	$config['global'] = $global;
	return $config;
}

/**
 * What {{site_name}} prints in a studio email: the studio name the wizard and Settings > General keep, else
 * the site title as before. The stock subjects read "Your quote from {{site_name}}", so this is the studio.
 *
 * @return string
 */
function mankai_portal_email_events_studio_site_name() {
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$name   = mankai_mail_plain_text( (string) ( $config['global']['email_business_name'] ?? '' ) );
	return '' !== $name ? $name : (string) get_bloginfo( 'name' );
}

/**
 * The From name a new install stores: the site title as plain header text.
 *
 * @return string
 */
function mankai_portal_email_events_site_sender_name() {
	return function_exists( 'mankai_portal_email_events_get_site_default_from_name' )
		? mankai_mail_header_name( (string) mankai_portal_email_events_get_site_default_from_name() )
		: mankai_mail_header_name( (string) get_bloginfo( 'name' ) );
}

/**
 * The addresses a new install stores as the sender and footer address: the admin email, and the From address
 * the site would use for it, lower case.
 *
 * @return string[]
 */
function mankai_portal_email_events_site_sender_addresses() {
	$addresses = array( sanitize_email( (string) get_option( 'admin_email', '' ) ) );
	if ( function_exists( 'mankai_portal_email_events_get_site_default_from_email' ) ) {
		$addresses[] = sanitize_email( (string) mankai_portal_email_events_get_site_default_from_email() );
	}
	return array_values( array_unique( array_filter( array_map( 'strtolower', $addresses ) ) ) );
}

/**
 * The sender fields that follow a change of studio name or studio email (setup wizard, Settings > General).
 *
 * A sender field that holds the old studio value (it was saved while it followed it) takes the new one, or the
 * site's again when the studio email is cleared. One that still holds the site's needs nothing here: the read
 * above fills it in.
 *
 * @param array<string,mixed> $stored Stored `global` email settings.
 * @param array<string,mixed> $values New business name and/or studio email, as the wizard writes them.
 * @return array<string,mixed> Extra `global` keys to write with $values.
 */
function mankai_portal_email_events_studio_identity_follow( array $stored, array $values ) {
	$extra = array();
	if ( isset( $values['email_business_name'] ) ) {
		$old  = mankai_mail_header_name( (string) ( $stored['email_business_name'] ?? '' ) );
		$from = mankai_mail_header_name( (string) ( $stored['default_from_name'] ?? '' ) );
		if ( '' !== $old && $from === $old ) {
			$extra['default_from_name'] = (string) $values['email_business_name'];
		}
	}
	if ( isset( $values['admin_test_email'] ) ) {
		$old  = strtolower( sanitize_email( (string) ( $stored['admin_test_email'] ?? '' ) ) );
		$new  = sanitize_email( (string) $values['admin_test_email'] );
		$site = array(
			'default_from_email' => function_exists( 'mankai_portal_email_events_get_site_default_from_email' ) ? (string) mankai_portal_email_events_get_site_default_from_email() : '',
			'default_reply_to'   => sanitize_email( (string) get_option( 'admin_email', '' ) ),
			'support_email'      => sanitize_email( (string) get_option( 'admin_email', '' ) ),
		);
		foreach ( $site as $key => $fallback ) {
			$current = strtolower( sanitize_email( (string) ( $stored[ $key ] ?? '' ) ) );
			if ( '' !== $old && $current === $old && ! in_array( $old, mankai_portal_email_events_site_sender_addresses(), true ) ) {
				$extra[ $key ] = is_email( $new ) ? $new : $fallback;
			}
		}
	}
	return $extra;
}
