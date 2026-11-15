<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
 * Adds the gallery list and gallery view route definitions. Galleries is the one place a client sees
 * their galleries; the old Deliverables page redirects to it (mankai_portal_redirect_deliverables_to_galleries()).
 *
 * @param array<string, array<string, mixed>> $routes Route definitions keyed by route key.
 * @return array<string, array<string, mixed>> Route definitions with the gallery routes added.
 */
function mankai_portal_add_gallery_route_definitions( $routes ) {
	$routes['galleries']    = array(
		'title'         => __( 'Galleries', 'mankai-crm' ),
		'relative_path' => 'galleries',
		'shortcode'     => '[mankai_galleries_list]',
		'menu_key'      => 'galleries',
		'icon'          => 'dashicons-images-alt2',
		'feature_key'   => 'galleries',
		'ensure_page'   => true,
		'menu_visible'  => false,
		'legacy_paths'  => array( 'galleries' ),
	);
	$routes['gallery_view'] = array(
		'title'         => __( 'View Gallery', 'mankai-crm' ),
		'relative_path' => 'galleries/view',
		'shortcode'     => '[mankai_gallery_view]',
		'menu_key'      => 'galleries',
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
