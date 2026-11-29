<?php
/**
 * Dates, times, amounts and the first day of the week in the language a reader has, from the PHP intl extension.
 *
 * WordPress's own month and weekday names come from its language files, which a site only has for the language WordPress
 * itself is installed in. The plugin writes for readers in other languages too (a client's, a staff member's), so when the
 * intl extension is loaded the language's own order, month case, clock and money layout come from ICU. Without it the
 * callers keep the translatable patterns (date-locale.php) and the rule table (money-locale.php). English is left to
 * those older paths: its output stays what it was.
 *
 * Every function answers null (or false) when intl cannot speak for the language, so a caller falls back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the intl classes this file needs are there and nothing switched them off.
 *
 * @return bool
 */
function mankai_portal_intl_ready() {
	$ready = class_exists( 'NumberFormatter' ) && class_exists( 'IntlDateFormatter' ) && class_exists( 'IntlDatePatternGenerator' ) && class_exists( 'IntlCalendar' );
	/**
	 * Filters whether the plugin writes dates and amounts with the intl extension. Return false to use the translatable
	 * patterns and the rule table, as on a server without intl.
	 *
	 * @param bool $ready Whether intl is loaded.
	 */
	return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'mankai_portal_use_intl', $ready ) && $ready : $ready;
}

/**
 * The locale intl should use for a WordPress locale ("de_DE_formal" is "de_DE", "pt_PT_ao90" is "pt_PT"), or null when the
 * language is English (written by the older paths) or unknown.
 *
 * @param string|null $locale WordPress locale; null is the language the plugin's words are in now.
 * @return string|null
 */
function mankai_portal_intl_locale( $locale = null ) {
	if ( null === $locale ) {
		$locale = function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
	}
	$parts = preg_split( '/[_-]/', (string) $locale );
	$lang  = strtolower( (string) ( $parts[0] ?? '' ) );
	if ( '' === $lang || 'en' === $lang || 1 !== preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
		return null;
	}
	$region = isset( $parts[1] ) && 1 === preg_match( '/^[A-Za-z]{2}$/', $parts[1] ) ? '_' . strtoupper( $parts[1] ) : '';
	return $lang . $region;
}

/**
 * The ICU skeleton of each kind of client date (the kinds of mankai_portal_client_date_format()).
 *
 * @param string $kind Kind of date.
 * @return string
 */
function mankai_portal_intl_date_skeleton( $kind ) {
	$skeletons = array(
		'long'              => 'yMMMMd',
		'long_fixed'        => 'yMMMMd',
		'long_weekday'      => 'yMMMMEEEEd',
		'short'             => 'MMMd',
		'short_year'        => 'yMMMd',
		'month_day'         => 'MMMMd',
		'weekday_short'     => 'MMMEd',
		'weekday_month_day' => 'MMMMEEEEd',
		'datetime'          => 'yMMMMdjm',
		'short_year_at'     => 'yMMMdjm',
		'time'              => 'jm',
		'month_year'        => 'yMMMM',
		'month_abbr'        => 'MMM',
		'weekday_abbr'      => 'EEE',
		'day_number'        => 'd',
		'time_fixed'        => 'jm',
		'month_name'        => 'LLLL',
		'weekday_long_year' => 'yMMMMEd',
		'weekday_name'      => 'EEEE',
		'month_abbr_year'   => 'yMMM',
		'weekday_time'      => 'Ejm',
		'weekday_name_short' => 'MMMEEEEd',
	);
	return $skeletons[ $kind ] ?? $skeletons['long'];
}

/**
 * The ICU pattern for one kind of date in a locale (its own order, month case and clock).
 *
 * @param string $kind   Kind of date.
 * @param string $locale An intl locale such as de_DE.
 * @return string '' when intl has none.
 */
function mankai_portal_intl_date_pattern( $kind, $locale ) {
	static $cache = array();
	$key          = $locale . '|' . $kind;
	if ( ! isset( $cache[ $key ] ) ) {
		$generator     = new IntlDatePatternGenerator( $locale );
		$pattern       = $generator->getBestPattern( mankai_portal_intl_date_skeleton( $kind ) );
		$cache[ $key ] = is_string( $pattern ) ? $pattern : '';
	}
	return $cache[ $key ];
}

