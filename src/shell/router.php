<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/shell-assets-enqueue.php';

if ( ! defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ) {
	define( 'MANKAI_ADMIN_PORTAL_SLUG', 'mkportal' );
}

if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
	require_once __DIR__ . '/staff-url.php';
}
if ( ! function_exists( 'mankai_admin_portal_map_front_request' ) ) {
	require_once __DIR__ . '/staff-redirect.php';
}

require_once __DIR__ . '/appointment-redirects.php';

add_action( 'init', 'mankai_admin_portal_register_rewrite_rules', 5 );

/**
 * Registers rewrite rules for the staff portal slug and its PWA assets.
 *
 * @return void
 */
function mankai_admin_portal_register_rewrite_rules() {
	$slug = MANKAI_ADMIN_PORTAL_SLUG;
	// PWA assets must be registered before the catch-all route below.
	add_rewrite_rule(
		'^' . $slug . '/manifest\.webmanifest$',
		'index.php?mankai_mkportal_pwa_manifest=1',
		'top'
	);
	add_rewrite_rule(
		'^' . $slug . '/sw\.js$',
		'index.php?mankai_mkportal_pwa_sw=1',
		'top'
	);
	add_rewrite_rule(
		'^' . $slug . '/?$',
		'index.php?mankai_admin_portal=1&mankai_admin_route=',
		'top'
	);
	add_rewrite_rule(
		'^' . $slug . '/(.+)/?$',
		'index.php?mankai_admin_portal=1&mankai_admin_route=$matches[1]',
		'top'
	);
}

add_filter( 'query_vars', 'mankai_admin_portal_register_query_vars' );

/**
 * Adds staff portal query variables to the public query var list.
 *
 * @param array $vars Query variables already registered.
 * @return array Query variables including the portal keys.
 */
function mankai_admin_portal_register_query_vars( $vars ) {
	$vars[] = 'mankai_admin_portal';
	$vars[] = 'mankai_admin_route';
	$vars[] = 'mankai_mkportal_pwa_manifest';
	$vars[] = 'mankai_mkportal_pwa_sw';
	// PWA-001: install marker on manifest start_url. Read nowhere on purpose;
	// registered so it is an intentional, documented parameter rather than an
	// unknown query string.
	$vars[] = 'mankai_pwa';
	// Communications hub: avoid WP core / theme use of generic `view` on the front portal.
	$vars[] = 'cp_comm_view';
	$vars[] = 'cp_comm_full';
	return $vars;
}

/**
 * When rewrite rules are stale or not flushed, /mkportal may not set mankai_admin_portal.
 * Parse the request path and return the route segment (empty string = dashboard), or null if not /mkportal.
 *
 * @param string $request_uri Full REQUEST_URI (path + query).
 * @return string|null
 */
function mankai_admin_portal_detect_route_from_request_uri( $request_uri ) {
	$slug = MANKAI_ADMIN_PORTAL_SLUG;
	$path = wp_parse_url( $request_uri, PHP_URL_PATH );
	if ( ! is_string( $path ) || '' === $path ) {
		$path = '/';
	}
	$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home_path = is_string( $home_path ) ? $home_path : '/';
	$home_path = '/' . trim( $home_path, '/' );
	if ( '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
		$path = substr( $path, strlen( $home_path ) );
		if ( '' === $path ) {
			$path = '/';
		}
	}
	$path   = '/' . trim( $path, '/' );
	$prefix = '/' . $slug;
	if ( $path === $prefix ) {
		return '';
	}
	if ( 0 === strpos( $path, $prefix . '/' ) ) {
		$rest = trim( substr( $path, strlen( $prefix ) ), '/' );
		// Let dedicated rewrite rules handle PWA assets if this fallback runs first.
		if ( 'manifest.webmanifest' === $rest || preg_match( '/^sw\.js$/', $rest ) ) {
			return null;
		}
		return $rest;
	}
	return null;
}

/**
 * Fallback when rewrites did not populate mankai_admin_portal (stale rules, some nginx configs).
 *
 * @param WP $wp WordPress environment instance.
 */
function mankai_admin_portal_parse_request_fallback( $wp ) {
	if ( ! is_object( $wp ) || ! isset( $wp->query_vars ) ) {
		return;
	}
	if ( ! empty( $wp->query_vars['mankai_admin_portal'] ) ) {
		return;
	}
	$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed for the path and query; every redirect goes through wp_safe_redirect(). esc_url_raw() would hand routing to third-party clean_url filters.
	$route = mankai_admin_portal_detect_route_from_request_uri( $uri );
	if ( null === $route ) {
		return;
	}
	$wp->query_vars['mankai_admin_portal'] = '1';
	$wp->query_vars['mankai_admin_route']  = $route;
}

add_action( 'parse_request', 'mankai_admin_portal_parse_request_fallback', 1, 1 );

/**
 * Returns the staff route map of slugs to page callbacks and titles.
 *
 * @return array Route slug to callback and title, after the route map filter.
 */
