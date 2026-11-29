<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the sanitized portal base slug, using account when the setting is empty.
 *
 * Asked about 2,000 times on one public page, so the slug is worked out once for each setting and locale.
 *
 * @return string Portal base slug.
 */
function mankai_portal_get_portal_base_slug() {
	static $slugs = array();
	$raw = function_exists( 'mankai_portal_get_portal_base_slug_setting' ) ? (string) mankai_portal_get_portal_base_slug_setting() : 'account';
	$key = $raw . '|' . ( function_exists( 'get_locale' ) ? get_locale() : '' );
	if ( ! isset( $slugs[ $key ] ) ) {
		$slug          = sanitize_title( $raw );
		$slugs[ $key ] = '' === $slug ? 'account' : $slug;
	}
	return $slugs[ $key ];
}

/**
 * Returns portal route definitions after the Sessions plan and the route filter.
 *
 * Asked for about 1,200 times on one public page (every portal URL, menu and redirect check reads it), so each
 * combination of what they depend on is built once a request: the base slug, the Galleries and Print modules, and the
 * language the titles are written in.
 *
 * @return array<string, array<string, mixed>> Route definitions keyed by route key.
 */
function mankai_portal_get_portal_route_definitions() {
	static $built = array();
	$galleries_on = function_exists( 'mankai_portal_module_enabled' ) ? (bool) mankai_portal_module_enabled( 'galleries' ) : true;
	$print_on     = function_exists( 'mankai_portal_module_enabled' ) ? (bool) mankai_portal_module_enabled( 'print' ) : true;
	$base         = mankai_portal_get_portal_base_slug();
	$key          = $base . '|' . (int) $galleries_on . (int) $print_on . '|' . mankai_portal_route_words_key();
	if ( ! isset( $built[ $key ] ) ) {
		$built[ $key ] = mankai_portal_build_portal_route_definitions( $galleries_on, $print_on, $base );
	}
	return apply_filters( 'mankai_portal_route_definitions', $built[ $key ] );
}

/**
 * What decides the words of the route titles right now: WordPress's locale, the language the plugin's words are
 * loaded in, whether an English scope is open, and the loaded translations themselves.
 *
 * @return string
 */
function mankai_portal_route_words_key() {
	$state = function_exists( 'mankai_i18n_state' ) ? mankai_i18n_state() : array();
	$depth = function_exists( 'mankai_i18n_english_depth' ) ? (int) mankai_i18n_english_depth() : 0;
	$held  = function_exists( 'get_translations_for_domain' ) ? spl_object_id( get_translations_for_domain( 'mankai-crm' ) ) : 0;
	return ( function_exists( 'get_locale' ) ? get_locale() : '' ) . '|' . (string) ( $state['loaded'] ?? '' ) . '|' . $depth . '|' . $held;
}

/**
 * Builds the portal route definitions (before the route filter).
 *
 * @param bool   $galleries_on Whether the Galleries module is on.
 * @param bool   $print_on     Whether the Print module is on.
 * @param string $base         Portal base slug.
 * @return array<string, array<string, mixed>> Route definitions keyed by route key.
 */
function mankai_portal_build_portal_route_definitions( $galleries_on, $print_on, $base ) {
	$routes = array_merge( mankai_portal_get_primary_route_definitions(), mankai_portal_get_secondary_route_definitions() );

	if ( isset( $routes['dashboard'] ) ) {
		$routes['dashboard']['icon'] = 'dashicons-calendar-alt';
	}
	if ( isset( $routes['appointments'] ) ) {
		$routes['appointments']['title'] = __( 'Upcoming Sessions', 'mankai-crm' );
	}
	if ( $galleries_on ) {
		$routes = mankai_portal_add_gallery_route_definitions( $routes );
	}
	if ( $print_on ) {
		$routes = mankai_portal_add_print_route_definition( $routes );
	}
	$routes = mankai_portal_add_quote_questionnaire_route_definitions( $routes );

	if ( function_exists( 'mankai_portal_work_route_plan' ) ) {
		$routes = mankai_portal_apply_work_route_plan_to_routes( $routes, mankai_portal_work_route_plan( null, $base ) );
	}
	return $routes;
}

