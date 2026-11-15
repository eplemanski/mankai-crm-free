<?php
/**
 * Staff app login length.
 *
 * Staff who sign in to the phone app, or to the CRM installed as an app on a
 * desktop, with the remember box ticked stay signed in for 90 days, and that
 * login renews itself while they keep opening the app (renew.php). A desktop
 * browser that never ran the installed app, and every client login, keep
 * WordPress's own lengths.
 *
 * How the server knows the app. None of these signs anybody in: each can only
 * lengthen the login of a staff member who signs in anyway.
 *  - The sign-in was sent from the app's own address: page=mankai with
 *    mankai_pwa=1 or cp_surface=mobile, on this site.
 *  - The request comes from a phone, where staff always get the phone app,
 *    whichever sign-in screen they started on.
 *  - The browser carries the mankai_staff_app cookie. A small script on staff CRM
 *    pages (app-mark.js) sets it when the page runs as an installed app, or on
 *    a phone. It holds no secret and lasts as long as the login does.
 * On a sign-in screen reached from the app's address, or in a browser that
 * carries that cookie, the remember box is pre-ticked on a GET visit.
 *
 * The 90-day session is marked in WordPress's session store when it is
 * created. Only a marked session renews, so a login made with the remember
 * box cleared is never made long.
 *
 * Loaded by src/phone-app/bootstrap.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/renew.php';

/**
 * How long a staff app login lasts, in seconds: 90 days.
 *
 * A site can change it with the mankai_portal_pro_phone_login_length filter. It
 * is kept between one day and 400 days, the longest a browser keeps a cookie.
 *
 * @return int
 */
function mankai_portal_pro_phone_login_length() {
	/**
	 * Filters how long a staff app login lasts.
	 *
	 * @param int $seconds Seconds. Default 90 days.
	 */
	$seconds = (int) apply_filters( 'mankai_portal_pro_phone_login_length', 90 * DAY_IN_SECONDS );

	return max( DAY_IN_SECONDS, min( 400 * DAY_IN_SECONDS, $seconds ) );
}

/**
 * How close to its end a staff app login is renewed, in seconds: 30 days.
 *
 * A site can change it with the mankai_portal_pro_phone_login_renew_window
 * filter. It is never longer than the login itself.
 *
 * @return int
 */
function mankai_portal_pro_phone_login_renew_window() {
	/**
	 * Filters how many seconds before its end a staff app login is renewed.
	 *
	 * @param int $seconds Seconds. Default 30 days.
	 */
	$seconds = (int) apply_filters( 'mankai_portal_pro_phone_login_renew_window', 30 * DAY_IN_SECONDS );

	return max( 0, min( mankai_portal_pro_phone_login_length(), $seconds ) );
}

/**
 * Whether a login redirect is this site's staff app.
 *
 * The query must ask for the staff app (page=mankai) and the phone surface
 * or the installed app. A URL with a host must be this site, including its
 * port, and it must not carry a user name, a password, or a backslash. Its
 * path must be the staff admin screen. A relative URL with that path counts.
 *
 * @param string $redirect_to Redirect URL from the login request.
 * @return bool
 */
function mankai_portal_pro_phone_login_is_phone_redirect( $redirect_to ) {
	$raw = (string) $redirect_to;
	if ( '' === $raw || false !== strpos( $raw, '\\' ) ) {
		return false;
	}

	$parts = wp_parse_url( $raw );
	if ( ! is_array( $parts ) || ! mankai_portal_pro_phone_login_parts_are_phone_app( $parts ) ) {
		return false;
	}

	$admin = wp_parse_url( (string) admin_url( 'admin.php' ) );
	if ( ! is_array( $admin ) ) {
		return false;
	}

	return mankai_portal_pro_phone_login_same_admin_target( $parts, $admin );
}

/**
 * Whether parsed URL parts are the staff app, with no user info.
 *
 * A present user or password part counts even when the value is empty or "0".
 *
 * @param array $parts Parsed URL.
 * @return bool
 */
function mankai_portal_pro_phone_login_parts_are_phone_app( $parts ) {
	if ( array_key_exists( 'user', $parts ) || array_key_exists( 'pass', $parts ) ) {
		return false;
	}
	$query = ( isset( $parts['query'] ) && is_string( $parts['query'] ) ) ? $parts['query'] : '';

	return '' !== $query && mankai_portal_pro_phone_login_query_is_phone_app( $query );
}