function mankai_admin_portal_get_route_map() {
	// Historical photographer filter arg: Sessions module (not portal_mode).
	$is_photographer = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	$routes = array(
		''                        => array(
			'callback' => 'mankai_portal_enhanced_admin_dispatch',
			'title'    => 'Overview',
		),
		'sessions'                => array(
			'callback' => 'mankai_portal_admin_sessions_page',
			'title'    => 'Sessions',
		),
		'session-types'           => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Session types',
		),
		// Children of the Session Types nav group - same shape as the Session
		// groups (offerings) Categories / Archives pair.
		'session-type-categories' => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Session type categories',
		),
		'session-type-archive'    => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Session type archive',
		),
		'galleries'               => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Client Galleries',
		),
		'print-orders'            => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Print Shop',
		),
		'print-products'          => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Print products',
		),
		'print-products-edit'     => array(
			'callback' => 'mankai_admin_portal_print_products_edit_page',
			'title'    => 'Edit print shop',
		),
		'calendar'                => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Calendar',
		),
		'appointment-types'       => array(
			'callback' => 'mankai_portal_admin_appointment_types_page',
			'title'    => 'Appointment types',
		),
		'invoices'                => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Invoices',
		),
		// No 'bookkeeping' route: its CSV exports load from bootstrap.php. The
		// deleted features/bookkeeping/analytics.php stays gone; no cp_portal_admin_bookkeeping_* helper from it
		// may be called (audit A6-01: one silently zeroed report income behind function_exists()).
		'expenses'                => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Expense records',
		),
		'payment-records'         => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Payment records',
		),
		'billing-status'          => array(
			'callback' => 'mankai_portal_admin_billing_status_page',
			'title'    => 'Billing status',
		),
		'forms'                   => array(
			'callback' => 'mankai_portal_admin_forms_page',
			'title'    => 'Forms',
		),
		'doc-templates'           => array(
			'callback' => 'mankai_portal_admin_document_templates_page',
			'title'    => 'Documents',
		),
		'workflows'               => array(
			'callback' => 'mankai_portal_admin_workflows_page',
			'title'    => 'Workflows',
		),
		'users'                   => array(
			'callback' => 'mankai_admin_portal_users_page',
			'title'    => 'Clients',
		),
		'quotes'                  => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Quotes',
		),
		'leads'                   => array(
			'callback' => 'mankai_admin_portal_leads_redirect',
			'title'    => 'Leads',
		),
		'coupons'                 => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Coupons',
		),
		'gift-cards'              => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Gift cards',
		),
		'conversations'           => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Messages',
		),
		// Hyphenated on purpose: the resolver splits on '/', so conversations/archive
		// would resolve to the Messages page instead of this one.
		'conversations-archive'   => array(
			'callback' => 'mankai_conv_staff_archive_page',
			'title'    => 'Archived chats',
		),
		// Retired Inbox address, kept for old links: it redirects to Messages (see staff-redirect-routes.php).
		'communications'          => array(
			'callback' => 'mankai_conv_staff_communications_redirect',
			'title'    => 'Messages',
			'redirect' => true,
		),
		'quick-emails'            => array(
			'callback' => 'mankai_app_retired_page',
			'title'    => 'Quick responses',
		),
		'comm-settings'           => array(
			'callback' => 'mankai_comm_admin_settings_page',
			'title'    => 'Comm Settings',
		),
		'settings'                => array(
			'callback' => 'mankai_admin_portal_settings_page',
			'title'    => 'Settings',
		),
		'system-health'           => array(
			'callback' => 'mankai_portal_admin_system_health_page',
			'title'    => 'System Health',
		),
		'account-settings'        => array(
			'callback' => 'mankai_portal_admin_account_settings_page',
			'title'    => 'Account',
		),
		'email-customizer'        => array(
			'callback' => 'mankai_admin_portal_email_customizer_page',
			'title'    => 'Email Customizer',
		),
		'studio-storage'          => array(
			'callback' => 'mankai_admin_portal_studio_storage_page',
			'title'    => 'Studio Storage',
		),
	);

	/**
	 * Allow themes/plugins to register additional MkPortal routes (e.g. Mankai Photography Website hub).
	 *
	 * @param array $routes          Route slug => [ 'callback' => callable, 'title' => string, 'redirect' => true for a retired route that only redirects ].
	 * @param bool  $is_photographer Historical photographer arg: Sessions module is on.
	 */
	return apply_filters( 'mankai_admin_portal_route_map', $routes, $is_photographer );
}

/**
 * Sidebar / mobile nav active key: use top-level route for nested paths (e.g. invoice detail).
 *
 * @param string $route_slug Full path from rewrite, e.g. invoices/account/5.
 * @return string Route string for mankai_admin_portal_wrap (may contain slashes, e.g. licensing/settings).
 */
function mankai_admin_portal_base_nav_route_from_slug( $route_slug ) {
	$route_slug = trim( (string) $route_slug, '/' );
	if ( '' === $route_slug ) {
		return '';
	}
	$parts = array_values( array_filter( array_map( 'trim', explode( '/', strtolower( $route_slug ) ) ) ) );
	$base  = $parts[0] ?? '';
	if ( 'invoices' === $base && count( $parts ) > 1 ) {
		return 'invoices';
	}
	/* Settings tab path aliases share nav + panel chrome with Settings. */
	if ( 'settings' === $base && count( $parts ) > 1 ) {
		return 'settings';
	}

	/*
	Thread paths (conversations/{id}) are the Messages workspace: same nav
		highlight and the same no-page-chrome shell as the list view.
	*/
	if ( 'conversations' === $base && count( $parts ) > 1 ) {
		return 'conversations';
	}
	/* Theme wp-admin embed (e.g. CPT lists) shares nav highlight with Website hub. */
	if ( 'theme-wp-admin' === $base ) {
		return 'website';
	}
	return $route_slug;
}

/**
 * Resolves a route slug to its definition from the route map.
 *
 * @param string $route_slug Route path, with or without nested segments.
 * @return array|null Route definition, or null when the slug is not mapped.
 */
function mankai_admin_portal_resolve_route( $route_slug ) {
	$route_slug = trim( strtolower( (string) $route_slug ), '/' );

	$parts = explode( '/', $route_slug );
	$base  = $parts[0] ?? '';

	$map = mankai_admin_portal_get_route_map();

	if ( isset( $map[ $base ] ) ) {
		return $map[ $base ];
	}

	if ( isset( $map[ $route_slug ] ) ) {
		return $map[ $route_slug ];
	}

	return null;
}

/**
 * Staff leftover HTML must not be cached before the 301 (CDN / full-page cache).
 */
function mankai_admin_portal_send_nocache_for_staff_ui() {
	if ( ! get_query_var( 'mankai_admin_portal' ) ) {
		return;
	}
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( headers_sent() ) {
		return;
	}
	nocache_headers();
	header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
	header( 'Vary: Cookie' );
}

