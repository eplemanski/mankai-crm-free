<?php
/**
 * Guided chat: who the assistant is.
 *
 * The studio can give its assistant a name and a picture (Settings > Communications > Chat assistant). Without them
 * the assistant is "<studio name> assistant" with its own mark (drawn by the chat, not a photo). Whatever the name,
 * it always shows beside an "Assistant" tag, so the assistant never passes as a person.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The assistant's standard name: the studio's name followed by "assistant" (the "Name in the chat header" line).
 *
 * @return string
 */
function mankai_gchat_default_assistant_name() {
	return mankai_gchat_say( 'assistant_label' );
}

/**
 * The assistant's name: the one the studio gave it, or the standard one.
 *
 * @return string
 */
function mankai_gchat_assistant_name() {
	$name = (string) mankai_gchat_get_settings()['name'];
	return '' !== $name ? $name : mankai_gchat_default_assistant_name();
}

/**
 * How the assistant introduces itself in the greeting ({assistant}): "Juniper, the Lumen Studio assistant" when the
 * studio named it, "the Lumen Studio assistant" when it did not.
 *
 * @param string $studio The studio's name.
 * @return string
 */
function mankai_gchat_assistant_intro( $studio ) {
	$name = (string) mankai_gchat_get_settings()['name'];
	if ( '' === $name ) {
		/* translators: %s: the studio's name. */
		return sprintf( __( 'the %s assistant', 'mankai-crm' ), $studio );
	}
	/* translators: 1: the name the studio gave its chat assistant, 2: the studio's name. */
	return sprintf( __( '%1$s, the %2$s assistant', 'mankai-crm' ), $name, $studio );
}

/**
 * The picture the studio chose for the assistant: an image in the media library, or 0.
 *
 * @return int Attachment ID.
 */
function mankai_gchat_assistant_photo_id() {
	$id = (int) mankai_gchat_get_settings()['photo'];
	return mankai_gchat_photo_usable( $id ) ? $id : 0;
}

/**
 * Whether an attachment can be the assistant's picture, which every visitor of the site sees: an image in the media
 * library that private media does not mark as a client's confidential file.
 *
 * @param int $id Attachment ID.
 * @return bool
 */
function mankai_gchat_photo_usable( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! function_exists( 'wp_attachment_is_image' ) || ! wp_attachment_is_image( $id ) ) {
		return false;
	}
	return ! ( function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $id ) );
}

/**
 * The address of the assistant's picture at a small size, or '' when it has none (the chat then draws its mark).
 *
 * @param string|int[] $size Image size.
 * @return string
 */
function mankai_gchat_assistant_photo_url( $size = 'thumbnail' ) {
	$id  = mankai_gchat_assistant_photo_id();
	$url = $id && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	return '' !== $url ? esc_url_raw( $url ) : '';
}

/**
 * The assistant's face as an address, for a screen that draws it as a picture (the staff Messages thread): the studio's
 * picture, or the file of the assistant's own mark (the sparkle the chat widget draws on its purple circle).
 *
 * @return string
 */
function mankai_gchat_assistant_avatar_url() {
	$photo = mankai_gchat_assistant_photo_url();
	if ( '' !== $photo ) {
		return $photo;
	}
	return defined( 'MANKAI_PORTAL_FILE' ) ? esc_url_raw( plugins_url( 'assets/img/assistant-mark.svg', MANKAI_PORTAL_FILE ) ) : '';
}

/**
 * The assistant's own mark when it has no picture: a small sparkle, drawn in white on the mark's solid color.
 *
 * @return string SVG markup (fixed, no user data).
 */
function mankai_gchat_mark_svg() {
	return '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2.5c.5 4.6 2.9 7 7.5 7.5-4.6.5-7 2.9-7.5 7.5-.5-4.6-2.9-7-7.5-7.5 4.6-.5 7-2.9 7.5-7.5Z"/><path d="M18.5 15.5c.2 1.8 1.2 2.8 3 3-1.8.2-2.8 1.2-3 3-.2-1.8-1.2-2.8-3-3 1.8-.2 2.8-1.2 3-3Z"/></svg>';
}
