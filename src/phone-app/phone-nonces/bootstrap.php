<?php
/**
 * Fresh nonces for a phone-app page that stays open.
 *
 * The phone app keeps staff signed in for 90 days and the installed app brings back pages that are
 * hours or days old. A nonce lasts 12 to 24 hours and dies with its login session (a login renewal
 * swaps the session), so on such a page every save, send and in-place load answered 403, and a posted
 * form landed on WordPress's bare "The link you followed has expired" page.
 *
 * Four parts, all for signed-in staff on the phone app:
 *  1. The book. A phone page ends with the nonce actions it created, their values, and a signature
 *     per action bound to this user (mankai_portal_pro_phone_nonces_print_book()). A view loaded in place
 *     brings its own (mankai_portal_pro_phone_nonces_fragment_book()).
 *  2. The endpoint. The page's own script posts those signed actions back and gets today's values
 *     (mankai_portal_pro_phone_nonces_ajax()). It hands out nothing the page was not already given, only
 *     to a same-origin request from that user. WordPress core does the same for the REST nonce
 *     (admin-ajax.php?action=rest-nonce).
 *  3. The marker. A request from a phone page that fails a nonce check says which one in a response
 *     header, so the script (phone-nonces.js) refreshes and sends the request once more.
 *  4. The form fallback. A posted form or tapped link that WordPress refuses because its nonce has
 *     died goes back to the page it came from with a plain notice instead of the "link expired"
 *     page, and a signed-out person's form goes to sign in (mankai_portal_pro_phone_nonces_die_handler()).
 *     Every other refusal or error shows as itself.
 *
 * Off switch: define( 'MANKAI_PORTAL_PHONE_NONCE_RECOVERY', false ); in wp-config.php turns all four parts
 * off at once. No script, no book, no endpoint, no fallback: phone pages behave as they did before
 * this module, with nothing to release or deactivate.
 *
 * Loaded by src/phone-app/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the recovery runs: wp-config.php has not switched it off (MANKAI_PORTAL_PHONE_NONCE_RECOVERY set to
 * false).
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_enabled() {
	return ! defined( 'MANKAI_PORTAL_PHONE_NONCE_RECOVERY' ) || (bool) MANKAI_PORTAL_PHONE_NONCE_RECOVERY;
}

/**
 * Whether this request draws a staff CRM page, the only kind of page that gets a book.
 *
 * Decided from the address alone because it is asked while plugins load, before the phone surface
 * and the user are known. The book itself is printed only on the phone surface, for staff.
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_is_page_request() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}
	return 'GET' === mankai_request_method() && 'mankai' === mankai_request_get_key( 'page' );
}

/**
 * Whether this request loads a phone view in place (src/mobile/ajax.php), which also gets a book.
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_is_fragment_request() {
	// Which request this is; mankai_mobile_ajax_fragment() checks its nonce.
	$posted = filter_input( INPUT_POST, 'action', FILTER_UNSAFE_RAW );
	$action = is_string( $posted ) ? sanitize_key( $posted ) : '';
	return wp_doing_ajax() && 'mankai_mobile_fragment' === $action;
}

/**
 * Note each nonce action created while the page is drawn.
 *
 * WordPress has no hook in wp_create_nonce(), but the nonce_life filter runs inside it with the
 * action. The same filter runs when a nonce is verified; those calls are not recorded, so the book
 * holds only what this page was given.
 *
 * @param int        $life   Nonce lifetime in seconds. Returned unchanged.
 * @param string|int $action Nonce action, or -1.
 * @return int
 */
function mankai_portal_pro_phone_nonces_note( $life, $action = -1 ) {
	if ( mankai_portal_pro_phone_nonces_is_ours( $action ) && ! isset( $GLOBALS['mankai_portal_pro_phone_nonce_actions'][ $action ] ) && mankai_portal_pro_phone_nonces_is_creating() ) {
		$GLOBALS['mankai_portal_pro_phone_nonce_actions'][ $action ] = true;
	}
	return $life;
}

