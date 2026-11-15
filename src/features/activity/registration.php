<?php
/**
 * Activity page: the route, its title, workspace entry, its row in the Studio menu and the command
 * palette entry. The Overview's Activity card links to it too (mankai_portal_activity_url(),
 * list-request.php). Everything registers through the shell's filters.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the Activity route.
 *
 * @param array<string,array<string,mixed>> $routes Route map.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_activity_register_route( $routes ) {
	$routes             = is_array( $routes ) ? $routes : array();
	$routes['activity'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Activity', 'mankai-crm' ),
	);
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_portal_activity_register_route', 40 );

/**
 * Header title for the route.
 *
 * @param array<string,string> $titles Route => title.
 * @return array<string,string>
 */
function mankai_portal_activity_route_title( $titles ) {
	$titles             = is_array( $titles ) ? $titles : array();
	$titles['activity'] = __( 'Activity', 'mankai-crm' );
	return $titles;
}
add_filter( 'mankai_admin_portal_route_titles', 'mankai_portal_activity_route_title' );

/**
 * Workspace registry entry (every route has exactly one).
 *
 * @param array<string,array<string,mixed>> $registry Destinations keyed by id.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_activity_workspace_entry( $registry ) {
	$registry             = is_array( $registry ) ? $registry : array();
	$registry['activity'] = array(
		'route'             => 'activity',
		'cps_tab'           => null,
		'workspace'         => 'tools',
		'treatment'         => 'direct',
		'parent'            => null,
		'modes'             => array( 'both' ),
		'settings_group'    => null,
		'settings_parent'   => null,
		'settings_pageless' => false,
		'optional'          => false,
		'module'            => '',
		'highlight'         => null,
		'label'             => 'Activity',
		'notes'             => 'A list of everything clients and the studio did, newest first, one of the records pages. Studio menu, Workflows & files column, below Files; also opened from the Overview\'s Activity card (features/activity/).',
	);
	return $registry;
}
add_filter( 'mankai_admin_portal_workspace_registry', 'mankai_portal_activity_workspace_entry' );

/**
 * "Activity" in the Studio menu: the studio-wide log, last in the Workflows & files column, below Files
 * (Workflows, Files, Activity). Only for people who can open the page. The Studio item is the lit one
 * while you are on the page: it is the menu's parent of the row, and the shell lights a parent for its
 * child.
 *
 * @param array<int,array<string,mixed>> $children The Studio menu's headings and rows, in order.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_activity_studio_menu_row( $children ) {
	$children = is_array( $children ) ? $children : array();
	if ( ! mankai_portal_activity_can_view() ) {
		return $children;
	}
	$row = array(
		'label' => __( 'Activity', 'mankai-crm' ),
		'route' => 'activity',
		'icon'  => 'svg:<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
	);
	// Below the last row of the column: Files, else Workflows, else the end of the menu.
	foreach ( array( 'studio-storage', 'workflows' ) as $anchor ) {
		foreach ( $children as $i => $child ) {
			if ( is_array( $child ) && ( $child['route'] ?? '' ) === $anchor ) {
				array_splice( $children, $i + 1, 0, array( $row ) );
				return $children;
			}
		}
	}
	$children[] = $row;
	return $children;
}
add_filter( 'mankai_admin_portal_studio_top_nav_children', 'mankai_portal_activity_studio_menu_row' );

/**
 * The command palette finds the page by what people call it, not only by its route name.
 *
 * @param array<int,array<string,string>> $items Palette items.
 * @return array<int,array<string,string>>
 */
function mankai_portal_activity_palette_items( $items ) {
	if ( ! is_array( $items ) || ! current_user_can( 'manage_options' ) ) {
		return $items;
	}
	$url      = mankai_portal_activity_url();
	$keywords = 'activity history log recent what happened bookings payments messages inquiries feed';
	foreach ( $items as $i => $item ) {
		if ( is_array( $item ) && isset( $item['url'] ) && (string) $item['url'] === $url ) {
			$items[ $i ]['keywords'] = $keywords;
			return $items;
		}
	}
	$items[] = array(
		'title'    => __( 'Activity', 'mankai-crm' ),
		'url'      => $url,
		'keywords' => $keywords,
		'group'    => 'nav',
	);
	return $items;
}
add_filter( 'mankai_crm_ux_command_palette_items', 'mankai_portal_activity_palette_items' );