/**
 * Whether a staff-app URL is this site's staff screen.
 *
 * An empty host is a relative URL and skips the host and port checks.
 * A missing port means the scheme default, 80 or 443.
 *
 * @param array $parts Parsed redirect.
 * @param array $admin Parsed admin_url( 'admin.php' ).
 * @return bool
 */
function mankai_portal_pro_phone_login_same_admin_target( $parts, $admin ) {
	$host       = ( isset( $parts['host'] ) && is_string( $parts['host'] ) ) ? $parts['host'] : '';
	$admin_host = ( isset( $admin['host'] ) && is_string( $admin['host'] ) ) ? $admin['host'] : '';
	if ( '' !== $host ) {
		if ( strtolower( $host ) !== strtolower( $admin_host ) ) {
			return false;
		}
		if ( mankai_portal_pro_phone_login_url_port( $parts ) !== mankai_portal_pro_phone_login_url_port( $admin ) ) {
			return false;
		}
	}

	$path       = ( isset( $parts['path'] ) && is_string( $parts['path'] ) ) ? $parts['path'] : '';
	$admin_path = ( isset( $admin['path'] ) && is_string( $admin['path'] ) ) ? $admin['path'] : '';

	return '' !== $admin_path && $path === $admin_path;
}

/**
 * Port for a parsed URL. A missing port uses the scheme default.
 *
 * @param array $parts Parsed URL.
 * @return int
 */
function mankai_portal_pro_phone_login_url_port( $parts ) {
	if ( isset( $parts['port'] ) && is_numeric( $parts['port'] ) ) {
		return (int) $parts['port'];
	}
	$scheme = ( isset( $parts['scheme'] ) && is_string( $parts['scheme'] ) ) ? strtolower( $parts['scheme'] ) : '';
	if ( 'https' === $scheme ) {
		return 443;
	}
	if ( 'http' === $scheme ) {
		return 80;
	}

	return 0;
}

/**
 * Whether a query string is the staff app: the phone surface, or the address an installed app starts from.
 *
 * @param string $query Raw query string, without the leading question mark.
 * @return bool
 */
function mankai_portal_pro_phone_login_query_is_phone_app( $query ) {
	$args = array();
	wp_parse_str( (string) $query, $args );

	$page    = ( isset( $args['page'] ) && is_string( $args['page'] ) ) ? $args['page'] : '';
	$pwa     = ( isset( $args['mankai_pwa'] ) && is_string( $args['mankai_pwa'] ) ) ? $args['mankai_pwa'] : '';
	$surface = ( isset( $args['cp_surface'] ) && is_string( $args['cp_surface'] ) ) ? $args['cp_surface'] : '';

	return 'mankai' === $page && ( '1' === $pwa || 'mobile' === $surface );
}

/**
 * The redirect_to value on this login request: the posted field of WordPress's own login form (which
 * carries no nonce and changes nothing) or, without one, the one in the address.
 *
 * @return string A cleaned address, empty when there is none or it carries a backslash.
 */
function mankai_portal_pro_phone_login_request_redirect() {
	$posted = filter_input( INPUT_POST, 'redirect_to', FILTER_UNSAFE_RAW );
	if ( is_string( $posted ) && '' !== $posted ) {
		$text = sanitize_text_field( $posted );
		$url  = esc_url_raw( $posted );
	} else {
		$text = mankai_request_get_text( 'redirect_to' );
		$url  = mankai_request_get_url( 'redirect_to' );
	}

	// esc_url_raw() drops a backslash, so the backslash is looked for in the plain-text reading of the same field.
	if ( false !== strpos( $text, '\\' ) ) {
		return '';
	}

	return $url;
}

/**
 * Name of the cookie that says this browser runs the staff CRM as an app.
 *
 * @return string
 */
function mankai_portal_pro_phone_login_app_mark_name() {
	return 'mankai_staff_app';
}

/**
 * Whether this request comes from a phone. Staff always get the phone app there.
 *
 * @return bool
 */
function mankai_portal_pro_phone_login_request_is_phone() {
	return function_exists( 'wp_is_mobile' ) && wp_is_mobile();
}

