<?php
/**
 * Times in exports: always the site's clock, and saying which clock that is.
 *
 * The plugin keeps some times in the site's time zone (posts, payments, sessions, the activity log, gift
 * cards) and some in UTC (its own tables: contacts, conversations, the email log). An export that printed
 * them as stored mixed the two, so a contact "Added 03:38" sat beside a session at "22:28" on the same
 * evening. Every export time goes through here: converted to the site's time zone, with the zone named
 * (in the column header of a CSV, after the value in the personal data export).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's time zone as an export names it: America/New_York, or an offset such as +02:00.
 *
 * @return string
 */
function mankai_portal_export_time_zone_label() {
	$tz = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
	return '' !== $tz ? $tz : 'UTC';
}

/**
 * A stored time on the site's clock, as Y-m-d H:i:s.
 *
 * @param string $value  The stored time (MySQL format, or any other format PHP reads).
 * @param bool   $is_utc Whether it was stored in UTC (the plugin's own tables, *_gmt columns), not in site time.
 * @return string '' when there is no time.
 */
function mankai_portal_export_site_time( $value, $is_utc = false ) {
	$value = trim( (string) $value );
	if ( '' === $value || 0 === strpos( $value, '0000-00-00' ) ) {
		return '';
	}
	try {
		// A Unix timestamp is the same moment everywhere; anything else is read on the clock it was stored on.
		$dt = preg_match( '/^\d{9,}$/', $value ) ? new DateTimeImmutable( '@' . $value ) : new DateTimeImmutable( $value, $is_utc ? new DateTimeZone( 'UTC' ) : wp_timezone() );
	} catch ( Exception $e ) {
		return $value;
	}
	return $dt->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
}

/**
 * A stored time on the site's clock with its time zone after it, for exports where each value stands alone.
 *
 * @param string $value  The stored time.
 * @param bool   $is_utc Whether it was stored in UTC.
 * @return string '' when there is no time.
 */
function mankai_portal_export_site_time_labelled( $value, $is_utc = false ) {
	$time = mankai_portal_export_site_time( $value, $is_utc );
	return '' === $time ? '' : $time . ' (' . mankai_portal_export_time_zone_label() . ')';
}