/**
 * A moment written in the language a reader has, with intl.
 *
 * @param string            $kind      Kind of date (mankai_portal_client_date_format()).
 * @param int               $timestamp Unix time.
 * @param DateTimeZone|null $zone      Time zone the wall clock is read in; the site's when null.
 * @param string|null       $locale    WordPress locale; null is the language the plugin's words are in now.
 * @return string|null Null when intl cannot write this language: the caller uses the translatable pattern.
 */
function mankai_portal_intl_date( $kind, $timestamp, $zone = null, $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$pattern = mankai_portal_intl_date_pattern( $kind, $intl );
	if ( '' === $pattern ) {
		return null;
	}
	if ( null === $zone ) {
		$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	}
	$formatter = new IntlDateFormatter( $intl, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, IntlDateFormatter::GREGORIAN, $pattern );
	$text      = $formatter->format( (int) $timestamp );
	return is_string( $text ) ? $text : null;
}

/**
 * The clock a language writes, in the letters the booking page's script reads (PHP's time format letters).
 *
 * @param string|null $locale WordPress locale; null is the language the plugin's words are in now.
 * @return string|null 'g:i A' for a 12-hour clock, 'H:i' for 24 hours (no leading zero on the hour: 'G:i'); null when intl cannot say.
 */
function mankai_portal_intl_time_format( $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$pattern = mankai_portal_intl_date_pattern( 'time', $intl );
	if ( '' === $pattern ) {
		return null;
	}
	if ( false !== strpos( $pattern, 'a' ) ) {
		return 'g:i A';
	}
	return false !== strpos( $pattern, 'HH' ) ? 'H:i' : 'G:i';
}

/**
 * The first day of the week a language's readers use.
 *
 * @param string|null $locale WordPress locale; null is the language the plugin's words are in now.
 * @return int 0 (Sunday) to 6 (Saturday), as WordPress's "Week starts on" setting counts.
 */
function mankai_portal_intl_week_start( $locale = null ) {
	if ( null === $locale ) {
		$locale = function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
	}
	$intl = mankai_portal_intl_locale( $locale );
	if ( null !== $intl && mankai_portal_intl_ready() ) {
		$calendar = IntlCalendar::createInstance( null, $intl );
		if ( $calendar instanceof IntlCalendar ) {
			return ( (int) $calendar->getFirstDayOfWeek() - 1 + 7 ) % 7; // ICU counts Sunday as 1.
		}
	}
	return mankai_portal_language_week_start( $locale );
}

/**
 * The first day of the week of a locale without intl: Monday across Europe, Sunday where the language is mostly
 * read (Brazil and Portugal, Japan, Korea, China, Taiwan, Latin America).
 *
 * @param string $locale WordPress locale.
 * @return int 0 (Sunday) to 6 (Saturday).
 */
function mankai_portal_language_week_start( $locale ) {
	$parts     = preg_split( '/[_-]/', (string) $locale );
	$lang      = strtolower( (string) ( $parts[0] ?? '' ) );
	$region    = strtoupper( (string) ( $parts[1] ?? '' ) );
	$by_region = array(
		'es_MX' => 0,
		'es_US' => 0,
		'es_CO' => 0,
		'es_PE' => 0,
		'zh_TW' => 0,
		'zh_HK' => 0,
		'en_GB' => 1,
		'en_AU' => 1,
	);
	if ( isset( $by_region[ $lang . '_' . $region ] ) ) {
		return $by_region[ $lang . '_' . $region ];
	}
	return in_array( $lang, array( 'de', 'fr', 'es', 'it', 'nl', 'sv', 'da', 'nb', 'nn', 'no', 'pl', 'cs', 'ru', 'tr', 'fi' ), true ) ? 1 : 0;
}

/**
 * An amount written by intl for a locale, split the way the plugin's markup needs it.
 *
 * The currency symbol is the plugin's own (so "CA$" stays "CA$"), put where the language puts it, with its separators.
 *
 * @param float|int|string $amount   The amount.
 * @param string           $symbol   The currency symbol.
 * @param int              $decimals Decimal places.
 * @param string|null      $locale   WordPress locale; null is the language the plugin's words are in now.
 * @return array{symbol:string,figure:string,space:string,after:bool}|null Null when intl cannot write this language.
 */
