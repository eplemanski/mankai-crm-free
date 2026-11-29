<?php
/**
 * The short amount a list row shows ("$800", "EUR 1,200"; "800 €" in German).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compact money label for list rows: whole amounts without cents, written the way the language in force writes money
 * (src/shared/money-locale.php) when that language is not the site's, and exactly as before in the site's language.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_workspace_money_short( $amount, $currency ) {
	$symbols = array(
		'USD' => '$',
		'EUR' => '€',
		'GBP' => '£',
		'AUD' => 'A$',
		'CAD' => 'C$',
		'NZD' => 'NZ$',
	);
	$cur     = strtoupper( (string) $currency );
	$foreign = function_exists( 'mankai_portal_client_language_is_site_language' ) && ! mankai_portal_client_language_is_site_language();
	if ( $foreign && function_exists( 'mankai_portal_money_text' ) ) {
		$whole = abs( (float) $amount - round( (float) $amount ) ) < 0.005;
		return mankai_portal_money_text( (float) $amount, $symbols[ $cur ] ?? $cur, $whole ? 0 : 2 );
	}
	$num = number_format_i18n( (float) $amount, 2 );
	$num = preg_replace( '/[.,]00$/', '', $num );
	if ( isset( $symbols[ $cur ] ) ) {
		return $symbols[ $cur ] . $num;
	}
	return $cur . ' ' . $num;
}
