<?php
/**
 * The Emails list's data (route email-customizer): every type's rows, worked out from the saved settings and the
 * email definitions the studio's work modules allow. The page (renderer.php) and the browser-drawn screen
 * (src/app/resources/email-customizer.php) both read it here.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every type's rows, in list order (mankai_admin_portal_email_list_rows()).
 *
 * @return array<string,array<int,array<string,mixed>>> Type => rows.
 */
function mankai_admin_portal_email_list_all_rows() {
	$config     = mankai_admin_portal_ec_get_config();
	$events_cfg = is_array( $config['events'] ?? null ) ? $config['events'] : array();
	$custom_cfg = is_array( $config['custom_events'] ?? null ) ? $config['custom_events'] : array();

	$definitions = function_exists( 'mankai_portal_email_events_get_event_definitions' )
		? mankai_portal_email_events_get_event_definitions()
		: array();

	$wp_definitions = function_exists( 'mankai_portal_wp_email_events_get_event_definitions' )
		? mankai_portal_wp_email_events_get_event_definitions()
		: array();

	$wp_config     = function_exists( 'mankai_portal_wp_email_events_get_config' )
		? mankai_portal_wp_email_events_get_config()
		: array();
	$wp_events_cfg = is_array( $wp_config['events'] ?? null ) ? $wp_config['events'] : array();

	$ec_mod_scope = function_exists( 'mankai_portal_wf_scope_from_modules' )
		? mankai_portal_wf_scope_from_modules()
		: 'session';

	$system_defs = array();
	foreach ( $definitions as $k => $d ) {
		if ( ! empty( $d['_custom'] ) ) {
			continue;
		}
		$event_mode  = (string) ( $d['mode'] ?? '' );
		$event_scope = function_exists( 'mankai_portal_wf_scope_from_legacy_mode' )
			? mankai_portal_wf_scope_from_legacy_mode( $event_mode )
			: 'session';
		if ( function_exists( 'mankai_portal_wf_scope_allows' ) && ! mankai_portal_wf_scope_allows( $event_scope, $ec_mod_scope ) ) {
			continue;
		}
		$system_defs[ $k ] = $d;
	}

	return mankai_admin_portal_email_list_rows( $system_defs, $events_cfg, $custom_cfg, $wp_definitions, $wp_events_cfg );
}

/**
 * The list's screen-reader subtitle, as the page (renderer.php) and the browser-drawn screen's words
 * (src/app/resources/email-customizer-strings.php) both print it.
 *
 * @return string Translated, not escaped.
 */
function mankai_admin_portal_email_list_subtitle() {
	return __( 'The automated emails, each with its on/off switch.', 'mankai-crm' );
}
