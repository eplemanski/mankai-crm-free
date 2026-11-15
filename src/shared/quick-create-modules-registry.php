<?php
/**
 * Canonical quick-create modules for Sessions and Galleries.
 *
 * These are the permanent, page-bound create UX surfaces. Do not revert them to
 * legacy full-page add flows (cp_add_session full form, old gallery pages).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of permanent quick-create modules.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_quick_create_modules_registry() {
	return array(
		'session' => array(
			'entity'                => 'session',
			'module'                => 'sessions',
			'modal_id'              => 'cp-cal-quick-modal',
			'open_attr'             => 'data-cp-open-quick-session',
			'deep_link_param'       => 'cp_quick_session',
			'legacy_redirect_param' => 'cp_add_session',
			'owner_routes'          => array( 'sessions', 'calendar' ),
			'shell_on_workspace'    => true,
			'print_callback'        => 'mankai_portal_sessions_print_quick_session_create_hub',
		),
		'gallery' => array(
			'entity'          => 'gallery',
			'module'          => 'galleries',
			'modal_id'        => 'cp-gal-add-modal',
			'open_class'      => 'cp-gal-open-add-modal',
			'deep_link_param' => 'cp_add_gallery',
			'owner_routes'    => array( 'galleries' ),
			'print_callback'  => 'mankai_portal_admin_render_gallery_add_modal_assets',
		),
	);
}

/**
 * One module's registry row.
 *
 * @param string $key session|gallery.
 * @return array<string,mixed>|null
 */
function mankai_portal_quick_create_module_config( $key ) {
	$registry = mankai_portal_quick_create_modules_registry();
	$key      = sanitize_key( (string) $key );
	return isset( $registry[ $key ] ) ? $registry[ $key ] : null;
}

/**
 * Deep-link query args for a quick-create module (canonical param only).
 *
 * @param string $key session|gallery.
 * @return array<string,string>
 */
function mankai_portal_quick_create_module_deep_link_args( $key ) {
	$config = mankai_portal_quick_create_module_config( $key );
	if ( ! $config || empty( $config['deep_link_param'] ) ) {
		return array();
	}
	return array( (string) $config['deep_link_param'] => '1' );
}

/**
 * Whether a module's CRM feature flag is on.
 *
 * @param string $key session|gallery.
 * @return bool
 */
function mankai_portal_quick_create_module_is_active( $key ) {
	$config = mankai_portal_quick_create_module_config( $key );
	if ( ! $config || empty( $config['module'] ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) ) {
		return true;
	}
	return (bool) mankai_portal_module_enabled( (string) $config['module'] );
}

/**
 * Print a page-bound quick-create module once (owner route / workspace).
 *
 * @param string $key session|gallery.
 * @return void
 */
function mankai_portal_print_page_bound_quick_create_module( $key ) {
	$config = mankai_portal_quick_create_module_config( $key );
	if ( ! $config || ! mankai_portal_quick_create_module_is_active( $key ) ) {
		return;
	}
	$callback = isset( $config['print_callback'] ) ? (string) $config['print_callback'] : '';
	if ( '' === $callback || ! is_callable( $callback ) ) {
		return;
	}
	call_user_func( $callback );
}

/**
 * Whether a route prints its own copy of a quick-create module, so the shell leaves its copy out. A workspace view
 * of an owner route marked `shell_on_workspace` uses the shell's copy (the same markup, printed outside `<main>`).
 *
 * @param string      $key        session|gallery.
 * @param string      $route_base Route base slug (sessions, galleries, ...).
 * @param string|null $route      The full route for the workspace test; null for the current request's.
 * @return bool
 */
function mankai_portal_quick_create_module_owned_by( $key, $route_base, $route = null ) {
	$config     = mankai_portal_quick_create_module_config( $key );
	$route_base = sanitize_key( (string) $route_base );
	$owners     = $config && isset( $config['owner_routes'] ) && is_array( $config['owner_routes'] ) ? $config['owner_routes'] : array();
	if ( ! in_array( $route_base, $owners, true ) ) {
		return false;
	}
	return ! ( ! empty( $config['shell_on_workspace'] )
		&& function_exists( 'mankai_workspace_is_workspace_view_request' )
		&& mankai_workspace_is_workspace_view_request( $route ) );
}

/**
 * Shell fallback copies for routes that do not own the modal markup.
 *
 * @param string $active_route_base Route base slug (sessions, galleries, …).
 * @param bool   $is_photographer   Sessions module enabled (legacy shell arg).
 * @return void
 */
function mankai_portal_shell_print_fallback_quick_create_modules( $active_route_base, $is_photographer ) {
	$active_route_base = sanitize_key( (string) $active_route_base );

	foreach ( array_keys( mankai_portal_quick_create_modules_registry() ) as $key ) {
		if ( mankai_portal_quick_create_module_owned_by( $key, $active_route_base ) ) {
			continue;
		}

		if ( 'session' === $key && ! $is_photographer ) {
			continue;
		}

		mankai_portal_print_page_bound_quick_create_module( $key );
	}
}
