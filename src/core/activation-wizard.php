<?php
/**
 * A studio that has just installed the plugin lands in the setup wizard, once.
 *
 * After "Activate" WordPress shows the Plugins screen and nothing there says where to start. When one person
 * activates the plugin on its own on a site that never had it, the activation leaves a short-lived note, and the
 * next admin request (the Plugins screen WordPress sends them back to) forwards them to Setup Wizard. The note is
 * deleted the moment it is read, so the forward happens once and never on an update, a bulk activation, a
 * command-line activation, a site where the updater's own connect screen is about to open, or a site that already
 * holds data. A studio that opens Mankai CRM without having done
 * the setup is sent there by mankai_portal_maybe_redirect_to_wizard() (core/settings.php); this covers the click
 * before that.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Called by the activation hook, after the install decision (install-defaults.php) and before the activation
 * leaves any trace that makes a new site look old: leaves the note when this activation is a first one.
 *
 * @param bool $network_wide Whether WordPress is activating the plugin for a whole network.
 * @return void
 */
function mankai_portal_activation_wizard_mark( $network_wide = false ) {
	if ( $network_wide || ! is_admin() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	// One plugin, one click: the Plugins screen's own "Activate" link (a bulk action carries no "plugin" and "activate" together).
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: WordPress checked the nonce of this activation before running it, and nothing is saved from this value.
	$plugin = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, as above.
	if ( 'activate' !== $action || '' === $plugin ) {
		return;
	}
	if ( 'fresh' !== mankai_portal_install_kind() ) {
		return;
	}
	// Activated here before (deactivated, then switched back on), or the setup was finished: not a first start.
	if ( false !== get_option( 'mankai_portal_activated_v105', false ) || '1' === (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' ) ) {
		return;
	}
	set_transient( 'mankai_portal_wizard_welcome', 1, 300 );
}

add_action( 'admin_init', 'mankai_portal_activation_wizard_forward', 5 );
/**
 * Sends the person who just activated the plugin to Setup Wizard, once.
 *
 * A background request (a heartbeat from another open tab, cron, the command line) returns first and leaves the note
 * alone: it expires by itself. On a real page load the note is deleted before anything is decided, so no page load
 * can see it twice.
 *
 * @return void
 */
function mankai_portal_activation_wizard_forward() {
	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	if ( false === get_transient( 'mankai_portal_wizard_welcome' ) ) {
		return;
	}
	delete_transient( 'mankai_portal_wizard_welcome' );

	if ( is_network_admin() || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only tells a bulk activation from a single one; nothing is saved.
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || '1' === (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' ) ) {
		return;
	}
	// The updater SDK leaves its own one-minute note after an activation and forwards the person itself, to its connect
	// screen (Mankai CRM > License) or, once that is settled, to the CRM, which opens Setup Wizard. It reads the note at
	// priority 10, after this, so the note is still there now: that forward is the one this request keeps.
	if ( false !== get_transient( 'fs_plugin_mankai-crm_activated' ) ) {
		return;
	}
	/**
	 * Whether this activation forwards to Setup Wizard.
	 *
	 * @param bool $forward True unless something else is already taking the person somewhere.
	 */
	if ( ! apply_filters( 'mankai_portal_activation_wizard_forward', true ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=cp-ledger-portal-setup' ) );
	exit;
}
