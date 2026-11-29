<?php
/**
 * The order a person's names are written in for the language in force: family name first in Japanese,
 * Korean and Chinese, given name first elsewhere. One place decides it, so a form that asks for the names
 * and a line that prints them agree.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The language code ("ja", "ko", "zh", "de", ...) of the words the plugin shows now.
 *
 * @return string
 */
function mankai_i18n_name_language() {
	if ( function_exists( 'mankai_i18n_wanted_locale' ) ) {
		$locale = (string) mankai_i18n_wanted_locale();
	} else {
		$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : 'en_US';
	}
	return strtolower( (string) strtok( $locale, '_-' ) );
}

/**
 * Whether the family name comes before the given name in the language in force.
 *
 * @param string $language A language code; empty uses the language in force.
 * @return bool
 */
function mankai_i18n_family_name_first( $language = '' ) {
	$language = '' === $language ? mankai_i18n_name_language() : strtolower( $language );
	return in_array( $language, array( 'ja', 'ko', 'zh' ), true );
}

/**
 * The order a form lists its two name fields in for the language in force.
 *
 * @param string $language A language code; empty uses the language in force.
 * @return string[] 'first' (given name) and 'last' (family name), in the order to print them.
 */
function mankai_i18n_name_field_order( $language = '' ) {
	return mankai_i18n_family_name_first( $language ) ? array( 'last', 'first' ) : array( 'first', 'last' );
}

/**
 * A full name from its two parts, in the order and spacing the language in force writes it.
 *
 * Japanese: family name, a space, given name. Korean and Chinese: family name then given name, no space.
 * Everything else: given name, a space, family name.
 *
 * @param string $first    Given name.
 * @param string $last     Family name.
 * @param string $language A language code; empty uses the language in force.
 * @return string Empty when both parts are empty.
 */
function mankai_i18n_full_name( $first, $last, $language = '' ) {
	$first    = trim( (string) $first );
	$last     = trim( (string) $last );
	$language = '' === $language ? mankai_i18n_name_language() : strtolower( $language );
	if ( '' === $first || '' === $last ) {
		return $first . $last;
	}
	if ( ! mankai_i18n_family_name_first( $language ) ) {
		return $first . ' ' . $last;
	}
	return $last . ( 'ja' === $language ? ' ' : '' ) . $first;
}
