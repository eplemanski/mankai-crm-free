<?php
/**
 * Plain text for mail headers: subjects and sender names.
 *
 * The site title is stored HTML-escaped ("Wildflower &amp; Pine"), and post
 * titles come back texturized ("Family Session &#8211; Jane"). An email body
 * is HTML, so those render correctly there, but a subject line or a From name
 * is plain text and shows the entities exactly as typed. WordPress decodes its
 * own email subjects for the same reason (retrieve_password() runs the blog
 * name through wp_specialchars_decode()).
 *
 * Loaded by core/mail.php, so every mail path can use these.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One line of plain text for a mail header.
 *
 * Tags are dropped first, then every HTML entity is decoded (a value escaped
 * twice decodes twice), then line breaks and other control characters become
 * spaces, so nothing a merge value carries can start a second header line.
 *
 * @param string $text Text that may hold entities or tags.
 * @return string
 */
function mankai_mail_plain_text( $text ) {
	$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $text ) : strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- fallback before WordPress loads.
	for ( $i = 0; $i < 3; $i++ ) {
		$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $decoded === $text ) {
			break;
		}
		$text = $decoded;
	}
	$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
	return trim( (string) preg_replace( '/\s{2,}/', ' ', $text ) );
}

/**
 * A sender display name that is safe inside "Name <address>".
 *
 * WordPress splits a From header at its first "<" (wp_mail()), so a name
 * holding one would eat the address. Quotes and backslashes are dropped for
 * the same reason.
 *
 * @param string $name Raw name.
 * @return string
 */
function mankai_mail_header_name( $name ) {
	$name = str_replace( array( '<', '>', '"', '\\' ), '', mankai_mail_plain_text( $name ) );
	return trim( (string) preg_replace( '/\s{2,}/', ' ', $name ) );
}

/**
 * The name the studio's email goes out under.
 *
 * The same sender name the lifecycle emails use (Email settings), then the
 * studio name the portal shows, then the site title.
 *
 * @return string Plain text, '' only when the site has no name at all.
 */
function mankai_mail_studio_name() {
	$name = '';
	if ( function_exists( 'mankai_portal_email_events_get_config' ) && function_exists( 'mankai_portal_email_events_resolve_sender' ) ) {
		$config = mankai_portal_email_events_get_config();
		$sender = mankai_portal_email_events_resolve_sender( array(), (array) ( $config['global'] ?? array() ) );
		$name   = mankai_mail_header_name( (string) ( $sender['from_name'] ?? '' ) );
	}
	if ( '' === $name && function_exists( 'mankai_portal_get_studio_name' ) ) {
		$name = mankai_mail_header_name( (string) mankai_portal_get_studio_name() );
	}
	if ( '' === $name && function_exists( 'get_bloginfo' ) ) {
		$name = mankai_mail_header_name( (string) get_bloginfo( 'name' ) );
	}
	return $name;
}

/**
 * A From name for mankai_mail(): the one asked for, else the studio's.
 *
 * Without this, a send with no name became "From: address", and wp_mail()
 * then labelled it "WordPress".
 *
 * @param string $name Requested name ('' for none).
 * @return string
 */
function mankai_mail_default_from_name( $name ) {
	$name = mankai_mail_header_name( (string) $name );
	return '' !== $name ? $name : mankai_mail_studio_name();
}

/**
 * The From name when Mankai's own SMTP carries the message.
 *
 * The SMTP hook has to replace the From address (providers reject one that is
 * not the signed-in mailbox), and it used to replace the name with the SMTP
 * setting too, which is blank unless someone filled it in. The SMTP name still
 * wins when it is set; otherwise the message keeps the name it was sent with,
 * and WordPress's own "WordPress" default becomes the studio's name.
 *
 * @param array<string,mixed> $settings mankai_mail_settings.
 * @param string              $current  The From name the message already has.
 * @return string
 */
function mankai_mail_smtp_from_name( array $settings, $current = '' ) {
	$name = mankai_mail_header_name( (string) ( $settings['from_name'] ?? '' ) );
	if ( '' !== $name ) {
		return $name;
	}
	$current = mankai_mail_header_name( (string) $current );
	if ( '' !== $current && 'WordPress' !== $current ) {
		return $current;
	}
	return mankai_mail_studio_name();
}
