<?php
/**
 * Which area (areas.php) a route belongs to. It replaced the resolver of the old workspace switcher: the registry's
 * `workspace` stays on each row for add-ons, and its `area` field is what the shell reads.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The area a route belongs to, always one that is listed:
 *  1. a sub-route is reduced to its base (mankai_admin_portal_base_nav_route_from_slug());
 *  2. the route's registry `area` field, or its base's, or its first segment's;
 *  3. a route that is a Marketing row's route or under a Marketing row's base route is Marketing (an add-on's deeper
 *     routes, whose row names only a workspace); a Files route (`studio-storage*`, the `files-*` screens) is Files;
 *  4. a global route (Settings, Account, Diagnostics, any registry row of workspace `global`) keeps the area the
 *     person was last in; an unknown route is Studio, and so is an area that is not listed.
 *
 * @param string              $route Route slug, sub-routes included (`invoices/account/5`).
 * @param array<string,mixed> $query The page's query arguments: reserved for a route whose area depends on them.
 * @return string Area id.
 */
function mankai_admin_portal_area_for_route( $route, $query = array() ) {
	unset( $query ); // No route's area depends on its arguments yet.
	$area = mankai_admin_portal_area_of_route( $route );
	if ( '' === $area ) {
		$area = mankai_admin_portal_area_remembered_current();
	}
	return mankai_admin_portal_area_is_listed( $area ) ? $area : 'studio';
}

/**
 * A route's own area, before the listed check: '' for a global route (it keeps the current area).
 *
 * @param string $route Route slug.
 * @return string Area id, or ''.
 */
function mankai_admin_portal_area_of_route( $route ) {
	$route = strtolower( trim( (string) $route, '/' ) );
	if ( 'dashboard' === $route ) {
		$route = '';
	}
	$base  = function_exists( 'mankai_admin_portal_base_nav_route_from_slug' ) ? mankai_admin_portal_base_nav_route_from_slug( $route ) : $route;
	$first = explode( '/', $route )[0];
	$entry = null;
	foreach ( array_unique( array( $route, $base, $first ) ) as $candidate ) {
		$entry = mankai_admin_portal_get_workspace_registry_entry_for_route( $candidate );
		if ( $entry ) {
			break;
		}
	}
	if ( is_array( $entry ) && is_string( $entry['area'] ?? null ) && '' !== $entry['area'] ) {
		return $entry['area'];
	}
	if ( mankai_admin_portal_area_route_is_marketing( $route ) ) {
		return 'marketing';
	}
	if ( 'studio-storage' === $first || 0 === strpos( $route, 'files-' ) ) {
		return 'files';
	}
	$is_global = in_array( $base, array( 'settings', 'account-settings', 'system-health' ), true )
		|| ( is_array( $entry ) && 'global' === (string) ( $entry['workspace'] ?? '' ) );
	return $is_global ? '' : 'studio';
}

/**
 * Whether a route is one of the Marketing rows' routes or under one's base route (its first segment), so Reach's
 * `reach/campaigns/7` is Marketing as its `reach/campaigns` row is.
 *
 * @param string $route Route slug, lowercase, without slashes at its ends.
 * @return bool
 */
function mankai_admin_portal_area_route_is_marketing( $route ) {
	if ( '' === $route ) {
		return false;
	}
	$first = explode( '/', $route )[0];
	foreach ( mankai_admin_portal_area_marketing_rows() as $row ) {
		$routes = array_merge( array( (string) ( $row['route'] ?? '' ) ), array_map( 'strval', (array) ( $row['alias_routes'] ?? array() ) ) );
		foreach ( $routes as $row_route ) {
			$row_route = strtolower( trim( $row_route, '/' ) );
			if ( '' !== $row_route && ( $row_route === $route || explode( '/', $row_route )[0] === $first ) ) {
				return true;
			}
		}
	}
	return false;
}
