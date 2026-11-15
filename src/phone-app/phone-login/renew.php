<?php
/**
 * Renewing a staff app login (see bootstrap.php).
 *
 * A marked session with fewer than 30 days left gets 90 days again when the
 * person opens a page of the app: the phone app, the CRM's installed-app
 * address, or any CRM page in a browser that runs the CRM as an installed app.
 *
 * The session keeps its token. Its end date is moved in WordPress's session
 * store and the same cookies are sent again with the later date. Nonces are
 * tied to the token, so every page that is already open keeps working.
 *
 * It used to swap the token for a new one. That killed the nonces of every
 * open page (403 on the next save), needed a two-minute grace session for
 * requests in flight, and a patch for the nonces WordPress had already printed.
 * The swap protected nothing more: whoever holds the cookie could renew either
 * way, and WordPress itself keeps one token for the whole life of a login. Log
 * out, a password change and "log out everywhere" end the session as before.
 *
 * A session that was ended elsewhere is not brought back. The one write is
 * made under a lock, right after the session has been read again from the
 * database: if it is gone, or no longer marked, nothing is written and no
 * cookie is sent. (WordPress's session store has no conditional write. What is
 * left is the instant between that read and the store's own write, the same
 * one every WordPress sign-in has.)
 * The store is written only when the session itself is inside its last 30
 * days: about once every 60 days, however often a renewal is asked for. A
 * browser left with an older cookie (the new one never arrived) is only sent
 * the cookie again, for the time the session has left.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When the session being renewed ends, while its cookie is re-sent for this user. Otherwise 0.
 *
 * @param int $user_id User whose login length is being asked for.
 * @return int Unix time, or 0 when no renewal is in progress for that user.
 */
function mankai_portal_pro_phone_login_renewing_until( $user_id ) {
	$renewing = isset( $GLOBALS['mankai_portal_pro_phone_login_renewing'] ) ? $GLOBALS['mankai_portal_pro_phone_login_renewing'] : null;
	if ( ! is_array( $renewing ) || ! isset( $renewing['user'], $renewing['until'] ) ) {
		return 0;
	}

	return ( (int) $renewing['user'] === (int) $user_id ) ? (int) $renewing['until'] : 0;
}

/**
 * Whether this page load is the staff app: the phone app, the address an
 * installed app starts from, or a browser that runs the CRM as an installed app.
 *
 * @return bool
 */
function mankai_portal_pro_phone_login_request_is_app() {
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return true;
	}
	if ( function_exists( 'mankai_admin_portal_is_pwa_locked_request' ) && mankai_admin_portal_is_pwa_locked_request() ) {
		return true;
	}

	return mankai_portal_pro_phone_login_request_has_app_mark();
}

/**
 * Whether the browser is only fetching this page ahead of time (a link the person may open next).
 *
 * @return bool
 */
