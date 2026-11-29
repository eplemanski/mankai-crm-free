<?php
/**
 * Other plugins' admin CSS and JS on the Mankai CRM screen.
 *
 * The staff CRM is a full-screen app drawn inside one wp-admin page, `admin.php?page=mankai`. Admin stylesheets
 * and scripts that other plugins queue for every wp-admin screen (global resets, `.wrap` and `#wpbody` rules,
 * banners that move nodes around) restyle or break that layout, and they were written for WordPress's own screens,
 * not this one.
 *
 * SCOPE
 * Only the CRM screen: {@see mankai_admin_portal_foreign_admin_isolation_is_active()} is true for `page=mankai`
 * alone. It is false on every other wp-admin screen (Plugins, Posts, Settings, another plugin's own page), on
 * admin-ajax.php and admin-post.php, and on the front end, where this file's hooks never fire.
 *
 * WHAT IS LEFT ALONE
 * WordPress core's own handles (the allowlist below), the CRM's own handles, and anything whose source cannot be
 * tied to another plugin. Only assets whose URL sits in another plugin's or a must-use plugin's folder are dequeued,
 * and only after they were queued, so nothing is deregistered and the other plugin keeps its own screens.
 *
 * OPT-OUT
 * `mankai_portal_isolate_foreign_admin_assets` (default true): return false to leave every handle queued on the
 * CRM screen. `mankai_portal_keep_admin_asset` (handle, source): return true to keep one handle.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress core handles that isolation must never dequeue on page=mankai.
 *
 * @return string[]
 */
function mankai_admin_portal_core_asset_allowlist() {
	return array(
		'common',
		'utils',
		'wp-auth-check',
		'heartbeat',
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'jquery-ui-core',
		'jquery-ui-dialog',
		'jquery-ui-sortable',
		'media-views',
		'media-editor',
		'media-models',
		'thickbox',
		'wp-tinymce',
		'editor',
		'wp-color-picker',
		'wp-api-fetch',
		'wp-i18n',
		'wp-hooks',
	);
}

/**
 * Keep WP core, Mankai, and unknown src. Drop other plugins' admin assets.
 *
 * @param string $handle Style/script handle.
 * @param string $src    Registered src (may be empty for aliases).
 * @return bool
 */
function mankai_admin_portal_should_keep_admin_asset( $handle, $src ) {
	$handle = (string) $handle;
	if ( '' === $handle ) {
		return true;
	}
	if ( in_array( $handle, mankai_admin_portal_core_asset_allowlist(), true ) ) {
		return true;
	}
	if ( 0 === strpos( $handle, 'cp-' ) || 0 === strpos( $handle, 'cp_' ) || 0 === strpos( $handle, 'mankai' ) ) {
		return true;
	}
	$src = (string) $src;
	if ( '' === $src ) {
		return true;
	}
	$norm    = strtolower( str_replace( '\\', '/', $src ) );
	$folders = mankai_admin_portal_asset_folders();
	if ( mankai_admin_portal_src_is_in( $norm, $folders['core'] ) ) {
		return true;
	}
	if ( function_exists( 'admin_url' ) && function_exists( 'wp_parse_url' ) ) {
		$admin_php = wp_parse_url( admin_url( 'admin.php' ), PHP_URL_PATH );
		if ( is_string( $admin_php ) && '' !== $admin_php ) {
			$admin_dir = strtolower( str_replace( '\\', '/', (string) dirname( $admin_php ) ) );
			if ( '' !== $admin_dir && '.' !== $admin_dir && '/' !== $admin_dir && '\\' !== $admin_dir ) {
				$needle = rtrim( $admin_dir, '/' ) . '/';
				if ( false !== strpos( $norm, $needle ) ) {
					return true;
				}
			}
		}
	}
	if ( mankai_admin_portal_src_is_in( $norm, $folders['mankai'] ) ) {
		return true;
	}
	return ! mankai_admin_portal_src_is_in( $norm, $folders['plugins'] );
}

/**
 * The URL paths of the folders an admin asset can come from, as WordPress gives them (lower case, ending in a slash):
 * WordPress's own scripts and styles, this plugin, and the plugins and must-use plugins folders.
 *
 * @return array{core:string[],mankai:string[],plugins:string[]}
 */
