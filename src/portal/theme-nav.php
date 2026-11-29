<?php
/**
 * Keep client-portal navigation inside the portal.
 *
 * Managed /account pages are ordinary published WordPress pages, so a theme
 * can otherwise list them in Appearance → Menus, wp_list_pages, or a Page
 * List block. Strip them from every theme front surface.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page IDs that must never appear in a theme menu or page list.
 *
 * @return array<int,int>
 */
function mankai_portal_theme_hidden_page_ids() {
	static $found = array();
	// Read about 180 times on one public page (every read of the front page setting asks). The pages and their parents
	// are worked out again only when the portal pages, the base slug or any post changed since.
	$managed = function_exists( 'mankai_portal_get_managed_page_ids' ) ? (array) mankai_portal_get_managed_page_ids() : array();
	$key     = implode( ',', array_keys( $managed ) ) . '=' . implode( ',', $managed )
		. '|' . ( function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : '' )
		. '|' . ( function_exists( 'wp_cache_get_last_changed' ) ? wp_cache_get_last_changed( 'posts' ) : '' );
	if ( ! isset( $found[ $key ] ) ) {
		$found = array( $key => mankai_portal_theme_hidden_page_tree() );
	}
	$ids = $found[ $key ];
	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_portal_theme_hidden_page_ids', $ids );
		if ( is_array( $filtered ) ) {
			$ids = array_values( array_unique( array_filter( array_map( 'absint', $filtered ) ) ) );
		}
	}
	return $ids;
}

/**
 * The portal's pages and every parent of them (before the mankai_portal_theme_hidden_page_ids filter).
 *
 * @return int[]
 */
function mankai_portal_theme_hidden_page_tree() {
	$ids   = array();
	$seeds = array();

	if ( function_exists( 'mankai_portal_get_managed_page_ids' ) ) {
		foreach ( mankai_portal_get_managed_page_ids() as $page_id ) {
			$seeds[] = absint( $page_id );
		}
	}

	if ( function_exists( 'get_page_by_path' ) && function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$root = get_page_by_path( (string) mankai_portal_get_portal_base_slug() );
		if ( $root && isset( $root->ID ) ) {
			$seeds[] = (int) $root->ID;
		}
	}

	foreach ( $seeds as $pid ) {
		while ( $pid > 0 ) {
			$ids[] = $pid;
			$post  = function_exists( 'get_post' ) ? get_post( $pid ) : null;
			$pid   = ( $post && isset( $post->post_parent ) ) ? (int) $post->post_parent : 0;
		}
	}

	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Whether a URL is a client-portal path (`/account`, `/account/galleries`).
 *
 * @param string $url Absolute or relative URL.
 * @return bool
 */
function mankai_portal_url_is_client_portal_front( $url ) {
	$url = (string) $url;
	if ( '' === $url || '#' === $url ) {
		return false;
	}

	$parsed = wp_parse_url( $url, PHP_URL_PATH );
	$path   = is_string( $parsed ) ? $parsed : '';
	$path   = trim( rawurldecode( $path ), '/' );

	$home = '';
	if ( function_exists( 'home_url' ) && function_exists( 'wp_parse_url' ) ) {
		$home_parsed = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home        = is_string( $home_parsed ) ? trim( rawurldecode( $home_parsed ), '/' ) : '';
	}
	if ( '' !== $home ) {
		if ( $path === $home ) {
			$path = '';
		} elseif ( 0 === strpos( $path, $home . '/' ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
	}

	$base = 'account';
	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$base = sanitize_title( (string) mankai_portal_get_portal_base_slug() );
	} elseif ( function_exists( 'sanitize_title' ) ) {
		$base = sanitize_title( $base );
	}
	if ( '' === $base ) {
		$base = 'account';
	}

	return ( $path === $base || 0 === strpos( $path, $base . '/' ) );
}

/**
 * Whether a nav item points at the client portal.
 *
 * @param object              $item        Menu item.
 * @param array<int,int>|null $hidden_ids Optional precomputed page IDs.
 * @return bool
 */
function mankai_portal_nav_item_is_portal_front( $item, $hidden_ids = null ) {
	if ( ! is_object( $item ) ) {
		return false;
	}
	if ( ! is_array( $hidden_ids ) ) {
		$hidden_ids = mankai_portal_theme_hidden_page_ids();
	}
	$object_id = isset( $item->object_id ) ? absint( $item->object_id ) : 0;
	if ( $object_id && in_array( $object_id, $hidden_ids, true ) ) {
		return true;
	}
	$url = isset( $item->url ) ? (string) $item->url : '';
	return '' !== $url && mankai_portal_url_is_client_portal_front( $url );
}

/**
 * Whether the current request is a theme front surface (not wp-admin).
 *
 * @return bool
 */
function mankai_portal_is_theme_front_surface() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return false;
	}
	return true;
}

