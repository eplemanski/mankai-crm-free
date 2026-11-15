<?php
/**
 * Settings tab slugs/labels (eager). Used by command palette and settings-panel.
 * The settings page body stays in settings.php (lazy, SLS-08).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings tab slugs in guided-completion order (mkportal Settings).
 *
 * The Gallery tab follows the galleries module dimmer, not portal_mode.
 *
 * @return string[]
 */
function mankai_admin_portal_settings_tabs_ordered() {
	/*
	 * Real pages only, in rail order. The rail's parent rows have no page of
	 * their own (mankai_admin_portal_settings_tab_aliases() sends each to its first
	 * child): Client Access (portal, login, routing), Booking (booking-page,
	 * cal-availability, cal-location; its slug is still `calendar`), Billing &
	 * Tax (invoicing-*), Gallery (gallery-*), Communications (comm-*) and
	 * Testimonials (testimonials-*). System Health's first child is the
	 * `system-health` route, so only Data management is listed here.
	 */
	$base = array( 'general', 'portal', 'login', 'routing', 'booking-page', 'cal-availability', 'cal-location', 'invoicing-invoices', 'invoicing-payment-plans', 'invoicing-tax', 'payments' );
	$tail = array( 'comm-smtp', 'comm-log', 'comm-chat', 'testimonials-incentives', 'testimonials-google' );
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$tail = array_merge( array( 'gallery-protection', 'gallery-upsell', 'gallery-shipping', 'gallery-uploads' ), $tail );
	}
	$tabs = array_merge( $base, $tail, array( 'import', 'data-management' ) );
	// A module's page goes right after the page it names (before Import when that page isn't there).
	foreach ( mankai_admin_portal_settings_module_pages() as $slug => $page ) {
		if ( ! in_array( $slug, $tabs, true ) ) {
			$at = array_search( (string) ( $page['after'] ?? '' ), $tabs, true );
			array_splice( $tabs, false === $at ? count( $tabs ) - 2 : $at + 1, 0, array( $slug ) );
		}
	}
	return $tabs;
}

/**
 * Settings pages a module adds, such as the Pro tips page: the one hook a module needs.
 *
 * Each entry of the `mankai_admin_portal_settings_module_pages` filter is slug => array:
 * - label (string): the page title, its rail row and its command palette entry.
 * - render (callable): prints the page inside the shared settings form; its fields
 *   save through the module's own hook on the settings save (wp_ajax_mankai_admin_portal_save_settings).
 * - after (string): the page it follows in the rail and the page order.
 * - parent (string): the rail row it nests under ('invoicing' for Billing & Tax).
 * - icon (string): inner SVG paths for its rail icon (24 viewBox, stroked like the rest).
 *
 * The tab order, the labels (so settings/<slug> links open it), the page map, the rail
 * registry and the rail icons read it. A built-in page's slug is never replaced.
 *
 * @return array<string,array<string,mixed>> Valid pages by slug.
 */
function mankai_admin_portal_settings_module_pages() {
	/**
	 * Filters the Settings pages modules add (see above for each entry's keys).
	 *
	 * @param array<string,array<string,mixed>> $pages Pages by slug.
	 */
	$pages = apply_filters( 'mankai_admin_portal_settings_module_pages', array() );
	$out   = array();
	foreach ( is_array( $pages ) ? $pages : array() as $slug => $page ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' !== $slug && is_array( $page ) && '' !== (string) ( $page['label'] ?? '' ) && is_callable( $page['render'] ?? null ) ) {
			$out[ $slug ] = $page;
		}
	}
	return $out;
}

/**
 * Human-readable tab labels for MkPortal Settings (single source for nav + guided “Next” hints).
 *
 * @return array<string,string>
 */
