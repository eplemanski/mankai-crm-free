<?php
/**
 * Plugin Name: Mankai CRM
 * Plugin URI: https://mankaicrm.com/
 * Description: Run a photography studio from your own WordPress site: booking, contracts, invoices, payments, client galleries and a client portal.
 * Version: 1.1.8
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Elijah Lemanski
 * Author URI: https://profiles.wordpress.org/nullijah/
 * License: GPLv2 or later
 * Text Domain: mankai-crm
 * Domain Path: /languages
 * Source of the built scripts in assets/js/dist/app/ (readable, with the build): https://github.com/eplemanski/mankai-crm-free. See also the readme, "Where is the source of the compiled files?".
 *
 * @package Mankai_CRM
 * @fs_premium_only /src/pro/, /assets/build/bundle-email-layout.mjs, /assets/build/bundle-email-tiptap.mjs, /assets/build/bundle-marketing.mjs, /assets/build/render-marketing-previews.mjs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// One canonical version (REL-004). Header Version, this constant, readme.txt
// stable tag, and the CHANGELOG top entry are asserted equal by
// tests/ReleaseIdentityTest.php and by the CI release gate.
if ( ! defined( 'MANKAI_PORTAL_VERSION' ) ) {
	define( 'MANKAI_PORTAL_VERSION', '1.1.8' );
}

// Release label used for snapshot/changelog bookkeeping.
if ( ! defined( 'MANKAI_PORTAL_RELEASE_LABEL' ) ) {
	define( 'MANKAI_PORTAL_RELEASE_LABEL', MANKAI_PORTAL_VERSION );
}

// Minimum supported runtimes (WP-001). Keep in sync with the plugin header,
// composer.json ("php") and readme.txt. Enforced by mankai_portal_requirements_met()
// BEFORE any plugin module loads, because WordPress happily activates plugins
// on runtimes where they would fatal later.
if ( ! defined( 'MANKAI_PORTAL_MIN_PHP' ) ) {
	define( 'MANKAI_PORTAL_MIN_PHP', '8.1' );
}
if ( ! defined( 'MANKAI_PORTAL_MIN_WP' ) ) {
	define( 'MANKAI_PORTAL_MIN_WP', '6.4' );
}

/**
 * Whether the current runtime satisfies the supported PHP/WordPress matrix.
 *
 * @return bool
 */
function mankai_portal_requirements_met() {
	if ( version_compare( PHP_VERSION, MANKAI_PORTAL_MIN_PHP, '<' ) ) {
		return false;
	}
	global $wp_version;
	if ( isset( $wp_version ) && version_compare( $wp_version, MANKAI_PORTAL_MIN_WP, '<' ) ) {
		return false;
	}
	return true;
}

/**
 * Admin notice shown when the runtime is unsupported (plugin stays inert).
 */
function mankai_portal_requirements_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	global $wp_version;
	echo '<div class="notice notice-error"><p>';
	printf(
		/* translators: 1: required PHP version, 2: current PHP version, 3: required WP version, 4: current WP version. */
		esc_html__( 'Mankai CRM requires PHP %1$s+ (you have %2$s) and WordPress %3$s+ (you have %4$s). The plugin is inactive until the server is upgraded.', 'mankai-crm' ),
		esc_html( MANKAI_PORTAL_MIN_PHP ),
		esc_html( PHP_VERSION ),
		esc_html( MANKAI_PORTAL_MIN_WP ),
		esc_html( isset( $wp_version ) ? $wp_version : '?' )
	);
	echo '</p></div>';
}

if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
	define( 'MANKAI_PORTAL_FILE', __FILE__ );
}
if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
	define( 'MANKAI_PORTAL_DIR', plugin_dir_path( MANKAI_PORTAL_FILE ) );
}
if ( ! defined( 'MANKAI_PORTAL_URL' ) ) {
	define( 'MANKAI_PORTAL_URL', plugin_dir_url( MANKAI_PORTAL_FILE ) );
}