/**
 * Returns the first group of portal route definitions: Overview, notifications, messages, sessions, session view and invoices.
 *
 * @return array<string, array<string, mixed>> Route definitions keyed by route key.
 */
function mankai_portal_get_primary_route_definitions() {
	return array(
		'dashboard'     => array(
			'title'         => __( 'Overview', 'mankai-crm' ),
			'relative_path' => '',
			'shortcode'     => '[mankai_dashboard]',
			'menu_key'      => 'dashboard',
			'icon'          => 'dashicons-layout',
			'feature_key'   => '',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( MANKAI_PORTAL_PATH_DASHBOARD, MANKAI_PORTAL_SLUG_DASHBOARD ),
		),
		'notifications' => array(
			'title'         => __( 'Activity', 'mankai-crm' ),
			'relative_path' => 'notifications',
			'shortcode'     => '[mankai_all_updates]',
			'menu_key'      => 'notifications',
			'icon'          => 'dashicons-bell',
			'feature_key'   => 'notifications',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( 'notifications' ),
		),
		'messages'      => array(
			'title'         => __( 'Messages', 'mankai-crm' ),
			'relative_path' => 'messages',
			'shortcode'     => '[mankai_messages]',
			'menu_key'      => 'messages',
			'icon'          => 'dashicons-email-alt',
			'feature_key'   => '',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( 'messages' ),
		),
		'sessions'      => array(
			'title'         => __( 'Sessions', 'mankai-crm' ),
			'relative_path' => 'sessions',
			'shortcode'     => '[mankai_sessions_list]',
			'menu_key'      => 'sessions',
			'icon'          => 'dashicons-camera',
			'feature_key'   => 'sessions',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array(),
		),
		'session_view'  => array(
			'title'         => __( 'View Session', 'mankai-crm' ),
			'relative_path' => 'sessions/view-session',
			'shortcode'     => '[mankai_session_view]',
			'menu_key'      => 'sessions',
			'icon'          => 'dashicons-camera',
			'feature_key'   => 'sessions',
			'ensure_page'   => true,
			'menu_visible'  => false,
			'legacy_paths'  => array(),
		),
		'billing'       => array(
			'title'         => __( 'Invoices', 'mankai-crm' ),
			'relative_path' => 'bill-pay',
			'shortcode'     => '[mankai_bill_pay]',
			'menu_key'      => 'billing',
			'icon'          => 'dashicons-money-alt',
			'feature_key'   => 'pricing_billing',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( MANKAI_PORTAL_PATH_BILL_PAY, MANKAI_PORTAL_SLUG_BILL_PAY ),
		),
	);
}

/**
 * Returns the second group of portal route definitions: transactions, documents, appointments, settings and support.
 *
 * @return array<string, array<string, mixed>> Route definitions keyed by route key.
 */
function mankai_portal_get_secondary_route_definitions() {
	return array(
		'transactions' => array(
			'title'         => __( 'Transactions', 'mankai-crm' ),
			'relative_path' => 'transactions',
			'shortcode'     => '[mankai_all_transactions]',
			'menu_key'      => 'transactions',
			'icon'          => 'dashicons-list-view',
			'feature_key'   => 'transactions',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( 'transactions' ),
		),
		'documents'    => array(
			'title'         => __( 'Documents', 'mankai-crm' ),
			'relative_path' => 'documents',
			'shortcode'     => '[mankai_all_documents]',
			'menu_key'      => 'documents',
			'icon'          => 'dashicons-media-document',
			'feature_key'   => 'documents',
			'ensure_page'   => true,
			'menu_visible'  => false,
			'legacy_paths'  => array( 'documents' ),
		),
		'appointments' => array(
			'title'         => __( 'Appointments', 'mankai-crm' ),
			'relative_path' => 'appointments',
			'shortcode'     => '[mankai_appointments_page]',
			'menu_key'      => 'appointments',
			'icon'          => 'dashicons-calendar-alt',
			'feature_key'   => '',
			'ensure_page'   => true,
			'menu_visible'  => false,
			'legacy_paths'  => array( 'appointments' ),
		),
		'settings'     => array(
			'title'         => __( 'Settings', 'mankai-crm' ),
			'relative_path' => 'settings',
			'shortcode'     => '[mankai_settings_page]',
			'menu_key'      => 'settings',
			'icon'          => 'dashicons-admin-generic',
			'feature_key'   => '',
			'ensure_page'   => true,
			'menu_visible'  => true,
			'legacy_paths'  => array( 'settings' ),
		),
		'support'      => array(
			'title'         => __( 'Messages', 'mankai-crm' ),
			'relative_path' => 'support',
			'shortcode'     => '[mankai_support_page]',
			'menu_key'      => 'support',
			'icon'          => 'dashicons-email-alt',
			'feature_key'   => '',
			'ensure_page'   => true,
			'menu_visible'  => false,
			'legacy_paths'  => array( MANKAI_PORTAL_PATH_SUPPORT, MANKAI_PORTAL_SLUG_SUPPORT ),
		),
	);
}

