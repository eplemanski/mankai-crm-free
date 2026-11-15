<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'route-modules.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'routing-definitions.php';

// Managed portal routing, page sync, and safe page takeover.

if ( ! defined( 'MANKAI_PORTAL_OPT_MANAGED_PAGES' ) ) {
	define( 'MANKAI_PORTAL_OPT_MANAGED_PAGES', 'mankai_portal_managed_pages' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH' ) ) {
	define( 'MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH', 'mankai_portal_managed_sync_hash' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED' ) ) {
	define( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED', 'mankai_portal_rewrite_flush_needed' );
}
if ( ! defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) ) {
	define( 'MANKAI_SYSTEM_PAGE_META_KEY', '_mankai_system_page' );
}

/**
 * Mark a portal route page and every ancestor as a Mankai system page (admin list separation).
 *
 * @param int $page_id Leaf or intermediate page ID under the client portal path.
 */
function mankai_mark_portal_system_page_branch( $page_id ) {
	if ( ! defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) ) {
		return;
	}
	$pid = absint( $page_id );
	if ( ! $pid ) {
		return;
	}
	while ( $pid > 0 ) {
		update_post_meta( $pid, MANKAI_SYSTEM_PAGE_META_KEY, '1' );
		$post = get_post( $pid );
		$pid  = ( $post instanceof WP_Post ) ? (int) $post->post_parent : 0;
	}
}

if ( defined( 'MANKAI_PORTAL_FILE' ) && function_exists( 'register_activation_hook' ) ) {
	register_activation_hook( MANKAI_PORTAL_FILE, 'mankai_portal_activate_managed_routes' );
}

/**
 * Syncs managed portal pages, stores the sync hash, and flushes rewrite rules.
 *
 * @return void
 */
function mankai_portal_activate_managed_routes() {
	if ( function_exists( 'mankai_portal_mark_portal_routes_dirty' ) ) {
		mankai_portal_mark_portal_routes_dirty();
	}
	if ( function_exists( 'mankai_portal_sync_managed_pages' ) ) {
		mankai_portal_sync_managed_pages();
	}
	if ( function_exists( 'mankai_portal_get_managed_pages_sync_hash' ) ) {
		update_option( MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH, mankai_portal_get_managed_pages_sync_hash(), false );
	}
	flush_rewrite_rules( false );
}
/**
 * Returns the sanitized portal base slug, using account when the setting is empty.
 *
 * @return string Portal base slug.
 */
function mankai_portal_get_portal_base_slug() {
	$slug = function_exists( 'mankai_portal_get_portal_base_slug_setting' ) ? mankai_portal_get_portal_base_slug_setting() : 'account';
	$slug = sanitize_title( (string) $slug );
	if ( '' === $slug ) {
		$slug = 'account';
	}
	return $slug;
}

/**
 * Returns portal route definitions after the Sessions plan and the route filter.
 *
 * @return array<string, array<string, mixed>> Route definitions keyed by route key.
 */
function mankai_portal_get_portal_route_definitions() {
	$routes = array_merge( mankai_portal_get_primary_route_definitions(), mankai_portal_get_secondary_route_definitions() );

	$galleries_on = function_exists( 'mankai_portal_module_enabled' ) ? (bool) mankai_portal_module_enabled( 'galleries' ) : true;
	$print_on     = function_exists( 'mankai_portal_module_enabled' ) ? (bool) mankai_portal_module_enabled( 'print' ) : true;

	if ( isset( $routes['dashboard'] ) ) {
		$routes['dashboard']['icon'] = 'dashicons-calendar-alt';
	}
	if ( isset( $routes['appointments'] ) ) {
		$routes['appointments']['title'] = __( 'Upcoming Sessions', 'mankai-crm' );
	}

	if ( $galleries_on ) {
		$routes = mankai_portal_add_gallery_route_definitions( $routes );
	}

	if ( $print_on ) {
		$routes = mankai_portal_add_print_route_definition( $routes );
	}

	$routes = mankai_portal_add_quote_questionnaire_route_definitions( $routes );

	if ( function_exists( 'mankai_portal_work_route_plan' ) ) {
		$routes = mankai_portal_apply_work_route_plan_to_routes(
			$routes,
			mankai_portal_work_route_plan( null, mankai_portal_get_portal_base_slug() )
		);
	}

	return apply_filters( 'mankai_portal_route_definitions', $routes );
}

/**
 * Apply the Sessions module plan onto route definitions.
 *
 * The old /account/projects paths are carried as Sessions legacy paths so a
 * leftover client bookmark resolves here before anything can 404 it. The
 * redirect itself is mankai_portal_redirect_projects_alias_to_sessions().
 *
 * @param array<string, array<string, mixed>> $routes Route definitions.
 * @param array<string, mixed>                $plan   From mankai_portal_work_route_plan().
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_apply_work_route_plan_to_routes( $routes, $plan ) {
	if ( ! is_array( $routes ) ) {
		$routes = array();
	}
	if ( ! is_array( $plan ) ) {
		return $routes;
	}

	$sessions_on = ! empty( $plan['sessions']['enabled'] );

	$sessions_legacy = array( 'projects' );
	if ( defined( 'MANKAI_PORTAL_PATH_PROJECTS' ) ) {
		$sessions_legacy[] = MANKAI_PORTAL_PATH_PROJECTS;
	}
	if ( defined( 'MANKAI_PORTAL_SLUG_PROJECTS' ) ) {
		$sessions_legacy[] = MANKAI_PORTAL_SLUG_PROJECTS;
	}
	$plan_legacy     = isset( $plan['sessions']['legacy_paths'] ) ? (array) $plan['sessions']['legacy_paths'] : array();
	$sessions_legacy = array_values( array_unique( array_merge( $sessions_legacy, $plan_legacy ) ) );

	if ( isset( $routes['sessions'] ) && is_array( $routes['sessions'] ) ) {
		$routes['sessions']['feature_key']   = 'sessions';
		$routes['sessions']['relative_path'] = 'sessions';
		$routes['sessions']['ensure_page']   = $sessions_on;
		$routes['sessions']['menu_visible']  = $sessions_on;
		$routes['sessions']['legacy_paths']  = $sessions_legacy;
	}

	if ( isset( $routes['session_view'] ) && is_array( $routes['session_view'] ) ) {
		$routes['session_view']['feature_key']  = 'sessions';
		$routes['session_view']['ensure_page']  = $sessions_on;
		$routes['session_view']['menu_visible'] = false;
	}

	return $routes;
}

/**
 * Returns one portal route definition.
 *
 * @param string $route_key Route key.
 * @return array<string, mixed> Route definition, or an empty array when the key is unknown.
 */
function mankai_portal_get_portal_route_definition( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	$routes    = mankai_portal_get_portal_route_definitions();
	return isset( $routes[ $route_key ] ) && is_array( $routes[ $route_key ] ) ? $routes[ $route_key ] : array();
}

/**
 * Returns the portal path for a route, without a leading slash.
 *
 * @param string $route_key Route key.
 * @return string Base slug plus the relative path, or an empty string when the route is unknown.
 */
function mankai_portal_get_portal_route_path( $route_key ) {
	$def = mankai_portal_get_portal_route_definition( $route_key );
	if ( empty( $def ) ) {
		return '';
	}

	$base     = mankai_portal_get_portal_base_slug();
	$relative = trim( (string) ( $def['relative_path'] ?? '' ), '/' );

	if ( '' === $relative ) {
		return $base;
	}

	return trim( $base . '/' . $relative, '/' );
}

/**
 * Returns the trimmed unique legacy paths stored on a route definition.
 *
 * @param string $route_key Route key.
 * @return array<int, string> Legacy paths.
 */
function mankai_portal_get_portal_route_legacy_paths( $route_key ) {
	$def   = mankai_portal_get_portal_route_definition( $route_key );
	$paths = array();

	foreach ( (array) ( $def['legacy_paths'] ?? array() ) as $path ) {
		$path = trim( (string) $path, "/ \t\n\r\0\x0B" );
		if ( '' !== $path ) {
			$paths[] = $path;
		}
	}

	return array_values( array_unique( $paths ) );
}

/**
 * Returns the primary path and legacy paths that can match a route.
 *
 * @param string $route_key Route key.
 * @return array<int, string> Unique non-empty paths.
 */
function mankai_portal_get_portal_route_path_candidates( $route_key ) {
	$paths = array();

	$primary = mankai_portal_get_portal_route_path( $route_key );
	if ( '' !== $primary ) {
		$paths[] = $primary;
	}

	$paths = array_merge( $paths, mankai_portal_get_portal_route_legacy_paths( $route_key ) );
	$paths = array_values( array_unique( array_filter( array_map( 'trim', $paths ) ) ) );

	return $paths;
}

/**
 * Returns a URL for a route, preferring an existing page permalink.
 *
 * @param string $route_key Route key.
 * @return string|false Permalink of the first matching page, false when that lookup fails, or the home URL when no page exists.
 */
function mankai_portal_get_portal_route_url( $route_key ) {
	$paths = mankai_portal_get_portal_route_path_candidates( $route_key );

	foreach ( $paths as $path ) {
		$page = get_page_by_path( $path );
		if ( $page instanceof WP_Post ) {
			return get_permalink( $page );
		}
	}

	$primary = mankai_portal_get_portal_route_path( $route_key );
	if ( '' === $primary ) {
		$primary = mankai_portal_get_portal_base_slug();
	}

	return home_url( '/' . trim( $primary, '/' ) . '/' );
}

/**
 * Checks whether a portal route is enabled.
 *
 * @param string $route_key Route key.
 * @return bool False when the route is unknown or turned off, true when it has no feature key or that feature is enabled.
 */
function mankai_portal_is_portal_route_enabled( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( function_exists( 'mankai_portal_work_route_enabled' ) && in_array( $route_key, array( 'sessions', 'session_view' ), true ) ) {
		return mankai_portal_work_route_enabled( $route_key );
	}

	$def = mankai_portal_get_portal_route_definition( $route_key );
	if ( empty( $def ) ) {
		return false;
	}

	$feature_key = sanitize_key( (string) ( $def['feature_key'] ?? '' ) );
	if ( '' === $feature_key ) {
		return true;
	}

	return function_exists( 'mankai_portal_is_portal_feature_enabled' ) ? mankai_portal_is_portal_feature_enabled( $feature_key ) : true;
}

/**
 * Returns the menu key for a route, falling back to the route key.
 *
 * @param string $route_key Route key.
 * @return string Menu key, or an empty string when the route is unknown.
 */
function mankai_portal_get_menu_key_for_route( $route_key ) {
	$def = mankai_portal_get_portal_route_definition( $route_key );
	if ( empty( $def ) ) {
		return '';
	}

	$menu_key = sanitize_key( (string) ( $def['menu_key'] ?? '' ) );
	if ( '' !== $menu_key ) {
		return $menu_key;
	}

	return sanitize_key( (string) $route_key );
}

/**
 * Returns the visible route key that uses a menu key.
 *
 * @param string $menu_key Menu key.
 * @return string Route key, or an empty string when no visible route uses that menu key.
 */
function mankai_portal_get_route_key_for_menu_key( $menu_key ) {
	$menu_key = sanitize_key( (string) $menu_key );
	if ( '' === $menu_key ) {
		return '';
	}

	$routes = mankai_portal_get_portal_route_definitions();
	foreach ( $routes as $route_key => $def ) {
		if ( empty( $def['menu_visible'] ) ) {
			continue;
		}
		if ( $menu_key === sanitize_key( (string) ( $def['menu_key'] ?? '' ) ) ) {
			return sanitize_key( (string) $route_key );
		}
	}

	return '';
}

/**
 * Returns stored managed page IDs keyed by route key.
 *
 * @return array<string, int> Page IDs, with empty or invalid entries removed.
 */
function mankai_portal_get_managed_page_ids() {
	$raw = get_option( MANKAI_PORTAL_OPT_MANAGED_PAGES, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$clean = array();
	foreach ( $raw as $route_key => $page_id ) {
		$route_key = sanitize_key( (string) $route_key );
		$page_id   = absint( $page_id );
		if ( '' === $route_key || ! $page_id ) {
			continue;
		}
		$clean[ $route_key ] = $page_id;
	}

	return $clean;
}

/**
 * Deletes the managed page sync hash so routes are synced again.
 *
 * @return void
 */
function mankai_portal_mark_portal_routes_dirty() {
	delete_option( MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH );
}

/**
 * Resolves the managed route key for a portal page.
 *
 * @param int|WP_Post $page Page ID or page object.
 * @return string Route key, or an empty string when the page is not a managed portal page.
 */
function mankai_portal_get_route_key_from_page( $page ) {
	if ( is_numeric( $page ) ) {
		$page = get_post( absint( $page ) );
	}
	if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
		return '';
	}

	$page_id       = absint( $page->ID );
	$page_path     = trim( (string) get_page_uri( $page ), '/' );
	$managed_map   = mankai_portal_get_managed_page_ids();
	$routes        = mankai_portal_get_portal_route_definitions();
	$route_by_meta = sanitize_key( (string) get_post_meta( $page_id, '_mankai_portal_managed_route', true ) );
	if ( $route_by_meta && isset( $routes[ $route_by_meta ] ) ) {
		return mankai_portal_canonicalize_work_route_key( $route_by_meta, $page_path );
	}

	foreach ( $managed_map as $route_key => $managed_id ) {
		if ( $page_id === absint( $managed_id ) ) {
			return mankai_portal_canonicalize_work_route_key( sanitize_key( (string) $route_key ), $page_path );
		}
	}

	if ( '' === $page_path ) {
		return '';
	}

	$page_content = (string) $page->post_content;

	foreach ( $routes as $route_key => $def ) {
		$route_key  = sanitize_key( (string) $route_key );
		$primary    = trim( (string) mankai_portal_get_portal_route_path( $route_key ), '/' );
		$legacy     = mankai_portal_get_portal_route_legacy_paths( $route_key );
		$shortcode  = trim( (string) ( $def['shortcode'] ?? '' ) );
		$legacy_hit = false;

		if ( '' !== $primary && $page_path === $primary ) {
			return mankai_portal_canonicalize_work_route_key( $route_key, $page_path );
		}

		foreach ( $legacy as $legacy_path ) {
			$legacy_path = trim( (string) $legacy_path, '/' );
			if ( '' === $legacy_path ) {
				continue;
			}

			if ( $page_path === $legacy_path ) {
				// Allow account-tree legacy routes to be trusted takeover paths
				// even when the page body is now builder-driven/legacy content.
				if ( mankai_portal_is_trusted_legacy_route_path( $legacy_path ) ) {
					return mankai_portal_canonicalize_work_route_key( $route_key, $page_path );
				}
				$legacy_hit = true;
				break;
			}
		}

		// Legacy slug takeover is only allowed for pages that already carry
		// plugin route metadata or the expected shortcode content.
		if ( $legacy_hit && '' !== $shortcode && mankai_portal_text_has_shortcode_markup( $page_content, $shortcode ) ) {
			return mankai_portal_canonicalize_work_route_key( $route_key, $page_path );
		}
	}

	return '';
}

/**
 * A stale `projects` route key on an existing page resolves as sessions.
 *
 * Managed pages created before the removal still carry the old key in meta.
 *
 * @param string $route_key Candidate route key.
 * @param string $page_path Page URI without leading slash. Unused.
 * @return string
 */
function mankai_portal_canonicalize_work_route_key( $route_key, $page_path = '' ) {
	unset( $page_path );
	$route_key = sanitize_key( (string) $route_key );

	return ( 'projects' === $route_key ) ? 'sessions' : $route_key;
}
/**
 * Checks whether a legacy path may be taken over without shortcode content.
 *
 * @param string $path Page or request path.
 * @return bool True when the path is under the portal base, is the legacy dashboard path, or contains a slash.
 */
function mankai_portal_is_trusted_legacy_route_path( $path ) {
	$path = trim( (string) $path, '/' );
	if ( '' === $path ) {
		return false;
	}

	$base_slug             = mankai_portal_get_portal_base_slug();
	$legacy_dashboard_path = defined( 'MANKAI_PORTAL_PATH_DASHBOARD' ) ? trim( (string) MANKAI_PORTAL_PATH_DASHBOARD, '/' ) : '';

	if ( '' !== $base_slug && ( $path === $base_slug || 0 === strpos( $path, $base_slug . '/' ) ) ) {
		return true;
	}

	if ( '' !== $legacy_dashboard_path && $path === $legacy_dashboard_path ) {
		return true;
	}

	return false !== strpos( $path, '/' );
}

/**
 * Checks whether a page resolves to a managed portal route.
 *
 * @param int|WP_Post $page Page ID or page object.
 * @return bool True when the page has a managed route key.
 */
function mankai_portal_is_managed_portal_page( $page ) {
	return '' !== mankai_portal_get_route_key_from_page( $page );
}

/**
 * Checks whether ensured portal pages are missing or no longer match their routes.
 *
 * @return bool True when a page is missing, is not a page, has the wrong path, or has the wrong route meta.
 */
function mankai_portal_managed_pages_need_sync() {
	$routes      = mankai_portal_get_portal_route_definitions();
	$managed_map = mankai_portal_get_managed_page_ids();

	foreach ( $routes as $route_key => $def ) {
		if ( empty( $def['ensure_page'] ) ) {
			continue;
		}

		$route_key = sanitize_key( (string) $route_key );
		$page_id   = absint( $managed_map[ $route_key ] ?? 0 );
		$path      = trim( (string) mankai_portal_get_portal_route_path( $route_key ), '/' );

		if ( ! $page_id || '' === $path ) {
			return true;
		}

		$page = get_post( $page_id );
		if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
			return true;
		}

		$page_path = trim( (string) get_page_uri( $page ), '/' );
		if ( $page_path !== $path ) {
			return true;
		}

		$meta_route = sanitize_key( (string) get_post_meta( $page_id, '_mankai_portal_managed_route', true ) );
		if ( $meta_route !== $route_key ) {
			return true;
		}
	}

	return false;
}

