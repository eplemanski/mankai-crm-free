<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-script.php';
require_once __DIR__ . '/page-styles.php';
require_once __DIR__ . '/page-shell.php';

if ( ! defined( 'MANKAI_PORTAL_OPT_LOGIN' ) ) {
	define( 'MANKAI_PORTAL_OPT_LOGIN', 'mankai_portal_login_settings' );
}

/**
 * The login page settings' defaults. The screen text here is the standard wording in English, also read
 * before translations load; the page shows it translated (mankai_portal_login_screen_text()).
 *
 * @return array<string,mixed>
 */
function mankai_portal_login_get_defaults() {
	return array(
		'enabled'                 => false,
		'login_slug'              => 'access',
		'layout_style'            => 'classic',
		'registration_enabled'    => false,
		'logo_url'                => '',
		'logo_id'                 => 0,
		'color_primary'           => '#0a0a0a',
		'color_primary_hover'     => '#262626',
		'font_body'               => 'Montserrat',
		'font_heading'            => 'Oswald',
		'button_radius'           => 'rounded',
		'form_spacing'            => 'comfortable',
		'login_title'             => 'Client Access',
		'login_subtitle'          => 'Use your account to continue.',
		'lost_password_title'     => 'Reset your password',
		'lost_password_subtitle'  => "We'll email you reset instructions.",
		'reset_password_title'    => 'Set a new password',
		'reset_password_subtitle' => 'Choose a new password to continue.',
		'register_title'          => 'Create an account',
		'register_subtitle'       => 'Fill in your details to get started.',
		'slides'                  => array(),
	);
}

/**
 * The saved login page settings over their defaults, with every empty heading and line filled in.
 *
 * @return array<string,mixed>
 */
function mankai_portal_login_get_settings() {
	$saved = get_option( MANKAI_PORTAL_OPT_LOGIN, array() );
	$saved = is_array( $saved ) ? $saved : array();
	return function_exists( 'mankai_portal_login_fill_screen_text' ) ? mankai_portal_login_fill_screen_text( wp_parse_args( $saved, mankai_portal_login_get_defaults() ) ) : wp_parse_args( $saved, mankai_portal_login_get_defaults() );
}


// ====== REDIRECT NON-ADMINS TO PORTAL ======

/**
 * Staff leftover front-path login targets become the admin CRM URL (R12).
 *
 * @param string           $redirect_to            Default destination.
 * @param string           $requested_redirect_to  Requested destination.
 * @param WP_User|WP_Error $user                   Authenticating user.
 * @return string
 */
function mankai_portal_login_redirect_staff_front_path_to_admin( $redirect_to, $requested_redirect_to, $user ) {
	if ( is_wp_error( $user ) || ! ( $user instanceof WP_User ) ) {
		return $redirect_to;
	}
	if ( ! $user->has_cap( 'manage_options' ) ) {
		return $redirect_to;
	}
	$candidate = (string) ( $requested_redirect_to ? $requested_redirect_to : $redirect_to );
	if ( '' === $candidate || ! function_exists( 'mankai_admin_portal_map_front_request' ) ) {
		return $redirect_to;
	}
	$path = (string) wp_parse_url( $candidate, PHP_URL_PATH );
	if ( '' === $path || false === strpos( $path, '/' . ( defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal' ) ) ) {
		return $redirect_to;
	}
	$query      = (string) wp_parse_url( $candidate, PHP_URL_QUERY );
	$uri        = $path . ( '' !== $query ? '?' . $query : '' );
	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	$mapped     = mankai_admin_portal_map_front_request( $uri, 'GET', $home, $admin_base );
	if ( is_array( $mapped ) && ! empty( $mapped['url'] ) ) {
		return (string) $mapped['url'];
	}
	return $redirect_to;
}
add_filter( 'login_redirect', 'mankai_portal_login_redirect_staff_front_path_to_admin', 9, 3 );

/**
 * Front-end client portal home. Non-admins land here instead of wp-admin.
 *
 * @return string
 */
function mankai_portal_client_portal_home_url() {
	$base = function_exists( 'mankai_portal_get_portal_base_slug_setting' )
		? mankai_portal_get_portal_base_slug_setting()
		: 'account';
	return home_url( '/' . trim( (string) $base, '/' ) . '/' );
}

/**
 * Whether a login/admin target is a WordPress admin screen.
 *
 * @param string $url Absolute or relative URL.
 * @return bool
 */
function mankai_portal_url_targets_wp_admin( $url ) {
	$url = (string) $url;
	if ( '' === $url ) {
		return false;
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' !== $path && false !== strpos( $path, '/wp-admin' ) ) {
		return true;
	}
	return (bool) preg_match( '#(?:^|/)wp-admin(?:/|$)#', $url );
}

/**
 * Ajax, cron, CLI, and admin-post stay open so portal POSTs and downloads work.
 *
 * @return bool
 */
function mankai_portal_wp_admin_request_is_passthrough() {
	if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
		return true;
	}
	if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
		return true;
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}
	$script = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
	if ( '' === $script && ! empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
		$script = basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) );
	}
	return in_array( $script, array( 'admin-ajax.php', 'admin-post.php' ), true );
}

