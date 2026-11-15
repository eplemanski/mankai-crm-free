<?php
/**
 * Sign-in guards: failed-login lockout, a lost-password form that does not say which accounts
 * exist, and login slugs that cannot take over a WordPress or portal address.
 *
 * Lockout: five failed sign-ins from one IP within 15 minutes block further attempts from that IP
 * for the rest of the window. It counts per IP only, so nobody can lock the owner out of their own
 * account by guessing at their username from elsewhere. A successful sign-in or password reset clears
 * the count.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_LOGIN_MAX_FAILURES' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_MAX_FAILURES', 5 );
}
if ( ! defined( 'MANKAI_PORTAL_LOGIN_LOCKOUT_SECONDS' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_LOCKOUT_SECONDS', 15 * 60 );
}

/**
 * Transient key holding the failed sign-in count for the current visitor's IP.
 *
 * @return string '' when the IP is unknown (nothing is counted then).
 */
function mankai_portal_login_failure_key() {
	if ( function_exists( 'mankai_pi_client_ip' ) ) {
		$ip = (string) mankai_pi_client_ip();
	} else {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
	}
	return '' === $ip ? '' : 'mankai_login_fail_' . md5( $ip );
}

/**
 * Counts one failed sign-in for the current IP. The window starts at the first failure and does not
 * move with later ones.
 *
 * @return void
 */
function mankai_portal_login_record_failure() {
	$key = mankai_portal_login_failure_key();
	if ( '' === $key ) {
		return;
	}
	$now   = time();
	$state = get_transient( $key );
	if ( ! is_array( $state ) || (int) ( $state['until'] ?? 0 ) <= $now ) {
		$state = array(
			'count' => 0,
			'until' => $now + MANKAI_PORTAL_LOGIN_LOCKOUT_SECONDS,
		);
	}
	++$state['count'];
	set_transient( $key, $state, max( 1, (int) $state['until'] - $now ) );
}
add_action( 'wp_login_failed', 'mankai_portal_login_record_failure' );

/**
 * Whether the current IP has used up its failed sign-ins for this window.
 *
 * @return bool
 */
function mankai_portal_login_is_locked_out() {
	$key = mankai_portal_login_failure_key();
	if ( '' === $key ) {
		return false;
	}
	$state = get_transient( $key );
	return is_array( $state )
		&& (int) ( $state['until'] ?? 0 ) > time()
		&& (int) ( $state['count'] ?? 0 ) >= MANKAI_PORTAL_LOGIN_MAX_FAILURES;
}

/**
 * Refuses a sign-in attempt while the IP is locked out, before the password is checked.
 *
 * @param WP_User|WP_Error|null $user     Result so far.
 * @param string                $username Submitted username or email.
 * @return WP_User|WP_Error|null
 */
function mankai_portal_login_block_locked_out( $user, $username ) {
	if ( '' === trim( (string) $username ) || ! mankai_portal_login_is_locked_out() ) {
		return $user;
	}
	$codes = function_exists( 'mankai_portal_login_codes_enabled' ) && mankai_portal_login_codes_enabled();
	return new WP_Error(
		'cp_login_locked',
		$codes
			? __( 'Too many failed sign-in attempts. Please wait 15 minutes, reset your password, or use “Email me a sign-in code”.', 'mankai-crm' )
			: __( 'Too many failed sign-in attempts. Please wait 15 minutes or reset your password.', 'mankai-crm' )
	);
}
add_filter( 'authenticate', 'mankai_portal_login_block_locked_out', 99, 2 );

/**
 * Clears the failed sign-in count after a successful sign-in, and after a password reset: a client who
 * was locked out and set a new password was otherwise refused with it for the rest of the 15 minutes.
 *
 * @return void
 */
function mankai_portal_login_clear_failures() {
	$key = mankai_portal_login_failure_key();
	if ( '' !== $key ) {
		delete_transient( $key );
	}
}
add_action( 'wp_login', 'mankai_portal_login_clear_failures' );
add_action( 'after_password_reset', 'mankai_portal_login_clear_failures' );

/**
 * On the sign-in screen's lost-password form, an unknown username or email gets the same "check
 * your email" page as a real one, so the form cannot be used to find out who has an account.
 *
 * Runs on `lostpassword_post`, after WordPress has looked the account up and before it reports
 * "There is no account with that username or email address".
 *
 * @param WP_Error      $errors    Errors so far.
 * @param WP_User|false $user_data Account found, or false.
 * @return void Redirects and exits for an unknown account; otherwise does nothing.
 */