add_action( 'init', 'mankai_portal_maybe_sync_managed_pages', 35 );
/**
 * Syncs managed portal pages when the sync hash changed or the pages are out of date.
 *
 * @return void
 */
function mankai_portal_maybe_sync_managed_pages() {
	if ( wp_installing() ) {
		return;
	}

	$hash        = mankai_portal_get_managed_pages_sync_hash();
	$stored_hash = (string) get_option( MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH, '' );
	if ( $stored_hash === $hash && ! mankai_portal_managed_pages_check_due() ) {
		return;
	}

	mankai_portal_sync_managed_pages();
	update_option( MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH, $hash, false );
}

/**
 * Builds a hash of the base slug and the ensured route paths and shortcodes.
 *
 * @return string MD5 hash of the managed page fingerprint.
 */
function mankai_portal_get_managed_pages_sync_hash() {
	$fingerprint = array(
		'base_slug' => mankai_portal_get_portal_base_slug(),
		'routes'    => array(),
	);

	foreach ( mankai_portal_get_portal_route_definitions() as $route_key => $def ) {
		if ( empty( $def['ensure_page'] ) ) {
			continue;
		}
		$fingerprint['routes'][ $route_key ] = array(
			'path'      => mankai_portal_get_portal_route_path( $route_key ),
			'shortcode' => (string) ( $def['shortcode'] ?? '' ),
		);
	}

	return md5( maybe_serialize( $fingerprint ) );
}

