<?php
/**
 * Remembered list state: a staff list opens on the filters, sort and tab it was last left on, the
 * Calendar on the view (Month, Day or List) it was last on, and Settings on its last page.
 *
 * How it works, in one document load: assets/js/list-memory.js writes the view to a small cookie
 * (mankai_list_view, sent to the site's own paths so the CRM's data requests read it too: admin-ajax.php and
 * the REST API) as soon as the view changes and when the visitor leaves a list. On the next plain visit
 * (admin.php?page=mankai&route=<route> and nothing else) mankai_admin_portal_list_memory_apply() reads
 * it before the page is built and adds the remembered query to the request, so the server renders the
 * remembered view the first time. The script then puts the same address in the address bar.
 *
 * Which visits restore:
 * - A plain visit from anywhere else (the top nav, an editor's Close, a breadcrumb, the command palette,
 *   a typed or bookmarked address, an email link to the bare list): the remembered view.
 * - An address that names anything more (a filter, a record, a search, a page, a notice): exactly what
 *   it names. It is not remembered unless the visitor then changes the view.
 * - The list's own plain address opened from the list itself (its nav link, Clear filters as a link):
 *   the default view, and the memory is dropped. "From the list itself" is a previous page that is this
 *   route with only its page and route, the keys it remembers, a search, a page number or the list's
 *   own record id; a previous page that is one of its editors (a record open for edit) is not.
 * - Requests that are not page visits (the in-place list reloads, embeds, phones): untouched. A list the
 *   browser draws (src/app/list-memory.php) reads and writes the same cookie through its data requests,
 *   and on such a page the script keeps its hands off (the list's resource owns the memory there).
 * - A remembered value that can no longer be used (a Settings page this site does not have, because the
 *   free build has no Tips page or the page was retired) is dropped, never followed; and a restore is
 *   marked (mankai_list_memory_sent) until the restored page has loaded, so a visit that arrives plain
 *   again while the mark is still there is shown as it is: a restore never redirects twice in a row.
 * Only filters, sort and tab are kept, never a page number, search words, a date range or a person.
 * A route that is not in the table below remembers nothing.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_admin_portal_list_memory_apply', -1 );
add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_list_memory_enqueue', 20 );

/**
 * The cookie the script keeps the remembered views in (one JSON object, route => view), on the site's path.
 */
const MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE = 'mankai_list_view';

/**
 * The views cookie's name while it was only sent to admin.php: read once to carry the views over, then cleared.
 */
const MANKAI_ADMIN_PORTAL_LIST_MEMORY_PREVIOUS_COOKIE = 'mankai_list_memory';

/**
 * The mark that says a restore was sent and its page has not loaded yet (the script clears it on load).
 */
const MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT = 'mankai_list_memory_sent';

/**
 * The first name of the cookie, cleared once where it is still found.
 */
const MANKAI_ADMIN_PORTAL_LIST_MEMORY_OLD_COOKIE = 'cp_list_memory';

