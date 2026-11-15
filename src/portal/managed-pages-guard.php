<?php
/**
 * Keeps the per-page check of the managed portal pages off requests that do not need it.
 *
 * With the stored sync hash matching, a front-end, REST, AJAX or cron request trusts it: asking
 * every one of the portal pages for its post, path and route meta cost about 36 queries on every
 * request. The check still runs on staff screens, and any change to a managed page (saved,
 * trashed, deleted, or its route meta removed) clears the stored hash, so the next request of any
 * kind runs the full sync the way it always did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the managed pages are out of step, checked only where it is worth the queries.
 *
 * @return bool True when a managed page is missing or no longer matches its route.
 */
function mankai_portal_managed_pages_check_due() {
	if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}

	$ids = array_values( mankai_portal_get_managed_page_ids() );
	if ( $ids && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $ids, false, true );
	}

	return mankai_portal_managed_pages_need_sync();
}

/**
 * Clears the stored sync hash when a managed portal page changes.
 *
 * @param int $post_id Page ID.
 * @return void
 */
function mankai_portal_managed_page_changed( $post_id ) {
	if ( in_array( absint( $post_id ), mankai_portal_get_managed_page_ids(), true ) ) {
		mankai_portal_mark_portal_routes_dirty();
	}
}

/**
 * Clears the stored sync hash when the route meta of a managed page is removed.
 *
 * @param array<int, int> $meta_ids Deleted meta row IDs. Unused.
 * @param int             $post_id  Post ID.
 * @param string          $meta_key Meta key.
 * @return void
 */
function mankai_portal_managed_page_meta_removed( $meta_ids, $post_id, $meta_key ) {
	unset( $meta_ids );
	if ( '_mankai_portal_managed_route' === $meta_key ) {
		mankai_portal_managed_page_changed( $post_id );
	}
}

add_action( 'save_post_page', 'mankai_portal_managed_page_changed' );
add_action( 'trashed_post', 'mankai_portal_managed_page_changed' );
add_action( 'untrashed_post', 'mankai_portal_managed_page_changed' );
add_action( 'before_delete_post', 'mankai_portal_managed_page_changed' );
add_action( 'deleted_post_meta', 'mankai_portal_managed_page_meta_removed', 10, 3 );
