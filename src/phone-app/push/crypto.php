<?php
/**
 * Web Push cryptography using PHP's openssl extension: the site VAPID key,
 * the VAPID JWT from RFC 8292, and aes128gcm payload encryption from RFC 8291
 * and RFC 8188. Nothing in this file sends a push or registers a hook.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base64, for the base64url helpers.
 *
 * @param string $bin Raw bytes.
 * @return string
 */
function mankai_portal_pro_push_base64( $bin ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Web Push base64url, not obfuscation.
	return base64_encode( $bin );
}

/**
 * Strict base64 decode.
 *
 * @param string $encoded Encoded text.
 * @return string|false
 */
function mankai_portal_pro_push_base64_decode( $encoded ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Web Push base64url, not obfuscation.
	return base64_decode( $encoded, true );
}

/**
 * Encode raw bytes as base64url without padding.
 *
 * @param string $bin Raw bytes.
 * @return string
 */
function mankai_portal_pro_push_b64url_encode( $bin ) {
	if ( ! is_string( $bin ) ) {
		return '';
	}
	return rtrim( strtr( mankai_portal_pro_push_base64( $bin ), '+/', '-_' ), '=' );
}

/**
 * Decode a base64url string. Invalid input returns false.
 *
 * @param string $str Encoded text.
 * @return string|false
 */
function mankai_portal_pro_push_b64url_decode( $str ) {
	if ( ! is_string( $str ) || 1 === strlen( $str ) % 4 ) {
		return false;
	}
	if ( '' !== $str && 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $str ) ) {
		return false;
	}
	$pad = strlen( $str ) % 4;
	if ( 0 !== $pad ) {
		$str .= str_repeat( '=', 4 - $pad );
	}
	$bin = mankai_portal_pro_push_base64_decode( strtr( $str, '-_', '+/' ) );
	return is_string( $bin ) ? $bin : false;
}

/**
 * Wrap DER as a PEM block with 64-character lines.
 *
 * @param string $der   DER bytes.
 * @param string $label PEM label, without BEGIN/END.
 * @return string
 */
function mankai_portal_pro_push_pem_wrap( $der, $label ) {
	$body = chunk_split( mankai_portal_pro_push_base64( $der ), 64, "\n" );
	return '-----BEGIN ' . $label . "-----\n" . $body . '-----END ' . $label . "-----\n";
}

/**
 * SPKI PEM for an uncompressed P-256 point.
 *
 * @param string $raw65 65-byte point, 0x04 || X || Y.
 * @return string
 */
function mankai_portal_pro_push_public_pem( $raw65 ) {
	$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $raw65;
	return mankai_portal_pro_push_pem_wrap( $der, 'PUBLIC KEY' );
}

/**
 * SEC1 PEM for a P-256 private scalar and its public point.
 *
 * @param string $d32   32-byte private scalar.
 * @param string $raw65 65-byte public point.
 * @return string
 */
function mankai_portal_pro_push_private_pem( $d32, $raw65 ) {
	$der  = hex2bin( '30770201010420' ) . $d32;
	$der .= hex2bin( 'a00a06082a8648ce3d030107a144034200' ) . $raw65;
	return mankai_portal_pro_push_pem_wrap( $der, 'EC PRIVATE KEY' );
}

/**
 * Left-pad a big-endian integer to 32 bytes.
 *
 * @param string $bin Integer bytes.
 * @return string Empty when the value does not fit.
 */
function mankai_portal_pro_push_pad32( $bin ) {
	if ( ! is_string( $bin ) ) {
		return '';
	}
	if ( strlen( $bin ) > 32 ) {
		$bin = ltrim( $bin, "\x00" );
	}
	if ( '' === $bin || strlen( $bin ) > 32 ) {
		return '';
	}
	return str_pad( $bin, 32, "\x00", STR_PAD_LEFT );
}

/**
 * OpenSSL config that lets EC key generation work when no system config exists.
 *
 * @return string
 */
function mankai_portal_pro_push_openssl_conf() {
	return implode(
		"\n",
		array(
			'openssl_conf = default_conf',
			'[default_conf]',
			'[req]',
			'default_bits = 2048',
			'distinguished_name = dn',
			'[dn]',
			'',
		)
	);
}

/**
 * Path for a one-request OpenSSL config file.
 *
 * @return string Empty when the temp directory cannot be used.
 */
