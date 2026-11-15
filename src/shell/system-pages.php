<?php
/**
 * Mankai CRM - WordPress Pages screen: system page separation and reserved-route notices.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a page is treated as a Mankai CRM system/internal page in admin.
 *
 * @param int|WP_Post $post Post ID or object.
 */
function mankai_is_system_page( $post ) {
	$id = is_object( $post ) ? (int) $post->ID : absint( $post );
	if ( ! $id ) {
		return false;
	}
	if ( defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) && '1' === (string) get_post_meta( $id, MANKAI_SYSTEM_PAGE_META_KEY, true ) ) {
		return true;
	}
	return '' !== (string) get_post_meta( $id, '_mankai_portal_managed_route', true );
}

/**
 * Returns the number of pages marked as Mankai CRM system pages.
 *
 * @return int
 */
function mankai_count_system_pages() {
	global $wpdb;
	if ( ! defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) ) {
		return 0;
	}
	$key = MANKAI_SYSTEM_PAGE_META_KEY;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(1) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s AND pm.meta_value = %s
			WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft','inherit')",
			$key,
			'1',
			'page'
		)
	);
}

/**
 * One-time backfill: mark branches for pages that already have managed-route meta.
 */
function mankai_backfill_system_page_meta_once() {
	if ( ! is_admin() || ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	if ( '1' === (string) get_option( 'mankai_system_page_meta_backfill_v1', '' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_mark_portal_system_page_branch' ) ) {
		return;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$ids = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mankai_portal_managed_route' AND meta_value != ''" );
	foreach ( $ids as $pid ) {
		mankai_mark_portal_system_page_branch( absint( $pid ) );
	}
	update_option( 'mankai_system_page_meta_backfill_v1', '1', false );
}
add_action( 'admin_init', 'mankai_backfill_system_page_meta_once', 5 );

/**
 * Checks whether the current request is the WordPress Pages list.
 *
 * @return bool
 */
function mankai_is_wp_pages_list_request() {
	global $pagenow;
	if ( 'edit.php' !== $pagenow ) {
		return false;
	}
	return isset( $_GET['post_type'] ) && 'page' === $_GET['post_type']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Filters the Pages list query to show or hide Mankai CRM system pages.
 *
 * @param WP_Query $query Query.
 */
function mankai_filter_pages_admin_list_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( ! mankai_is_wp_pages_list_request() ) {
		return;
	}

	$post_status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'trash' === $post_status ) {
		return;
	}

	$show_mankai = isset( $_GET['mankai_system_pages'] ) && '1' === $_GET['mankai_system_pages']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( 'page' !== $query->get( 'post_type' ) ) {
		return;
	}

	if ( ! defined( 'MANKAI_SYSTEM_PAGE_META_KEY' ) ) {
		return;
	}

	$mankai_clause = $show_mankai
		? array(
			'key'   => MANKAI_SYSTEM_PAGE_META_KEY,
			'value' => '1',
		)
		: array(
			'relation' => 'OR',
			array(
				'key'     => MANKAI_SYSTEM_PAGE_META_KEY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => MANKAI_SYSTEM_PAGE_META_KEY,
				'value'   => '1',
				'compare' => '!=',
			),
		);

	$existing = $query->get( 'meta_query' );
	if ( ! empty( $existing ) && is_array( $existing ) ) {
		$query->set(
			'meta_query',
			array(
				'relation' => 'AND',
				$existing,
				$mankai_clause,
			)
		);
	} else {
		$query->set( 'meta_query', array( $mankai_clause ) );
	}
}
add_action( 'pre_get_posts', 'mankai_filter_pages_admin_list_query' );

/**
 * Adds the Mankai CRM System view to the Pages list table.
 *
 * @param array<string,string> $views Views HTML.
 * @return array<string,string>
 */
function mankai_system_pages_list_table_views( $views ) {
	if ( ! mankai_portal_wp_changes_enabled() || ! mankai_is_wp_pages_list_request() ) {
		return $views;
	}
	$current = isset( $_GET['mankai_system_pages'] ) && '1' === $_GET['mankai_system_pages']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$args    = array(
		'post_type'           => 'page',
		'mankai_system_pages' => '1',
	);
	if ( isset( $_GET['post_status'] ) && '' !== $_GET['post_status'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args['post_status'] = sanitize_key( wp_unslash( $_GET['post_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which list is shown; nothing is saved.
	}
	$url   = add_query_arg( $args, admin_url( 'edit.php' ) );
	$url   = remove_query_arg( array( 'paged', 'orderby', 'order' ), $url );
	$class = $current ? 'current' : '';
	$count = mankai_count_system_pages();
	$label = __( 'Mankai CRM System', 'mankai-crm' );

	$views['mankai_crm_system'] = sprintf(
		'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
		esc_url( $url ),
		esc_attr( $class ),
		esc_html( $label ),
		$count
	);

	return $views;
}
add_filter( 'views_edit-page', 'mankai_system_pages_list_table_views', 20 );

/**
 * Body classes for scoped admin CSS (Pages list + system page editor).
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function mankai_system_pages_admin_body_class( $classes ) {
	if ( mankai_is_wp_pages_list_request() ) {
		$classes .= ' cp-mankai-wp-pages-list';
	}
	if ( function_exists( 'get_current_screen' ) ) {
		$screen = get_current_screen();
		if ( $screen && 'page' === $screen->id && 'post' === $screen->base ) {
			global $post;
			if ( $post instanceof WP_Post && 'page' === $post->post_type && mankai_is_system_page( $post ) ) {
				$classes .= ' cp-mankai-system-page-editor';
			}
		}
	}
	return $classes;
}
add_filter( 'admin_body_class', 'mankai_system_pages_admin_body_class' );

/**
 * Reserved routes notice on the Pages list screen.
 */
function mankai_pages_screen_reserved_routes_notice() {
	if ( ! mankai_portal_wp_changes_enabled() || ! mankai_is_wp_pages_list_request() ) {
		return;
	}
	if ( ! current_user_can( 'edit_pages' ) ) {
		return;
	}

	$staff_slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
	$staff_slug = trim( $staff_slug, '/' );
	$staff_path = '/' . $staff_slug;

	$client_base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : 'account';
	$client_base = trim( (string) $client_base, '/' );
	$client_path = '/' . ( '' !== $client_base ? $client_base : 'account' );

	echo '<div class="notice notice-info cp-admin-notice cp-admin-notice--info cp-mankai-sys-pages-notice cp-mankai-sys-pages-notice--reserved"><p>';
	printf(
		/* translators: 1: reserved staff portal path, 2: reserved client portal path */
		esc_html__( 'Mankai CRM reserves %1$s for the staff portal and %2$s for the client portal. Do not create ordinary site pages that use these URL paths.', 'mankai-crm' ),
		'<code>' . esc_html( $staff_path ) . '</code>',
		'<code>' . esc_html( $client_path ) . '</code>'
	);
	echo '</p></div>';
}
add_action( 'admin_notices', 'mankai_pages_screen_reserved_routes_notice' );

/**
 * Warning when editing a system page.
 */
function mankai_system_page_editor_notice() {
	global $post;
	if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'page' !== $screen->id || 'post' !== $screen->base ) {
		return;
	}
	if ( ! mankai_is_system_page( $post ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_page', $post->ID ) ) {
		return;
	}
	echo '<div class="notice notice-warning cp-admin-notice cp-admin-notice--warning cp-mankai-sys-pages-notice cp-mankai-sys-pages-notice--editor"><p>';
	esc_html_e( 'This is a Mankai CRM system page used internally by the plugin. Editing or deleting it may affect portal functionality.', 'mankai-crm' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'mankai_system_page_editor_notice' );