/**
 * Creates missing managed pages, stores their route meta, and records the page map.
 *
 * @return array<string, int> Managed page IDs keyed by route key.
 */
function mankai_portal_sync_managed_pages() {
	$existing_map = mankai_portal_get_managed_page_ids();
	$new_map      = array();
	$did_change   = false;

	foreach ( mankai_portal_get_portal_route_definitions() as $route_key => $def ) {
		if ( empty( $def['ensure_page'] ) ) {
			continue;
		}

		$route_key = sanitize_key( (string) $route_key );
		$path      = mankai_portal_get_portal_route_path( $route_key );
		if ( '' === $path ) {
			continue;
		}

		$page = get_page_by_path( $path );

		if ( ! ( $page instanceof WP_Post ) && 'sessions' === $route_key ) {
			$page = mankai_portal_find_existing_sessions_managed_page( $path, $existing_map );
		}

		if ( ! ( $page instanceof WP_Post ) ) {
			$page = mankai_portal_ensure_page_by_path(
				$path,
				sanitize_text_field( (string) ( $def['title'] ?? ucfirst( str_replace( '_', ' ', $route_key ) ) ) ),
				(string) ( $def['shortcode'] ?? '' )
			);
			if ( $page instanceof WP_Post ) {
				$did_change = true;
			}
		}

		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}

		$page_id               = absint( $page->ID );
		$new_map[ $route_key ] = $page_id;
		update_post_meta( $page_id, '_mankai_portal_managed_route', $route_key );

		if ( '' === trim( (string) $page->post_content ) && ! empty( $def['shortcode'] ) ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => (string) $def['shortcode'],
				)
			);
			$did_change = true;
		}
	}

	foreach ( array_unique( array_filter( array_map( 'absint', $new_map ) ) ) as $sys_page_id ) {
		if ( $sys_page_id ) {
			mankai_mark_portal_system_page_branch( $sys_page_id );
		}
	}
	mankai_flag_optional_portal_content_pages();

	if ( maybe_serialize( $new_map ) !== maybe_serialize( $existing_map ) ) {
		update_option( MANKAI_PORTAL_OPT_MANAGED_PAGES, $new_map, false );
		$did_change = true;
	}

	if ( $did_change ) {
		update_option( MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED, 1, false );
	}

	return $new_map;
}

/**
 * Reuse the photographer Sessions page already mapped under `projects`.
 *
 * Avoids creating a second /account/sessions page the menu would not use.
 *
 * @param string             $path         Canonical sessions path.
 * @param array<string, int> $existing_map Managed page ids.
 * @return WP_Post|null
 */
function mankai_portal_find_existing_sessions_managed_page( $path, $existing_map ) {
	$path = trim( (string) $path, '/' );
	if ( '' === $path || ! is_array( $existing_map ) ) {
		return null;
	}

	foreach ( array( 'sessions', 'projects' ) as $key ) {
		$page_id = absint( $existing_map[ $key ] ?? 0 );
		if ( ! $page_id ) {
			continue;
		}
		$page = get_post( $page_id );
		if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
			continue;
		}
		$uri = trim( (string) get_page_uri( $page ), '/' );
		if ( $uri === $path ) {
			return $page;
		}
	}

	return null;
}

/**
 * Creates any missing pages for a path and returns the final page.
 *
 * @param string $path    Full page path, with segments separated by slashes.
 * @param string $title   Title used for the final path segment.
 * @param string $content Content stored on the final path segment.
 * @return WP_Post|null   The page at that path, or null when a segment cannot be created.
 */
