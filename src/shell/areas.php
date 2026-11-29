<?php
/**
 * The staff shell's areas: Studio, Marketing and Files, the three places the top bar's workspace label switches
 * between. Code says "area"; the screen word stays "workspace" (src/features/workspace/ already means record views).
 *
 * Which area a route belongs to is in area-resolve.php; each person's last page in each area is in area-memory.php.
 * Nothing draws an area yet: the top bar's label and drop-down (docs/plan/packages/07) read these.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The areas, id => array( id, label, hint, icon, color_token, home_route, key ), in the order the drop-down lists
 * them. `key` is the fixed Alt+number shortcut, `icon` a key of mankai_admin_portal_get_nav_icon_set() and
 * `color_token` the foundation token that colours its dot.
 *
 * The `mankai_admin_portal_nav_areas` filter may reorder them and change their label and hint; ids, keys, icons,
 * colours and home routes stay as here, and an id it adds is dropped.
 *
 * @return array<string,array{id:string,label:string,hint:string,icon:string,color_token:string,home_route:string,key:int}>
 */
function mankai_admin_portal_areas() {
	$fixed = array(
		'studio'    => array(
			'id'          => 'studio',
			'label'       => __( 'Studio', 'mankai-crm' ),
			'hint'        => __( 'Sessions, clients, money', 'mankai-crm' ),
			'icon'        => 'home',
			'color_token' => '--ds-area-studio',
			'home_route'  => 'dashboard',
			'key'         => 1,
		),
		'marketing' => array(
			'id'          => 'marketing',
			'label'       => __( 'Marketing', 'mankai-crm' ),
			'hint'        => __( 'Emails, content, your website', 'mankai-crm' ),
			'icon'        => 'sales',
			'color_token' => '--ds-area-marketing',
			'home_route'  => 'marketing-home',
			'key'         => 2,
		),
		'files'     => array(
			'id'          => 'files',
			'label'       => __( 'Files', 'mankai-crm' ),
			'hint'        => __( 'Your private storage', 'mankai-crm' ),
			'icon'        => 'storage',
			'color_token' => '--ds-area-files',
			'home_route'  => 'studio-storage',
			'key'         => 3,
		),
	);

	/**
	 * Filter the areas: their order, labels and hints. Ids, keys, icons, colours and home routes are fixed.
	 *
	 * @param array<string,array<string,mixed>> $areas Areas keyed by id.
	 */
	$filtered = apply_filters( 'mankai_admin_portal_nav_areas', $fixed );
	return mankai_admin_portal_areas_from_filter( $fixed, $filtered );
}

/**
 * The areas as the filter ordered and worded them, with everything else kept fixed: the filter's order for the ids
 * it kept, then any it left out in their own order; a label or hint taken only when it is words.
 *
 * @param array<string,array<string,mixed>> $fixed    The areas as defined.
 * @param mixed                             $filtered What the filter answered.
 * @return array<string,array<string,mixed>>
 */
function mankai_admin_portal_areas_from_filter( array $fixed, $filtered ) {
	if ( ! is_array( $filtered ) ) {
		return $fixed;
	}
	$out = array();
	foreach ( $filtered as $id => $area ) {
		$id = (string) $id;
		if ( ! isset( $fixed[ $id ] ) || isset( $out[ $id ] ) ) {
			continue;
		}
		$out[ $id ] = $fixed[ $id ];
		foreach ( array( 'label', 'hint' ) as $field ) {
			$words = is_array( $area ) ? ( $area[ $field ] ?? null ) : null;
			if ( is_string( $words ) && '' !== trim( $words ) ) {
				$out[ $id ][ $field ] = $words;
			}
		}
	}
	return $out + $fixed;
}

/**
 * The Marketing area's menu rows: the Marketing menu's rows without its headings (today the website's content rows
 * and what add-ons add through `mankai_admin_portal_marketing_top_nav_children`).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_area_marketing_rows() {
	$item = function_exists( 'mankai_admin_portal_get_marketing_top_nav_item' ) ? mankai_admin_portal_get_marketing_top_nav_item() : null;
	$rows = array();
	foreach ( is_array( $item ) ? (array) ( $item['children'] ?? array() ) : array() as $child ) {
		if ( is_array( $child ) && empty( $child['nav_heading'] ) ) {
			$rows[] = $child;
		}
	}
	return $rows;
}

/**
 * Whether an area is offered: Studio always; Files when the site has its route; Marketing only with two rows or more
 * besides its Overview (one row is a link, not a workspace).
 *
 * @param string $id Area id.
 * @return bool
 */
function mankai_admin_portal_area_is_listed( $id ) {
	$id = (string) $id;
	if ( 'studio' === $id ) {
		return true;
	}
	if ( 'files' === $id ) {
		$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
		return isset( $map['studio-storage'] );
	}
	if ( 'marketing' === $id ) {
		$rows = array_filter(
			mankai_admin_portal_area_marketing_rows(),
			static function ( $row ) {
				return 'marketing-home' !== (string) ( $row['route'] ?? '' );
			}
		);
		return count( $rows ) >= 2;
	}
	return false;
}

/**
 * The area of the page being drawn: its route's area, with a global page (Settings, Account) keeping the area the
 * person was last in.
 *
 * @return string Area id.
 */
function mankai_admin_portal_current_area() {
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	return mankai_admin_portal_area_for_route( $route );
}
