<?php
/**
 * Dates and times a client reads, written the way their language writes them.
 *
 * A fixed English pattern ("F j, Y": November 23, 2026) is wrong for a German reader ("23. November 2026"). A client date
 * takes its pattern from here: the site's own date and time settings when the page is in the site's language, and the
 * language's own pattern (a translatable string, so each language file says it) when the page is in another language.
 * Month and weekday names come from WordPress's own language files, as everywhere in the plugin.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the language the plugin's words are in now is the language of WordPress itself, so the site's date and time
 * settings are written for the same readers.
 *
 * @return bool
 */
function mankai_portal_client_language_is_site_language() {
	if ( ! function_exists( 'mankai_i18n_wanted_locale' ) || ! function_exists( 'get_locale' ) ) {
		return true;
	}
	return strtok( (string) mankai_i18n_wanted_locale(), '_-' ) === strtok( mankai_portal_site_locale(), '_-' );
}

/**
 * The locale WordPress itself is installed in (Settings > General > Site Language), whatever locale it is switched to for
 * the moment: a client's scope switches WordPress's locale to the client's language, which must not make that language
 * the site's own.
 *
 * @return string For example en_US or de_DE.
 */
function mankai_portal_site_locale() {
	$locale = function_exists( 'get_option' ) ? (string) get_option( 'WPLANG', '' ) : '';
	if ( '' === $locale && defined( 'WPLANG' ) ) {
		$locale = (string) WPLANG;
	}
	return '' !== $locale ? $locale : 'en_US';
}

/**
 * A moment as a client reads it: in the language in force, whatever language WordPress is installed in.
 *
 * With the intl extension the language's own order, month case and clock come from ICU (src/shared/intl-format.php); the
 * site's own date and time settings still win when the page is in the site's language, and without intl (or for English) the
 * translatable pattern of mankai_portal_client_date_format() is written with wp_date().
 *
 * @param string            $kind      Kind of date (mankai_portal_client_date_format()).
 * @param int|null          $timestamp Unix time; now when null.
 * @param DateTimeZone|null $zone      Time zone the wall clock is read in; the site's when null.
 * @return string
 */
function mankai_portal_client_date( $kind = 'long', $timestamp = null, $zone = null ) {
	$timestamp = null === $timestamp ? time() : (int) $timestamp;
	if ( ! mankai_portal_client_language_is_site_language() && function_exists( 'mankai_portal_intl_date' ) ) {
		$text = mankai_portal_intl_date( $kind, $timestamp, $zone );
		if ( null !== $text ) {
			return $text;
		}
	}
	return (string) wp_date( mankai_portal_client_date_format( $kind ), $timestamp, $zone );
}

/**
 * A wall-clock moment as a client reads it: the timestamp counts the site's local time as if it were UTC, the way
 * date_i18n() and gmdate() callers hold it (a stored local date turned into a stamp with strtotime()).
 *
 * @param string   $kind      Kind of date (mankai_portal_client_date_format()).
 * @param int|null $timestamp Unix time of the wall clock read as UTC; now when null.
 * @return string
 */
function mankai_portal_client_date_wall( $kind = 'long', $timestamp = null ) {
	if ( null === $timestamp ) {
		return mankai_portal_client_date( $kind );
	}
	if ( ! mankai_portal_client_language_is_site_language() && function_exists( 'mankai_portal_intl_date' ) ) {
		$text = mankai_portal_intl_date( $kind, (int) $timestamp, new DateTimeZone( 'UTC' ) );
		if ( null !== $text ) {
			return $text;
		}
	}
	return (string) date_i18n( mankai_portal_client_date_format( $kind ), (int) $timestamp );
}

/**
 * The first day of the week for a calendar a client or staff member reads: WordPress's "Week starts on" setting when the
 * page is in the site's language, the language's own day (Monday across Europe) when it is not.
 *
 * @return int 0 (Sunday) to 6 (Saturday).
 */
function mankai_portal_week_start() {
	if ( mankai_portal_client_language_is_site_language() || ! function_exists( 'mankai_portal_intl_week_start' ) ) {
		return absint( get_option( 'start_of_week', 0 ) ) % 7;
	}
	return mankai_portal_intl_week_start();
}

/**
 * The time format the booking page's script writes times with (PHP's letters): the site's setting in the site's language,
 * the language's own clock otherwise.
 *
 * @return string
 */
function mankai_portal_script_time_format() {
	if ( ! mankai_portal_client_language_is_site_language() && function_exists( 'mankai_portal_intl_time_format' ) ) {
		$format = mankai_portal_intl_time_format();
		if ( null !== $format ) {
			return $format;
		}
	}
	return mankai_portal_client_date_format( 'time' );
}

