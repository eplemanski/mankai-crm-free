<?php
/**
 * Cleaning for typed text that may hold a link.
 *
 * WordPress's text cleaners delete every percent-encoded byte ("%20", "%C3%A9"), which breaks the links a
 * visitor pastes into a message (Google Maps, Dropbox, Pinterest). These keep those bytes and still remove
 * markup and scripts exactly as the WordPress cleaners do.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cleans typed text the way sanitize_text_field() / sanitize_textarea_field() do, but keeps percent-encoded bytes.
 *
 * @param string $value     The text, already unslashed.
 * @param bool   $multiline True keeps line breaks (a message box); false makes it one line.
 * @return string The cleaned text.
 */
function mankai_fb_sanitize_text_keep_percent( $value, $multiline = false ) {
	$value = (string) $value;
	// Hide each "%xx" behind a marker the cleaners leave alone, clean, then put them back.
	$hidden  = preg_replace( '/%([0-9a-fA-F]{2})/', 'mankaipct$1x', $value );
	$cleaned = $multiline ? sanitize_textarea_field( (string) $hidden ) : sanitize_text_field( (string) $hidden );
	return (string) preg_replace( '/mankaipct([0-9a-fA-F]{2})x/', '%$1', $cleaned );
}

/**
 * Cleans a multi-line text (a message, lead notes) and keeps percent-encoded bytes.
 *
 * @param string $value The text, already unslashed.
 * @return string The cleaned text.
 */
function mankai_fb_sanitize_textarea_keep_percent( $value ) {
	return mankai_fb_sanitize_text_keep_percent( $value, true );
}