add_filter( 'login_redirect', 'mankai_portal_login_redirect_to_portal', 10, 3 );
/**
 * Clients land in the client portal after signing in, unless they were headed somewhere outside wp-admin.
 *
 * @param string           $redirect_to           Default destination.
 * @param string           $requested_redirect_to Requested destination.
 * @param WP_User|WP_Error $user                  Authenticating user.
 * @return string
 */
function mankai_portal_login_redirect_to_portal( $redirect_to, $requested_redirect_to, $user ) {
	if ( is_wp_error( $user ) || ! ( $user instanceof WP_User ) ) {
		return $redirect_to;
	}
	if ( ! mankai_portal_wp_admin_is_closed_to( $user ) ) {
		return $redirect_to;
	}
	$candidate = (string) ( $requested_redirect_to ? $requested_redirect_to : $redirect_to );
	if ( '' !== $candidate && ! mankai_portal_url_targets_wp_admin( $candidate ) ) {
		return $candidate;
	}
	return mankai_portal_client_portal_home_url();
}

/**
 * Clients cannot open the staff door. Ajax stays allowed (S8 / S15).
 *
 * @return void
 */
function mankai_portal_block_mankai_for_clients() {
	if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
		return;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'mankai' !== $page ) {
		return;
	}
	$base = function_exists( 'mankai_portal_get_portal_base_slug_setting' )
		? mankai_portal_get_portal_base_slug_setting()
		: 'account';
	wp_safe_redirect( home_url( '/' . trim( (string) $base, '/' ) . '/' ) );
	exit;
}
// menu.php wp_dies 403 before admin_init; hook the access-denied path and admin_menu.
add_action( 'admin_menu', 'mankai_portal_block_mankai_for_clients', 999 );
add_action( 'admin_page_access_denied', 'mankai_portal_block_mankai_for_clients', 0 );

/**
 * After wizard-done, staff Dashboard (index.php only) 302s to page=mankai (S15 / S23).
 * Does not touch plugins.php or other wp-admin screens.
 *
 * @return void
 */
function mankai_portal_maybe_redirect_dashboard_to_mankai() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
		return;
	}
	global $pagenow;
	if ( 'index.php' !== $pagenow ) {
		return;
	}
	if ( isset( $_GET['page'] ) && '' !== sanitize_key( wp_unslash( (string) $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_OPT_WIZARD_DONE' ) ) {
		return;
	}
	$wizard_done  = get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );
	$needs_wizard = ( '' === $wizard_done || '0' === (string) $wizard_done );
	if ( $needs_wizard ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	wp_safe_redirect( mankai_admin_portal_url() );
	exit;
}
add_action( 'admin_init', 'mankai_portal_maybe_redirect_dashboard_to_mankai', 25 );

add_action( 'admin_init', 'mankai_portal_block_wp_admin_for_clients', 0 );
add_action( 'admin_menu', 'mankai_portal_block_wp_admin_for_clients', 999 );
add_action( 'admin_page_access_denied', 'mankai_portal_block_wp_admin_for_clients', 0 );
/**
 * Signed-in clients opening wp-admin go to the client portal instead (Ajax and admin-post stay open). With the
 * WordPress changes switch on, so does every other account that is not an administrator.
 *
 * @return void
 */
function mankai_portal_block_wp_admin_for_clients() {
	if ( mankai_portal_wp_admin_request_is_passthrough() ) {
		return;
	}
	if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
		return;
	}
	if ( ! mankai_portal_wp_admin_is_closed_to() ) {
		return;
	}
	wp_safe_redirect( mankai_portal_client_portal_home_url() );
	exit;
}

add_action( 'after_setup_theme', 'mankai_portal_hide_admin_bar_for_clients' );
/**
 * No WordPress admin bar for clients (nor, with the WordPress changes switch on, for any non-administrator).
 *
 * @return void
 */
function mankai_portal_hide_admin_bar_for_clients() {
	if ( ! mankai_portal_wp_admin_is_closed_to() ) {
		return;
	}
	show_admin_bar( false );
}

