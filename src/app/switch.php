<?php
/**
 * Which renderer draws a route: the screens registered for the browser, and the switch per route.
 *
 * A route is drawn by the browser only when a screen is registered for it and the route is on. Off, the page is
 * exactly today's PHP page. mankai_app_route_is_on() decides, in this order: no screen, off; staff asking with
 * `mankai_app=0` or `mankai_app=1` in the address, that; the whole site switched off (the System Health row, or
 * `MANKAI_APP_OFF` in wp-config.php: src/app/site-switch.php), off; a site that has stored the option
 * `mankai_app_routes`, exactly the routes it names (an empty list is none); a site that has never stored it, every
 * registered screen except the ones held back (mankai_app_held_back_routes()). The `mankai_app_route_is_on` filter
 * has the last word.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';
require_once __DIR__ . '/memo.php';

/**
 * Who the browser-drawn app is for: staff, who manage the studio. The one definition, used by both doors, the
 * page, the switch and the nonce refresh.
 *
 * @return bool
 */
function mankai_app_is_staff() {
	return current_user_can( 'manage_options' );
}

/**
 * A route name as the switch keeps it: lowercase segments of letters, digits, - and _, joined by /.
 *
 * @param mixed $raw Route name.
 * @return string The name, or '' when it is not one.
 */
function mankai_app_route_name( $raw ) {
	$name = is_scalar( $raw ) ? strtolower( trim( (string) $raw, " \t\n\r\0\x0B/" ) ) : '';
	return 1 === preg_match( '#^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$#', $name ) ? $name : '';
}

/**
 * The Overview's screen name. Its route is the empty one (the CRM's own address, no `route`), and an empty name is no
 * screen, so it is registered and switched as `_dashboard`, the key its stylesheet bundle already has.
 *
 * @return string
 */
function mankai_app_home_screen() {
	return '_dashboard';
}

/**
 * The screen that draws a route of the shell: the route itself, or the Overview's screen for the empty route.
 *
 * @param mixed $route The shell's route slug.
 * @return string Screen name ('' when it is not one).
 */
function mankai_app_screen_of_route( $route ) {
	$route = is_scalar( $route ) ? trim( (string) $route, " \t\n\r\0\x0B/" ) : '';
	if ( '' === $route ) {
		return mankai_app_home_screen();
	}
	$name = mankai_app_route_name( $route );
	foreach ( mankai_app_screens() as $screen => $def ) {
		// A screen for a route's page with a key in the address (the form builder is the Forms route with cp_edit_form; the template editor is the Documents route with edit or new).
		if ( $def['page'] && $def['page']['route'] === $name && array_intersect( $def['page']['query'], mankai_request_get_names() ) ) {
			return $screen;
		}
	}
	// A route that carries a record's number (conversations/12) is the screen that reads the number as a query key.
	if ( 1 === preg_match( '#^([a-z0-9_-]+)/[0-9]+$#', $name, $parts ) && '' !== mankai_app_screen_path_param( $parts[1] ) ) {
		return $parts[1];
	}
	return $name;
}

/**
 * The query key a screen reads the number of its route for (route=conversations/12 is conversation=12), or ''.
 *
 * @param string $screen Screen name.
 * @return string
 */
function mankai_app_screen_path_param( $screen ) {
	$screens = mankai_app_screens();
	return isset( $screens[ $screen ] ) ? (string) $screens[ $screen ]['path_param'] : '';
}

/**
 * The shell's route slug a screen stands for: the empty route for the Overview's screen, else the screen's name.
 *
 * @param string $screen Screen name.
 * @return string Route slug.
 */
function mankai_app_route_of_screen( $screen ) {
	if ( mankai_app_home_screen() === (string) $screen ) {
		return '';
	}
	$screens = mankai_app_screens();
	return isset( $screens[ (string) $screen ] ) && '' !== $screens[ (string) $screen ]['shell_route'] ? $screens[ (string) $screen ]['shell_route'] : (string) $screen;
}

