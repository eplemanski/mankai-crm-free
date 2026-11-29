<?php
/**
 * The add-on kit: an add-on's words in Mankai's languages (docs/api/kit.md lists them all). An add-on's text domain
 * follows Mankai's language switch: staff read the CRM language, clients the language for clients (or their own), and a
 * lead with no account the locale saved with it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Have the add-on's text domain follow Mankai's language: from now on it is loaded in the language Mankai's own words
 * are in, for staff, for clients and for a lead, and answers in English where Mankai needs its source text. Call it
 * once, early (on `plugins_loaded`), instead of loading the domain yourself.
 *
 * @param string $domain The add-on's text domain.
 * @param string $dir    The folder its translation files are in, named `<domain>-<locale>.mo` or `.l10n.php`.
 * @return bool Whether Mankai now loads it; false for a name that is not a text domain, Mankai's own, or where Mankai's
 *              languages are not loaded.
 */
function mankai_api_language_domain( $domain, $dir ) {
	if ( ! function_exists( 'mankai_i18n_register_domain' ) || ! function_exists( 'mankai_i18n_domains' ) ) {
		return false;
	}
	mankai_i18n_register_domain( (string) $domain, (string) $dir );
	return isset( mankai_i18n_domains()[ (string) $domain ] );
}

/**
 * Run code with the words written for one reader who has no WordPress user (a lead, a contact): in the locale saved
 * with them, as Mankai writes to a client. WordPress's own locale (month names) follows where WordPress has that
 * language.
 *
 * @param string   $locale The reader's locale; '' (or one Mankai has no words for) is the studio's language for clients.
 * @param callable $run    What to run.
 * @return mixed What it returns.
 */
function mankai_api_in_language( $locale, callable $run ) {
	return function_exists( 'mankai_i18n_with_locale' ) ? mankai_i18n_with_locale( (string) $locale, $run ) : $run();
}

/**
 * The languages Mankai offers, English first: the ones a studio can pick for its staff and its clients.
 *
 * @return array<int,array{locale:string,label:string,tag:string}> Each with its WordPress locale, its name as a reader
 *                                                                 of the list sees it, and its language tag (`de-DE`).
 */
function mankai_api_languages() {
	$choices = function_exists( 'mankai_i18n_choices' ) ? mankai_i18n_choices() : array( 'en_US' => 'English' );
	$out     = array();
	foreach ( $choices as $locale => $label ) {
		$out[] = array(
			'locale' => (string) $locale,
			'label'  => (string) $label,
			'tag'    => function_exists( 'mankai_i18n_language_tag' ) ? (string) mankai_i18n_language_tag( (string) $locale ) : str_replace( '_', '-', (string) $locale ),
		);
	}
	return $out;
}

/**
 * The language the studio writes to its clients in: its "Language for clients", else WordPress's own.
 *
 * @return string A WordPress locale.
 */
function mankai_api_studio_client_locale() {
	$choice = function_exists( 'mankai_i18n_choice' ) ? (string) mankai_i18n_choice( 'client' ) : '';
	return '' !== $choice ? $choice : (string) get_locale();
}