function mankai_portal_pro_phone_login_request_is_prefetch() {
	foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE' ) as $key ) {
		$purpose = isset( $_SERVER[ $key ] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
		if ( false !== strpos( $purpose, 'prefetch' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Staff user id for a staff app page load that may renew, or 0.
 *
 * @return int
 */
function mankai_portal_pro_phone_login_renew_user() {
	if ( wp_doing_ajax() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
		return 0;
	}

	if ( 'GET' !== mankai_request_method() ) {
		return 0;
	}

	// Only a page the person opens renews: not the offline worker's background fetch, and not a page the browser loads ahead.
	$fetch_mode = isset( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ) : '';
	if ( ( '' !== $fetch_mode && 'navigate' !== $fetch_mode ) || mankai_portal_pro_phone_login_request_is_prefetch() ) {
		return 0;
	}

	$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
	if ( 'admin.php' !== $pagenow ) {
		return 0;
	}

	$page = mankai_request_get_key( 'page' );
	if ( 'mankai' !== $page || headers_sent() ) {
		return 0;
	}

	if ( ! mankai_portal_pro_phone_login_request_is_app() ) {
		return 0;
	}

	$user_id = (int) get_current_user_id();
	if ( 0 >= $user_id || ! user_can( $user_id, 'manage_options' ) ) {
		return 0;
	}

	return $user_id;
}

/**
 * The marked session this request is signed in with, or null.
 *
 * @param int $user_id Staff user id.
 * @return array{token: string, manager: WP_Session_Tokens, cookie_until: int, store_until: int}|null
 */
function mankai_portal_pro_phone_login_renew_session( $user_id ) {
	$cookie = wp_parse_auth_cookie( '', 'logged_in' );
	$token  = '';
	if ( is_array( $cookie ) && isset( $cookie['token'] ) && is_string( $cookie['token'] ) ) {
		$token = $cookie['token'];
	}
	if ( '' === $token || ! is_array( $cookie ) || ! array_key_exists( 'expiration', $cookie ) ) {
		return null;
	}

	$manager = WP_Session_Tokens::get_instance( $user_id );
	$session = $manager->get( $token );
	if ( ! mankai_portal_pro_phone_login_session_is_marked( $session ) ) {
		return null;
	}

	return array(
		'token'        => $token,
		'manager'      => $manager,
		'cookie_until' => (int) $cookie['expiration'],
		'store_until'  => isset( $session['expiration'] ) ? (int) $session['expiration'] : 0,
	);
}

/**
 * Option name for one renewal attempt.
 *
 * @param int    $user_id Staff user id.
 * @param string $token   Session token being renewed.
 * @return string
 */
function mankai_portal_pro_phone_login_renew_lock_name( $user_id, $token ) {
	$hash = substr( hash( 'sha256', (string) $token ), 0, 12 );
	return 'mankai_portal_phone_renew_' . (int) $user_id . '_' . $hash;
}

/**
 * Insert the lock row. 0 means another request already holds that name.
 *
 * @param string $name Option name.
 * @return int Rows inserted.
 */
function mankai_portal_pro_phone_login_lock_insert( $name ) {
	global $wpdb;

	return (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock, same INSERT IGNORE pattern as WP_Upgrader::create_lock().
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
			$name,
			(string) time(),
			'off'
		)
	);
}

/**
 * Timestamp stored on a lock row, or null when the row is gone.
 *
 * @param string $name Option name.
 * @return string|null
 */
function mankai_portal_pro_phone_login_lock_stamp( $name ) {
	global $wpdb;

	$stamp = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock, same INSERT IGNORE pattern as WP_Upgrader::create_lock().
		$wpdb->prepare(
			"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
			$name
		)
	);

	return is_string( $stamp ) ? $stamp : null;
}

/**
 * Delete a lock row this request held.
 *
 * @param string $name Option name.
 * @return void
 */
function mankai_portal_pro_phone_login_lock_delete( $name ) {
	global $wpdb;

	if ( '' === (string) $name ) {
		return;
	}

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock, same INSERT IGNORE pattern as WP_Upgrader::create_lock().
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name = %s",
			$name
		)
	);
}

/**
 * Take the per-session renewal lock, or return an empty string.
 *
 * A row younger than five minutes belongs to a request that is still
 * working. An older row is a crashed request: it is deleted and taken once.
 *
 * @param int    $user_id Staff user id.
 * @param string $token   Session token being renewed.
 * @return string Lock name when this request holds it, otherwise empty.
 */
function mankai_portal_pro_phone_login_acquire_renew_lock( $user_id, $token ) {
	$name = mankai_portal_pro_phone_login_renew_lock_name( $user_id, $token );
	if ( mankai_portal_pro_phone_login_lock_insert( $name ) > 0 ) {
		return $name;
	}

	$stamp = mankai_portal_pro_phone_login_lock_stamp( $name );
	$fresh = is_numeric( $stamp ) && ( (int) $stamp > ( time() - 300 ) );
	if ( $fresh ) {
		return '';
	}

	mankai_portal_pro_phone_login_lock_delete( $name );
	if ( mankai_portal_pro_phone_login_lock_insert( $name ) > 0 ) {
		return $name;
	}

	return '';
}