add_filter( 'show_admin_bar', 'mankai_portal_filter_show_admin_bar_for_clients', 99 );
/**
 * No WordPress admin bar for clients, whatever else decided to show it.
 *
 * @param bool $show Whether to show the admin bar.
 * @return bool
 */
function mankai_portal_filter_show_admin_bar_for_clients( $show ) {
	return mankai_portal_wp_admin_is_closed_to() ? false : $show;
}


// ====== CUSTOM LOGIN SLUG ======

/**
 * The custom login slug, but only when it can actually be served.
 *
 * The slug is served from `parse_request` (mankai_portal_login_slug_serve()), and
 * WP::parse_request() populates $wp->request only inside its
 * `if ( ! empty( $rewrite ) )` branch. A site left on plain permalinks has no
 * rewrite rules, so the slug URL never resolves and 404s. Pointing wp-login.php
 * at it there would lock the owner out of their own site, so treat the feature
 * as off whenever pretty permalinks are not in use.
 *
 * @return string Slug with no slashes, or '' when the feature is not live.
 */
function mankai_portal_login_slug_active() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return '';
	}
	if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
		return '';
	}
	return mankai_portal_login_slug_usable( sanitize_title( (string) ( $cfg['login_slug'] ?? '' ) ) );
}

/**
 * Swap the wp-login.php path of an absolute URL for the custom slug.
 *
 * The original scheme is carried over rather than re-derived, so a site running
 * FORCE_SSL_ADMIN with an http front end keeps its https login POST target.
 *
 * @param string $url  Absolute URL whose path ends in wp-login.php.
 * @param string $slug Custom slug.
 * @return string
 */
function mankai_portal_login_slug_swap_url( $url, $slug ) {
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' === $path || 'wp-login.php' !== basename( $path ) ) {
		return $url;
	}
	$scheme = (string) wp_parse_url( $url, PHP_URL_SCHEME );
	$out    = home_url( '/' . $slug . '/', in_array( $scheme, array( 'http', 'https' ), true ) ? $scheme : null );
	$query  = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' !== $query ) {
		$out .= '?' . $query;
	}
	$fragment = (string) wp_parse_url( $url, PHP_URL_FRAGMENT );
	if ( '' !== $fragment ) {
		$out .= '#' . $fragment;
	}
	return $out;
}

/**
 * Route every wp-login.php URL WordPress hands out through the custom slug.
 *
 * A6-12: the hidden entrance served the login form, but the form's own POST
 * target was still site_url( 'wp-login.php', 'login_post' ) - so the credential
 * check, the one request worth hiding, always happened at the default URL.
 * Rewriting site_url()/network_site_url() moves the sign-in POST, the logout
 * link, the lost-password and reset forms and the post-password form onto the
 * slug. That is what makes it safe for mankai_portal_login_slug_redirect() to
 * bounce *all* direct wp-login.php traffic without breaking a real sign-in.
 *
 * @param string      $url    Absolute URL produced by site_url()/network_site_url().
 * @param string      $path   Path relative to the site URL (unused).
 * @param string|null $scheme Scheme the URL was asked for; login_post marks the sign-in POST target.
 * @return string
 */
function mankai_portal_login_slug_filter_site_url( $url, $path = '', $scheme = null ) {
	static $busy = false;
	if ( $busy || ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) {
		return $url;
	}
	$busy = true;
	$slug = mankai_portal_login_slug_active();
	if ( '' === $slug ) {
		$busy = false;
		return $url;
	}
	// A6-12 moved every wp-login.php URL onto the slug, the credential POST
	// included. That POST is the one request that must *set* cookies, and a
	// host page cache strips Set-Cookie from the slug, so it keeps the
	// wp-login.php path and carries an entry token instead (see
	// mankai_portal_login_post_entry_url()). The password reset sets a cookie
	// too, so its link and form stay on wp-login.php: see reset-password.php.
	if ( 'login_post' === $scheme ) {
		$out = mankai_portal_login_post_entry_url( $url );
	} else {
		$out = mankai_portal_login_is_reset_form_url( $url ) ? $url : mankai_portal_login_slug_swap_url( $url, $slug );
	}
	$busy = false;
	return $out;
}
add_filter( 'site_url', 'mankai_portal_login_slug_filter_site_url', 10, 3 );
add_filter( 'network_site_url', 'mankai_portal_login_slug_filter_site_url', 10, 3 );

add_action( 'parse_request', 'mankai_portal_login_slug_serve' );
/**
 * Serve wp-login.php at the custom login address.
 *
 * @param WP $wp The request.
 * @return void
 */
