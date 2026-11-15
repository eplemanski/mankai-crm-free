<?php
/**
 * One-shot retirement of the legacy `page-booking` WP Page (DECISIONS D13).
 *
 * Booking is a plugin-owned full-screen route now. Nothing creates the page any
 * more, but installs that predate the change still carry one. Trashes it (never
 * deletes - it is the studio's content) and drops a header CTA frozen onto the
 * dead permalink so the live-resolving fallback takes over.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_BOOKING_ROUTE_MIGRATED' ) ) {
	define( 'MANKAI_PORTAL_OPT_BOOKING_ROUTE_MIGRATED', 'mankai_portal_booking_route_migrated' );
}

/**
 * Compare two permalinks without the trailing-slash difference.
 *
 * @param mixed $url Raw URL.
 * @return string
 */
function mankai_portal_booking_route_migrate_normalize_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	return function_exists( 'untrailingslashit' ) ? (string) untrailingslashit( $url ) : rtrim( $url, '/' );
}

/**
 * Every page still carrying the retired Canvas booking role.
 *
 * A demo import and an auto-create could each have left one behind, so every match is
 * collected, not just the first.
 *
 * @return array<int, int>
 */
function mankai_portal_booking_route_migrate_page_ids() {
	if ( ! function_exists( 'get_posts' ) ) {
		return array();
	}

	$found = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'meta_key'               => '_mankai_canvas_role',
			'meta_value'             => 'page-booking',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	$ids = array();
	foreach ( (array) $found as $row ) {
		$id = ( is_object( $row ) && isset( $row->ID ) ) ? absint( $row->ID ) : absint( $row );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Clear a primary CTA frozen onto one of the permalinks being retired.
 *
 * A studio-authored CTA pointing anywhere else is left untouched.
 *
 * @param array<int, string> $stale_urls Permalinks captured before trashing.
 * @return bool True when the stored CTA was cleared.
 */
function mankai_portal_booking_route_migrate_clear_stale_cta( array $stale_urls ) {
	if ( ! function_exists( 'mankai_website_get_identity' ) || ! function_exists( 'mankai_website_update_identity' ) ) {
		return false;
	}

	$identity = mankai_website_get_identity();
	$stored   = mankai_portal_booking_route_migrate_normalize_url( $identity['primary_cta_url'] ?? '' );
	if ( '' === $stored ) {
		return false;
	}

	foreach ( $stale_urls as $url ) {
		$candidate = mankai_portal_booking_route_migrate_normalize_url( $url );
		if ( '' === $candidate || $candidate !== $stored ) {
			continue;
		}
		mankai_website_update_identity( array( 'primary_cta_url' => '' ) );
		return true;
	}
	return false;
}

/**
 * One-shot: trash the legacy booking page(s) and unfreeze the header CTA.
 *
 * Every step is safe to repeat, so two requests racing before the stamp lands
 * cannot corrupt anything.
 *
 * @return bool True when this request ran the cleanup.
 */
function mankai_portal_maybe_migrate_booking_page_to_route() {
	$stamp = defined( 'MANKAI_PORTAL_OPT_BOOKING_ROUTE_MIGRATED' ) ? MANKAI_PORTAL_OPT_BOOKING_ROUTE_MIGRATED : 'mankai_portal_booking_route_migrated';
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return false;
	}

	// Belt and braces: the auto-create is deleted, but a downgrade must not
	// resurrect the page behind the studio's back.
	update_option( 'mankai_canvas_booking_page_removed', 1, false );

	$stale_urls = array();
	foreach ( mankai_portal_booking_route_migrate_page_ids() as $page_id ) {
		$permalink = function_exists( 'get_permalink' ) ? (string) get_permalink( $page_id ) : '';
		if ( function_exists( 'wp_trash_post' ) ) {
			wp_trash_post( $page_id );
		}
		if ( '' !== $permalink ) {
			$stale_urls[] = $permalink;
		}
	}

	mankai_portal_booking_route_migrate_clear_stale_cta( $stale_urls );

	$flush = defined( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED' ) ? MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED : 'mankai_portal_rewrite_flush_needed';
	update_option( $flush, 1, false );

	update_option( $stamp, '1' );
	return true;
}

if ( function_exists( 'add_action' ) ) {
	/*
	 * init:3, not admin_init: the retired page answers public URLs, so the
	 * cleanup cannot wait for someone to open wp-admin. Ahead of the deferred
	 * flusher at init:99, so the flag it sets is consumed in the same request.
	 */
	add_action( 'init', 'mankai_portal_maybe_migrate_booking_page_to_route', 3 );
}
