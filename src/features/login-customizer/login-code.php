<?php
/**
 * Sign-in codes: a client signs in with a six-digit code emailed to them instead of a password.
 *
 * A code is kept only as a keyed hash in the client's user meta. It works for 15 minutes, once, and
 * dies after five wrong tries; asking for codes and trying them are rate-limited per email and per IP
 * (mankai_pi_rate_limit()). Staff accounts never get one: a code is only as strong as the inbox it goes
 * to, and an inbox should not open the CRM. Whether or not an email has an account, the visitor sees
 * the same reply, and the email itself goes out after the reply. The session cookie is set on a
 * wp-login.php POST, like a password's, so it survives page caches that strip cookies from the custom
 * login address. The screens are in login-code-screen.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_LOGIN_CODE_TTL' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_CODE_TTL', 15 * MINUTE_IN_SECONDS );
}

if ( ! defined( 'MANKAI_PORTAL_LOGIN_CODE_TRIES' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_CODE_TRIES', 5 );
}

/**
 * Whether clients can sign in with an emailed code (Settings > Login page; on unless switched off).
 *
 * @return bool
 */
function mankai_portal_login_codes_enabled() {
	$cfg = mankai_portal_login_get_settings();
	$on  = ! array_key_exists( 'email_codes', $cfg ) || ! empty( $cfg['email_codes'] );
	/**
	 * Filters whether clients can sign in with an emailed code.
	 *
	 * @param bool $on Whether sign-in codes are on.
	 */
	return (bool) apply_filters( 'mankai_portal_login_codes_enabled', $on );
}

/**
 * The client account a code may open for this email, or null. Staff accounts (anyone who can edit
 * posts or manage the site) never qualify.
 *
 * @param string $email Email address as typed.
 * @return WP_User|null
 */
function mankai_portal_login_code_user( $email ) {
	$email = sanitize_email( (string) $email );
	if ( ! is_email( $email ) ) {
		return null;
	}
	$user = get_user_by( 'email', $email );
	if ( ! $user instanceof WP_User ) {
		return null;
	}
	$allowed = ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' );
	/**
	 * Filters whether this account can sign in with an emailed code.
	 *
	 * @param bool    $allowed Whether it can (false for staff accounts).
	 * @param WP_User $user    The account.
	 */
	return apply_filters( 'mankai_portal_login_code_user_allowed', $allowed, $user ) ? $user : null;
}

/**
 * The keyed hash a code is kept as.
 *
 * @param string $selector The code's random selector.
 * @param string $code     Six digits.
 * @return string
 */
function mankai_portal_login_code_hash( $selector, $code ) {
	return hash_hmac( 'sha256', $selector . '|' . $code, wp_salt( 'auth' ) );
}

/**
 * Issue a new code for a client, replacing any earlier one. The code is returned once, for the email,
 * and never stored.
 *
 * @param WP_User $user The client.
 * @return array{code:string,selector:string}
 */
function mankai_portal_login_code_issue( WP_User $user ) {
	$code     = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	$selector = bin2hex( random_bytes( 16 ) );
	update_user_meta(
		$user->ID,
		'mankai_login_code',
		array(
			'hash'    => mankai_portal_login_code_hash( $selector, $code ),
			'expires' => time() + MANKAI_PORTAL_LOGIN_CODE_TTL,
			'tries'   => 0,
		)
	);
	update_user_meta( $user->ID, 'mankai_login_code_selector', $selector );
	return array(
		'code'     => $code,
		'selector' => $selector,
	);
}

/**
 * Forget a client's code.
 *
 * @param int $user_id The client.
 * @return void
 */
function mankai_portal_login_code_clear( $user_id ) {
	delete_user_meta( $user_id, 'mankai_login_code' );
	delete_user_meta( $user_id, 'mankai_login_code_selector' );
}

/**
 * Check a code against the client's. A right code is used up; a wrong one counts a try, and the last
 * allowed wrong try, like an expired code, clears it.
 *
 * @param WP_User $user The client.
 * @param string  $code What they typed.
 * @return bool
 */
function mankai_portal_login_code_check( WP_User $user, $code ) {
	$code     = preg_replace( '/\D/', '', (string) $code );
	$record   = get_user_meta( $user->ID, 'mankai_login_code', true );
	$selector = (string) get_user_meta( $user->ID, 'mankai_login_code_selector', true );
	if ( ! is_array( $record ) || empty( $record['hash'] ) || '' === $selector ) {
		return false;
	}
	if ( (int) ( $record['expires'] ?? 0 ) < time() ) {
		mankai_portal_login_code_clear( $user->ID );
		return false;
	}
	if ( 6 === strlen( $code ) && hash_equals( (string) $record['hash'], mankai_portal_login_code_hash( $selector, $code ) ) ) {
		mankai_portal_login_code_clear( $user->ID );
		return true;
	}
	$record['tries'] = (int) ( $record['tries'] ?? 0 ) + 1;
	if ( $record['tries'] >= MANKAI_PORTAL_LOGIN_CODE_TRIES ) {
		mankai_portal_login_code_clear( $user->ID );
	} else {
		update_user_meta( $user->ID, 'mankai_login_code', $record );
	}
	return false;
}