function mankai_portal_login_slug_serve( $wp ) {
	$slug = mankai_portal_login_slug_active();
	if ( '' === $slug ) {
		return;
	}
	$req = isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';
	if ( $req === $slug ) {
		// Output buffers other code opened are left as they are: output still in a buffer has not sent the headers, so
		// wp-login.php's cookies and redirects still work.
		// Marks this request as the hidden entrance, so the login_init bounce below never sends wp-login.php back at itself.
		$GLOBALS['mankai_portal_login_slug_serving'] = true;
		// wp-login.php runs at the top level: loaded from inside this function, the variables it shares with its own
		// functions (login_header() reads $error, $interim_login, $action) and $user_login, which WordPress sets
		// globally, would be local here, undefined, and printed as PHP warnings on the login page.
		global $error, $interim_login, $action, $user_login;
		// Why core's wp-login.php is required here (for plugin reviewers). This serves WordPress's own sign-in page, unchanged,
		// at the address the studio chose; only when the studio turned the custom login address on, and only on that one
		// request. WordPress has no API that prints the sign-in screen: wp-login.php is a script, not a set of functions,
		// so the only ways to show it are to send the visitor to /wp-login.php (which would undo the custom address, the
		// whole point of the setting, and is the address mankai_portal_login_slug_redirect() closes) or to run that script
		// on this request, as other login-address plugins on WordPress.org do. It is loaded once, by its fixed core path,
		// after WordPress has fully loaded (parse_request), and the request ends right after it: nothing of core is
		// re-loaded or changed, wp-load.php is already loaded and wp-login.php's own require_once of it does nothing.
		require_once ABSPATH . 'wp-login.php';
		exit;
	}
}

add_action( 'login_init', 'mankai_portal_login_slug_redirect', 1 );
/**
 * Send direct wp-login.php requests to the custom login address, except a sign-in POST carrying the
 * entry token.
 *
 * @return void
 */