function mankai_portal_pro_push_openssl_conf_path() {
	$dir = get_temp_dir();
	if ( ! is_string( $dir ) || '' === $dir ) {
		return '';
	}
	$dir = rtrim( $dir, '/\\' ) . DIRECTORY_SEPARATOR;
	return $dir . 'cp-push-openssl-' . bin2hex( random_bytes( 8 ) ) . '.cnf';
}

/**
 * Hide the warning from a failed openssl_pkey_new. The text is not logged.
 *
 * @param int    $errno   Error number.
 * @param string $errstr  Error text.
 * @param string $errfile File.
 * @param int    $errline Line.
 * @return bool
 */
function mankai_portal_pro_push_swallow_warning( $errno, $errstr, $errfile = '', $errline = 0 ) {
	unset( $errno, $errstr, $errfile, $errline );
	return true;
}

/**
 * Drop OpenSSL's error queue so a later call is not blamed for an earlier one.
 *
 * @return void
 */
function mankai_portal_pro_push_drain_openssl_errors() {
	$message = openssl_error_string();
	while ( is_string( $message ) ) {
		$message = openssl_error_string();
	}
}

/**
 * Create an OpenSSL key with the warning swallowed.
 *
 * @param array $args Key arguments.
 * @return OpenSSLAsymmetricKey|false
 */
function mankai_portal_pro_push_pkey_new( array $args ) {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- swallows the openssl_pkey_new warning, text is not logged.
	set_error_handler( 'mankai_portal_pro_push_swallow_warning' );
	try {
		$key = openssl_pkey_new( $args );
	} finally {
		restore_error_handler();
	}
	mankai_portal_pro_push_drain_openssl_errors();
	return $key;
}

/**
 * Generate an EC key, retrying with a temp config file on Windows.
 *
 * @return OpenSSLAsymmetricKey|WP_Error
 */
function mankai_portal_pro_push_ec_pkey() {
	$args = array(
		'curve_name'       => 'prime256v1',
		'private_key_type' => OPENSSL_KEYTYPE_EC,
	);
	$key  = mankai_portal_pro_push_pkey_new( $args );
	if ( false !== $key ) {
		return $key;
	}
	return mankai_portal_pro_push_ec_pkey_with_config( $args );
}

/**
 * Retry EC key generation with a temp OpenSSL config. The file is always removed.
 *
 * @param array $args Key arguments.
 * @return OpenSSLAsymmetricKey|WP_Error
 */