add_action( 'template_redirect', 'mankai_admin_portal_send_nocache_for_staff_ui', -4 );

add_action( 'template_redirect', 'mankai_admin_portal_maybe_301_front_host', -2 );

add_action( 'template_redirect', 'mankai_admin_portal_template_redirect', -1 );

/**
 * 301/307 the front staff host to page=mankai (V6: same detection as today).
 *
 * Leftover HTML 301s here first. Unauthenticated still 301s to the admin
 * URL so login redirect_to is admin (R12). PWA assets are skipped.
 *
 * @return void
 */
function mankai_admin_portal_maybe_301_front_host() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	$script = '';
	if ( isset( $_SERVER['SCRIPT_FILENAME'] ) ) {
		$script = basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) );
	} elseif ( isset( $_SERVER['SCRIPT_NAME'] ) ) {
		$script = basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) );
	}
	if ( in_array( $script, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		return;
	}
	if ( isset( $_GET['page'] ) && 'mankai' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( function_exists( 'get_query_var' ) && ( get_query_var( 'mankai_mkportal_pwa_manifest' ) || get_query_var( 'mankai_mkportal_pwa_sw' ) ) ) {
		return;
	}

	$uri      = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed for the path and query; every redirect goes through wp_safe_redirect(). esc_url_raw() would hand routing to third-party clean_url filters.
	$detected = function_exists( 'mankai_admin_portal_detect_route_from_request_uri' )
		? mankai_admin_portal_detect_route_from_request_uri( $uri )
		: null;
	$qv       = function_exists( 'get_query_var' ) ? get_query_var( 'mankai_admin_portal' ) : '';
	if ( null === $detected && empty( $qv ) ) {
		return;
	}

	$method     = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	$mapped     = null;

	if ( null !== $detected ) {
		$mapped = mankai_admin_portal_map_front_request( $uri, $method, $home, $admin_base );
	} else {
		$route = function_exists( 'get_query_var' ) ? (string) get_query_var( 'mankai_admin_route', '' ) : '';
		if ( function_exists( 'mankai_admin_portal_is_front_pwa_asset_route' ) && mankai_admin_portal_is_front_pwa_asset_route( $route ) ) {
			return;
		}
		$args   = isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args   = mankai_admin_portal_strip_front_redirect_args( $args );
		$route  = mankai_admin_portal_apply_retired_front_route( $route );
		$mapped = array(
			'url'    => mankai_admin_portal_build_url( 'admin', $home, $admin_base, $route, $args ),
			'status' => mankai_admin_portal_redirect_status_for_method( $method ),
		);
	}

	if ( ! is_array( $mapped ) || empty( $mapped['url'] ) ) {
		return;
	}

	wp_safe_redirect( $mapped['url'], (int) $mapped['status'] );
	exit;
}

/**
 * Module dimmer required to view a staff mkportal route.
 *
 * Empty string = not gated by a photography module. Client portal routing
 * is unchanged (this helper is staff-router only).
 *
 * @param string $route_base First path segment (sessions, print-orders, …).
 * @return string sessions|galleries|print|''
 */
function mankai_admin_portal_staff_route_required_module( $route_base ) {
	$route_base = sanitize_key( (string) $route_base );
	if ( in_array( $route_base, array( 'sessions', 'session-types', 'session-type-categories', 'session-type-archive' ), true ) ) {
		return 'sessions';
	}
	if ( 'galleries' === $route_base ) {
		return 'galleries';
	}
	if ( 0 === strpos( $route_base, 'print-' ) ) {
		return 'print';
	}
	return '';
}

/**
 * Whether a staff mkportal URL should redirect because its module is off.
 *
 * Follows module dimmers only — not photographer XOR or hybrid entitlement.
 *
 * @param string $route_base First path segment.
 * @return bool
 */
function mankai_admin_portal_staff_route_blocked_by_module( $route_base ) {
	$route_base = sanitize_key( (string) $route_base );
	$mod        = mankai_admin_portal_staff_route_required_module( $route_base );
	if ( '' === $mod ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) ) {
		return false;
	}
	return ! mankai_portal_module_enabled( $mod );
}

/**
 * Retired aliases, module dimmers, settings-tab inject, leads. May redirect and exit.
 *
 * Runs from admin_init when page=mankai (S20). Leftover front HTML 301s first.
 *
 * @param string $route_slug Raw route slug.
 * @return void
 */
