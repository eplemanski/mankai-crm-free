<?php
/**
 * Freemius SDK bootstrap (opt-in connection and Account screen).
 *
 * Loaded from mankai-crm.php immediately after the PHP/WP requirements gate and
 * BEFORE src/bootstrap.php so Freemius initializes early (official pattern:
 * top of the main plugin file, right after the header).
 *
 * Product: id 35099, slug mankai-crm. Helper: mankai_fs().
 *
 * Local testing (wp-config.php — never commit the secret):
 *   define( 'WP_FS__DEV_MODE', true );
 *   define( 'WP_FS__SKIP_EMAIL_ACTIVATION', true );
 *   define( 'WP_FS__mankai-crm_SECRET_KEY', 'sk_…' );
 *
 * What this file does: it starts the Freemius SDK, which gives the opt-in prompt, the Account screen and the
 * uninstall hook. This plugin is updated only through WordPress.org. Nothing in this file switches a feature on or off, and
 * nothing else in the free plugin does.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Runtime always defines MANKAI_PORTAL_DIR in mankai-crm.php before this file loads.
if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
	define( 'MANKAI_PORTAL_DIR', dirname( __DIR__, 2 ) . '/' );
}

// The Freemius SDK's own start file, not Composer's autoloader: that one also loads the 80 function files of
// thecodingmachine/safe (a library the PDF engine's CSS parser needs) on every request, about 160 files and 2.4 MB.
// The PDF engine loads vendor/autoload.php itself, when a PDF is made (mankai_portal_invoice_pdf_available() and the like).
$mankai_portal_freemius_start = MANKAI_PORTAL_DIR . 'vendor/freemius/wordpress-sdk/start.php';
if ( is_readable( $mankai_portal_freemius_start ) ) {
	require_once $mankai_portal_freemius_start;
} else {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Mankai CRM: vendor/autoload.php is missing. Run composer install before using the plugin.', 'mankai-crm' );
			echo '</p></div>';
		}
	);
}

if ( ! function_exists( 'mankai_fs' ) ) {
	/**
	 * Returns the shared Freemius SDK instance, or null when the SDK is not loaded.
	 *
	 * @return object|null SDK instance, or null when fs_dynamic_init() is missing.
	 */
	function mankai_fs() {
		global $mankai_fs_instance;

		if ( ! isset( $mankai_fs_instance ) ) {
			// Include Freemius SDK.
			// The SDK was loaded above, from its start file.

			/*
			 * Audit A7-12 follow-up. The class_exists() guard below kept the *init*
			 * call safe, but every other caller reaches this helper through
			 * `function_exists( 'mankai_fs' ) ? mankai_fs() : null` - a test that is always
			 * true, because this function is defined unconditionally right here. So
			 * with vendor/ absent the very next such call still fataled on
			 * fs_dynamic_init(), on EVERY request, public site included. Return null
			 * instead: all nine call sites already treat a non-object as "Freemius
			 * unavailable", which is the degrade A7-12 intended.
			 */
			if ( ! function_exists( 'fs_dynamic_init' ) ) {
				return null;
			}

			$mankai_fs_instance = fs_dynamic_init(
				array(
					'id'                => '35099',
					'slug'              => 'mankai-crm',
					'premium_slug'      => 'mankai-crm-pro',
					'type'              => 'plugin',
					'public_key'        => 'pk_a10b83e130c35e0f1b799f59bd44c',
					'is_premium'        => false,
					'is_premium_only'   => false,
					'has_addons'        => false,
					'has_paid_plans'    => true,
					'is_org_compliant'  => true,
					// Attach Freemius under the existing Mankai CRM top-level menu so
					// Account appears in the hover flyout (admin.php?page=mankai-crm-menu-account).
					// After connecting, land on the staff door — not the leftover parent slug.
					'menu'              => array(
						'slug'        => 'mankai-crm-menu',
						'first-path'  => 'admin.php?page=mankai',
						'account'     => true,
						'contact'     => false,
						'support'     => false,
						'affiliation' => false,
						'pricing'     => false,
						'addons'      => false,
					),
				)
			);
		}

		return $mankai_fs_instance;
	}

	// Audit A7-12: with vendor/ absent the notice above is queued and then this
	// ran anyway, fataling before admin_notices could ever fire. This file loads
	// on EVERY request, so the result was a white screen on the public site too
	// and the notice was unreachable. Degrade instead: the admin notice still
	// explains what to do, and Free capability checks fall back on their own
	// function_exists guards.
	if ( class_exists( 'Freemius' ) && function_exists( 'fs_dynamic_init' ) ) {
		// Init Freemius.
		mankai_fs();
		// Signal that SDK was initiated.
		do_action( 'mankai_fs_loaded' );
	}
}