function mankai_portal_ensure_page_by_path( $path, $title, $content = '' ) {
	$path  = trim( (string) $path, '/' );
	$title = sanitize_text_field( (string) $title );
	if ( '' === $path ) {
		return null;
	}

	$segments = array_values( array_filter( array_map( 'sanitize_title', explode( '/', $path ) ) ) );
	if ( empty( $segments ) ) {
		return null;
	}

	$parent_id    = 0;
	$current_path = '';
	$last_index   = count( $segments ) - 1;

	foreach ( $segments as $index => $segment ) {
		$current_path = '' === $current_path ? $segment : $current_path . '/' . $segment;
		$existing     = get_page_by_path( $current_path );

		if ( $existing instanceof WP_Post ) {
			$parent_id = (int) $existing->ID;
			continue;
		}

		$is_last       = ( $index === $last_index );
		$default_title = ucwords( str_replace( array( '-', '_' ), ' ', $segment ) );
		$page_title    = $is_last && '' !== $title ? $title : $default_title;
		$page_content  = $is_last ? (string) $content : '';

		$new_page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_name'    => $segment,
				'post_title'   => $page_title,
				'post_content' => $page_content,
			),
			true
		);

		if ( is_wp_error( $new_page_id ) || ! $new_page_id ) {
			return null;
		}

		$parent_id = (int) $new_page_id;
	}

	return $parent_id ? get_post( $parent_id ) : null;
}

add_action( 'init', 'mankai_portal_maybe_flush_rewrite_rules', 99 );
/**
 * Flushes rewrite rules when a managed page change has requested it.
 *
 * @return void
 */
function mankai_portal_maybe_flush_rewrite_rules() {
	$needs_flush = absint( get_option( MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED, 0 ) );
	if ( ! $needs_flush ) {
		return;
	}

	flush_rewrite_rules( false );
	update_option( MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED, 0, false );
}

/**
 * Returns the current request path relative to the site home, without slashes.
 *
 * @return string Normalized request path.
 */
function mankai_portal_get_normalized_request_path() {
	$request_uri = mankai_request_server_uri();
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	$path        = rawurldecode( $path );
	$path        = trim( $path, '/' );

	$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home_path = trim( rawurldecode( $home_path ), '/' );

	if ( '' !== $home_path ) {
		if ( $path === $home_path ) {
			$path = '';
		} elseif ( 0 === strpos( $path, $home_path . '/' ) ) {
			$path = (string) substr( $path, strlen( $home_path ) + 1 );
		}
	}

	return trim( $path, '/' );
}

/**
 * Builds lowercase path variants used to match a request to a portal route.
 *
 * @param string $request_path Request path, or an empty string to use the current request.
 * @return array<int, string> Lowercase path variants, including copies with an index.php prefix or a leading language segment removed.
 */
function mankai_portal_get_request_path_variants( $request_path = '' ) {
	$request_path = '' === $request_path ? mankai_portal_get_normalized_request_path() : (string) $request_path;
	$request_path = strtolower( trim( $request_path, '/' ) );
	if ( '' === $request_path ) {
		return array();
	}

	$variants = array( $request_path );

	if ( 0 === strpos( $request_path, 'index.php/' ) ) {
		$variants[] = (string) substr( $request_path, strlen( 'index.php/' ) );
	}

	if ( preg_match( '/^[a-z]{2}(?:-[a-z]{2})?\/(.+)$/i', $request_path, $matches ) ) {
		$variants[] = (string) $matches[1];
	}

	$expanded = $variants;
	foreach ( $variants as $variant ) {
		$variant = strtolower( trim( (string) $variant, '/' ) );
		if ( 0 === strpos( $variant, 'index.php/' ) ) {
			$expanded[] = (string) substr( $variant, strlen( 'index.php/' ) );
		}
	}

	$expanded = array_map(
		static function ( $value ) {
			return strtolower( trim( (string) $value, '/' ) );
		},
		$expanded
	);

	return array_values( array_unique( array_filter( $expanded ) ) );
}

/**
 * Loads the managed page for a route key from the stored map or a matching path.
 *
 * @param string $route_key Route key.
 * @return WP_Post|null Managed page, or null when none exists.
 */
function mankai_portal_get_managed_route_page_for_key( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( '' === $route_key ) {
		return null;
	}

	$managed_map = mankai_portal_get_managed_page_ids();
	$page_id     = absint( $managed_map[ $route_key ] ?? 0 );
	if ( $page_id ) {
		$page = get_post( $page_id );
		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			return $page;
		}
	}

	foreach ( mankai_portal_get_portal_route_path_candidates( $route_key ) as $path ) {
		$path = trim( (string) $path, '/' );
		if ( '' === $path ) {
			continue;
		}
		$page = get_page_by_path( $path );
		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			return $page;
		}
	}

	return null;
}

/**
 * Matches the current request path to a portal route key.
 *
 * @return string Route key, or an empty string when no path candidate matches.
 */
function mankai_portal_get_route_key_from_request_path() {
	$request_path = strtolower( trim( mankai_portal_get_normalized_request_path(), '/' ) );
	if ( '' === $request_path ) {
		return '';
	}

	$request_variants = mankai_portal_get_request_path_variants( $request_path );
	if ( empty( $request_variants ) ) {
		return '';
	}

	foreach ( mankai_portal_get_portal_route_definitions() as $route_key => $def ) {
		foreach ( mankai_portal_get_portal_route_path_candidates( $route_key ) as $candidate_path ) {
			$candidate_path = strtolower( trim( (string) $candidate_path, '/' ) );
			if ( '' === $candidate_path ) {
				continue;
			}
			if ( in_array( $candidate_path, $request_variants, true ) ) {
				return sanitize_key( (string) $route_key );
			}
		}
	}

	return '';
}

/**
 * Checks whether a page contains a portal router shortcode.
 *
 * @param int|WP_Post $page Page ID or page object.
 * @return bool True when the page content or Elementor data includes a router shortcode tag.
 */