function mankai_portal_login_slug_redirect() {
	if ( ! empty( $GLOBALS['mankai_portal_login_slug_serving'] ) ) {
		return;
	}
	$slug = mankai_portal_login_slug_active();
	if ( '' === $slug ) {
		return;
	}

	// The sign-in POST itself. It is the one request that has to *set* cookies,
	// and on a site behind a host page cache the slug's Set-Cookie headers are
	// stripped (measured on a production install: GET /wp-login.php keeps them,
	// GET /<slug>/ loses them while still carrying wp-login.php's own nocache
	// Expires header, so PHP emitted them and something downstream removed
	// them). wp-login.php is on every such cache's pass-through list, so the
	// credential exchange happens there and the session cookie survives. A POST
	// without the token is still bounced, so blind credential stuffing at
	// wp-login.php gains nothing - that is the A6-12 property, kept. The
	// password reset runs on wp-login.php too (reset-password.php).
	if ( mankai_portal_login_entry_is_authorised() || mankai_portal_login_is_reset_request() ) {
		return;
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( '' === $uri ) {
		return;
	}

	// A6-12: match the request *path*, not the whole REQUEST_URI. The old
	// substring test also matched ?redirect_to=/wp-login.php on the slug URL
	// itself, which is a redirect loop waiting to happen.
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	if ( '' === $path || 'wp-login.php' !== basename( $path ) ) {
		return;
	}

	// A6-12: no method filter and no action filter. The previous guards
	// returned early for any POST and for every action other than `login`, so
	// a credential-stuffing POST - which never fetches the GET form first -
	// and action=lostpassword|register|rp|resetpass all reached WordPress at
	// the default URL. That is exactly the traffic the hidden slug exists to
	// move, so the feature was delivering obscurity only against a human
	// typing the URL. Legitimate sign-ins are unaffected because
	// mankai_portal_login_slug_filter_site_url() already points every form at the
	// slug; anything still arriving here is a stale bookmark or a bot, and a
	// 302 turns the bot's POST into a GET that carries no credentials.
	$url   = home_url( '/' . $slug . '/' );
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	if ( '' !== $query ) {
		$url .= '?' . $query;
	}
	if ( mankai_portal_login_entry_was_stale() ) {
		$url = add_query_arg( 'cp_login_expired', '1', remove_query_arg( MANKAI_PORTAL_LOGIN_ENTRY_ARG, $url ) );
	}
	wp_safe_redirect( $url );
	exit;
}


// ====== TEST COOKIE RESILIENCE ======

/*
 * Why this section exists.
 *
 * wp-login.php sets TEST_COOKIE (wordpress_test_cookie) at the top of the file
 * and, on the next POST, refuses the sign-in with "Cookies are blocked or not
 * supported by your browser" when the browser did not send it back. Two
 * different, unrelated things make that cookie disappear on real installs:
 *
 * 1. Output before wp-login.php runs. Any byte flushed by another plugin makes
 *    headers_sent() true, and every setcookie()/header() after it fails
 *    silently. mankai_portal_login_slug_serve() already discards *buffered* output,
 *    but that cannot help once a buffer has actually been flushed. Measured
 *    locally: with a plugin echoing 9KB on `init`, /access/ loses both the
 *    Set-Cookie *and* the nocache Expires header, and the POST then reports
 *    "Cookies are blocked due to unexpected output" - core's *other* message.
 *
 * 2. Something downstream of PHP strips Set-Cookie. This is the one that hits
 *    the live installs. Measured on a production site behind a host page cache
 *    (2026-09-21): GET /wp-login.php returns Set-Cookie for both
 *    wordpress_test_cookie and wp_lang, while GET /access/ - the same
 *    wp-login.php, required through the custom slug - returns *neither*, yet
 *    still carries the `Expires: Wed, 11 Jan 1984` header that wp-login.php
 *    emits 16 lines *before* the first setcookie(). Headers were demonstrably
 *    not sent, PHP demonstrably queued the cookies, and they were gone by the
 *    time the response reached the client. Edge caches key their cookie
 *    pass-through rules on `wp-login.php` / `wp-admin`; they have never heard
 *    of a custom login slug, so the slug URL gets its cookies stripped.
 *
 * Nothing in a plugin can stop an upstream proxy rewriting its response, so the
 * defence is layered: set the cookie as early as any plugin possibly can (1),
 * and have the login page set it again from JavaScript when it can see the
 * cookie did not arrive (2). A cookie written by document.cookie is created in
 * the browser and cannot be stripped in transit.
 */

/**
 * Which login surface this request is, decided from the URL alone.
 *
 * Runs before `init`, so it cannot use the query vars: it reads REQUEST_URI and
 * compares the path against wp-login.php and against the custom slug's own path
 * (derived from home_url(), so a subdirectory install still matches).
 *
 * @return string 'wp-login', 'slug', or '' when this is not a login request.
 */
function mankai_portal_login_cookie_context() {
	static $context = null;
	if ( null !== $context ) {
		return $context;
	}
	$context = '';

	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return $context;
	}
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return $context;
	}

	$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	if ( '' === $path ) {
		return $context;
	}

	if ( 'wp-login.php' === basename( $path ) ) {
		$context = 'wp-login';
		return $context;
	}

	// Everything below reads mankai_portal_login_settings, which is not autoloaded.
	// mankai_portal_login_slug_serve() reads it on every front-end request anyway,
	// so the front end pays nothing extra - but wp-admin, admin-ajax and REST
	// do not go through parse_request, and the slug can never live there, so
	// they are filtered out first and stay query-for-query identical.
	if ( is_admin() ) {
		return $context;
	}
	$rel  = trim( $path, '/' );
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '' !== $base ) {
		if ( $rel !== $base && 0 !== strpos( $rel, $base . '/' ) ) {
			return $context;
		}
		$rel = trim( substr( $rel, strlen( $base ) ), '/' );
	}
	// The slug is always one segment directly under home, so anything deeper
	// (/wp-json/..., any nested page) is out before the option is touched.
	if ( '' === $rel || false !== strpos( $rel, '/' ) ) {
		return $context;
	}

	if ( mankai_portal_login_slug_active() === $rel ) {
		$context = 'slug';
	}
	return $context;
}

/**
 * The path scopes wp-login.php writes TEST_COOKIE at, in its own order.
 *
 * @return string[]
 */
function mankai_portal_login_cookie_paths() {
	$paths = array( ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? (string) COOKIEPATH : '/' );
	if ( defined( 'SITECOOKIEPATH' ) && SITECOOKIEPATH && (string) SITECOOKIEPATH !== $paths[0] ) {
		$paths[] = (string) SITECOOKIEPATH;
	}
	return $paths;
}

/**
 * Mutable record of what happened to the test cookie on this request.
 *
 * @return array<string,mixed>
 */
function &mankai_portal_login_cookie_state() {
	static $state = array(
		'primed'       => false,
		'headers_sent' => false,
		'sent_at'      => '',
	);
	return $state;
}

