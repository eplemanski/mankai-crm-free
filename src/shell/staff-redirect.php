<?php
/**
 * Front-host → admin redirect mapper and leftover-slug invert (Phase 10).
 *
 * Pure helpers are safe for PHPUnit. WordPress wrappers live in router.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_admin_portal_build_url' ) ) {
	require_once __DIR__ . DIRECTORY_SEPARATOR . 'staff-url.php';
}

/**
 * WP screens that must not be swallowed by page=mankai (S22).
 *
 * @return array<int, string>
 */
function mankai_admin_portal_s22_skip_page_slugs() {
	return array(
		'cp-ledger-portal-account',
		'cp-ledger-portal-setup',
		'cp-ledger-portal-email-events',
		'cp-ledger-portal-login',
		'cp-ledger-portal-help',
		'cp-ledger-portal-portal-foundation',
	);
}

/**
 * Default leftover admin-page slug → staff route (no WP).
 *
 * @return array<string, string>
 */
function mankai_admin_portal_default_slug_route_map() {
	return array(
		'cp-ledger-portal'                   => '',
		'cp-ledger-portal-sessions'          => 'sessions',
		'cp-ledger-portal-session-types'     => 'session-types',
		'cp-ledger-portal-galleries'         => 'galleries',
		'cp-ledger-portal-print-orders'      => 'print-orders',
		'cp-ledger-portal-print-products'    => 'print-products',
		'cp-ledger-portal-calendar'          => 'calendar',
		'cp-ledger-portal-appointment-types' => 'appointment-types',
		'cp-ledger-portal-invoices'          => 'invoices',
		'cp-ledger-portal-expenses'          => 'expenses',
		'cp-ledger-portal-payment-records'   => 'payment-records',
		'cp-ledger-portal-billing-status'    => 'billing-status',
		'cp-ledger-portal-forms'             => 'forms',
		'cp-ledger-portal-doc-templates'     => 'doc-templates',
		'cp-ledger-portal-workflows'         => 'workflows',
		'cp-ledger-portal-leads'             => 'users',
		'cp-ledger-portal-assets'            => 'filebase',
		'cp-ledger-portal-filebase'          => 'filebase',
		'cp-ledger-portal-coupons'           => 'coupons',
		'cp-ledger-portal-gift-cards'        => 'gift-cards',
		'cp-ledger-portal-communications'    => 'communications',
		'cp-ledger-portal-conversations'     => 'conversations',
		'cp-ledger-portal-quick-emails'      => 'quick-emails',
		'cp-ledger-portal-comm-settings'     => 'settings/comm',
		'cp-ledger-portal-users'             => 'users',
		'cp-ledger-portal-settings'          => 'settings',
		'cp-ledger-portal-action-items'      => 'sessions',
		'cp-ledger-portal-quotes'            => 'quotes',
		'cp-ledger-portal-add-session'       => 'sessions',
		'cp-ledger-portal-add-gallery'       => 'galleries',
		'cp-ledger-portal-open-crm'          => '',
	);
}

/**
 * Destination for retired action-request entry points.
 *
 * Session view when an entity id is present; otherwise Sessions.
 * Returns '' when this request is not a retired action-request URL.
 *
 * @param array<string,mixed>|null $req Optional `{ route, page, get }` for tests.
 * @return string
 */