/**
 * Adds the gallery view route definition. A client reaches their galleries from the Overview; the old Galleries
 * list and Deliverables addresses redirect there (mankai_portal_redirect_retired_client_pages()).
 *
 * @param array<string, array<string, mixed>> $routes Route definitions keyed by route key.
 * @return array<string, array<string, mixed>> Route definitions with the gallery route added.
 */
function mankai_portal_add_gallery_route_definitions( $routes ) {
	$routes['gallery_view'] = array(
		'title'         => __( 'View Gallery', 'mankai-crm' ),
		'relative_path' => 'galleries/view',
		'shortcode'     => '[mankai_gallery_view]',
		'menu_key'      => 'dashboard',
		'icon'          => 'dashicons-images-alt2',
		'feature_key'   => 'galleries',
		'ensure_page'   => true,
		'menu_visible'  => false,
		'legacy_paths'  => array( 'galleries/view' ),
	);

	return $routes;
}

/**
 * Adds the print order tracking route definition.
 *
 * @param array<string, array<string, mixed>> $routes Route definitions keyed by route key.
 * @return array<string, array<string, mixed>> Route definitions with the print route added.
 */
function mankai_portal_add_print_route_definition( $routes ) {
	$routes['print_shop'] = array(
		'title'         => __( 'Print order tracking', 'mankai-crm' ),
		'relative_path' => 'print-orders',
		'shortcode'     => '[mankai_print_shop]',
		'menu_key'      => 'print_shop',
		'icon'          => 'dashicons-printer',
		'feature_key'   => 'print_shop',
		'ensure_page'   => true,
		'menu_visible'  => true,
		'legacy_paths'  => array( 'print-shop', 'print-orders' ),
	);

	return $routes;
}

/**
 * Adds the quotes, quote view and questionnaire route definitions.
 *
 * @param array<string, array<string, mixed>> $routes Route definitions keyed by route key.
 * @return array<string, array<string, mixed>> Route definitions with the quote and questionnaire routes added.
 */
function mankai_portal_add_quote_questionnaire_route_definitions( $routes ) {
	$routes['quotes'] = array(
		'title'         => __( 'Quotes', 'mankai-crm' ),
		'relative_path' => 'quotes',
		'shortcode'     => '[mankai_quotes_list]',
		'menu_key'      => 'quotes',
		'icon'          => 'dashicons-media-text',
		'feature_key'   => '',
		'ensure_page'   => true,
		'menu_visible'  => false,
		'legacy_paths'  => array( 'quotes' ),
	);

	$routes['quote_view'] = array(
		'title'         => __( 'View Quote', 'mankai-crm' ),
		'relative_path' => 'quotes/view',
		'shortcode'     => '[mankai_quote_view]',
		'menu_key'      => 'quotes',
		'icon'          => '',
		'feature_key'   => '',
		'ensure_page'   => true,
		'menu_visible'  => false,
		'legacy_paths'  => array( 'quotes/view' ),
	);

	$routes['questionnaire_fill'] = array(
		'title'         => __( 'Complete Questionnaire', 'mankai-crm' ),
		'relative_path' => 'questionnaire',
		'shortcode'     => '[mankai_questionnaire_fill]',
		'menu_key'      => 'dashboard',
		'icon'          => 'dashicons-forms',
		'feature_key'   => '',
		'ensure_page'   => true,
		'menu_visible'  => false,
		'legacy_paths'  => array( 'questionnaire' ),
	);

	return $routes;
}