function mankai_portal_page_uses_router_shortcode( $page ) {
	if ( is_numeric( $page ) ) {
		$page = get_post( absint( $page ) );
	}
	if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
		return false;
	}

	$tags    = array( 'mankai_portal_router', 'mankai_route_router', 'mankai_portal_route_router' );
	$content = (string) $page->post_content;

	if ( '' !== $content ) {
		foreach ( mankai_portal_shortcode_tag_list( $tags ) as $tag ) { // An older site's pages hold the old tags.
			if ( function_exists( 'has_shortcode' ) && has_shortcode( $content, $tag ) ) {
				return true;
			}
			if ( false !== stripos( $content, '[' . $tag ) ) {
				return true;
			}
		}
	}

	$elementor_data = get_post_meta( absint( $page->ID ), '_elementor_data', true );
	if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
		foreach ( $tags as $tag ) {
			if ( false !== stripos( $elementor_data, $tag ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Flag optional user-created pages that host portal/booking entry shortcodes (best-effort, runs after route sync).
 */
function mankai_flag_optional_portal_content_pages() {
	if ( ! defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) ) {
		return;
	}

	if ( function_exists( 'mankai_fb_get_booking_base_slug' ) ) {
		$slug = mankai_fb_get_booking_base_slug();
		if ( '' !== $slug ) {
			$pg = get_page_by_path( $slug );
			if ( $pg instanceof WP_Post && false !== stripos( (string) $pg->post_content, 'booking_form' ) ) {
				update_post_meta( $pg->ID, MANKAI_SYSTEM_PAGE_META_KEY, '1' );
			}
		}
	}

	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		$booking  = $settings['booking'] ?? array();
		$gc_slug  = sanitize_title( (string) ( $booking['gc_slug'] ?? 'gift-cards' ) );
		if ( '' !== $gc_slug ) {
			$pg = get_page_by_path( $gc_slug );
			if ( $pg instanceof WP_Post && mankai_portal_text_has_shortcode( (string) $pg->post_content, 'mankai_gift_card' ) ) {
				update_post_meta( $pg->ID, MANKAI_SYSTEM_PAGE_META_KEY, '1' );
			}
		}
	}

	global $wpdb;
	$likes = array_map( static fn( $tag ) => '%' . $wpdb->esc_like( '[' . $tag ) . '%', mankai_portal_shortcode_tags( 'mankai_portal_router' ) ); // The old tag too, on an older site.
	$where = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status != %s AND ( {$where} ) LIMIT 50", array_merge( array( 'page', 'auto-draft' ), $likes ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where is one %s per value in $likes, and the values are the two fixed ones plus $likes.
	foreach ( $ids as $rid ) {
		$rid = absint( $rid );
		if ( ! $rid ) {
			continue;
		}
		$post = get_post( $rid );
		if ( $post instanceof WP_Post && mankai_portal_page_uses_router_shortcode( $post ) ) {
			update_post_meta( $rid, MANKAI_SYSTEM_PAGE_META_KEY, '1' );
		}
	}
}

/**
 * Reads the shortcode tag from route shortcode markup.
 *
 * @param string $shortcode Shortcode markup from a route definition.
 * @return string Shortcode tag, or an empty string when the markup has no tag.
 */
function mankai_portal_get_route_shortcode_tag( $shortcode ) {
	$shortcode = trim( (string) $shortcode );
	if ( '' === $shortcode ) {
		return '';
	}

	if ( preg_match( '/^\[([a-z0-9_\-]+)/i', $shortcode, $matches ) ) {
		return sanitize_key( (string) ( $matches[1] ?? '' ) );
	}

	return '';
}

/**
 * Finds the route whose shortcode appears in a page.
 *
 * @param int|WP_Post $page Page ID or page object.
 * @return string Route key, or an empty string when no route shortcode is present.
 */
function mankai_portal_get_route_key_from_route_shortcode_page( $page ) {
	if ( is_numeric( $page ) ) {
		$page = get_post( absint( $page ) );
	}
	if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
		return '';
	}

	$content       = (string) $page->post_content;
	$elementor_raw = get_post_meta( absint( $page->ID ), '_elementor_data', true );
	$elementor_raw = is_string( $elementor_raw ) ? $elementor_raw : '';

	foreach ( mankai_portal_get_portal_route_definitions() as $route_key => $def ) {
		$route_key = sanitize_key( (string) $route_key );
		if ( '' === $route_key ) {
			continue;
		}

		$tag = mankai_portal_get_route_shortcode_tag( (string) ( $def['shortcode'] ?? '' ) );
		if ( '' === $tag ) {
			continue;
		}

		if ( '' !== $content ) {
			if ( mankai_portal_text_has_shortcode( $content, $tag ) ) {
				return $route_key;
			}
		}

		if ( '' !== $elementor_raw && mankai_portal_text_has_shortcode( $elementor_raw, $tag ) ) {
			return $route_key;
		}
	}

	return '';
}

/**
 * Reads a route key from the cp_route, route, or portal_route query argument.
 *
 * @return string Route key, or an empty string when none of those arguments is set.
 */
function mankai_portal_get_router_query_route_key() {
	$query_keys = array( 'cp_route', 'route', 'portal_route' );
	foreach ( $query_keys as $query_key ) {
		if ( ! mankai_request_has_get( $query_key ) ) {
			continue;
		}
		$route_key = mankai_request_get_key( $query_key );
		if ( '' !== $route_key ) {
			return $route_key;
		}
	}

	return '';
}

/**
 * Resolves the managed route key and page for the current front-end request.
 *
 * @return array<string, mixed> Context with a route_key string and a page post or null.
 */
function mankai_portal_get_current_managed_route_context() {
	$context = array(
		'route_key' => '',
		'page'      => null,
	);

	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return $context;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return $context;
	}

	$queried = get_queried_object();
	$page    = ( $queried instanceof WP_Post && 'page' === $queried->post_type ) ? $queried : null;

	$route_key = '';
	if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
		$route_key = mankai_portal_get_route_key_from_page( $page );
	}

	if ( '' === $route_key ) {
		$route_key = mankai_portal_get_route_key_from_request_path();
	}
	if ( '' === $route_key && $page instanceof WP_Post && 'page' === $page->post_type ) {
		$route_key = mankai_portal_get_route_key_from_route_shortcode_page( $page );
	}

	if ( '' === $route_key && $page instanceof WP_Post && mankai_portal_page_uses_router_shortcode( $page ) ) {
		$route_key = mankai_portal_get_router_query_route_key();
		if ( '' === $route_key ) {
			$route_key = mankai_portal_get_route_key_from_request_path();
		}
		if ( '' === $route_key ) {
			$route_key = 'dashboard';
		}
	}

	if ( '' === $route_key ) {
		return $context;
	}

	if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
		$page = mankai_portal_get_managed_route_page_for_key( $route_key );
	}

	$context['route_key'] = sanitize_key( (string) $route_key );
	$context['page']      = ( $page instanceof WP_Post && 'page' === $page->post_type ) ? $page : null;

	return $context;
}

/**
 * Returns the route key stored for the current template takeover.
 *
 * @return string Takeover route key, or an empty string when none is set.
 */
function mankai_portal_get_takeover_route_key() {
	return sanitize_key( (string) ( $GLOBALS['mankai_portal_takeover_route_key'] ?? '' ) );
}

/**
 * Checks whether the current request is rendering a managed route template.
 *
 * @return bool True when a takeover route key is set.
 */
function mankai_portal_is_template_takeover_request() {
	return '' !== mankai_portal_get_takeover_route_key();
}

/**
 * Renders a managed route shortcode, or a disabled notice when the route is off.
 *
 * @param string $route_key Route key, or an empty string to use the takeover route.
 * @return string Rendered HTML, or an empty string when the route or shortcode is missing.
 */
function mankai_portal_render_managed_route_content( $route_key = '' ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( '' === $route_key ) {
		$route_key = mankai_portal_get_takeover_route_key();
	}
	if ( '' === $route_key ) {
		return '';
	}

	$def = mankai_portal_get_portal_route_definition( $route_key );
	if ( empty( $def ) ) {
		return '';
	}

	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( $route_key );
	}

	if ( ! mankai_portal_is_portal_route_enabled( $route_key ) ) {
		$disabled_html  = '<div class="cp-portal-disabled-route-page">';
		$disabled_html .= '<div class="cp-page-head cp-portal-disabled-route"><h2 class="cp-section-title cp-page-title cp-portal-disabled-route__title">' . esc_html( (string) ( $def['title'] ?? __( 'Portal', 'mankai-crm' ) ) ) . '</h2></div>';
		$disabled_html .= '<div class="cp-card cp-portal-disabled-route__card"><div class="cp-portal-disabled-route__body" role="status">';
		$disabled_html .= '<p class="cp-portal-disabled-route__message">' . esc_html__( 'This portal section is currently disabled.', 'mankai-crm' ) . '</p>';
		$disabled_html .= '</div></div></div>';
		return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $disabled_html, 0, $route_key ) : $disabled_html;
	}

	$shortcode = trim( (string) ( $def['shortcode'] ?? '' ) );
	if ( '' === $shortcode ) {
		return '';
	}

	return do_shortcode( $shortcode );
}

/**
 * Returns the absolute path of the managed route template file.
 *
 * @return string Path to managed-route-template.php in this directory.
 */
