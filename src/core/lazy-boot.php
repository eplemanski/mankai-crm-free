<?php
/**
 * Cut 2 lazy PHP primitive. Registrar-eager, body-lazy. Not an autoloader.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The address and server-variable readers every page and handler uses; loaded here because this file loads first.
require_once __DIR__ . '/request-input.php';

/**
 * Whether lazy bodies should load at boot (old feel).
 *
 * @return bool
 */
function mankai_portal_lazy_boot_disabled() {
	if ( defined( 'MANKAI_PORTAL_MONOLITHIC_BOOT' ) && MANKAI_PORTAL_MONOLITHIC_BOOT ) {
		return true;
	}
	if ( function_exists( 'get_option' ) && get_option( 'mankai_portal_lazy_boot_disabled' ) ) {
		return true;
	}
	return false;
}

/**
 * Registry of lazy src-relative files.
 *
 * @return array<string, array>
 */
function &mankai_portal_lazy_registry() {
	if ( ! isset( $GLOBALS['mankai_portal_lazy_registry'] ) || ! is_array( $GLOBALS['mankai_portal_lazy_registry'] ) ) {
		$GLOBALS['mankai_portal_lazy_registry'] = array();
	}
	return $GLOBALS['mankai_portal_lazy_registry'];
}

/**
 * Normalize src-relative path.
 *
 * @param string $rel Path relative to src/.
 * @return string
 */
function mankai_portal_lazy_normalize_rel( $rel ) {
	$rel = str_replace( '\\', '/', (string) $rel );
	return ltrim( $rel, '/' );
}

/**
 * Absolute path for a src-relative module.
 *
 * @param string $rel Path relative to src/.
 * @return string
 */
function mankai_portal_lazy_abs_path( $rel ) {
	$rel  = mankai_portal_lazy_normalize_rel( $rel );
	$root = dirname( __DIR__ );
	return $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $rel );
}

/**
 * Turn a spec list into action => callback.
 *
 * @param array  $items  Map or list.
 * @param string $prefix Hook prefix to strip (wp_ajax_, admin_post_).
 * @return array<string, string>
 */
function mankai_portal_lazy_action_map( $items, $prefix ) {
	$map = array();
	foreach ( (array) $items as $key => $value ) {
		if ( is_int( $key ) ) {
			$action = (string) $value;
			$cb     = $action;
		} else {
			$action = (string) $key;
			$cb     = (string) $value;
		}
		if ( 0 === strpos( $action, 'wp_ajax_nopriv_' ) ) {
			$action = substr( $action, 15 );
		} elseif ( 0 === strpos( $action, 'wp_ajax_' ) ) {
			$action = substr( $action, 8 );
		} elseif ( 0 === strpos( $action, 'admin_post_nopriv_' ) ) {
			$action = substr( $action, 18 );
		} elseif ( 0 === strpos( $action, 'admin_post_' ) ) {
			$action = substr( $action, 11 );
		} elseif ( '' !== $prefix && 0 === strpos( $action, $prefix ) ) {
			$action = substr( $action, strlen( $prefix ) );
		}
		if ( '' === $action || '' === $cb ) {
			continue;
		}
		$map[ $action ] = $cb;
	}
	return $map;
}

/**
 * Whether GET/POST has any of the keys (non-empty).
 *
 * @param string[] $keys Query keys.
 * @return bool
 */
