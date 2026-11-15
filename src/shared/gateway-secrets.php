<?php
/**
 * Encryption at rest for payment-gateway credentials.
 *
 * Audit A7-16. The Stripe secret key (full charge and refund authority), the
 * Stripe webhook secret and the PayPal client secret all sat in cleartext in
 * wp_options, while the SMTP password - a strictly lower-value secret - was the
 * only thing the secrets module was used for. src/core/secrets.php describes
 * itself as being "for plugin-stored credentials"; these are the credentials
 * that matter most. Any SQL injection, database backup, misconfigured
 * phpMyAdmin or plugin with database read access yielded full money-movement
 * credentials.
 *
 * Migration is lazy and needs no upgrade routine: an unsealed value is returned
 * verbatim, so existing installs keep working and each secret is sealed the
 * next time it is saved. Rollback keeps working too - an older build reads the
 * plaintext values it wrote, and simply cannot read ones sealed since.
 *
 * Note the trap this getter exists to avoid. mankai_portal_secret_reveal() treats
 * ANY unsealed input as legacy base64 and returns '' when that decode fails, so
 * routing an ordinary plaintext key such as sk_live_... through it would have
 * wiped access to every credential on an existing install at upgrade. Only a
 * value that actually is a sealed blob is handed to it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read a gateway secret in plaintext.
 *
 * @param string $option Option name.
 * @return string Plaintext secret, or '' when unset or undecryptable.
 */
function mankai_portal_gateway_secret_get( $option ) {
	$stored = (string) get_option( (string) $option, '' );
	if ( '' === $stored ) {
		return '';
	}
	$is_sealed = function_exists( 'mankai_portal_secret_is_sealed' ) && mankai_portal_secret_is_sealed( $stored );

	// Only a sealed value goes to reveal(). That function treats ANY unsealed
	// input as legacy base64 and returns '' when the decode fails - so handing
	// it an ordinary plaintext key like sk_live_... would silently wipe access
	// to every credential an existing install already has. Plaintext is
	// returned verbatim, which is what makes the migration lazy and safe.
	if ( ! $is_sealed ) {
		return $stored;
	}

	if ( ! function_exists( 'mankai_portal_secret_reveal' ) ) {
		// A sealed blob without the secrets module is unusable, and handing it
		// to a gateway as if it were a key would fail confusingly.
		return '';
	}

	return (string) mankai_portal_secret_reveal( $stored );
}

/**
 * Store a gateway secret, sealed when the platform can seal.
 *
 * Never writes an empty value over a stored secret: on a server without
 * libsodium that would silently destroy working payment credentials, which is
 * exactly the failure recorded for SMTP in B5-11.
 *
 * @param string $option Option name.
 * @param string $value  Plaintext secret ('' clears it deliberately).
 * @return bool True when the value was stored as given.
 */
function mankai_portal_gateway_secret_set( $option, $value ) {
	$option = (string) $option;
	$value  = (string) $value;

	if ( '' === $value ) {
		// An explicit clear is honoured; callers that mean "leave it alone"
		// must not call this at all.
		return (bool) update_option( $option, '', false );
	}

	if ( function_exists( 'mankai_portal_secret_is_sealed' ) && mankai_portal_secret_is_sealed( $value ) ) {
		return (bool) update_option( $option, $value, false );
	}

	if ( function_exists( 'mankai_portal_secret_seal' ) ) {
		$sealed = (string) mankai_portal_secret_seal( $value );
		if ( '' !== $sealed ) {
			return (bool) update_option( $option, $sealed, false );
		}
	}

	// Sealing unavailable. Storing plaintext is what this codebase already did,
	// so it is not a regression - but say so, loudly, once per save.
	mankai_log( 'Mankai CRM: gateway secret stored WITHOUT encryption at rest (' . $option . ') - the sodium extension is unavailable.' );

	return (bool) update_option( $option, $value, false );
}

/**
 * The gateway secrets that sit in the database as readable text because this server cannot encrypt them.
 *
 * The same condition mankai_portal_gateway_secret_set() logs ("stored WITHOUT encryption"): mankai_portal_secret_available()
 * says no (no key material, or no sodium), so a saved key stays plain. The log line is quiet by default, so the Integrations panels show a warning from this answer.
 * Nothing is reported when the server can encrypt: a plain value from before encryption existed is sealed the next
 * time it is saved.
 *
 * @param string[] $options Option names of the secrets to look at.
 * @return string[] The option names whose stored value is readable text; empty when none, or when this server can encrypt.
 */
function mankai_portal_gateway_secrets_unencrypted( array $options ) {
	if ( function_exists( 'mankai_portal_secret_available' ) && mankai_portal_secret_available() ) {
		return array();
	}
	$plain = array();
	foreach ( $options as $option ) {
		$stored = (string) get_option( (string) $option, '' );
		if ( '' !== $stored && ! ( function_exists( 'mankai_portal_secret_is_sealed' ) && mankai_portal_secret_is_sealed( $stored ) ) ) {
			$plain[] = (string) $option;
		}
	}
	return $plain;
}