function mankai_portal_pro_push_ec_pkey_with_config( array $args ) {
	$path = mankai_portal_pro_push_openssl_conf_path();
	if ( '' === $path ) {
		return new WP_Error( 'cp_push_keygen', __( 'The server could not create a push signing key.', 'mankai-crm' ) );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-request OpenSSL config.
	$written = file_put_contents( $path, mankai_portal_pro_push_openssl_conf() );
	if ( false === $written ) {
		mankai_portal_pro_push_delete_file( $path );
		return new WP_Error( 'cp_push_keygen', __( 'The server could not create a push signing key.', 'mankai-crm' ) );
	}
	$args['config'] = $path;
	try {
		$key = mankai_portal_pro_push_pkey_new( $args );
	} finally {
		mankai_portal_pro_push_delete_file( $path );
	}
	if ( false === $key ) {
		return new WP_Error( 'cp_push_keygen', __( 'The server could not create a push signing key.', 'mankai-crm' ) );
	}
	return $key;
}

/**
 * Remove a temp file if it is still there.
 *
 * @param string $path Absolute path.
 * @return void
 */
function mankai_portal_pro_push_delete_file( $path ) {
	if ( is_string( $path ) && is_file( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- removes the one-request OpenSSL config.
		unlink( $path );
	}
}

/**
 * A new P-256 key pair.
 *
 * @return array|WP_Error Keys public (65 bytes) and private (32 bytes).
 */
function mankai_portal_pro_push_ec_generate() {
	$key = mankai_portal_pro_push_ec_pkey();
	if ( $key instanceof WP_Error ) {
		return $key;
	}
	$details = openssl_pkey_get_details( $key );
	if ( ! is_array( $details ) || ! isset( $details['ec']['d'], $details['ec']['x'], $details['ec']['y'] ) ) {
		return new WP_Error( 'cp_push_keygen', __( 'The server could not create a push signing key.', 'mankai-crm' ) );
	}
	$d = mankai_portal_pro_push_pad32( $details['ec']['d'] );
	$x = mankai_portal_pro_push_pad32( $details['ec']['x'] );
	$y = mankai_portal_pro_push_pad32( $details['ec']['y'] );
	if ( '' === $d || '' === $x || '' === $y ) {
		return new WP_Error( 'cp_push_keygen', __( 'The server could not create a push signing key.', 'mankai-crm' ) );
	}
	return array(
		'public'  => "\x04" . $x . $y,
		'private' => $d,
	);
}

/**
 * Raw VAPID keys from the stored option, or an error when it is unusable.
 *
 * @param mixed $stored Option value.
 * @return array|WP_Error
 */
function mankai_portal_pro_push_vapid_from_stored( $stored ) {
	if ( ! is_array( $stored ) || ! isset( $stored['public'], $stored['private'] ) || ! is_string( $stored['public'] ) || ! is_string( $stored['private'] ) ) {
		return new WP_Error( 'cp_push_vapid_stored', __( 'The stored push signing key is not valid.', 'mankai-crm' ) );
	}
	$public  = mankai_portal_pro_push_b64url_decode( $stored['public'] );
	$private = mankai_portal_pro_push_b64url_decode( $stored['private'] );
	if ( ! is_string( $public ) || 65 !== strlen( $public ) || "\x04" !== $public[0] ) {
		return new WP_Error( 'cp_push_vapid_stored', __( 'The stored push signing key is not valid.', 'mankai-crm' ) );
	}
	if ( ! is_string( $private ) || 32 !== strlen( $private ) ) {
		return new WP_Error( 'cp_push_vapid_stored', __( 'The stored push signing key is not valid.', 'mankai-crm' ) );
	}
	$key = openssl_pkey_get_private( mankai_portal_pro_push_private_pem( $private, $public ) );
	if ( false === $key ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return new WP_Error( 'cp_push_vapid_stored', __( 'The stored push signing key is not valid.', 'mankai-crm' ) );
	}
	return array(
		'public'  => $public,
		'private' => $private,
	);
}

/**
 * The site VAPID key pair, generated once.
 *
 * A missing row is inserted and never overwritten. The stored pair is what
 * comes back, including one written by a racing request.
 *
 * @return array|WP_Error Keys public (65 bytes) and private (32 bytes).
 */
function mankai_portal_pro_push_vapid_keys() {
	global $wpdb;

	$stored = get_option( 'mankai_portal_push_vapid', false );
	if ( false !== $stored && null !== $stored && '' !== $stored ) {
		return mankai_portal_pro_push_vapid_from_stored( $stored );
	}
	$pair = mankai_portal_pro_push_ec_generate();
	if ( $pair instanceof WP_Error ) {
		return $pair;
	}
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! is_string( $wpdb->options ) ) {
		return new WP_Error( 'cp_push_vapid_store', __( 'The server could not store the push signing key.', 'mankai-crm' ) );
	}

	$payload = array(
		'public'  => mankai_portal_pro_push_b64url_encode( $pair['public'] ),
		'private' => mankai_portal_pro_push_b64url_encode( $pair['private'] ),
		'created' => gmdate( 'c' ),
	);
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress core's WP_Upgrader::create_lock() uses the same INSERT IGNORE pattern.
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress core's WP_Upgrader::create_lock() uses the same INSERT IGNORE pattern.
			'mankai_portal_push_vapid',
			maybe_serialize( $payload ),
			'off'
		)
	);

	wp_cache_delete( 'mankai_portal_push_vapid', 'options' );
	$notoptions = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $notoptions ) && isset( $notoptions['mankai_portal_push_vapid'] ) ) {
		unset( $notoptions['mankai_portal_push_vapid'] );
		wp_cache_set( 'notoptions', $notoptions, 'options' );
	}

	$raw = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The row just written may still be missing from the options cache.
		$wpdb->prepare(
			"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- option table name is $wpdb->options.
			'mankai_portal_push_vapid'
		)
	);
	if ( ! is_string( $raw ) || '' === $raw ) {
		return new WP_Error( 'cp_push_vapid_store', __( 'The server could not store the push signing key.', 'mankai-crm' ) );
	}
	return mankai_portal_pro_push_vapid_from_stored( maybe_unserialize( $raw ) );
}

