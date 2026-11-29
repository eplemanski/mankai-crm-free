<?php
/**
 * How amounts and numbers are written in the language a reader has: the separators, and where the currency symbol goes.
 *
 * English writes "$1,234.56"; German writes "1.234,56 €" (the symbol after the amount, a no-break space between them).
 * With the PHP intl extension the language's own layout comes from ICU (src/shared/intl-format.php); without it, from a
 * small table with a row for each language the plugin ships, so another language is one more row. A language without a row
 * (and English) is written the way it always was: WordPress's own number format, the symbol in front. The language is the
 * one the plugin's words are in right now (a client's, inside a client scope), not WordPress's locale, because WordPress may
 * not have that language installed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row of the money rule table.
 *
 * @param string $decimal      Decimal separator.
 * @param string $thousands    Thousands separator.
 * @param bool   $symbol_after The currency symbol follows the figure.
 * @param string $space        What separates the symbol from the figure (a no-break space).
 * @return array{decimal:string,thousands:string,symbol_after:bool,space:string}
 */
function mankai_portal_money_row( $decimal, $thousands, $symbol_after, $space ) {
	return array(
		'decimal'      => $decimal,
		'thousands'    => $thousands,
		'symbol_after' => $symbol_after,
		'space'        => $space,
	);
}

/**
 * The money and number rules of the languages that write them differently from English (the table used without intl).
 *
 * A key is a locale or a language code; a locale is looked up before its language.
 * - decimal, thousands: the separators.
 * - symbol_after: the currency symbol follows the figure.
 * - space: what separates the symbol from the figure (a no-break space).
 *
 * @return array<string, array{decimal:string,thousands:string,symbol_after:bool,space:string}>
 */
function mankai_portal_money_locale_table() {
	$nbsp = "\xC2\xA0";
	$nnbs = "\xE2\x80\xAF"; // Narrow no-break space: French groups thousands with it.
	return array(
		'de'    => mankai_portal_money_row( ',', '.', true, $nbsp ),
		// Swiss German keeps the symbol in front and writes the thousands with an apostrophe.
		'de_CH' => mankai_portal_money_row( '.', "\xE2\x80\x99", false, ' ' ),
		'fr'    => mankai_portal_money_row( ',', $nnbs, true, $nbsp ),
		'es'    => mankai_portal_money_row( ',', '.', true, $nbsp ),
		'it'    => mankai_portal_money_row( ',', '.', true, $nbsp ),
		'nl'    => mankai_portal_money_row( ',', '.', false, $nbsp ),
		'pt'    => mankai_portal_money_row( ',', '.', false, $nbsp ),
		'pt_PT' => mankai_portal_money_row( ',', $nbsp, true, $nbsp ),
		'sv'    => mankai_portal_money_row( ',', $nbsp, true, $nbsp ),
		'da'    => mankai_portal_money_row( ',', '.', true, $nbsp ),
		'nb'    => mankai_portal_money_row( ',', $nbsp, false, $nbsp ),
		'pl'    => mankai_portal_money_row( ',', $nbsp, true, $nbsp ),
		'cs'    => mankai_portal_money_row( ',', $nbsp, true, $nbsp ),
		'ja'    => mankai_portal_money_row( '.', ',', false, '' ),
		'ko'    => mankai_portal_money_row( '.', ',', false, '' ),
		'zh'    => mankai_portal_money_row( '.', ',', false, '' ),
	);
}

/**
 * The table's rule for a locale, or null when it is written the English way.
 *
 * @param string|null $locale Locale such as de_DE. Null is the language the plugin's words are in now.
 * @return array{decimal:string,thousands:string,symbol_after:bool,space:string}|null
 */
function mankai_portal_money_locale_rule( $locale = null ) {
	if ( null === $locale ) {
		$locale = function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
	}
	$locale = (string) preg_replace( '/_formal$/', '', (string) $locale );
	$table  = mankai_portal_money_locale_table();
	if ( isset( $table[ $locale ] ) ) {
		return $table[ $locale ];
	}
	// Norwegian Bokmål's WordPress locale is nb_NO, Nynorsk's nn_NO: both write the way nb does.
	$language = strtok( $locale, '_-' );
	$language = 'nn' === $language || 'no' === $language ? 'nb' : $language;
	if ( false !== $language && 'pt' === $language && 0 === strpos( $locale, 'pt_PT' ) ) {
		return $table['pt_PT'];
	}
	return ( false !== $language && isset( $table[ $language ] ) ) ? $table[ $language ] : null;
}

/**
 * A number written in the language a reader has.
 *
 * @param float|int|string $number   The number.
 * @param int              $decimals Decimal places.
 * @param string|null      $locale   Locale; null is the language the plugin's words are in now.
 * @return string
 */
