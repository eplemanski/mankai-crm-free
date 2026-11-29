<?php
/**
 * A lead's language: lead meta lead_locale (MANKAI_LEAD_META_KEYS), the locale the inquiry or booking form was shown
 * in. mankai_fb_create_lead() saves it when a client's request (a visitor's form) makes the lead; a lead staff make
 * has none. Staff can set it on the lead's details (the Clients drawer's Edit), from the same list of languages a
 * client account's language picker offers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The language a lead's form was shown in, or the one staff set.
 *
 * @param int $lead_id Lead post ID.
 * @return string A locale such as de_DE, or '' when the lead has none.
 */
function mankai_lead_locale( int $lead_id ): string {
	if ( $lead_id < 1 ) {
		return '';
	}
	return (string) get_post_meta( $lead_id, mankai_portal_meta_key( 'lead_locale' ), true );
}

/**
 * The locale a lead made in this request is saved with: the language the plugin's words are in for a client (a
 * visitor sending a form). Null for staff, cron and anything else: nothing is stored (mankai_fb_create_lead() skips it).
 *
 * @return string|null
 */
function mankai_lead_locale_for_request() {
	if ( ! function_exists( 'mankai_i18n_audience' ) || ! function_exists( 'mankai_i18n_wanted_locale' ) || 'client' !== mankai_i18n_audience() ) {
		return null;
	}
	$locale = (string) mankai_i18n_wanted_locale();
	return '' !== $locale ? $locale : null;
}

/**
 * The languages staff can give a lead, as the client language picker offers them: the studio's default (''), then
 * every language Mankai has words for.
 *
 * @return array<int,array{0:string,1:string}> [ value, label ] pairs.
 */
function mankai_lead_locale_options(): array {
	$options = function_exists( 'mankai_i18n_client_language_options' ) ? mankai_i18n_client_language_options() : array( '' => '' );
	$pairs   = array();
	foreach ( $options as $value => $label ) {
		$pairs[] = array( (string) $value, (string) $label );
	}
	return $pairs;
}

/**
 * A language staff chose for a lead, as it is stored: a listed locale, else '' (the studio's default).
 *
 * @param mixed $posted The chosen value.
 * @return string
 */
function mankai_lead_locale_clean( $posted ): string {
	return function_exists( 'mankai_i18n_clean_choice' ) ? (string) mankai_i18n_clean_choice( $posted ) : '';
}
