<?php
/**
 * A contact form's submitted fields, cleaned by field type.
 *
 * Split out of booking-form.php, which handles the contact form and is over the size limit.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clean a contact form's submitted fields. Multi-line boxes (the message, and any textarea the form
 * adds) keep their line breaks; every other field is one line of plain text.
 *
 * Only the form's own fields are kept, plus the name, email and message the handler always reads, so a
 * key the visitor makes up never reaches the lead's answers.
 *
 * @param array<string, mixed> $raw  Submitted fields, unslashed: field ID => value.
 * @param array<string, mixed> $form Contact form (mankai_fb_get_intake_form()).
 * @return array<string, string>
 */
function mankai_fb_contact_form_fields( array $raw, array $form ) {
	$multiline = array( 'cf_message' => true );
	$links     = array();
	$known     = array(
		'cf_name'    => true,
		'cf_email'   => true,
		'cf_message' => true,
	);
	foreach ( (array) ( $form['steps'] ?? array() ) as $step ) {
		foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' !== $id ) {
				$known[ $id ] = true;
			}
			if ( 'textarea' === ( $field['type'] ?? '' ) ) {
				$multiline[ $id ] = true;
			} elseif ( 'url' === ( $field['type'] ?? '' ) ) {
				$links[ $id ] = true;
			}
		}
	}
	$fields = array();
	foreach ( $raw as $key => $val ) {
		$key = sanitize_key( (string) $key );
		if ( ! isset( $known[ $key ] ) ) {
			continue;
		}
		$val = is_scalar( $val ) ? (string) $val : '';
		if ( isset( $links[ $key ] ) ) {
			// A link field keeps its %20-style bytes; esc_url_raw() drops markup and anything but a web address.
			$fields[ $key ] = esc_url_raw( trim( $val ) );
		} else {
			// Text keeps %xx bytes too, so a link typed into a message or a plain box arrives whole.
			$fields[ $key ] = mankai_fb_sanitize_text_keep_percent( $val, isset( $multiline[ $key ] ) );
		}
	}
	return $fields;
}
