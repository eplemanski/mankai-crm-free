<?php
/**
 * Password reset with the custom login address (e.g. /access/) on: the whole reset runs on wp-login.php.
 *
 * WordPress keeps the reset key in a cookie scoped to the path the email's link opened, and needs it
 * back when the new password is posted. Run on the custom address, the reset failed two ways: the
 * form posted to wp-login.php (where the sign-in POST goes, see mankai_portal_login_slug_filter_site_url()
 * in domain.php), so the browser left the cookie behind; and a host page cache that strips Set-Cookie
 * from the custom address (domain.php's TEST COOKIE RESILIENCE) never let the cookie reach the
 * browser. Either way WordPress called the link invalid and the client's new password was never
 * saved. wp-login.php is on every such cache's pass-through list, so the reset's link, form and
 * cookie all stay there; reset links already sent to the custom address are passed on to it.
 *
 * WordPress then sends a dead link to the lost-password screen with ?error=invalidkey (or
 * expiredkey), but its front-end request parsing drops an `error` query arg, so on the custom
 * address that screen showed no error at all: mankai_portal_login_slug_restore_reset_error() puts it back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a wp-login.php URL is part of the password reset (action=rp or resetpass), which stays on
 * wp-login.php.
 *
 * @param string $url Absolute wp-login.php URL.
 * @return bool
 */
function mankai_portal_login_is_reset_form_url( $url ) {
	parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $args );
	return isset( $args['action'] ) && in_array( $args['action'], array( 'rp', 'resetpass' ), true );
}

/**
 * Whether this request is part of the password reset, which mankai_portal_login_slug_redirect() lets
 * through at wp-login.php. The reset key itself guards it.
 *
 * @return bool
 */
function mankai_portal_login_is_reset_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only routes the request; wp-login.php checks the reset key.
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
	return in_array( $action, array( 'rp', 'resetpass' ), true );
}

add_action( 'parse_request', 'mankai_portal_login_slug_pass_reset_on', 8 );
/**
 * A reset link that opened the custom address (sent before the reset moved to wp-login.php) goes on
 * to wp-login.php with the same query, before WordPress sets its cookie on the wrong path.
 *
 * @param WP $wp The request.
 * @return void
 */
function mankai_portal_login_slug_pass_reset_on( $wp ) {
	$slug = mankai_portal_login_slug_active();
	if ( '' === $slug || trim( (string) ( $wp->request ?? '' ), '/' ) !== $slug || ! mankai_portal_login_is_reset_request() || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$query = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the query is passed on as is; site_url() builds the address.
	wp_safe_redirect( site_url( 'wp-login.php?' . $query, 'login' ) );
	exit;
}

add_action( 'parse_request', 'mankai_portal_login_slug_restore_reset_error', 9 );
/**
 * On the custom address, put back the "link is invalid" or "link has expired" error that
 * WP::parse_request() removed from $_GET, so wp-login.php's lost-password screen shows it. Runs just
 * before mankai_portal_login_slug_serve() loads wp-login.php.
 *
 * @param WP $wp The request.
 * @return void
 */
function mankai_portal_login_slug_restore_reset_error( $wp ) {
	$slug = mankai_portal_login_slug_active();
	if ( '' === $slug || trim( (string) ( $wp->request ?? '' ), '/' ) !== $slug || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	parse_str( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY ), $args ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared to two literals below.
	$error = isset( $args['error'] ) ? (string) $args['error'] : '';
	if ( in_array( $error, array( 'invalidkey', 'expiredkey' ), true ) ) {
		$_GET['error'] = $error;
	}
}
