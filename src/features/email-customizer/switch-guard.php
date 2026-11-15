<?php
/**
 * What the Emails list's on/off switch may change (mankai_admin_portal_ec_ajax_toggle() in renderer.php):
 * only an email that exists, and never off for one that is always sent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Why a switch change is refused, or '' when it may be saved.
 *
 * @param string               $key     Sanitized email key.
 * @param int                  $enabled 1 to switch on, 0 to switch off.
 * @param bool                 $is_wp   A WordPress account email.
 * @param array<string, mixed> $config  The saved email config (mankai_admin_portal_ec_get_config()).
 * @return string The reason, for the JSON error.
 */
function mankai_admin_portal_ec_toggle_refusal( $key, $enabled, $is_wp, array $config ) {
	if ( '' === $key ) {
		return __( 'Missing key', 'mankai-crm' );
	}
	if ( $is_wp ) {
		$known = function_exists( 'mankai_portal_wp_email_events_get_event_definitions' ) && isset( mankai_portal_wp_email_events_get_event_definitions()[ $key ] );
	} elseif ( 0 === strpos( $key, 'custom_' ) ) {
		$known = isset( $config['custom_events'][ $key ] ) && is_array( $config['custom_events'][ $key ] );
	} else {
		$known = function_exists( 'mankai_portal_email_events_get_event_definitions' ) && isset( mankai_portal_email_events_get_event_definitions()[ $key ] );
	}
	if ( ! $known ) {
		return __( 'That email template does not exist.', 'mankai-crm' );
	}
	if ( ! $enabled && function_exists( 'mankai_portal_email_event_always_sent' ) && mankai_portal_email_event_always_sent( $key ) ) {
		return __( 'This email is always sent, so it cannot be switched off.', 'mankai-crm' );
	}
	return '';
}

/**
 * Switches one email on or off and saves it: what the Emails list's switch does, whether the page's script asks over
 * admin-ajax (mankai_admin_portal_ec_ajax_toggle()) or the browser-drawn list asks through its door. The caller has
 * already checked who is asking.
 *
 * @param string $key     Sanitized email key.
 * @param int    $enabled 1 to switch on, 0 to switch off.
 * @param bool   $is_wp   A WordPress account email.
 * @return string The reason it was refused (nothing saved), or '' when it is saved.
 */
function mankai_admin_portal_ec_set_enabled( $key, $enabled, $is_wp ) {
	$config  = mankai_admin_portal_ec_get_config();
	$refused = mankai_admin_portal_ec_toggle_refusal( $key, $enabled, $is_wp, $config );
	if ( '' !== $refused ) {
		return $refused;
	}

	if ( $is_wp ) {
		$wp_opt = defined( 'MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS : 'mankai_portal_wp_email_events_config';
		$wp_cfg = get_option( $wp_opt, array() );
		$wp_cfg = is_array( $wp_cfg ) ? $wp_cfg : array();
		$events = isset( $wp_cfg['events'] ) && is_array( $wp_cfg['events'] ) ? $wp_cfg['events'] : array();

		$events[ $key ]            = isset( $events[ $key ] ) && is_array( $events[ $key ] ) ? $events[ $key ] : array();
		$events[ $key ]['enabled'] = $enabled;
		$wp_cfg['events']          = $events;
		update_option( $wp_opt, $wp_cfg, false );
		return '';
	}

	if ( strpos( $key, 'custom_' ) === 0 ) {
		$config['custom_events'][ $key ]['enabled'] = $enabled;
	} else {
		if ( ! isset( $config['events'] ) || ! is_array( $config['events'] ) ) {
			$config['events'] = array();
		}
		if ( ! isset( $config['events'][ $key ] ) || ! is_array( $config['events'][ $key ] ) ) {
			$config['events'][ $key ] = array();
		}
		$config['events'][ $key ]['enabled'] = $enabled;
	}

	mankai_admin_portal_ec_save_config( $config );
	return '';
}