function mankai_portal_lazy_request_has_any( array $keys ) {
	foreach ( $keys as $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			continue;
		}
		// Only decides which file to load; the loaded handler checks its own nonce.
		if ( ! empty( mankai_request_get_text( $key ) ) || ! empty( filter_input( INPUT_POST, $key ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Staff route base slug for the current request.
 *
 * @return string
 */
function mankai_portal_lazy_current_route_base() {
	$route = '';
	if ( isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = (string) $GLOBALS['mankai_admin_portal_current_route'];
	} elseif ( mankai_request_has_get( 'route' ) ) {
		$route = mankai_request_get_text( 'route' );
	}
	$route = strtolower( trim( $route, '/' ) );
	$slash = strpos( $route, '/' );
	if ( false !== $slash ) {
		return substr( $route, 0, $slash );
	}
	return $route;
}

/**
 * Whether a hooks[] / filters[] row should require the fat file on this call.
 *
 * Listed gate types are AND unless `gate` is `or`. No gates = always (AJAX).
 *
 * @param array $row  Spec row.
 * @param array $args Current hook arguments.
 * @return bool
 */
function mankai_portal_lazy_spec_gate_ok( array $row, array $args = array() ) {
	$checks = array();

	if ( isset( $row['if_request'] ) ) {
		$checks[] = mankai_portal_lazy_request_has_any( (array) $row['if_request'] );
	}
	if ( isset( $row['if_page'] ) ) {
		$page = mankai_request_get_text( 'page' );
		$ok   = false;
		foreach ( (array) $row['if_page'] as $want ) {
			if ( $page === (string) $want ) {
				$ok = true;
				break;
			}
		}
		$checks[] = $ok;
	}
	if ( isset( $row['if_pagenow'] ) ) {
		global $pagenow;
		$want     = array_map( 'strval', (array) $row['if_pagenow'] );
		$checks[] = in_array( (string) $pagenow, $want, true );
	}
	if ( isset( $row['if_route'] ) ) {
		$base = mankai_portal_lazy_current_route_base();
		$full = '';
		if ( isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
			$full = strtolower( trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' ) );
		} elseif ( mankai_request_has_get( 'route' ) ) {
			$full = strtolower( trim( mankai_request_get_text( 'route' ), '/' ) );
		}
		$ok = false;
		foreach ( (array) $row['if_route'] as $want ) {
			$want = strtolower( (string) $want );
			if ( $base === $want || $full === $want ) {
				$ok = true;
				break;
			}
		}
		$checks[] = $ok;
	}
	if ( isset( $row['if_hook_contains'] ) ) {
		$hay = isset( $args[0] ) && is_scalar( $args[0] ) ? (string) $args[0] : '';
		$ok  = false;
		foreach ( (array) $row['if_hook_contains'] as $needle ) {
			$needle = (string) $needle;
			if ( '' !== $needle && false !== strpos( $hay, $needle ) ) {
				$ok = true;
				break;
			}
		}
		$checks[] = $ok;
	}
	if ( isset( $row['if_option_empty'] ) ) {
		$opt      = (string) $row['if_option_empty'];
		$val      = function_exists( 'get_option' ) ? get_option( $opt, null ) : null;
		$checks[] = ( null === $val );
	}
	if ( isset( $row['if_query_flag'] ) ) {
		$flag     = (string) $row['if_query_flag'];
		$query    = $args[1] ?? null;
		$checks[] = is_object( $query ) && method_exists( $query, 'get' ) && (bool) $query->get( $flag );
	}

	if ( ! $checks ) {
		return true;
	}
	if ( isset( $row['gate'] ) && 'or' === $row['gate'] ) {
		return in_array( true, $checks, true );
	}
	return ! in_array( false, $checks, true );
}

/**
 * Register a lazy module. Thin wrappers attach immediately.
 *
 * @param string $rel  src-relative path.
 * @param array  $spec routes[], ajax[], ajax_nopriv[], admin_post[], shortcodes[], rest_namespaces[], always_hooks[], hooks[], filters[].
 * @return void
 */
function mankai_portal_lazy_register( $rel, array $spec ) {
	$rel              = mankai_portal_lazy_normalize_rel( $rel );
	$registry         = &mankai_portal_lazy_registry();
	$registry[ $rel ] = $spec;

	foreach ( mankai_portal_lazy_action_map( $spec['ajax'] ?? array(), 'wp_ajax_' ) as $action => $callback ) {
		mankai_portal_lazy_wrap_hook( 'wp_ajax_' . $action, $rel, $callback );
	}
	foreach ( mankai_portal_lazy_action_map( $spec['ajax_nopriv'] ?? array(), 'wp_ajax_nopriv_' ) as $action => $callback ) {
		mankai_portal_lazy_wrap_hook( 'wp_ajax_nopriv_' . $action, $rel, $callback );
	}
	foreach ( mankai_portal_lazy_action_map( $spec['admin_post'] ?? array(), 'admin_post_' ) as $action => $callback ) {
		mankai_portal_lazy_wrap_hook( 'admin_post_' . $action, $rel, $callback );
	}

	foreach ( array_merge( (array) ( $spec['hooks'] ?? array() ), (array) ( $spec['filters'] ?? array() ) ) as $row ) {
		if ( ! is_array( $row ) || empty( $row['hook'] ) ) {
			continue;
		}
		mankai_portal_lazy_wrap_hook(
			(string) $row['hook'],
			$rel,
			isset( $row['callback'] ) ? (string) $row['callback'] : '',
			isset( $row['priority'] ) ? (int) $row['priority'] : 10,
			isset( $row['accepted_args'] ) ? (int) $row['accepted_args'] : 1,
			$row
		);
	}

	foreach ( (array) ( $spec['shortcodes'] ?? array() ) as $tag => $callback ) {
		if ( is_int( $tag ) ) {
			$tag      = (string) $callback;
			$callback = $tag;
		}
		if ( ! function_exists( 'add_shortcode' ) ) {
			continue;
		}
		add_shortcode(
			(string) $tag,
			function () use ( $rel, $callback ) {
				mankai_portal_lazy_require( $rel );
				if ( function_exists( $callback ) ) {
					return call_user_func_array( $callback, func_get_args() );
				}
				return '';
			}
		);
	}

	$rest = (array) ( $spec['rest_namespaces'] ?? array() );
	if ( $rest && function_exists( 'add_action' ) ) {
		add_action(
			'rest_api_init',
			function () use ( $rel ) {
				mankai_portal_lazy_require( $rel );
			},
			1
		);
	}

	foreach ( (array) ( $spec['always_hooks'] ?? array() ) as $hook ) {
		$hook = (string) $hook;
		if ( '' === $hook || ! function_exists( 'add_action' ) ) {
			continue;
		}
		add_action(
			$hook,
			function () use ( $rel ) {
				mankai_portal_lazy_require( $rel );
			},
			0
		);
	}
}

/**
 * Closure wrapper so add_action never points at an unloaded function.
 *
 * @param string $hook          WordPress hook.
 * @param string $rel           src-relative path.
 * @param string $callback      Function in the fat file (empty = require only).
 * @param int    $priority      Hook priority.
 * @param int    $accepted_args Accepted args.
 * @param array  $gates         Optional if_* gates from the spec row.
 * @return void
 */
function mankai_portal_lazy_wrap_hook( $hook, $rel, $callback, $priority = 10, $accepted_args = 1, array $gates = array() ) {
	if ( ! function_exists( 'add_action' ) ) {
		return;
	}
	$fn = function () use ( $rel, $callback, $gates ) {
		$args = func_get_args();
		if ( $gates && ! mankai_portal_lazy_spec_gate_ok( $gates, $args ) ) {
			return isset( $args[0] ) ? $args[0] : null;
		}
		mankai_portal_lazy_require( $rel );
		if ( '' !== $callback && function_exists( $callback ) ) {
			return call_user_func_array( $callback, $args );
		}
		return isset( $args[0] ) ? $args[0] : null;
	};
	if ( ! isset( $GLOBALS['mankai_portal_lazy_wrappers'] ) || ! is_array( $GLOBALS['mankai_portal_lazy_wrappers'] ) ) {
		$GLOBALS['mankai_portal_lazy_wrappers'] = array();
	}
	$GLOBALS['mankai_portal_lazy_wrappers'][] = array(
		'hook'     => $hook,
		'rel'      => $rel,
		'callback' => $callback,
		'fn'       => $fn,
	);
	add_action( $hook, $fn, (int) $priority, (int) $accepted_args );
}

/**
 * Requires a registered (or any) src-relative file. Missing = no-op.
 *
 * @param string $rel Path relative to src/.
 * @return void
 */
function mankai_portal_lazy_require( $rel ) {
	$rel = mankai_portal_lazy_normalize_rel( $rel );
	if ( isset( $GLOBALS['mankai_portal_lazy_required'][ $rel ] ) ) {
		return;
	}
	$spec = mankai_portal_lazy_registry()[ $rel ] ?? array();
	$path = isset( $spec['file'] ) ? (string) $spec['file'] : mankai_portal_lazy_abs_path( $rel ); // An add-on's file names its full path.
	if ( ! is_readable( $path ) ) {
		return;
	}
	if ( ! isset( $GLOBALS['mankai_portal_lazy_required'] ) || ! is_array( $GLOBALS['mankai_portal_lazy_required'] ) ) {
		$GLOBALS['mankai_portal_lazy_required'] = array();
	}
	$GLOBALS['mankai_portal_lazy_required'][ $rel ] = true;
	require_once $path;
}

/**
 * Load every lazy file whose spec.routes contains the base slug or ''.
 *
 * @param string $route_slug Staff route (may contain slashes).
 * @return void
 */
function mankai_portal_lazy_require_for_route( $route_slug ) {
	$route_slug = strtolower( trim( (string) $route_slug, '/' ) );
	$base       = $route_slug;
	$slash      = strpos( $route_slug, '/' );
	if ( false !== $slash ) {
		$base = substr( $route_slug, 0, $slash );
	}

	foreach ( mankai_portal_lazy_registry() as $rel => $spec ) {
		$routes = isset( $spec['routes'] ) && is_array( $spec['routes'] ) ? $spec['routes'] : array();
		if ( in_array( '', $routes, true ) || in_array( $route_slug, $routes, true ) || in_array( $base, $routes, true ) ) {
			mankai_portal_lazy_require( $rel );
		}
	}
}

/**
 * Rollback: require every registered lazy body.
 *
 * @return void
 */
function mankai_portal_lazy_require_all() {
	foreach ( array_keys( mankai_portal_lazy_registry() ) as $rel ) {
		mankai_portal_lazy_require( $rel );
	}
}