$mankai_portal_freemius_account_url = MANKAI_PORTAL_DIR . 'src/integrations/freemius-account-url.php';
if ( is_readable( $mankai_portal_freemius_account_url ) ) {
	require_once $mankai_portal_freemius_account_url;
}

// Where the SDK's opt-in prompts may print (the Plugins list and the plugin's own screens), and no promotions.
$mankai_portal_freemius_notices = MANKAI_PORTAL_DIR . 'src/integrations/freemius-notices.php';
if ( is_readable( $mankai_portal_freemius_notices ) ) {
	require_once $mankai_portal_freemius_notices;
}

// What the SDK may send: nothing from a site that skipped the opt-in (the Quick Feedback dialog and its stored reason).
$mankai_portal_freemius_privacy = MANKAI_PORTAL_DIR . 'src/integrations/freemius-privacy.php';
if ( is_readable( $mankai_portal_freemius_privacy ) ) {
	require_once $mankai_portal_freemius_privacy;
}

// A skipped opt-in stays skipped across Deactivate and Activate (the SDK asks again on every activation otherwise).
$mankai_portal_freemius_skip = MANKAI_PORTAL_DIR . 'src/integrations/freemius-skip-memory.php';
if ( is_readable( $mankai_portal_freemius_skip ) ) {
	require_once $mankai_portal_freemius_skip;
}

$mankai_fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
if ( $mankai_fs && is_object( $mankai_fs ) && method_exists( $mankai_fs, 'add_filter' ) ) {
	if ( function_exists( 'mankai_portal_freemius_hold_skip_before_activation' ) ) {
		// The SDK forgets a skipped opt-in on activation (its step runs at priority 10): note it first, put it back after.
		add_action( 'activate_' . plugin_basename( MANKAI_PORTAL_FILE ), 'mankai_portal_freemius_hold_skip_before_activation', 5 );
		add_action( 'activate_' . plugin_basename( MANKAI_PORTAL_FILE ), 'mankai_portal_freemius_restore_skip_after_activation', 20 );
	}
	$mankai_fs->add_filter( 'connect_url', 'mankai_portal_freemius_filter_connect_url' );
	if ( function_exists( 'mankai_portal_freemius_filter_admin_notice' ) ) {
		$mankai_fs->add_filter( 'show_admin_notice', 'mankai_portal_freemius_filter_admin_notice', 10, 2 );
	}
	if ( function_exists( 'mankai_portal_freemius_filter_deactivation_feedback' ) ) {
		$mankai_fs->add_filter( 'show_deactivation_feedback_form', 'mankai_portal_freemius_filter_deactivation_feedback' );
		// WordPress loads this file while deleting the plugin, then runs the SDK's uninstall callback (priority 10) on this hook.
		add_action( 'uninstall_' . plugin_basename( MANKAI_PORTAL_FILE ), 'mankai_portal_freemius_drop_unsent_uninstall_reason', 1 );
	}
}

// Freemius uninstall cleanup via after_uninstall (no uninstall.php for Freemius data).
$mankai_portal_lifecycle = MANKAI_PORTAL_DIR . 'src/core/lifecycle.php';
if ( is_readable( $mankai_portal_lifecycle ) ) {
	require_once $mankai_portal_lifecycle;
}
$mankai_portal_fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
if ( $mankai_portal_fs && is_object( $mankai_portal_fs ) && method_exists( $mankai_portal_fs, 'add_action' ) && function_exists( 'mankai_portal_run_uninstall' ) ) {
	$mankai_portal_fs->add_action( 'after_uninstall', 'mankai_portal_run_uninstall' );
}