// One site per installation on a multisite network, until multisite is supported: refused activations, inert copies.
require_once MANKAI_PORTAL_DIR . 'src/core/single-site.php';

register_activation_hook( __FILE__, 'mankai_portal_on_activation' );
register_deactivation_hook( __FILE__, 'mankai_portal_on_deactivation' );

/**
 * Deactivation: flush rewrites and clear every registered plugin cron hook.
 */
function mankai_portal_on_deactivation() {
	flush_rewrite_rules();
	// DATA-002: clear EVERY plugin cron hook via the lifecycle registry so no
	// ghost jobs keep firing after deactivation.
	if ( function_exists( 'mankai_portal_lifecycle_clear_cron' ) ) {
		mankai_portal_lifecycle_clear_cron();
		return;
	}
	// Fallback (registry not loaded): mirror of the registry list.
	foreach ( array(
		'mankai_portal_automation_cron',
		'mankai_conv_tick',
		'mankai_portal_webhook_cron',
		'mankai_pi_recon_cron',
		'mankai_portal_pro_push_drain',
		'mankai_portal_pro_push_sweep',
		'mankai_portal_pro_push_reminders',
		'mankai_portal_activity_log_backfill',
		'mankai_gallery_preview_rebuild_run',
		'mankai_portal_storage_scan_tick',
		'mankai_undo_finalize',
		'mankai_static_mirror_check',
		'mankai_private_media_move_tick',
	) as $mankai_hook ) {
		wp_unschedule_hook( $mankai_hook );
	}
}

/**
 * Activation: identity/rewrite bookkeeping, capability registration, and
 * physical schema verification (DATA-003).
 *
 * @param bool $network_wide Whether WordPress is activating the plugin for a whole network.
 */
function mankai_portal_on_activation( $network_wide = false ) {
	// On a network: never network-wide and never on a site other than the main site. Stops here, before anything is
	// written, and the plugin stays inactive (src/core/single-site.php).
	mankai_portal_single_site_refuse_activation( $network_wide );

	// Whether this site has records to move to the prefixed names (src/core/stored-names-migration.php). Decided first,
	// like the install defaults below, before anything leaves a trace that makes a new site look old.
	if ( function_exists( 'mankai_portal_stored_names_decide' ) ) {
		mankai_portal_stored_names_decide();
	}

	// A new site or one that had the plugin before: the settings that start differently on each
	// (src/core/install-defaults.php). First, before anything below leaves a trace that makes a new site look old.
	if ( function_exists( 'mankai_portal_install_defaults_decide' ) ) {
		mankai_portal_install_defaults_decide();
	}

	// A first activation by one person in wp-admin sends them to Setup Wizard, once (src/core/activation-wizard.php).
	if ( function_exists( 'mankai_portal_activation_wizard_mark' ) ) {
		mankai_portal_activation_wizard_mark( $network_wide );
	}

	$identity_key = 'mankai_portal_slug_identity';
	$current_slug = plugin_basename( __FILE__ );

	update_option( $identity_key, $current_slug, true );
	update_option( 'mankai_portal_activated_v105', '1', false );

	if ( false === get_option( 'mankai_portal_rewrite_flush_needed', false ) ) {
		update_option( 'mankai_portal_rewrite_flush_needed', '1', false );
	}

	// Leftover /mkportal/ bookmarks 301 to the staff admin door. Re-queue the
	// rewrite-matcher flush and build-stamp self-heal after (re)activation so
	// stale rules do not point leftover paths at a same-slug WP Page. Do not
	// restore a front staff takeover.
	delete_option( 'mankai_admin_portal_rules_flushed' );
	delete_option( 'mankai_portal_installed_build' );

	if ( function_exists( 'mankai_portal_automation_schedule_cron' ) ) {
		mankai_portal_automation_schedule_cron();
	}
	// CONV-03: the IMAP mailbox sync is gone. Existing installs still carry a
	// scheduled mankai_comm_email_sync event whose callback no longer exists, so WP
	// would keep firing it forever. Clear it once, here, where every upgrade path
	// passes. Safe to run repeatedly.
	wp_clear_scheduled_hook( 'mankai_comm_email_sync' );
	if ( function_exists( 'mankai_conv_schedule_tick' ) ) {
		mankai_conv_schedule_tick();
	}
	if ( function_exists( 'mankai_portal_register_document_template_capabilities' ) ) {
		mankai_portal_register_document_template_capabilities();
	}
	if ( function_exists( 'mankai_portal_register_staff_portal_access_capabilities' ) ) {
		mankai_portal_register_staff_portal_access_capabilities();
	}
	if ( function_exists( 'mankai_portal_activity_log_install' ) ) {
		mankai_portal_activity_log_install();
	}
	// DATA-003: verify the full physical schema (all registered tables) and
	// self-heal anything missing before the first post-activation request.
	if ( function_exists( 'mankai_portal_lifecycle_verify_schema' ) ) {
		mankai_portal_lifecycle_verify_schema();
	}

	// Fresh (re)activation almost always follows a file change: force the deploy
	// detectors to re-run and drop any stale compiled bytecode on the next load.
	delete_option( 'mankai_portal_deep_build_sig' );
	delete_option( 'mankai_portal_deep_scan_next' );
	if ( function_exists( 'mankai_portal_bust_opcache' ) ) {
		mankai_portal_bust_opcache();
	}
}

