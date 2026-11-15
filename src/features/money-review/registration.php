<?php
/**
 * Money review: the route (Money › Bookkeeping › Money review), its title,
 * workspace entry and menu row, and the link the Overview's Money card uses.
 * Everything registers through the shell's filters.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the Money review route.
 *
 * @param array<string,array<string,mixed>> $routes Route map.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_money_review_register_route( $routes ) {
	$routes                 = is_array( $routes ) ? $routes : array();
	$routes['money-review'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Money review', 'mankai-crm' ),
	);
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_portal_money_review_register_route', 40 );

/**
 * Header title for the route.
 *
 * @param array<string,string> $titles Route => title.
 * @return array<string,string>
 */
function mankai_portal_money_review_route_title( $titles ) {
	$titles                 = is_array( $titles ) ? $titles : array();
	$titles['money-review'] = __( 'Money review', 'mankai-crm' );
	return $titles;
}
add_filter( 'mankai_admin_portal_route_titles', 'mankai_portal_money_review_route_title' );

/**
 * Workspace registry entry (every route has exactly one).
 *
 * @param array<string,array<string,mixed>> $registry Destinations keyed by id.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_money_review_workspace_entry( $registry ) {
	$registry                 = is_array( $registry ) ? $registry : array();
	$registry['money-review'] = array(
		'route'             => 'money-review',
		'cps_tab'           => null,
		'workspace'         => 'money',
		'treatment'         => 'direct',
		'parent'            => null,
		'modes'             => array( 'both' ),
		'settings_group'    => null,
		'settings_parent'   => null,
		'settings_pageless' => false,
		'optional'          => false,
		'module'            => '',
		'highlight'         => null,
		'label'             => 'Money review',
		'notes'             => 'Income, expenses, what sells and the reports to keep (features/money-review/).',
	);
	return $registry;
}
add_filter( 'mankai_admin_portal_workspace_registry', 'mankai_portal_money_review_workspace_entry' );

/**
 * "Money review" as the last row of the Bookkeeping run in the Money menu, and
 * Money as the lit top-bar pill on the page.
 *
 * @param array<int,array<string,mixed>> $items Top bar items.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_menu_row( $items ) {
	if ( ! is_array( $items ) ) {
		return $items;
	}
	foreach ( $items as $i => $item ) {
		if ( ! is_array( $item ) || 'money' !== ( $item['route'] ?? '' ) ) {
			continue;
		}
		$children = array_values( (array) ( $item['children'] ?? array() ) );
		$row      = array(
			'label' => __( 'Money review', 'mankai-crm' ),
			'route' => 'money-review',
			'icon'  => 'svg:<path d="M21 12c.552 0 1.005-.449.95-.998a10 10 0 0 0-8.953-8.951c-.55-.055-.998.398-.998.95v8a1 1 0 0 0 1 1z"/><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/>',
		);
		$at       = mankai_portal_money_review_bookkeeping_end( $children );
		if ( null === $at ) {
			$children[] = function_exists( 'mankai_admin_portal_nav_heading_row' ) ? mankai_admin_portal_nav_heading_row( __( 'Bookkeeping', 'mankai-crm' ) ) : array(
				'nav_heading' => true,
				'label'       => __( 'Bookkeeping', 'mankai-crm' ),
			);
			$children[] = $row;
		} else {
			array_splice( $children, $at, 0, array( $row ) );
		}
		$peers                      = (array) ( $item['peer_routes'] ?? array() );
		$peers[]                    = 'money-review';
		$items[ $i ]['children']    = $children;
		$items[ $i ]['peer_routes'] = array_values( array_unique( $peers ) );
	}
	return $items;
}
add_filter( 'mankai_admin_portal_flat_top_nav_items', 'mankai_portal_money_review_menu_row' );

/**
 * Where the Bookkeeping run ends in the Money menu (the next heading, or the
 * end of the list), or null when the menu has no Bookkeeping heading.
 *
 * @param array<int,array<string,mixed>> $children Menu rows and headings.
 * @return int|null
 */
function mankai_portal_money_review_bookkeeping_end( array $children ) {
	$start = null;
	foreach ( $children as $i => $child ) {
		if ( empty( $child['nav_heading'] ) ) {
			continue;
		}
		if ( null !== $start ) {
			return $i;
		}
		if ( __( 'Bookkeeping', 'mankai-crm' ) === (string) ( $child['label'] ?? '' ) ) {
			$start = $i;
		}
	}
	return null === $start ? null : count( $children );
}

/**
 * Link to the page, optionally on a range.
 *
 * @param int $days 30, 90 or 365 (0 for the default).
 * @return string
 */
function mankai_portal_money_review_url( $days = 0 ) {
	$args = $days > 0 ? array( 'range' => (int) $days ) : array();
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'money-review', $args );
	}
	return add_query_arg( $args, admin_url( 'admin.php?page=mankai&route=money-review' ) );
}