/**
 * Base64url VAPID public key for the browser applicationServerKey.
 *
 * @return string Empty when the key is unavailable.
 */
function mankai_portal_pro_push_vapid_public_b64() {
	$keys = mankai_portal_pro_push_vapid_keys();
	if ( $keys instanceof WP_Error || ! isset( $keys['public'] ) || ! is_string( $keys['public'] ) ) {
		return '';
	}
	return mankai_portal_pro_push_b64url_encode( $keys['public'] );
}

/**
 * Origin of a push endpoint: scheme, host, and a non-default port.
 *
 * @param string $endpoint Push service URL.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_vapid_audience( $endpoint ) {
	if ( ! is_string( $endpoint ) || '' === $endpoint ) {
		return new WP_Error( 'cp_push_endpoint', __( 'The push service address is not valid.', 'mankai-crm' ) );
	}
	if ( function_exists( 'wp_parse_url' ) ) {
		$parts = wp_parse_url( $endpoint );
	} else {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- PHPUnit does not define wp_parse_url.
		$parts = parse_url( $endpoint );
	}
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return new WP_Error( 'cp_push_endpoint', __( 'The push service address is not valid.', 'mankai-crm' ) );
	}
	$scheme = strtolower( (string) $parts['scheme'] );
	if ( 'https' !== $scheme && 'http' !== $scheme ) {
		return new WP_Error( 'cp_push_endpoint', __( 'The push service address is not valid.', 'mankai-crm' ) );
	}
	$host = strtolower( (string) $parts['host'] );
	$aud  = $scheme . '://' . $host;
	if ( ! isset( $parts['port'] ) ) {
		return $aud;
	}
	$port = (int) $parts['port'];
	if ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) {
		return $aud;
	}
	return $aud . ':' . $port;
}

/**
 * Read one DER integer and advance the offset. Returns 32 bytes, or false.
 *
 * @param string $der DER bytes.
 * @param int    $pos Offset, passed by reference.
 * @return string|false
 */
function mankai_portal_pro_push_der_int( $der, &$pos ) {
	if ( ! isset( $der[ $pos ] ) || "\x02" !== $der[ $pos ] ) {
		return false;
	}
	++$pos;
	if ( ! isset( $der[ $pos ] ) ) {
		return false;
	}
	$len = ord( $der[ $pos ] );
	++$pos;
	if ( $len < 1 || strlen( $der ) < $pos + $len ) {
		return false;
	}
	$int  = substr( $der, $pos, $len );
	$pos += $len;
	$int  = mankai_portal_pro_push_pad32( $int );
	if ( '' === $int ) {
		return false;
	}
	return $int;
}

/**
 * Convert a DER ECDSA signature to raw R||S (64 bytes).
 *
 * @param string $der DER signature.
 * @return string|false
 */
function mankai_portal_pro_push_es256_raw( $der ) {
	if ( ! is_string( $der ) || strlen( $der ) < 8 || "\x30" !== $der[0] ) {
		return false;
	}
	if ( 0 !== ( ord( $der[1] ) & 0x80 ) ) {
		return false;
	}
	$pos = 2;
	$r   = mankai_portal_pro_push_der_int( $der, $pos );
	$s   = mankai_portal_pro_push_der_int( $der, $pos );
	if ( ! is_string( $r ) || ! is_string( $s ) ) {
		return false;
	}
	return $r . $s;
}

/**
 * ES256 signature over $data, raw R||S.
 *
 * @param string $data      Signed text.
 * @param string $private32 Private scalar.
 * @param string $public65  Public point.
 * @return string|false
 */
function mankai_portal_pro_push_es256_sign( $data, $private32, $public65 ) {
	$key = openssl_pkey_get_private( mankai_portal_pro_push_private_pem( $private32, $public65 ) );
	if ( false === $key ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return false;
	}
	$der = '';
	$ok  = openssl_sign( $data, $der, $key, OPENSSL_ALGO_SHA256 );
	if ( ! $ok || ! is_string( $der ) ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return false;
	}
	return mankai_portal_pro_push_es256_raw( $der );
}

