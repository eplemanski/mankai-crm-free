<?php
/**
 * Who the studio's email comes from, and how the WordPress account emails
 * (password reset, welcome, password and email changed) reach the inbox.
 *
 * Sender names and subjects are plain text (src/core/mail-text.php decodes the
 * site title and texturized titles). The account emails are HTML built from
 * the Email customizer, so their headers must say text/html: a reset email that
 * went out as text/plain showed raw markup, and its link (action=rp&#038;key=)
 * was cut at the "#" by mail clients, which is the "invalid key" bug.
 *
 * Loaded by mankai-crm-email-events.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/core/mail-text.php';
// The studio's own name and address where the email settings still hold the site's.
require_once __DIR__ . '/studio-sender.php';

/**
 * From and Reply-To header lines for a resolved sender.
 *
 * @param array<string,string> $sender mankai_portal_email_events_resolve_sender() result.
 * @return string[]
 */
function mankai_portal_email_events_sender_header_lines( array $sender ) {
	$lines = array();
	$email = sanitize_email( (string) ( $sender['from_email'] ?? '' ) );
	if ( is_email( $email ) ) {
		$name    = mankai_mail_header_name( (string) ( $sender['from_name'] ?? '' ) );
		$lines[] = '' !== $name ? 'From: ' . $name . ' <' . $email . '>' : 'From: ' . $email;
	}
	$reply = sanitize_email( (string) ( $sender['reply_to'] ?? '' ) );
	if ( is_email( $reply ) ) {
		$lines[] = 'Reply-To: ' . $reply;
	}
	return $lines;
}

/**
 * Every header a studio email (mankai_portal_email_events_send_event()) goes out with.
 *
 * The send context can ask for its own Reply-To: a studio notice about a
 * client's contact form or quote passes the client's address, so replying
 * answers the client. It must be a valid address; sanitize_email() leaves no
 * line break in it.
 *
 * @param array<string,mixed> $event_cfg Template config.
 * @param array<string,mixed> $global    Global email settings.
 * @param array<string,mixed> $context   Send context (reply_to).
 * @param string              $unsub_url Opt-out URL, '' for a transactional email.
 * @return string[]
 */
function mankai_portal_email_events_send_headers( array $event_cfg, array $global, array $context, $unsub_url = '' ) {
	$sender = mankai_portal_email_events_resolve_sender( $event_cfg, $global );
	$asked  = sanitize_email( str_replace( array( "\r", "\n" ), '', (string) ( $context['reply_to'] ?? '' ) ) );
	if ( is_email( $asked ) ) {
		$sender['reply_to'] = $asked;
	}
	return array_merge(
		array( 'Content-Type: text/html; charset=UTF-8' ),
		mankai_portal_email_events_sender_header_lines( $sender ),
		mankai_portal_email_events_unsubscribe_header_lines( $unsub_url )
	);
}

/**
 * The RFC 8058 one-click unsubscribe pair, or nothing.
 *
 * Gmail and Yahoo bulk-sender rules want both lines (A4-11).
 *
 * @param string $url Opt-out URL, '' for a transactional email.
 * @return string[]
 */
