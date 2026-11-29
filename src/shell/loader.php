<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load one staff-shell module, reporting absence instead of fataling.
 *
 * @param string $rel Path relative to src/.
 * @return bool True when the module was loaded.
 */
function mankai_portal_shell_require( $rel ) {
	$abs = dirname( __DIR__ ) . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $rel );
	if ( file_exists( $abs ) ) {
		require_once $abs;
		return true;
	}
	if ( function_exists( 'mankai_portal_bootstrap_flag_missing_module' ) ) {
		mankai_portal_bootstrap_flag_missing_module( $rel );
	}
	return false;
}

mankai_portal_shell_require( 'shell/staff-screen.php' );

if ( ! defined( 'MANKAI_ADMIN_PORTAL_HOST' ) ) {
	define( 'MANKAI_ADMIN_PORTAL_HOST', 'admin' );
}
mankai_portal_shell_require( 'shell/staff-url.php' );
mankai_portal_shell_require( 'shell/staff-redirect.php' );

/*
 * Audit A6-10. This block had NO feature check, so it re-enabled Enhanced
 * Navigation whenever enhanced-nav-loader.php had correctly declined to - its
 * `! defined( MANKAI_PORTAL_ENHANCED_NAV_ACTIVE )` guard was true precisely because
 * that file returned early. features.enhanced_navigation, which two UIs expose,
 * therefore did nothing at all. It now consults the same predicate that file
 * uses, so the setting is honoured in one place.
 *
 * function_exists guard: enhanced-nav-loader.php is required by bootstrap.php
 * immediately before this file and defines the predicate above its own early
 * return, so it is normally present. If that module is missing the shell is
 * already reporting it through mankai_portal_bootstrap_flag_missing_module(), and
 * the historical behaviour (enhanced nav on) is the safer fallback.
 */
$mankai_enhanced_nav_on = ! function_exists( 'mankai_portal_enhanced_nav_enabled' )
	|| mankai_portal_enhanced_nav_enabled();

if ( $mankai_enhanced_nav_on && ! defined( 'MANKAI_PORTAL_ENHANCED_NAV_ACTIVE' ) ) {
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

	// Previously file_exists-guarded with no report: an absent enhanced-nav
	// module left the staff shell half-booted and silent.
	mankai_portal_shell_require( 'shell/enhanced-nav/enhanced-menu.php' );
	mankai_portal_shell_require( 'shell/enhanced-nav/enhanced-dashboard.php' );
}

if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) ) {
	define( 'MANKAI_ADMIN_PORTAL_ACTIVE', true );
}

/**
 * Staff-shell modules, in load order.
 *
 * ARCH-001 (audit A6-02): these 18 files - with the five above - are
 * 59% of src/shell/ by size and used to sit outside every manifest array. A
 * missing one fataled the whole site - front end included - because the
 * requires were bare. They are declared here and loaded through the same
 * missing-module channel bootstrap.php uses, so a corrupt install now reports
 * exactly which file is absent instead of white-screening. Order is unchanged.
 *
 * Kept here rather than moved into $mankai_portal_staff_files because this file
 * defines MANKAI_ADMIN_PORTAL_HOST and calls remove_action() between requires;
 * hoisting the list into the manifest loop would run these before that setup.
 *
 * @var string[] Paths relative to src/.
 */
$mankai_shell_modules = array(
	'shell/omnibar.php',
	'shell/router.php',
	'shell/mankai-loader.php',
	'shell/staff-admin-door.php',
	'shell/staff-redirect-routes.php',
	'shell/staff-leftover-page.php',
	'shell/workspace-registry.php',
	'shell/workspace-state.php',
	// Areas (Studio, Marketing, Files): the list, which area a route is in, and each person's last page in each.
	'shell/areas.php',
	'shell/area-resolve.php',
	'shell/area-memory.php',
	'shell/settings-panel.php',
	'shell/pwa.php',
	// The installable app: its manifest, its service worker and their registration on CRM pages.
	'shell/pwa-registration.php',
	'shell/nav-builder.php',
	'shell/nav-marketing-section.php',
	'shell/nav-child-query.php',
	'shell/workspace-tabs.php',
	'shell/list-tabs.php',
	'shell/filter-menu.php',
	'shell/bar-icons.php',
	'shell/gray-pills.php',
	'shell/list-select.php',
	// Undo after a delete: the toast's Undo request, the record that backs it and the finalise that closes it.
	'shared/undo-delete.php',
	'shell/more-menu.php',
	'shell/live-list.php',
	// Remembered list views: the route table and the head script (assets/js/list-memory.js).
	'shell/list-memory.php',
	'shell/column-filter.php',
	'shell/column-filter-search.php',
	'shell/date-range.php',
	'shell/person-picker.php',
	'shell/client-picker.php',
	'shell/choice-dialog.php',
	'shell/card-slider.php',
	// Keyboard shortcuts: the go-to keys and the shortcut sheet's words.
	'shell/shortcuts.php',
	'shell/shell.php',
	// The command bar's script and its data, for a bar PHP prints and a bar the browser draws.
	'shell/command-bar-script.php',
	'shell/shell-quick-create.php',
	'shell/mobile-surface.php',
	'shell/settings-tabs.php',
	'features/clients/list-metrics.php',
	'features/clients/profile-modules.php',
	'shell/minibrain-register.php',
);

$mankai_shell_src_root = dirname( __DIR__ ) . DIRECTORY_SEPARATOR;
foreach ( $mankai_shell_modules as $mankai_shell_rel ) {
	$mankai_shell_abs = $mankai_shell_src_root . str_replace( '/', DIRECTORY_SEPARATOR, $mankai_shell_rel );
	if ( file_exists( $mankai_shell_abs ) ) {
		require_once $mankai_shell_abs;
	} elseif ( function_exists( 'mankai_portal_bootstrap_flag_missing_module' ) ) {
		mankai_portal_bootstrap_flag_missing_module( $mankai_shell_rel );
	}
}
unset( $mankai_shell_modules, $mankai_shell_src_root, $mankai_shell_rel, $mankai_shell_abs );

/**
 * Enqueue back navigation (.cp-nav-back → its own href; history.back() only for
 * links that opt in with data-cp-nav-back="history").
 */
function mankai_portal_enqueue_nav_back_script() {
	$rel  = 'assets/js/cp-nav-back.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$url      = trailingslashit( MANKAI_PORTAL_URL ) . $rel;
	$version  = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';
	$version .= '.' . (string) filemtime( $path );
	wp_enqueue_script( 'mankai-nav-back', $url, array(), $version, true );
}