add_action( 'plugins_loaded', 'mankai_portal_login_prime_test_cookie', -PHP_INT_MAX );
/**
 * Write TEST_COOKIE before any other plugin has had a chance to emit a byte.
 *
 * `plugins_loaded` at the lowest possible priority is the earliest hook a
 * regular plugin can reach, and it is ahead of every `plugins_loaded`, `init`
 * and `wp_loaded` callback on the site - which is the whole window in which the
 * stray output that breaks wp-login.php is produced. wp_cookie_constants() has
 * already run by then (wp-settings.php defines them before plugins load), so
 * TEST_COOKIE / COOKIEPATH / COOKIE_DOMAIN are all available.
 *
 * wp-login.php sets the same cookie again later; a second identical Set-Cookie
 * is harmless, and on a request where headers have since been sent this one is
 * the only one that survives.
 *
 * @return void
 */
function mankai_portal_login_prime_test_cookie() {
	/**
	 * Turn the early TEST_COOKIE write off.
	 *
	 * @param bool $enabled Whether to prime the cookie.
	 */
	if ( ! apply_filters( 'mankai_portal_login_prime_test_cookie', true ) ) {
		return;
	}
	if ( ! defined( 'TEST_COOKIE' ) || '' === mankai_portal_login_cookie_context() ) {
		return;
	}

	$state = &mankai_portal_login_cookie_state();

	$file = '';
	$line = 0;
	if ( headers_sent( $file, $line ) ) {
		// Nothing can be set from here any more. The login head script is the
		// only remaining route, and it will take it.
		$state['headers_sent'] = true;
		$state['sent_at']      = (string) $file . ':' . (int) $line;
		return;
	}

	if ( ! empty( $_COOKIE[ TEST_COOKIE ] ) ) {
		return;
	}

	// is_ssl() rather than wp-login.php's own scheme sniff on purpose: it
	// describes *this* request, so an http request behind a site whose
	// login URL is https still gets a cookie the browser will accept.
	$secure = is_ssl();
	$domain = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
	foreach ( mankai_portal_login_cookie_paths() as $path ) {
		setcookie( TEST_COOKIE, 'WP Cookie check', 0, $path, $domain, $secure, true );
	}
	$state['primed'] = true;
}

add_action( 'login_head', 'mankai_portal_login_cookie_head_fallback', 0 );
/**
 * Re-create TEST_COOKIE in the browser when the response's Set-Cookie went missing.
 *
 * This is the half that survives a page cache or CDN stripping Set-Cookie off
 * the login slug: the cookie is written by the browser, so there is nothing in
 * transit left to strip. It is a no-op whenever the header did arrive, and it
 * cannot mask a genuinely cookie-less browser - a browser that refuses cookies
 * refuses this write too, and core's error is then the correct answer.
 *
 * HttpOnly is unavailable from script. TEST_COOKIE carries no secret (its value
 * is the literal string core writes) and is only ever tested for emptiness, so
 * there is nothing for a script to steal.
 *
 * @return void
 */
function mankai_portal_login_cookie_head_fallback() {
	/**
	 * Turn the client-side TEST_COOKIE fallback off.
	 *
	 * @param bool $enabled Whether to print the fallback script.
	 */
	if ( ! apply_filters( 'mankai_portal_login_cookie_head_fallback', true ) ) {
		return;
	}
	if ( ! defined( 'TEST_COOKIE' ) ) {
		return;
	}

	mankai_portal_print_script_file(
		'mankai-login-cookie-fallback',
		'assets/js/login-cookie-fallback.js',
		array(
			'mankaiLoginCookie' => array(
				'name'  => (string) TEST_COOKIE,
				'paths' => array_values( mankai_portal_login_cookie_paths() ),
			),
		)
	);
}

/**
 * What the server can say about the test cookie on this request.
 *
 * Deliberately a function plus a filter rather than an endpoint: a site that
 * wants this in its logs hooks `mankai_portal_login_cookie_blocked`, and nothing is
 * exposed over HTTP.
 *
 * `cause` is the useful field:
 *  - 'output_before_login'  another plugin flushed output; headers were gone
 *                           before wp-login.php could set anything.
 *  - 'set_cookie_stripped'  PHP queued Set-Cookie on this very response and the
 *                           browser has still never returned it - a cache, CDN
 *                           or proxy in front of the site is removing it, or
 *                           the browser is refusing cookies outright.
 *  - 'no_cookie'            neither of the above could be established.
 *
 * @return array<string,mixed>
 */
