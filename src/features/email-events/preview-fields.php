<?php
/**
 * The Email Events screen's live preview: the content fields it builds the email from.
 *
 * The preview (mankai_portal_ajax_email_preview() in mankai-crm-email-events.php) builds the email from the
 * fields the screen posts. The content fields (subject, greeting, message, detail rows, next steps, button,
 * closing note) are the add-on email customizer's; without it the screen has none to post, and the preview
 * shows the email as it is saved.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One email's saved content fields, in the shape the screen posts them.
 *
 * Portal emails and WordPress emails have separate saved settings; the key belongs to one of them. A key that
 * is neither gives no fields.
 *
 * @param string $event_key The event key from the preview request.
 * @return array<string, string> subject, greeting, body_text, data_rows (JSON), next_steps, cta_label, cta_url and closing_text.
 */
function mankai_portal_email_events_preview_saved_fields( $event_key ) {
	$saved = mankai_portal_email_events_get_event_config( $event_key );
	if ( ! $saved ) {
		$saved = mankai_portal_wp_email_events_get_event_config( $event_key );
	}

	$fields = array();
	foreach ( array( 'subject', 'greeting', 'body_text', 'data_rows', 'next_steps', 'cta_label', 'cta_url', 'closing_text' ) as $field ) {
		$fields[ $field ] = (string) ( $saved[ $field ] ?? '' );
	}
	return $fields;
}

/**
 * The preview's content fields, each cleaned as the Email Events save cleans them.
 *
 * @param array<string, mixed> $posted The posted fields (unslashed), or the saved ones.
 * @return array<string, string> The cleaned subject, greeting, body_text, data_rows, next_steps, cta_label, cta_url and closing_text.
 */
function mankai_portal_email_events_preview_clean_fields( array $posted ) {
	return array(
		'subject'      => sanitize_text_field( (string) ( $posted['subject'] ?? '' ) ),
		'greeting'     => mankai_portal_email_events_sanitize_template_html( (string) ( $posted['greeting'] ?? '' ) ),
		'body_text'    => mankai_portal_email_events_sanitize_template_html( (string) ( $posted['body_text'] ?? '' ) ),
		'data_rows'    => mankai_portal_ee_sanitize_data_rows( (string) ( $posted['data_rows'] ?? '' ) ),
		'next_steps'   => sanitize_textarea_field( (string) ( $posted['next_steps'] ?? '' ) ),
		'cta_label'    => sanitize_text_field( (string) ( $posted['cta_label'] ?? '' ) ),
		'cta_url'      => mankai_portal_ee_sanitize_cta_url( (string) ( $posted['cta_url'] ?? '' ) ),
		'closing_text' => mankai_portal_email_events_sanitize_template_html( (string) ( $posted['closing_text'] ?? '' ) ),
	);
}