/**
 * Removes portal pages and account URLs from theme menu items on the front.
 *
 * Appearance → Menus keeps the items so they can be deleted. The front
 * never prints them.
 *
 * @param array<int,object> $items Theme menu items.
 * @return array<int,object> Menu items with portal front entries removed.
 */
function mankai_portal_strip_theme_nav_objects( $items ) {
	if ( ! mankai_portal_is_theme_front_surface() ) {
		return $items;
	}
	$items      = is_array( $items ) ? $items : array();
	$hidden_ids = mankai_portal_theme_hidden_page_ids();
	$out        = array();
	foreach ( $items as $item ) {
		if ( mankai_portal_nav_item_is_portal_front( $item, $hidden_ids ) ) {
			continue;
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * Hide portal pages from the classic menu editor Pages box.
 *
 * @param object|false $post_type Post type object.
 * @return object|false
 */
function mankai_portal_hide_pages_from_nav_metabox( $post_type ) {
	if ( ! is_object( $post_type ) || empty( $post_type->name ) || 'page' !== $post_type->name ) {
		return $post_type;
	}
	$ids = mankai_portal_theme_hidden_page_ids();
	if ( ! $ids ) {
		return $post_type;
	}
	$existing = array();
	if ( isset( $post_type->_default_query['post__not_in'] ) && is_array( $post_type->_default_query['post__not_in'] ) ) {
		$existing = $post_type->_default_query['post__not_in'];
	}
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short list of the portal's own page ids, hidden from the theme's menu picker.
	$post_type->_default_query['post__not_in'] = array_values( array_unique( array_merge( $existing, $ids ) ) );
	return $post_type;
}

/**
 * Exclude portal pages from wp_list_pages.
 *
 * @param array<int,int> $exclude IDs.
 * @return array<int,int>
 */
function mankai_portal_exclude_from_list_pages( $exclude ) {
	$exclude = is_array( $exclude ) ? $exclude : array();
	return array_values( array_unique( array_merge( $exclude, mankai_portal_theme_hidden_page_ids() ) ) );
}

/**
 * Exclude portal pages from get_pages() on the front (Page List, fallbacks).
 *
 * @param array<string,mixed> $query Query args.
 * @return array<string,mixed>
 */
function mankai_portal_exclude_from_get_pages_query( $query ) {
	$query = is_array( $query ) ? $query : array();
	if ( ! mankai_portal_is_theme_front_surface() ) {
		return $query;
	}
	$ids = mankai_portal_theme_hidden_page_ids();
	if ( ! $ids ) {
		return $query;
	}
	$existing              = isset( $query['post__not_in'] ) ? (array) $query['post__not_in'] : array();
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short list of the portal's own page ids, hidden from the theme's menus.
	$query['post__not_in'] = array_values( array_unique( array_merge( $existing, $ids ) ) );
	return $query;
}

/**
 * Exclude portal pages from the Pages widget.
 *
 * @param array<string,mixed> $args Widget args.
 * @return array<string,mixed>
 */
function mankai_portal_exclude_from_pages_widget( $args ) {
	$args = is_array( $args ) ? $args : array();
	$ids  = mankai_portal_theme_hidden_page_ids();
	if ( ! $ids ) {
		return $args;
	}
	$existing        = isset( $args['exclude'] ) ? (string) $args['exclude'] : '';
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a short list of the portal's own page ids, hidden from the theme's page lists.
	$args['exclude'] = trim( $existing . ',' . implode( ',', $ids ), ',' );
	return $args;
}

/**
 * Hide portal pages from the Site Editor / Navigation block page picker.
 *
 * @param array<string,mixed> $args REST query args.
 * @return array<string,mixed>
 */
function mankai_portal_exclude_from_rest_pages( $args ) {
	$args = is_array( $args ) ? $args : array();
	$ids  = mankai_portal_theme_hidden_page_ids();
	if ( ! $ids ) {
		return $args;
	}
	$existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short list of the portal's own page ids, hidden from the theme's page lists.
	$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $ids ) ) );
	return $args;
}