/**
 * Whether a nonce action is one the phone app keeps alive: this plugin's own, the REST nonce, and
 * the one in the account menu's Log out link.
 *
 * Any other nonce that WordPress or another plugin puts on the page is never listed or handed out.
 *
 * @param mixed $action Nonce action.
 * @return bool
 */
function mankai_portal_pro_phone_nonces_is_ours( $action ) {
	return is_string( $action ) && ( 'wp_rest' === $action || 'log-out' === $action || 1 === preg_match( '/^(?:cp[_-]|mankai)/', $action ) );
}

/**
 * Whether the nonce_life filter is running inside wp_create_nonce(), not wp_verify_nonce().
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_is_creating() {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- reads the caller's name only: wp_create_nonce() has no hook of its own.
	$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 8 );
	foreach ( $frames as $frame ) {
		$name = isset( $frame['function'] ) ? (string) $frame['function'] : '';
		if ( 'wp_create_nonce' === $name ) {
			return true;
		}
		if ( 'wp_verify_nonce' === $name ) {
			return false;
		}
	}
	return false;
}

/**
 * Signature that lets one user ask for one nonce action again.
 *
 * @param int    $user_id User the page was drawn for.
 * @param string $action  Nonce action.
 * @return string 32 hex characters.
 */
function mankai_portal_pro_phone_nonces_signature( $user_id, $action ) {
	return substr( hash_hmac( 'sha256', 'cp-phone-nonce|' . absint( $user_id ) . '|' . (string) $action, wp_salt( 'nonce' ) ), 0, 32 );
}

/**
 * Whether the signed-in user is phone-app staff and the recovery is on.
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_is_staff() {
	return is_user_logged_in() && current_user_can( 'manage_options' ) && mankai_portal_pro_phone_nonces_enabled();
}

/**
 * The book for the page being drawn: when it was drawn and [action, value, signature] rows.
 *
 * At most 300 rows, in the order the page created them.
 *
 * @return array{at:int,n:array<int,array{0:string,1:string,2:string}>}
 */
function mankai_portal_pro_phone_nonces_book() {
	$user_id = get_current_user_id();
	$actions = isset( $GLOBALS['mankai_portal_pro_phone_nonce_actions'] ) && is_array( $GLOBALS['mankai_portal_pro_phone_nonce_actions'] )
		? array_slice( array_keys( $GLOBALS['mankai_portal_pro_phone_nonce_actions'] ), 0, 300 )
		: array();
	$rows    = array();
	foreach ( $actions as $action ) {
		$action = (string) $action;
		$rows[] = array( $action, wp_create_nonce( $action ), mankai_portal_pro_phone_nonces_signature( $user_id, $action ) );
	}
	return array(
		'at' => time(),
		'n'  => $rows,
	);
}

/**
 * Print the book as data at the very end of a phone page, after every script that makes a nonce.
 *
 * @return void
 */