/**
 * The routes that remember a view, and what each remembers.
 *
 * Each entry: 'keys' (the query keys that make up the view), and optionally 'always' (true: the
 * last page seen is remembered even when it was reached by a link, as Settings does), 'calendar'
 * (true: the route remembers Month, Day or List instead of query keys), 'editor' (query keys that
 * open a record's editor on the route's own address: leaving that page keeps the list's memory) or
 * 'path' (true: the view is
 * the page named after the route, as in settings/payments; 'home' is the page a plain visit shows;
 * 'pages' names the function that lists the pages this site has, and only those are ever restored).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_admin_portal_list_memory_routes() {
	// The sessions, invoices, quotes and print orders workspaces share one list; its tabs are the view.
	$workspace = array( 'keys' => array( 'cp_view' ) );
	// A date range, a person (client or user) and the page number are left out on purpose: a stale range or person
	// hides rows the studio then thinks are missing, and a person is a link from that person's page, not a filter.
	$routes = array(
		'sessions'                  => $workspace,
		'invoices'                  => $workspace,
		'quotes'                    => $workspace,
		'print-orders'              => $workspace,
		'users'                     => array(
			'keys'   => array( 'cp_type', 'cp_users_sort', 'cp_users_order' ),
			'editor' => array( 'cp_edit_user' ),
		),
		'galleries'                 => array(
			'keys'   => array( 'cp_gal_stage', 'cp_gal_sort', 'cp_gal_type', 'cp_gal_mode' ),
			'editor' => array( 'cp_edit_gallery', 'cp_add_gallery' ),
		),
		'session-types'             => array(
			'keys'   => array( 'cp_st_window' ),
			'editor' => array( 'cp_edit_st' ),
		),
		'payment-records'           => array( 'keys' => array( 'cp_pr_status', 'cp_pr_method' ) ),
		'expenses'                  => array(
			'keys'   => array( 'cp_ex_cat' ),
			'editor' => array( 'cp_ex_edit' ),
		),
		'coupons'                   => array( 'keys' => array( 'cp_cpn_status', 'cp_cpn_applies' ) ),
		'gift-cards'                => array( 'keys' => array( 'cp_gc_status' ) ),
		'workflows'                 => array(
			'keys'   => array( 'wf_tab', 'cp_wf_trigger', 'cp_wf_enabled', 'cp_wf_issues' ),
			'editor' => array( 'cp_wf_edit', 'wf_id', 'cp_wf_new' ),
		),
		'doc-templates'             => array(
			'keys'   => array( 'cp_doc_cat' ),
			'editor' => array( 'edit', 'library' ),
		),
		'email-customizer'          => array(
			'keys'   => array( 'ec_tab', 'cp_ec_enabled' ),
			'editor' => array( 'ec_edit', 'ec_design', 'ec_new' ),
		),
		'activity'                  => array( 'keys' => array( 'cp_act_by', 'cp_act_kind' ) ),
		'print-products'            => array(
			'keys'   => array( 'cp_shop_state' ),
			'editor' => array( 'shop' ),
		),
		'website-public-galleries'  => array(
			'keys'   => array( 'cp_filter_status', 'cp_filter_category', 'cp_sort' ),
			'editor' => array( 'mk_new', 'mk_post' ),
		),
		'website-session-offerings' => array(
			'keys'   => array( 'cp_filter_status', 'cp_filter_category', 'cp_sort' ),
			'editor' => array( 'mk_new', 'mk_post' ),
		),
		'website-blog'              => array(
			'keys'   => array( 'cp_filter_status', 'cp_sort' ),
			'editor' => array( 'mk_new', 'mk_post' ),
		),
		'website-testimonials'      => array( 'keys' => array( 'cp_filter_status', 'cp_filter_rating' ) ),
		'calendar'                  => array( 'calendar' => true ),
		'settings'                  => array(
			'path'   => true,
			'home'   => 'general',
			'always' => true,
			'pages'  => 'mankai_admin_portal_settings_tabs_ordered', // The pages this site has right now (free or Pro); the rest are never followed.
		),
	);
	/**
	 * Filters the routes that remember a list view.
	 *
	 * @param array<string,array<string,mixed>> $routes Route slug => 'keys' (query keys), 'always', 'calendar', 'path', 'home'.
	 */
	$routes = apply_filters( 'mankai_admin_portal_list_memory_routes', $routes );
	return is_array( $routes ) ? $routes : array();
}

/**
 * The table's entry for a route (a path-style route such as settings/payments belongs to the route it starts with).
 *
 * @param string                            $route  The route as requested.
 * @param array<string,array<string,mixed>> $routes The table (mankai_admin_portal_list_memory_routes()).
 * @return array{0:string,1:array<string,mixed>}|array{} The entry's name and entry, or nothing.
 */
function mankai_admin_portal_list_memory_entry( $route, array $routes ) {
	$route = strtolower( trim( (string) $route, '/' ) );
	$name  = $route;
	if ( ! isset( $routes[ $name ] ) && false !== strpos( $route, '/' ) ) {
		$name = (string) strstr( $route, '/', true );
		if ( empty( $routes[ $name ]['path'] ) ) {
			return array();
		}
	}
	return '' !== $name && isset( $routes[ $name ] ) && is_array( $routes[ $name ] ) ? array( $name, $routes[ $name ] ) : array();
}

