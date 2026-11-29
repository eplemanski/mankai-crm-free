<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds nav rows from the stored shell menu, skipping disabled, hidden and repeated routes.
 *
 * @param mixed  $menu_items      Stored shell menu rows.
 * @param array  $routes          Portal route definitions keyed by route key.
 * @param string $active_menu_key Menu key to mark active.
 * @return array<int, array<string, mixed>> Navigation rows.
 */
function mankai_portal_build_shell_nav_items_from_menu( $menu_items, $routes, $active_menu_key ) {
	$items       = array();
	$seen_routes = array();

	foreach ( (array) $menu_items as $item ) {
		if ( ! is_array( $item ) || empty( $item['enabled'] ) ) {
			continue;
		}

		$menu_key = sanitize_key( (string) ( $item['key'] ?? '' ) );
		if ( '' === $menu_key ) {
			continue;
		}

		$route_key = function_exists( 'mankai_portal_get_route_key_for_menu_key' ) ? mankai_portal_get_route_key_for_menu_key( $menu_key ) : '';
		if ( '' === $route_key || ! isset( $routes[ $route_key ] ) ) {
			continue;
		}
		if ( ! empty( $seen_routes[ $route_key ] ) || empty( $routes[ $route_key ]['menu_visible'] ) ) {
			continue;
		}

		if ( function_exists( 'mankai_portal_is_portal_route_enabled' ) && ! mankai_portal_is_portal_route_enabled( $route_key ) ) {
			continue;
		}

		$url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( $route_key ) : home_url( '/' );
		if ( '' === $url ) {
			continue;
		}

		$default_label = sanitize_text_field( (string) ( $routes[ $route_key ]['title'] ?? ucfirst( str_replace( '_', ' ', $menu_key ) ) ) );
		$label         = sanitize_text_field( (string) ( $item['label'] ?? $default_label ) );
		$label         = mankai_portal_menu_label_for_client( $menu_key, $label );
		if ( '' === $label ) {
			$label = $default_label;
		}

		$icon = sanitize_text_field( (string) ( $item['icon'] ?? ( $routes[ $route_key ]['icon'] ?? 'dashicons-admin-generic' ) ) );
		if ( '' === $icon ) {
			$icon = 'dashicons-admin-generic';
		}

		$items[]                   = array(
			'route_key' => $route_key,
			'menu_key'  => $menu_key,
			'label'     => $label,
			'url'       => esc_url( $url ),
			'icon'      => $icon,
			'active'    => ( $active_menu_key === $menu_key ),
		);
		$seen_routes[ $route_key ] = true;
	}

	return $items;
}

/**
 * Builds nav rows from every visible portal route when the stored menu gave none.
 *
 * @param array  $routes          Portal route definitions keyed by route key.
 * @param string $active_menu_key Menu key to mark active.
 * @return array<int, array<string, mixed>> Navigation rows.
 */
function mankai_portal_build_shell_nav_items_from_routes( $routes, $active_menu_key ) {
	$items = array();

	foreach ( $routes as $route_key => $route_def ) {
		$route_key = sanitize_key( (string) $route_key );
		if ( '' === $route_key || empty( $route_def['menu_visible'] ) ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_is_portal_route_enabled' ) && ! mankai_portal_is_portal_route_enabled( $route_key ) ) {
			continue;
		}

		$menu_key = function_exists( 'mankai_portal_get_menu_key_for_route' ) ? mankai_portal_get_menu_key_for_route( $route_key ) : $route_key;
		$menu_key = sanitize_key( (string) $menu_key );
		if ( '' === $menu_key ) {
			$menu_key = $route_key;
		}

		$url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( $route_key ) : '';
		if ( '' === $url ) {
			continue;
		}

		$default_label = sanitize_text_field( (string) ( $route_def['title'] ?? ucfirst( str_replace( '_', ' ', $menu_key ) ) ) );
		$icon          = sanitize_text_field( (string) ( $route_def['icon'] ?? 'dashicons-admin-generic' ) );
		if ( '' === $icon ) {
			$icon = 'dashicons-admin-generic';
		}

		$items[] = array(
			'route_key' => $route_key,
			'menu_key'  => $menu_key,
			'label'     => $default_label,
			'url'       => esc_url( $url ),
			'icon'      => $icon,
			'active'    => ( $active_menu_key === $menu_key ),
		);
	}

	return $items;
}

/**
 * Marks the nav row of the current route active when no row is active yet.
 *
 * @param array<int, array<string, mixed>> $items Navigation rows.
 * @return array<int, array<string, mixed>> Navigation rows with the active flag set.
 */
function mankai_portal_mark_shell_nav_items_active( $items ) {
	$has_active = false;
	foreach ( $items as &$item ) {
		if ( ! empty( $item['active'] ) ) {
			$has_active = true;
			break;
		}
	}
	unset( $item );

	if ( ! $has_active ) {
		$current_route_key = mankai_portal_get_current_portal_route_key();
		$current_menu_key  = function_exists( 'mankai_portal_get_menu_key_for_route' ) ? mankai_portal_get_menu_key_for_route( $current_route_key ) : $current_route_key;
		$current_menu_key  = sanitize_key( (string) $current_menu_key );

		foreach ( $items as &$item ) {
			$item['active'] = ( '' !== $current_menu_key && sanitize_key( (string) ( $item['menu_key'] ?? '' ) ) === $current_menu_key );
		}
		unset( $item );
	}

	return $items;
}