function mankai_admin_portal_settings_tab_labels() {
	/*
	 * Every slug a link may still carry, pages and parents alike. Parents and
	 * retired slugs (invoicing-plans, comm-style) redirect through
	 * mankai_admin_portal_settings_tab_aliases().
	 */
	$labels = array(
		'general'                 => __( 'General', 'mankai-crm' ),
		'access'                  => __( 'Client Access', 'mankai-crm' ),
		'portal'                  => __( 'Client portal', 'mankai-crm' ),
		'login'                   => __( 'Login page', 'mankai-crm' ),
		'routing'                 => __( 'Links & embeds', 'mankai-crm' ),
		'calendar'                => __( 'Booking', 'mankai-crm' ),
		'booking-page'            => __( 'Booking page', 'mankai-crm' ),
		'cal-availability'        => __( 'Availability', 'mankai-crm' ),
		'cal-location'            => __( 'Golden hour', 'mankai-crm' ),
		'invoicing'               => __( 'Billing & Tax', 'mankai-crm' ),
		'invoicing-invoices'      => __( 'Invoices & quotes', 'mankai-crm' ),
		'invoicing-plans'         => __( 'Invoices & quotes', 'mankai-crm' ),
		'invoicing-payment-plans' => __( 'Payment plans', 'mankai-crm' ),
		'invoicing-tax'           => __( 'Tax & currency', 'mankai-crm' ),
		'payments'                => __( 'Integrations', 'mankai-crm' ),
		'gallery'                 => __( 'Gallery', 'mankai-crm' ),
		'gallery-protection'      => __( 'Image protection', 'mankai-crm' ),
		'gallery-upsell'          => __( 'Upselling', 'mankai-crm' ),
		'gallery-shipping'        => __( 'Print shipping', 'mankai-crm' ),
		'gallery-uploads'         => __( 'Uploads', 'mankai-crm' ),
		'comm'                    => __( 'Email', 'mankai-crm' ),
		'comm-smtp'               => __( 'Email delivery', 'mankai-crm' ),
		'comm-style'              => __( 'Email delivery', 'mankai-crm' ),
		'comm-log'                => __( 'Delivery log', 'mankai-crm' ),
		'comm-chat'               => __( 'Chat assistant', 'mankai-crm' ),
		'testimonials'            => __( 'Testimonials', 'mankai-crm' ),
		'testimonials-incentives' => __( 'Thank-you reward', 'mankai-crm' ),
		'testimonials-google'     => __( 'Google review', 'mankai-crm' ),
		'import'                  => __( 'Import', 'mankai-crm' ),
		'data-management'         => __( 'Data management', 'mankai-crm' ),
	);

	// Rev 2.1 panel naming when the workspace switcher UI is enabled.
	if ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		&& mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		$labels['comm'] = __( 'Communications', 'mankai-crm' );
	}

	foreach ( mankai_admin_portal_settings_module_pages() as $slug => $page ) {
		$labels += array( $slug => (string) $page['label'] );
	}

	return $labels;
}

/**
 * The data assets/js/settings.js reads (window.cpSettings): where its requests go, their nonces, and its words.
 *
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_script_data() {
	return array(
		'ajaxUrl'             => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
		'testEmailNonce'      => wp_create_nonce( 'mankai_portal_wizard_test_email' ),
		'testConnectionNonce' => wp_create_nonce( 'mankai_portal_health_test' ),
		'i18n'                => array(
			'selectLogo'      => __( 'Choose your logo', 'mankai-crm' ),
			'selectLoginLogo' => __( 'Choose the login page logo', 'mankai-crm' ),
			'sending'         => __( 'Sending…', 'mankai-crm' ),
			'sendTest'        => __( 'Send a test', 'mankai-crm' ),
			'testing'         => __( 'Testing…', 'mankai-crm' ),
			'testFailed'      => __( 'The test didn’t run. Try again.', 'mankai-crm' ),
		),
		'useImage'            => __( 'Use this image', 'mankai-crm' ),
		'selectWatermark'     => __( 'Choose your watermark', 'mankai-crm' ),
	);
}

/**
 * Load the scripts every Settings page uses (the slide-in panels, settings.js and the media library) in the page
 * footer, with the data mankai_admin_portal_settings_print_script() prints: for a page the browser draws, which
 * has no Settings markup when the page loads (src/app/screen-data.php, mankai_app_reused_scripts()).
 *
 * @return void
 */
function mankai_admin_portal_settings_enqueue_scripts() {
	// Only a page with the Settings rail can be left for a Settings page in place: from anywhere else a visit to
	// Settings is a page load, which loads them then (the media library is heavy).
	$route = function_exists( 'mankai_app_mounted_route' ) ? (string) strtok( mankai_app_mounted_route(), '/' ) : 'settings';
	if ( ! function_exists( 'mankai_admin_portal_is_settings_layout_route' ) || ! mankai_admin_portal_is_settings_layout_route( $route ) ) {
		return;
	}
	wp_enqueue_media();
	// The page scripts start on markup drawn later through shell/legacy.js (pageScripts).
	$data = array(
		'mankai-settings'                       => array( 'cpSettings' => mankai_admin_portal_settings_script_data() ),
		'mankai-settings-watermark'             => array( 'cpSettingsWatermark' => array( 'live' => true ) ),
		'mankai-testimonial-incentive-settings' => array(),
		'mankai-gallery-expiry'                 => function_exists( 'mankai_portal_gallery_expiry_script_data' ) ? array( 'cpGalleryExpiry' => mankai_portal_gallery_expiry_script_data() ) : array(),
	);
	foreach ( mankai_admin_portal_settings_script_files() as $handle => $rel ) {
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( file_exists( $path ) ) {
			wp_enqueue_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ), true );
			if ( ! empty( $data[ $handle ] ) ) {
				wp_add_inline_script( $handle, mankai_portal_script_globals_js( $data[ $handle ] ), 'before' );
			}
		}
	}
}

