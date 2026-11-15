<?php
/**
 * Website analytics: the Website analytics route (Studio › Website › Analytics),
 * its title, workspace entry and menu row, and the "Hide" action on the
 * Overview's install card. Everything registers through the shell's filters.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the Website analytics route. Priority 40 runs after the Photography Theme's
 * route map, like the other Website routes.
 *
 * @param array<string,array<string,mixed>> $routes Route map.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_analytics_register_route( $routes ) {
	$routes                      = is_array( $routes ) ? $routes : array();
	$routes['website-analytics'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Website analytics', 'mankai-crm' ),
	);
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_portal_analytics_register_route', 40 );

/**
 * Header title for the route.
 *
 * @param array<string,string> $titles Route => title.
 * @return array<string,string>
 */
function mankai_portal_analytics_route_title( $titles ) {
	$titles                      = is_array( $titles ) ? $titles : array();
	$titles['website-analytics'] = __( 'Website analytics', 'mankai-crm' );
	return $titles;
}
add_filter( 'mankai_admin_portal_route_titles', 'mankai_portal_analytics_route_title' );

/**
 * Workspace registry entry (every route has exactly one).
 *
 * @param array<string,array<string,mixed>> $registry Destinations keyed by id.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_analytics_workspace_entry( $registry ) {
	$registry                      = is_array( $registry ) ? $registry : array();
	$registry['website-analytics'] = array(
		'route'             => 'website-analytics',
		'cps_tab'           => null,
		'workspace'         => 'website',
		'treatment'         => 'direct',
		'parent'            => null,
		'modes'             => array( 'both' ),
		'settings_group'    => null,
		'settings_parent'   => null,
		'settings_pageless' => false,
		'optional'          => false,
		'module'            => '',
		'highlight'         => null,
		'label'             => 'Website analytics',
		'notes'             => 'Visitor numbers read from Koko Analytics (features/website-analytics/).',
	);
	return $registry;
}
add_filter( 'mankai_admin_portal_workspace_registry', 'mankai_portal_analytics_workspace_entry' );

/**
 * "Analytics" row in the Marketing menu's Results column (a Results heading is added when the menu has none).
 * The row's route is a child of the Marketing section, so Marketing is the lit top-bar pill on the page.
 *
 * @param array<int,array<string,mixed>> $children Heading and row list.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_analytics_marketing_menu_row( $children ) {
	$children = is_array( $children ) ? array_values( $children ) : array();
	$row      = array(
		'label' => __( 'Analytics', 'mankai-crm' ),
		'route' => 'website-analytics',
		'icon'  => 'svg:<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
	);
	$heading  = null;
	foreach ( $children as $i => $child ) {
		if ( ! empty( $child['nav_heading'] ) && __( 'Results', 'mankai-crm' ) === (string) ( $child['label'] ?? '' ) ) {
			$heading = $i;
		}
	}
	if ( null === $heading ) {
		$children[] = function_exists( 'mankai_admin_portal_nav_heading_row' ) ? mankai_admin_portal_nav_heading_row( __( 'Results', 'mankai-crm' ) ) : array(
			'nav_heading' => true,
			'label'       => __( 'Results', 'mankai-crm' ),
		);
	}
	$children[] = $row;
	return $children;
}
add_filter( 'mankai_admin_portal_marketing_top_nav_children', 'mankai_portal_analytics_marketing_menu_row' );

/**
 * "Hide" on the Overview's install card: stop suggesting an analytics plugin to
 * this user. The card comes back on its own once Koko is running.
 *
 * @return void
 */
function mankai_portal_analytics_hide_install_card() {
	check_admin_referer( 'mankai_portal_analytics_hide' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), 403 );
	}
	update_user_meta( get_current_user_id(), 'mankai_portal_analytics_hide_install', 1 );
	wp_safe_redirect( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '' ) : admin_url( 'admin.php?page=mankai' ) );
	exit;
}
add_action( 'admin_post_mankai_portal_analytics_hide', 'mankai_portal_analytics_hide_install_card' );

/**
 * Whether this user hid the install card.
 *
 * @return bool
 */
function mankai_portal_analytics_install_card_hidden() {
	return (bool) get_user_meta( get_current_user_id(), 'mankai_portal_analytics_hide_install', true );
}

/**
 * Link behind the card's "Hide" button.
 *
 * @return string
 */
function mankai_portal_analytics_hide_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=mankai_portal_analytics_hide' ), 'mankai_portal_analytics_hide' );
}
