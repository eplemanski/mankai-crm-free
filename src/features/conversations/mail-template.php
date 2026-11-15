<?php
/**
 * The Email customizer template behind each conversation email.
 *
 * Conversation emails write their own body from the thread (notify.php,
 * claims.php), but the template the Customizer shows for each of them is the
 * studio's: its on/off switch, subject, button label, sign-off and sender. The
 * editor says so ("The subject, the button and the sign-off are yours"), yet
 * none of it was read, and every conversation email went out as "WordPress"
 * from the SMTP mailbox.
 *
 * Loaded by notify.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/core/mail-text.php';

/**
 * Stored template config for a conversation email.
 *
 * @param string $event_key Template key, e.g. conversation_missed_messages.
 * @return array<string,mixed> Empty when the Customizer is not loaded.
 */
function mankai_conv_mail_template_config( $event_key ) {
	if ( '' === (string) $event_key || ! function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		return array();
	}
	$cfg = mankai_portal_email_events_get_event_config( (string) $event_key );
	return is_array( $cfg ) ? $cfg : array();
}

/**
 * Whether the studio left this conversation email switched on.
 *
 * The confirm-email code ignores the switch on purpose: a visitor who typed
 * their address into the chat has been told the code is on its way, and
 * without it they can never carry the conversation on or get replies by email.
 * Its subject, button and sign-off still come from its template.
 *
 * @param string $event_key Template key.
 * @return bool
 */
function mankai_conv_mail_template_on( $event_key ) {
	if ( function_exists( 'mankai_portal_email_event_always_sent' ) && mankai_portal_email_event_always_sent( $event_key ) ) {
		return true;
	}
	$cfg = mankai_conv_mail_template_config( $event_key );
	return array() === $cfg || ! empty( $cfg['enabled'] );
}

/**
 * Merge values for a conversation template.
 *
 * The same resolver the other studio emails use, so every tag the Customizer
 * offers resolves, fed with what the conversation knows (contact_name,
 * sender_name, card_title, conversation_url, message...).
 *
 * @param string              $event_key Template key.
 * @param array<string,mixed> $context   Conversation values.
 * @return array<string,string>
 */
function mankai_conv_mail_template_merge( $event_key, array $context ) {
	if ( function_exists( 'mankai_portal_email_events_prepare_merge_data' ) ) {
		return (array) mankai_portal_email_events_prepare_merge_data( (string) $event_key, $context );
	}
	$merge = array( 'site_name' => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '' );
	foreach ( $context as $key => $value ) {
		if ( is_scalar( $value ) ) {
			$merge[ (string) $key ] = (string) $value;
		}
	}
	return $merge;
}

/**
 * The subject a conversation template ships with.
 *
 * @param string $event_key Template key.
 * @return string '' when unknown.
 */
function mankai_conv_mail_template_default_subject( $event_key ) {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_definitions' ) ) {
		return '';
	}
	$defs = mankai_portal_email_events_get_event_definitions();
	return trim( (string) ( $defs[ (string) $event_key ]['subject_default'] ?? '' ) );
}

/**
 * A template saved while the confirm email carried a link may still use its merge tag, {{conversation_verify_url}}.
 * The chat now confirms with a code, so that link is gone: a link around the tag loses its link (its words stay), the
 * bare tag becomes the code ({{conversation_code}}). The subject never carries the code, old tag or new: the delivery
 * log keeps subjects. No saved wording can send a dead link, or a link that confirms anything.
 *
 * @param array<string,mixed> $cfg Stored template config.
 * @return array<string,mixed>
 */