function mankai_portal_legacy_action_request_redirect( $req = null ) {
	$get   = array();
	$route = '';
	$page  = '';
	if ( is_array( $req ) ) {
		$get   = isset( $req['get'] ) && is_array( $req['get'] ) ? $req['get'] : array();
		$route = strtolower( trim( (string) ( $req['route'] ?? '' ), '/' ) );
		$page  = (string) ( $req['page'] ?? '' );
	} else {
		$get = ( isset( $_GET ) && is_array( $_GET ) ) ? $_GET : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( function_exists( 'wp_unslash' ) ) {
			$get = wp_unslash( $get );
		}
		$route = isset( $get['route'] ) ? strtolower( trim( (string) $get['route'], '/' ) ) : '';
		$page  = isset( $get['page'] ) ? (string) $get['page'] : '';
	}
	if ( false !== strpos( $route, '/' ) ) {
		$route = (string) explode( '/', $route )[0];
	}
	$page = strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', $page ) );

	$is_legacy = in_array( $route, array( 'action-requests', 'action-requests-add', 'action-items' ), true )
		|| 'cp-ledger-portal-action-items' === $page
		|| ! empty( $get['cp_action_items'] )
		|| ( isset( $get['cp_open_panel'] ) && 'actions' === (string) $get['cp_open_panel'] )
		|| ( isset( $get['cp_session_archive'] ) && 'action_items' === (string) $get['cp_session_archive'] );
	if ( ! $is_legacy ) {
		foreach ( array_keys( $get ) as $gk ) {
			if ( 0 === strpos( (string) $gk, 'cp_ai_' ) ) {
				$is_legacy = true;
				break;
			}
		}
	}
	if ( ! $is_legacy ) {
		return '';
	}

	$entity_id = 0;
	foreach ( array( 'cp_action_items', 'cp_session_id', 'cp_view_session', 'cp_ai_project' ) as $key ) {
		if ( ! empty( $get[ $key ] ) ) {
			$entity_id = abs( (int) $get[ $key ] );
			if ( $entity_id > 0 ) {
				break;
			}
		}
	}

	$args = array();
	if ( $entity_id > 0 ) {
		$args['cp_session_id'] = $entity_id;
	}
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'sessions', $args );
	}
	$q = array(
		'page'  => 'mankai',
		'route' => 'sessions',
	);
	if ( $entity_id > 0 ) {
		$q['cp_session_id'] = $entity_id;
	}
	return 'admin.php?' . http_build_query( $q );
}

/**
 * The address keys the Sessions page answers that the Overview's address once carried too (the Overview's own
 * callback handed them to the Sessions page): an old link or an email can still hold one.
 *
 * @return string[]
 */
function mankai_admin_portal_empty_route_session_keys() {
	return array( 'cp_edit_session', 'cp_add_session', 'cp_quick_session', 'cp_session_payment', 'cp_session_post_update', 'cp_manage_session', 'cp_delete_session' );
}

/**
 * Where an Overview address that carries one of the Sessions page's own requests goes: the same address on the
 * Sessions route, every other query value kept as it was.
 *
 * @param string               $route Route slug of the request ('' is the Overview).
 * @param array<string,string> $get   The address's query values (unslashed); a list value is left out.
 * @return string '' when the request is not one of those addresses.
 */
function mankai_admin_portal_empty_route_session_redirect_url( $route, array $get ) {
	if ( '' !== (string) $route ) {
		return '';
	}
	$hit = false;
	foreach ( mankai_admin_portal_empty_route_session_keys() as $key ) {
		if ( ! empty( $get[ $key ] ) ) {
			$hit = true;
			break;
		}
	}
	if ( ! $hit ) {
		return '';
	}
	unset( $get['page'], $get['route'] );
	return (string) mankai_admin_portal_url( 'sessions', $get );
}

/**
 * GET/HEAD → 301. POST/PUT/PATCH → 307 (R27).
 *
 * @param string $method HTTP method.
 * @return int
 */
function mankai_admin_portal_redirect_status_for_method( $method ) {
	$method = strtoupper( (string) $method );
	if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
		return 307;
	}
	return 301;
}

/**
 * Drop rewrite / page keys before they reach the URL factory.
 *
 * @param array<string, mixed> $args Query args.
 * @return array<string, mixed>
 */
function mankai_admin_portal_strip_front_redirect_args( $args ) {
	if ( ! is_array( $args ) ) {
		return array();
	}
	unset( $args['page'], $args['mankai_admin_portal'], $args['mankai_admin_route'] );
	return $args;
}

/**
 * Whether a front path tail is a PWA asset (do not 301 — Phase 19).
 *
 * @param string $route Path remainder after the staff slug.
 * @return bool
 */
function mankai_admin_portal_is_front_pwa_asset_route( $route ) {
	$route = trim( (string) $route, '/' );
	return ( 'manifest.webmanifest' === $route || 'sw.js' === $route );
}

/**
 * Retired first-segment aliases (S20 / URL_CONTRACT §2).
 *
 * @param string $route Raw path tail.
 * @return string
 */
function mankai_admin_portal_apply_retired_front_route( $route ) {
	$route = trim( rawurldecode( (string) $route ), '/' );
	if ( '' === $route ) {
		return '';
	}
	$parts   = explode( '/', $route );
	$base    = strtolower( (string) $parts[0] );
	$aliases = array(
		'assets'              => 'filebase',
		'comm-settings'       => 'settings/comm',
		'leads'               => 'users',
		'account-settings'    => '',
		'action-requests'     => 'sessions',
		'action-requests-add' => 'sessions',
		'action-items'        => 'sessions',
	);
	if ( isset( $aliases[ $base ] ) ) {
		return $aliases[ $base ];
	}
	return $route;
}