function mankai_portal_intl_money_parts( $amount, $symbol, $decimals = 2, $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$formatter = new NumberFormatter( $intl, NumberFormatter::CURRENCY );
	$formatter->setAttribute( NumberFormatter::MIN_FRACTION_DIGITS, (int) $decimals );
	$formatter->setAttribute( NumberFormatter::MAX_FRACTION_DIGITS, (int) $decimals );
	$formatter->setSymbol( NumberFormatter::CURRENCY_SYMBOL, (string) $symbol );
	$text = $formatter->format( abs( (float) $amount ) );
	if ( ! is_string( $text ) || ! preg_match( '/^(.*?)(\p{Nd}[\p{Nd}\p{P}\p{Zs}]*\p{Nd}|\p{Nd})(.*)$/u', $text, $m ) ) {
		return null;
	}
	$negative = (float) $amount < 0 && round( abs( (float) $amount ), (int) $decimals ) > 0;
	$after    = '' === trim( $m[1] );
	$quoted   = preg_quote( (string) $symbol, '/' );
	return array(
		'symbol' => (string) $symbol,
		'figure' => ( $negative ? '-' : '' ) . $m[2],
		'space'  => (string) ( $after ? preg_replace( '/' . $quoted . '$/u', '', $m[3] ) : preg_replace( '/^' . $quoted . '/u', '', $m[1] ) ),
		'after'  => $after,
	);
}

/**
 * A plain number written by intl for a locale.
 *
 * @param float|int|string $number   The number.
 * @param int              $decimals Decimal places.
 * @param string|null      $locale   WordPress locale; null is the language the plugin's words are in now.
 * @return string|null Null when intl cannot write this language.
 */
function mankai_portal_intl_number( $number, $decimals = 0, $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$formatter = new NumberFormatter( $intl, NumberFormatter::DECIMAL );
	$formatter->setAttribute( NumberFormatter::MIN_FRACTION_DIGITS, (int) $decimals );
	$formatter->setAttribute( NumberFormatter::MAX_FRACTION_DIGITS, (int) $decimals );
	$text = $formatter->format( (float) $number );
	return is_string( $text ) ? $text : null;
}

/**
 * The money rule of a language for the booking page's script, read from intl: the separators, whether the symbol follows
 * the figure and what stands between them.
 *
 * @param string|null $locale WordPress locale; null is the language the plugin's words are in now.
 * @return array{decimal:string,thousands:string,after:bool,space:string}|null Null when intl cannot write this language.
 */
function mankai_portal_intl_money_rule( $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$formatter = new NumberFormatter( $intl, NumberFormatter::CURRENCY );
	$parts     = mankai_portal_intl_money_parts( 1234567.89, '€', 2, $locale );
	if ( null === $parts ) {
		return null;
	}
	return array(
		'decimal'   => (string) $formatter->getSymbol( NumberFormatter::MONETARY_SEPARATOR_SYMBOL ),
		'thousands' => (string) $formatter->getSymbol( NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL ),
		'after'     => $parts['after'],
		'space'     => $parts['space'],
	);
}

/**
 * Whether a language writes a currency's own symbol so that the code is not needed beside it.
 *
 * The plugin's symbol for the code ("$", "R$", "CHF") is what is written. A bare "$" or "¥" in front of the figure could be any
 * dollar or yen, so the payment step adds the code ("USD"); a symbol that follows the figure ("25,00 €") or names its currency
 * ("R$", "CHF") needs none.
 *
 * @param string      $code   Currency code.
 * @param string|null $locale WordPress locale; null is the language the plugin's words are in now.
 * @return bool|null Null when intl cannot write this language.
 */
function mankai_portal_intl_symbol_is_clear( $code, $locale = null ) {
	$intl = mankai_portal_intl_locale( $locale );
	if ( null === $intl || ! mankai_portal_intl_ready() ) {
		return null;
	}
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( $code ) : strtoupper( (string) $code );
	$parts  = mankai_portal_intl_money_parts( 1, $symbol, 2, $locale );
	return null === $parts ? null : ( $parts['after'] || ! mankai_portal_money_symbol_is_bare( $symbol ) );
}
