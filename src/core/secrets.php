<?php
/**
 * Secret-at-rest encryption for plugin-stored credentials (SEC-005).
 *
 * Mailbox (IMAP/SMTP) passwords were previously stored base64-encoded — i.e.
 * plaintext to anyone with a database read. This module provides authenticated
 * encryption (XSalsa20-Poly1305 via libsodium, which WordPress guarantees
 * through sodium_compat) with a server-held key that never enters the DB:
 *
 *   - MANKAI_PORTAL_SECRET_KEY (wp-config.php, 64 hex chars) when defined, else
 *   - a key derived from the WordPress auth salts (wp_salt).
 *
 * Blob format: "cp1:" . base64( nonce . ciphertext ). The prefix versions the
 * scheme so future rotations can dual-read. Legacy base64 values are accepted
 * by mankai_portal_secret_reveal() until the one-time migration re-encrypts them.
 *
 * Failure semantics: if the key changes (salt rotation / site move), stored
 * secrets are unrecoverable BY DESIGN; callers receive '' and the operator
 * re-enters credentials. Secrets are never logged or rendered.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned prefix for encrypted blobs.
 */
if ( ! defined( 'MANKAI_PORTAL_SECRET_PREFIX' ) ) {
	define( 'MANKAI_PORTAL_SECRET_PREFIX', 'cp1:' );
}

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
// base64 here is TRANSPORT encoding of authenticated ciphertext (and legacy
// dual-read of pre-hardening values) — not obfuscation.

/**
 * Resolve the 32-byte encryption key.
 *
 * @return string 32 raw bytes, or '' when no key material is available.
 */
function mankai_portal_secret_key() {
	static $key = null;
	if ( null !== $key ) {
		return $key;
	}

	if ( defined( 'MANKAI_PORTAL_SECRET_KEY' ) && is_string( MANKAI_PORTAL_SECRET_KEY ) && '' !== MANKAI_PORTAL_SECRET_KEY ) {
		$raw = preg_match( '/^[0-9a-f]{64}$/i', MANKAI_PORTAL_SECRET_KEY )
			? hex2bin( MANKAI_PORTAL_SECRET_KEY )
			: hash( 'sha256', MANKAI_PORTAL_SECRET_KEY, true );
		$key = (string) $raw;
		return $key;
	}

	if ( function_exists( 'wp_salt' ) ) {
		$salt = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		if ( '' !== trim( $salt ) ) {
			$key = hash( 'sha256', 'cp_portal_secret_v1|' . $salt, true );
			return $key;
		}
	}

	$key = '';
	return $key;
}

/**
 * Whether encryption is available on this install.
 *
 * @return bool
 */
function mankai_portal_secret_available() {
	return function_exists( 'sodium_crypto_secretbox' ) && '' !== mankai_portal_secret_key();
}

/**
 * Encrypt a secret for storage.
 *
 * @param string $plain Plaintext secret.
 * @return string Versioned blob, or '' when input empty / crypto unavailable.
 */
function mankai_portal_secret_seal( $plain ) {
	$plain = (string) $plain;
	if ( '' === $plain || ! mankai_portal_secret_available() ) {
		return '';
	}
	try {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, mankai_portal_secret_key() );
	} catch ( \Throwable $e ) {
		return '';
	}
	return MANKAI_PORTAL_SECRET_PREFIX . base64_encode( $nonce . $cipher );
}

/**
 * Whether a stored value is an encrypted blob from this module.
 *
 * @param string $blob Stored value.
 * @return bool
 */
function mankai_portal_secret_is_sealed( $blob ) {
	return is_string( $blob ) && 0 === strpos( $blob, MANKAI_PORTAL_SECRET_PREFIX );
}

/**
 * Decrypt a stored secret. Accepts (in order):
 *   1. cp1: sealed blobs   → authenticated decryption
 *   2. legacy base64 blobs → transitional dual-read (pre-SEC-005 data)
 *
 * @param string $blob Stored value.
 * @return string Plaintext, or '' when empty/undecryptable.
 */
function mankai_portal_secret_reveal( $blob ) {
	$blob = (string) $blob;
	if ( '' === $blob ) {
		return '';
	}

	if ( mankai_portal_secret_is_sealed( $blob ) ) {
		if ( ! mankai_portal_secret_available() ) {
			return '';
		}
		$raw = base64_decode( substr( $blob, strlen( MANKAI_PORTAL_SECRET_PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, mankai_portal_secret_key() );
		} catch ( \Throwable $e ) {
			return '';
		}
		return false === $plain ? '' : $plain;
	}

	// Legacy dual-read: pre-hardening values were plain base64.
	$legacy = base64_decode( $blob, true );
	return false === $legacy ? '' : $legacy;
}