/**
 * Whether the browser says it runs the staff CRM as an app.
 *
 * The cookie reads "app" where a CRM page ran as an installed app, and
 * "phone" where it ran on a phone. "phone" counts only while the request
 * still comes from a phone, so a desktop browser that once showed the phone
 * app (a narrowed window with a phone's settings) is not taken for the
 * installed app. Anyone can set this cookie on their own browser: it signs
 * nobody in, and without a staff sign-in it does nothing.
 *
 * @return bool
 */
function mankai_portal_pro_phone_login_request_has_app_mark() {
	$name = mankai_portal_pro_phone_login_app_mark_name();
	if ( ! isset( $_COOKIE[ $name ] ) || ! is_string( $_COOKIE[ $name ] ) ) {
		return false;
	}
	$value = sanitize_key( wp_unslash( $_COOKIE[ $name ] ) );

	return 'app' === $value || ( 'phone' === $value && mankai_portal_pro_phone_login_request_is_phone() );
}

/**
 * Whether this sign-in is made in the staff app: from the app's own address,
 * on a phone, or in a browser that runs the CRM as an installed app.
 *
 * @return bool
 */
function mankai_portal_pro_phone_login_is_app_sign_in() {
	return mankai_portal_pro_phone_login_is_phone_redirect( mankai_portal_pro_phone_login_request_redirect() )
		|| mankai_portal_pro_phone_login_request_is_phone()
		|| mankai_portal_pro_phone_login_request_has_app_mark();
}

/**
 * Whether a staff app login should be renewed.
 *
 * True when fewer than 30 days remain. Thirty days on the clock, and anything longer, stays as it is.
 *
 * @param int $expiration Unix time when the login ends.
 * @param int $now        Unix time now.
 * @return bool
 */
function mankai_portal_pro_phone_login_should_renew( $expiration, $now ) {
	return ( (int) $expiration - (int) $now ) < mankai_portal_pro_phone_login_renew_window();
}

/**
 * Login length for a remembered staff app session.
 *
 * Clears the session mark first. A remembered staff sign-in made in the app
 * lasts 90 days and marks the session that is about to be stored. A renewal
 * re-sends the cookie of a session that already exists: it gets the time
 * that session has left, and marks nothing. Every other login keeps its length.
 *
 * @param int  $expiration Seconds WordPress chose.
 * @param int  $user_id    User id.
 * @param bool $remember   Whether the login asked to be remembered.
 * @return int
 */
function mankai_portal_pro_phone_login_expiration( $expiration, $user_id, $remember ) {
	$GLOBALS['mankai_portal_pro_phone_login_mark_next'] = false;

	if ( ! $remember || ! user_can( $user_id, 'manage_options' ) ) {
		return $expiration;
	}

	$until = function_exists( 'mankai_portal_pro_phone_login_renewing_until' ) ? mankai_portal_pro_phone_login_renewing_until( $user_id ) : 0;
	if ( 0 < $until ) {
		return max( 1, $until - time() );
	}

	if ( mankai_portal_pro_phone_login_is_app_sign_in() ) {
		$GLOBALS['mankai_portal_pro_phone_login_mark_next'] = true;
		return mankai_portal_pro_phone_login_length();
	}

	return $expiration;
}

/**
 * Mark a staff app session, then clear the mark so the next login starts clean.
 *
 * @param array $session Session fields WordPress is about to store.
 * @param int   $user_id User id. WordPress passes it with the session.
 * @return array
 */
function mankai_portal_pro_phone_login_session( $session, $user_id ) {
	if ( ! is_array( $session ) ) {
		$session = array();
	}
	if ( ! empty( $GLOBALS['mankai_portal_pro_phone_login_mark_next'] ) && user_can( $user_id, 'manage_options' ) ) {
		$session['cp_phone_app'] = true;
	}
	$GLOBALS['mankai_portal_pro_phone_login_mark_next'] = false;

	return $session;
}

/**
 * Whether a stored session is a staff app login, the only kind that renews.
 *
 * @param mixed $session Session fields from WordPress's session store, or null.
 * @return bool
 */
function mankai_portal_pro_phone_login_session_is_marked( $session ) {
	return is_array( $session ) && ! empty( $session['cp_phone_app'] );
}

