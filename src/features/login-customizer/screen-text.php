<?php
/**
 * Login page screen text: the heading and the line under it on each login
 * screen (sign in, forgot password, new password, create an account).
 *
 * A box left empty in Settings > Login page > Screen text shows the standard
 * wording (mankai_portal_login_get_defaults()), which is also the box's placeholder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The login screens' headings and the lines under them.
 *
 * @return string[]
 */
function mankai_portal_login_screen_text_keys() {
	return array(
		'login_title',
		'login_subtitle',
		'lost_password_title',
		'lost_password_subtitle',
		'reset_password_title',
		'reset_password_subtitle',
		'register_title',
		'register_subtitle',
	);
}

/**
 * The standard wording before 2026-09-29: headings in capitals, and a Create an account screen that
 * said registration was off. Sites saved it as their own text, so a value that is exactly one of these
 * counts as the standard wording.
 *
 * @return array<string,string>
 */
function mankai_portal_login_legacy_screen_text() {
	return array(
		'login_title'          => 'CLIENT ACCESS',
		'lost_password_title'  => 'RESET PASSWORD',
		'reset_password_title' => 'SET NEW PASSWORD',
		'register_title'       => 'REGISTRATION DISABLED',
		'register_subtitle'    => 'Please contact support for access.',
	);
}

/**
 * Give every empty heading and line, and every one still holding the old standard wording, the
 * standard wording.
 *
 * @param array<string,mixed> $cfg Login settings over their defaults.
 * @return array<string,mixed>
 */
function mankai_portal_login_fill_screen_text( array $cfg ) {
	$defaults = mankai_portal_login_get_defaults();
	$legacy   = mankai_portal_login_legacy_screen_text();
	foreach ( mankai_portal_login_screen_text_keys() as $key ) {
		$text = trim( (string) ( $cfg[ $key ] ?? '' ) );
		if ( '' === $text || ( $legacy[ $key ] ?? null ) === $text ) {
			$cfg[ $key ] = $defaults[ $key ];
		}
	}
	return $cfg;
}

/**
 * The standard wording, translated: the same English as mankai_portal_login_get_defaults(), which stays
 * untranslated because it is also read before translations load (the test cookie, on plugins_loaded).
 *
 * @return array<string,string>
 */
function mankai_portal_login_standard_screen_text() {
	return array(
		'login_title'             => __( 'Client Access', 'mankai-crm' ),
		'login_subtitle'          => __( 'Use your account to continue.', 'mankai-crm' ),
		'lost_password_title'     => __( 'Reset your password', 'mankai-crm' ),
		'lost_password_subtitle'  => __( "We'll email you reset instructions.", 'mankai-crm' ),
		'reset_password_title'    => __( 'Set a new password', 'mankai-crm' ),
		'reset_password_subtitle' => __( 'Choose a new password to continue.', 'mankai-crm' ),
		'register_title'          => __( 'Create an account', 'mankai-crm' ),
		'register_subtitle'       => __( 'Fill in your details to get started.', 'mankai-crm' ),
	);
}

/**
 * One heading or line as the page shows it: the studio's own text, or the standard wording translated.
 *
 * @param array<string,mixed> $cfg Login settings (mankai_portal_login_get_settings()).
 * @param string              $key One of mankai_portal_login_screen_text_keys().
 * @return string
 */
function mankai_portal_login_screen_text( array $cfg, $key ) {
	$text     = (string) ( $cfg[ $key ] ?? '' );
	$defaults = mankai_portal_login_get_defaults();
	if ( isset( $defaults[ $key ] ) && $defaults[ $key ] === $text ) {
		return mankai_portal_login_standard_screen_text()[ $key ];
	}
	return $text;
}
