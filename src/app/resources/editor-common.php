<?php
/**
 * What the two editors' resources share (invoice-editor.php, quote-editor.php): a stored value as the PHP pages show
 * it, and an editor's refusal as the door's answer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stored value as the PHP page shows it: esc_html() and esc_attr() leave an entity already in it (a display name
 * saved as "O'Brien &amp; Co") as it is, so the page shows "&". The browser sets text as text, so it gets that.
 *
 * @param string $text Stored text.
 * @return string
 */
function mankai_app_editor_shown( $text ) {
	return html_entity_decode( esc_html( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * An editor's refusal as the door's answer, with the editor's own words: a person who may not edit it is
 * `forbidden`, and every other refusal is `invalid`, its old code named in `fields`.
 *
 * @param WP_Error $error The editor's refusal.
 * @return array<string,mixed>
 */
function mankai_app_editor_refusal( WP_Error $error ) {
	$code = (string) $error->get_error_code();
	if ( in_array( $code, array( 'forbidden', 'bad_nonce' ), true ) ) {
		return mankai_app_fail( 'forbidden', $error->get_error_message() );
	}
	return mankai_app_fail( 'invalid', $error->get_error_message(), array( $code => $error->get_error_message() ) );
}