/**
 * The script files a browser-drawn Settings page may need, by handle (the ones its PHP pages print in place).
 *
 * @return array<string,string> Handle => path from the plugin root.
 */
function mankai_admin_portal_settings_script_files() {
	return array(
		'mankai-settings-drawers'               => 'assets/js/settings-drawers.js',
		'mankai-settings'                       => 'assets/js/settings.js',
		'mankai-settings-watermark'             => 'assets/js/settings-watermark.js',
		'mankai-testimonial-incentive-settings' => 'assets/js/testimonial-incentive-settings.js',
		'mankai-gallery-expiry'                 => 'assets/js/gallery-expiry.js',
		'mankai-settings-availability'          => 'assets/js/settings-availability.js',
		// The Chat assistant page: its editor, the picture's More menu, the people picker, the personalities dialog and its slider.
		'mankai-guided-chat-wording'            => 'assets/js/guided-chat-wording.js',
		'mankai-more-menu'                      => 'assets/js/more-menu.js',
		'mankai-person-picker'                  => 'assets/js/person-picker.js',
		'mankai-choice-dialog'                  => 'assets/js/choice-dialog.js',
		'mankai-card-slider'                    => 'assets/js/card-slider.js',
	);
}

/**
 * MkPortal: sticky shell context bar for Settings.
 *
 * Shared by both settings surfaces — /mkportal/settings (all cps_tab) and the
 * Website hub (/mkportal/website, all mkws) — so the two read as one page.
 * Lives here rather than in settings.php because that file is lazy-loaded for
 * the `settings` route only; this one is eager (see shell/loader.php).
 *
 * Center: active tab title. Right: submit for the single canonical form when one
 * exists (main ajax form or a tab admin-post form). Tabs with multiple section
 * forms (Photography, Calendar) omit the bar save - section actions stay
 * authoritative.
 *
 * @param array<string, mixed> $args { Settings shell command bar options.
 *     @type string $tab_label Active tab label.
 *     @type bool   $show_save Whether to render primary save.
 *     @type string $form_id   Target form id for submit (empty when no bar save).
 *     @type string $save_label Primary button text.
 *     @type string $save_id    Optional id for the submit button.
 *     @type string $context    data-cp-shell-context value. Default portal-settings.
 *     @type string $pre_save_html Trusted, already-escaped markup rendered in the
 *                                 actions rail immediately left of the primary save.
 *                                 Callers use it for per-tab controls (Login Page
 *                                 puts its on/off toggle here); form inputs inside
 *                                 it must carry form="<form_id>" because the bar is
 *                                 rendered by the shell, outside the page form.
 * }
 */
function mankai_portal_admin_register_settings_shell_command_bar( array $args ) {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$a = wp_parse_args(
		$args,
		array(
			'tab_label'     => '',
			'show_save'     => false,
			'form_id'       => '',
			'save_label'    => __( 'Save settings', 'mankai-crm' ),
			'save_id'       => '',
			'context'       => 'portal-settings',
			'pre_save_html' => '',
		)
	);

	$tab_label = is_string( $a['tab_label'] ) ? $a['tab_label'] : '';
	$form_id   = is_string( $a['form_id'] ) ? $a['form_id'] : '';
	$save_id   = is_string( $a['save_id'] ) ? $a['save_id'] : '';
	$show_save = (bool) $a['show_save'] && '' !== $form_id;
	$context   = sanitize_key( (string) $a['context'] );
	if ( '' === $context ) {
		$context = 'portal-settings';
	}

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--portal-settings-hub cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="' . esc_attr( $context ) . '">';
	echo '<div class="cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked">';
	echo '<div class="cp-hub-shell-row cp-hub-shell-row--title">';
	echo '<div class="cp-projects-shell-title-rail">';

	echo '<div class="cp-projects-shell-title-rail__lead cp-ap-hub-back-to-dashboard-wrap">';
	if ( function_exists( 'mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link' ) ) {
		mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link();
	}
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-projects-shell-heading-row">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( '' !== $tab_label ? $tab_label : __( 'Settings', 'mankai-crm' ) ) . '</span>';
	echo '</span>';
	echo '</div>';

	echo '<div class="cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions">';
	$pre_save_html = is_string( $a['pre_save_html'] ) ? $a['pre_save_html'] : '';
	if ( '' !== $pre_save_html ) {
		echo $pre_save_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-escaped markup, same-request PHP output.
	}
	if ( $show_save ) {
		echo '<button type="submit" form="' . esc_attr( $form_id ) . '"' . ( '' !== $save_id ? ' id="' . esc_attr( $save_id ) . '"' : '' ) . ' class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta cp-cps-shell-save">';
		echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span>';
		echo '<span class="cp-ap-context-command-bar__label">' . esc_html( (string) $a['save_label'] ) . '</span></button>';
	}
	echo '</div>';

	echo '</div>';
	echo '</div>';
	echo '</div>';
	echo '</div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}