/**
 * Whether a query key belongs to the list page itself rather than to one of its editors: its search,
 * its page number, or the id of the record the workspace shows beside it.
 *
 * @param string $key A query key.
 * @return bool
 */
function mankai_admin_portal_list_memory_is_incidental( $key ) {
	return 1 === preg_match( '/(search|page|paged|_q|_id)$/', (string) $key );
}

/**
 * Whether the previous page was the list itself (so opening its plain address asks for the default view).
 *
 * @param array<string,string>|null $from  The previous page's query when it was a staff screen, else null.
 * @param string                    $name  The route entry's name.
 * @param array<string,mixed>       $entry The route entry.
 * @return bool
 */
function mankai_admin_portal_list_memory_from_list( $from, $name, array $entry ) {
	if ( ! is_array( $from ) ) {
		return false;
	}
	$route = strtolower( trim( (string) ( $from['route'] ?? '' ), '/' ) );
	$same  = ! empty( $entry['path'] ) ? ( $route === $name || 0 === strpos( $route, $name . '/' ) ) : $route === $name;
	if ( ! $same ) {
		return false;
	}
	$keys = array_map( 'strval', (array) ( $entry['keys'] ?? array() ) );
	foreach ( array_keys( $from ) as $key ) {
		$key = (string) $key;
		if ( 'page' !== $key && 'route' !== $key && ! in_array( $key, $keys, true ) && ! mankai_admin_portal_list_memory_is_incidental( $key ) ) {
			return false;
		}
	}
	return true;
}

/**
 * What a plain visit to a route is sent to: the remembered query, or the remembered page of a path-style route.
 *
 * @param array<string,string>      $get   The request's query, unslashed.
 * @param string                    $name  The route entry's name.
 * @param array<string,mixed>       $entry The route entry.
 * @param string                    $saved The remembered value for this route (a query string, or a page name).
 * @param array<string,string>|null $from  The previous page's query when it was a staff screen, else null.
 * @param string[]|null             $pages The pages the site has (path-style routes); null when unknown, and then none is followed.
 * @return array<string,string> Query args to set (for a path-style route, its route); empty to leave the visit as it is.
 */
function mankai_admin_portal_list_memory_resolve( array $get, $name, array $entry, $saved, $from, $pages = null ) {
	$saved = (string) $saved;
	if ( '' === $saved || ! empty( $entry['calendar'] ) ) {
		return array();
	}
	foreach ( array_keys( $get ) as $key ) {
		if ( 'page' !== (string) $key && 'route' !== (string) $key ) {
			return array(); // The address names something: it wins.
		}
	}
	if ( ! empty( $entry['path'] ) ) {
		$page  = strtolower( $saved );
		$home  = (string) ( $entry['home'] ?? '' );
		$route = strtolower( trim( (string) ( $get['route'] ?? '' ), '/' ) );
		if ( ! mankai_admin_portal_list_memory_usable( $entry, $saved, $pages ) || $page === $home || $route !== $name || mankai_admin_portal_list_memory_from_list( $from, $name, $entry ) ) {
			return array();
		}
		return array( 'route' => $name . '/' . $page );
	}
	if ( mankai_admin_portal_list_memory_from_list( $from, $name, $entry ) ) {
		return array(); // Opened from the list itself: the default view was asked for.
	}
	$out = array();
	parse_str( $saved, $wanted );
	foreach ( (array) ( $entry['keys'] ?? array() ) as $key ) {
		$value = $wanted[ $key ] ?? '';
		if ( is_string( $value ) && '' !== $value && strlen( $value ) <= 120 && 1 !== preg_match( '/[\x00-\x1f]/', $value ) ) {
			$out[ (string) $key ] = $value;
		}
	}
	return $out;
}

/**
 * Whether a remembered value can still be followed: a path-style route's page must be one the site has
 * right now; a query-style route needs at least one of its keys.
 *
 * @param array<string,mixed> $entry The route entry.
 * @param string              $saved The remembered value.
 * @param string[]|null       $pages The pages the site has (path-style routes).
 * @return bool
 */
