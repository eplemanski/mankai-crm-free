<?php
/**
 * What a connected app's key opens: the Mankai API, and nothing else of the site.
 *
 * A key from Settings > Connected apps is a WordPress application password of the staff member the app acts as, and
 * WordPress would let it into every REST route and XML-RPC as that person: Mankai's own staff app door
 * (`mankai-crm/v1/app`: payments, deletes, its own drafts approved, the pause switch), users and roles, settings,
 * plugins, new keys. A key that belongs to a connection only reaches the routes below; anywhere else it is refused
 * before the route runs, and XML-RPC refuses it outright. So an AI assistant never gets more than the abilities,
 * scopes and hard blocks of the Mankai API (run.php), whichever door it knocks on.
 *
 * - `/mankai-crm/v2/...`: the REST door (rest.php).
 * - `/mankai/mcp...`: Mankai's own MCP server (Pro).
 * - `/wp-abilities/v1`: WordPress's Abilities API, to list abilities and categories and to run Mankai's own
 *   (`mankai/...`), never another plugin's.
 *
 * Read on every request (boot.php adds the hooks); the API's files are read only when a request signed in with a key.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The routes a connected app's key may reach, as patterns on the REST route.
 *
 * @return string[]
 */
function mankai_api_key_routes() {
	$routes = array(
		'#^/mankai-crm/v2(/|$)#',
		'#^/mankai/mcp(/|$)#',
		'#^/wp-abilities/v1(/abilities|/categories(/[a-z0-9-]+)?)?/?$#',
		'#^/wp-abilities/v1/abilities/mankai/[a-z0-9-]+(/run)?/?$#',
	);
	/**
	 * Filters the REST routes a connected app's key may reach (patterns on the route, such as `#^/mankai-crm/v2(/|$)#`).
	 *
	 * @param string[] $routes Patterns.
	 */
	$routes = apply_filters( 'mankai_api_key_routes', $routes );
	return is_array( $routes ) ? array_values( array_filter( $routes, 'is_string' ) ) : array();
}

/**
 * Whether a REST route is one a connected app's key may reach.
 *
 * @param string $route The route, such as `/wp/v2/users`.
 * @return bool
 */
function mankai_api_key_route_open( $route ) {
	$route = '/' . ltrim( strtolower( (string) $route ), '/' );
	foreach ( mankai_api_key_routes() as $pattern ) {
		if ( 1 === preg_match( $pattern, $route ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether an application password's uuid is a connected app's key.
 *
 * @param string $key The uuid.
 * @return bool
 */
function mankai_api_key_is_connection( $key ) {
	if ( '' === (string) $key || ! function_exists( 'mankai_api_load' ) ) {
		return false;
	}
	mankai_api_load();
	return null !== mankai_api_connection_by_key( (string) $key );
}

/**
 * A REST request signed in with a connected app's key, to a route the key does not open: refused before it runs
 * (`rest_pre_dispatch`). Requests signed in any other way are left alone.
 *
 * @param mixed  $result  What an earlier filter answered, or null.
 * @param mixed  $server  The REST server.
 * @param object $request The request.
 * @return mixed
 */
function mankai_api_key_route_guard( $result, $server, $request ) {
	unset( $server );
	if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! is_user_logged_in() ) {
		return $result;
	}
	$key = function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';
	if ( mankai_api_key_route_open( (string) $request->get_route() ) || ! mankai_api_key_is_connection( $key ) ) {
		return $result;
	}
	return new WP_Error( 'mankai_api_key_route', __( 'This key only opens the Mankai API.', 'mankai-crm' ), array( 'status' => 403 ) );
}

/**
 * XML-RPC signing in with a connected app's key: refused (`wp_authenticate_application_password_errors`).
 *
 * @param WP_Error $error What is wrong so far (added to).
 * @param mixed    $user  The person the key belongs to.
 * @param mixed    $item  The application password.
 * @return void
 */
function mankai_api_key_xmlrpc_guard( $error, $user = null, $item = null ) {
	unset( $user );
	if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST || ! $error instanceof WP_Error || ! is_array( $item ) ) {
		return;
	}
	if ( mankai_api_key_is_connection( (string) ( $item['uuid'] ?? '' ) ) ) {
		$error->add( 'mankai_api_key_route', __( 'This key only opens the Mankai API.', 'mankai-crm' ) );
	}
}

add_filter( 'rest_pre_dispatch', 'mankai_api_key_route_guard', 1, 3 );
add_action( 'wp_authenticate_application_password_errors', 'mankai_api_key_xmlrpc_guard', 10, 3 );