/**
 * Give a session that is close to its end its full length again, in WordPress's session store.
 *
 * One request at a time, under the lock. Auth already loaded this user's
 * sessions into the request's cache, so that copy is dropped and the session
 * is read again from the database right before the write. A session that was
 * ended since (Log out, "log out everywhere"), or that lost its mark, is left
 * alone: writing it would bring it back. A session another request has just
 * renewed is not written twice.
 *
 * @param int               $user_id Staff user id.
 * @param string            $token   Session token this request arrived with.
 * @param WP_Session_Tokens $manager Session store for this user.
 * @param int               $now     Unix time now.
 * @return int Unix time the session now ends, or 0 when no cookie may be sent.
 */
function mankai_portal_pro_phone_login_extend_session( $user_id, $token, $manager, $now ) {
	$lock = mankai_portal_pro_phone_login_acquire_renew_lock( $user_id, $token );
	if ( '' === $lock ) {
		return 0;
	}

	wp_cache_delete( $user_id, 'user_meta' );
	$session = $manager->get( (string) $token );
	if ( ! mankai_portal_pro_phone_login_session_is_marked( $session ) ) {
		mankai_portal_pro_phone_login_lock_delete( $lock );
		return 0;
	}

	$until = isset( $session['expiration'] ) ? (int) $session['expiration'] : 0;
	if ( mankai_portal_pro_phone_login_should_renew( $until, $now ) ) {
		$until                 = (int) $now + mankai_portal_pro_phone_login_length();
		$session['expiration'] = $until;
		$manager->update( (string) $token, $session );
	}
	mankai_portal_pro_phone_login_lock_delete( $lock );

	return $until;
}

/**
 * Send this session's cookies again, ending when the session does.
 *
 * WordPress builds them for the token it is given and stores no new session.
 * The login length filter (mankai_portal_pro_phone_login_expiration()) answers
 * with the time left until $until while this runs.
 *
 * @param int    $user_id Staff user id.
 * @param string $token   Session token this request arrived with.
 * @param int    $until   Unix time the cookies end.
 * @return void
 */
function mankai_portal_pro_phone_login_send_cookie( $user_id, $token, $until ) {
	if ( headers_sent() ) {
		return;
	}

	$GLOBALS['mankai_portal_pro_phone_login_renewing'] = array(
		'user'  => (int) $user_id,
		'until' => (int) $until,
	);
	try {
		wp_set_auth_cookie( $user_id, true, is_ssl(), (string) $token );
	} finally {
		unset( $GLOBALS['mankai_portal_pro_phone_login_renewing'] );
	}
}

/**
 * Renew a staff app login that is close to its end.
 *
 * Reads the session this request is signed in with. When the session itself
 * has fewer than 30 days left, it is given 90 again (one write, see
 * mankai_portal_pro_phone_login_extend_session()). When only the browser's cookie
 * is that old, nothing is written. Either way the cookies are sent again for
 * the same token, never for longer than the session lasts.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_maybe_renew() {
	$user_id = mankai_portal_pro_phone_login_renew_user();
	if ( 0 >= $user_id ) {
		return;
	}

	$current = mankai_portal_pro_phone_login_renew_session( $user_id );
	if ( ! is_array( $current ) ) {
		return;
	}

	$now   = time();
	$until = $current['store_until'];
	if ( mankai_portal_pro_phone_login_should_renew( $until, $now ) ) {
		$until = mankai_portal_pro_phone_login_extend_session( $user_id, $current['token'], $current['manager'], $now );
		if ( 0 >= $until ) {
			return;
		}
	} elseif ( ! mankai_portal_pro_phone_login_should_renew( $current['cookie_until'], $now ) ) {
		return;
	}

	mankai_portal_pro_phone_login_send_cookie( $user_id, $current['token'], min( $until, $now + mankai_portal_pro_phone_login_length() ) );
}
