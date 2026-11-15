<?php
/**
 * The small cookies the plugin sets for the page's own script: which surface the person is on
 * (mankai_admin_surface, mankai_admin_surface_pref, the portal's surface cookie) and that a logout just
 * happened (mankai_conv_portal_clear).
 *
 * They hold no secret and no identity, and the page's script reads them, so they are not
 * HttpOnly. They are SameSite=Lax (never sent on a cross-site request that is not a plain
 * navigation) and Secure on https. Cookies that carry a session or a grant (the chat visitor,
 * a gallery unlock, a conversation) are HttpOnly and are set where they are made.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets (or, with a past expiry, clears) one display cookie.
 *
 * @param string $name    Cookie name.
 * @param string $value   Cookie value.
 * @param int    $expires Unix time it ends; 0 for the browser session.
 * @param string $path    Cookie path; the site's COOKIEPATH when empty.
 * @param string $domain  Cookie domain; the site's COOKIE_DOMAIN when empty.
 * @return void
 */
function mankai_portal_set_display_cookie( $name, $value, $expires, $path = '', $domain = '' ) {
	if ( headers_sent() ) {
		return;
	}
	setcookie(
		(string) $name,
		(string) $value,
		array(
			'expires'  => (int) $expires,
			'path'     => '' !== (string) $path ? (string) $path : ( defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/' ),
			'domain'   => '' !== (string) $domain ? (string) $domain : ( defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '' ),
			'secure'   => function_exists( 'is_ssl' ) && is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		)
	);
}