function mankai_portal_email_events_unsubscribe_header_lines( $url ) {
	$url = trim( str_replace( array( "\r", "\n" ), '', (string) $url ) );
	if ( '' === $url ) {
		return array();
	}
	return array( 'List-Unsubscribe: <' . $url . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
}

/**
 * A WordPress account email subject, ready for core.
 *
 * Core sends the new-user, password-changed and email-changed subjects through
 * sprintf( $subject, $blogname ), so a "%" in the subject (a site title such as
 * "100% Photo") would break the email; it is doubled here. Entities are decoded
 * because core undoes only some of them, and on two of these none at all.
 *
 * @param string $subject Compiled subject.
 * @return string
 */
function mankai_portal_wp_email_events_core_subject( $subject ) {
	return str_replace( '%', '%%', mankai_mail_plain_text( $subject ) );
}

/**
 * Whether a message body is a whole HTML document.
 *
 * @param string $message Body.
 * @return bool
 */
function mankai_portal_wp_email_events_is_html_document( $message ) {
	$head = strtolower( ltrim( substr( (string) $message, 0, 300 ), "\xEF\xBB\xBF \t\r\n" ) );
	return 0 === strpos( $head, '<!doctype html' ) || 0 === strpos( $head, '<html' );
}

/**
 * Never send an HTML document as plain text.
 *
 * A body that is a whole HTML document gets a text/html Content-Type when it
 * has none, or only a text/plain one. Anything else (multipart, or already
 * HTML) is left exactly as it was.
 *
 * @param array<string,mixed> $args wp_mail() arguments.
 * @return array<string,mixed>
 */
function mankai_portal_wp_email_events_html_content_type( array $args ) {
	if ( ! mankai_portal_wp_email_events_is_html_document( (string) ( $args['message'] ?? '' ) ) ) {
		return $args;
	}
	$headers = mankai_portal_wp_email_events_normalize_headers( $args['headers'] ?? array() );
	foreach ( $headers as $i => $line ) {
		if ( 0 !== stripos( $line, 'content-type:' ) ) {
			continue;
		}
		if ( false === stripos( $line, 'text/plain' ) ) {
			return $args;
		}
		unset( $headers[ $i ] );
	}
	$headers[]       = 'Content-Type: text/html; charset=UTF-8';
	$args['headers'] = array_values( $headers );
	return $args;
}

/**
 * Whether a wp_mail() call is the password reset the template compiled.
 *
 * Core decodes the subject after the filters run, and the reset link in the
 * body is escaped (&#038;) and may point at the custom login address, so an
 * exact compare of either missed every reset on a site whose title holds "&",
 * an apostrophe or a quote. Subjects are compared as plain text, and the link
 * is recognised by its reset key, however the URL around it was written.
 *
 * @param array<string,mixed> $pending Pending reset recorded by the message filter.
 * @param array<string,mixed> $args    wp_mail() arguments.
 * @return bool
 */
function mankai_portal_wp_email_events_reset_matches( array $pending, array $args ) {
	$want = mankai_mail_plain_text( (string) ( $pending['subject'] ?? '' ) );
	if ( '' !== $want && mankai_mail_plain_text( (string) ( $args['subject'] ?? '' ) ) === $want ) {
		return true;
	}
	$key = (string) ( $pending['key'] ?? '' );
	if ( '' === $key ) {
		return false;
	}
	$body = html_entity_decode( (string) ( $args['message'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return false !== strpos( $body, 'key=' . $key ) || false !== strpos( $body, 'key=' . rawurlencode( $key ) );
}

/**
 * Take the pending reset this wp_mail() call delivers, or an empty array.
 *
 * @param array<string,mixed> $args wp_mail() arguments.
 * @return array<string,mixed>
 */
function mankai_portal_wp_email_events_take_pending_reset( array $args ) {
	$pending = isset( $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] ) && is_array( $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] )
		? $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail']
		: array();
	if ( empty( $pending ) ) {
		return array();
	}
	if ( ! empty( $pending['expires'] ) && time() > absint( $pending['expires'] ) ) {
		unset( $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] );
		return array();
	}
	if ( ! mankai_portal_wp_email_events_reset_matches( $pending, $args ) ) {
		return array();
	}
	$target_to = sanitize_email( (string) ( $pending['to'] ?? '' ) );
	if ( $target_to && ! in_array( $target_to, mankai_portal_wp_email_events_normalize_recipients( $args['to'] ?? '' ), true ) ) {
		return array();
	}
	unset( $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] );
	return $pending;
}

/**
 * The password reset email, as WordPress hands it over before sending.
 *
 * The retrieve_password_notification_email filter (WordPress 6.0+) carries the
 * whole email, so the studio sender and the HTML Content-Type go straight onto
 * the reset the template compiled, with nothing to match. The wp_mail filter
 * stays as the fallback for any path that skips this filter.
 *
 * @param array<string,mixed> $email      to, subject, message, headers.
 * @param string              $key        Reset key.
 * @param string              $user_login User login.
 * @param mixed               $user_data  WP_User.
 * @return array<string,mixed>
 */
function mankai_portal_wp_email_events_filter_reset_notification( $email, $key = '', $user_login = '', $user_data = null ) {
	unset( $user_login, $user_data );
	if ( ! is_array( $email ) ) {
		return $email;
	}
	$pending = $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] ?? array();
	$wanted  = is_array( $pending ) ? (string) ( $pending['key'] ?? '' ) : '';
	if ( '' !== $wanted && (string) $key === $wanted ) {
		$email['headers'] = mankai_portal_wp_email_events_merge_headers( $email['headers'] ?? array(), $pending['headers'] ?? array() );
		$email['subject'] = mankai_mail_plain_text( (string) ( $email['subject'] ?? '' ) );
		unset( $GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] );
	}
	return mankai_portal_wp_email_events_html_content_type( $email );
}

/**
 * The header that names a WordPress account email Mankai built, so the
 * delivery log (src/core/mail-observer.php) records its template key.
 *
 * @param string $event_key wp_* template key.
 * @return string
 */
function mankai_portal_wp_email_events_log_header( $event_key ) {
	return 'X-Mankai-Event: ' . sanitize_key( (string) $event_key );
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'retrieve_password_notification_email', 'mankai_portal_wp_email_events_filter_reset_notification', 20, 4 );
}