function mankai_portal_pro_phone_nonces_print_book() {
	static $printed = false;
	if ( $printed || ! mankai_portal_pro_phone_nonces_is_staff() ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mobile_surface' ) || ! mankai_admin_portal_is_mobile_surface() || ! wp_script_is( 'mankai-phone-nonces', 'enqueued' ) ) {
		return;
	}
	$printed = true;
	$book    = mankai_portal_pro_phone_nonces_book();
	if ( is_string( wp_json_encode( $book, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ) ) {
		echo '<script type="application/json" id="cp-phone-nonce-book">' . wp_json_encode( $book, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
	}
}

/**
 * Add the book for a view loaded in place to its answer, and say so in a header the script reads.
 *
 * @param mixed $payload What mankai_mobile_ajax_fragment() answers with.
 * @return mixed
 */
function mankai_portal_pro_phone_nonces_fragment_book( $payload ) {
	if ( is_array( $payload ) && ! headers_sent() && mankai_portal_pro_phone_nonces_is_staff() ) {
		$payload['nonceBook'] = mankai_portal_pro_phone_nonces_book();
		header( 'X-CP-Nonce-Book: 1' );
	}
	return $payload;
}

/**
 * Sentences and addresses for the page script. None of them live in the script file.
 *
 * @return array<string,mixed>
 */
function mankai_portal_pro_phone_nonces_script_data() {
	return array(
		'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
		'loginUrl' => wp_login_url(),
		'strings'  => array(
			'staleTitle' => __( 'Not saved', 'mankai-crm' ),
			'stale'      => __( 'This page was out of date, so that was not saved. It is up to date now. Please try again.', 'mankai-crm' ),
		),
	);
}

/**
 * Queue the page script on phone pages, after the phone sheet is queued.
 *
 * It loads in the head so it is in place before any other script sends a request.
 *
 * @return void
 */
function mankai_portal_pro_phone_nonces_enqueue() {
	if ( ! wp_style_is( 'mankai-mobile-render', 'enqueued' ) || ! defined( 'MANKAI_PORTAL_URL' ) || ! mankai_portal_pro_phone_nonces_is_staff() ) {
		return;
	}
	$path = __DIR__ . '/phone-nonces.js';
	$ver  = is_readable( $path ) ? (string) filemtime( $path ) : '1';
	wp_enqueue_script( 'mankai-phone-nonces', trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/phone-nonces/phone-nonces.js', array(), $ver, false );
	$json = wp_json_encode( mankai_portal_pro_phone_nonces_script_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	if ( is_string( $json ) ) {
		wp_add_inline_script( 'mankai-phone-nonces', 'window.mankaiPhoneNonces = ' . $json . ';', 'before' );
	}
}

/**
 * One request header, as plain text.
 *
 * @param string $key Key in $_SERVER, such as HTTP_ORIGIN.
 * @return string
 */
function mankai_portal_pro_phone_nonces_header( $key ) {
	return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
}

/**
 * This site's origin as a browser writes it: scheme, host, and a port that is not the default.
 *
 * @return string '' when admin_url() cannot be read.
 */
function mankai_portal_pro_phone_nonces_site_origin() {
	$parts = wp_parse_url( admin_url() );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$scheme = strtolower( (string) $parts['scheme'] );
	$origin = $scheme . '://' . strtolower( (string) $parts['host'] );
	$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
	if ( $port && ! ( 'https' === $scheme && 443 === $port ) && ! ( 'http' === $scheme && 80 === $port ) ) {
		$origin .= ':' . $port;
	}
	return $origin;
}

/**
 * Whether the request can only have come from a script on this site's own pages.
 *
 * A POST with a header no form can set, so another site cannot send it without asking first. On top
 * of that the browser's own word for where the request came from must be this site: Sec-Fetch-Site
 * (a script cannot set it) where the browser sends it, otherwise Origin.
 * The answer is never readable by another site either: this plugin adds no cross-origin headers.
 *
 * @return bool
 */
function mankai_portal_pro_phone_nonces_request_is_own_page() {
	if ( 'POST' !== strtoupper( mankai_portal_pro_phone_nonces_header( 'REQUEST_METHOD' ) ) || '1' !== mankai_portal_pro_phone_nonces_header( 'HTTP_X_CP_PHONE_NONCES' ) ) {
		return false;
	}
	$fetch_site = strtolower( mankai_portal_pro_phone_nonces_header( 'HTTP_SEC_FETCH_SITE' ) );
	if ( '' !== $fetch_site ) {
		return 'same-origin' === $fetch_site;
	}
	$origin = strtolower( untrailingslashit( mankai_portal_pro_phone_nonces_header( 'HTTP_ORIGIN' ) ) );
	return '' === $origin || mankai_portal_pro_phone_nonces_site_origin() === $origin;
}

/**
 * Today's values for the signed actions a page posts back, for this user only.
 *
 * A row whose signature was made for another user, or for another action, is skipped.
 *
 * @param array<int,mixed> $actions    Nonce actions.
 * @param array<int,mixed> $signatures Their signatures, in the same order.
 * @param int              $user_id    Signed-in user.
 * @return array<string,string> Action to nonce.
 */
function mankai_portal_pro_phone_nonces_fresh( array $actions, array $signatures, $user_id ) {
	$fresh = array();
	foreach ( array_slice( array_values( $actions ), 0, 300 ) as $i => $action ) {
		$sig = isset( $signatures[ $i ] ) && is_string( $signatures[ $i ] ) ? $signatures[ $i ] : '';
		if ( '' === $sig || ! mankai_portal_pro_phone_nonces_is_ours( $action ) ) {
			continue;
		}
		if ( hash_equals( mankai_portal_pro_phone_nonces_signature( $user_id, $action ), $sig ) ) {
			$fresh[ $action ] = wp_create_nonce( $action );
		}
	}
	return $fresh;
}

/**
 * Posted list, unslashed, one plain string per row.
 *
 * @param string $key Field name.
 * @return string[]
 */
function mankai_portal_pro_phone_nonces_posted_list( $key ) {
	// This endpoint replaces dead nonces, so it cannot ask for one: mankai_portal_pro_phone_nonces_request_is_own_page() and the row signatures guard it.
	$raw = filter_input( INPUT_POST, $key, FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY );
	$out = array();
	foreach ( is_array( $raw ) ? $raw : array() as $value ) {
		$out[] = is_string( $value ) ? sanitize_text_field( $value ) : '';
	}
	return $out;
}

/**
 * Answer a phone page that asks for fresh nonces.
 *
 * @return void
 */
function mankai_portal_pro_phone_nonces_ajax() {
	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	if ( ! mankai_portal_pro_phone_nonces_request_is_own_page() ) {
		wp_send_json_error( array( 'refused' => true ), 403 );
	}
	if ( ! mankai_portal_pro_phone_nonces_is_staff() ) {
		wp_send_json_error( array( 'refused' => true ), 403 );
	}
	$actions = mankai_portal_pro_phone_nonces_posted_list( 'a' );
	$fresh   = mankai_portal_pro_phone_nonces_fresh( $actions, mankai_portal_pro_phone_nonces_posted_list( 's' ), get_current_user_id() );
	if ( $actions && ! $fresh ) {
		// Every row was signed for somebody else: the page on screen belongs to another login.
		wp_send_json_error( array( 'reload' => true ), 409 );
	}
	wp_send_json_success(
		array(
			'at'     => time(),
			'nonces' => $fresh,
		)
	);
}

/**
 * Tell a phone page whose person is signed out, so it can send them to sign in.
 *
 * @return void
 */
function mankai_portal_pro_phone_nonces_ajax_signed_out() {
	nocache_headers();
	wp_send_json_error( array( 'signedOut' => true ), 401 );
}

/**
 * Say which nonce failed, to a phone page's own request only.
 *
 * The page script marks its requests with X-CP-Phone. The header names the action and echoes the
 * nonce the request sent, so the script knows what to replace. It carries no valid nonce.
 *
 * @param string     $nonce  Nonce that failed.
 * @param string|int $action Its action.
 * @return void
 */
function mankai_portal_pro_phone_nonces_mark_stale( $nonce, $action ) {
	if ( '1' !== mankai_portal_pro_phone_nonces_header( 'HTTP_X_CP_PHONE' ) || headers_sent() || ! is_string( $action ) || '' === $action ) {
		return;
	}
	$nonce = is_string( $nonce ) && 1 === preg_match( '/^[0-9a-f]{6,32}$/', $nonce ) ? $nonce : '';
	header( 'X-CP-Nonce-Stale: ' . rawurlencode( $action ) . ' ' . $nonce, false );
}

/**
 * Remember which nonce actions were sent and failed in this request, for the form fallback.
 *
 * @param string     $nonce  Nonce that failed.
 * @param string|int $action Its action.
 * @return void
 */
function mankai_portal_pro_phone_nonces_note_failed( $nonce, $action = -1 ) {
	if ( is_string( $action ) && '' !== $action ) {
		$GLOBALS['mankai_portal_pro_phone_nonce_failed'][ $action ] = true;
	}
}

/**
 * Note whether WordPress is about to refuse this request because of a dead nonce.
 *
 * WordPress's check_admin_referer() fires this hook with its result and, when that is false, prints
 * the "link expired" page on its next line. Only then is the request dying because of the nonce: the nonce
 * for this very action was sent and did not pass. A nonce that failed earlier and was let through,
 * a nonce that was never sent, a permission refusal, any other error: none of those counts, and
 * each later check replaces the answer. Log out is left to WordPress, which asks "Do you really
 * want to log out?".
 *
 * @param string|int $action Nonce action, or -1.
 * @param int|false  $result Result of the check.
 * @return void
 */
function mankai_portal_pro_phone_nonces_arm( $action, $result ) {
	$GLOBALS['mankai_portal_pro_phone_nonce_dying'] = false === $result && is_string( $action ) && 'log-out' !== $action
		&& ! empty( $GLOBALS['mankai_portal_pro_phone_nonce_failed'][ $action ] );
}

/**
 * Whether a posted form or a tapped link came from a phone-app page of this site.
 *
 * @return string The page's address when it did, otherwise ''.
 */
function mankai_portal_pro_phone_nonces_phone_referer() {
	$referer = wp_get_raw_referer();
	if ( ! is_string( $referer ) || '' === $referer || ! wp_is_mobile() ) {
		return '';
	}
	$referer = wp_validate_redirect( $referer, '' );
	$parts   = '' !== $referer ? wp_parse_url( $referer ) : false;
	$admin   = wp_parse_url( admin_url( 'admin.php' ) );
	if ( ! is_array( $parts ) || ! is_array( $admin ) || ( $parts['path'] ?? '' ) !== ( $admin['path'] ?? '/' ) ) {
		return '';
	}
	$query = array();
	wp_parse_str( (string) ( $parts['query'] ?? '' ), $query );
	return ( isset( $query['page'] ) && 'mankai' === $query['page'] ) ? $referer : '';
}

/**
 * Which way out a request that is about to die may have: 'stale', 'sign-in', or '' for none.
 *
 *  - 'stale': WordPress is refusing signed-in staff because the nonce they sent has died
 *    (mankai_portal_pro_phone_nonces_arm()).
 *  - 'sign-in': nobody is signed in and a form was posted to admin-post.php.
 * A request that already carries cp_stale is left alone, so the way back can never loop.
 *
 * @return string
 */
function mankai_portal_pro_phone_nonces_fallback_kind() {
	// Before init nobody is signed in yet and the redirect functions are not loaded: WordPress's own answer stands.
	if ( ! did_action( 'init' ) || wp_doing_ajax() || headers_sent() || mankai_request_has_get( 'cp_stale' ) ) {
		return '';
	}
	if ( ! is_user_logged_in() ) {
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		return 'admin-post.php' === $pagenow ? 'sign-in' : '';
	}
	return ! empty( $GLOBALS['mankai_portal_pro_phone_nonce_dying'] ) && mankai_portal_pro_phone_nonces_is_staff() ? 'stale' : '';
}

/**
 * Where a posted phone form or a tapped phone link goes instead of WordPress's error page, or ''.
 *
 * The page that is dying has to be the one the way out is for: WordPress's "link expired" page is
 * a 403, and admin-post.php ends a signed-out form with an empty 400. A permission refusal, a
 * message from the handler, any other error: those show as themselves.
 *
 * @param int    $response Status the dying page was given.
 * @param string $message  What it was going to say.
 * @return string
 */
function mankai_portal_pro_phone_nonces_fallback_url( $response, $message ) {
	$kind = mankai_portal_pro_phone_nonces_fallback_kind();
	$fits = ( 'stale' === $kind && 403 === (int) $response ) || ( 'sign-in' === $kind && 400 === (int) $response && '' === $message );
	$back = $fits ? mankai_portal_pro_phone_nonces_phone_referer() : '';
	if ( '' === $back ) {
		return '';
	}
	return 'sign-in' === $kind ? wp_login_url( $back ) : add_query_arg( 'cp_stale', '1', remove_query_arg( 'cp_stale', $back ) );
}

/**
 * Step in front of WordPress's error page when this request may have a way out.
 *
 * WordPress would print "The link you followed has expired" (or nothing at all for a signed-out
 * form), a dead end inside the installed app. Nothing is saved either way: the request is refused.
 *
 * @param callable $handler The handler that would print the page.
 * @return callable
 */
function mankai_portal_pro_phone_nonces_die_handler( $handler ) {
	if ( '' === mankai_portal_pro_phone_nonces_fallback_kind() ) {
		return $handler;
	}
	$GLOBALS['mankai_portal_pro_phone_nonce_next_handler'] = $handler;
	return 'mankai_portal_pro_phone_nonces_die_redirect';
}

/**
 * Leave by the way out when the dying page is the one it is for; otherwise print the page as it was.
 *
 * @param string|WP_Error  $message What wp_die() was given.
 * @param string|int       $title   Its title.
 * @param string|array|int $args    Its arguments.
 * @return void
 */
function mankai_portal_pro_phone_nonces_die_redirect( $message = '', $title = '', $args = array() ) {
	$response = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : ( is_int( $args ) ? $args : 0 );
	$url      = mankai_portal_pro_phone_nonces_fallback_url( $response, is_string( $message ) ? trim( $message ) : '?' );
	if ( '' !== $url && wp_safe_redirect( $url ) ) {
		exit;
	}
	$next = isset( $GLOBALS['mankai_portal_pro_phone_nonce_next_handler'] ) ? $GLOBALS['mankai_portal_pro_phone_nonce_next_handler'] : '';
	call_user_func( is_callable( $next ) ? $next : '_default_wp_die_handler', $message, $title, $args );
}

if ( mankai_portal_pro_phone_nonces_enabled() ) {
	if ( mankai_portal_pro_phone_nonces_is_page_request() || mankai_portal_pro_phone_nonces_is_fragment_request() ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		add_filter( 'nonce_life', 'mankai_portal_pro_phone_nonces_note', 10, 2 );
	}
	add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_phone_nonces_enqueue', 30 );
	add_action( 'admin_print_footer_scripts', 'mankai_portal_pro_phone_nonces_print_book', 99999 );
	add_filter( 'mankai_mobile_fragment_payload', 'mankai_portal_pro_phone_nonces_fragment_book' );
	add_action( 'wp_ajax_mankai_phone_nonces', 'mankai_portal_pro_phone_nonces_ajax' );
	add_action( 'wp_ajax_nopriv_mankai_phone_nonces', 'mankai_portal_pro_phone_nonces_ajax_signed_out' );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	add_action( 'wp_verify_nonce_failed', 'mankai_portal_pro_phone_nonces_mark_stale', 10, 2 );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	add_action( 'wp_verify_nonce_failed', 'mankai_portal_pro_phone_nonces_note_failed', 11, 2 );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	add_action( 'check_admin_referer', 'mankai_portal_pro_phone_nonces_arm', 10, 2 );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	add_filter( 'wp_die_handler', 'mankai_portal_pro_phone_nonces_die_handler', 20 );
}
