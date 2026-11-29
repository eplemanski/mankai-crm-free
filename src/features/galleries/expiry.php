<?php
/**
 * When a gallery closes: the one rule every check uses.
 *
 * A gallery's `expiry_date` (YYYY-MM-DD) is the last day it is open. It stays open through the
 * end of that day in the site's time zone (Settings > General, wp_timezone()) and closes at the
 * first second of the next day there (01:00 on a day whose midnight a daylight-saving switch
 * skips). On a Chicago site a date of 2026-10-28 is open until
 * 2026-10-28 23:59:59 CDT and closed from 2026-10-29 00:00:00 CDT (05:00 UTC). The checks this
 * replaces compared strtotime( $date ) < time(): midnight at the start of the day in PHP's zone
 * (UTC), so galleries closed up to a day early.
 *
 * No date means the gallery never closes. A date saved in another format (browsers without a date
 * picker let staff type "10/28/2026") is read the way those old checks read it, so a gallery that
 * closed then still closes. So does a saved value that isn't a date where the old check closed
 * the gallery: one strtotime() can't read, a day before 1970, words for a day already past
 * (mankai_portal_gallery_expiry_unreadable_is_closed()). Words for a day ahead ("next friday") never
 * closed and still don't. What staff post must be a real YYYY-MM-DD
 * (mankai_portal_gallery_expiry_posted_date()). Staff (manage_options) are never locked out: to them
 * every gallery is open.
 *
 * What a closed gallery still allows is the studio's choice (Settings > Gallery > Image
 * protection, option mankai_portal_gallery_expired_mode): 'closed', the default, shows a closed page;
 * 'view_only' keeps the photos visible with nothing to download, pick or print. Files are kept
 * either way.
 *
 * Only functions: nothing runs when this file loads. Loaded from expiry-hooks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The closing date a stored value means, as YYYY-MM-DD: a real YYYY-MM-DD date as it is, a date
 * saved in another format read the way the old checks read it
 * (mankai_portal_gallery_expiry_legacy_date()), '' for no date.
 *
 * @param mixed $raw Stored value.
 * @return string
 */
function mankai_portal_gallery_expiry_sanitize_date( $raw ) {
	$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
	if ( '' === $raw ) {
		return '';
	}
	$date = mankai_portal_gallery_expiry_posted_date( $raw );
	return '' !== $date ? $date : mankai_portal_gallery_expiry_legacy_date( $raw );
}

/**
 * A real YYYY-MM-DD calendar date, or '' for anything else: what the Access panel's date field
 * and pills may post.
 *
 * @param mixed $raw Posted value.
 * @return string
 */
function mankai_portal_gallery_expiry_posted_date( $raw ) {
	$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
		return '';
	}
	$year = (int) $m[1];
	if ( $year < 1970 || ! checkdate( (int) $m[2], (int) $m[3], $year ) ) {
		return '';
	}
	return $raw;
}

/**
 * A closing date saved in another format, read the way the checks before this rule read it
 * (strtotime(), in UTC): "10/28/2026", "October 28, 2026", "2026-10-28 00:00:00", a day past the
 * end of its month rolled into the next one (2026-02-30 is March 2), and a day without its year
 * ("Oct 28") as that day this year, every year, as strtotime() had it. Those closed their
 * galleries then, so they still do. Words for a moving day, anything before 1970 and anything
 * strtotime() can't read give '' here; mankai_portal_gallery_expiry_unreadable_is_closed() decides
 * whether they keep the gallery closed.
 *
 * @param string $raw Stored value.
 * @return string YYYY-MM-DD, or ''.
 */
function mankai_portal_gallery_expiry_legacy_date( $raw ) {
	$parts = date_parse( (string) $raw );
	if ( ! is_array( $parts ) || $parts['error_count'] > 0 || ! empty( $parts['relative'] ) || false === $parts['month'] || false === $parts['day'] ) {
		return '';
	}
	$year = false === $parts['year'] ? (int) gmdate( 'Y' ) : (int) $parts['year'];
	$day  = ( new DateTimeImmutable( '@0' ) )->setDate( $year, (int) $parts['month'], (int) $parts['day'] );
	return (int) $day->format( 'Y' ) < 1970 ? '' : $day->format( 'Y-m-d' );
}

/**
 * Whether a saved closing date that isn't a date keeps its gallery closed, as the old check
 * (strtotime( $value ) < time()) had it: a value strtotime() can't read and a day before 1970 are
 * closed, and words for a moving day are closed while they point to the past ("yesterday") and
 * never while they point ahead ("next friday"). Nothing rewrites such a value; the Access panel
 * shows it to staff (expiry-editor.php).
 *
 * @param mixed    $raw Stored value.
 * @param int|null $now Unix time (tests); null for now.
 * @return bool False for no value and for a real date: the normal rule decides those.
 */
function mankai_portal_gallery_expiry_unreadable_is_closed( $raw, $now = null ) {
	$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
	if ( '' === $raw || '' !== mankai_portal_gallery_expiry_sanitize_date( $raw ) ) {
		return false;
	}
	$now = null === $now ? time() : (int) $now;
	$ts  = strtotime( $raw, $now );
	return false === $ts || $ts < $now;
}

