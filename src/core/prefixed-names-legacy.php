<?php
/**
 * What keeps an older site's outside contracts working after the plugin prefixed its names (src/core/prefixed-names.php):
 * the cookies its visitors' browsers already hold, the REST addresses already in emails, installed phone apps and
 * PayPal's dashboard, the Stripe webhook address and the old query variables in links. None of it registers a name: an
 * old cookie is read under its new name, and a request at an old address is answered as the prefixed one it stands
 * for. The old shortcode tags in the site's stored content are rewritten to the prefixed tags once
 * (src/core/legacy-shortcodes-in-use.php). All of it needs stored evidence that the site ran an earlier version
 * (mankai_portal_prefixed_names_legacy_site()); a new install never had them and does none of this.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// mankai_portal_prefixed_adopt_cookies() runs from mankai-crm.php before the bootstrap loads the request readers.
require_once __DIR__ . '/request-input.php';
// The one rewrite of the old shortcode tags an older site's stored content still holds.
require_once __DIR__ . '/legacy-shortcodes-in-use.php';

/**
 * On an older site, the cookies its visitors' browsers still hold under an old name (a conversation's access, an
 * unlocked gallery, the phone app's mark ...) are read under the new one. They are rewritten under the new name the
 * next time the plugin sets them.
 *
 * @return void
 */
function mankai_portal_prefixed_adopt_cookies() {
	if ( empty( $_COOKIE ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return;
	}
	foreach ( mankai_request_cookie_names() as $name ) {
		$new = mankai_portal_prefixed_new_name( $name );
		if ( '' !== $new && ! isset( $_COOKIE[ $new ] ) && isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ) {
			$_COOKIE[ $new ] = wp_slash( sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) ); // Copied under its new name, unread here; each reader sanitizes it as before.
		}
	}
}

/**
 * The REST route a request at an older site's old address stands for: the same path under the prefixed namespace, or
 * '' when the route is not under the old namespace.
 *
 * @param string $route The requested route ("/cp-portal/v1/paypal-webhook").
 * @return string
 */
function mankai_portal_prefixed_rest_route( $route ) {
	$route = (string) $route;
	$old   = '/' . MANKAI_PORTAL_LEGACY_REST_NAMESPACE;
	if ( $route !== $old && 0 !== strpos( $route, $old . '/' ) ) {
		return '';
	}
	return '/' . MANKAI_PORTAL_REST_NAMESPACE . substr( $route, strlen( $old ) );
}

/**
 * On an older site, a REST request at the old namespace (links already emailed, the phone app and service workers
 * already installed, PayPal's webhook address) is answered by the prefixed route of the same path. No route is
 * registered under the old namespace, and a site where something else registered routes there is left alone.
 *
 * @param mixed           $result  A response a filter already gave, or null.
 * @param WP_REST_Server  $server  The server.
 * @param WP_REST_Request $request The request.
 * @return mixed
 */
function mankai_portal_prefixed_rest_dispatch( $result, $server, $request ) {
	if ( null !== $result || ! is_object( $request ) || ! is_object( $server ) || ! method_exists( $request, 'get_route' ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return $result;
	}
	$route = mankai_portal_prefixed_rest_route( (string) $request->get_route() );
	if ( '' === $route || ( method_exists( $server, 'get_routes' ) && array() !== (array) $server->get_routes( MANKAI_PORTAL_LEGACY_REST_NAMESPACE ) ) ) {
		return $result;
	}
	$request->set_route( $route );
	return $server->dispatch( $request );
}
add_filter( 'rest_pre_dispatch', 'mankai_portal_prefixed_rest_dispatch', 10, 3 );

/**
 * The query variables an older site's addresses may carry under their old names: the Stripe webhook address a site on
 * Plain permalinks gave Stripe (/?cp_stripe_webhook=1), the staff app's routes and install files, and the client
 * portal's install files.
 *
 * @return string[]
 */
function mankai_portal_prefixed_legacy_query_vars() {
	return array( 'cp_stripe_webhook', 'cp_admin_portal', 'cp_admin_route', 'cp_mkportal_pwa_manifest', 'cp_mkportal_pwa_sw', 'cp_portal_pwa_manifest', 'cp_portal_pwa_sw', 'cp_pwa' );
}

/**
 * On an older site, an address under an old name answers as its prefixed one, without registering the old name: the
 * old Stripe webhook path (/cp-stripe-webhook/, the address it already gave Stripe) and an old query variable in the
 * address are read into the prefixed query variable, so the same handler serves both. The old variable is also set
 * beside the new one for code that still reads it (an older Photography theme).
 *
 * @param array<string,mixed> $vars The request's query variables.
 * @return array<string,mixed>
 */
function mankai_portal_prefixed_map_legacy_query_vars( $vars ) {
	if ( ! is_array( $vars ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return $vars;
	}
	$path = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->request ) ? trim( (string) $GLOBALS['wp']->request, '/' ) : '';
	if ( 'cp-stripe-webhook' === $path ) {
		$vars = array( 'mankai_stripe_webhook' => '1' );
	}
	foreach ( mankai_portal_prefixed_legacy_query_vars() as $old ) {
		$new  = mankai_portal_prefixed_name( $old );
		$sent = isset( $vars[ $old ] ) && is_scalar( $vars[ $old ] ) ? (string) $vars[ $old ] : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, as WordPress reads a public query variable.
		$sent = '' === $sent && isset( $_GET[ $old ] ) && is_string( $_GET[ $old ] ) ? sanitize_text_field( wp_unslash( $_GET[ $old ] ) ) : $sent;
		if ( '' !== $sent && ! isset( $vars[ $new ] ) ) {
			$vars[ $new ] = $sent;
		}
		if ( isset( $vars[ $new ] ) && ! isset( $vars[ $old ] ) ) {
			$vars[ $old ] = $vars[ $new ]; // An older theme still asks for the staff app by its old query variable.
		}
	}
	return $vars;
}
add_filter( 'request', 'mankai_portal_prefixed_map_legacy_query_vars' );
