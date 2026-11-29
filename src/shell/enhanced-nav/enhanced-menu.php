<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'mankai_portal_enhanced_register_admin_menu' );

/**
 * Registers the Mankai CRM admin menu and its submenu pages.
 *
 * @return void
 */
function mankai_portal_enhanced_register_admin_menu() {
	$mod_sessions  = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$mod_galleries = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' );
	$mod_print     = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'print' );
	$portal_active = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE;

	// Side-menu brand mark is ALWAYS the Mankai CRM logo (never a client logo), painted by wp-chrome-brand.css while the
	// WordPress changes switch is on (mankai_portal_enqueue_wp_chrome_brand_css()); off, the menu keeps a dashicon.
	$logo_for_menu = function_exists( 'mankai_portal_get_brand_logo_url' ) && mankai_portal_wp_changes_enabled() ? mankai_portal_get_brand_logo_url() : '';
	$menu_icon     = ( '' !== $logo_for_menu ) ? 'none' : ( $mod_sessions ? 'dashicons-camera' : 'dashicons-clipboard' );

	add_menu_page(
		'Mankai CRM',
		'Mankai CRM',
		'manage_options',
		'mankai-crm-menu',
		'mankai_portal_enhanced_admin_dispatch',
		$menu_icon,
		58
	);

	if ( $portal_active && function_exists( 'mankai_admin_portal_render_wp_admin_page' ) ) {
		add_menu_page(
			'Mankai CRM',
			'Mankai CRM',
			'manage_options',
			'mankai',
			'mankai_admin_portal_render_wp_admin_page',
			$menu_icon,
			57
		);
	}

	if ( $portal_active ) {
		// Visible flyout on the one Mankai CRM item: CRM + WP-only admin pages.
		add_submenu_page( 'mankai', __( 'CRM', 'mankai-crm' ), __( 'CRM', 'mankai-crm' ), 'manage_options', 'mankai', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'mankai', __( 'Setup Wizard', 'mankai-crm' ), __( 'Setup Wizard', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-setup', 'mankai_portal_admin_setup_wizard_page' );
		add_submenu_page( 'mankai', mankai_portal_enhanced_account_menu_label(), mankai_portal_enhanced_account_menu_label(), 'manage_options', 'mankai-account', 'mankai_portal_enhanced_account_screen' );

		add_submenu_page( '', __( 'Portal Foundation', 'mankai-crm' ), __( 'Portal Foundation', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );
		add_submenu_page( '', __( 'Help & Docs', 'mankai-crm' ), __( 'Help & Docs', 'mankai-crm' ) . ' ↗', 'manage_options', 'mankai-crm-menu-help', 'mankai_portal_admin_help_redirect' );
		add_submenu_page( '', __( 'Login Page', 'mankai-crm' ), __( 'Login Page', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-login', 'mankai_portal_admin_login_settings_page' );

		$hidden_pages = mankai_portal_enhanced_get_hidden_page_registrations();
		foreach ( $hidden_pages as $hp ) {
			if ( in_array( $hp['slug'], array( 'mankai-crm-menu-login', 'mankai-crm-menu-help', 'mankai-crm-menu-setup' ), true ) ) {
				continue;
			}
			$cb = isset( $hp['callback'] ) ? $hp['callback'] : '';
			if ( is_string( $cb ) && '' !== $cb && ! function_exists( $cb ) ) {
				continue;
			}
			if ( function_exists( 'mankai_portal_is_submenu_registered' ) && mankai_portal_is_submenu_registered( 'mankai-crm-menu', $hp['slug'] ) ) {
				continue;
			}
			add_submenu_page( '', $hp['title'], $hp['title'], 'manage_options', $hp['slug'], $hp['callback'] );
		}

		add_action( 'admin_menu', 'mankai_portal_enhanced_hide_duplicate_app_doors', PHP_INT_MAX );
	} else {
		add_submenu_page( 'mankai-crm-menu', __( 'Dashboard', 'mankai-crm' ), __( 'Dashboard', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu', 'mankai_portal_enhanced_admin_dispatch' );

		if ( $mod_sessions ) {
			add_submenu_page( 'mankai-crm-menu', __( 'Sessions', 'mankai-crm' ), __( 'Sessions', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-sessions', 'mankai_admin_portal_render_wp_admin_page' );
			add_submenu_page( 'mankai-crm-menu', __( 'Session Types', 'mankai-crm' ), __( 'Session Types', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-session-types', 'mankai_admin_portal_render_wp_admin_page' );
		}
		if ( $mod_galleries ) {
			add_submenu_page( 'mankai-crm-menu', __( 'Galleries', 'mankai-crm' ), __( 'Galleries', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-galleries', 'mankai_admin_portal_render_wp_admin_page' );
		}
		if ( $mod_print ) {
			add_submenu_page( 'mankai-crm-menu', __( 'Print Shop', 'mankai-crm' ), __( 'Print Shop', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-print-orders', 'mankai_admin_portal_render_wp_admin_page' );
		}
		add_submenu_page( 'mankai-crm-menu', __( 'Calendar', 'mankai-crm' ), __( 'Calendar', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-calendar', 'mankai_admin_portal_render_wp_admin_page' );

		add_submenu_page( 'mankai-crm-menu', __( 'Invoices', 'mankai-crm' ), __( 'Invoices', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-invoices', 'mankai_admin_portal_render_wp_admin_page' );
		// Bookkeeping submenu intentionally NOT registered. The portal route was
		// removed; financial actions now live on the Dashboard Actions slide-in
		// + Payment + Expense records pages. See src/shell/router.php commit
		// ad23f83 for the full migration rationale.
		add_submenu_page( 'mankai-crm-menu', __( 'Payment records', 'mankai-crm' ), __( 'Payment records', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-payment-records', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'mankai-crm-menu', __( 'Expense records', 'mankai-crm' ), __( 'Expense records', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-expenses', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( '', __( 'Coupons', 'mankai-crm' ), __( 'Coupons', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-coupons', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( '', __( 'Gift Cards', 'mankai-crm' ), __( 'Gift Cards', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-gift-cards', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( '', '', '', 'manage_options', 'mankai-crm-menu-billing-status', 'mankai_portal_admin_billing_status_page' );

		add_submenu_page( 'mankai-crm-menu', __( 'Forms', 'mankai-crm' ), __( 'Forms', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-forms', 'mankai_admin_portal_render_wp_admin_page' );
		if ( function_exists( 'mankai_portal_is_submenu_registered' ) && ! mankai_portal_is_submenu_registered( 'mankai-crm-menu', 'mankai-crm-menu-quotes' ) ) {
			add_submenu_page( 'mankai-crm-menu', __( 'Quotes', 'mankai-crm' ), __( 'Quotes', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-quotes', 'mankai_admin_portal_render_wp_admin_page' );
		}
		$mankai_doc_tpl_cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';
		add_submenu_page( '', __( 'Documents', 'mankai-crm' ), __( 'Documents', 'mankai-crm' ), $mankai_doc_tpl_cap, 'mankai-crm-menu-doc-templates', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'mankai-crm-menu', __( 'Workflows', 'mankai-crm' ), __( 'Workflows', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-workflows', 'mankai_admin_portal_render_wp_admin_page' );

		add_submenu_page( 'mankai-crm-menu', __( 'Setup Wizard', 'mankai-crm' ), __( 'Setup Wizard', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-setup', 'mankai_portal_admin_setup_wizard_page' );
		add_submenu_page( '', __( 'Portal Foundation', 'mankai-crm' ), __( 'Portal Foundation', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );
		add_submenu_page( 'mankai-crm-menu', __( 'Login Page', 'mankai-crm' ), __( 'Login Page', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-login', 'mankai_portal_admin_login_settings_page' );
		add_submenu_page( 'mankai-crm-menu', __( 'Help & Docs', 'mankai-crm' ), __( 'Help & Docs', 'mankai-crm' ) . ' ↗', 'manage_options', 'mankai-crm-menu-help', 'mankai_portal_admin_help_redirect' );

		add_submenu_page( '', __( 'Add Session', 'mankai-crm' ), __( 'Add Session', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-add-session', 'mankai_portal_admin_add_session_redirect' );
		add_submenu_page( '', __( 'New Gallery', 'mankai-crm' ), __( 'New Gallery', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-add-gallery', 'mankai_portal_admin_add_gallery_redirect' );
	}
}

/**
 * Hides duplicate app menu items and prunes the Mankai flyout.
 *
 * @return void
 */
function mankai_portal_enhanced_hide_duplicate_app_doors() {
	if ( function_exists( 'remove_submenu_page' ) ) {
		remove_submenu_page( 'mankai-crm-menu', 'mankai-crm-menu' );
		remove_submenu_page( 'mankai-crm-menu', 'mankai-crm-menu-open-crm' );
		remove_submenu_page( 'mankai-crm-menu', 'mankai-crm-menu-help' );
		// Removed (audit B4-19): 'mankai-crm-menu-filebase' is never add_submenu_page()'d
		// anywhere in src/ or includes/, so this call was always a no-op. The slug still
		// resolves as a legacy bookmark in router.php and staff-redirect.php - untouched.
	}

	// Leftover parent stays registered so Freemius can attach Account.
	// Hide it so the sidebar has one Mankai CRM item.
	if ( function_exists( 'remove_menu_page' ) ) {
		remove_menu_page( 'mankai-crm-menu' );
	}

	mankai_portal_enhanced_prune_mankai_flyout();
}

/**
 * WordPress flyout under Mankai CRM: CRM + pages that do not live in the app.
 *
 * @return array<int, string>
 */
function mankai_portal_enhanced_mankai_flyout_slugs() {
	return array( 'mankai', 'mankai-crm-menu-setup', 'mankai-account', 'mankai-crm-menu-account' );
}

/**
 * Drop CRM-internal leftovers from the visible Mankai flyout.
 *
 * @return void
 */
function mankai_portal_enhanced_prune_mankai_flyout() {
	global $submenu;
	if ( empty( $submenu['mankai'] ) || ! is_array( $submenu['mankai'] ) ) {
		return;
	}
	$allowed = mankai_portal_enhanced_mankai_flyout_slugs();
	foreach ( $submenu['mankai'] as $idx => $item ) {
		$slug = isset( $item[2] ) ? (string) $item[2] : '';
		if ( ! in_array( $slug, $allowed, true ) ) {
			unset( $submenu['mankai'][ $idx ] );
		}
	}
}

add_action( 'admin_init', 'mankai_portal_enhanced_account_load' );

/**
 * The menu entry for the Freemius screen: Account (the optional opt-in and, once connected, the Freemius account).
 * A separate add-on plugin can name it differently through the filter.
 *
 * @return string
 */
function mankai_portal_enhanced_account_menu_label() {
	/**
	 * Filters the label of the Freemius screen's menu entry.
	 *
	 * @param string $label Account.
	 */
	return (string) apply_filters( 'mankai_portal_account_menu_label', __( 'Account', 'mankai-crm' ) );
}

/**
 * Where a site already connected to Freemius manages its account: the Account
 * screen, never the connect submenu itself (that would loop).
 *
 * @return string
 */
function mankai_portal_enhanced_connected_account_url() {
	$url = function_exists( 'mankai_portal_freemius_account_url' ) ? (string) mankai_portal_freemius_account_url() : '';
	if ( '' === $url || ( function_exists( 'mankai_portal_freemius_url_page_slug' ) && 'mankai-account' === mankai_portal_freemius_url_page_slug( $url ) ) ) {
		$url = admin_url( 'admin.php?page=mankai-crm-menu-account' );
	}
	return $url;
}

/**
 * Connect submenu, before anything prints: a connected site goes straight to
 * its Account screen.
 *
 * The redirect used to live in the page callback, which runs after WordPress
 * has printed the admin header, so it failed and left a blank page with
 * "headers already sent" warnings.
 *
 * @return void
 */
function mankai_portal_enhanced_account_load() {
	global $plugin_page;
	if ( 'mankai-account' !== $plugin_page || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( ! $fs || ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
		return;
	}
	wp_safe_redirect( mankai_portal_enhanced_connected_account_url() );
	exit;
}

/**
 * Connect submenu page: Freemius opt-in for a site that isn't connected yet.
 *
 * Connected sites are redirected before this runs (mankai_portal_enhanced_account_load()).
 *
 * @return void
 */
function mankai_portal_enhanced_account_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}

	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( $fs && is_object( $fs ) && method_exists( $fs, 'is_registered' ) && $fs->is_registered() ) {
		echo '<div class="wrap"><h1>' . esc_html( mankai_portal_enhanced_account_menu_label() ) . '</h1>';
		echo '<p><a href="' . esc_url( mankai_portal_enhanced_connected_account_url() ) . '">' . esc_html__( 'Open your account', 'mankai-crm' ) . '</a></p></div>';
		return;
	}

	if ( $fs && is_object( $fs ) && method_exists( $fs, '_connect_page_render' ) ) {
		echo '<div class="wrap">';
		$fs->_connect_page_render();
		echo '</div>';
		return;
	}

	echo '<div class="wrap"><h1>' . esc_html( mankai_portal_enhanced_account_menu_label() ) . '</h1>';
	echo '<p>' . esc_html__( 'The account screen is unavailable right now. Reload the page and try again.', 'mankai-crm' ) . '</p></div>';
}

/**
 * Returns hidden admin page registrations for the portal menu.
 *
 * @return array<int, array<string, string>>
 */
function mankai_portal_enhanced_get_hidden_page_registrations() {
	$pages = array();

	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) {
		$pages[] = array(
			'slug'     => 'mankai-crm-menu-sessions',
			'title'    => __( 'Sessions', 'mankai-crm' ),
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
		$pages[] = array(
			'slug'     => 'mankai-crm-menu-session-types',
			'title'    => __( 'Session Types', 'mankai-crm' ),
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$pages[] = array(
			'slug'     => 'mankai-crm-menu-galleries',
			'title'    => __( 'Galleries', 'mankai-crm' ),
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'print' ) ) {
		$pages[] = array(
			'slug'     => 'mankai-crm-menu-print-orders',
			'title'    => __( 'Print Shop', 'mankai-crm' ),
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}

	$pages[] = array(
		'slug'     => 'mankai-crm-menu-calendar',
		'title'    => __( 'Calendar', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-invoices',
		'title'    => __( 'Invoices', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-expenses',
		'title'    => __( 'Expense records', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-payment-records',
		'title'    => __( 'Payment records', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-billing-status',
		'title'    => __( 'Billing Status', 'mankai-crm' ),
		'callback' => 'mankai_portal_admin_billing_status_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-forms',
		'title'    => __( 'Forms', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-quotes',
		'title'    => __( 'Quotes', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-coupons',
		'title'    => __( 'Coupons', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-gift-cards',
		'title'    => __( 'Gift Cards', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-doc-templates',
		'title'    => __( 'Documents', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-workflows',
		'title'    => __( 'Workflows', 'mankai-crm' ),
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-login',
		'title'    => __( 'Login Page', 'mankai-crm' ),
		'callback' => 'mankai_portal_admin_login_settings_page',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-help',
		'title'    => __( 'Help & Docs', 'mankai-crm' ),
		'callback' => 'mankai_portal_admin_help_redirect',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-add-session',
		'title'    => __( 'Add Session', 'mankai-crm' ),
		'callback' => 'mankai_portal_admin_add_session_redirect',
	);
	$pages[] = array(
		'slug'     => 'mankai-crm-menu-add-gallery',
		'title'    => __( 'New Gallery', 'mankai-crm' ),
		'callback' => 'mankai_portal_admin_add_gallery_redirect',
	);
	return $pages;
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_enhanced_enqueue_nav_css' );

/**
 * Enqueues the enhanced navigation stylesheet on ledger portal admin screens.
 *
 * @param string $hook Admin page hook suffix.
 * @return void
 */
function mankai_portal_enhanced_enqueue_nav_css( $hook ) {
	if ( false === strpos( $hook, 'mankai-crm-menu' ) ) {
		return;
	}

	$css_file = __DIR__ . DIRECTORY_SEPARATOR . 'enhanced-nav.css';
	$version  = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';

	if ( file_exists( $css_file ) ) {
		wp_enqueue_style(
			'mankai-portal-enhanced-nav',
			plugins_url( 'enhanced-nav.css', __FILE__ ),
			array(),
			$version
		);
	}
}