/**
 * The PHP date() pattern for one kind of client date or time.
 *
 * Kinds: month_year (November 2026), month_abbr_year (Nov 2026), month_abbr (Nov), weekday_abbr (Mon), weekday_long_year (Mon, November 23, 2026), weekday_name (Monday), month_name (November), weekday_time (Mon 2:30pm), weekday_name_short (Monday, Nov 23), time_fixed (2:30 PM), day_number (23), long (November 23, 2026), long_weekday, short (Nov 23), short_year, month_day, weekday_short, weekday_month_day,
 * datetime, short_year_at (Nov 23, 2026 at 2:30 PM) and time (2:30 pm). The English patterns are the source text; a
 * language file answers with its own.
 *
 * @param string $kind Kind of date.
 * @return string A pattern for wp_date(), date_i18n() or DateTime::format().
 */
function mankai_portal_client_date_format( $kind = 'long' ) {
	$site = mankai_portal_client_language_is_site_language();
	switch ( $kind ) {
		case 'long_weekday':
			return _x( 'l, F j, Y', 'PHP date pattern: weekday and long date, as in Monday, November 23, 2026', 'mankai-crm' );
		case 'short':
			return _x( 'M j', 'PHP date pattern: short month and day, as in Nov 23', 'mankai-crm' );
		case 'short_year':
			return _x( 'M j, Y', 'PHP date pattern: short month, day and year, as in Nov 23, 2026', 'mankai-crm' );
		case 'month_day':
			return _x( 'F j', 'PHP date pattern: month and day, as in November 23', 'mankai-crm' );
		case 'weekday_short':
			return _x( 'D, M j', 'PHP date pattern: short weekday and short date, as in Mon, Nov 23', 'mankai-crm' );
		case 'weekday_month_day':
			return _x( 'l, F j', 'PHP date pattern: weekday and date without the year, as in Monday, November 23', 'mankai-crm' );
		case 'datetime':
			return _x( 'F j, Y g:i A', 'PHP date pattern: long date and time, as in November 23, 2026 2:30 PM', 'mankai-crm' );
		case 'short_year_at':
			return _x( 'M j, Y \a\t g:i A', 'PHP date pattern: short date and time joined by a word, as in Nov 23, 2026 at 2:30 PM', 'mankai-crm' );
		case 'long_fixed':
			return _x( 'F j, Y', 'PHP date pattern: long date that ignores the site setting, as in November 23, 2026', 'mankai-crm' );
		case 'month_year':
			return _x( 'F Y', 'PHP date pattern: month and year, as in November 2026', 'mankai-crm' );
		case 'month_abbr':
			return _x( 'M', 'PHP date pattern: short month name, as in Nov', 'mankai-crm' );
		case 'weekday_abbr':
			return _x( 'D', 'PHP date pattern: short weekday name, as in Mon', 'mankai-crm' );
		case 'time_fixed':
			return _x( 'g:i A', 'PHP time pattern that ignores the site setting, as in 2:30 PM', 'mankai-crm' );
		case 'month_name':
			return _x( 'F', 'PHP date pattern: full month name, as in November', 'mankai-crm' );
		case 'weekday_long_year':
			return _x( 'D, F j, Y', 'PHP date pattern: short weekday and long date, as in Mon, November 23, 2026', 'mankai-crm' );
		case 'weekday_name':
			return _x( 'l', 'PHP date pattern: full weekday name, as in Monday', 'mankai-crm' );
		case 'month_abbr_year':
			return _x( 'M Y', 'PHP date pattern: short month name and year, as in Nov 2026', 'mankai-crm' );
		case 'weekday_time':
			return _x( 'D g:ia', 'PHP date pattern: short weekday and clock time, as in Mon 2:30pm', 'mankai-crm' );
		case 'weekday_name_short':
			return _x( 'l, M j', 'PHP date pattern: full weekday and short date, as in Monday, Nov 23', 'mankai-crm' );
		case 'day_number':
			return _x( 'j', 'PHP date pattern: day of the month, as in 23', 'mankai-crm' );
		case 'time':
			return $site ? (string) get_option( 'time_format', 'g:i a' ) : _x( 'g:i a', 'PHP time pattern, as in 2:30 pm', 'mankai-crm' );
		case 'long':
		default:
			return $site ? (string) get_option( 'date_format', 'F j, Y' ) : _x( 'F j, Y', 'PHP date pattern: long date, as in November 23, 2026', 'mankai-crm' );
	}
}

/**
 * The language tag of the words the plugin writes now, for the `lang` attribute of an email or a PDF (en-US, de-DE).
 *
 * @return string
 */
function mankai_portal_document_lang_tag() {
	if ( function_exists( 'mankai_i18n_language_tag' ) && function_exists( 'mankai_i18n_wanted_locale' ) ) {
		$tag = (string) mankai_i18n_language_tag( mankai_i18n_wanted_locale() );
		if ( '' !== $tag ) {
			return $tag;
		}
	}
	return 'en';
}
