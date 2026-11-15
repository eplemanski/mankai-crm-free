<?php
/**
 * Conversation sessions: cookie exchange, CSRF, and origin checks.
 *
 * A token in a URL is fragile — it sits in browser history, Referer headers, and
 * anything the user pastes. So a token is validated **once** and immediately
 * exchanged for a scoped cookie, after which the browser is redirected to a URL
 * with no secret in it (SEC-3).
 *
 * The cookie payload carries `secret_version`, which is what lets a single
 * increment on the conversation row revoke every cookie as well as every token
 * (SEC-4). Without it, revocation would need to track and expire cookies
 * individually — which is impossible, since the server never sees them until they
 * are used.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Idle lifetime: a session unused for this long stops working. */
if ( ! defined( 'MANKAI_CONV_COOKIE_IDLE' ) ) {
	define( 'MANKAI_CONV_COOKIE_IDLE', 12 * HOUR_IN_SECONDS );
}

/** Absolute lifetime: a session is never valid longer than this, however active. */
if ( ! defined( 'MANKAI_CONV_COOKIE_ABSOLUTE' ) ) {
	define( 'MANKAI_CONV_COOKIE_ABSOLUTE', 30 * DAY_IN_SECONDS );
}

/**
 * Cookie name for one conversation.
 *
 * Scoped per conversation so holding a session for A grants nothing for B.
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_cookie_name( $conversation_id ) {
	return 'mankai_conv_' . absint( $conversation_id );
}

/**
 * Path component of a URL for a session cookie, or empty.
 *
 * @param string $url Absolute URL.
 * @return string
 */
function mankai_conv_cookie_path_from_url( $url ) {
	$path = wp_parse_url( trailingslashit( (string) $url ), PHP_URL_PATH );
	return is_string( $path ) && '' !== $path ? $path : '';
}

/**
 * Path the cookie is scoped to.
 *
 * Deliberately the portal base, never '/': a conversation session has no business
 * being attached to every request the site makes.
 *
 * @return string
 */
function mankai_conv_cookie_path() {
	$base = function_exists( 'mankai_portal_get_dashboard_url' ) ? mankai_portal_get_dashboard_url() : home_url( '/' );
	$path = mankai_conv_cookie_path_from_url( $base );
	return '' !== $path ? $path : '/';
}

/**
 * Path so the same session reaches conversation REST under /wp-json/.
 *
 * The portal-scoped cookie is not sent to /wp-json/. A second cookie on the
 * REST prefix lets the poller authenticate without attaching the session to
 * every public page.
 *
 * @return string
 */
function mankai_conv_rest_cookie_path() {
	$prefix = '/' . rest_get_url_prefix();
	$path   = wp_parse_url( rest_url(), PHP_URL_PATH );
	if ( is_string( $path ) && '' !== $path ) {
		$pos = strpos( $path, $prefix );
		if ( false !== $pos ) {
			return trailingslashit( substr( $path, 0, $pos + strlen( $prefix ) ) );
		}
		// Plain permalinks: REST is /index.php?rest_route=..., and a cookie on /index.php/ would never reach it.
		return '.php' === substr( $path, -4 ) ? $path : trailingslashit( $path );
	}
	return trailingslashit( $prefix );
}

/**
 * Cookie paths that must carry the conversation session.
 *
 * The dashboard path alone is not enough: some sites serve Messages at a
 * legacy `/messages/` permalink while the session cookie is scoped to
 * `/account/`. The browser then drops the cookie on the clean redirect and
 * the guest is sent to Client Access.
 *
 * @return string[]
 */
function mankai_conv_session_cookie_paths() {
	$paths = array( mankai_conv_cookie_path(), mankai_conv_rest_cookie_path() );

	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$slug = trim( (string) mankai_portal_get_portal_base_slug(), '/' );
		if ( '' !== $slug ) {
			$paths[] = '/' . $slug . '/';
		}
	}

	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$messages = mankai_conv_cookie_path_from_url( (string) mankai_portal_get_portal_route_url( 'messages' ) );
		if ( '' !== $messages && '/' !== $messages ) {
			$paths[] = $messages;
		}
	}

	$out = array();
	foreach ( $paths as $path ) {
		$path = (string) $path;
		if ( '' !== $path && ! in_array( $path, $out, true ) ) {
			$out[] = $path;
		}
	}
	return $out;
}