function mankai_portal_get_managed_route_template_path() {
	return __DIR__ . DIRECTORY_SEPARATOR . 'managed-route-template.php';
}

/**
 * Client-portal path for leftover /account/appointments bookmarks.
 *
 * Always /{base}/sessions.
 *
 * @return string Relative path without leading slash, e.g. account/sessions.
 */
function mankai_portal_appointments_redirect_path() {
	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? trim( (string) mankai_portal_get_portal_base_slug(), '/' ) : 'account';
	if ( '' === $base ) {
		$base = 'account';
	}

	return $base . '/sessions';
}

/**
 * Absolute URL for leftover /account/appointments bookmarks.
 *
 * Prefer the distinct `sessions` route when it is present. Fall back to
 * /{base}/sessions/ when Sessions is off so leftover bookmarks still land
 * on that path.
 *
 * @return string
 */
function mankai_portal_appointments_redirect_url() {
	$path = mankai_portal_appointments_redirect_path();

	if ( function_exists( 'mankai_portal_get_portal_route_path' ) && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$sessions_path = (string) mankai_portal_get_portal_route_path( 'sessions' );
		if ( $sessions_path === $path ) {
			return mankai_portal_get_portal_route_url( 'sessions' );
		}
	}

	return home_url( '/' . $path . '/' );
}

/**
 * Logged-in users hitting leftover /account/appointments go to /account/sessions.
 * The appointments route stays so a missed bookmark cannot 404; it is not a menu dest.
 */
function mankai_portal_redirect_appointments_route_to_sessions() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = mankai_portal_get_current_managed_route_context();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( 'appointments' !== $route_key ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		return;
	}

	$url = mankai_portal_appointments_redirect_url();
	if ( '' === $url ) {
		return;
	}

	wp_safe_redirect( $url );
	exit;
}

/**
 * Absolute URL for leftover /account/projects bookmarks.
 *
 * Old client emails still link here. The Projects route is gone, so nothing
 * else will answer these paths — this is the only thing standing between an
 * eight-month-old invoice email and a 404.
 *
 * @return string Empty when the current request should not redirect.
 */
function mankai_portal_projects_alias_redirect_url() {
	if ( ! function_exists( 'mankai_portal_projects_alias_redirect_path' ) ) {
		return '';
	}

	$raw  = function_exists( 'mankai_portal_get_normalized_request_path' ) ? mankai_portal_get_normalized_request_path() : '';
	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : 'account';
	$rel  = '';

	$candidates = array( $raw );
	if ( function_exists( 'mankai_portal_get_request_path_variants' ) ) {
		$variants = mankai_portal_get_request_path_variants( $raw );
		if ( ! empty( $variants ) ) {
			$candidates = $variants;
		}
	}

	foreach ( $candidates as $candidate ) {
		$rel = mankai_portal_projects_alias_redirect_path( (string) $candidate, null, $base );
		if ( '' !== $rel ) {
			break;
		}
	}

	if ( '' === $rel ) {
		return '';
	}

	if ( function_exists( 'mankai_portal_get_portal_route_path' ) && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$sessions_path = (string) mankai_portal_get_portal_route_path( 'sessions' );
		if ( $sessions_path === $rel ) {
			return mankai_portal_get_portal_route_url( 'sessions' );
		}
	}

	return home_url( '/' . $rel . '/' );
}

/**
 * Leftover /account/projects (and view-project) go to /account/sessions.
 * Sessions stays its own page; the Projects URL is not a live host for session content.
 */
function mankai_portal_redirect_projects_alias_to_sessions() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$url = mankai_portal_projects_alias_redirect_url();
	if ( '' === $url ) {
		return;
	}

	wp_safe_redirect( $url );
	exit;
}

add_action( 'template_redirect', 'mankai_portal_redirect_appointments_route_to_sessions', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_projects_alias_to_sessions', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_documents_archive', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_assets_alias_to_home', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_support_route_to_messages', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_sessions_aliases_to_hub', -1 );
add_action( 'template_redirect', 'mankai_portal_redirect_stale_hub_record_queries', -1 );
require_once __DIR__ . '/document-title.php';
add_filter( 'pre_get_document_title', 'mankai_portal_document_title', 99 );
add_filter( 'document_title_parts', 'mankai_portal_document_title_parts', 99 );

/**
 * Query args to copy from an old Sessions URL onto /account/.
 *
 * @param array<string, mixed>|null $source Raw query. Null reads $_GET.
 * @return array<string, string>
 */
function mankai_portal_sessions_hub_alias_query_args( $source = null ) {
	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) ) {
		return array();
	}

	$out = array();
	foreach ( $source as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || ! is_scalar( $value ) ) {
			continue;
		}
		$out[ $key ] = sanitize_text_field( (string) wp_unslash( $value ) );
	}

	return $out;
}

/**
 * Absolute hub URL for leftover /account/sessions bookmarks.
 *
 * @param array<string, mixed>|null $source Raw query. Null reads $_GET.
 * @return string
 */
function mankai_portal_sessions_hub_alias_url( $source = null ) {
	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'dashboard' )
		: '';
	if ( '' === $base ) {
		return '';
	}

	$args = mankai_portal_sessions_hub_alias_query_args( $source );
	if ( empty( $args ) ) {
		return $base;
	}

	return (string) add_query_arg( $args, $base );
}

/**
 * Object list routes the hub slider absorbed, and the record query that keeps
 * a route alive.
 *
 * The slider is the only list in the portal, so a bare list URL has nothing
 * left to render. Routes that double as a record host (an invoice on the
 * billing URL, a print order on the print-shop URL) only 302 when no record
 * is selected. An empty query list means the route always 302s.
 *
 * @return array<string, array<int, string>> Route key => record query keys.
 */
function mankai_portal_hub_absorbed_list_routes() {
	return array(
		'sessions'     => array(),
		'session_view' => array(),
		'quotes'       => array(),
		'billing'      => array( 'cp_bill_project', 'project_id', 'session_id', 'cp_pp_project', 'cp_stripe_project' ),
		'print_shop'   => array( 'cp_print_order' ),
	);
}

/**
 * Whether this route is a list the hub absorbed, with no record selected.
 *
 * @param string                    $route_key Route key.
 * @param array<string, mixed>|null $source    Raw query. Null reads $_GET.
 * @return bool
 */
function mankai_portal_route_is_absorbed_list( $route_key, $source = null ) {
	$route_key = sanitize_key( (string) $route_key );
	$absorbed  = mankai_portal_hub_absorbed_list_routes();
	if ( ! isset( $absorbed[ $route_key ] ) ) {
		return false;
	}

	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) ) {
		$source = array();
	}

	foreach ( $absorbed[ $route_key ] as $key ) {
		if ( isset( $source[ $key ] ) && absint( $source[ $key ] ) > 0 ) {
			return false;
		}
	}

	return true;
}

/**
 * Absorbed list URLs 302 to the hub.
 *
 * Preserve the incoming query so ?session_id= still selects that slide.
 *
 * @return void
 */
function mankai_portal_redirect_sessions_aliases_to_hub() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = function_exists( 'mankai_portal_get_current_managed_route_context' )
		? mankai_portal_get_current_managed_route_context()
		: array();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( ! mankai_portal_route_is_absorbed_list( $route_key ) ) {
		return;
	}

	$url = mankai_portal_sessions_hub_alias_url();
	if ( '' === $url ) {
		return;
	}

	wp_safe_redirect( $url, 302 );
	exit;
}

/**
 * Old message cards and session-tab links landed on Overview with a query
 * the slider never reads. Send those to the fill / sign pages.
 *
 * @return void
 */