function mankai_portal_format_number( $number, $decimals = 0, $locale = null ) {
	$text = mankai_portal_intl_number( $number, $decimals, $locale );
	if ( null !== $text ) {
		return $text;
	}
	$rule = mankai_portal_money_locale_rule( $locale );
	if ( null !== $rule ) {
		return number_format( (float) $number, (int) $decimals, $rule['decimal'], $rule['thousands'] );
	}
	return function_exists( 'number_format_i18n' ) ? number_format_i18n( (float) $number, (int) $decimals ) : number_format( (float) $number, (int) $decimals );
}

/**
 * An amount with its currency symbol, as plain text, in the language a reader has.
 *
 * @param float|int|string $amount   The amount, already rounded to the currency's places.
 * @param string           $symbol   The currency symbol.
 * @param int              $decimals Decimal places.
 * @param string|null      $locale   Locale; null is the language the plugin's words are in now.
 * @return string "$1,234.56", "1.234,56 €".
 */
function mankai_portal_money_text( $amount, $symbol, $decimals = 2, $locale = null ) {
	$parts = mankai_portal_money_text_parts( $amount, $symbol, $decimals, $locale );
	return $parts['after'] ? $parts['figure'] . $parts['space'] . $parts['symbol'] : $parts['symbol'] . $parts['space'] . $parts['figure'];
}

/**
 * The pieces of an amount in the language a reader has.
 *
 * @param float|int|string $amount   The amount.
 * @param string           $symbol   The currency symbol.
 * @param int              $decimals Decimal places.
 * @param string|null      $locale   Locale; null is the language the plugin's words are in now.
 * @return array{symbol:string,figure:string,space:string,after:bool} The symbol, the number, what separates them, and whether the symbol follows.
 */
function mankai_portal_money_text_parts( $amount, $symbol, $decimals = 2, $locale = null ) {
	$intl = mankai_portal_intl_money_parts( $amount, $symbol, $decimals, $locale );
	if ( null !== $intl ) {
		return $intl;
	}
	$rule  = mankai_portal_money_locale_rule( $locale );
	$after = null !== $rule && $rule['symbol_after'];
	if ( null !== $rule ) {
		$space = $rule['space'];
	} else {
		// In front, "$5" and "CHF 5": a short sign sits against the figure, a code or a word has a space.
		$space = function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) ? ' ' : '';
	}
	return array(
		'symbol' => (string) $symbol,
		'figure' => mankai_portal_format_number( $amount, $decimals, $locale ),
		'space'  => $space,
		'after'  => $after,
	);
}

/**
 * The rule of the language in force, for the booking page's script (window.MANKAI_BF.money).
 *
 * @param string|null $locale Locale; null is the language the plugin's words are in now.
 * @return array<string,mixed> decimal, thousands, after and space; empty when the language writes amounts as English does.
 */
function mankai_portal_money_rule_for_script( $locale = null ) {
	$intl = mankai_portal_intl_money_rule( $locale );
	if ( null !== $intl ) {
		return $intl;
	}
	$rule = mankai_portal_money_locale_rule( $locale );
	if ( null === $rule ) {
		return array();
	}
	return array(
		'decimal'   => $rule['decimal'],
		'thousands' => $rule['thousands'],
		'after'     => $rule['symbol_after'],
		'space'     => $rule['space'],
	);
}

/**
 * The currency code that follows an amount on the payment step ("$25.00 USD"): left off where the symbol alone says which
 * currency it is ("25,00 €", "US$ 25,00"), kept where a bare "$" in front of the figure could be any dollar.
 *
 * @param string      $code   Currency code.
 * @param string|null $locale Locale; null is the language the plugin's words are in now.
 * @return string With its leading space, or ''.
 */
function mankai_portal_money_code_suffix( $code, $locale = null ) {
	$clear = mankai_portal_intl_symbol_is_clear( $code, $locale );
	if ( null !== $clear ) {
		return $clear ? '' : ' ' . $code;
	}
	$rule = mankai_portal_money_locale_rule( $locale );
	if ( null === $rule ) {
		return ' ' . $code;
	}
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( $code ) : (string) $code;
	return ( $rule['symbol_after'] || ! mankai_portal_money_symbol_is_bare( $symbol ) ) ? '' : ' ' . $code;
}

/**
 * Whether a currency symbol on its own could be any of several currencies (a bare dollar sign, yen or pound sign).
 *
 * @param string $symbol Currency symbol.
 * @return bool
 */
function mankai_portal_money_symbol_is_bare( $symbol ) {
	return in_array( (string) $symbol, array( '$', '¥', '￥', '£' ), true );
}
