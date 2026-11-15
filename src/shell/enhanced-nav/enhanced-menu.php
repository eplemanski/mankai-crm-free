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
		'cp-ledger-portal',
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
		add_submenu_page( 'mankai', 'CRM', 'CRM', 'manage_options', 'mankai', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'mankai', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'cp-ledger-portal-setup', 'mankai_portal_admin_setup_wizard_page' );
		add_submenu_page( 'mankai', mankai_portal_enhanced_license_menu_label(), mankai_portal_enhanced_license_menu_label(), 'manage_options', 'mankai-license', 'mankai_portal_enhanced_license_redirect' );

		add_submenu_page( null, 'Portal Foundation', 'Portal Foundation', 'manage_options', 'cp-ledger-portal-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );
		add_submenu_page( null, 'Help & Docs', 'Help & Docs ↗', 'manage_options', 'cp-ledger-portal-help', 'mankai_portal_admin_help_redirect' );
		add_submenu_page( null, 'Login Page', 'Login Page', 'manage_options', 'cp-ledger-portal-login', 'mankai_portal_admin_login_settings_page' );

		$hidden_pages = mankai_portal_enhanced_get_hidden_page_registrations();
		foreach ( $hidden_pages as $hp ) {
			if ( in_array( $hp['slug'], array( 'cp-ledger-portal-login', 'cp-ledger-portal-help', 'cp-ledger-portal-setup' ), true ) ) {
				continue;
			}
			$cb = isset( $hp['callback'] ) ? $hp['callback'] : '';
			if ( is_string( $cb ) && '' !== $cb && ! function_exists( $cb ) ) {
				continue;
			}
			if ( function_exists( 'mankai_portal_is_submenu_registered' ) && mankai_portal_is_submenu_registered( 'cp-ledger-portal', $hp['slug'] ) ) {
				continue;
			}
			add_submenu_page( null, $hp['title'], $hp['title'], 'manage_options', $hp['slug'], $hp['callback'] );
		}

		add_action( 'admin_menu', 'mankai_portal_enhanced_hide_duplicate_app_doors', PHP_INT_MAX );
	} else {
		add_submenu_page( 'cp-ledger-portal', 'Dashboard', 'Dashboard', 'manage_options', 'cp-ledger-portal', 'mankai_portal_enhanced_admin_dispatch' );

		if ( $mod_sessions ) {
			add_submenu_page( 'cp-ledger-portal', 'Sessions', 'Sessions', 'manage_options', 'cp-ledger-portal-sessions', 'mankai_admin_portal_render_wp_admin_page' );
			add_submenu_page( 'cp-ledger-portal', 'Session Types', 'Session Types', 'manage_options', 'cp-ledger-portal-session-types', 'mankai_admin_portal_render_wp_admin_page' );
		}
		if ( $mod_galleries ) {
			add_submenu_page( 'cp-ledger-portal', 'Galleries', 'Galleries', 'manage_options', 'cp-ledger-portal-galleries', 'mankai_admin_portal_render_wp_admin_page' );
		}
		if ( $mod_print ) {
			add_submenu_page( 'cp-ledger-portal', 'Print Shop', 'Print Shop', 'manage_options', 'cp-ledger-portal-print-orders', 'mankai_admin_portal_render_wp_admin_page' );
		}
		add_submenu_page( 'cp-ledger-portal', 'Calendar', 'Calendar', 'manage_options', 'cp-ledger-portal-calendar', 'mankai_admin_portal_render_wp_admin_page' );

		add_submenu_page( 'cp-ledger-portal', 'Invoices', 'Invoices', 'manage_options', 'cp-ledger-portal-invoices', 'mankai_admin_portal_render_wp_admin_page' );
		// Bookkeeping submenu intentionally NOT registered. The portal route was
		// removed; financial actions now live on the Dashboard Actions slide-in
		// + Payment + Expense records pages. See src/shell/router.php commit
		// ad23f83 for the full migration rationale.
		add_submenu_page( 'cp-ledger-portal', 'Payment records', 'Payment records', 'manage_options', 'cp-ledger-portal-payment-records', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'cp-ledger-portal', 'Expense records', 'Expense records', 'manage_options', 'cp-ledger-portal-expenses', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( null, 'Coupons', 'Coupons', 'manage_options', 'cp-ledger-portal-coupons', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( null, 'Gift Cards', 'Gift Cards', 'manage_options', 'cp-ledger-portal-gift-cards', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( null, '', '', 'manage_options', 'cp-ledger-portal-billing-status', 'mankai_portal_admin_billing_status_page' );

		add_submenu_page( 'cp-ledger-portal', 'Forms', 'Forms', 'manage_options', 'cp-ledger-portal-forms', 'mankai_admin_portal_render_wp_admin_page' );
		if ( function_exists( 'mankai_portal_is_submenu_registered' ) && ! mankai_portal_is_submenu_registered( 'cp-ledger-portal', 'cp-ledger-portal-quotes' ) ) {
			add_submenu_page( 'cp-ledger-portal', 'Quotes', 'Quotes', 'manage_options', 'cp-ledger-portal-quotes', 'mankai_admin_portal_render_wp_admin_page' );
		}
		$mankai_doc_tpl_cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';
		add_submenu_page( null, 'Documents', 'Documents', $mankai_doc_tpl_cap, 'cp-ledger-portal-doc-templates', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'cp-ledger-portal', 'Workflows', 'Workflows', 'manage_options', 'cp-ledger-portal-workflows', 'mankai_admin_portal_render_wp_admin_page' );

		add_submenu_page( 'cp-ledger-portal', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'cp-ledger-portal-setup', 'mankai_portal_admin_setup_wizard_page' );
		add_submenu_page( null, 'Portal Foundation', 'Portal Foundation', 'manage_options', 'cp-ledger-portal-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );
		add_submenu_page( 'cp-ledger-portal', 'Login Page', 'Login Page', 'manage_options', 'cp-ledger-portal-login', 'mankai_portal_admin_login_settings_page' );
		add_submenu_page( 'cp-ledger-portal', 'Help & Docs', 'Help & Docs ↗', 'manage_options', 'cp-ledger-portal-help', 'mankai_portal_admin_help_redirect' );

		add_submenu_page( null, 'Add Session', 'Add Session', 'manage_options', 'cp-ledger-portal-add-session', 'mankai_portal_admin_add_session_redirect' );
		add_submenu_page( null, 'New Gallery', 'New Gallery', 'manage_options', 'cp-ledger-portal-add-gallery', 'mankai_portal_admin_add_gallery_redirect' );
	}
}

/**
 * Hides duplicate app menu items and prunes the Mankai flyout.
 *
 * @return void
 */
function mankai_portal_enhanced_hide_duplicate_app_doors() {
	if ( function_exists( 'remove_submenu_page' ) ) {
		remove_submenu_page( 'cp-ledger-portal', 'cp-ledger-portal' );
		remove_submenu_page( 'cp-ledger-portal', 'cp-ledger-portal-open-crm' );
		remove_submenu_page( 'cp-ledger-portal', 'cp-ledger-portal-help' );
		// Removed (audit B4-19): 'cp-ledger-portal-filebase' is never add_submenu_page()'d
		// anywhere in src/ or includes/, so this call was always a no-op. The slug still
		// resolves as a legacy bookmark in router.php and staff-redirect.php - untouched.
	}

	// Leftover parent stays registered so Freemius can attach Account.
	// Hide it so the sidebar has one Mankai CRM item.
	if ( function_exists( 'remove_menu_page' ) ) {
		remove_menu_page( 'cp-ledger-portal' );
	}

	mankai_portal_enhanced_prune_mankai_flyout();
}

/**
 * WordPress flyout under Mankai CRM: CRM + pages that do not live in the app.
 *
 * @return array<int, string>
 */
function mankai_portal_enhanced_mankai_flyout_slugs() {
	return array( 'mankai', 'cp-ledger-portal-setup', 'mankai-license', 'cp-ledger-portal-account' );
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

add_action( 'admin_init', 'mankai_portal_enhanced_license_load' );

/**
 * The menu entry for the Freemius screen: Account (the optional opt-in and, once connected, the Freemius account).
 * The separate Mankai Pro plugin names it License through the filter.
 *
 * @return string
 */
function mankai_portal_enhanced_license_menu_label() {
	/**
	 * Filters the label of the Freemius screen's menu entry.
	 *
	 * @param string $label Account.
	 */
	return (string) apply_filters( 'mankai_portal_account_menu_label', __( 'Account', 'mankai-crm' ) );
}

/**
 * Where a site already connected to Freemius manages its license: the Account
 * screen, never the License submenu itself (that would loop).
 *
 * @return string
 */
function mankai_portal_enhanced_license_account_url() {
	$url = function_exists( 'mankai_portal_freemius_account_url' ) ? (string) mankai_portal_freemius_account_url() : '';
	if ( '' === $url || ( function_exists( 'mankai_portal_freemius_url_page_slug' ) && 'mankai-license' === mankai_portal_freemius_url_page_slug( $url ) ) ) {
		$url = admin_url( 'admin.php?page=cp-ledger-portal-account' );
	}
	return $url;
}

/**
 * License submenu, before anything prints: a connected site goes straight to
 * its Account screen.
 *
 * The redirect used to live in the page callback, which runs after WordPress
 * has printed the admin header, so it failed and left a blank page with
 * "headers already sent" warnings.
 *
 * @return void
 */
function mankai_portal_enhanced_license_load() {
	global $plugin_page;
	if ( 'mankai-license' !== $plugin_page || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( ! $fs || ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
		return;
	}
	wp_safe_redirect( mankai_portal_enhanced_license_account_url() );
	exit;
}

/**
 * License submenu page: Freemius opt-in for a site that isn't connected yet.
 *
 * Connected sites are redirected before this runs (mankai_portal_enhanced_license_load()).
 *
 * @return void
 */
function mankai_portal_enhanced_license_redirect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}

	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( $fs && is_object( $fs ) && method_exists( $fs, 'is_registered' ) && $fs->is_registered() ) {
		echo '<div class="wrap"><h1>' . esc_html( mankai_portal_enhanced_license_menu_label() ) . '</h1>';
		echo '<p><a href="' . esc_url( mankai_portal_enhanced_license_account_url() ) . '">' . esc_html__( 'Open your account', 'mankai-crm' ) . '</a></p></div>';
		return;
	}

	if ( $fs && is_object( $fs ) && method_exists( $fs, '_connect_page_render' ) ) {
		echo '<div class="wrap">';
		$fs->_connect_page_render();
		echo '</div>';
		return;
	}

	echo '<div class="wrap"><h1>' . esc_html( mankai_portal_enhanced_license_menu_label() ) . '</h1>';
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
			'slug'     => 'cp-ledger-portal-sessions',
			'title'    => 'Sessions',
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
		$pages[] = array(
			'slug'     => 'cp-ledger-portal-session-types',
			'title'    => 'Session Types',
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$pages[] = array(
			'slug'     => 'cp-ledger-portal-galleries',
			'title'    => 'Galleries',
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'print' ) ) {
		$pages[] = array(
			'slug'     => 'cp-ledger-portal-print-orders',
			'title'    => 'Print Shop',
			'callback' => 'mankai_admin_portal_render_wp_admin_page',
		);
	}

	$pages[] = array(
		'slug'     => 'cp-ledger-portal-calendar',
		'title'    => 'Calendar',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-invoices',
		'title'    => 'Invoices',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-expenses',
		'title'    => 'Expense records',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-payment-records',
		'title'    => 'Payment records',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-billing-status',
		'title'    => 'Billing Status',
		'callback' => 'mankai_portal_admin_billing_status_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-forms',
		'title'    => 'Forms',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-quotes',
		'title'    => 'Quotes',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-coupons',
		'title'    => 'Coupons',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-gift-cards',
		'title'    => 'Gift Cards',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-doc-templates',
		'title'    => 'Documents',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-workflows',
		'title'    => 'Workflows',
		'callback' => 'mankai_admin_portal_render_wp_admin_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-login',
		'title'    => 'Login Page',
		'callback' => 'mankai_portal_admin_login_settings_page',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-help',
		'title'    => 'Help & Docs',
		'callback' => 'mankai_portal_admin_help_redirect',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-add-session',
		'title'    => 'Add Session',
		'callback' => 'mankai_portal_admin_add_session_redirect',
	);
	$pages[] = array(
		'slug'     => 'cp-ledger-portal-add-gallery',
		'title'    => 'New Gallery',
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
	if ( false === strpos( $hook, 'cp-ledger-portal' ) ) {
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