/**
 * Write or clear the session cookie on every required path.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $value           Signed payload, or empty to clear.
 * @param int    $expires         Unix expiry.
 * @return void
 */
function mankai_conv_write_session_cookie( $conversation_id, $value, $expires ) {
	$name  = mankai_conv_cookie_name( $conversation_id );
	$value = (string) $value;
	if ( ! headers_sent() ) {
		foreach ( mankai_conv_session_cookie_paths() as $path ) {
			setcookie(
				$name,
				$value,
				array(
					'expires'  => (int) $expires,
					'path'     => $path,
					'domain'   => '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}
	if ( '' === $value ) {
		unset( $_COOKIE[ $name ] );
	} else {
		$_COOKIE[ $name ] = $value;
	}
}

/**
 * Sign a session payload.
 *
 * @param array<string,mixed> $payload participant_id, conversation_id, issued_at, token_id, secret_version.
 * @return string `base64url(json).hmac`
 */
function mankai_conv_sign_session( array $payload ) {
	$json = wp_json_encode( $payload );
	$body = rtrim( strtr( base64_encode( (string) $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	$sig  = hash_hmac( 'sha256', $body, wp_salt( 'cp_conv_access_v1' ) );
	return $body . '.' . $sig;
}

/**
 * Verify and decode a session cookie value.
 *
 * @param string $value Raw cookie value.
 * @return array<string,mixed>|null Payload, or null when tampered/malformed.
 */
function mankai_conv_parse_session( $value ) {
	$value = (string) $value;
	if ( '' === $value || false === strpos( $value, '.' ) ) {
		return null;
	}
	list( $body, $sig ) = explode( '.', $value, 2 );

	$expected = hash_hmac( 'sha256', $body, wp_salt( 'cp_conv_access_v1' ) );
	// SEC-2: constant-time.
	if ( ! hash_equals( $expected, $sig ) ) {
		return null;
	}

	$json = base64_decode( strtr( $body, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	if ( false === $json ) {
		return null;
	}
	$payload = json_decode( $json, true );
	return is_array( $payload ) ? $payload : null;
}

/**
 * Exchange a validated token for a session cookie.
 *
 * Must run before any output — the cookie header cannot follow a body.
 *
 * @param array<string,mixed> $validated Result of mankai_conv_token_validate().
 * @return bool
 */
function mankai_conv_start_session( array $validated ) {
	if ( empty( $validated['ok'] ) ) {
		return false;
	}
	$conversation_id = absint( $validated['conversation_id'] ?? 0 );
	$conversation    = mankai_conv_get( $conversation_id );
	if ( null === $conversation ) {
		return false;
	}

	$payload = array(
		'participant_id'  => absint( $validated['participant_id'] ?? 0 ),
		'conversation_id' => $conversation_id,
		'issued_at'       => time(),
		'token_id'        => absint( $validated['token_id'] ?? 0 ),
		'secret_version'  => (int) $conversation['secret_version'],
		'csrf'            => bin2hex( random_bytes( 16 ) ),
	);

	$value = mankai_conv_sign_session( $payload );

	mankai_conv_write_session_cookie( $conversation_id, $value, time() + MANKAI_CONV_COOKIE_ABSOLUTE );

	return true;
}

/**
 * Read and validate the session for a conversation.
 *
 * Re-checks `secret_version` on every call, which is what makes revocation
 * immediate rather than "immediate once the cookie expires".
 *
 * @param int $conversation_id Conversation ID.
 * @return array{ok:bool,participant_id?:int,conversation_id?:int,csrf?:string}
 */
function mankai_conv_session_from_cookie( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	$name            = mankai_conv_cookie_name( $conversation_id );

	if ( ! $conversation_id || empty( $_COOKIE[ $name ] ) ) {
		return array( 'ok' => false );
	}

	$raw     = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
	$payload = mankai_conv_parse_session( $raw );
	if ( null === $payload ) {
		return array( 'ok' => false );
	}

	if ( absint( $payload['conversation_id'] ?? 0 ) !== $conversation_id ) {
		return array( 'ok' => false );
	}

	$issued = absint( $payload['issued_at'] ?? 0 );
	$now    = time();
	if ( ! $issued || ( $now - $issued ) > MANKAI_CONV_COOKIE_ABSOLUTE ) {
		return array( 'ok' => false );
	}

	$conversation = mankai_conv_get( $conversation_id );
	if ( null === $conversation || (int) $conversation['secret_version'] !== absint( $payload['secret_version'] ?? 0 ) ) {
		return array( 'ok' => false );
	}

	// A staff session lasts only while its row acts as staff: unassigning or a role change ends it.
	$participant_id = absint( $payload['participant_id'] ?? 0 );
	$row            = ( $participant_id && function_exists( 'mankai_conv_get_participant' ) ) ? mankai_conv_get_participant( $participant_id ) : null;
	if ( is_array( $row ) && 'staff' === (string) ( $row['party_type'] ?? '' ) && ! mankai_conv_participant_is_staff( $row ) ) {
		return array( 'ok' => false );
	}

	return array(
		'ok'              => true,
		'participant_id'  => $participant_id,
		'conversation_id' => $conversation_id,
		'csrf'            => (string) ( $payload['csrf'] ?? '' ),
	);
}

/**
 * Clear a conversation session.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_end_session( $conversation_id ) {
	mankai_conv_write_session_cookie( $conversation_id, '', time() - 3600 );
}

/**
 * Nonce action for a logged-in staff member (cookie-less CSRF).
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_staff_csrf_action( $conversation_id ) {
	return 'cp_conv_staff_' . absint( $conversation_id );
}

/**
 * Nonce action for a logged-in client participant (cookie-less CSRF).
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_client_csrf_action( $conversation_id ) {
	return 'cp_conv_client_' . absint( $conversation_id );
}

/**
 * The CSRF token for the current cookie session, or a WP nonce.
 *
 * WordPress nonces are tied to a logged-in user, so they do nothing for a
 * token-authenticated visitor. Cookie sessions carry the token inside the
 * signed payload (SEC-6). Logged-in staff and logged-in client participants
 * receive a per-conversation `wp_create_nonce` when they have no cookie.
 *
 * @param int $conversation_id Conversation ID.
 * @return string Empty when there is no session and the viewer is not authorized.
 */
function mankai_conv_csrf_token( $conversation_id ) {
	$session = mankai_conv_session_from_cookie( $conversation_id );
	if ( ! empty( $session['ok'] ) && '' !== (string) ( $session['csrf'] ?? '' ) ) {
		return (string) $session['csrf'];
	}
	// Cookie sessions minted before csrf was stored must not block a logged-in
	// viewer: fall through to a WP nonce so the composer still works.
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $uid || ! function_exists( 'wp_create_nonce' ) ) {
		return '';
	}
	if ( mankai_conv_user_is_staff() ) {
		return wp_create_nonce( mankai_conv_staff_csrf_action( $conversation_id ) );
	}
	if ( mankai_conv_logged_in_client_may_csrf( $conversation_id, $uid ) ) {
		return wp_create_nonce( mankai_conv_client_csrf_action( $conversation_id ) );
	}
	return '';
}

/**
 * Verify a submitted CSRF token against the session or a staff nonce.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $submitted       Value from the request.
 * @return bool
 */
function mankai_conv_verify_csrf( $conversation_id, $submitted ) {
	$submitted = (string) $submitted;
	if ( '' === $submitted ) {
		return false;
	}

	$session = mankai_conv_session_from_cookie( $conversation_id );
	if ( ! empty( $session['ok'] ) && '' !== (string) ( $session['csrf'] ?? '' ) && hash_equals( (string) $session['csrf'], $submitted ) ) {
		return true;
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $uid && function_exists( 'wp_verify_nonce' ) ) {
		if ( mankai_conv_user_is_staff()
			&& wp_verify_nonce( $submitted, mankai_conv_staff_csrf_action( $conversation_id ) ) ) {
			return true;
		}
		if ( mankai_conv_logged_in_client_may_csrf( $conversation_id, $uid )
			&& wp_verify_nonce( $submitted, mankai_conv_client_csrf_action( $conversation_id ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a logged-in viewer may use the client conversation nonce.
 *
 * Participant rows are the usual path. Portal viewers are also authorized
 * through contact / cookie visibility, and the composer must still work if
 * the user_id bind has not landed yet.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @return bool
 */
function mankai_conv_logged_in_client_may_csrf( $conversation_id, $user_id ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	if ( ! $conversation_id || ! $user_id ) {
		return false;
	}
	if ( function_exists( 'mankai_conv_participant_id_for_wp_user' ) && mankai_conv_participant_id_for_wp_user( $conversation_id, $user_id ) ) {
		return true;
	}
	if ( function_exists( 'mankai_conv_client_visible_conversation_ids' ) ) {
		$ids = array_map( 'absint', (array) mankai_conv_client_visible_conversation_ids() );
		if ( in_array( $conversation_id, $ids, true ) ) {
			return true;
		}
	}
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	$contact_id   = is_array( $conversation ) ? absint( $conversation['contact_id'] ?? 0 ) : 0;
	$user_contact = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	return ( $contact_id > 0 && $user_contact > 0 && $contact_id === $user_contact );
}

/**
 * Hosts this site will treat as first-party for conversation writes.
 *
 * @return string[]
 */
function mankai_conv_trusted_origin_hosts() {
	$hosts = array();
	$urls  = array(
		function_exists( 'home_url' ) ? home_url( '/' ) : '',
		function_exists( 'site_url' ) ? site_url( '/' ) : '',
		function_exists( 'rest_url' ) ? rest_url() : '',
	);
	foreach ( $urls as $url ) {
		$host = function_exists( 'wp_parse_url' ) ? wp_parse_url( (string) $url, PHP_URL_HOST ) : '';
		if ( ! is_string( $host ) || '' === $host ) {
			continue;
		}
		$host    = strtolower( $host );
		$hosts[] = $host;
		if ( 0 === strpos( $host, 'www.' ) ) {
			$hosts[] = substr( $host, 4 );
		} else {
			$hosts[] = 'www.' . $host;
		}
	}
	return array_values( array_unique( array_filter( $hosts ) ) );
}

/**
 * Whether the request looks same-origin.
 *
 * Belt and braces alongside `SameSite=Lax` and the CSRF token: `Sec-Fetch-Site` is
 * unforgeable by page script where supported, and `Origin` covers the rest.
 * Absent both (older clients, some proxies) the CSRF token still stands, so this
 * returns true rather than locking those users out.
 *
 * `Sec-Fetch-Site: cross-site` is not an automatic refusal: www vs apex,
 * home_url vs site_url, and http vs https are often reported that way even
 * when the page and REST share a trusted host. Those still have to present a
 * valid conversation CSRF token.
 *
 * @return bool
 */
function mankai_conv_request_origin_ok() {
	$fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) ) : '';
	if ( in_array( $fetch_site, array( 'same-origin', 'same-site', 'none' ), true ) ) {
		return true;
	}

	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
	$origin = strtolower( trim( $origin ) );
	// Missing or opaque Origin (WebViews, sandboxed iframes, some proxies)
	// is not a refusal. Sec-Fetch-Site: cross-site on www vs apex is common
	// for same-site REST. The conversation CSRF token still has to match.
	if ( '' === $origin || 'null' === $origin ) {
		return true;
	}
	$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
	if ( ! is_string( $origin_host ) || '' === $origin_host ) {
		return true;
	}
	return in_array( strtolower( $origin_host ), mankai_conv_trusted_origin_hosts(), true );
}

/**
 * Start a conversation session for a known participant (no token exchange).
 *
 * Used after identify/merge so the widget and portal keep writing to the
 * live thread instead of a tombstone.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @param int $token_id        Optional issued token id.
 * @return bool
 */
function mankai_conv_start_session_for_participant( $conversation_id, $participant_id, $token_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$conversation    = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! $conversation_id || ! $participant_id || ! is_array( $conversation ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_conv_sign_session' ) || ! function_exists( 'mankai_conv_write_session_cookie' ) ) {
		return false;
	}

	$payload = array(
		'participant_id'  => $participant_id,
		'conversation_id' => $conversation_id,
		'issued_at'       => time(),
		'token_id'        => absint( $token_id ),
		'secret_version'  => (int) ( $conversation['secret_version'] ?? 1 ),
		'csrf'            => function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 16 ) ) : wp_generate_password( 32, false, false ),
	);

	mankai_conv_write_session_cookie( $conversation_id, mankai_conv_sign_session( $payload ), time() + MANKAI_CONV_COOKIE_ABSOLUTE );
	return true;
}

/**
 * After a merge, point cookies at the live conversation.
 *
 * @param int $source_id Tombstone conversation ID.
 * @param int $target_id Live conversation ID.
 * @return void
 */
function mankai_conv_follow_merged_session( $source_id, $target_id ) {
	$source_id = absint( $source_id );
	$target_id = absint( $target_id );
	if ( ! $target_id ) {
		return;
	}
	if ( $source_id && function_exists( 'mankai_conv_end_session' ) ) {
		mankai_conv_end_session( $source_id );
	}

	$pid = 0;
	if ( function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$pid = absint( mankai_conv_claim_client_participant_id( $target_id ) );
	}
	if ( ! $pid && function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( (array) mankai_conv_get_participants( $target_id ) as $row ) {
			if ( is_array( $row ) && 'client' === ( $row['party_type'] ?? '' ) && empty( $row['revoked_at'] ) ) {
				$pid = absint( $row['id'] ?? 0 );
				if ( $pid ) {
					break;
				}
			}
		}
	}
	if ( $pid ) {
		mankai_conv_start_session_for_participant( $target_id, $pid );
	}

	if ( function_exists( 'mankai_conv_public_visitor_payload' ) && function_exists( 'mankai_conv_public_write_visitor_cookie' ) ) {
		$payload = mankai_conv_public_visitor_payload();
		if ( is_array( $payload ) && empty( $payload['unsigned'] ) ) {
			$payload['conversation_id'] = $target_id;
			mankai_conv_public_write_visitor_cookie( $payload );
		}
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conversation_merged', 'mankai_conv_follow_merged_session', 10, 2 );
}

/**
 * Response headers for any surface that renders conversation content.
 *
 * `no-referrer` keeps a token out of the next request's Referer on the one hop
 * before the redirect strips it; `private, no-store` keeps conversation content
 * out of shared caches.
 *
 * @return void
 */
function mankai_conv_send_privacy_headers() {
	if ( headers_sent() ) {
		return;
	}
	header( 'Referrer-Policy: no-referrer' );
	header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Vary: Cookie' );
	header( 'X-Accel-Expires: 0' );
}

/*
-------------------------------------------------------------------------
 * First-party handoff after an email click
 * ----------------------------------------------------------------------
 */

/** How long a one-time Messages handoff ticket remains valid. */
if ( ! defined( 'MANKAI_CONV_HANDOFF_TTL' ) ) {
	$mankai_conv_handoff_minute = defined( 'MINUTE_IN_SECONDS' ) ? (int) MINUTE_IN_SECONDS : 60;
	define( 'MANKAI_CONV_HANDOFF_TTL', 2 * $mankai_conv_handoff_minute );
	unset( $mankai_conv_handoff_minute );
}

/**
 * Transient key for a handoff ticket. The raw ticket is never stored.
 *
 * @param string $ticket Raw ticket.
 * @return string
 */
function mankai_conv_handoff_transient_key( $ticket ) {
	return 'mankai_conv_handoff_' . hash( 'sha256', (string) $ticket );
}

/**
 * Mint a one-time ticket so Messages can start the session on a first-party GET.
 *
 * Email clicks are cross-site. Safari ITP and Chrome often drop a SameSite=Lax
 * cookie set on that first response, so the clean Messages hop bounced guests
 * to wp-login even after a valid token exchange.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @param int $token_id        Token that was just redeemed, or 0.
 * @return string Raw ticket, or empty on failure.
 */
function mankai_conv_handoff_issue( $conversation_id, $participant_id, $token_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	if ( ! $conversation_id || ! $participant_id || ! function_exists( 'set_transient' ) ) {
		return '';
	}

	$secret_version = 0;
	if ( function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $conversation_id );
		if ( ! is_array( $conversation ) ) {
			return '';
		}
		$secret_version = (int) ( $conversation['secret_version'] ?? 0 );
	}

	$ticket = function_exists( 'mankai_conv_generate_verifier' )
		? mankai_conv_generate_verifier()
		: rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

	$ok = set_transient(
		mankai_conv_handoff_transient_key( $ticket ),
		array(
			'conversation_id' => $conversation_id,
			'participant_id'  => $participant_id,
			'token_id'        => absint( $token_id ),
			'secret_version'  => $secret_version,
			'issued_at'       => time(),
		),
		(int) MANKAI_CONV_HANDOFF_TTL
	);

	return $ok ? $ticket : '';
}

/**
 * Read a handoff ticket.
 *
 * @param string $ticket  Raw ticket from the URL.
 * @param bool   $consume Delete it after a successful read.
 * @return array{ok:bool,conversation_id:int,participant_id:int,token_id:int,secret_version:int}|null
 */
function mankai_conv_handoff_read( $ticket, $consume = false ) {
	$ticket = (string) $ticket;
	if ( '' === $ticket || ! function_exists( 'get_transient' ) ) {
		return null;
	}

	$key = mankai_conv_handoff_transient_key( $ticket );
	$raw = get_transient( $key );
	if ( ! is_array( $raw ) ) {
		return null;
	}

	$conversation_id = absint( $raw['conversation_id'] ?? 0 );
	$participant_id  = absint( $raw['participant_id'] ?? 0 );
	if ( ! $conversation_id || ! $participant_id ) {
		return null;
	}

	if ( function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $conversation_id );
		if ( ! is_array( $conversation ) ) {
			return null;
		}
		$want = (int) ( $raw['secret_version'] ?? 0 );
		$have = (int) ( $conversation['secret_version'] ?? 0 );
		if ( $want && $want !== $have ) {
			return null;
		}
	}

	if ( function_exists( 'mankai_conv_get_participant' ) ) {
		$participant = mankai_conv_get_participant( $participant_id );
		if ( ! is_array( $participant )
			|| absint( $participant['conversation_id'] ?? 0 ) !== $conversation_id
			|| ! empty( $participant['revoked_at'] ) ) {
			return null;
		}
	}

	if ( $consume && function_exists( 'delete_transient' ) ) {
		delete_transient( $key );
	}

	return array(
		'ok'              => true,
		'conversation_id' => $conversation_id,
		'participant_id'  => $participant_id,
		'token_id'        => absint( $raw['token_id'] ?? 0 ),
		'secret_version'  => (int) ( $raw['secret_version'] ?? 0 ),
	);
}

/**
 * Raw handoff ticket on this request, if any.
 *
 * @return string
 */
function mankai_conv_handoff_from_request() {
	// A one-time session continuation link, not a form action: reading it changes nothing.
	return mankai_request_get_text( 'cp_conv_handoff' );
}

/**
 * Whether this request carries a still-valid (or just-consumed) handoff ticket.
 *
 * Presence of the query arg is not enough: a forged `cp_conv_handoff` must
 * not skip the login gate.
 *
 * @return bool
 */
function mankai_conv_request_has_handoff() {
	$ticket = mankai_conv_handoff_from_request();
	if ( '' === $ticket ) {
		return false;
	}
	return null !== mankai_conv_handoff_read( $ticket, false );
}

/**
 * Consume a handoff ticket and start the conversation session on this request.
 *
 * Runs before the portal login gate so Messages sees the cookie in $_COOKIE.
 *
 * @return void
 */
function mankai_conv_maybe_consume_handoff() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$ticket = mankai_conv_handoff_from_request();
	if ( '' === $ticket ) {
		return;
	}

	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' )
		&& is_wp_error( mankai_pi_rate_limit( 'conv_handoff', array( mankai_pi_client_ip() ), 20, 600 ) ) ) {
		return;
	}

	$payload = mankai_conv_handoff_read( $ticket, true );
	if ( ! is_array( $payload ) || empty( $payload['ok'] ) ) {
		return;
	}

	if ( function_exists( 'mankai_conv_start_session' ) ) {
		mankai_conv_start_session(
			array(
				'ok'              => true,
				'conversation_id' => $payload['conversation_id'],
				'participant_id'  => $payload['participant_id'],
				'token_id'        => $payload['token_id'],
			)
		);
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'mankai_conv_maybe_consume_handoff', -2 );
}