function mankai_admin_portal_list_memory_usable( array $entry, $saved, $pages ) {
	$saved = strtolower( (string) $saved );
	if ( ! empty( $entry['path'] ) ) {
		return 1 === preg_match( '/^[a-z0-9_-]{1,60}$/', $saved ) && is_array( $pages ) && in_array( $saved, $pages, true );
	}
	if ( ! empty( $entry['calendar'] ) ) {
		return in_array( $saved, array( 'month', 'day', 'list' ), true );
	}
	parse_str( (string) $saved, $wanted );
	foreach ( (array) ( $entry['keys'] ?? array() ) as $key ) {
		if ( isset( $wanted[ $key ] ) && is_string( $wanted[ $key ] ) && '' !== $wanted[ $key ] ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a restore was sent for this route and its page has not loaded since (the visit that arrives
 * plain again must be shown as it is, not sent a second time).
 *
 * @param string $sent The mark's value (a route entry name), or ''.
 * @param string $name The route entry's name.
 * @return bool
 */
function mankai_admin_portal_list_memory_restore_pending( $sent, $name ) {
	return '' !== (string) $sent && (string) $sent === (string) $name;
}

/**
 * The remembered view of a calendar visit: Month, Day or List (a link to one day keeps its own Day).
 *
 * @param array<string,string> $get   The request's query, unslashed.
 * @param string               $saved The remembered view.
 * @return string month, day or list.
 */
function mankai_admin_portal_list_memory_calendar_view( array $get, $saved ) {
	$saved = (string) $saved;
	return ! isset( $get['cp_cal_day'] ) && in_array( $saved, array( 'day', 'list' ), true ) ? $saved : 'month';
}

/**
 * The views the cookie holds.
 *
 * @return array<string,string> Route entry name => remembered value.
 */
function mankai_admin_portal_list_memory_saved() {
	$name = isset( $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE ] ) ? MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE : MANKAI_ADMIN_PORTAL_LIST_MEMORY_PREVIOUS_COOKIE;
	$raw  = isset( $_COOKIE[ $name ] ) ? wp_unslash( (string) $_COOKIE[ $name ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and checked value by value where it is used.
	$data = '' !== $raw ? json_decode( $raw, true ) : null;
	$out  = array();
	foreach ( is_array( $data ) ? $data : array() as $route => $value ) {
		if ( is_string( $value ) && strlen( $value ) <= 400 ) {
			$out[ (string) $route ] = $value;
		}
	}
	return $out;
}

/**
 * The calendar view this visit opens on (what the page renders and what its script starts with).
 *
 * @return string month, day or list.
 */
function mankai_admin_portal_list_memory_calendar_current() {
	$saved = mankai_admin_portal_list_memory_saved();
	$get   = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the presence of one key is read.
	return mankai_admin_portal_list_memory_calendar_view( is_array( $get ) ? $get : array(), $saved['calendar'] ?? '' );
}

/**
 * The previous page's query when it was a staff screen on this site.
 *
 * @return array<string,string>|null Null when there is no referrer or it is somewhere else.
 */
function mankai_admin_portal_list_memory_referrer() {
	$ref = isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed and compared.
	if ( '' === $ref ) {
		return null;
	}
	$parts = wp_parse_url( $ref );
	$mine  = wp_parse_url( admin_url( 'admin.php' ) );
	if ( ! is_array( $parts ) || ! is_array( $mine ) || ( $parts['host'] ?? '' ) !== ( $mine['host'] ?? '' ) || ( $parts['path'] ?? '' ) !== ( $mine['path'] ?? '' ) ) {
		return null;
	}
	parse_str( (string) ( $parts['query'] ?? '' ), $query );
	return array_map( 'strval', array_filter( $query, 'is_scalar' ) );
}

/**
 * Whether this request is a visit to a staff page that restoring may touch: a browser navigation
 * to admin.php?page=mankai, not an in-place list reload, an embed, a phone or an AJAX call.
 *
 * @return bool
 */
function mankai_admin_portal_list_memory_is_page_visit() {
	$server = $_SERVER; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with fixed words.
	if ( 'GET' !== ( $server['REQUEST_METHOD'] ?? '' ) || ! empty( $server['HTTP_X_CP_LIVE'] ) ) {
		return false;
	}
	// A navigation is destination "document"; the browser's prerender of a nav link (it makes the plain visit
	// ahead of the click) says "empty". An iframe (an embed) and a fetch() are neither.
	$mode = (string) ( $server['HTTP_SEC_FETCH_MODE'] ?? 'navigate' );
	$dest = (string) ( $server['HTTP_SEC_FETCH_DEST'] ?? 'document' );
	if ( 'navigate' !== $mode || ! in_array( $dest, array( 'document', 'empty' ), true ) ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_request_is_mobile_ua' ) && mankai_admin_portal_request_is_mobile_ua() ) {
		return false;
	}
	return function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) && mankai_admin_portal_is_mankai_admin_request() && current_user_can( 'manage_options' );
}

/**
 * The path the views cookie is set on: the part the site's front (the REST API) and its admin
 * (admin.php, admin-ajax.php) have in common, so a page and the CRM's data requests all receive it.
 *
 * @return string
 */
function mankai_admin_portal_list_memory_view_path() {
	$a = defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/';
	$b = defined( 'SITECOOKIEPATH' ) ? (string) SITECOOKIEPATH : '/';
	$i   = 0;
	$max = min( strlen( $a ), strlen( $b ) );
	while ( $i < $max && $a[ $i ] === $b[ $i ] ) {
		++$i;
	}
	$common = substr( $a, 0, $i );
	return '' === $common ? '/' : substr( $common, 0, (int) strrpos( $common, '/' ) + 1 );
}

/**
 * Set or clear one of this feature's cookies: the views cookie on the site's path
 * (mankai_admin_portal_list_memory_view_path()), the others on admin.php only. The script reads and writes
 * the same ones. A value of '' with a past expiry clears it.
 *
 * @param string $name    Cookie name.
 * @param string $value   Its value (percent-encoded here, as the script does).
 * @param int    $expires Expiry time; in the past to clear.
 * @return void
 */
function mankai_admin_portal_list_memory_set_cookie( $name, $value, $expires ) {
	if ( headers_sent() ) {
		return;
	}
	setrawcookie(
		$name,
		rawurlencode( $value ),
		array(
			'expires'  => $expires,
			'path'     => MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE === $name ? mankai_admin_portal_list_memory_view_path() : (string) wp_parse_url( admin_url( 'admin.php' ), PHP_URL_PATH ),
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		)
	);
}

/**
 * Take a remembered value out of the cookie (it can no longer be used).
 *
 * @param array<string,string> $saved The views the cookie holds.
 * @param string               $name  The route entry's name.
 * @return void
 */
function mankai_admin_portal_list_memory_drop( array $saved, $name ) {
	unset( $saved[ $name ] );
	$empty = ! $saved;
	mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE, $empty ? '' : (string) wp_json_encode( $saved ), $empty ? time() - 3600 : time() + YEAR_IN_SECONDS );
}

/**
 * Before the page is built: a plain visit to a list that has a remembered view is given that view's
 * query, as if the address had carried it. The script puts the same address in the address bar.
 *
 * @return void
 */
function mankai_admin_portal_list_memory_apply() {
	if ( ! mankai_admin_portal_list_memory_is_page_visit() || ! function_exists( 'mankai_admin_portal_parse_admin_route_query' ) ) {
		return;
	}
	if ( isset( $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_OLD_COOKIE ] ) ) {
		mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_OLD_COOKIE, '', time() - 3600 ); // The first name of the cookie: cleared once.
	}
	if ( isset( $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_PREVIOUS_COOKIE ] ) ) {
		// The views cookie was sent to admin.php only: carry its views to the site-wide one, then clear it.
		if ( ! isset( $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE ] ) && mankai_admin_portal_list_memory_saved() ) {
			$carried = mankai_admin_portal_list_memory_saved();
			mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE, (string) wp_json_encode( $carried ), time() + YEAR_IN_SECONDS );
			$_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE ] = wp_slash( (string) wp_json_encode( $carried ) );
		}
		mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_PREVIOUS_COOKIE, '', time() - 3600 );
	}
	$found = mankai_admin_portal_list_memory_entry( mankai_admin_portal_list_memory_route(), mankai_admin_portal_list_memory_routes() );
	if ( ! $found ) {
		return;
	}
	list( $name, $entry ) = $found;
	$sent                 = isset( $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT ] ) ? sanitize_key( wp_unslash( (string) $_COOKIE[ MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT ] ) ) : '';
	if ( mankai_admin_portal_list_memory_restore_pending( $sent, $name ) ) {
		// The last restore for this route never landed (its page sent the visitor back here): show this visit as it is.
		mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT, '', time() - 3600 );
		return;
	}
	$saved = mankai_admin_portal_list_memory_saved();
	$pages = is_callable( $entry['pages'] ?? null ) ? array_map( 'strval', (array) call_user_func( $entry['pages'] ) ) : null;
	if ( isset( $saved[ $name ] ) && ! mankai_admin_portal_list_memory_usable( $entry, $saved[ $name ], $pages ) ) {
		mankai_admin_portal_list_memory_drop( $saved, $name ); // Stale: a page this site does not have (or a key it no longer remembers).
		return;
	}
	$get  = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and plainness only; the values come from the cookie checked in resolve().
	$args = mankai_admin_portal_list_memory_resolve( is_array( $get ) ? array_map( 'strval', array_filter( $get, 'is_scalar' ) ) : array(), $name, $entry, $saved[ $name ] ?? '', mankai_admin_portal_list_memory_referrer(), $pages );
	if ( ! $args ) {
		return;
	}
	mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT, $name, time() + 60 ); // Cleared by the script when the restored page loads.
	foreach ( $args as $key => $value ) {
		$_GET[ $key ]     = wp_slash( $value );
		$_REQUEST[ $key ] = wp_slash( $value );
	}
	$query                                 = str_replace( '%2F', '/', http_build_query( array_merge( (array) $get, $args ), '', '&', PHP_QUERY_RFC3986 ) ); // A page of a path-style route keeps its slash (settings/payments).
	$_SERVER['QUERY_STRING']               = $query; // The page's own links and add_query_arg() build from the address.
	$_SERVER['REQUEST_URI']                = strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '?' ) . '?' . $query; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- only its path is kept.
	$GLOBALS['mankai_list_memory_applied'] = $query;
}