/**
 * VAPID JWT for one push endpoint.
 *
 * @param string   $endpoint Push service URL.
 * @param string   $subject  Contact for the application server, usually a mailto URL.
 * @param int|null $now      Unix time, or null for the current time.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_vapid_jwt( $endpoint, $subject, $now = null ) {
	$keys = mankai_portal_pro_push_vapid_keys();
	if ( $keys instanceof WP_Error ) {
		return $keys;
	}
	$aud = mankai_portal_pro_push_vapid_audience( $endpoint );
	if ( $aud instanceof WP_Error ) {
		return $aud;
	}
	if ( ! is_string( $subject ) ) {
		$subject = '';
	}
	$issued    = null === $now ? time() : (int) $now;
	$head_json = wp_json_encode(
		array(
			'typ' => 'JWT',
			'alg' => 'ES256',
		)
	);
	$body_json = wp_json_encode(
		array(
			'aud' => $aud,
			'exp' => $issued + 43200,
			'sub' => $subject,
		)
	);
	if ( ! is_string( $head_json ) || ! is_string( $body_json ) ) {
		return new WP_Error( 'cp_push_sign', __( 'The server could not sign the push token.', 'mankai-crm' ) );
	}
	$signing = mankai_portal_pro_push_b64url_encode( $head_json ) . '.' . mankai_portal_pro_push_b64url_encode( $body_json );
	$sig     = mankai_portal_pro_push_es256_sign( $signing, $keys['private'], $keys['public'] );
	if ( ! is_string( $sig ) || 64 !== strlen( $sig ) ) {
		return new WP_Error( 'cp_push_sign', __( 'The server could not sign the push token.', 'mankai-crm' ) );
	}
	return $signing . '.' . mankai_portal_pro_push_b64url_encode( $sig );
}

/**
 * Authorization header value: vapid t=<jwt>, k=<public key>.
 *
 * @param string $endpoint Push service URL.
 * @param string $subject  Contact for the application server.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_vapid_header( $endpoint, $subject ) {
	$jwt = mankai_portal_pro_push_vapid_jwt( $endpoint, $subject );
	if ( $jwt instanceof WP_Error ) {
		return $jwt;
	}
	$public = mankai_portal_pro_push_vapid_public_b64();
	if ( '' === $public ) {
		return new WP_Error( 'cp_push_vapid', __( 'The server could not read the push signing key.', 'mankai-crm' ) );
	}
	return 'vapid t=' . $jwt . ', k=' . $public;
}

/**
 * Subscription public key, or an error.
 *
 * @param string $ua_public_b64 Base64url uncompressed P-256 point.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_ua_key( $ua_public_b64 ) {
	$ua = is_string( $ua_public_b64 ) ? mankai_portal_pro_push_b64url_decode( $ua_public_b64 ) : false;
	if ( ! is_string( $ua ) || 65 !== strlen( $ua ) || "\x04" !== $ua[0] ) {
		return new WP_Error( 'cp_push_ua_public', __( 'The subscription key is not a valid P-256 public key.', 'mankai-crm' ) );
	}
	$loaded = openssl_pkey_get_public( mankai_portal_pro_push_public_pem( $ua ) );
	if ( false === $loaded ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return new WP_Error( 'cp_push_ua_public', __( 'The subscription key is not a valid P-256 public key.', 'mankai-crm' ) );
	}
	return $ua;
}

/**
 * 16-byte auth secret, or an error.
 *
 * @param string $auth_b64 Base64url auth secret.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_auth_secret( $auth_b64 ) {
	$auth = is_string( $auth_b64 ) ? mankai_portal_pro_push_b64url_decode( $auth_b64 ) : false;
	if ( ! is_string( $auth ) || 16 !== strlen( $auth ) ) {
		return new WP_Error( 'cp_push_auth', __( 'The authentication secret must be 16 bytes.', 'mankai-crm' ) );
	}
	return $auth;
}

/**
 * Ephemeral P-256 key and salt, or the raw values supplied for the RFC vector.
 *
 * @param array $test Optional as_private, as_public, and salt.
 * @return array|WP_Error
 */