function mankai_admin_portal_maybe_redirect_staff_route( $route_slug ) {
	$route_slug = (string) $route_slug;
	$route_base = '' === $route_slug ? '' : strtolower( trim( (string) explode( '/', $route_slug )[0], '/' ) );

	if ( function_exists( 'mankai_portal_legacy_action_request_redirect' ) ) {
		$ai_redir = mankai_portal_legacy_action_request_redirect(
			array(
				'route' => $route_base,
				'page'  => isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'get'   => isset( $_GET ) && is_array( $_GET ) ? $_GET : array(), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
		if ( is_string( $ai_redir ) && '' !== $ai_redir ) {
			wp_safe_redirect( $ai_redir );
			exit;
		}
	}

	if ( 'website-testimonial-incentives' === $route_base && function_exists( 'mankai_website_testimonial_incentives_url' ) ) {
		$tm_inc_args = array();
		if ( isset( $_GET['mk_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tm_inc_args['mk_saved'] = sanitize_text_field( wp_unslash( $_GET['mk_saved'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		wp_safe_redirect( mankai_website_testimonial_incentives_url( $tm_inc_args ) );
		exit;
	}

	if ( 'comm-settings' === $route_base && function_exists( 'mankai_admin_portal_get_comm_settings_redirect_url' ) ) {
		$comm_redir = mankai_admin_portal_get_comm_settings_redirect_url();
		if ( '' !== $comm_redir ) {
			wp_safe_redirect( $comm_redir );
			exit;
		}
	}

	if ( 'settings' === $route_base && function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		$settings_parts = array_values( array_filter( array_map( 'trim', explode( '/', strtolower( $route_slug ) ) ) ) );
		$path_tab       = isset( $settings_parts[1] ) ? sanitize_key( (string) $settings_parts[1] ) : '';
		$known_tabs     = function_exists( 'mankai_admin_portal_settings_known_tab_slugs' )
			? mankai_admin_portal_settings_known_tab_slugs()
			: array();
		$query_tab      = isset( $_GET['cps_tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['cps_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		/* Parent-only tabs (Communications) forward to their landing child. */
		$alias = function_exists( 'mankai_admin_portal_resolve_settings_tab_alias' )
			? 'mankai_admin_portal_resolve_settings_tab_alias'
			: null;

		if ( '' !== $query_tab && ( empty( $known_tabs ) || in_array( $query_tab, $known_tabs, true ) ) ) {
			$redir_args = array();
			$carry_keys = function_exists( 'mankai_admin_portal_settings_redirect_carry_keys' ) ? mankai_admin_portal_settings_redirect_carry_keys() : array();
			foreach ( $carry_keys as $key ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$redir_args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
			}
			if ( $alias ) {
				$query_tab = call_user_func( $alias, $query_tab );
			}
			wp_safe_redirect( mankai_admin_portal_get_settings_tab_url( $query_tab, $redir_args ) );
			exit;
		}

		if ( '' !== $path_tab ) {
			if ( ! empty( $known_tabs ) && ! in_array( $path_tab, $known_tabs, true ) ) {
				wp_safe_redirect( mankai_admin_portal_url( 'settings' ) );
				exit;
			}
			$alias_tab = $alias ? call_user_func( $alias, $path_tab ) : $path_tab;
			if ( $alias_tab !== $path_tab ) {
				$alias_args = array();
				$carry_keys = function_exists( 'mankai_admin_portal_settings_redirect_carry_keys' ) ? mankai_admin_portal_settings_redirect_carry_keys() : array();
				foreach ( $carry_keys as $key ) {
					if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$alias_args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					}
				}
				wp_safe_redirect( mankai_admin_portal_get_settings_tab_url( $alias_tab, $alias_args ) );
				exit;
			}
			$_GET['cps_tab']     = $path_tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$_REQUEST['cps_tab'] = $path_tab;
		}
	}

	if ( function_exists( 'mankai_admin_portal_maybe_redirect_appointment_staff_route' ) ) {
		mankai_admin_portal_maybe_redirect_appointment_staff_route( $route_base );
	}

	if ( in_array( $route_base, array( 'assets', 'filebase' ), true ) ) {
		$fb_args = function_exists( 'mankai_filebase_redirect_args_from_request' )
			? mankai_filebase_redirect_args_from_request()
			: array();
		$fb_url  = function_exists( 'mankai_filebase_url' )
			? mankai_filebase_url( $fb_args )
			: admin_url( 'upload.php' );
		wp_safe_redirect( $fb_url );
		exit;
	}

	if ( '' !== $route_base && function_exists( 'mankai_admin_portal_staff_route_blocked_by_module' ) && mankai_admin_portal_staff_route_blocked_by_module( $route_base ) ) {
		wp_safe_redirect( mankai_admin_portal_url( 'quotes' ) );
		exit;
	}

	if ( 'leads' === $route_slug ) {
		$args = array( 'cp_type' => 'lead' );
		if ( ! empty( $_GET['cp_view_lead'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['cp_view_lead'] = absint( $_GET['cp_view_lead'] );
		}
		if ( ! empty( $_GET['cp_edit_appointment'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['cp_edit_appointment'] = absint( $_GET['cp_edit_appointment'] );
		}
		if ( ! empty( $_GET['cp_convert_lead'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['cp_convert_lead'] = absint( $_GET['cp_convert_lead'] );
		}
		if ( ! empty( $_GET['cp_delete_lead'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['cp_delete_lead'] = absint( $_GET['cp_delete_lead'] );
		}
		if ( ! empty( $_GET['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['_wpnonce'] = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
		}
		wp_safe_redirect( mankai_admin_portal_url( 'users', $args ) );
		exit;
	}
}

/**
 * Leftover front HTML is 301-only. Never print a CRM document here (S5).
 * Kill-switch PWA files stay on the leftover path (Phase 19).
 *
 * @return void
 */
function mankai_admin_portal_template_redirect() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	if ( function_exists( 'get_query_var' ) && ( get_query_var( 'mankai_mkportal_pwa_manifest' ) || get_query_var( 'mankai_mkportal_pwa_sw' ) ) ) {
		return;
	}

	$uri      = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed for the path and query; every redirect goes through wp_safe_redirect(). esc_url_raw() would hand routing to third-party clean_url filters.
	$detected = function_exists( 'mankai_admin_portal_detect_route_from_request_uri' )
		? mankai_admin_portal_detect_route_from_request_uri( $uri )
		: null;
	$qv       = function_exists( 'get_query_var' ) ? get_query_var( 'mankai_admin_portal' ) : '';
	$route_qv = function_exists( 'get_query_var' ) ? (string) get_query_var( 'mankai_admin_route', '' ) : '';
	if ( function_exists( 'mankai_admin_portal_is_front_pwa_asset_route' ) && mankai_admin_portal_is_front_pwa_asset_route( $route_qv ) ) {
		return;
	}
	if ( null === $detected && empty( $qv ) ) {
		return;
	}

	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	$dest       = $admin_base;
	$status     = 301;
	if ( function_exists( 'mankai_admin_portal_map_front_request' ) ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		$mapped = mankai_admin_portal_map_front_request( $uri, $method, $home, $admin_base );
		if ( is_array( $mapped ) && ! empty( $mapped['url'] ) ) {
			$dest   = $mapped['url'];
			$status = (int) $mapped['status'];
		} elseif ( function_exists( 'mankai_admin_portal_url' ) ) {
			$dest = mankai_admin_portal_url();
		}
	} elseif ( function_exists( 'mankai_admin_portal_url' ) ) {
		$dest = mankai_admin_portal_url();
	}

	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( $dest ) );
		exit;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	wp_safe_redirect( $dest, $status );
	exit;
}

/**
 * Early GET/POST actions for page=mankai only (S20). Never spoof GET page (S26).
 *
 * @return void
 */
function mankai_admin_portal_handle_early_actions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}

	if ( ! empty( $_GET['cp_delete_session'] ) && ! empty( $_GET['_wpnonce'] ) ) {
		$del_id = absint( $_GET['cp_delete_session'] );
		if ( $del_id > 0
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_delete_session_' . $del_id )
			&& defined( 'MANKAI_PORTAL_SESSION_CPT' )
			&& MANKAI_PORTAL_SESSION_CPT === get_post_type( $del_id )
		) {
			wp_safe_redirect( mankai_portal_session_trash_for_staff( $del_id ) );
			exit;
		}
	}

	if ( function_exists( 'mankai_portal_admin_handle_lead_early_actions' ) ) {
		mankai_portal_admin_handle_lead_early_actions();
	}

	if ( isset( $_POST['cp_save_user_preferences'] ) ) {
		check_admin_referer( 'mankai_user_prefs', 'cp_user_prefs_nonce' );
		$uid   = absint( wp_unslash( $_POST['cp_user_id'] ?? 0 ) );
		$prefs = sanitize_textarea_field( wp_unslash( $_POST['mankai_user_preferences'] ?? '' ) );
		if ( $uid > 0 ) {
			update_user_meta( $uid, 'mankai_user_preferences', $prefs );
		}
		wp_safe_redirect(
			mankai_admin_portal_url(
				'users',
				array(
					'cp_user_id' => $uid,
					'saved'      => '1',
				)
			)
		);
		exit;
	}
}

/**
 * Friendly in-shell error card for a single route renderer that threw.
 *
 * The portal shell (sidebar/header/nav) still renders around this; only the
 * failed page body is replaced. The full error is always logged (even in debug)
 * with a short reference id the user can quote to support.
 *
 * @param string     $route_slug Active route slug (for the log line).
 * @param \Throwable $e          The caught throwable.
 * @return string HTML for the content area.
 */
function mankai_admin_portal_render_error_card( $route_slug, $e ) {
	$ref = strtoupper( substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 ) );

	// Always log - never swallow silently, including in debug mode.
	mankai_log(
		sprintf(
			'Mankai CRM: portal renderer error [%s] route=%s message=%s file=%s:%d',
			$ref,
			(string) $route_slug,
			$e->getMessage(),
			$e->getFile(),
			(int) $e->getLine()
		)
	);
	mankai_log( 'Mankai CRM: portal renderer error [' . $ref . '] trace: ' . $e->getTraceAsString() );

	$dash_url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '' ) : home_url( '/' );

	$html  = '<div class="cp-admin-wrap cp-ap-render-error">';
	$html .= '<div class="cp-admin-card">';
	$html .= '<div class="notice notice-error cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--error" role="alert">';
	$html .= '<p><strong>' . esc_html__( 'This screen hit an error.', 'mankai-crm' ) . '</strong></p>';
	$html .= '<p>' . esc_html__( 'The rest of your portal is working normally. Try reloading this page - if it keeps happening, share the reference below with support.', 'mankai-crm' ) . '</p>';
	$html .= '<p class="description">' . esc_html__( 'Reference:', 'mankai-crm' ) . ' <code>' . esc_html( $ref ) . '</code></p>';
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$html .= '<pre class="cp-ap-render-error__debug" style="white-space:pre-wrap;overflow:auto;max-height:240px;margin-top:8px;padding:10px;border-radius:8px;background:rgba(15,23,42,0.06);font-size:12px;">'
			. esc_html( $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() )
			. '</pre>';
	}
	$html .= '</div>';
	$html .= '<p style="margin-top:12px;"><a class="crm-btn crm-btn--primary" href="' . esc_url( $dash_url ) . '">' . esc_html__( 'Go to dashboard', 'mankai-crm' ) . '</a></p>';
	$html .= '</div>'; // .cp-admin-card
	$html .= '</div>'; // .cp-ap-render-error

	return $html;
}

/**
 * Every staff page's scripts and styles (mankai_admin_portal_admin_enqueue_scripts() calls this on page=mankai):
 * the stylesheet cascade, the loader, the phone surface's assets, the shell's scripts and popups, MiniBrain,
 * the command palette and the TipTap editor, then the asset safe-mode guard. The groups are in
 * shell-assets-enqueue.php.
 *
 * @param string               $route_slug Route slug (may contain slashes).
 * @param array<string, mixed> $ctx        Surface flags: is_mobile_surface, mobile_renderer, mobile_interstitial.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_assets( $route_slug, $ctx = array() ) {
	$is_mobile_surface   = ! empty( $ctx['is_mobile_surface'] );
	$mobile_renderer     = $ctx['mobile_renderer'] ?? null;
	$mobile_interstitial = ! empty( $ctx['mobile_interstitial'] );
	$version             = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';

	mankai_admin_portal_enqueue_shell_styles( $route_slug, $version, $is_mobile_surface );

	if ( function_exists( 'mankai_portal_enqueue_mankai_loader' ) ) {
		mankai_portal_enqueue_mankai_loader();
	}

	if ( $is_mobile_surface && ( $mobile_renderer || $mobile_interstitial ) ) {
		mankai_admin_portal_enqueue_shell_mobile_assets();
	}

	mankai_admin_portal_enqueue_shell_panel_scripts( $version );
	mankai_admin_portal_enqueue_shell_nav_styles( $version );
	mankai_admin_portal_enqueue_shell_admin_script( $version );

	// A11Y-001: shared staff accessibility layer (skip link, focus-visible
	// tokens, inert affordance) + overlay focus manager. Loads on BOTH
	// surfaces and must come last in the cascade to win over legacy resets.
	if ( function_exists( 'mankai_portal_enqueue_staff_a11y_layer' ) ) {
		mankai_portal_enqueue_staff_a11y_layer( $version );
	}

	mankai_admin_portal_enqueue_shell_popup_assets( $version );
	mankai_admin_portal_enqueue_shell_minibrain_assets( $version, $is_mobile_surface );

	if ( function_exists( 'mankai_portal_enqueue_nav_back_script' ) ) {
		mankai_portal_enqueue_nav_back_script();
	}

	mankai_admin_portal_enqueue_shell_command_palette( $version, $is_mobile_surface );

	// Document template editor runs inside this frontend shell; enqueue TipTap before wp_head().
	if ( function_exists( 'mankai_portal_doc_templates_enqueue_tiptap_for_portal_shell' ) ) {
		mankai_portal_doc_templates_enqueue_tiptap_for_portal_shell( $route_slug );
	}

	/*
	 * ── Asset safe-mode guard (launch hardening) ─────────────────────────────────
	 * Backstop for the failure mode where a bulk dequeue / stripper drops the core
	 * admin stylesheet bundle, leaving the portal a wall of unstyled links. Runs
	 * cheaply, immediately before wp_head(), on the admin shell render path only.
	 *
	 * Staff isolation on page=mankai is admin_enqueue (foreign-plugin dequeue).
	 * This is a seatbelt: if any critical handle is missing at this point, re-enqueue it
	 * under a distinct `-safe` handle whose only dependency is dashicons (so
	 * wp_print_styles cannot drop it via an unmet/stripped dependency), and emit a
	 * minimal inline layout fallback so the shell stays usable even if all external
	 * CSS fails.
	 */
	$mankai_asset_safe_mode = mankai_admin_portal_enqueue_shell_safe_mode_styles( $version );

	$mankai_safe_flag_prev = get_option( 'mankai_portal_asset_safe_mode_last', '' );
	if ( $mankai_asset_safe_mode ) {
		$GLOBALS['mankai_portal_asset_safe_mode'] = true;
		// Record so System Health can report "safe-mode triggered on last render".
		// Only write on transition (clean → safe) to avoid a DB write every render.
		if ( '' === (string) $mankai_safe_flag_prev ) {
			update_option( 'mankai_portal_asset_safe_mode_last', (string) time(), true );
		}
		// Minimal layout seatbelt - a handful of rules, not a theme.
		$mankai_safe_css = "body.cp-admin-portal{font-family:'Montserrat',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0f172a;background:#f1f4f6;}"
			. 'body.cp-admin-portal .cp-admin-portal-body{display:flex;min-height:100vh;align-items:stretch;}'
			. 'body.cp-admin-portal .cp-admin-portal-sidebar{width:260px;flex:0 0 260px;background:#0f172a;color:#f8fafc;}'
			. 'body.cp-admin-portal .cp-admin-portal-content{flex:1 1 auto;min-width:0;padding:24px;background:#f1f4f6;box-sizing:border-box;}'
			. 'body.cp-admin-portal a{color:#2563eb;}'
			. 'body.cp-admin-portal .cp-admin-card,body.cp-admin-portal .crm-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:16px;margin-bottom:16px;}'
			. 'body.cp-admin-portal h1,body.cp-admin-portal h2,body.cp-admin-portal h3{color:#0f172a;}';
		echo mankai_portal_inline_style_markup( 'mankai-portal-asset-safe-mode-css', $mankai_safe_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the style element WordPress builds from the fixed CSS above.
	} elseif ( '' !== (string) $mankai_safe_flag_prev ) {
		// Last render is clean again - clear the stale flag so System Health is accurate.
		delete_option( 'mankai_portal_asset_safe_mode_last' );
	}
}

/**
 * Inserts a hidden staff referer field into admin-post forms.
 *
 * @param string $html HTML that may contain forms.
 * @return string HTML with the hidden field added to matching forms.
 */
function mankai_admin_portal_inject_form_referer( $html ) {
	$hidden = '<input type="hidden" name="_cp_admin_portal_referer" value="1" />';
	$html   = preg_replace(
		'/(<form\b[^>]*action=["\'][^"\']*admin-post\.php[^"\']*["\'][^>]*>)/i',
		'$1' . $hidden,
		$html
	);
	return $html;
}

add_action( 'init', 'mankai_admin_portal_maybe_flush_rules', 99 );

/**
 * Flushes rewrite rules when the stored flush version is out of date.
 *
 * @return void
 */
function mankai_admin_portal_maybe_flush_rules() {
	// Keep leftover slug rules flushed so a same-slug Page does not win the 301
	// path or leftover PWA kill-switch assets. Do not delete that Page.
	$expected = 'v6_pwa_' . MANKAI_ADMIN_PORTAL_SLUG;
	$flushed  = get_option( 'mankai_admin_portal_rules_flushed', '' );

	if ( $flushed !== $expected ) {
		flush_rewrite_rules( false );
		update_option( 'mankai_admin_portal_rules_flushed', $expected, false );
	}
}

/**
 * Whether to show the plain-permalink notice (client/public need pretty permalinks).
 */
function mankai_admin_portal_plain_permalink_notice_should_display() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return false;
	}
	if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
		return false;
	}
	return true;
}

/**
 * Inner HTML (one paragraph + Permalinks link) for plain-permalink notices.
 *
 * @return string
 */
function mankai_admin_portal_plain_permalink_notice_inner_html() {
	$perm  = esc_url( admin_url( 'options-permalink.php' ) );
	$html  = '<p>';
	$html .= esc_html__( 'Client and public routes (/account/) need pretty permalinks. Staff uses admin.php and does not.', 'mankai-crm' ) . ' ';
	$html .= '<a href="' . $perm . '">' . esc_html__( 'Open Permalinks settings', 'mankai-crm' ) . '</a> ';
	$html .= esc_html__( 'Choose “Post name” (or any option other than Plain), then click Save. Do not switch to Plain.', 'mankai-crm' );
	$html .= '</p>';
	return $html;
}

/**
 * Blocking alert for top of staff content (shell hides generic .notice unless .cp-portal-notice).
 *
 * @return string HTML or empty.
 */
function mankai_admin_portal_plain_permalink_mkportal_alert_html() {
	if ( ! mankai_admin_portal_plain_permalink_notice_should_display() ) {
		return '';
	}
	return '<div class="notice notice-error inline cp-portal-notice cp-ap-plain-permalink-notice" role="alert">' . mankai_admin_portal_plain_permalink_notice_inner_html() . '</div>';
}

/**
 * Single, dismissible "needs attention" banner for the top of the portal.
 *
 * Driven by the cheap, transient-cached mankai_portal_health_quick_check() - only a
 * CRITICAL (fail) result surfaces it, only to manage-capable users, and it never
 * appears when the quick subset is healthy. Reuses REF-NOTICE chrome (no new CSS).
 *
 * @return string HTML or empty string.
 */
function mankai_portal_health_attention_notice_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_health_quick_check' ) ) {
		return '';
	}

	$quick = mankai_portal_health_quick_check();
	if ( empty( $quick['fail'] ) ) {
		return '';
	}

	$health_url = mankai_admin_portal_url( 'system-health' );

	$html  = '<div class="notice notice-error inline is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--error cp-ap-health-attention-notice" role="alert">';
	$html .= '<p><strong>' . esc_html__( 'Mankai needs attention', 'mankai-crm' ) . '</strong> - ';
	$html .= esc_html__( 'one or more critical checks failed.', 'mankai-crm' ) . ' ';
	$html .= '<a href="' . esc_url( $health_url ) . '">' . esc_html__( 'Open System Health', 'mankai-crm' ) . '</a></p>';
	$html .= '</div>';

	return $html;
}

add_action( 'admin_notices', 'mankai_admin_portal_plain_permalink_notice' );
/**
 * Prints the plain-permalink error notice on wp-admin screens.
 *
 * @return void
 */
function mankai_admin_portal_plain_permalink_notice() {
	if ( ! mankai_admin_portal_plain_permalink_notice_should_display() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner HTML built with esc_* in mankai_admin_portal_plain_permalink_notice_inner_html().
	echo '<div class="notice notice-error cp-ap-plain-permalink-notice" role="alert">' . mankai_admin_portal_plain_permalink_notice_inner_html() . '</div>';
}

add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_plain_permalink_notice_admin_css', 100001 );
/**
 * Queues the stylesheet that keeps the plain-permalink notice readable in wp-admin.
 *
 * @return void
 */
function mankai_admin_portal_plain_permalink_notice_admin_css() {
	if ( ! mankai_admin_portal_plain_permalink_notice_should_display() ) {
		return;
	}
	// The staff sheets are not loaded on most wp-admin screens; keep blocking notice readable (§4.9). Late, so it prints after the other sheets.
	wp_enqueue_style( 'mankai-plain-permalink-notice', trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/shell/plain-permalink-notice.css', array(), mankai_portal_get_asset_version( 'assets/css/shell/plain-permalink-notice.css' ) );
}

add_filter( 'wp_redirect', 'mankai_admin_portal_filter_redirect', 10, 1 );

add_action( 'admin_init', 'mankai_admin_portal_maybe_302_leftover_ledger_slug', 1 );

/**
 * GET leftover ledger slugs → page=mankai (Phase 11). POST is ignored (P13).
 *
 * @return void
 */
function mankai_admin_portal_maybe_302_leftover_ledger_slug() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( function_exists( 'is_admin' ) && ! is_admin() ) {
		return;
	}
	$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
	if ( in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		return;
	}
	if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_map_leftover_admin_get' ) ) {
		return;
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	$page   = sanitize_key( (string) wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( function_exists( 'mankai_portal_freemius_keep_admin_page' ) && mankai_portal_freemius_keep_admin_page( $page ) ) {
		return;
	}
	$get        = isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	$map        = function_exists( 'mankai_admin_portal_get_slug_route_map' )
		? mankai_admin_portal_get_slug_route_map()
		: null;
	$url        = mankai_admin_portal_map_leftover_admin_get( $method, $page, $get, $home, $admin_base, $map );
	if ( ! is_string( $url ) || '' === $url ) {
		return;
	}
	if ( function_exists( 'headers_sent' ) && headers_sent() ) {
		return;
	}

	wp_safe_redirect( $url, 302 );
	exit;
}

/**
 * Checks whether the current redirect started from the staff portal.
 *
 * @return bool True when the referer or posted flag marks a staff origin.
 */
function mankai_admin_portal_redirect_is_from_staff() {
	$referer = function_exists( 'wp_get_referer' ) ? (string) wp_get_referer() : '';
	$slug    = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
	if ( '' !== $referer && false !== strpos( $referer, '/' . $slug . '/' ) ) {
		return true;
	}
	if ( '' !== $referer && false !== strpos( $referer, 'page=mankai' ) ) {
		return true;
	}
	if ( ! empty( $_POST['_cp_admin_portal_referer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return true;
	}
	return false;
}

/**
 * Rewrites a redirect URL when the staff portal request is active.
 *
 * @param string $location Redirect URL.
 * @return string Redirect URL, rewritten for the portal when the origin is staff.
 */
function mankai_admin_portal_filter_redirect( $location ) {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return $location;
	}
	if ( function_exists( 'mankai_portal_freemius_url_page_slug' )
		&& function_exists( 'mankai_portal_freemius_keep_admin_page' )
		&& mankai_portal_freemius_keep_admin_page( mankai_portal_freemius_url_page_slug( $location ) ) ) {
		return $location;
	}
	if ( ! function_exists( 'mankai_admin_portal_invert_redirect_location' ) ) {
		return $location;
	}
	$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
	$admin_base = function_exists( 'admin_url' ) ? (string) admin_url( 'admin.php?page=mankai' ) : 'admin.php?page=mankai';
	$slug       = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
	return mankai_admin_portal_invert_redirect_location(
		(string) $location,
		mankai_admin_portal_redirect_is_from_staff(),
		$home,
		$admin_base,
		$slug
	);
}

/**
 * Returns the map of legacy admin page slugs to staff route segments.
 *
 * @return array Admin page slug to portal route segment.
 */
function mankai_admin_portal_get_slug_route_map() {
	$map = function_exists( 'mankai_admin_portal_default_slug_route_map' )
		? mankai_admin_portal_default_slug_route_map()
		: array(
			'cp-ledger-portal'                   => '',
			'cp-ledger-portal-sessions'          => 'sessions',
			'cp-ledger-portal-session-types'     => 'session-types',
			'cp-ledger-portal-galleries'         => 'galleries',
			'cp-ledger-portal-print-orders'      => 'print-orders',
			'cp-ledger-portal-print-products'    => 'print-products',
			'cp-ledger-portal-calendar'          => 'calendar',
			'cp-ledger-portal-appointment-types' => 'appointment-types',
			'cp-ledger-portal-invoices'          => 'invoices',
			'cp-ledger-portal-expenses'          => 'expenses',
			'cp-ledger-portal-payment-records'   => 'payment-records',
			'cp-ledger-portal-billing-status'    => 'billing-status',
			'cp-ledger-portal-forms'             => 'forms',
			'cp-ledger-portal-doc-templates'     => 'doc-templates',
			'cp-ledger-portal-workflows'         => 'workflows',
			'cp-ledger-portal-leads'             => 'users',
			'cp-ledger-portal-assets'            => 'filebase',
			'cp-ledger-portal-filebase'          => 'filebase',
			'cp-ledger-portal-coupons'           => 'coupons',
			'cp-ledger-portal-gift-cards'        => 'gift-cards',
			'cp-ledger-portal-communications'    => 'communications',
			'cp-ledger-portal-conversations'     => 'conversations',
			'cp-ledger-portal-quick-emails'      => 'quick-emails',
			'cp-ledger-portal-comm-settings'     => 'settings/comm',
			'cp-ledger-portal-users'             => 'users',
			'cp-ledger-portal-settings'          => 'settings',
			'cp-ledger-portal-action-items'      => 'sessions',
			'cp-ledger-portal-quotes'            => 'quotes',
			'cp-ledger-portal-add-session'       => 'sessions',
			'cp-ledger-portal-add-gallery'       => 'galleries',
			'cp-ledger-portal-open-crm'          => '',
		);

	/**
	 * Map `admin.php?page=` slugs to staff route segments (redirects + link rewriting).
	 *
	 * @param array $map admin_page_slug => portal_route_slug
	 */
	return apply_filters( 'mankai_admin_portal_slug_route_map', $map );
}

/**
 * Rewrites leftover admin.php page URLs in HTML to staff portal URLs.
 *
 * @param string $html HTML that may contain admin URLs.
 * @return string HTML with mapped admin page URLs rewritten.
 */
function mankai_admin_portal_rewrite_admin_urls( $html ) {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return $html;
	}

	$slug_map           = mankai_admin_portal_get_slug_route_map();
	$admin_base         = admin_url( 'admin.php' );
	$admin_base_escaped = esc_url( $admin_base );
	$admin_base_json    = trim( wp_json_encode( $admin_base ), '"' );

	$rewrite_page_url = function ( $page_slug, $extra = '' ) use ( $slug_map ) {
		if ( function_exists( 'mankai_portal_freemius_keep_admin_page' )
			&& mankai_portal_freemius_keep_admin_page( $page_slug ) ) {
			return null;
		}
		if ( function_exists( 'mankai_admin_portal_s22_skip_page_slugs' )
			&& in_array( $page_slug, mankai_admin_portal_s22_skip_page_slugs(), true ) ) {
			return null;
		}
		if ( ! isset( $slug_map[ $page_slug ] ) ) {
			return null;
		}

		$portal_route = $slug_map[ $page_slug ];
		$portal_url   = mankai_admin_portal_url( $portal_route );

		if ( '' !== $extra ) {
			$extra = html_entity_decode( $extra, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$extra = ltrim( $extra, '&' );
			if ( '' !== $extra ) {
				$portal_url = add_query_arg( wp_parse_args( $extra ), $portal_url );
			}
		}

		return $portal_url;
	};

	foreach ( array( $admin_base, $admin_base_escaped, $admin_base_json ) as $base ) {
		$is_json = ( $base === $admin_base_json );
		$html    = preg_replace_callback(
			'/' . preg_quote( $base, '/' ) . '\?page=([a-zA-Z0-9\-]+)([^"\'\s]*)/',
			function ( $matches ) use ( $rewrite_page_url, $is_json ) {
				$result = $rewrite_page_url( $matches[1], $matches[2] ?? '' );
				if ( null === $result ) {
					return $matches[0];
				}
				return $is_json ? trim( wp_json_encode( $result ), '"' ) : $result;
			},
			$html
		);
	}

	$html = preg_replace_callback(
		'/(<form[^>]*action=["\'])' . preg_quote( $admin_base_escaped, '/' ) . '(["\'][^>]*>)\s*(<input[^>]*name=["\']page["\'][^>]*value=["\'])([a-zA-Z0-9\-]+)(["\'][^>]*\/>)/i',
		function ( $matches ) use ( $rewrite_page_url ) {
			$page_slug = $matches[4];
			$result    = $rewrite_page_url( $page_slug );
			if ( null === $result ) {
				return $matches[0];
			}
			return $matches[1] . esc_url( $result ) . $matches[2];
		},
		$html
	);

	return $html;
}

/**
 * Redirects the legacy leads screen to the users route filtered to leads.
 *
 * @return void
 */
function mankai_admin_portal_leads_redirect() {
	wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) ) );
	exit;
}

// The Print products pages live in src/features/print-catalog/ (renderer.php, list-view.php).
