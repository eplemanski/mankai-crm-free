<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Enhanced Navigation feature is switched on.
 *
 * Audit A6-10. This check used to exist only here, as inline code followed by an
 * early `return`. src/shell/loader.php then ran the SAME block - define the
 * constant, remove_action the legacy admin menu, add the body class, require the
 * two modules - with no flag check at all, and its guard was
 * `if ( ! defined( 'MANKAI_PORTAL_ENHANCED_NAV_ACTIVE' ) )`, which is true precisely
 * BECAUSE this file returned early without defining it. The two were perfectly
 * inverted: switching features.enhanced_navigation off (exposed in two UIs) made
 * loader.php do the work instead, so the setting had no effect whatsoever.
 *
 * Defined BEFORE the early return so loader.php can call it either way, and kept
 * as the single source of truth rather than copying the settings read a third
 * time.
 *
 * Both callers run while the plugin loads, on every request. So only this one flag is read from the stored option,
 * with the default (defaults.php, features.enhanced_navigation) and the rule
 * (mankai_portal_portal_foundation_sanitize_bool()) the full settings read applies. The full read builds the
 * portal's default client wording and the currency names: about 3 ms a request, and translations asked for before
 * WordPress allows it, which it reports as "translation loading triggered too early".
 *
 * @return bool
 */
function mankai_portal_enhanced_nav_enabled() {
	$stored   = get_option( defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings', array() );
	$features = is_array( $stored ) && isset( $stored['features'] ) && is_array( $stored['features'] )
		? $stored['features']
		: array();
	$value    = array_key_exists( 'enhanced_navigation', $features ) ? $features['enhanced_navigation'] : 1;
	return function_exists( 'mankai_portal_portal_foundation_sanitize_bool' )
		? 1 === mankai_portal_portal_foundation_sanitize_bool( $value )
		: ! empty( $value );
}

if ( ! mankai_portal_enhanced_nav_enabled() ) {
	return;
}

define( 'MANKAI_PORTAL_ENHANCED_NAV_ACTIVE', true );

remove_action( 'admin_menu', 'mankai_portal_register_admin_menu' );

add_filter(
	'admin_body_class',
	function ( $classes ) {
		// CRM screens only: the one stylesheet that reads this class loads there and nowhere else in wp-admin.
		if ( function_exists( 'mankai_admin_portal_is_plugin_screen' ) && ! mankai_admin_portal_is_plugin_screen() ) {
			return $classes;
		}
		return $classes . ' cp-enhanced-nav';
	}
);

$mankai_enhanced_nav_dir = __DIR__ . DIRECTORY_SEPARATOR;

require_once $mankai_enhanced_nav_dir . 'enhanced-menu.php';
require_once $mankai_enhanced_nav_dir . 'enhanced-dashboard.php';
