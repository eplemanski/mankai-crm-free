<?php
/**
 * The Email Events screen's save: what a posted form is cleaned to before it is stored.
 *
 * The checks are the same for every field. Each helper below is one part of
 * mankai_portal_email_events_sanitize_posted_config() (mankai-crm-email-events.php), which joins them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The global email settings a post carries, cleaned.
 *
 * A field the post leaves out keeps the saved value, then the fallback.
 *
 * @param array<string, mixed> $posted   The posted cp_email_events array.
 * @param array<string, mixed> $existing The saved email events option.
 * @param array<string, mixed> $defaults mankai_portal_email_events_get_default_option().
 * @return array<string, mixed> The global settings, in the order they are stored.
 */
function mankai_portal_email_events_sanitize_posted_global( array $posted, array $existing, $defaults ) {
	$existing_global = ( isset( $existing['global'] ) && is_array( $existing['global'] ) ) ? $existing['global'] : array();
	$global          = isset( $posted['global'] ) && is_array( $posted['global'] ) ? $posted['global'] : array();

	$g = static function ( $key, $fallback ) use ( $global, $existing_global ) {
		if ( array_key_exists( $key, $global ) ) {
			return $global[ $key ];
		}
		if ( array_key_exists( $key, $existing_global ) ) {
			return $existing_global[ $key ];
		}
		return $fallback;
	};

	return array(
		'admin_test_email'     => sanitize_email( (string) $g( 'admin_test_email', '' ) ),
		'default_from_name'    => sanitize_text_field( (string) $g( 'default_from_name', $defaults['global']['default_from_name'] ) ),
		'default_from_email'   => sanitize_email( (string) $g( 'default_from_email', $defaults['global']['default_from_email'] ) ),
		'default_reply_to'     => sanitize_email( (string) $g( 'default_reply_to', $defaults['global']['default_reply_to'] ) ),
		'default_content_type' => 'text/html',
		'auto_formatting'      => 0,
		'email_logo_url'       => esc_url_raw( (string) $g( 'email_logo_url', '' ) ),
		'email_accent_color'   => sanitize_text_field( (string) $g( 'email_accent_color', '#262626' ) ),
		'email_business_name'  => sanitize_text_field( (string) $g( 'email_business_name', get_bloginfo( 'name' ) ) ),
		'email_footer_text'    => sanitize_text_field( (string) $g( 'email_footer_text', '' ) ),
		'support_email'        => sanitize_email( (string) $g( 'support_email', '' ) ),
	);
}

/**
 * Sets one event's editable fields from a source row, each one cleaned.
 *
 * @param array<string, mixed> $config    The config being built.
 * @param string               $event_key The event.
 * @param mixed                $src       The row the fields come from: the posted one, or the saved one.
 * @param mixed                $d         The event's default row.
 * @return array<string, mixed> The config with the event's fields set.
 */