/**
 * Canonicalize leftover `cps_tab` onto `settings/{tab}`.
 * Path tab wins when both are present. Drops `cps_tab` after a settings fold.
 *
 * @param string               $route Route tail.
 * @param array<string, mixed> $args  Query args.
 * @return array{0:string,1:array<string, mixed>}
 */
function mankai_admin_portal_fold_settings_tab_query( $route, $args ) {
	$route = trim( (string) $route, '/' );
	$args  = is_array( $args ) ? $args : array();
	$tab   = '';
	if ( isset( $args['cps_tab'] ) && ! is_array( $args['cps_tab'] ) ) {
		$tab = mankai_admin_portal_settings_tab_slug( (string) $args['cps_tab'] );
	}

	$parts = '' === $route ? array() : explode( '/', $route );
	$base  = isset( $parts[0] ) ? strtolower( (string) $parts[0] ) : '';
	if ( 'settings' !== $base ) {
		return array( $route, $args );
	}

	unset( $args['cps_tab'] );
	$path_tab = isset( $parts[1] ) ? mankai_admin_portal_settings_tab_slug( (string) $parts[1] ) : '';
	if ( '' === $path_tab && '' !== $tab ) {
		$route = 'settings/' . $tab;
	} elseif ( '' !== $path_tab ) {
		$route = 'settings/' . $path_tab;
	}
	return array( $route, $args );
}

/**
 * WP-free settings tab slug.
 *
 * @param string $tab Raw tab.
 * @return string
 */
function mankai_admin_portal_settings_tab_slug( $tab ) {
	$tab = strtolower( trim( (string) $tab ) );
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', $tab );
}

/**
 * Strip a site home path from a request path.
 *
 * @param string $path      Request path.
 * @param string $home_path Home path (`/` or `/subdir`).
 * @return string
 */
function mankai_admin_portal_strip_home_path( $path, $home_path ) {
	$path      = '/' . trim( (string) $path, '/' );
	$home_path = '/' . trim( (string) $home_path, '/' );
	if ( '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
		$path = substr( $path, strlen( $home_path ) );
		$path = '/' . ltrim( (string) $path, '/' );
	}
	if ( '' === $path ) {
		$path = '/';
	}
	return $path;
}

/**
 * Front staff path → route tail, or null if this is not a staff HTML path.
 *
 * PWA asset paths return null (no 301).
 *
 * @param string $path      Request path (absolute or site-relative).
 * @param string $home_path Home path.
 * @param string $slug      Front staff slug.
 * @return string|null Empty string is Overview.
 */
function mankai_admin_portal_front_path_to_route( $path, $home_path = '/', $slug = 'mkportal' ) {
	$path   = mankai_admin_portal_strip_home_path( $path, $home_path );
	$slug   = trim( (string) $slug, '/' );
	$prefix = '/' . $slug;
	if ( $path === $prefix ) {
		return '';
	}
	if ( 0 !== strpos( $path, $prefix . '/' ) ) {
		return null;
	}
	$rest = trim( rawurldecode( (string) substr( $path, strlen( $prefix ) ) ), '/' );
	if ( mankai_admin_portal_is_front_pwa_asset_route( $rest ) ) {
		return null;
	}
	return $rest;
}

/**
 * Map a front-host staff request to an admin URL + status, or null.
 *
 * Pure. Does not call WordPress.
 *
 * @param string $request_uri Path + query (absolute path or full URL).
 * @param string $method      HTTP method.
 * @param string $home        Site origin (home_url('/')).
 * @param string $admin_base  admin.php?page=mankai.
 * @param string $slug        Front staff slug.
 * @return array{url:string,status:int}|null
 */
