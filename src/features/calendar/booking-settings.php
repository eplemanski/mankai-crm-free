<?php
/**
 * Mankai CRM - Booking Settings & Links
 *
 * Booking URLs from the portal foundation settings: the base booking slug
 * (e.g. /book) and a session type's booking link.
 *
 * Also registers the questionnaire viewer admin page (UI: `mankai_portal_admin_view_questionnaire_page`
 * in `includes/portal/questionnaire-view.php`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─────────────────────────────────────────────────────────────
// REGISTER: Hidden admin pages
// ─────────────────────────────────────────────────────────────

add_action( 'admin_menu', 'mankai_fb_register_hidden_admin_pages', 50 );
/**
 * Registers the hidden questionnaire viewer admin page.
 *
 * @return void No return value.
 */
function mankai_fb_register_hidden_admin_pages() {
	add_submenu_page(
		'',
		__( 'View Questionnaire', 'mankai-crm' ),
		__( 'View Questionnaire', 'mankai-crm' ),
		'manage_options',
		'mankai-crm-menu-questionnaire',
		'mankai_portal_admin_view_questionnaire_page'
	);
}

// ─────────────────────────────────────────────────────────────
// BOOKING BASE SLUG SETTING
// ─────────────────────────────────────────────────────────────

/**
 * Returns the sanitized booking base slug from portal foundation settings.
 *
 * @return string Slug, or book when the saved value is empty.
 */
function mankai_fb_get_booking_base_slug() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$booking  = $settings['booking'] ?? array();
	// Second arg keeps the return non-empty when a studio saves a slug that sanitizes away.
	return sanitize_title( $booking['base_slug'] ?? 'book', 'book' );
}

/**
 * Base URL of the plugin-owned booking route.
 *
 * Booking is a plugin route, not a WordPress page, so the slug alone describes it.
 *
 * @return string Base URL (no query args).
 */
function mankai_fb_get_booking_page_permalink() {
	return home_url( '/' . mankai_fb_get_booking_base_slug() . '/' );
}

/**
 * Returns the public booking URL for a session type, a form, or the base route.
 *
 * @param string $session_type_key Session type key for the form query argument.
 * @param int    $form_post_id      Form post ID used when the session type key is empty.
 * @return string Public booking URL.
 */
function mankai_fb_get_booking_url( string $session_type_key = '', int $form_post_id = 0 ) {
	$base = mankai_fb_get_booking_page_permalink();

	if ( $session_type_key ) {
		// Same query key as developer intake links (?form=POST_ID); value is session type key, not a CPT ID.
		return add_query_arg( 'form', $session_type_key, $base );
	}
	if ( $form_post_id ) {
		return add_query_arg( 'form', $form_post_id, $base );
	}
	return $base;
}

// Removed (audit B4-05): cp_fb_save_booking_settings() and its listener on
// cp_portal_save_portal_foundation_extra. The only code that fired that hook was the
// retired wp-admin Portal Foundation save, whose nonce was never minted. Booking slugs and
// the post-submit redirect are saved by Settings > Routing
// (mankai_admin_portal_handle_save_settings(), 'routing' tab, cps[booking][...]).