function mankai_portal_login_cookie_diagnostics() {
	$state = &mankai_portal_login_cookie_state();

	$emitted = false;
	if ( function_exists( 'headers_list' ) && defined( 'TEST_COOKIE' ) ) {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'Set-Cookie: ' . TEST_COOKIE . '=' ) ) {
				$emitted = true;
				break;
			}
		}
	}

	$returned = defined( 'TEST_COOKIE' ) && ! empty( $_COOKIE[ TEST_COOKIE ] );

	if ( ! empty( $state['headers_sent'] ) || headers_sent() ) {
		$cause = 'output_before_login';
	} elseif ( $emitted && ! $returned ) {
		$cause = 'set_cookie_stripped';
	} else {
		$cause = 'no_cookie';
	}

	$diagnostics = array(
		'cause'           => $cause,
		'context'         => mankai_portal_login_cookie_context(),
		'login_url'       => wp_login_url(),
		'cookie_returned' => $returned,
		'cookie_primed'   => ! empty( $state['primed'] ),
		'header_emitted'  => $emitted,
		'headers_sent'    => ! empty( $state['headers_sent'] ) || headers_sent(),
		'headers_sent_at' => (string) $state['sent_at'],
		'cookie_paths'    => mankai_portal_login_cookie_paths(),
		'cookie_domain'   => defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '',
		'secure'          => is_ssl(),
	);

	/**
	 * Filters the login cookie diagnostics.
	 *
	 * @param array<string,mixed> $diagnostics Diagnostic detail.
	 */
	return apply_filters( 'mankai_portal_login_cookie_diagnostics', $diagnostics );
}

add_filter( 'wp_login_errors', 'mankai_portal_login_cookie_explain_error', 10, 2 );
/**
 * Replace core's blanket "enable cookies" message with the actual reason.
 *
 * Core has one sentence for every way the cookie can go missing, and it blames
 * the visitor's browser - which is wrong in the case this plugin actually hits,
 * where the browser never received the cookie at all. Only the `test_cookie`
 * code is touched; every other login error is left exactly as core wrote it.
 *
 * @param WP_Error $errors      Login errors.
 * @param string   $redirect_to Redirect destination.
 * @return WP_Error
 */
function mankai_portal_login_cookie_explain_error( $errors, $redirect_to = '' ) {
	unset( $redirect_to );

	if ( ! is_wp_error( $errors ) || ! in_array( 'test_cookie', $errors->get_error_codes(), true ) ) {
		return $errors;
	}

	$diagnostics = mankai_portal_login_cookie_diagnostics();

	/**
	 * Fires when a sign-in was refused because the test cookie was missing.
	 *
	 * @param array<string,mixed> $diagnostics Diagnostic detail.
	 */
	do_action( 'mankai_portal_login_cookie_blocked', $diagnostics );

	$message = esc_html__( 'Sign-in could not be completed: this browser did not return the sign-in cookie.', 'mankai-crm' );

	if ( 'output_before_login' === $diagnostics['cause'] ) {
		$message .= ' ' . esc_html__( 'Another plugin or theme on this site printed output before the sign-in page loaded, which stops the cookie being set. Deactivating recently added plugins one at a time will find it.', 'mankai-crm' );
	} elseif ( 'set_cookie_stripped' === $diagnostics['cause'] ) {
		$message .= ' ' . sprintf(
			/* translators: %s: the sign-in page URL. */
			esc_html__( 'The site sent the cookie but it never arrived, so a caching layer or CDN in front of the site is most likely removing it. Excluding %s from the page cache resolves this.', 'mankai-crm' ),
			'<code>' . esc_html( (string) $diagnostics['login_url'] ) . '</code>'
		);
	} else {
		$message .= ' ' . esc_html__( 'If cookies are enabled in this browser, a caching layer or CDN in front of the site may be removing them from the sign-in page.', 'mankai-crm' );
	}

	$errors->remove( 'test_cookie' );
	$errors->add( 'test_cookie', '<strong>' . esc_html__( 'Error:', 'mankai-crm' ) . '</strong> ' . $message );

	return $errors;
}


// ====== REGISTRATION TOGGLE ======

add_filter( 'option_users_can_register', 'mankai_portal_login_registration_override' );
/**
 * With the login design on, Anyone can register follows the login page's own registration switch.
 *
 * @param mixed $value The users_can_register option.
 * @return mixed
 */
function mankai_portal_login_registration_override( $value ) {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return $value;
	}
	return ! empty( $cfg['registration_enabled'] ) ? 1 : 0;
}

add_action( 'login_init', 'mankai_portal_login_block_registration' );
/**
 * With registration off, the create-an-account screen sends visitors back to sign in.
 *
 * @return void
 */
