<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a submenu slug is already registered under the Mankai top-level menu.
 * Prevents duplicate `add_submenu_page` notices when multiple loaders run.
 *
 * @param string $parent_slug Parent menu slug (e.g. mankai-crm-menu).
 * @param string $menu_slug   Submenu slug (e.g. mankai-crm-menu-quotes).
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
	if ( 'mankai-crm-menu-portal-foundation' !== $page ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$redirect = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'settings' )
		: admin_url( 'admin.php?page=mankai-crm-menu-setup' );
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
		'mankai-crm-menu',
		'mankai_portal_admin_dispatch',
		$menu_icon,
		58
	);

	// Dashboard as the first submenu (replaces the auto-generated duplicate)
	add_submenu_page( 'mankai-crm-menu', __( 'Dashboard', 'mankai-crm' ), __( 'Dashboard', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu', 'mankai_portal_admin_dispatch' );

	if ( $mod_sessions ) {
		add_submenu_page( 'mankai-crm-menu', __( 'Sessions', 'mankai-crm' ), __( 'Sessions', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-sessions', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( 'mankai-crm-menu', __( 'Add Session', 'mankai-crm' ), '&nbsp;&nbsp;↳ ' . __( 'Add Session', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-add-session', 'mankai_portal_admin_add_session_redirect' );
		add_submenu_page( 'mankai-crm-menu', __( 'Session Types', 'mankai-crm' ), '&nbsp;&nbsp;↳ ' . __( 'Session Types', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-session-types', 'mankai_admin_portal_render_wp_admin_page' );
	}
	if ( $mod_galleries ) {
		add_submenu_page( 'mankai-crm-menu', __( 'Galleries', 'mankai-crm' ), __( 'Galleries', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-galleries', 'mankai_admin_portal_render_wp_admin_page' );
		add_submenu_page( '', __( 'New Gallery', 'mankai-crm' ), __( 'New Gallery', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-add-gallery', 'mankai_portal_admin_add_gallery_redirect' );
	}
	if ( $mod_print ) {
		add_submenu_page( 'mankai-crm-menu', __( 'Print Shop', 'mankai-crm' ), __( 'Print Shop', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-print-orders', 'mankai_admin_portal_render_wp_admin_page' );
	}
	// Calendar / Forms were in both mode blocks. Appointment Types stay unregistered
	// until Prompt 15 redirects those URLs.
	add_submenu_page( 'mankai-crm-menu', __( 'Calendar', 'mankai-crm' ), __( 'Calendar', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-calendar', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'mankai-crm-menu', __( 'Forms', 'mankai-crm' ), __( 'Forms', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-forms', 'mankai_admin_portal_render_wp_admin_page' );

	// ── Shared: Quotes ──
	if ( ! mankai_portal_is_submenu_registered( 'mankai-crm-menu', 'mankai-crm-menu-quotes' ) ) {
		add_submenu_page( 'mankai-crm-menu', __( 'Quotes', 'mankai-crm' ), __( 'Quotes', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-quotes', 'mankai_admin_portal_render_wp_admin_page' );
	}

	// ── Shared: Finance ──
	add_submenu_page( 'mankai-crm-menu', __( 'Invoices', 'mankai-crm' ), __( 'Invoices', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-invoices', 'mankai_admin_portal_render_wp_admin_page' );
	// Bookkeeping submenu intentionally NOT registered here. The portal route
	// /mkportal/bookkeeping/ was removed; financial actions now live on the
	// Dashboard Actions slide-in + contextual buttons on Payment + Expense
	// records pages. Re-registering the wp-admin submenu would expose the
	// removed page through a back door.
	add_submenu_page( 'mankai-crm-menu', __( 'Payment records', 'mankai-crm' ), __( 'Payment records', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-payment-records', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'mankai-crm-menu', __( 'Expense records', 'mankai-crm' ), __( 'Expense records', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-expenses', 'mankai_admin_portal_render_wp_admin_page' );
	// Coupons / gift cards: no sidebar entry (bookmarks and internal links still work).
	add_submenu_page( '', __( 'Coupons', 'mankai-crm' ), __( 'Coupons', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-coupons', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( '', __( 'Gift Cards', 'mankai-crm' ), __( 'Gift Cards', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-gift-cards', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( '', '', '', 'manage_options', 'mankai-crm-menu-billing-status', 'mankai_portal_admin_billing_status_page' );

	// ── Shared: Config ──
	// Document templates: no sidebar entry (direct URL / form builder links still work).
	$mankai_doc_tpl_cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';
	add_submenu_page( '', __( 'Documents', 'mankai-crm' ), __( 'Documents', 'mankai-crm' ), $mankai_doc_tpl_cap, 'mankai-crm-menu-doc-templates', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'mankai-crm-menu', __( 'Workflows', 'mankai-crm' ), __( 'Workflows', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-workflows', 'mankai_admin_portal_render_wp_admin_page' );
	add_submenu_page( 'mankai-crm-menu', __( 'Login Page', 'mankai-crm' ), __( 'Login Page', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-login', 'mankai_portal_admin_login_settings_page' );
	add_submenu_page( 'mankai-crm-menu', __( 'Setup Wizard', 'mankai-crm' ), __( 'Setup Wizard', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-setup', 'mankai_portal_admin_setup_wizard_page' );
	add_submenu_page( '', __( 'Portal Foundation', 'mankai-crm' ), __( 'Portal Foundation', 'mankai-crm' ), 'manage_options', 'mankai-crm-menu-portal-foundation', 'mankai_portal_admin_portal_foundation_page' );

	// ── Help (external link) ──
	add_submenu_page( 'mankai-crm-menu', __( 'Help & Docs', 'mankai-crm' ), __( 'Help & Docs', 'mankai-crm' ) . ' ↗', 'manage_options', 'mankai-crm-menu-help', 'mankai_portal_admin_help_redirect' );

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
	if ( empty( $submenu['mankai-crm-menu'] ) ) {
		return;
	}

	$collapsible = array();

	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$gallery_cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
		if ( (int) wp_count_posts( $gallery_cpt )->publish < 1 ) {
			$collapsible[] = 'mankai-crm-menu-galleries';
			$collapsible[] = 'mankai-crm-menu-add-gallery';
		}
	}

	if ( empty( $collapsible ) ) {
		return;
	}

	foreach ( $submenu['mankai-crm-menu'] as $idx => $item ) {
		if ( in_array( $item[2] ?? '', $collapsible, true ) ) {
			unset( $submenu['mankai-crm-menu'][ $idx ] );
		}
	}
}

/**
 * Dispatcher for the top-level mankai-crm-menu slug.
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
 * Prints the "Redirecting to ..." line of a page that only forwards to the CRM, with its link.
 *
 * @param string $url   Where the link goes.
 * @param string $label The name of the page the link opens.
 * @return void
 */
function mankai_portal_print_page_redirect( $url, $label ) {
	$link = '<a data-cp-page-redirect href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	/* translators: %s: the name of the page being opened, as a link */
	$line = sprintf( __( 'Redirecting to %s&hellip;', 'mankai-crm' ), $link );
	echo '<p>' . wp_kses(
		$line,
		array(
			'a' => array(
				'data-cp-page-redirect' => array(),
				'href'                  => array(),
			),
		)
	) . '</p>';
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
	mankai_portal_print_page_redirect( $url, __( 'Add Session', 'mankai-crm' ) );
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
	mankai_portal_print_page_redirect( $url, __( 'New Gallery', 'mankai-crm' ) );
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}

/**
 * Prints the documentation redirect link and its redirect script.
 *
 * @return void No return value.
 */
function mankai_portal_admin_help_redirect() {
	$url = function_exists( 'mankai_portal_get_docs_url' ) ? mankai_portal_get_docs_url() : ( defined( 'MANKAI_PORTAL_DOCS_URL' ) ? MANKAI_PORTAL_DOCS_URL : 'https://mankaicrm.com/docs/' );
	mankai_portal_print_page_redirect( $url, __( 'documentation', 'mankai-crm' ) );
	mankai_portal_print_script_file( 'mankai-admin-page-redirect', 'assets/js/admin-page-redirect.js' );
}
