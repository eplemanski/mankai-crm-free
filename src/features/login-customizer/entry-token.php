<?php
/**
 * The entry token: what lets a sign-in POST through at wp-login.php while the custom login address is on.
 *
 * The redirect in mankai_portal_login_slug_redirect() (domain.php) bounces direct wp-login.php traffic to the
 * custom address, except a POST carrying this token, which the site's own forms put on their action URL
 * and in a hidden field. It is not CSRF protection (there is no session yet to protect): it keeps blind credential-stuffing
 * POSTs at wp-login.php away from the password check, because a bot has to fetch the login page first to
 * learn it (old audit A6-12).
 *
 * It is the same for every visitor and works for 3.5 to 7 days. It used to be a WordPress nonce, which
 * works for 12 to 24 hours and mixes in the visitor's session: a login page left open overnight or kept by
 * a page cache, and a sign-in after an expired session (reauth=1, whose cookies are cleared between the
 * form and the POST), were bounced, and what the client typed was dropped without a word. A POST whose
 * token has run out now lands on the sign-in screen with a note to try again.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_LOGIN_ENTRY_ARG' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_ENTRY_ARG', 'cp_login_entry' );
}

if ( ! defined( 'MANKAI_PORTAL_LOGIN_ENTRY_LIFE' ) ) {
	define( 'MANKAI_PORTAL_LOGIN_ENTRY_LIFE', 7 * DAY_IN_SECONDS );
}

/**
 * The entry token for a tick. A tick is half the token's life, and the previous tick's token is still
 * accepted.
 *
 * @param int|null $tick Tick; null for the current one.
 * @return string Token, or '' before WordPress can hash.
 */
function mankai_portal_login_entry_token( $tick = null ) {
	if ( ! function_exists( 'wp_hash' ) ) {
		return '';
	}
	$tick = null === $tick ? mankai_portal_login_entry_tick() : (int) $tick;
	return substr( wp_hash( $tick . '|cp_portal_login_entry', 'nonce' ), -12, 10 );
}

/**
 * The current entry-token tick.
 *
 * @return int
 */
function mankai_portal_login_entry_tick() {
	return (int) ceil( time() / ( MANKAI_PORTAL_LOGIN_ENTRY_LIFE / 2 ) );
}

/**
 * The credential POST target: wp-login.php, carrying the entry token.
 *
 * Falls back to the caller's URL untouched when no token can be minted, which
 * leaves the pre-existing behaviour rather than emitting a target that
 * mankai_portal_login_slug_redirect() would bounce.
 *
 * @param string $url Absolute wp-login.php URL from site_url().
 * @return string
 */
function mankai_portal_login_post_entry_url( $url ) {
	$token = mankai_portal_login_entry_token();
	if ( '' === $token ) {
		return $url;
	}
	return add_query_arg( MANKAI_PORTAL_LOGIN_ENTRY_ARG, $token, $url );
}

/**
 * The entry token this POST carried, or ''. It is read from the query string (it rides on the form
 * action) and from the body (a hidden field, in case something upstream strips unknown query args).
 *
 * @return string
 */
function mankai_portal_login_entry_posted() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a literal.
	if ( 'POST' !== $method || ! isset( $_REQUEST[ MANKAI_PORTAL_LOGIN_ENTRY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this *is* the token check.
		return '';
	}
	return sanitize_text_field( wp_unslash( (string) $_REQUEST[ MANKAI_PORTAL_LOGIN_ENTRY_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Whether this POST may go through at wp-login.php: it carries a live entry token, or it is a
 * password-protected page's form (action=postpass), which holds no account's credentials and is often
 * served from a page cache.
 *
 * @return bool
 */
function mankai_portal_login_entry_is_authorised() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a literal.
	if ( 'POST' !== $method ) {
		return false;
	}
	if ( isset( $_REQUEST['action'] ) && 'postpass' === $_REQUEST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- compared to a literal.
		return true;
	}
	$token = mankai_portal_login_entry_posted();
	if ( '' === $token ) {
		return false;
	}
	$tick = mankai_portal_login_entry_tick();
	return hash_equals( mankai_portal_login_entry_token( $tick ), $token ) || hash_equals( mankai_portal_login_entry_token( $tick - 1 ), $token );
}

/**
 * Whether this POST carried an entry token that has run out: a login form left open for days, or kept by
 * a page cache. mankai_portal_login_slug_redirect() then says so on the sign-in screen.
 *
 * @return bool
 */
function mankai_portal_login_entry_was_stale() {
	return '' !== mankai_portal_login_entry_posted() && ! mankai_portal_login_entry_is_authorised();
}

add_filter( 'login_message', 'mankai_portal_login_entry_stale_notice' );
/**
 * The note on the login screens after a POST with a stale entry token was turned back.
 *
 * @param string $message Messages above the form.
 * @return string
 */
function mankai_portal_login_entry_stale_notice( $message ) {
	if ( empty( $_GET['cp_login_expired'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a note.
		return $message;
	}
	$note = wp_get_admin_notice(
		esc_html__( 'That page had been open for a while, so nothing was sent. Please enter your details again.', 'mankai-crm' ),
		array(
			'type'               => 'warning',
			'additional_classes' => array( 'message' ),
		)
	);
	return $note . $message;
}

add_action( 'login_form', 'mankai_portal_login_entry_field' );
add_action( 'lostpassword_form', 'mankai_portal_login_entry_field' );
add_action( 'resetpass_form', 'mankai_portal_login_entry_field' );
/**
 * Carry the entry token in the form body as well as the action URL.
 *
 * @return void
 */
function mankai_portal_login_entry_field() {
	if ( '' === mankai_portal_login_slug_active() ) {
		return;
	}
	$token = mankai_portal_login_entry_token();
	if ( '' === $token ) {
		return;
	}
	echo '<input type="hidden" name="' . esc_attr( MANKAI_PORTAL_LOGIN_ENTRY_ARG ) . '" value="' . esc_attr( $token ) . '" />';
}