/**
 * The client a sign-in link's selector belongs to while its code is live, or null.
 *
 * @param string $selector 32 hex characters.
 * @return WP_User|null
 */
function mankai_portal_login_code_user_by_selector( $selector ) {
	$selector = strtolower( (string) $selector );
	if ( ! preg_match( '/^[0-9a-f]{32}$/', $selector ) ) {
		return null;
	}
	$users = get_users(
		array(
			'meta_key'   => 'mankai_login_code_selector', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only clients with a code waiting have this key.
			'meta_value' => $selector, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'number'     => 1,
		)
	);
	$user  = $users ? $users[0] : null;
	if ( ! $user instanceof WP_User ) {
		return null;
	}
	$record = get_user_meta( $user->ID, 'mankai_login_code', true );
	if ( ! is_array( $record ) || (int) ( $record['expires'] ?? 0 ) < time() ) {
		return null;
	}
	return mankai_portal_login_code_user( $user->user_email );
}

/**
 * Spend one unit of a sign-in code budget, for this email and for the visitor's IP: five codes an hour
 * per email (twenty per IP), ten tries an hour and twenty a day per email (thirty an hour per IP). The
 * daily cap is what bounds a patient guesser: twenty guesses a day at a million codes.
 *
 * @param string $what  'send' or 'try'.
 * @param string $email Email address as typed.
 * @return bool Whether it is allowed.
 */
function mankai_portal_login_code_budget( $what, $email ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) ) {
		return true;
	}
	$send   = 'send' === $what;
	$email  = strtolower( sanitize_email( (string) $email ) );
	$ip     = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	$action = $send ? 'login_code_send' : 'login_code_try';
	if ( is_wp_error( mankai_pi_rate_limit( $action . '_email', array( $email ), $send ? 5 : 10, HOUR_IN_SECONDS ) ) ) {
		return false;
	}
	if ( ! $send && is_wp_error( mankai_pi_rate_limit( $action . '_email_day', array( $email ), 20, DAY_IN_SECONDS ) ) ) {
		return false;
	}
	return ! is_wp_error( mankai_pi_rate_limit( $action . '_ip', array( $ip ), $send ? 20 : 30, HOUR_IN_SECONDS ) );
}

/**
 * Email a fresh code to this address when it belongs to a client account. It says nothing about
 * whether it did, and the email goes out after the page is sent, so neither the reply nor its timing
 * tells anyone which addresses have accounts.
 *
 * @param string $email       Email address as typed.
 * @param string $redirect_to Where the client was headed, kept in the email's sign-in link.
 * @return void
 */
function mankai_portal_login_code_send( $email, $redirect_to = '' ) {
	$user = mankai_portal_login_code_user( $email );
	if ( $user ) {
		mankai_portal_login_code_deliver( $user, $redirect_to );
	}
}

/**
 * Issue a code for a client and email it after the page is sent.
 *
 * @param WP_User $user        The client.
 * @param string  $redirect_to Where the client was headed, kept in the email's sign-in link.
 * @param array   $copy        Words to use in place of the sign-in email's (see mankai_portal_login_code_mail()).
 * @return string The code's selector, which names it in the sign-in link and in mankai_portal_login_code_verified.
 */
function mankai_portal_login_code_deliver( WP_User $user, $redirect_to = '', array $copy = array() ) {
	$issued = mankai_portal_login_code_issue( $user );
	$link   = add_query_arg(
		array(
			'action'  => 'cp-code',
			'cp_link' => $issued['selector'] . '-' . $issued['code'],
		),
		wp_login_url( $redirect_to )
	);
	$to     = $user->user_email;
	$code   = $issued['code'];
	add_action(
		'shutdown',
		static function () use ( $to, $code, $link, $copy ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			} elseif ( function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
			}
			mankai_portal_login_code_mail( $to, $code, $link, $copy );
		},
		20
	);
	return $issued['selector'];
}

/**
 * The sign-in code email, in the studio's email card and from the studio's sender, as WordPress's own
 * account emails are (mankai-crm-email-events.php). The code stays out of the subject: subjects are
 * kept in the delivery log, bodies never are, and a failed send is not queued for a retry (that would
 * store the body).
 *
 * @param string $to   Recipient.
 * @param string $code Six digits.
 * @param string $link Sign-in link (opens the code screen with the code filled in).
 * @param array  $copy Plain text to use in place of the sign-in email's: subject, intro (the line above the
 *                     code), expiry (the line below it), note (the last line) and cta_label (the button).
 * @return bool
 */
