<?php
/**
 * Website analytics: which analytics plugin the site runs, and the links that
 * install, activate or open it.
 *
 * Mankai reads visitor numbers from Koko Analytics (free, keeps its stats in
 * the site's own database, and reads cleanly through its REST API). Other
 * analytics plugins are only recognised, so the Overview card and the
 * Integrations page can say what they found instead of offering Koko blindly.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Oldest Koko Analytics whose REST replies carry the fields Mankai reads
 * (`/posts` gained `post_id` and `label` in 2.0.10, and `page` became a path in 2.0.0).
 */
const MANKAI_PORTAL_ANALYTICS_KOKO_MIN_VERSION = '2.0.10';

/**
 * Where Koko Analytics stands on this site.
 *
 * @return string active|outdated|inactive|missing
 */
function mankai_portal_analytics_koko_state() {
	if ( defined( 'KOKO_ANALYTICS_VERSION' ) ) {
		return version_compare( (string) KOKO_ANALYTICS_VERSION, MANKAI_PORTAL_ANALYTICS_KOKO_MIN_VERSION, '>=' ) ? 'active' : 'outdated';
	}
	return mankai_portal_analytics_plugin_installed( 'koko-analytics/koko-analytics.php' ) ? 'inactive' : 'missing';
}

/**
 * Whether Mankai can read visitor numbers right now.
 *
 * @return bool
 */
function mankai_portal_analytics_connected() {
	return 'active' === mankai_portal_analytics_koko_state();
}

/**
 * Whether a plugin's files are on disk (active or not).
 *
 * @param string $plugin_file Plugin basename, e.g. koko-analytics/koko-analytics.php.
 * @return bool
 */
function mankai_portal_analytics_plugin_installed( $plugin_file ) {
	$plugin_file = ltrim( (string) $plugin_file, '/' );
	if ( '' === $plugin_file || false !== strpos( $plugin_file, '..' ) ) {
		return false;
	}
	return defined( 'WP_PLUGIN_DIR' ) && file_exists( trailingslashit( WP_PLUGIN_DIR ) . $plugin_file );
}

/**
 * Whether a plugin is active on this site (or network-wide).
 *
 * @param string $plugin_file Plugin basename.
 * @return bool
 */
function mankai_portal_analytics_plugin_active( $plugin_file ) {
	$active = (array) get_option( 'active_plugins', array() );
	if ( in_array( $plugin_file, $active, true ) ) {
		return true;
	}
	if ( is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		return isset( $network[ $plugin_file ] );
	}
	return false;
}

/**
 * Other analytics plugins Mankai recognises but does not read yet.
 *
 * @return array<string,string> Plugin basename => product name.
 */
function mankai_portal_analytics_other_plugins() {
	/**
	 * Filters the analytics plugins the Website card and Integrations page name
	 * when they find one active.
	 *
	 * @param array<string,string> $plugins Plugin basename => product name.
	 */
	return (array) apply_filters(
		'mankai_portal_analytics_other_plugins',
		array(
			'wp-statistics/wp-statistics.php'     => 'WP Statistics',
			'burst-statistics/burst.php'          => 'Burst Statistics',
			'independent-analytics/iawp.php'      => 'Independent Analytics',
			'google-site-kit/google-site-kit.php' => 'Site Kit by Google',
			'google-analytics-for-wordpress/googleanalytics.php' => 'MonsterInsights',
			'jetpack/jetpack.php'                 => 'Jetpack',
			'matomo/matomo.php'                   => 'Matomo',
		)
	);
}

/**
 * The first other analytics plugin that is active, if any.
 *
 * @return string Product name, or ''.
 */
function mankai_portal_analytics_other_active() {
	foreach ( mankai_portal_analytics_other_plugins() as $file => $name ) {
		if ( mankai_portal_analytics_plugin_active( (string) $file ) ) {
			return (string) $name;
		}
	}
	return '';
}

/**
 * Link that gets Koko Analytics onto the site: WordPress's own plugin search when
 * the user may install plugins, otherwise the plugin's WordPress.org page.
 *
 * @return string
 */
function mankai_portal_analytics_koko_install_url() {
	if ( current_user_can( 'install_plugins' ) ) {
		return self_admin_url( 'plugin-install.php?s=koko+analytics&tab=search&type=term' );
	}
	return 'https://wordpress.org/plugins/koko-analytics/';
}

/**
 * Link to the Plugins screen filtered to Koko, where it can be activated.
 *
 * @return string
 */
function mankai_portal_analytics_koko_activate_url() {
	return admin_url( 'plugins.php?s=koko+analytics&plugin_status=all' );
}

/**
 * Koko's own dashboard.
 *
 * @return string
 */
function mankai_portal_analytics_koko_dashboard_url() {
	return admin_url( 'index.php?page=koko-analytics' );
}

/**
 * Koko's tracking settings, where Cookieless is chosen.
 *
 * @return string
 */
function mankai_portal_analytics_koko_settings_url() {
	return admin_url( 'options-general.php?page=koko-analytics-settings&tab=tracking' );
}

/**
 * Whether Koko counts visitors without a cookie (its "Cookieless" setting,
 * stored as tracking_method = fingerprint), so no cookie banner is needed.
 *
 * @return bool|null Null when Koko is not active.
 */
function mankai_portal_analytics_koko_cookieless() {
	if ( ! defined( 'KOKO_ANALYTICS_VERSION' ) ) {
		return null;
	}
	$settings = get_option( 'koko_analytics_settings', array() );
	$method   = is_array( $settings ) ? (string) ( $settings['tracking_method'] ?? 'cookie' ) : 'cookie';
	return 'fingerprint' === $method || 'none' === $method;
}

/**
 * The Website analytics page, when the CRM shell is on.
 *
 * @return string
 */
function mankai_portal_analytics_page_url() {
	return function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'website-analytics' ) : admin_url( 'admin.php?page=mankai&route=website-analytics' );
}
