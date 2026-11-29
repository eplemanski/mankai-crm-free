<?php
/**
 * Language: the plugin's own words in English, whatever language is loaded.
 *
 * Starting texts the studio saved (an email's wording, the contract, a form's labels) are stored in the language they were
 * saved in. To tell "still the stock text" from "the studio changed it" in another language, the code needs the stock text
 * as it is written in the source: English. mankai_i18n_in_english() runs code with the `mankai-crm` text domain answering
 * with the source text for as long as it runs, and every add-on domain registered with mankai_i18n_register_domain() too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many English scopes are open (by reference).
 *
 * @return int
 */
function &mankai_i18n_english_depth() {
	static $depth = 0;
	return $depth;
}

/**
 * Run code with the plugin's text domain answering in English.
 *
 * @param callable $run What to run.
 * @return mixed What it returns.
 */
function mankai_i18n_in_english( callable $run ) {
	$depth = &mankai_i18n_english_depth();
	++$depth;
	try {
		return $run();
	} finally {
		--$depth;
	}
}

/**
 * Whether a text domain answers in English while an English scope is open: Mankai's own, and an add-on's that follows
 * Mankai's language (choice.php keeps the list; this file is also read without it).
 *
 * @param string $domain Text domain.
 * @return bool
 */
function mankai_i18n_english_domain( $domain ) {
	return 'mankai-crm' === $domain || ( function_exists( 'mankai_i18n_domains' ) && is_string( $domain ) && isset( mankai_i18n_domains()[ $domain ] ) );
}

/**
 * The source text, while an English scope is open.
 *
 * @param string $translation What gettext answered.
 * @param string $text        The source text.
 * @param string $domain      Text domain.
 * @return string
 */
function mankai_i18n_english_gettext( $translation, $text, $domain = '' ) {
	return ( mankai_i18n_english_depth() > 0 && mankai_i18n_english_domain( $domain ) ) ? $text : $translation;
}

/**
 * The source text with a context, while an English scope is open.
 *
 * @param string $translation What gettext answered.
 * @param string $text        The source text.
 * @param string $context     Context.
 * @param string $domain      Text domain.
 * @return string
 */
function mankai_i18n_english_gettext_with_context( $translation, $text, $context = '', $domain = '' ) {
	return mankai_i18n_english_gettext( $translation, $text, $domain );
}

/**
 * The source singular or plural, while an English scope is open.
 *
 * @param string $translation What gettext answered.
 * @param string $single      Singular source text.
 * @param string $plural      Plural source text.
 * @param int    $number      The count.
 * @param string $domain      Text domain.
 * @return string
 */
function mankai_i18n_english_ngettext( $translation, $single, $plural = '', $number = 1, $domain = '' ) {
	return ( mankai_i18n_english_depth() > 0 && mankai_i18n_english_domain( $domain ) ) ? ( 1 === (int) $number ? $single : $plural ) : $translation;
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'gettext', 'mankai_i18n_english_gettext', PHP_INT_MAX, 3 );
	add_filter( 'gettext_with_context', 'mankai_i18n_english_gettext_with_context', PHP_INT_MAX, 4 );
	add_filter( 'ngettext', 'mankai_i18n_english_ngettext', PHP_INT_MAX, 5 );
}

/**
 * Starting text a studio saved but never changed, read in the language of whoever it is written for.
 *
 * A studio that saved its settings has the English stock text stored. Saved text identical to the stock text in English
 * reads as the stock text of the language now in force; text the studio changed comes back as it was.
 *
 * @param mixed    $saved The saved text.
 * @param callable $stock Returns the stock text: a function whose body is the translatable string, so it answers in the
 *                        language now in force, and in English inside mankai_i18n_in_english().
 * @return mixed The current language's stock text when $saved is the English one, else $saved.
 */
function mankai_i18n_stock_text( $saved, callable $stock ) {
	if ( ! is_string( $saved ) || '' === trim( $saved ) ) {
		return $saved;
	}
	$current = (string) $stock();
	$english = (string) mankai_i18n_in_english( $stock );
	if ( $current === $english ) {
		return $saved;
	}
	$plain = static function ( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
	};
	return $plain( $saved ) === $plain( $english ) ? $current : $saved;
}
