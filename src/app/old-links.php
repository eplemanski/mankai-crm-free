<?php
/**
 * Old staff addresses that go to the browser-drawn screen: an address the old PHP page took (an old link, an alias of
 * a page that was replaced) is sent, before anything is printed, to the address the screen draws.
 *
 * Each route's redirect is one file under old-links/, hooked on admin_init (a staff page's callback cannot redirect:
 * the shell has begun by then). A redirect happens only when the browser draws the address it goes to
 * (mankai_app_old_link_goes_to()): with the route off, or for a person the screen does not serve, the PHP page
 * answers as it always did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';

/**
 * The route this staff request is for, as the switch names routes.
 *
 * @return string '' when it is not a staff page.
 */
function mankai_app_old_link_route() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return '';
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : mankai_request_get_text( 'route' );
	return mankai_app_route_name( $route );
}

/**
 * Whether the browser draws a screen for this person on this request (it is on, the person is staff on the desktop CRM,
 * the build is on disk): the only case an old address is redirected to it.
 *
 * @param string $screen Screen name.
 * @return bool
 */
function mankai_app_old_link_goes_to( $screen ) {
	return function_exists( 'mankai_app_route_draws' ) && mankai_app_route_draws( $screen );
}

/**
 * The query values of this address that the target keeps, as the screen reads them.
 *
 * @param string[] $keys Names of the values to keep (the ones named here are cleaned as text; empty ones are left out).
 * @return array<string,string>
 */
function mankai_app_old_link_carry( array $keys ) {
	$carry = array();
	foreach ( $keys as $key ) {
		$value = mankai_request_get_text( $key );
		if ( '' !== $value ) {
			$carry[ $key ] = $value;
		}
	}
	return $carry;
}

/**
 * Send the person to a CRM address and stop.
 *
 * @param string               $route Route to go to.
 * @param array<string,string> $args  Query values.
 * @return void
 */
function mankai_app_old_link_go( $route, array $args = array() ) {
	wp_safe_redirect( mankai_admin_portal_url( $route, $args ) );
	exit;
}

require_once __DIR__ . '/old-links/files.php';
require_once __DIR__ . '/old-links/doc-templates.php';
require_once __DIR__ . '/old-links/forms.php';
require_once __DIR__ . '/old-links/workflows.php';
require_once __DIR__ . '/old-links/invoices.php';
require_once __DIR__ . '/old-links/website-lists.php';
require_once __DIR__ . '/old-links/galleries.php';