function mankai_portal_login_block_registration() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return;
	}
	if ( ! empty( $cfg['registration_enabled'] ) ) {
		return;
	}
	if ( 'register' === mankai_portal_login_screen_action() ) {
		wp_safe_redirect( wp_login_url() );
		exit;
	}
}


// ====== VISUAL CUSTOMIZATION ======

add_filter( 'login_body_class', 'mankai_portal_login_body_class' );
/**
 * Mark the login page for its stylesheet (assets/css/portal-login.css scopes every rule to cp-login).
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function mankai_portal_login_body_class( $classes ) {
	$cfg = mankai_portal_login_get_settings();
	if ( ! empty( $cfg['enabled'] ) ) {
		$classes[] = 'cp-login';
	}
	return $classes;
}

add_action( 'login_enqueue_scripts', 'mankai_portal_login_enqueue' );
/**
 * Style the client login page (the custom slug and wp-login.php) from the Login page settings.
 *
 * Enqueues the chosen fonts, the page's stylesheet (the settings reach it through the shell,
 * mankai_portal_login_render_shell()) and the page script with its data. Nothing while the custom login
 * page is off.
 *
 * @return void
 */
function mankai_portal_login_enqueue() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return;
	}

	list( $font_body, $font_heading ) = mankai_portal_login_chosen_fonts( $cfg );
	mankai_portal_login_enqueue_fonts( $font_body, $font_heading );
	mankai_portal_login_enqueue_stylesheet();

	$layout  = sanitize_key( $cfg['layout_style'] ?? 'classic' );
	$js_rel  = 'assets/js/login-page.js';
	$js_data = mankai_portal_login_page_script_data( $cfg, $layout );
	wp_enqueue_script( 'mankai-login-js', trailingslashit( MANKAI_PORTAL_URL ) . $js_rel, array(), (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . $js_rel ), true );
	wp_add_inline_script( 'mankai-login-js', 'window.mankaiLoginPage = ' . wp_json_encode( $js_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
}

// ====== LAYOUT SHELL (page-shell.php) ======

add_filter( 'login_headerurl', 'mankai_portal_login_header_url' );
/**
 * With the login design on, WordPress's (hidden) logo links home instead of to wordpress.org.
 *
 * @param string $url Logo link.
 * @return string
 */
function mankai_portal_login_header_url( $url ) {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return $url;
	}
	return home_url( '/' );
}

add_filter( 'login_headertext', 'mankai_portal_login_header_text' );
/**
 * With the login design on, WordPress's (hidden) logo link has no text.
 *
 * @param string $text Logo link text.
 * @return string
 */
function mankai_portal_login_header_text( $text ) {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return $text;
	}
	return '';
}

add_filter( 'login_title', 'mankai_portal_login_page_title' );
/**
 * With the login design on, the browser tab shows the sign-in heading.
 *
 * @param string $title Page title.
 * @return string
 */
function mankai_portal_login_page_title( $title ) {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return $title;
	}
	return esc_html( sanitize_text_field( mankai_portal_login_screen_text( $cfg, 'login_title' ) ) ); // wp-login.php prints login_title as returned.
}

add_filter( 'login_site_html_link', 'mankai_portal_login_hide_backtoblog' );
/**
 * With the login design on, no "Go to site" link under the form.
 *
 * @param string $html The link.
 * @return string
 */
function mankai_portal_login_hide_backtoblog( $html ) {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return $html;
	}
	return '';
}

add_action( 'login_footer', 'mankai_portal_login_escape_hatch', 5 );
/**
 * Mailto when the portal is unreachable. Not a second messaging channel.
 *
 * @return void
 */
function mankai_portal_login_escape_hatch() {
	$url = function_exists( 'mankai_portal_support_mailto_url' ) ? mankai_portal_support_mailto_url() : '';
	if ( '' === $url ) {
		return;
	}
	// With the login design on, the link sits in the form column and portal-login.css styles it.
	$cfg   = mankai_portal_login_get_settings();
	$style = empty( $cfg['enabled'] ) ? ' style="text-align:center;margin:16px 0 0;font-size:13px;"' : '';
	echo '<p class="cp-login-escape"' . $style . '><a href="' . esc_url( $url ) . '">' . esc_html__( 'Cannot sign in? Email us.', 'mankai-crm' ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $style is one of two literals.
}

add_action( 'login_footer', 'mankai_portal_login_footer_cleanup' );
/**
 * With the login design on, the footer script that clears WordPress's own logo and "Go to site" link.
 *
 * @return void
 */
function mankai_portal_login_footer_cleanup() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return;
	}
	mankai_portal_print_script_file( 'mankai-login-page-cleanup', 'assets/js/login-page-cleanup.js' );
}