/**
 * Drop portal links already stored in a Navigation block.
 *
 * @param string              $content Block HTML.
 * @param array<string,mixed> $block   Parsed block.
 * @return string
 */
function mankai_portal_suppress_theme_nav_block( $content, $block ) {
	if ( ! mankai_portal_is_theme_front_surface() ) {
		return $content;
	}
	$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
	if ( 'core/navigation-link' !== $name && 'core/navigation-submenu' !== $name ) {
		return $content;
	}
	$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
	$item  = (object) array(
		'object_id' => isset( $attrs['id'] ) ? absint( $attrs['id'] ) : 0,
		'url'       => isset( $attrs['url'] ) ? (string) $attrs['url'] : '',
	);
	if ( mankai_portal_nav_item_is_portal_front( $item ) ) {
		return '';
	}
	return $content;
}

/**
 * Keep portal pages out of the Navigation block auto-fallback.
 *
 * @param array<int,array<string,mixed>>|null $fallback Fallback blocks.
 * @return array<int,array<string,mixed>>|null
 */
function mankai_portal_filter_navigation_fallback( $fallback ) {
	if ( ! is_array( $fallback ) ) {
		return $fallback;
	}
	$hidden_ids = mankai_portal_theme_hidden_page_ids();
	$out        = array();
	foreach ( $fallback as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$item  = (object) array(
			'object_id' => isset( $attrs['id'] ) ? absint( $attrs['id'] ) : 0,
			'url'       => isset( $attrs['url'] ) ? (string) $attrs['url'] : '',
		);
		if ( mankai_portal_nav_item_is_portal_front( $item, $hidden_ids ) ) {
			continue;
		}
		$out[] = $block;
	}
	return $out;
}

/**
 * Portal pages must never be the site homepage.
 *
 * @param mixed $value Page ID.
 * @return mixed
 */
function mankai_portal_block_front_page_assignment( $value ) {
	$page_id = absint( $value );
	if ( $page_id && in_array( $page_id, mankai_portal_theme_hidden_page_ids(), true ) ) {
		return 0;
	}
	return $value;
}

/**
 * Keep portal pages out of the public sitemap.
 *
 * @param array<string,mixed> $args      Query args.
 * @param string              $post_type Post type.
 * @return array<string,mixed>
 */
function mankai_portal_exclude_from_sitemap( $args, $post_type ) {
	$args = is_array( $args ) ? $args : array();
	if ( 'page' !== (string) $post_type ) {
		return $args;
	}
	$ids = mankai_portal_theme_hidden_page_ids();
	if ( ! $ids ) {
		return $args;
	}
	$existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short list of the portal's own page ids, hidden from the theme's page lists.
	$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $ids ) ) );
	return $args;
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'wp_nav_menu_objects', 'mankai_portal_strip_theme_nav_objects', 99 );
	add_filter( 'wp_get_nav_menu_items', 'mankai_portal_strip_theme_nav_objects', 99 );
	add_filter( 'nav_menu_meta_box_object', 'mankai_portal_hide_pages_from_nav_metabox' );
	add_filter( 'wp_list_pages_excludes', 'mankai_portal_exclude_from_list_pages' );
	add_filter( 'get_pages_query_args', 'mankai_portal_exclude_from_get_pages_query' );
	add_filter( 'widget_pages_args', 'mankai_portal_exclude_from_pages_widget' );
	add_filter( 'rest_page_query', 'mankai_portal_exclude_from_rest_pages' );
	add_filter( 'render_block', 'mankai_portal_suppress_theme_nav_block', 5, 2 );
	add_filter( 'block_core_navigation_render_fallback', 'mankai_portal_filter_navigation_fallback' );
	add_filter( 'pre_update_option_page_on_front', 'mankai_portal_block_front_page_assignment' );
	add_filter( 'option_page_on_front', 'mankai_portal_block_front_page_assignment' );
	add_filter( 'wp_sitemaps_posts_query_args', 'mankai_portal_exclude_from_sitemap', 10, 2 );
}
