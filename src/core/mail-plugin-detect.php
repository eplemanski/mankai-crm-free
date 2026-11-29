<?php
/**
 * Whether another plugin owns how this site sends email: the fingerprints of the mail plugins the CRM knows, and the
 * check that one of them is active. Used by the delivery status, the delivery log and the old sending account
 * (mail-legacy-smtp.php), which stands down when one is.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fingerprints of the SMTP plugins that own the transport when active.
 *
 * Kept separate from the detection loop so a site running some other mail
 * plugin can register it rather than patching the loop.
 *
 * @return array<string, array{classes: string[], functions: string[], constants: string[], plugins: string[]}>
 */
function mankai_mail_third_party_smtp_signatures() {
	$signatures = array(
		'wp-mail-smtp' => array(
			'classes'   => array( 'WPMailSMTP\Core' ),
			'functions' => array( 'wp_mail_smtp' ),
			'constants' => array( 'WPMS_PLUGIN_VER', 'WPMS_ON' ),
			'plugins'   => array( 'wp-mail-smtp/wp_mail_smtp.php', 'wp-mail-smtp-pro/wp_mail_smtp.php' ),
		),
		'post-smtp'    => array(
			'classes'   => array( 'PostmanWpMail', 'PostSmtp' ),
			'functions' => array(),
			'constants' => array( 'POST_SMTP_VER', 'POST_SMTP_BASE' ),
			'plugins'   => array( 'post-smtp/postman-smtp.php' ),
		),
		'fluent-smtp'  => array(
			'classes'   => array( 'FluentMail\App\Application' ),
			'functions' => array(),
			'constants' => array( 'FLUENTMAIL', 'FLUENTMAIL_PLUGIN_FILE' ),
			'plugins'   => array( 'fluent-smtp/fluent-smtp.php' ),
		),
		'easy-wp-smtp' => array(
			'classes'   => array( 'EasyWPSMTP\Core', 'EasyWPSMTP' ),
			'functions' => array(),
			'constants' => array( 'EasyWPSMTP_PLUGIN_VERSION', 'EASY_WP_SMTP_PLUGIN_FILE' ),
			'plugins'   => array( 'easy-wp-smtp/easy-wp-smtp.php' ),
		),
		'gosmtp'       => array(
			'classes'   => array(),
			'functions' => array( 'gosmtp_load_plugin' ),
			'constants' => array( 'GOSMTP_VERSION' ),
			'plugins'   => array( 'gosmtp/gosmtp.php' ),
		),
		'suremails'    => array(
			'classes'   => array(),
			'functions' => array(),
			'constants' => array( 'SUREMAILS_VERSION' ),
			'plugins'   => array( 'suremails/suremails.php' ),
		),
	);

	/**
	 * Filter the SMTP plugins Mankai stands down for.
	 *
	 * @param array<string, array{classes: string[], functions: string[], constants: string[], plugins: string[]}> $signatures Fingerprints.
	 */
	return (array) apply_filters( 'mankai_mail_third_party_smtp_signatures', $signatures );
}

/**
 * Identify the mail plugin that sends this site's email: active and set up.
 *
 * One that is active but left on its defaults sends through PHP mail, so the
 * Email delivery account keeps sending rather than standing down for it.
 *
 * @return string Identifier of the plugin, or '' when none sends.
 */
function mankai_mail_detect_third_party_smtp() {
	foreach ( mankai_mail_active_mail_plugins() as $slug ) {
		if ( mankai_mail_third_party_smtp_configured( $slug ) ) {
			return $slug;
		}
	}

	return '';
}

/**
 * Known mail plugins that are active, set up or not.
 *
 * Detection is by class/function/constant rather than plugin path wherever
 * possible, because those work on every request; `is_plugin_active()` needs an
 * admin include and misses must-use and network activations.
 *
 * @return string[] Signature keys.
 */
function mankai_mail_active_mail_plugins() {
	$active = array();
	foreach ( mankai_mail_third_party_smtp_signatures() as $slug => $sig ) {
		if ( mankai_mail_signature_matches( (array) $sig ) ) {
			$active[] = (string) $slug;
		}
	}
	return $active;
}

/**
 * Whether one plugin fingerprint is present.
 *
 * @param array<string,string[]> $sig classes, functions, constants, plugins.
 * @return bool
 */
function mankai_mail_signature_matches( array $sig ) {
	foreach ( (array) ( $sig['classes'] ?? array() ) as $class ) {
		if ( class_exists( (string) $class ) ) {
			return true;
		}
	}
	foreach ( (array) ( $sig['functions'] ?? array() ) as $fn ) {
		if ( function_exists( (string) $fn ) ) {
			return true;
		}
	}
	foreach ( (array) ( $sig['constants'] ?? array() ) as $const ) {
		if ( defined( (string) $const ) ) {
			return true;
		}
	}
	if ( function_exists( 'is_plugin_active' ) ) {
		foreach ( (array) ( $sig['plugins'] ?? array() ) as $file ) {
			if ( is_plugin_active( (string) $file ) ) {
				return true;
			}
		}
	}
	return false;
}