function mankai_admin_portal_map_front_request( $request_uri, $method, $home, $admin_base, $slug = 'mkportal' ) {
	$raw   = (string) $request_uri;
	$path  = wp_parse_url( $raw, PHP_URL_PATH );
	$query = wp_parse_url( $raw, PHP_URL_QUERY );
	if ( ! is_string( $path ) || '' === $path ) {
		$path = ( false !== strpos( $raw, '?' ) ) ? (string) strstr( $raw, '?', true ) : $raw;
	}
	if ( '' === $path ) {
		$path = '/';
	}

	$home_path = wp_parse_url( (string) $home, PHP_URL_PATH );
	$home_path = is_string( $home_path ) && '' !== $home_path ? $home_path : '/';

	$route = mankai_admin_portal_front_path_to_route( $path, $home_path, $slug );
	if ( null === $route ) {
		return null;
	}

	$args = array();
	if ( is_string( $query ) && '' !== $query ) {
		parse_str( $query, $args );
	}
	if ( isset( $args['page'] ) && 'mankai' === (string) $args['page'] ) {
		return null;
	}

	$args                 = mankai_admin_portal_strip_front_redirect_args( $args );
	$route                = mankai_admin_portal_apply_retired_front_route( $route );
	list( $route, $args ) = mankai_admin_portal_fold_settings_tab_query( $route, $args );
	$url                  = mankai_admin_portal_build_url( 'admin', $home, $admin_base, $route, $args );

	return array(
		'url'    => $url,
		'status' => mankai_admin_portal_redirect_status_for_method( $method ),
	);
}

/**
 * Invert a wp_redirect location: leftover ledger / front staff → admin.
 *
 * Never returns a front-slug staff URL. S22 slugs are left alone.
 * Already-admin (page=mankai) is left alone (no self-redirect).
 *
 * @param string $location   Redirect target.
 * @param bool   $from_staff Referer was staff (front slug or page=mankai) or hidden field.
 * @param string $home       Site origin.
 * @param string $admin_base admin.php?page=mankai.
 * @param string $slug       Front staff slug.
 * @return string
 */
function mankai_admin_portal_invert_redirect_location( $location, $from_staff, $home, $admin_base, $slug = 'mkportal' ) {
	$location = (string) $location;
	if ( '' === $location ) {
		return $location;
	}

	$parsed = wp_parse_url( $location );
	$query  = array();
	if ( ! empty( $parsed['query'] ) ) {
		parse_str( (string) $parsed['query'], $query );
	}

	$page_slug = isset( $query['page'] ) ? (string) $query['page'] : '';
	if ( 'mankai' === $page_slug ) {
		return $location;
	}
	if ( '' !== $page_slug && in_array( $page_slug, mankai_admin_portal_s22_skip_page_slugs(), true ) ) {
		return $location;
	}

	$map = mankai_admin_portal_default_slug_route_map();
	if ( $from_staff && '' !== $page_slug && isset( $map[ $page_slug ] ) ) {
		$route = mankai_admin_portal_apply_retired_front_route( $map[ $page_slug ] );
		unset( $query['page'] );
		list( $route, $query ) = mankai_admin_portal_fold_settings_tab_query( $route, $query );
		return mankai_admin_portal_build_url( 'admin', $home, $admin_base, $route, $query );
	}

	$mapped = mankai_admin_portal_map_front_request( $location, 'GET', $home, $admin_base, $slug );
	if ( is_array( $mapped ) && isset( $mapped['url'] ) ) {
		return (string) $mapped['url'];
	}

	return $location;
}

/**
 * Leftover WP admin GET slug → staff URL, or null (no 302).
 *
 * Reads a GET page slug only (P13). POST/PUT/PATCH return null so a
 * hidden ledger `page` field cannot bounce a save. S22 slugs and
 * `mankai` return null.
 *
 * @param string                     $method     HTTP method.
 * @param string                     $page       GET `page` slug.
 * @param array<string, mixed>       $get        Remaining GET args (`page` stripped).
 * @param string                     $home       Site origin.
 * @param string                     $admin_base admin.php?page=mankai.
 * @param array<string, string>|null $map  Slug → route; default map when null.
 * @return string|null
 */
function mankai_admin_portal_map_leftover_admin_get( $method, $page, $get, $home, $admin_base, $map = null ) {
	$method = strtoupper( (string) $method );
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return null;
	}

	$page = strtolower( trim( (string) $page ) );
	if ( '' === $page || 'mankai' === $page ) {
		return null;
	}
	if ( in_array( $page, mankai_admin_portal_s22_skip_page_slugs(), true ) ) {
		return null;
	}

	if ( ! is_array( $map ) ) {
		$map = mankai_admin_portal_default_slug_route_map();
	}
	if ( ! isset( $map[ $page ] ) ) {
		return null;
	}

	$args = is_array( $get ) ? $get : array();
	unset( $args['page'] );
	$route                = mankai_admin_portal_apply_retired_front_route( (string) $map[ $page ] );
	list( $route, $args ) = mankai_admin_portal_fold_settings_tab_query( $route, $args );

	return mankai_admin_portal_build_url( 'admin', $home, $admin_base, $route, $args );
}