// WP-001: fail safely BEFORE any plugin module loads. PHP 8-only syntax and
// functions exist throughout src/, so an unsupported runtime must never reach
// the bootstrap. The plugin stays installed but inert, with a clear notice.
if ( ! mankai_portal_requirements_met() ) {
	add_action( 'admin_notices', 'mankai_portal_requirements_notice' );
	add_action( 'network_admin_notices', 'mankai_portal_requirements_notice' );
	return;
}

// On a multisite network the CRM runs on the main site only; anywhere else the copy stays inert and says so.
if ( ! mankai_portal_single_site_here() ) {
	mankai_portal_single_site_stand_down();
	return;
}

// wp-config.php constants under their pre-1.1.0 CP_ spelling (the secret key, the lockout escape, the rollback
// switch ...) are adopted as MANKAI_*, before anything below reads one. Permanent; see the file.
require_once MANKAI_PORTAL_DIR . 'src/compat/wp-config-constants.php';

// Every name the plugin stores carries its own prefix. On a site that had the plugin before, its data moves to the
// prefixed names here, once, before anything below reads one (src/core/prefixed-names-migration.php).
require_once MANKAI_PORTAL_DIR . 'src/core/prefixed-names-list.php';
require_once MANKAI_PORTAL_DIR . 'src/core/prefixed-names.php';
require_once MANKAI_PORTAL_DIR . 'src/core/prefixed-names-migration.php';
require_once MANKAI_PORTAL_DIR . 'src/core/prefixed-names-legacy.php';
mankai_portal_prefixed_names_quick();
mankai_portal_prefixed_adopt_cookies();

// Freemius must initialize from the main plugin file before module bootstrap
// (not on plugins_loaded, not inside the context-aware staff deferral list).
$mankai_portal_freemius = MANKAI_PORTAL_DIR . 'src/integrations/freemius-bootstrap.php';
if ( file_exists( $mankai_portal_freemius ) ) {
	require_once $mankai_portal_freemius;
}

$mankai_portal_bootstrap = MANKAI_PORTAL_DIR . 'src/bootstrap.php';
if ( file_exists( $mankai_portal_bootstrap ) ) {
	require_once $mankai_portal_bootstrap;
}

// Links already emailed, embedded in posts or subscribed to in calendar apps keep their cp_ action names for good
// (signed private-media URLs, unsubscribe links, the calendar feed). Free build too; see the file.
require_once MANKAI_PORTAL_DIR . 'src/compat/old-links.php';