function mankai_portal_login_code_mail( $to, $code, $link, array $copy = array() ) {
	// Plain text for the subject: a studio without a brand name falls back to the site title, which
	// get_bloginfo() returns HTML-escaped ("Wildflower &amp; Pine").
	$studio = wp_specialchars_decode( function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : (string) get_bloginfo( 'name' ), ENT_QUOTES );
	/* translators: %s: studio name. */
	$subject = isset( $copy['subject'] ) ? (string) $copy['subject'] : sprintf( __( 'Your sign-in code for %s', 'mankai-crm' ), $studio );
	$intro   = isset( $copy['intro'] )
		? (string) $copy['intro']
		/* translators: %s: studio name. */
		: sprintf( __( 'Here is your code to sign in to %s:', 'mankai-crm' ), $studio );
	$expiry  = isset( $copy['expiry'] ) ? (string) $copy['expiry'] : __( 'It works once, for the next 15 minutes. Or use the button to sign in without typing it.', 'mankai-crm' );
	$note    = isset( $copy['note'] ) ? (string) $copy['note'] : __( 'If you didn’t ask for this, you can ignore this email. Nobody can sign in without the code.', 'mankai-crm' );
	$cta     = isset( $copy['cta_label'] ) ? (string) $copy['cta_label'] : __( 'Sign in', 'mankai-crm' );
	$body    = '<p>' . esc_html( $intro ) . '</p>';
	$body   .= '<p style="margin:18px 0;font-size:32px;font-weight:700;letter-spacing:8px;color:#0a0a0a;">' . esc_html( substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ) ) . '</p>';
	$body   .= '<p>' . esc_html( $expiry ) . '</p>';
	$body   .= '<p style="color:#737373;font-size:13px;">' . esc_html( $note ) . '</p>';
	$card    = function_exists( 'mankai_portal_email_wrap_fragment' )
		? mankai_portal_email_wrap_fragment(
			$body,
			array(
				'subject'   => $subject,
				'cta_label' => $cta,
				'cta_url'   => $link,
				'event_key' => 'login_code',
			)
		)
		: '';
	$html    = is_string( $card ) && '' !== trim( $card ) ? $card : $body . '<p><a href="' . esc_url( $link ) . '">' . esc_html( $cta ) . '</a></p>';
	$headers = function_exists( 'mankai_portal_wp_email_events_build_headers' )
		? mankai_portal_wp_email_events_build_headers( true )
		: array( 'Content-Type: text/html; charset=UTF-8' );
	$args    = array(
		'event_key'    => 'login_code',
		'context_type' => 'user',
		'retry'        => false,
		'headers'      => $headers,
		// Named after the studio, not "WordPress", when the studio's sender has no address and mankai_mail() uses its own.
		'from_name'    => $studio,
	);
	return function_exists( 'mankai_mail' )
		? mankai_mail( $to, $subject, $html, $args )
		: wp_mail( $to, $subject, $html, $headers );
}

/**
 * Sign the client in on this request: what wp_signon() does once its checks pass, the session cookie
 * and the wp_login action. The checks are the code's own. WordPress's password checks are not run:
 * plugins hooked there (a CAPTCHA on the password form, a password policy) would refuse a sign-in
 * that has no password and no CAPTCHA, which is every code sign-in. Plugins that act on wp_login
 * (a two-factor prompt, an activity log) still do; mankai_portal_login_code_user_allowed can refuse an
 * account before a code is sent.
 *
 * @param WP_User $user     The client whose code checked out.
 * @param bool    $remember Keep them signed in.
 * @return WP_User|WP_Error
 */
function mankai_portal_login_code_sign_in( WP_User $user, $remember ) {
	if ( ( is_multisite() && ! empty( $user->spam ) ) || mankai_portal_user_is_unconfirmed_placeholder( $user ) ) {
		return new WP_Error( 'cp_code_spam', __( 'This account can’t sign in.', 'mankai-crm' ) );
	}
	$remember = (bool) $remember;
	/** This filter is documented in wp-includes/user.php */
	$secure = (bool) apply_filters(
		'secure_signon_cookie', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as its password sign-in applies it.
		is_ssl(),
		array(
			'user_login'    => $user->user_login,
			'user_password' => '',
			'remember'      => $remember,
		)
	);
	wp_set_auth_cookie( $user->ID, $remember, $secure );
	wp_set_current_user( $user->ID );
	/** This action is documented in wp-includes/user.php */
	do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own action, fired as its password sign-in fires it.
	return $user;
}

add_action( 'wp_login', 'mankai_portal_login_code_clear_on_sign_in', 10, 2 );
/**
 * Any sign-in (a password or a code) ends the codes still waiting for that account.
 *
 * @param string  $user_login The account's login name.
 * @param WP_User $user       The account.
 * @return void
 */
function mankai_portal_login_code_clear_on_sign_in( $user_login, $user ) {
	if ( $user instanceof WP_User && '' !== get_user_meta( $user->ID, 'mankai_login_code', true ) ) {
		mankai_portal_login_code_clear( $user->ID );
	}
}
