<?php
/**
 * The top bar's Marketing section and the Print shop column of the Studio menu: where the website content
 * rows (Portfolio, Testimonials, Blog), Analytics and the print rows sit in the menu. Routes and pages are
 * the same wherever a row sits.
 *
 * Both are built from the route map, so a row appears only when its page exists. Other modules add to the
 * Marketing section through the `mankai_admin_portal_marketing_top_nav_children` filter.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Print shop column of the Studio menu: Print Orders and Products. The retired product pages stay as
 * aliases of Products so it keeps its current-row mark on them.
 *
 * @return array<int, array<string, mixed>> Rows (empty when the print pages are not available).
 */
function mankai_admin_portal_get_print_nav_rows() {
	$map  = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$icon = mankai_admin_portal_get_nav_icon_set();
	$mark = isset( $icon['print'] ) ? $icon['print'] : $icon['gallery'];
	$rows = array();
	if ( isset( $map['print-orders'] ) ) {
		$rows[] = array(
			'label' => __( 'Print Orders', 'mankai-crm' ),
			'route' => 'print-orders',
			'icon'  => $mark,
		);
	}
	if ( isset( $map['print-products'] ) ) {
		$rows[] = array(
			'label'        => __( 'Products', 'mankai-crm' ),
			'route'        => 'print-products',
			'icon'         => $mark,
			'alias_routes' => array( 'print-products-edit' ),
		);
	}
	return $rows;
}

/**
 * The "Website content" column of the Marketing menu: Portfolio, Testimonials and Blog, each only when its
 * page exists and the website section is available. Archives and Categories are buttons on their own
 * page; they stay aliases so the row still lights on them.
 *
 * @return array<int, array<string, mixed>> Rows.
 */
function mankai_admin_portal_get_website_content_nav_rows() {
	$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	if ( function_exists( 'mankai_admin_portal_is_website_workspace_available' ) && ! mankai_admin_portal_is_website_workspace_available() ) {
		return array();
	}
	$has   = static function ( $slug ) use ( $map ) {
		return isset( $map[ $slug ] );
	};
	$icon  = mankai_admin_portal_get_nav_icon_set();
	$alias = static function ( $archives, $categories ) use ( $has ) {
		return array_values( array_filter( array( $archives, $categories ), $has ) );
	};
	$rows  = array();

	if ( $has( 'website-public-galleries' ) ) {
		$portfolio = array(
			'label' => __( 'Portfolio', 'mankai-crm' ),
			'route' => 'website-public-galleries',
			'icon'  => $icon['gallery'],
		);
		// D15: a locked section keeps its row (and its explainer) and carries a badge.
		if ( function_exists( 'mankai_admin_portal_website_builder_section_needs_builder' )
			&& mankai_admin_portal_website_builder_section_needs_builder( 'mankai_portfolio' ) ) {
			$portfolio['badge'] = mankai_admin_portal_website_builder_needs_builder_badge_text();
		}
		$aliases = $alias( 'website-public-galleries-archives', 'website-public-galleries-categories' );
		if ( ! empty( $aliases ) ) {
			$portfolio['alias_routes'] = $aliases;
		}
		$rows[] = $portfolio;
	}

	if ( $has( 'website-testimonials' ) ) {
		$testimonials = array(
			'label' => __( 'Testimonials', 'mankai-crm' ),
			'route' => 'website-testimonials',
			'icon'  => $icon['forms'],
		);
		if ( $has( 'website-testimonial-incentives' ) ) {
			$testimonials['alias_routes'] = array( 'website-testimonial-incentives' );
		}
		$rows[] = $testimonials;
	}

	if ( $has( 'website-blog' ) ) {
		$blog    = array(
			'label' => __( 'Blog', 'mankai-crm' ),
			'route' => 'website-blog',
			'icon'  => $icon['content'],
		);
		$aliases = $alias( 'website-blog-archives', 'website-blog-categories' );
		if ( ! empty( $aliases ) ) {
			$blog['alias_routes'] = $aliases;
		}
		$rows[] = $blog;
	}

	return $rows;
}

/**
 * Every route a menu section answers to: its rows' routes and their aliases.
 *
 * @param array<int, array<string, mixed>> $children Heading and row list.
 * @return array<int, string>
 */
function mankai_admin_portal_nav_children_routes( array $children ) {
	$routes = array();
	foreach ( $children as $child ) {
		if ( ! is_array( $child ) || ! empty( $child['nav_heading'] ) ) {
			continue;
		}
		if ( ! empty( $child['route'] ) ) {
			$routes[] = (string) $child['route'];
		}
		foreach ( (array) ( $child['alias_routes'] ?? array() ) as $alias ) {
			$routes[] = (string) $alias;
		}
	}
	return array_values( array_unique( $routes ) );
}

/**
 * Marketing mega panel for the flat top bar, same component as Studio.
 *
 *   Website content: Portfolio, Testimonials, Blog
 *   Results: Analytics (added by its feature through the filter below)
 *
 * Other modules add columns with `mankai_admin_portal_marketing_top_nav_children` (a flat heading + row list,
 * like Studio's). The section is not shown when it would hold no rows. Pressing its label opens the first
 * row.
 *
 * @return array<string, mixed>|null
 */
function mankai_admin_portal_get_marketing_top_nav_item() {
	$children = array();
	$content  = mankai_admin_portal_get_website_content_nav_rows();
	if ( ! empty( $content ) ) {
		$children[] = mankai_admin_portal_nav_heading_row( __( 'Website content', 'mankai-crm' ) );
		foreach ( $content as $row ) {
			$children[] = $row;
		}
	}

	/**
	 * Filter the Marketing mega-panel children (heading rows included).
	 *
	 * @param array<int, array<string, mixed>> $children Flat heading + row list.
	 */
	$children = apply_filters( 'mankai_admin_portal_marketing_top_nav_children', $children );
	$children = is_array( $children ) ? array_values( $children ) : array();

	$first = null;
	foreach ( $children as $child ) {
		if ( is_array( $child ) && empty( $child['nav_heading'] ) && ( ! empty( $child['route'] ) || ! empty( $child['url'] ) ) ) {
			$first = $child;
			break;
		}
	}
	if ( null === $first ) {
		return null;
	}

	$icon = mankai_admin_portal_get_nav_icon_set();
	$url  = ! empty( $first['url'] ) ? (string) $first['url'] : ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( (string) $first['route'] ) : '' );

	return array(
		'label'       => __( 'Marketing', 'mankai-crm' ),
		'route'       => 'marketing',
		'url'         => $url,
		'icon'        => $icon['sales'],
		'nav_group'   => true,
		'nav_mega'    => true,
		'peer_routes' => array_values( array_unique( array_merge( array( 'marketing' ), mankai_admin_portal_nav_children_routes( $children ) ) ) ),
		'children'    => $children,
	);
}
