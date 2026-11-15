<?php
/**
 * Install-time defaults: some settings start differently on a brand new site than on a site that already
 * had the plugin when the setting arrived.
 *
 * A setting that switches a behaviour off for new installs (the WordPress changes switch, the chat
 * bubble) must not switch it off for a studio that is already living with it. So the first request after
 * the plugin loads on a site decides once whether the site is "existing" (the plugin was installed there
 * before) or "fresh", and tells every listener on `mankai_portal_install_defaults`. Each listener writes its
 * own setting for that kind of site. The decision is stored, so it is never made twice and an update
 * never changes a setting the site already holds.
 *
 * Existing means the plugin left a trace in the database before this request: the version it stamps on
 * the first request after any install or update, the setup wizard's flag, or the foundation settings
 * option. A fresh install has none of these until it runs (the stamp is written on the first `init`,
 * after this decision, which runs on `plugins_loaded`, and from the activation hook).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_INSTALL_DEFAULTS' ) ) {
	/** Written once the decision has been made: 'existing' or 'fresh'. */
	define( 'MANKAI_PORTAL_OPT_INSTALL_DEFAULTS', 'mankai_portal_install_defaults_v1' );
}

/**
 * Whether the plugin was installed on this site before this request.
 *
 * @return bool
 */
function mankai_portal_install_is_existing() {
	$version = (string) get_option( 'mankai_portal_installed_version', '0' );
	if ( '' !== $version && '0' !== $version ) {
		return true;
	}
	$wizard = defined( 'MANKAI_PORTAL_OPT_WIZARD_DONE' ) ? MANKAI_PORTAL_OPT_WIZARD_DONE : 'mankai_portal_wizard_completed';
	if ( false !== get_option( $wizard, false ) ) {
		return true;
	}
	$foundation = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	return false !== get_option( $foundation, false );
}

/**
 * What the one-time decision was, or what it will be when it is made.
 *
 * @return string 'existing' or 'fresh'.
 */
function mankai_portal_install_kind() {
	$stored = get_option( MANKAI_PORTAL_OPT_INSTALL_DEFAULTS, false );
	if ( 'existing' === $stored || 'fresh' === $stored ) {
		return $stored;
	}
	return mankai_portal_install_is_existing() ? 'existing' : 'fresh';
}

/**
 * The setup wizard flag for a site that has foundation settings but no flag: '1' (finished) or '0' (not shown yet).
 *
 * Two kinds of site look like that. One from before the flag existed has long finished its setup. One that got
 * the plugin just now only has the settings because its first request wrote the defaults (the colour
 * migration, mankai_portal_upgrade_migrate_stale_colors(), does that on init, before admin_init reads the flag), and
 * its wizard has not been shown yet. The install decision, made before anything is written, tells them apart.
 *
 * @return string '0' or '1'.
 */
function mankai_portal_install_wizard_flag_when_missing() {
	return 'fresh' === mankai_portal_install_kind() ? '0' : '1';
}

/**
 * Make the one-time decision and let every listener write its setting.
 *
 * Idempotent: once the decision is stored, nothing runs again. Listeners are run before the decision is
 * stored, so a request that stops half way is simply repeated, and each listener only fills what is not
 * set yet.
 *
 * @return void
 */
function mankai_portal_install_defaults_decide() {
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}
	$stored = get_option( MANKAI_PORTAL_OPT_INSTALL_DEFAULTS, false );
	if ( 'existing' === $stored || 'fresh' === $stored ) {
		return;
	}
	$kind = mankai_portal_install_is_existing() ? 'existing' : 'fresh';

	/**
	 * A site's install kind has just been decided.
	 *
	 * Listeners write the setting they own for this kind of site and must never overwrite a value that is
	 * already stored.
	 *
	 * @param bool $existing True when the plugin was installed on this site before.
	 */
	do_action( 'mankai_portal_install_defaults', 'existing' === $kind );

	update_option( MANKAI_PORTAL_OPT_INSTALL_DEFAULTS, $kind, true );
}
add_action( 'plugins_loaded', 'mankai_portal_install_defaults_decide', 1 );