function mankai_portal_login_hide_unknown_account( $errors, $user_data ) {
	if ( $user_data || ! did_action( 'login_init' ) || ! is_wp_error( $errors ) ) {
		return;
	}
	$codes = $errors->get_error_codes();
	if ( array() !== array_diff( $codes, array( 'invalid_email' ) ) ) {
		return; // An empty field or another plugin's error is shown as usual.
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- mirrors wp-login.php's own redirect_to; wp_safe_redirect() limits it to this site.
	$redirect = ! empty( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : add_query_arg( 'checkemail', 'confirm', wp_login_url() );
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'lostpassword_post', 'mankai_portal_login_hide_unknown_account', 10, 2 );

/**
 * Whether a login slug would shadow a WordPress, portal or page address.
 *
 * @param string $slug Sanitized slug.
 * @return bool
 */
function mankai_portal_login_slug_is_reserved( $slug ) {
	$slug     = (string) $slug;
	$reserved = array( 'wp-admin', 'wp-login', 'wp-login-php', 'wp-json', 'wp-content', 'wp-includes', 'wp-cron', 'xmlrpc', 'admin', 'login', 'dashboard', 'feed', 'mkportal' );
	// A published page at the same address would be hidden behind the login screen.
	return in_array( $slug, $reserved, true ) || mankai_portal_login_slug_is_taken( $slug ) || ( function_exists( 'get_page_by_path' ) && null !== get_page_by_path( $slug ) );
}

/**
 * Whether a login slug would break signing in: WordPress answers its own folders and the REST API
 * before the login address, and the login address would hide the client portal or the booking page,
 * so a client who signed in was sent back to the login form.
 *
 * @param string      $slug    Sanitized slug.
 * @param string|null $portal  Client portal address to compare with; null for the saved one.
 * @param string|null $booking Booking page address to compare with; null for the saved one.
 * @return bool
 */
function mankai_portal_login_slug_is_taken( $slug, $portal = null, $booking = null ) {
	if ( null === $portal ) {
		$portal = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : '';
	}
	if ( null === $booking ) {
		$booking = function_exists( 'mankai_fb_get_booking_base_slug' ) ? mankai_fb_get_booking_base_slug() : '';
	}
	$taken = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', (string) $portal, (string) $booking );
	return '' !== (string) $slug && in_array( (string) $slug, $taken, true );
}

/**
 * The login slug as it is served: '' (the standard wp-login.php) when it would break signing in, or
 * when MANKAI_PORTAL_LOGIN_SLUG_OFF is set in wp-config.php, the way back in if the login address ever
 * stops answering.
 *
 * @param string $slug Saved, sanitized slug.
 * @return string
 */
function mankai_portal_login_slug_usable( $slug ) {
	if ( defined( 'MANKAI_PORTAL_LOGIN_SLUG_OFF' ) && MANKAI_PORTAL_LOGIN_SLUG_OFF ) {
		return '';
	}
	return mankai_portal_login_slug_is_taken( $slug ) ? '' : (string) $slug;
}

/**
 * The login slug a settings screen saves: blank stays blank (the standard login); one that would
 * break signing in keeps the slug saved before, or 'access'.
 *
 * @param string $raw      Submitted slug.
 * @param string $previous Slug saved before.
 * @param string $portal   Client portal address being saved alongside.
 * @param string $booking  Booking page address being saved alongside.
 * @return string
 */
function mankai_portal_login_save_slug( $raw, $previous, $portal, $booking ) {
	$slug = sanitize_title( (string) $raw );
	if ( '' === $slug || ! mankai_portal_login_slug_is_taken( $slug, $portal, $booking ) ) {
		return $slug;
	}
	$previous = sanitize_title( (string) $previous );
	if ( '' !== $previous && ! mankai_portal_login_slug_is_taken( $previous, $portal, $booking ) ) {
		return $previous;
	}
	return mankai_portal_login_slug_is_taken( 'access', $portal, $booking ) ? '' : 'access';
}

/**
 * The login slug as it may be saved: sanitized, and 'access' when empty or reserved.
 *
 * @param string $raw Submitted slug.
 * @return string
 */
function mankai_portal_login_clean_slug( $raw ) {
	$slug = sanitize_title( (string) $raw );
	return ( '' === $slug || mankai_portal_login_slug_is_reserved( $slug ) ) ? 'access' : $slug;
}

add_filter( 'recovery_mode_begin_url', 'mankai_portal_login_recovery_link_on_wp_login', 10, 3 );
/**
 * The link in WordPress's "your site has a technical issue" email opens recovery mode only on
 * wp-login.php (WP_Recovery_Mode_Link_Service::handle_begin_link() checks $pagenow before plugins
 * load). Built from wp_login_url(), it pointed at the custom login address, which just showed the
 * sign-in form, so the owner could not get past the broken plugin. It keeps wp-login.php.
 *
 * @param string $url   Link WordPress built.
 * @param string $token Recovery mode token.
 * @param string $key   Recovery mode key.
 * @return string
 */
function mankai_portal_login_recovery_link_on_wp_login( $url, $token, $key ) {
	if ( '' === mankai_portal_login_slug_active() ) {
		return $url;
	}
	$args = array(
		'action'   => 'enter_recovery_mode',
		'rm_token' => $token,
		'rm_key'   => $key,
	);
	// site_url() with no path is not a wp-login.php URL, so the login address filter leaves it alone.
	return add_query_arg( $args, trailingslashit( site_url() ) . 'wp-login.php' );
}
