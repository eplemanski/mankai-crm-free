<?php
/**
 * Someone already signed in who opens the sign-in screen (a "Client login" menu link, a bookmarked
 * login address, a sign-in link in an email) goes on to where signing in would take them, instead of
 * being shown the form again as if they were signed out.
 *
 * WordPress shows the form because it only looks at the auth cookie there, which browsers send to
 * wp-admin alone. Clients read the form as "it keeps asking me to log in".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'login_init', 'mankai_portal_login_send_signed_in_on', 5 );
/**
 * On a plain visit to the sign-in screen by someone signed in, send them where login_redirect sends a
 * fresh sign-in: clients to their portal, staff to the CRM. Not for a re-authentication (reauth=1,
 * WordPress asking again), the session-expired pop-up (interim-login), or any other screen.
 *
 * @return void
 */
function mankai_portal_login_send_signed_in_on() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a literal.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a plain visit to the sign-in screen; nothing is changed.
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : 'login';
	if ( 'GET' !== $method || 'login' !== $action || ! empty( $_REQUEST['reauth'] ) || ! empty( $_REQUEST['interim-login'] ) || ! is_user_logged_in() ) {
		return;
	}
	$requested = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	/** This filter is documented in wp-login.php */
	$to = apply_filters( 'login_redirect', '' !== $requested ? $requested : admin_url(), $requested, wp_get_current_user() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as wp-login.php applies it after a sign-in.
	wp_safe_redirect( $to );
	exit;
}