function mankai_portal_email_events_with_event_fields( array $config, $event_key, $src, $d ) {
	$config['events'][ $event_key ]['subject']      = sanitize_text_field( (string) ( $src['subject'] ?? $d['subject'] ) );
	$config['events'][ $event_key ]['from_name']    = sanitize_text_field( (string) ( $src['from_name'] ?? '' ) );
	$config['events'][ $event_key ]['from_email']   = sanitize_email( (string) ( $src['from_email'] ?? '' ) );
	$config['events'][ $event_key ]['reply_to']     = sanitize_email( (string) ( $src['reply_to'] ?? '' ) );
	$config['events'][ $event_key ]['greeting']     = mankai_portal_email_events_sanitize_template_html( (string) ( $src['greeting'] ?? $d['greeting'] ) );
	$config['events'][ $event_key ]['body_text']    = mankai_portal_email_events_sanitize_template_html( (string) ( $src['body_text'] ?? $d['body_text'] ) );
	$config['events'][ $event_key ]['data_rows']    = mankai_portal_ee_sanitize_data_rows( (string) ( $src['data_rows'] ?? $d['data_rows'] ) );
	$config['events'][ $event_key ]['next_steps']   = sanitize_textarea_field( (string) ( $src['next_steps'] ?? $d['next_steps'] ) );
	$config['events'][ $event_key ]['cta_label']    = sanitize_text_field( (string) ( $src['cta_label'] ?? $d['cta_label'] ) );
	$config['events'][ $event_key ]['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $src['cta_url'] ?? $d['cta_url'] ) );
	$config['events'][ $event_key ]['closing_text'] = mankai_portal_email_events_sanitize_template_html( (string) ( $src['closing_text'] ?? $d['closing_text'] ) );
	return $config;
}

/**
 * Where a save takes an email's fields from: the saved row, or, with the Pro email customizer, the posted one.
 * Free code never accepts posted subject, body, button or sender fields by itself.
 *
 * @param array<string, mixed> $existing The saved row (or the default one).
 * @param array<string, mixed> $posted   The posted row.
 * @param string               $scope    'ledger' (portal emails) or 'WordPress' (WordPress emails).
 * @return array<string, mixed> The row whose fields the save takes.
 */
function mankai_portal_email_events_posted_event_source( array $existing, array $posted, $scope ) {
	/**
	 * The row an email's fields are taken from on a save. The Pro email customizer returns the posted row.
	 *
	 * @param array<string, mixed> $existing The saved row (or the default one).
	 * @param array<string, mixed> $posted   The posted row.
	 * @param string               $scope    'ledger' or 'WordPress'.
	 */
	return (array) apply_filters( 'mankai_portal_email_events_posted_event_source', $existing, $posted, $scope );
}

/**
 * The per-event settings of a save: the posted rows when the post carries them, else the saved ones.
 *
 * @param array<string, mixed> $config   The config being built.
 * @param array<string, mixed> $posted   The posted cp_email_events array.
 * @param array<string, mixed> $existing The saved email events option.
 * @param array<string, mixed> $defaults mankai_portal_email_events_get_default_option().
 * @param array<string, mixed> $defs     mankai_portal_email_events_get_event_definitions().
 * @return array<string, mixed> The config with every registered event's row set.
 */
function mankai_portal_email_events_sanitize_posted_events( array $config, array $posted, array $existing, $defaults, $defs ) {
	$events_in_post = isset( $posted['events'] ) && is_array( $posted['events'] );
	$events         = $events_in_post ? $posted['events'] : array();
	$existing_evts  = ( isset( $existing['events'] ) && is_array( $existing['events'] ) ) ? $existing['events'] : array();

	foreach ( $defs as $event_key => $def ) {
		$d  = $defaults['events'][ $event_key ];
		$ex = ( isset( $existing_evts[ $event_key ] ) && is_array( $existing_evts[ $event_key ] ) ) ? $existing_evts[ $event_key ] : $d;

		// [ELB-M] PER-TEMPLATE.md: `layout` is this template's own design, and
		// it lives in this option row beside its content. This sanitizer
		// rebuilds the whole option from $defaults plus whatever it explicitly
		// copies forward — exactly the way custom_palettes was once silently
		// deleted (see [EEV-02] below) — so without this every "Save settings"
		// submit would strand every per-template design the studio had built.
		// Above the branches on purpose: it has to survive a post that carries
		// no `events` at all, which is what the plain settings form sends.
		// Carried forward untouched; the builder is the only thing that writes
		// it, through mankai_portal_email_layout_event_save() (src/pro/email-customizer/layout-authoring.php).
		if ( isset( $ex['layout'] ) && is_array( $ex['layout'] ) ) {
			$config['events'][ $event_key ]['layout'] = $ex['layout'];
		}

		if ( ! $events_in_post ) {
			$config['events'][ $event_key ]['enabled']      = ! empty( $ex['enabled'] ) ? 1 : 0;
			$config['events'][ $event_key ]['content_type'] = 'text/html';
			$config = mankai_portal_email_events_with_event_fields( $config, $event_key, $ex, $d );
			continue;
		}

		$row = isset( $events[ $event_key ] ) && is_array( $events[ $event_key ] ) ? $events[ $event_key ] : array();

		// Every save takes the on/off switch.
		$config['events'][ $event_key ]['enabled']      = ! empty( $row['enabled'] ) ? 1 : 0;
		$config['events'][ $event_key ]['content_type'] = 'text/html';

		// Keep the saved words; a posted row is taken only when the email customizer module takes it.
		$config = mankai_portal_email_events_with_event_fields( $config, $event_key, mankai_portal_email_events_posted_event_source( $ex, $row, 'ledger' ), $d );
	}

	return $config;
}

/**
 * The palette a save ends up with: the posted one, else the saved one, else classic.
 *
 * Branding: every save takes it.
 *
 * @param array<string, mixed> $posted   The posted cp_email_events array.
 * @param array<string, mixed> $existing The saved email events option.
 * @return string A palette id that exists.
 */
function mankai_portal_email_events_sanitize_posted_palette( array $posted, array $existing ) {
	$palettes         = function_exists( 'mankai_portal_email_palettes' ) ? mankai_portal_email_palettes() : array();
	$posted_palette   = isset( $posted['palette'] ) ? sanitize_key( (string) $posted['palette'] ) : '';
	$existing_palette = '';
	if ( isset( $existing['palette'] ) ) {
		$existing_palette = sanitize_key( (string) $existing['palette'] );
	} elseif ( isset( $existing['style_pack'] ) && function_exists( 'mankai_portal_email_palette_migrate_map_id' ) ) {
		$existing_palette = mankai_portal_email_palette_migrate_map_id( (string) $existing['style_pack'] );
	}
	$candidate = '' !== $posted_palette ? $posted_palette : $existing_palette;
	return ( '' !== $candidate && isset( $palettes[ $candidate ] ) ) ? $candidate : 'classic';
}