function mankai_admin_portal_asset_folders() {
	static $folders = null;
	if ( null !== $folders ) {
		return $folders;
	}
	$path    = static function ( $url ) {
		$p = wp_parse_url( (string) $url, PHP_URL_PATH );
		return is_string( $p ) && '' !== $p ? strtolower( rtrim( $p, '/' ) . '/' ) : '';
	};
	$plugins = array( $path( plugins_url() ) );
	foreach ( function_exists( 'wp_get_mu_plugins' ) ? array_slice( (array) wp_get_mu_plugins(), 0, 1 ) : array() as $mu ) {
		$plugins[] = $path( plugins_url( '', (string) $mu ) ); // The must-use plugins folder's address.
	}
	$folders = array(
		'core'    => array_filter( array( $path( includes_url() ) ) ),
		'mankai'  => array_filter( array( $path( defined( 'MANKAI_PORTAL_URL' ) ? MANKAI_PORTAL_URL : '' ) ) ),
		'plugins' => array_filter( $plugins ),
	);
	return $folders;
}

/**
 * Whether an asset address (absolute, or a path from the site root) is inside one of the folders.
 *
 * @param string   $src     Lower-case address with forward slashes.
 * @param string[] $folders URL paths ending in a slash.
 * @return bool
 */
function mankai_admin_portal_src_is_in( $src, array $folders ) {
	$path = wp_parse_url( $src, PHP_URL_PATH );
	$path = is_string( $path ) ? $path : $src;
	foreach ( $folders as $folder ) {
		if ( 0 === strpos( $path, $folder ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Isolation runs only on admin.php?page=mankai. Never plugins.php or ajax (R10).
 *
 * @return bool
 */
function mankai_admin_portal_foreign_admin_isolation_is_active() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return false;
	}
	$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
	if ( in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php', 'plugins.php' ), true ) ) {
		return false;
	}
	if ( ! mankai_admin_portal_is_mankai_admin_request() ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && ! mankai_admin_portal_is_staff_screen() ) {
		return false;
	}

	/**
	 * Filters whether other plugins' admin CSS and JS are dequeued on the Mankai CRM screen.
	 *
	 * Return false to leave every queued handle in place there. The CRM screen is the only place this runs.
	 *
	 * @param bool $isolate Default true.
	 */
	return (bool) apply_filters( 'mankai_portal_isolate_foreign_admin_assets', true );
}

/**
 * True when one queued handle should be dequeued on the CRM screen.
 *
 * @param string $handle Style/script handle.
 * @param string $src    Registered src.
 * @return bool
 */
function mankai_admin_portal_foreign_admin_asset_is_dropped( $handle, $src ) {
	$keep = mankai_admin_portal_should_keep_admin_asset( (string) $handle, (string) $src );

	/**
	 * Filters whether one queued admin handle stays on the Mankai CRM screen.
	 *
	 * @param bool   $keep   True to keep it. Default: the CRM's own, WordPress core's and unattributable handles.
	 * @param string $handle The style or script handle.
	 * @param string $src    The registered source URL, possibly empty.
	 */
	return ! (bool) apply_filters( 'mankai_portal_keep_admin_asset', $keep, (string) $handle, (string) $src );
}

/**
 * Late dequeue of other plugins' admin CSS/JS on page=mankai only.
 *
 * @return void
 */
function mankai_admin_portal_dequeue_foreign_admin_assets() {
	if ( ! mankai_admin_portal_foreign_admin_isolation_is_active() ) {
		return;
	}

	global $wp_styles, $wp_scripts;

	if ( isset( $wp_styles ) && is_object( $wp_styles ) && isset( $wp_styles->queue ) ) {
		foreach ( array_values( (array) $wp_styles->queue ) as $handle ) {
			$src = '';
			if ( isset( $wp_styles->registered[ $handle ] ) && isset( $wp_styles->registered[ $handle ]->src ) ) {
				$src = (string) $wp_styles->registered[ $handle ]->src;
			}
			if ( mankai_admin_portal_foreign_admin_asset_is_dropped( (string) $handle, $src ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	if ( isset( $wp_scripts ) && is_object( $wp_scripts ) && isset( $wp_scripts->queue ) ) {
		foreach ( array_values( (array) $wp_scripts->queue ) as $handle ) {
			$src = '';
			if ( isset( $wp_scripts->registered[ $handle ] ) && isset( $wp_scripts->registered[ $handle ]->src ) ) {
				$src = (string) $wp_scripts->registered[ $handle ]->src;
			}
			if ( mankai_admin_portal_foreign_admin_asset_is_dropped( (string) $handle, $src ) ) {
				wp_dequeue_script( $handle );
			}
		}
	}
}
