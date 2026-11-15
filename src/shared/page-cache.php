<?php
/**
 * Pages a page cache must never store: the client portal and the sign-in screens.
 *
 * They already send no-cache headers, which header-driven caches honour. Many cache plugins (WP Rocket, W3 Total
 * Cache, WP Super Cache, SG Optimizer and others) read the DONOTCACHEPAGE constant instead and ignore the headers,
 * so the constant is defined too. The booking page does the same for itself (mankai_fb_booking_page_nocache()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tell page-cache plugins not to store the page being built.
 *
 * @return void
 */
function mankai_portal_do_not_cache_page() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant cache plugins read to skip a page; its name is their contract.
	}
}

/**
 * The no-cache headers WordPress sends for a private page, and the constant for the cache plugins that read it.
 *
 * @return void
 */
function mankai_portal_nocache_page() {
	nocache_headers();
	mankai_portal_do_not_cache_page();
}

// The sign-in screens (wp-login.php sends the headers itself).
add_action( 'login_init', 'mankai_portal_do_not_cache_page', 1 );
