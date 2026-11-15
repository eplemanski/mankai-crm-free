<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a submenu slug is already registered under the Mankai top-level menu.
 * Prevents duplicate `add_submenu_page` notices when multiple loaders run.
 *
 * @param string $parent_slug Parent menu slug (e.g. cp-ledger-portal).
 * @param string $menu_slug   Submenu slug (e.g. cp-ledger-portal-quotes).
 * @return bool
 */
function mankai_portal_is_submenu_registered( $parent_slug, $menu_slug ) {
	global $submenu;
	if ( empty( $submenu[ $parent_slug ] ) || ! is_array( $submenu[ $parent_slug ] ) ) {
		return false;
	}
	$menu_slug = (string) $menu_slug;
	foreach ( $submenu[ $parent_slug ] as $item ) {
		if ( isset( $item[2] ) && (string) $item[2] === $menu_slug ) {
			return true;
		}
	}
	return false;
}

add_action( 'admin_init', 'mankai_portal_redirect_deprecated_portal_foundation_admin', 0 );
/**
 * Redirects the retired Portal Foundation admin page to settings or the setup wizard, then exits.
 *
 * Runs on admin_init at priority 0, before any admin HTML or scripts are printed,
 * so the redirect cannot fail with "headers already sent".
 *
 * @return void No return value.
 */
function mankai_portal_redirect_deprecated_portal_foundation_admin() {
	if ( ! is_admin() || ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only checks which admin page was asked for before the redirect; nothing is saved, and only users who can manage_options are redirected.
		return;
	}
	$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only checks which admin page was asked for before the redirect; nothing is saved, and only users who can manage_options are redirected.
	if ( 'cp-ledger-portal-portal-foundation' !== $page ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$redirect = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'settings' )
		: admin_url( 'admin.php?page=cp-ledger-portal-setup' );
	wp_safe_redirect( $redirect );
	exit;
}

add_action( 'admin_menu', 'mankai_portal_register_admin_menu' );
/**
 * Registers the Mankai CRM top-level admin menu and its submenu pages.
 *
 * @return void No return value.
 */