/**
 * Every screen registered for the browser, each with all its parts filled in.
 *
 * A screen is registered through the `mankai_app_screens` filter, route name => what it needs:
 *  - `chunk`      its key in the manifest's `screens` (assets/js/dist/app/manifest.json); the route by default.
 *  - `css_route`  the route whose stylesheet bundle it uses; the route by default.
 *  - `body_class` the body class the page's rules are scoped by; `cp-admin-portal--<route>` by default.
 *  - `title`      the document title; the route map's title by default.
 *  - `first`      the operations whose results are printed with the page (`window.mankaiApp.first`), each
 *                 [ id, resource, op ]. Their arguments are the page address's query, each operation keeping
 *                 only the arguments it declares.
 *  - `early`      true when the route has an early action (admin_init) the screen has not taken over: a visit to
 *                 it is then a page load.
 *  - `page`       { route, query }: the screen draws that route's page when the address has that key, or any one of
 *                 those keys when `query` is a list (the form builder: route `forms`, key `cp_edit_form`; the template
 *                 editor: route `doc-templates`, keys `edit` and `new`). `shell_route` is the route whose shell it is drawn in,
 *                 and `editor` says it is an editor, a shell of its own (a visit to or from it is a page load).
 *  - `scripts`    the existing behaviour scripts it reuses, by name (mankai_app_reused_scripts()).
 *  - `chunk_url` and `chunk_file`: for a screen registered from outside the free plugin, its chunk's absolute
 *                 address and the file on disk it is served from (checked to exist), in place of `chunk`
 *                 (mankai_app_module_chunk() reads them from the folder's own build).
 *  - `styles`     the stylesheets it needs beyond its route bundle, each `handle`, `src`, `ver`, `deps`
 *                 (src/app/screen-assets.php).
 *
 * A screen is kept only for a route that has an entry in the stylesheet bundle map
 * (assets/css/staff-css-bundles.json): without one an in-place visit would draw it unstyled. A screen that carries
 * its own `chunk_url` and `styles` (an add-on's, mankai_api_app_module()) is kept whatever its route.
 *
 * @return array<string,array{chunk:string,css_route:string,body_class:string,title:string,first:array<int,array{id:string,resource:string,op:string}>}>
 */
function mankai_app_screens() {
	return mankai_app_memo( 'screens', 'mankai_app_screens_read' );
}

/**
 * The registered screens, worked out from the filter (mankai_app_screens() keeps the answer for a page build).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screens_read() {
	/**
	 * The screens the browser can draw, route name => what the screen needs (see mankai_app_screens()).
	 *
	 * @param array<string,array<string,mixed>> $screens Screens so far.
	 */
	if ( function_exists( 'mankai_app_load_screen_files' ) ) {
		mankai_app_load_screen_files();
	}
	$raw = apply_filters( 'mankai_app_screens', array() );
	$raw = is_array( $raw ) ? $raw : array();
	// Asked once per screen on a page load: the filled-in list is worked out once for what the filter gave.
	static $done = array();
	$hash        = md5( (string) wp_json_encode( $raw ) );
	if ( isset( $done[ $hash ] ) ) {
		return $done[ $hash ];
	}
	$screens = array();
	foreach ( $raw as $route => $screen ) {
		$route = mankai_app_route_name( $route );
		if ( '' !== $route && is_array( $screen ) ) {
			$screen = mankai_app_screen_normalize( $route, $screen );
			if ( mankai_app_route_has_bundle( $screen['css_route'], $screen ) ) {
				$screens[ $route ] = $screen;
			}
		}
	}
	$done[ $hash ] = $screens;
	return $screens;
}

/**
 * One screen with its defaults filled in.
 *
 * @param string              $route  Route name.
 * @param array<string,mixed> $screen What the filter gave.
 * @return array{chunk:string,css_route:string,body_class:string,title:string,first:array<int,array{id:string,resource:string,op:string}>,early:bool,scripts:string[],params:string[]|null,chunk_url:string}
 */
function mankai_app_screen_normalize( $route, array $screen ) {
	$first = array();
	foreach ( (array) ( $screen['first'] ?? array() ) as $op ) {
		if ( is_array( $op ) && isset( $op['id'], $op['resource'], $op['op'] ) ) {
			$first[] = array(
				'id'       => (string) $op['id'],
				'resource' => (string) $op['resource'],
				'op'       => (string) $op['op'],
			);
		}
	}
	$title = isset( $screen['title'] ) ? (string) $screen['title'] : '';
	if ( '' === $title && function_exists( 'mankai_admin_portal_get_route_title' ) ) {
		$title = (string) mankai_admin_portal_get_route_title( $route );
	}
	$class = 'cp-admin-portal--' . ( function_exists( 'sanitize_html_class' ) ? sanitize_html_class( $route ) : $route );
	$path  = isset( $screen['path_param'] ) ? sanitize_key( (string) $screen['path_param'] ) : '';
	return array(
		'chunk'       => isset( $screen['chunk'] ) ? (string) $screen['chunk'] : $route,
		'css_route'   => isset( $screen['css_route'] ) ? mankai_app_route_name( $screen['css_route'] ) : $route,
		'body_class'  => isset( $screen['body_class'] ) ? (string) $screen['body_class'] : $class,
		'title'       => $title,
		'first'       => $first,
		'early'       => ! empty( $screen['early'] ),
		'page'        => isset( $screen['page']['route'], $screen['page']['query'] ) ? array(
			'route' => mankai_app_route_name( $screen['page']['route'] ),
			'query' => array_values( array_filter( array_map( 'sanitize_key', array_map( 'strval', (array) $screen['page']['query'] ) ) ) ),
		) : null,
		'shell_route' => isset( $screen['shell_route'] ) ? mankai_app_route_name( $screen['shell_route'] ) : '',
		'editor'      => ! empty( $screen['editor'] ),
		'scripts'     => array_values( array_map( 'strval', (array) ( $screen['scripts'] ?? array() ) ) ),
		'params'      => isset( $screen['params'] ) ? array_values( array_map( 'strval', (array) $screen['params'] ) ) : null,
		'path_param'  => $path,
		'chunk_url'   => isset( $screen['chunk_url'], $screen['chunk_file'] ) && is_file( (string) $screen['chunk_file'] ) ? esc_url_raw( (string) $screen['chunk_url'] ) : '',
		'styles'      => function_exists( 'mankai_app_screen_styles_normalize' ) ? mankai_app_screen_styles_normalize( $screen['styles'] ?? array() ) : array(),
	);
}