function mankai_portal_redirect_stale_hub_record_queries() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = function_exists( 'mankai_portal_get_current_managed_route_context' )
		? mankai_portal_get_current_managed_route_context()
		: array();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( 'dashboard' !== $route_key ) {
		return;
	}

	$qid = mankai_request_get_int( 'questionnaire_id' );
	if ( $qid && function_exists( 'mankai_portal_home_questionnaire_url' ) ) {
		$url = (string) mankai_portal_home_questionnaire_url( $qid );
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 302 );
			exit;
		}
	}

	$tab = mankai_request_get_key( 'cp_sess_tab' );
	$sid = mankai_request_get_int( 'session_id' );
	if ( $sid && 'questionnaire' === $tab && function_exists( 'mankai_portal_home_questionnaire_url' ) ) {
		$url = (string) mankai_portal_home_questionnaire_url( $sid );
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 302 );
			exit;
		}
	}
	if ( $sid && 'documents' === $tab && function_exists( 'mankai_portal_home_sign_url' ) ) {
		$url = (string) mankai_portal_home_sign_url( $sid );
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 302 );
			exit;
		}
	}
}

/**
 * First positive integer among these query keys.
 *
 * @param array<int, string>        $keys   Query keys in priority order.
 * @param array<string, mixed>|null $source Raw query. Null reads $_GET.
 * @return int
 */
function mankai_portal_hub_return_request_id( $keys, $source = null ) {
	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) ) {
		return 0;
	}

	foreach ( (array) $keys as $key ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || ! isset( $source[ $key ] ) ) {
			continue;
		}
		$val = absint( $source[ $key ] );
		if ( $val > 0 ) {
			return $val;
		}
	}

	return 0;
}

/**
 * Whether a post ID is a client session.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_hub_return_is_session( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! function_exists( 'get_post_type' ) ) {
		return false;
	}
	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	return get_post_type( $post_id ) === $cpt;
}

/**
 * Session a gallery hangs off.
 *
 * @param int $gallery_id Gallery ID.
 * @return int
 */
function mankai_portal_hub_return_gallery_session_id( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! function_exists( 'mankai_portal_get_gallery' ) ) {
		return 0;
	}
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$session = absint( is_array( $gallery ) ? ( $gallery['session_id'] ?? 0 ) : 0 );

	return mankai_portal_hub_return_is_session( $session ) ? $session : 0;
}

/**
 * Session a print order hangs off, through its gallery.
 *
 * @param int $payment_id Print-order payment ID.
 * @return int
 */
function mankai_portal_hub_return_print_order_session_id( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id || ! function_exists( 'get_post_meta' ) ) {
		return 0;
	}

	return mankai_portal_hub_return_gallery_session_id( absint( get_post_meta( $payment_id, 'mankai_print_order_gallery_id', true ) ) );
}

/**
 * Query args that re-select the slide a record belongs to.
 *
 * Records hanging off a session return to that session's slide; a stand-alone
 * quote or invoice returns to its own slide. Anything unrecognised lands on
 * the hub with nothing selected, which is still the slider and never a list.
 *
 * @param string $route_key Record route.
 * @param int    $entity_id Record entity ID, 0 to read the request.
 * @return array<string, int>
 */
function mankai_portal_hub_return_query_args( $route_key, $entity_id = 0 ) {
	$route_key = sanitize_key( (string) $route_key );
	$entity_id = absint( $entity_id );
	$session   = 0;

	switch ( $route_key ) {
		case 'session_view':
		case 'questionnaire_fill':
			$session = $entity_id ? $entity_id : mankai_portal_hub_return_request_id( array( 'session_id', 'project_id' ) );
			break;

		case 'billing':
			$invoice = mankai_portal_hub_return_request_id( array( 'cp_bill_project', 'project_id', 'session_id' ) );
			if ( ! $invoice ) {
				$invoice = $entity_id;
			}
			if ( ! $invoice ) {
				break;
			}
			if ( mankai_portal_hub_return_is_session( $invoice ) ) {
				$session = $invoice;
				break;
			}
			$session = function_exists( 'mankai_portal_home_invoice_attached_session_id' )
				? absint( mankai_portal_home_invoice_attached_session_id( $invoice ) )
				: 0;
			if ( ! $session ) {
				return array( 'cp_bill_project' => $invoice );
			}
			break;

		case 'quote_view':
			$quote = mankai_portal_hub_return_request_id( array( 'quote_id' ) );
			if ( ! $quote ) {
				$quote = $entity_id;
			}
			if ( ! $quote ) {
				break;
			}
			$row     = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( $quote ) : array();
			$session = function_exists( 'mankai_portal_home_quote_attached_session_id' )
				? absint( mankai_portal_home_quote_attached_session_id( $row ) )
				: 0;
			if ( ! $session ) {
				return array( 'quote_id' => $quote );
			}
			break;

		case 'documents':
			$doc = mankai_portal_hub_return_request_id( array( 'cp_doc_project', 'project_id' ) );
			if ( ! $doc ) {
				$doc = $entity_id;
			}
			$session = mankai_portal_hub_return_is_session( $doc ) ? $doc : 0;
			break;

		case 'gallery_view':
			$gallery = mankai_portal_hub_return_request_id( array( 'gallery_id' ) );
			$session = mankai_portal_hub_return_gallery_session_id( $gallery );
			if ( ! $session ) {
				$session = mankai_portal_hub_return_is_session( $entity_id ) ? $entity_id : 0;
			}
			break;

		case 'print_shop':
			$order   = mankai_portal_hub_return_request_id( array( 'cp_print_order' ) );
			$session = mankai_portal_hub_return_print_order_session_id( $order ? $order : $entity_id );
			break;
	}

	return $session ? array( 'session_id' => $session ) : array();
}

/**
 * Hub URL that re-selects the slide a record came from.
 *
 * Every exit, close and back link in the portal resolves through here: the
 * slider is the list, so a record can only ever return to its own slide.
 *
 * @param string $route_key Record route.
 * @param int    $entity_id Record entity ID, 0 to read the request.
 * @return string
 */
function mankai_portal_hub_return_url( $route_key, $entity_id = 0 ) {
	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'dashboard' )
		: '';
	if ( '' === $base ) {
		return '';
	}

	$args = mankai_portal_hub_return_query_args( $route_key, $entity_id );

	// Keep the forced surface, or a staff phone lands back on the staff CRM.
	$surface = '';
	if ( function_exists( 'mankai_portal_home_current_surface' ) ) {
		$surface = (string) mankai_portal_home_current_surface();
	} elseif ( mankai_request_has_get( 'mankai_portal_surface' ) ) {
		$surface = mankai_request_get_key( 'mankai_portal_surface' );
	}
	if ( '' !== $surface ) {
		$args['mankai_portal_surface'] = $surface;
	}

	return $args ? (string) add_query_arg( $args, $base ) : $base;
}

/**
 * Whether the current request is the Sessions hub landing.
 *
 * @return bool
 */
function mankai_portal_is_sessions_hub_request() {
	if ( function_exists( 'mankai_website_is_client_portal_context' ) && ! mankai_website_is_client_portal_context() ) {
		return false;
	}
	$candidates = array();
	if ( function_exists( 'mankai_portal_get_takeover_route_key' ) ) {
		$candidates[] = sanitize_key( (string) mankai_portal_get_takeover_route_key() );
	}
	if ( function_exists( 'mankai_portal_get_current_portal_route_key' ) ) {
		$candidates[] = sanitize_key( (string) mankai_portal_get_current_portal_route_key() );
	}
	if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
		$context      = mankai_portal_get_current_managed_route_context();
		$candidates[] = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	}

	return in_array( 'dashboard', $candidates, true );
}

/**
 * /account/support/ and its legacy paths permanently redirect to Messages.
 *
 * @return void
 */
