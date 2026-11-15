<?php
/**
 * The studio's own email events: templates made in the Email Customizer.
 *
 * They are stored under `custom_events` in the email events option and join the
 * catalog after the built-in events, in mankai_portal_email_events_get_event_definitions()
 * (mankai-crm-email-events.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the studio's custom events after the built-in ones.
 *
 * A custom event never replaces an event that is already defined under its key.
 *
 * @param array<string, array<string, mixed>> $defs Event definitions so far, keyed by event key.
 * @return array<string, array<string, mixed>> The same definitions with the custom events added.
 */
function mankai_portal_email_events_add_custom_definitions( $defs ) {
	$opt_key = defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
	$config  = get_option( $opt_key, array() );
	$custom  = is_array( $config['custom_events'] ?? null ) ? $config['custom_events'] : array();
	foreach ( $custom as $ckey => $cdata ) {
		if ( ! isset( $defs[ $ckey ] ) ) {
			$defs[ $ckey ] = array(
				'label'              => sanitize_text_field( $cdata['label'] ?? $ckey ),
				'subject_default'    => sanitize_text_field( $cdata['subject'] ?? '' ),
				'greeting_default'   => sanitize_text_field( $cdata['greeting'] ?? '' ),
				'body_default'       => wp_kses_post( $cdata['body_text'] ?? '' ),
				'data_rows_default'  => $cdata['data_rows'] ?? '',
				'next_steps_default' => wp_kses_post( $cdata['next_steps'] ?? '' ),
				'cta_label_default'  => sanitize_text_field( $cdata['cta_label'] ?? '' ),
				'cta_url_default'    => sanitize_text_field( $cdata['cta_url'] ?? '' ),
				'closing_default'    => wp_kses_post( $cdata['closing_text'] ?? '' ),
				// EMV-02: the legacy project_* pair stays listed so a custom
				// template written before Projects was removed keeps rendering.
				'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_url', 'portal_url', 'support_url', 'project_name', 'project_url' ),
				'_custom'            => true,
			);
		}
	}

	return $defs;
}
