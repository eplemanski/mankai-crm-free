<?php
/**
 * What the scheduled and reminder emails share: titles and dates as an email shows them, stored
 * site times read back, and what a send's result means.
 *
 * Titles: get_the_title() returns HTML ("Ana &#8211; Maternity" for "Ana - Maternity"). The email
 * body escapes merge values itself, but the subject is plain text and showed the entity, so these
 * emails pass the plain title. Dates: a stored session date ("2026-10-05") is shown in the
 * studio's date format and timezone ("October 5, 2026").
 *
 * A send's result (mankai_portal_email_events_trigger()): sent; skipped when the email couldn't go and
 * trying again won't change that (the email switched off, the client opted out, no address, a
 * template with no subject); failed when the mail server refused it, which is worth trying again.
 *
 * Loaded by shared/client-obligation-mail.php and src/features/email-events/scheduled-reminders.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain text from HTML-ish text (a title, a document name), for a subject or a merge value.
 *
 * @param string $text Text that may carry HTML entities.
 * @return string
 */
function mankai_portal_email_plain_text( $text ) {
	return sanitize_text_field( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * A post's title as plain text, as it was typed: get_the_title() would texturize " - " into an en
 * dash, while the other emails print the session name with its hyphen.
 *
 * @param int $post_id Post ID.
 * @return string '' when there is none.
 */
function mankai_portal_email_plain_title( $post_id ) {
	$post_id = absint( $post_id );
	return $post_id > 0 ? mankai_portal_email_plain_text( (string) get_post_field( 'post_title', $post_id, 'raw' ) ) : '';
}

/**
 * A stored day (Y-m-d, or the date part of Y-m-d H:i:s) in the site's date format.
 *
 * @param string $raw Stored date.
 * @return string '' when it is not a date.
 */
function mankai_portal_email_date_label( $raw ) {
	$ymd = substr( trim( (string) $raw ), 0, 10 );
	$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, wp_timezone() );
	if ( ! $day || $day->format( 'Y-m-d' ) !== $ymd ) {
		return '';
	}
	$format = (string) get_option( 'date_format', '' );
	return (string) wp_date( '' !== $format ? $format : 'F j, Y', $day->getTimestamp() );
}

/**
 * A stored site-local time (current_time( 'mysql' ), or a bare Y-m-d) as a Unix timestamp.
 *
 * @param mixed $value Stored value.
 * @return int 0 when it is not a time (empty, 'legacy', ...).
 */
function mankai_portal_email_local_ts( $value ) {
	$value = trim( is_scalar( $value ) ? (string) $value : '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value ) ) {
		return 0;
	}
	try {
		$at = new DateTimeImmutable( $value, wp_timezone() );
	} catch ( Exception $e ) {
		return 0;
	}
	return $at->getTimestamp();
}

/**
 * What a mankai_portal_email_events_trigger() result means for whoever sent it.
 *
 * @param mixed $result Trigger result.
 * @return string sent, skipped (won't go however often it is tried) or failed (worth trying again).
 */
function mankai_portal_email_send_outcome( $result ) {
	$result = is_array( $result ) ? $result : array();
	if ( ! empty( $result['ok'] ) ) {
		return 'sent';
	}
	return ! empty( $result['retryable'] ) ? 'failed' : 'skipped';
}

/**
 * Most reminders of one kind one cron run sends (every three hours), so a first run over old
 * records can't flood anyone; the rest go on the next runs.
 *
 * @param string $kind sign, quote, gallery or questionnaire.
 * @return int
 */
function mankai_portal_email_reminder_run_cap( $kind ) {
	/**
	 * Most automatic reminders of one kind per cron run.
	 *
	 * @param int    $cap  Default 10, as the payment reminders.
	 * @param string $kind sign, quote, gallery or questionnaire.
	 */
	return max( 1, (int) apply_filters( 'mankai_portal_email_reminder_run_cap', 10, sanitize_key( (string) $kind ) ) );
}