function mankai_portal_redirect_support_route_to_messages() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = function_exists( 'mankai_portal_get_current_managed_route_context' )
		? mankai_portal_get_current_managed_route_context()
		: array();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( 'support' !== $route_key && ! mankai_portal_request_path_is_support_legacy() ) {
		return;
	}

	$url = function_exists( 'mankai_conv_portal_messages_url' )
		? mankai_conv_portal_messages_url()
		: ( function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'messages' ) : home_url( '/account/messages/' ) );
	if ( '' === $url ) {
		return;
	}
	wp_safe_redirect( $url, 301 );
	exit;
}

/**
 * Whether the request path is a retired Support bookmark.
 *
 * @return bool
 */
function mankai_portal_request_path_is_support_legacy() {
	$uri  = mankai_request_server_uri();
	$path = strtolower( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$path = trim( $path, '/' );
	if ( '' === $path ) {
		return false;
	}
	$needles = array( 'account/support', 'support' );
	if ( defined( 'MANKAI_PORTAL_PATH_SUPPORT' ) ) {
		$needles[] = trim( (string) MANKAI_PORTAL_PATH_SUPPORT, '/' );
	}
	if ( defined( 'MANKAI_PORTAL_SLUG_SUPPORT' ) ) {
		$needles[] = trim( (string) MANKAI_PORTAL_SLUG_SUPPORT, '/' );
	}
	foreach ( array_unique( $needles ) as $needle ) {
		$needle = strtolower( $needle );
		if ( $needle && ( $path === $needle || substr( $path, -( strlen( $needle ) + 1 ) ) === '/' . $needle ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Client-portal path for leftover /account/documents bookmarks.
 *
 * Documents live on the session slide. Open/sign links with
 * ?cp_doc_project=&cp_doc_instance= stay on this route.
 *
 * @return string Relative path without leading slash, e.g. account.
 */
function mankai_portal_documents_archive_redirect_path() {
	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? trim( (string) mankai_portal_get_portal_base_slug(), '/' ) : 'account';
	if ( '' === $base ) {
		$base = 'account';
	}

	return $base;
}

/**
 * Absolute URL for leftover /account/documents bookmarks.
 *
 * @return string
 */
function mankai_portal_documents_archive_redirect_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$hub = (string) mankai_portal_get_portal_route_url( 'dashboard' );
		if ( '' !== $hub ) {
			return $hub;
		}
	}

	return home_url( '/' . mankai_portal_documents_archive_redirect_path() . '/' );
}

/**
 * Logged-in users hitting /account/documents go to the hub.
 * Open/sign URLs with project + instance query args stay so documents still open.
 */
function mankai_portal_redirect_documents_archive() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = mankai_portal_get_current_managed_route_context();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( 'documents' !== $route_key ) {
		return;
	}

	$view_project  = mankai_request_get_int( 'cp_doc_project' );
	$view_instance = mankai_request_get_key( 'cp_doc_instance' );
	if ( $view_project && '' !== $view_instance ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		return;
	}

	$url = mankai_portal_documents_archive_redirect_url();
	if ( '' === $url ) {
		return;
	}

	wp_safe_redirect( $url );
	exit;
}

/**
 * `/account/assets/` and its legacy paths redirect to the portal home.
 *
 * PRM-12 deleted the client Files page, so there is no `assets` route
 * definition left to match on. The check has to be path-based or an old
 * bookmark 404s: {@see mankai_portal_get_route_key_from_request_path()} walks the
 * route table, and a deleted route yields an empty key.
 *
 * @return void
 */
function mankai_portal_redirect_assets_alias_to_home() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	if ( ! mankai_portal_request_path_is_assets_legacy() ) {
		return;
	}

	$url = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'dashboard' )
		: '';
	if ( '' === $url ) {
		return;
	}

	wp_safe_redirect( $url, 301 );
	exit;
}

/**
 * Whether the request path is a retired client Files bookmark.
 *
 * @return bool
 */
function mankai_portal_request_path_is_assets_legacy() {
	$path = function_exists( 'mankai_portal_get_normalized_request_path' )
		? strtolower( trim( (string) mankai_portal_get_normalized_request_path(), '/' ) )
		: '';
	if ( '' === $path ) {
		return false;
	}

	$base    = function_exists( 'mankai_portal_get_portal_base_slug' ) ? trim( (string) mankai_portal_get_portal_base_slug(), '/' ) : 'account';
	$needles = array( 'assets' );
	if ( '' !== $base ) {
		$needles[] = $base . '/assets';
	}
	$variants = function_exists( 'mankai_portal_get_request_path_variants' )
		? mankai_portal_get_request_path_variants( $path )
		: array( $path );
	if ( empty( $variants ) ) {
		$variants = array( $path );
	}

	foreach ( $variants as $variant ) {
		$variant = strtolower( trim( (string) $variant, '/' ) );
		foreach ( $needles as $needle ) {
			$needle = strtolower( trim( $needle, '/' ) );
			if ( '' !== $needle && $variant === $needle ) {
				return true;
			}
		}
	}

	return false;
}

add_action( 'template_redirect', 'mankai_portal_render_managed_route_template', 0 );
/**
 * Renders the managed route template for a front-end route, sending guests to login.
 *
 * @return void
 */
function mankai_portal_render_managed_route_template() {
	if ( function_exists( 'mankai_portal_pwa_is_manifest_request' )
		&& ( mankai_portal_pwa_is_manifest_request() || mankai_portal_pwa_is_sw_request() ) ) {
		return;
	}

	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$context   = mankai_portal_get_current_managed_route_context();
	$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	if ( '' === $route_key ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		/*
		 * Audit A3-02. This allowlist used to be inline here. It now lives in
		 * mankai_portal_request_has_token_access() (src/shared/urls.php) so the
		 * login gate at template_redirect priority 1 applies exactly the same
		 * rule - it previously tested is_user_logged_in() alone, and bounced
		 * token holders to wp-login on any page this function returns from.
		 */
		$skip_login = function_exists( 'mankai_portal_request_has_token_access' )
			&& mankai_portal_request_has_token_access( $route_key );
		if ( ! $skip_login ) {
			mankai_portal_redirect_to_login();
		}
	}

	$page             = $context['page'] ?? null;
	$managed_template = mankai_portal_get_managed_route_template_path();
	if ( ! file_exists( $managed_template ) ) {
		return;
	}

	$GLOBALS['mankai_portal_takeover_route_key'] = $route_key;

	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( $route_key );
	}

	if ( 'dashboard' === $route_key && $page instanceof WP_Post ) {
		$hub_title        = __( 'Overview', 'mankai-crm' );
		$page->post_title = $hub_title;
		$GLOBALS['post']  = $page;
		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof WP_Query ) {
			$GLOBALS['wp_query']->post = $page;
			if ( isset( $GLOBALS['wp_query']->posts[0] ) && $GLOBALS['wp_query']->posts[0] instanceof WP_Post ) {
				$GLOBALS['wp_query']->posts[0]->post_title = $hub_title;
			}
		}
	}

	if ( current_user_can( 'manage_options' ) ) {
		show_admin_bar( false );
		remove_action( 'wp_head', '_admin_bar_bump_cb' );
	}

	status_header( 200 );
	mankai_portal_nocache_page();

	// SEC-008: token-bearing share pages carry a bearer token in the URL. Prevent that
	// token from leaking to third-party origins via the Referer header, and forbid shared
	// caches from storing the tokenized response.
	if ( in_array( $route_key, array( 'gallery_view', 'questionnaire_fill', 'messages' ), true ) ) {
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
			header( 'Cache-Control: private, no-store, max-age=0' );
		}
	}

	include $managed_template;
	exit;
}

// Managed portal routes intentionally use the plugin-owned template_redirect path above.