/**
 * Clear the staff app mark after every auth cookie is built.
 *
 * A call that already has a token never creates a session, so the session
 * filter does not run. Clearing here stops a later login in the same
 * request from inheriting the mark.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_clear_mark() {
	$GLOBALS['mankai_portal_pro_phone_login_mark_next'] = false;
}

/**
 * Pre-tick the remember box on a sign-in screen the staff app leads to.
 *
 * That is a screen reached from the app's own address, or any sign-in screen
 * in a browser that runs the CRM as an app. The script prints in the footer
 * so the checkbox is already on the page. A posted login already shows the
 * box the way the person left it.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_enqueue() {
	if ( 'GET' !== mankai_request_method() ) {
		return;
	}
	if ( ! mankai_portal_pro_phone_login_is_phone_redirect( mankai_portal_pro_phone_login_request_redirect() ) && ! mankai_portal_pro_phone_login_request_has_app_mark() ) {
		return;
	}

	$script = mankai_portal_pro_phone_login_script( 'login-remember.js' );
	if ( array() === $script ) {
		return;
	}
	wp_enqueue_script( 'mankai-phone-login-remember', $script['url'], array(), $script['version'], true );
}

/**
 * Address and version of one of this module's script files, or an empty array when it cannot be read.
 *
 * @param string $file File name in this folder.
 * @return array{url: string, version: string}|array{}
 */
function mankai_portal_pro_phone_login_script( $file ) {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return array();
	}

	$rel  = 'src/phone-app/phone-login/' . basename( (string) $file );
	$path = trailingslashit( (string) MANKAI_PORTAL_DIR ) . $rel;
	if ( ! is_readable( $path ) ) {
		return array();
	}

	$version = filemtime( $path );
	if ( false === $version ) {
		return array();
	}

	return array(
		'url'     => trailingslashit( (string) MANKAI_PORTAL_URL ) . $rel,
		'version' => (string) $version,
	);
}

/**
 * What app-mark.js is told: the cookie's name, how long it lasts, the paths
 * WordPress keeps its own login cookies under, and whether this is a phone.
 *
 * @return array<string,mixed>
 */
function mankai_portal_pro_phone_login_app_mark_data() {
	$paths = array( ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? (string) COOKIEPATH : '/' );
	if ( defined( 'SITECOOKIEPATH' ) && SITECOOKIEPATH && (string) SITECOOKIEPATH !== $paths[0] ) {
		$paths[] = (string) SITECOOKIEPATH;
	}

	return array(
		'name'   => mankai_portal_pro_phone_login_app_mark_name(),
		'maxAge' => mankai_portal_pro_phone_login_length(),
		'paths'  => $paths,
		'secure' => is_ssl(),
		'phone'  => mankai_portal_pro_phone_login_request_is_phone(),
	);
}

/**
 * Queue app-mark.js on staff CRM pages, for staff.
 *
 * The server cannot see whether a page runs as an installed app. The script
 * can, and says so in a cookie the next sign-in and the renewal read.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_enqueue_app_mark() {
	if ( ! function_exists( 'mankai_admin_portal_pwa_should_print_on_admin_host' ) || ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$script = mankai_portal_pro_phone_login_script( 'app-mark.js' );
	$json   = wp_json_encode( mankai_portal_pro_phone_login_app_mark_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	if ( array() === $script || ! is_string( $json ) ) {
		return;
	}
	wp_enqueue_script( 'mankai-phone-login-app-mark', $script['url'], array(), $script['version'], true );
	wp_add_inline_script( 'mankai-phone-login-app-mark', 'window.mankaiStaffAppMark = ' . $json . ';', 'before' );
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_filter( 'auth_cookie_expiration', 'mankai_portal_pro_phone_login_expiration', 99, 3 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_filter( 'attach_session_information', 'mankai_portal_pro_phone_login_session', 10, 2 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_action( 'set_logged_in_cookie', 'mankai_portal_pro_phone_login_clear_mark' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_action( 'login_enqueue_scripts', 'mankai_portal_pro_phone_login_enqueue' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_phone_login_enqueue_app_mark', 30 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
add_action( 'admin_init', 'mankai_portal_pro_phone_login_maybe_renew', 100 );

// "Sign out of other devices" on the account panel: its own file, with its own hooks, registered after this module's (other-devices.php).
require_once __DIR__ . '/other-devices.php';