function mankai_portal_pro_push_ephemeral( array $test ) {
	if ( ! isset( $test['as_private'], $test['as_public'], $test['salt'] ) ) {
		$pair = mankai_portal_pro_push_ec_generate();
		if ( $pair instanceof WP_Error ) {
			return $pair;
		}
		return array(
			'private' => $pair['private'],
			'public'  => $pair['public'],
			'salt'    => random_bytes( 16 ),
		);
	}
	$private = $test['as_private'];
	$public  = $test['as_public'];
	$salt    = $test['salt'];
	$ok      = is_string( $private ) && 32 === strlen( $private );
	$ok      = $ok && is_string( $public ) && 65 === strlen( $public ) && "\x04" === $public[0];
	$ok      = $ok && is_string( $salt ) && 16 === strlen( $salt );
	if ( ! $ok ) {
		return new WP_Error( 'cp_push_ephemeral', __( 'The server could not encrypt that message.', 'mankai-crm' ) );
	}
	return array(
		'private' => $private,
		'public'  => $public,
		'salt'    => $salt,
	);
}

/**
 * ECDH shared secret between the user agent public key and our ephemeral private key.
 *
 * @param string $ua_public  65-byte subscription key.
 * @param string $as_private 32-byte ephemeral scalar.
 * @param string $as_public  65-byte ephemeral point.
 * @return string Empty on failure.
 */
function mankai_portal_pro_push_ecdh( $ua_public, $as_private, $as_public ) {
	$pub  = openssl_pkey_get_public( mankai_portal_pro_push_public_pem( $ua_public ) );
	$priv = openssl_pkey_get_private( mankai_portal_pro_push_private_pem( $as_private, $as_public ) );
	if ( false === $pub || false === $priv ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return '';
	}
	$secret = openssl_pkey_derive( $pub, $priv, 32 );
	if ( ! is_string( $secret ) ) {
		mankai_portal_pro_push_drain_openssl_errors();
		return '';
	}
	return $secret;
}

/**
 * Build the aes128gcm body for one record.
 *
 * @param string $plaintext  Record plaintext.
 * @param string $ua_public  Subscription public key.
 * @param string $auth       16-byte auth secret.
 * @param string $as_private Ephemeral private key.
 * @param string $as_public  Ephemeral public key.
 * @param string $salt       16-byte salt.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_encrypt_seal( $plaintext, $ua_public, $auth, $as_private, $as_public, $salt ) {
	$secret = mankai_portal_pro_push_ecdh( $ua_public, $as_private, $as_public );
	if ( 32 !== strlen( $secret ) ) {
		return new WP_Error( 'cp_push_ecdh', __( 'The server could not encrypt that message.', 'mankai-crm' ) );
	}
	$ikm   = hash_hkdf( 'sha256', $secret, 32, "WebPush: info\0" . $ua_public . $as_public, $auth );
	$cek   = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt );
	$nonce = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt );
	$tag   = '';
	$ct    = openssl_encrypt( $plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16 );
	if ( ! is_string( $ct ) || ! is_string( $tag ) || 16 !== strlen( $tag ) ) {
		return new WP_Error( 'cp_push_encrypt', __( 'The server could not encrypt that message.', 'mankai-crm' ) );
	}
	return $salt . pack( 'N', 4096 ) . chr( 65 ) . $as_public . $ct . $tag;
}

/**
 * Encrypt a push payload for one subscription.
 *
 * @param string $plaintext       Notification text.
 * @param string $ua_public_b64   Base64url subscription public key.
 * @param string $auth_b64        Base64url auth secret.
 * @param array  $test            Optional raw as_private, as_public, and salt.
 * @return string|WP_Error Raw aes128gcm body.
 */
function mankai_portal_pro_push_encrypt( $plaintext, $ua_public_b64, $auth_b64, array $test = array() ) {
	$ua = mankai_portal_pro_push_ua_key( $ua_public_b64 );
	if ( $ua instanceof WP_Error ) {
		return $ua;
	}
	$auth = mankai_portal_pro_push_auth_secret( $auth_b64 );
	if ( $auth instanceof WP_Error ) {
		return $auth;
	}
	if ( ! is_string( $plaintext ) || strlen( $plaintext ) > 3993 ) {
		return new WP_Error( 'cp_push_plaintext', __( 'That message is too long to encrypt.', 'mankai-crm' ) );
	}
	$local = mankai_portal_pro_push_ephemeral( $test );
	if ( $local instanceof WP_Error ) {
		return $local;
	}
	return mankai_portal_pro_push_encrypt_seal( $plaintext, $ua, $auth, $local['private'], $local['public'], $local['salt'] );
}
