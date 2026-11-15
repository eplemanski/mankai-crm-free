<?php
/**
 * Communication settings: the legacy route and the Email delivery page's files.
 *
 * The standalone /mkportal/comm-settings/ route redirects into
 * Settings → Communications.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/connection-form.php';
require_once __DIR__ . '/settings-pages.php';
require_once __DIR__ . '/send-test.php';

/**
 * Legacy Communication settings route.
 * Permanently redirects to Settings → Communications in the portal.
 */
function mankai_comm_admin_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// The staff shell (src/shell/loader.php) loads settings-panel.php on every request.
	wp_safe_redirect( mankai_admin_portal_get_settings_tab_url( 'comm-smtp' ) );
	exit;
}

// The CRM's own sending account can no longer be created or edited: email
// moves to FluentSMTP (core/mail-move.php). Its save and connection-test
// actions are gone; Send a test email (send-test.php) remains.