/**
 * Whether a route has an entry in the stylesheet bundle map. When the map cannot be read (no staff CSS code
 * loaded), nothing is refused here: the page then loads its files one by one as it does today. A screen built
 * outside Mankai (mankai_api_app_module()) that carries its own chunk and its own stylesheets is let through
 * whatever its route: it brings what an in-place visit needs to draw it styled.
 *
 * @param string              $route  Route name.
 * @param array<string,mixed> $screen The screen, filled in (mankai_app_screen_normalize()); none for the route alone.
 * @return bool
 */
function mankai_app_route_has_bundle( $route, array $screen = array() ) {
	if ( '' !== (string) ( $screen['chunk_url'] ?? '' ) && ! empty( $screen['styles'] ) ) {
		return true;
	}
	if ( ! function_exists( 'mankai_portal_get_staff_css_bundle_config' ) || ! function_exists( 'mankai_portal_staff_css_route_key' ) ) {
		return true;
	}
	$config = mankai_portal_get_staff_css_bundle_config();
	return ! is_array( $config ) || isset( $config['routes'][ mankai_portal_staff_css_route_key( $route ) ] );
}

/**
 * The routes held back: screens that have not passed the full check stay on PHP for a site that has never stored
 * its own list. One line here (or the filter) holds a screen back.
 *
 * @return string[] Route names.
 */
function mankai_app_held_back_routes() {
	// Not proven yet (2026-11-14): the Files folders page (three failure cases end in a page load, not yet classed). Its
	// PHP page works as before. The print shop's list and editor were proven the same day (their states pass at 1440).
	$held = array( 'studio-storage/folders' );
	/**
	 * The routes held back from the browser-drawn app on a site with no stored list of its own.
	 *
	 * @param string[] $held Route names held back so far.
	 */
	$held = apply_filters( 'mankai_app_held_back_routes', $held );
	return array_values( array_filter( array_map( 'mankai_app_route_name', is_array( $held ) ? $held : array() ) ) );
}

/**
 * Whether the site has stored its own list of routes (`mankai_app_routes`), an empty one included.
 *
 * @return bool
 */
function mankai_app_has_stored_routes() {
	return is_array( get_option( 'mankai_app_routes', false ) );
}

/**
 * Whether a route is on by the site's settings alone: the whole site not switched off, then the stored list when the
 * site has one, else every screen not held back.
 *
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_route_is_on_by_settings( $route ) {
	if ( function_exists( 'mankai_app_site_is_off' ) && mankai_app_site_is_off() ) {
		return false;
	}
	if ( mankai_app_has_stored_routes() ) {
		return in_array( $route, mankai_app_stored_routes(), true );
	}
	return mankai_app_is_staff() && ! in_array( $route, mankai_app_held_back_routes(), true );
}

/**
 * The routes the stored option `mankai_app_routes` turns on.
 *
 * @return string[]
 */
function mankai_app_stored_routes() {
	$stored = get_option( 'mankai_app_routes', array() );
	$routes = array();
	foreach ( is_array( $stored ) ? $stored : array() as $route ) {
		$route = mankai_app_route_name( $route );
		if ( '' !== $route ) {
			$routes[] = $route;
		}
	}
	return $routes;
}

/**
 * What a member of staff asked for in the address: `mankai_app=1` (the browser draws it) or `mankai_app=0` (PHP),
 * so the two renderings of one page can be compared. Anyone else, or no such argument: null.
 *
 * @return bool|null
 */
function mankai_app_request_override() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which renderer draws a page that is only read; nothing is saved.
	$raw = mankai_request_get_key( 'mankai_app' );
	if ( ( '0' !== $raw && '1' !== $raw ) || ! mankai_app_is_staff() ) {
		return null;
	}
	return '1' === $raw;
}

/**
 * Whether the browser draws a route for this request.
 *
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_route_is_on( $route ) {
	$route   = mankai_app_route_name( $route );
	$screens = mankai_app_screens();
	if ( '' === $route || ! isset( $screens[ $route ] ) ) {
		$on = false;
	} else {
		$asked = mankai_app_request_override();
		if ( null !== $asked ) {
			$on = $asked;
		} else {
			$on = mankai_app_route_is_on_by_settings( $route );
		}
	}
	/**
	 * Whether the browser draws this route for this request.
	 *
	 * @param bool   $on    The switch's answer.
	 * @param string $route Route name.
	 */
	return (bool) apply_filters( 'mankai_app_route_is_on', $on, $route );
}