function mankai_conv_mail_template_without_verify_link( array $cfg ) {
	foreach ( array( 'subject', 'cta_label', 'closing_text' ) as $field ) {
		$text = (string) ( $cfg[ $field ] ?? '' );
		if ( false === strpos( $text, 'conversation_verify_url' ) && ( 'subject' !== $field || false === strpos( $text, 'conversation_code' ) ) ) {
			continue;
		}
		$text          = (string) preg_replace( '#<a\b[^>]*conversation_verify_url[^>]*>(.*?)</a>#is', '$1', $text );
		$tags          = 'subject' === $field ? '/\{\{\s*conversation_(?:verify_url|code)\s*\}\}/' : '/\{\{\s*conversation_verify_url\s*\}\}/';
		$cfg[ $field ] = trim( (string) preg_replace( $tags, 'subject' === $field ? '' : '{{conversation_code}}', $text ) );
	}
	return $cfg;
}

/**
 * Subject, button label, sign-off and headers for one conversation email.
 *
 * A subject the studio changed is used as written (plus the session title the
 * email adds when every message is about one session). An untouched subject
 * keeps the email's own wording, which says the same thing but can count:
 * "3 new messages from Jane". The button always opens the conversation's own
 * link (the caller's), never a URL typed into the template: only the
 * tokenized link opens the thread.
 *
 * @param string              $event_key Template key.
 * @param array<string,mixed> $context   Conversation values for merge tags.
 * @param array<string,mixed> $built_in  subject, subject_suffix and cta_label
 *                                       to use where the template has none;
 *                                       keep_subject for a reminder that must
 *                                       not read like the first notice.
 * @return array{subject:string,cta_label:string,closing_text:string,headers:string[]}
 */
function mankai_conv_mail_template_parts( $event_key, array $context, array $built_in ) {
	$cfg   = mankai_conv_mail_template_without_verify_link( mankai_conv_mail_template_config( $event_key ) );
	$merge = mankai_conv_mail_template_merge( $event_key, $context );
	$mt    = static function ( $text, array $values ) {
		return function_exists( 'mankai_portal_email_events_replace_merge_tags' )
			? mankai_portal_email_events_replace_merge_tags( (string) $text, $values )
			: (string) $text;
	};

	$own     = trim( (string) ( $cfg['subject'] ?? '' ) );
	$custom  = '' !== $own && empty( $built_in['keep_subject'] ) && mankai_conv_mail_template_default_subject( $event_key ) !== $own;
	$subject = $custom ? mankai_mail_plain_text( $mt( $own, $merge ) . (string) ( $built_in['subject_suffix'] ?? '' ) ) : '';
	$label   = sanitize_text_field( $mt( $cfg['cta_label'] ?? '', $merge ) );
	$closing = '';
	// The sign-off is HTML the studio wrote: merge values go in escaped (EMAIL-003).
	if ( '' !== trim( (string) ( $cfg['closing_text'] ?? '' ) ) && function_exists( 'mankai_portal_email_events_escape_merge_values_for_html' ) ) {
		$closing = $mt( $cfg['closing_text'], mankai_portal_email_events_escape_merge_values_for_html( $merge ) );
	}

	return array(
		'subject'      => '' !== $subject ? $subject : mankai_mail_plain_text( (string) ( $built_in['subject'] ?? '' ) ),
		'cta_label'    => '' !== $label ? $label : (string) ( $built_in['cta_label'] ?? '' ),
		'closing_text' => $closing,
		'headers'      => mankai_conv_mail_sender_headers( $cfg ),
	);
}

/**
 * HTML type plus the studio's From and Reply-To, as the lifecycle emails send.
 *
 * The template's own sender fields win, then the global email settings, then
 * the site (mankai_portal_email_events_resolve_sender()).
 *
 * @param array<string,mixed> $cfg Template config.
 * @return string[]
 */
function mankai_conv_mail_sender_headers( array $cfg ) {
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( ! function_exists( 'mankai_portal_email_events_resolve_sender' ) || ! function_exists( 'mankai_portal_email_events_sender_header_lines' ) ) {
		return $headers;
	}
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$sender = mankai_portal_email_events_resolve_sender( $cfg, (array) ( $config['global'] ?? array() ) );
	return array_merge( $headers, mankai_portal_email_events_sender_header_lines( $sender ) );
}
