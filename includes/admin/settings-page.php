<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Admin settings pages (legacy + portal foundation).

/* Admin theme injection removed - colors are hardcoded in admin.css */

/*
 * Removed (audit B4-13): four repeater-row renderers that belonged to the legacy
 * wp-admin Portal Foundation settings form -
 *   cp_portal_admin_render_portal_foundation_document_row
 *   cp_portal_admin_render_portal_foundation_menu_row
 *   cp_portal_admin_render_session_type_row
 *   cp_portal_admin_render_print_product_row
 * That form is now the redirect stub mankai_portal_admin_portal_foundation_page() below;
 * the live editors are the mkportal Settings tabs.
 * Checks run before deleting: each name occurred exactly ONCE in the whole repo
 * (src/, includes/, assets/**, tests/, tools/, build/, mocks/, .github/ and
 * the root files) - its own definition. No direct call, no string-literal
 * add_action/add_filter/add_shortcode callback, no wp_ajax_/admin_post_ action name,
 * no WP-CLI registration, no template include, no .js reference, and no entry in
 * src/core/lazy-staff-map.php. They render markup only and touch no stored data.
 *
 * The payment plan preset row renderer moved to src/shell/settings-invoicing-panel.php
 * with the Payment plans page that uses it.
 */


/**
 * Prints a link to CRM settings for the legacy foundation settings page.
 *
 * @return void
 */
function mankai_portal_admin_portal_foundation_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Redirect runs on admin_init (see mankai_portal_redirect_deprecated_portal_foundation_admin in menu.php).
	// If this callback still renders, avoid wp_safe_redirect here - headers may already be sent.
	$redirect = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'settings' )
		: admin_url( 'admin.php?page=cp-ledger-portal-setup' );
	echo '<div class="wrap"><p>';
	echo '<a href="' . esc_url( $redirect ) . '">' . esc_html__( 'Continue to CRM settings', 'mankai-crm' ) . '</a>';
	echo '</p></div>';
}

/*
 * Removed (audit B4-13): cp_portal_admin_settings_page() - a JS redirect stub for a
 * wp-admin settings screen that is no longer registered. Checks run before deleting:
 * the name occurred exactly ONCE in the whole repo (its own definition); no
 * add_menu_page/add_submenu_page in src/shell/menu.php,
 * src/shell/enhanced-nav/enhanced-menu.php, src/cpts/all.php or
 * src/features/calendar/booking-settings.php names it as a page callback; no hook,
 * AJAX/admin-post action, WP-CLI command, template, .js or lazy-staff-map entry
 * reaches it. mankai_portal_admin_portal_foundation_page() above IS still registered
 * (src/shell/menu.php:131) and is untouched.
 */