/**
 * The route as requested (lower case, slashes kept).
 *
 * @return string
 */
function mankai_admin_portal_list_memory_route() {
	return mankai_admin_portal_parse_admin_route_query();
}

/**
 * Load the memory script in the head of a staff list page, with the route's keys and, when the
 * server just restored a view, its address.
 *
 * @return void
 */
function mankai_admin_portal_list_memory_enqueue() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'mankai_admin_portal_parse_admin_route_query' ) ) {
		return;
	}
	$found = mankai_admin_portal_list_memory_entry( mankai_admin_portal_list_memory_route(), mankai_admin_portal_list_memory_routes() );
	if ( ! $found ) {
		return;
	}
	list( $name, $entry ) = $found;
	$rel                  = 'assets/js/list-memory.js';
	wp_enqueue_script( 'mankai-list-memory', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), mankai_portal_get_asset_version( $rel ), false );
	wp_localize_script(
		'mankai-list-memory',
		'cpListMemoryCfg',
		array(
			'route'      => $name,
			'keys'       => array_values( array_map( 'strval', (array) ( $entry['keys'] ?? array() ) ) ),
			'editor'     => array_values( array_map( 'strval', (array) ( $entry['editor'] ?? array() ) ) ),
			'always'     => ! empty( $entry['always'] ),
			'calendar'   => ! empty( $entry['calendar'] ),
			'path'       => ! empty( $entry['path'] ),
			'home'       => (string) ( $entry['home'] ?? '' ),
			'cookie'     => MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE,
			'sentCookie' => MANKAI_ADMIN_PORTAL_LIST_MEMORY_SENT,
			'oldCookie'  => array( MANKAI_ADMIN_PORTAL_LIST_MEMORY_OLD_COOKIE, MANKAI_ADMIN_PORTAL_LIST_MEMORY_PREVIOUS_COOKIE ),
			'cookiePath' => (string) wp_parse_url( admin_url( 'admin.php' ), PHP_URL_PATH ),
			'viewPath'   => mankai_admin_portal_list_memory_view_path(),
			'restored'   => (string) ( $GLOBALS['mankai_list_memory_applied'] ?? '' ),
		)
	);
}