function mankai_portal_register_admin_menu() {
	$mod_sessions  = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$mod_galleries = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' );
	$mod_print     = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'print' );

	/*
	 * WordPress often fails to render external image URLs passed as $icon_url (mask/img handling).
	 * Use icon "none" + admin_head CSS background-image. The side-menu brand mark is ALWAYS the
	 * Mankai CRM logo (mankai_portal_get_brand_logo_url) — never a client/white-label logo.
	 */
	$logo_for_menu = function_exists( 'mankai_portal_get_brand_logo_url' ) && mankai_portal_wp_changes_enabled() ? mankai_portal_get_brand_logo_url() : '';
	if ( '' !== $logo_for_menu ) {
		$menu_icon = 'none';
	} else {
		$menu_icon = $mod_sessions ? 'dashicons-camera' : 'dashicons-clipboard';
	}

	// Top-level menu - dispatches to Dashboard or Sessions
	// depending on query args (preserves all existing internal links).
	add_menu_page(
		'Mankai CRM',
		'Mankai CRM',
		'manage_options',
		'cp-ledger-portal',
		'mankai_portal_admin_dispatch',
		$menu_icon,
		58
	);

	// Dashboard as the first submenu (replaces the auto-generated duplicate)
	add_submenu_page( 'cp-ledger-portal', 'Dashboard', 'Dashboard', 'manage_options', 'cp-ledger-portal', 'mankai_portal_admin_dispatch' );

	if ( $mod_sessions ) {
		add_submenu_page( 'cp-ledger-portal', 'Sessions', 'Sessions', 'manage_options', 'cp-ledger-portal-sessions', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'cp-ledger-portal', 'Add Session', '&nbsp;&nbsp;↳ Add Session', 'manage_options', 'cp-ledger-portal-add-session', 'mankai_portal_admin_add_session_redirect' );
		add_submenu_page( 'cp-ledger-portal', 'Session Types', '&nbsp;&nbsp;↳ Session Types', 'manage_options', 'cp-ledger-portal-session-types', 'mankai_admin_portal_render_wp_admin_page' );
	}
	if ( $mod_galleries ) {
		add_submenu_page( 'cp-ledger-portal', 'Galleries', 'Galleries', 'manage_options', 'cp-ledger-portal-galleries', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( null, 'New Gallery', 'New Gallery', 'manage_options', 'cp-ledger-portal-add-gallery', 'mankai_portal_admin_add_gallery_redirect' );
	}
	if ( $mod_print ) {
		add_submenu_page( 'cp-ledger-portal', 'Print Shop', 'Print Shop', 'manage_options', 'cp-ledger-portal-print-orders', 'mankai_admin_portal_render_wp_admin_page' );
	}
	// Calendar / Forms were in both mode blocks. Appointment Types stay unregistered
	// until Prompt 15 redirects those URLs.
	add_submenu_page( 'cp-ledger-portal', 'Calendar', 'Calendar', 'manage_options', 'cp-ledger-portal-calendar', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'cp-ledger-portal', 'Forms', 'Forms', 'manage_options', 'cp-ledger-portal-forms', 'mankai_admin_portal_render_wp_admin_page' );

	// ── Shared: Quotes ──
	if ( ! mankai_portal_is_submenu_registered( 'cp-ledger-portal', 'cp-ledger-portal-quotes' ) ) {
		add_submenu_page( 'cp-ledger-portal', 'Quotes', 'Quotes', 'manage_options', 'cp-ledger-portal-quotes', 'mankai_admin_portal_render_wp_admin_page' );
	}

	// ── Shared: Finance ──
	add_submenu_page( 'cp-ledger-portal', 'Invoices', 'Invoices', 'manage_options', 'cp-ledger-portal-invoices', 'mankai_admin_portal_render_wp_admin_page' );
	// Bookkeeping submenu intentionally NOT registered here. The portal route
	// /mkportal/bookkeeping/ was removed; financial actions now live on the
	// Dashboard Actions slide-in + contextual buttons on Payment + Expense
	// records pages. Re-registering the wp-admin submenu would expose the
	// removed page through a back door.
	add_submenu_page( 'cp-ledger-portal', 'Payment records', 'Payment records', 'manage_options', 'cp-ledger-portal-payment-records', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'cp-ledger-portal', 'Expense records', 'Expense records', 'manage_options', 'cp-ledger-portal-expenses', 'mankai_admin_portal_render_wp_admin_page' );
	// Coupons / gift cards: no sidebar entry (bookmarks and internal links still work).
	add_submenu_page( null, 'Coupons', 'Coupons', 'manage_options', 'cp-ledger-portal-coupons', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( null, 'Gift Cards', 'Gift Cards', 'manage_options', 'cp-ledger-portal-gift-cards', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( null, '', '', 'manage_options', 'cp-ledger-portal-billing-status', 'mankai_portal_admin_billing_status_page' );

	// ── Shared: Config ──
	// Document templates: no sidebar entry (direct URL / form builder links still work).
	$mankai_doc_tpl_cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';
	add_submenu_page( null, 'Documents', 'Documents', $mankai_doc_tpl_cap, 'cp-ledger-portal-doc-templates', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'cp-ledger-portal', 'Workflows', 'Workflows', 'manage_options', 'cp-ledger-portal-workflows', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'cp-ledger-portal', 'Login Page', 'Login Page', 'manage_options', 'cp-ledger-portal-login', 'mankai_portal_admin_login_settings_page' );
	add_submenu_page( 'cp-ledger-portal', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'cp-ledger-portal-setup', 'mankai_portal_admin_setup_wizard_page' );
	add_submenu_page( null, 'Portal Foundation', 'Portal Foundation', 'manage_options', 'cp-ledger-portal-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );

	// ── Help (external link) ──
	add_submenu_page( 'cp-ledger-portal', 'Help & Docs', 'Help & Docs ↗', 'manage_options', 'cp-ledger-portal-help', 'mankai_portal_admin_help_redirect' );

	mankai_portal_maybe_collapse_unused_menus();
}

/**
 * Unsets gallery submenu entries when none are published, unless all menus are shown.
 *
 * @return void No return value.
 */
function mankai_portal_maybe_collapse_unused_menus() {
	if ( get_option( 'mankai_portal_show_all_menus' ) ) {
		return;
	}

	global $submenu;
	if ( empty( $submenu['cp-ledger-portal'] ) ) {
		return;
	}

	$collapsible = array();

	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$gallery_cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
		if ( (int) wp_count_posts( $gallery_cpt )->publish < 1 ) {
			$collapsible[] = 'cp-ledger-portal-galleries';
			$collapsible[] = 'cp-ledger-portal-add-gallery';
		}
	}

	if ( empty( $collapsible ) ) {
		return;
	}

	foreach ( $submenu['cp-ledger-portal'] as $idx => $item ) {
		if ( in_array( $item[2] ?? '', $collapsible, true ) ) {
			unset( $submenu['cp-ledger-portal'][ $idx ] );
		}
	}
}

/**
 * Dispatcher for the top-level cp-ledger-portal slug.
 *
 * If the URL contains session query args (edit, add, payment), delegate to
 * the sessions page callback so all existing internal links continue to
 * work. Otherwise show the dashboard.
 */
function mankai_portal_admin_dispatch() {
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: only chooses which screen to draw; this function saves nothing.
		$has_session_arg = ! empty( $_GET['cp_edit_session'] )
			|| ! empty( $_GET['cp_add_session'] )
			|| ! empty( $_GET['cp_quick_session'] )
			|| ! empty( $_GET['cp_session_payment'] )
			|| ! empty( $_GET['cp_session_post_update'] )
			|| ! empty( $_GET['cp_manage_session'] )
			|| ! empty( $_GET['cp_delete_session'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $has_session_arg ) {
			mankai_admin_portal_render_leftover_route( 'sessions' );
			return;
		}
	}
	mankai_portal_admin_dashboard_page();
}

/**
 * Prints the add-session redirect link and its redirect script.
 *
 * @return void No return value.
 */
function mankai_portal_admin_add_session_redirect() {
	$args = function_exists( 'mankai_portal_quick_create_module_deep_link_args' )
		? mankai_portal_quick_create_module_deep_link_args( 'session' )
		: array( 'cp_quick_session' => '1' );
	if ( empty( $args ) ) {
		$args = array( 'cp_add_session' => '1' );
	}
	$url = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'sessions', $args )
		: admin_url( 'admin.php?page=mankai&route=sessions&' . build_query( $args ) );
	echo '<p>Redirecting to <a data-cp-page-redirect href="' . esc_url( $url ) . '">Add Session</a>&hellip;</p>';
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}

/**
 * Prints the new-gallery redirect link and its redirect script.
 *
 * @return void No return value.
 */
function mankai_portal_admin_add_gallery_redirect() {
	$url = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'galleries', array( 'cp_add_gallery' => '1' ) )
		: admin_url( 'admin.php?page=mankai&route=galleries&cp_add_gallery=1' );
	echo '<p>Redirecting to <a data-cp-page-redirect href="' . esc_url( $url ) . '">New Gallery</a>&hellip;</p>';
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}

/**
 * Prints the documentation redirect link and its redirect script.
 *
 * @return void No return value.
 */
function mankai_portal_admin_help_redirect() {
	$url = function_exists( 'mankai_portal_get_docs_url' ) ? mankai_portal_get_docs_url() : ( defined( 'MANKAI_PORTAL_DOCS_URL' ) ? MANKAI_PORTAL_DOCS_URL : 'https://mankaicrm.com/docs/' );
	echo '<p>Redirecting to <a data-cp-page-redirect href="' . esc_url( $url ) . '">documentation</a>&hellip;</p>';
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}