/**
 * The moment a gallery with this closing date closes: the first second of the next day in the
 * site's time zone.
 *
 * Built from the next day's own date, never by adding a day to this one: where a daylight-saving
 * switch skips midnight (Santiago, Havana, Beirut), a day starts at 01:00, and "that day + 1 day"
 * would land at 01:00 the day after, an hour late.
 *
 * @param string $date Closing date (YYYY-MM-DD).
 * @return int Unix timestamp; 0 when the date is empty or invalid (never closes).
 */
function mankai_portal_gallery_expiry_close_timestamp( $date ) {
	$next = mankai_portal_gallery_expiry_add_days( $date, 1 );
	if ( '' === $next ) {
		return 0;
	}
	$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $next, wp_timezone() );
	return $day ? $day->getTimestamp() : 0;
}

/**
 * Whether a gallery is past its closing date, for everyone (staff included). Viewer-facing code
 * uses mankai_portal_gallery_viewer_expiry_state(), which never locks staff out.
 *
 * @param array<string,mixed>|int $gallery Gallery record, or its post ID.
 * @param int|null                $now     Unix time to judge at (tests); null for now.
 * @return bool
 */
function mankai_portal_gallery_is_expired( $gallery, $now = null ) {
	$date = is_array( $gallery ) ? (string) ( $gallery['expiry_date'] ?? '' ) : (string) get_post_meta( absint( $gallery ), 'mankai_expiry_date', true );
	if ( '' === trim( $date ) ) {
		return false;
	}
	$close = mankai_portal_gallery_expiry_close_timestamp( $date );
	if ( ! $close ) {
		return mankai_portal_gallery_expiry_unreadable_is_closed( $date, $now );
	}
	return ( null === $now ? time() : (int) $now ) >= $close;
}

/**
 * Today's date in the site's time zone.
 *
 * @param int|null $now Unix time (tests); null for now.
 * @return string YYYY-MM-DD.
 */
function mankai_portal_gallery_expiry_today( $now = null ) {
	$now = null === $now ? time() : (int) $now;
	return ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
}

/**
 * Whole days from today (site time zone) to the closing date: 0 on the last open day, 1 the day
 * before, negative once it has closed.
 *
 * @param string   $date Closing date (YYYY-MM-DD).
 * @param int|null $now  Unix time (tests); null for now.
 * @return int|null Null when there is no valid date.
 */
function mankai_portal_gallery_expiry_days_left( $date, $now = null ) {
	$date = mankai_portal_gallery_expiry_sanitize_date( $date );
	if ( '' === $date ) {
		return null;
	}
	// Both days at midnight UTC, so the difference is an exact number of days whatever the DST.
	$utc   = new DateTimeZone( 'UTC' );
	$today = DateTimeImmutable::createFromFormat( '!Y-m-d', mankai_portal_gallery_expiry_today( $now ), $utc );
	$last  = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $utc );
	return (int) round( ( $last->getTimestamp() - $today->getTimestamp() ) / 86400 );
}

/**
 * A date moved by a number of days.
 *
 * @param string $date YYYY-MM-DD.
 * @param int    $days Days to add (negative moves back).
 * @return string YYYY-MM-DD, or '' when $date is not a valid date.
 */
function mankai_portal_gallery_expiry_add_days( $date, $days ) {
	$date = mankai_portal_gallery_expiry_sanitize_date( $date );
	if ( '' === $date ) {
		return '';
	}
	$days = (int) $days;
	$day  = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
	return $day->modify( ( $days < 0 ? '' : '+' ) . $days . ' days' )->format( 'Y-m-d' );
}

/**
 * What a gallery past its date still shows: 'closed' (the default) or 'view_only'.
 *
 * @return string
 */
function mankai_portal_gallery_expired_mode() {
	return 'view_only' === (string) get_option( 'mankai_portal_gallery_expired_mode', 'closed' ) ? 'view_only' : 'closed';
}

/**
 * How the current visitor meets this gallery's closing date: '' while it is open (and always
 * for staff), else the studio's expired mode ('closed' or 'view_only').
 *
 * @param array<string,mixed>|int $gallery Gallery record, or its post ID.
 * @param int|null                $now     Unix time (tests); null for now.
 * @return string
 */
function mankai_portal_gallery_viewer_expiry_state( $gallery, $now = null ) {
	if ( ! mankai_portal_gallery_is_expired( $gallery, $now ) ) {
		return '';
	}
	if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
		return '';
	}
	return mankai_portal_gallery_expired_mode();
}

/**
 * A closing date in words: "Oct 28" (with the year when it isn't this year), or "October 28,
 * 2026" for emails.
 *
 * @param string $date YYYY-MM-DD.
 * @param bool   $long Whether to spell it out in full.
 * @return string '' when there is no valid date.
 */
function mankai_portal_gallery_expiry_label( $date, $long = false ) {
	$date = mankai_portal_gallery_expiry_sanitize_date( $date );
	if ( '' === $date ) {
		return '';
	}
	// Noon, so the date reads the same in any format call whatever the DST.
	$ts = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' 12:00', wp_timezone() )->getTimestamp();
	if ( $long ) {
		return mankai_portal_client_date( 'long', $ts );
	}
	return mankai_portal_client_date( wp_date( 'Y', $ts ) === wp_date( 'Y' ) ? 'short' : 'short_year', $ts );
}