// The cp_ names this plugin used before the prefix rename keep working for one release (functions, constants,
// two hooks, AJAX and admin-post action names). Generated by tools/rename-prefix.php. The file name ends in
// __premium_only, so Freemius leaves it out of the free zip: a fresh install never had an old name.
$mankai_portal_legacy_names = MANKAI_PORTAL_DIR . 'src/compat/legacy-names__premium_only.php';
if ( is_readable( $mankai_portal_legacy_names ) ) {
	require_once $mankai_portal_legacy_names;
}

// An older copy of the Photography theme reads the website's fields under their names from before the mankai_ prefix
// (_mk_featured ...): for one release they find the prefixed values. Premium only, like the file above.
$mankai_portal_legacy_stored = MANKAI_PORTAL_DIR . 'src/compat/legacy-stored-names__premium_only.php';
if ( is_readable( $mankai_portal_legacy_stored ) ) {
	require_once $mankai_portal_legacy_stored;
}

/**
 * SEC-010: the diagnostic banner is a debugging tool, not a setting. It only
 * renders when the site is explicitly in debug mode AND the operator enabled
 * it, so it can never linger on a production frontend.
 *
 * @return bool
 */
function mankai_portal_diag_banner_allowed() {
	$debug = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || ( defined( 'MANKAI_PORTAL_DEBUG' ) && MANKAI_PORTAL_DEBUG );
	if ( ! $debug ) {
		return false;
	}
	$pf = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	return ! empty( $pf['show_diag_banner'] );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! mankai_portal_diag_banner_allowed() ) {
			return;
		}
		$v = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';
		wp_enqueue_style(
			'mankai-diag-banner',
			plugins_url( 'assets/css/cp-diag-banner.css', MANKAI_PORTAL_FILE ),
			array(),
			$v
		);
	},
	20
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! mankai_portal_diag_banner_allowed() ) {
			return;
		}
		$ver       = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '??';
		$rel       = defined( 'MANKAI_PORTAL_RELEASE_LABEL' ) ? MANKAI_PORTAL_RELEASE_LABEL : '??';
		$dir       = defined( 'MANKAI_PORTAL_DIR' ) ? MANKAI_PORTAL_DIR : '';
		$dir_label = $dir ? basename( str_replace( '\\', '/', rtrim( $dir, '/\\' ) ) ) : '??';
		$css       = $dir ? ( $dir . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'portal.css' ) : '';
		$js        = $dir ? ( $dir . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'portal.js' ) : '';
		$css_ok    = ( $css && file_exists( $css ) ) ? 'YES (' . size_format( filesize( $css ) ) . ')' : 'MISSING';
		$js_ok     = ( $js && file_exists( $js ) ) ? 'YES (' . size_format( filesize( $js ) ) . ')' : 'MISSING';

		echo '<div id="cp-diag-banner" class="cp-diag-banner" role="region" aria-label="' . esc_attr__( 'Mankai CRM diagnostics', 'mankai-crm' ) . '">';
		echo '<span class="cp-diag-banner__badge">' . esc_html__( 'CP DIAG', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-diag-banner__kv">v' . esc_html( $ver ) . '</span>';
		echo '<span class="cp-diag-banner__kv">rel=' . esc_html( $rel ) . '</span>';
		echo '<span class="cp-diag-banner__kv">plugin_dir=' . esc_html( $dir_label ) . '</span>';
		echo '<span class="cp-diag-banner__kv">css=' . esc_html( $css_ok ) . '</span>';
		echo '<span class="cp-diag-banner__kv">js=' . esc_html( $js_ok ) . '</span>';
		echo '<button type="button" class="cp-diag-banner__dismiss" onclick="this.parentNode.remove()" aria-label="' . esc_attr__( 'Dismiss diagnostic banner', 'mankai-crm' ) . '">';
		echo esc_html__( '× close', 'mankai-crm' );
		echo '</button></div>';
	},
	99999
);
