<?php
/**
 * How long a quote stays open.
 *
 * A quote is valid through the end of its valid-until day in the site
 * timezone. That day is the quote's own date when staff set one; otherwise it
 * is the day it was sent plus "Quotes are valid for N days after they're sent"
 * (Settings > Billing & Tax, `invoicing.quote_valid_days`, default 30; 0 means
 * quotes without their own date never expire). A draft has no valid-until day
 * yet: its clock starts when it is sent, and a resend starts it again.
 *
 * Only a sent quote expires; the client can't accept it after that, but staff
 * can Extend it (mankai_quote_extend()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Settings value: days a quote stays valid after it is sent (0-365).
 *
 * @return int
 */
function mankai_quote_default_valid_days() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$days     = is_array( $settings['invoicing'] ?? null ) ? ( $settings['invoicing']['quote_valid_days'] ?? 30 ) : 30;
	return function_exists( 'mankai_portal_sanitize_invoice_due_days' ) ? mankai_portal_sanitize_invoice_due_days( $days, 30 ) : min( 365, max( 0, (int) $days ) );
}

/**
 * Whether a value is a real calendar date written Y-m-d.
 *
 * @param mixed $value Value.
 * @return bool
 */
function mankai_quote_is_ymd( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		return false;
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/**
 * A Y-m-d date moved by whole days.
 *
 * @param string $ymd  Y-m-d.
 * @param int    $days Days (may be negative).
 * @return string '' when $ymd isn't a date.
 */
function mankai_quote_add_days( $ymd, $days ) {
	if ( ! mankai_quote_is_ymd( $ymd ) ) {
		return '';
	}
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, mankai_quote_timezone() );
	return $date ? $date->modify( sprintf( '%+d days', (int) $days ) )->format( 'Y-m-d' ) : '';
}

/**
 * The site timezone.
 *
 * @return DateTimeZone
 */
function mankai_quote_timezone() {
	return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
}

/**
 * The real Unix time now (never shifted by the site's offset). WordPress's
 * current_time( 'timestamp', true ) is time(); reading it through WordPress
 * lets the quote tests fix the clock.
 *
 * @return int
 */
function mankai_quote_now() {
	// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.RequestedUTC -- equals time(); the one clock the quote tests can fix.
	return function_exists( 'current_time' ) ? (int) current_time( 'timestamp', true ) : time();
}

/**
 * Today in the site timezone, Y-m-d.
 *
 * @param int|null $now Unix time (default: now).
 * @return string
 */
function mankai_quote_today( $now = null ) {
	$date = ( new DateTimeImmutable( '@' . ( null === $now ? mankai_quote_now() : (int) $now ) ) )->setTimezone( mankai_quote_timezone() );
	return $date->format( 'Y-m-d' );
}

/**
 * The day a quote was last sent, Y-m-d in the site timezone ('' if never).
 * `sent_at` is stored as the site's local time (current_time( 'mysql' )).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_sent_ymd( array $quote ) {
	$day = substr( trim( (string) ( $quote['sent_at'] ?? '' ) ), 0, 10 );
	return mankai_quote_is_ymd( $day ) ? $day : '';
}

/**
 * The last day a quote can be accepted, Y-m-d, or '' when it has none (a
 * draft, or a studio whose quotes don't expire).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_valid_until( array $quote ) {
	$own = trim( (string) ( $quote['valid_until'] ?? '' ) );
	if ( mankai_quote_is_ymd( $own ) ) {
		return $own;
	}
	$days = mankai_quote_default_valid_days();
	$sent = mankai_quote_sent_ymd( $quote );
	return ( $days > 0 && '' !== $sent ) ? mankai_quote_add_days( $sent, $days ) : '';
}

/**
 * The end of a Y-m-d day (23:59:59) in the site timezone, as a Unix timestamp.
 *
 * @param string $date_ymd Y-m-d.
 * @return int|null Null when it isn't a date.
 */
function mankai_quote_valid_until_end_timestamp( $date_ymd ) {
	$date_ymd = trim( (string) $date_ymd );
	if ( ! mankai_quote_is_ymd( $date_ymd ) ) {
		return null;
	}
	$end = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date_ymd . ' 23:59:59', mankai_quote_timezone() );
	return $end ? $end->getTimestamp() : null;
}

/**
 * Whether a quote's valid-until day is over, whatever its status. Both sides
 * are real Unix times (current_time( 'timestamp' ) is shifted by the site's
 * offset and put the cut-off hours early or late).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param int|null            $now   Unix time (default: now).
 * @return bool
 */
function mankai_quote_is_valid_until_expired( $quote, $now = null ) {
	if ( ! is_array( $quote ) ) {
		return false;
	}
	$end = mankai_quote_valid_until_end_timestamp( mankai_quote_valid_until( $quote ) );
	return null !== $end && ( null === $now ? mankai_quote_now() : (int) $now ) > $end;
}

/**
 * Whether a sent quote has run out: the client can no longer accept it.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param int|null            $now   Unix time (default: now).
 * @return bool
 */
function mankai_quote_is_expired( array $quote, $now = null ) {
	return 'sent' === sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ) && mankai_quote_is_valid_until_expired( $quote, $now );
}

/**
 * Calendar days from today to the valid-until day (0 = its last day,
 * negative once it's over), or null when the quote has none.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @param int|null            $now   Unix time (default: now).
 * @return int|null
 */
function mankai_quote_days_left( array $quote, $now = null ) {
	$until = mankai_quote_valid_until( $quote );
	if ( '' === $until ) {
		return null;
	}
	$tz    = mankai_quote_timezone();
	$today = DateTimeImmutable::createFromFormat( '!Y-m-d', mankai_quote_today( $now ), $tz );
	$end   = DateTimeImmutable::createFromFormat( '!Y-m-d', $until, $tz );
	return ( $today && $end ) ? (int) $today->diff( $end )->format( '%r%a' ) : null;
}

/**
 * Give a sent quote a fresh validity: today plus the Settings days (or no end
 * at all when the Settings value is 0). The client can accept it again.
 *
 * @param int      $quote_id Quote post ID.
 * @param int|null $now      Unix time (default: now).
 * @return string|WP_Error The new valid-until day ('' = no end).
 */
function mankai_quote_extend( $quote_id, $now = null ) {
	$quote = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return new WP_Error( 'not_found', __( 'Quote not found.', 'mankai-crm' ) );
	}
	if ( ! in_array( sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ), array( 'sent', 'changes_requested' ), true ) ) {
		return new WP_Error( 'status', __( 'Only a sent quote can be extended.', 'mankai-crm' ) );
	}

	$days  = mankai_quote_default_valid_days();
	$until = $days > 0 ? mankai_quote_add_days( mankai_quote_today( $now ), $days ) : '';
	if ( '' === $until ) {
		delete_post_meta( (int) $quote['id'], 'mankai_valid_until' );
	} else {
		update_post_meta( (int) $quote['id'], 'mankai_valid_until', $until );
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
	/**
	 * A quote's validity was extended.
	 *
	 * @param int    $quote_id Quote post ID.
	 * @param string $until    New valid-until day ('' = no end).
	 */
	do_action( 'mankai_quote_extended', (int) $quote['id'], $until );
	return $until;
}
