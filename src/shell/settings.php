<?php
/**
 * Settings (route `settings`): the frame every Settings page shares.
 *
 * The command bar (the page title and Save), the one form most pages post
 * through (admin-ajax action mankai_admin_portal_save_settings, saved by
 * settings-save.php), and the dispatch to each page's renderer:
 *
 *   settings-pages/general.php        General
 *   settings-pages/client-access.php  Client portal, Links & embeds
 *   settings-pages/login-page.php     Login page
 *   settings-pages/booking.php        Booking page, Availability, Golden hour
 *   settings-invoicing-panel.php      Invoices & quotes, Payment plans, Tax & currency
 *   settings-pages/integrations.php   Integrations
 *   settings-pages/gallery.php        Image protection, Upselling, Print shipping
 *   settings-pages/system.php         Data management
 *
 * Communications (features/comm-settings/settings-pages.php and
 * features/conversations/widget-settings.php), Testimonials
 * (features/website/testimonial-incentive-settings.php) and Import
 * (features/import/clients-import.php) live with their features. Every page is
 * built from the parts in settings-kit.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_admin_portal_settings_tabs_ordered' ) ) {
	require_once __DIR__ . '/settings-tabs.php';
}
require_once __DIR__ . '/settings-kit.php';
require_once __DIR__ . '/settings-scripts.php';
require_once __DIR__ . '/settings-save.php';
require_once __DIR__ . '/settings-invoicing-panel.php';
require_once __DIR__ . '/settings-pages/billing.php';
require_once __DIR__ . '/settings-pages/payment-plans.php';
require_once __DIR__ . '/settings-pages/general.php';
require_once __DIR__ . '/settings-pages/client-access.php';
require_once __DIR__ . '/settings-pages/login-page.php';
require_once __DIR__ . '/settings-pages/login-nodes.php';
require_once __DIR__ . '/settings-pages/booking-nodes.php';
require_once __DIR__ . '/settings-pages/booking.php';
require_once __DIR__ . '/settings-pages/booking-page.php';
require_once __DIR__ . '/settings-pages/integrations.php';
require_once __DIR__ . '/settings-pages/gallery.php';
require_once __DIR__ . '/settings-pages/gallery-sales.php';
require_once __DIR__ . '/settings-pages/gallery-protection.php';
require_once __DIR__ . '/settings-pages/gallery-watermark.php';
require_once __DIR__ . '/settings-pages/system.php';
require_once dirname( __DIR__ ) . '/features/comm-settings/settings-pages.php';
require_once dirname( __DIR__ ) . '/features/website/testimonial-incentive-settings.php';
require_once dirname( __DIR__ ) . '/features/website/testimonial-google-settings.php';

/**
 * Every Settings page: its renderer, and which form its Save submits.
 *
 * `form` is `main` (the shared settings form, the default), `own` (the page
 * renders its own form, `form_id`) or `none` (nothing to save). `wide` pages
 * use the wider column (the delivery log table).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_admin_portal_settings_pages() {
	$pages = array(
		'general'                 => array( 'render' => 'mankai_admin_portal_settings_render_general' ),
		'portal'                  => array( 'render' => 'mankai_admin_portal_settings_render_portal' ),
		'login'                   => array( 'render' => 'mankai_admin_portal_settings_render_login' ),
		'routing'                 => array( 'render' => 'mankai_admin_portal_settings_render_links' ),
		'booking-page'            => array( 'render' => 'mankai_admin_portal_settings_render_booking_page' ),
		'cal-availability'        => array(
			'render'    => 'mankai_admin_portal_render_settings_cal_availability',
			'form'      => 'own',
			'form_id'   => 'cp-portal-settings-cal-availability-form',
			'ajax_save' => true,
		),
		'cal-location'            => array(
			'render'  => 'mankai_admin_portal_settings_render_golden_hour',
			'form'    => 'own',
			'form_id' => 'cp-portal-settings-calendar-form',
		),
		'invoicing-invoices'      => array( 'render' => 'mankai_admin_portal_settings_render_invoices_quotes' ),
		'invoicing-payment-plans' => array( 'render' => 'mankai_admin_portal_settings_render_payment_plans' ),
		'invoicing-tax'           => array( 'render' => 'mankai_admin_portal_settings_render_tax_currency' ),
		'payments'                => array( 'render' => 'mankai_admin_portal_settings_render_integrations' ),
		'gallery-protection'      => array( 'render' => 'mankai_admin_portal_settings_render_gallery_protection' ),
		'gallery-upsell'          => array( 'render' => 'mankai_admin_portal_settings_render_gallery_upsell' ),
		'gallery-shipping'        => array( 'render' => 'mankai_admin_portal_settings_render_gallery_shipping' ),
		'gallery-uploads'         => array( 'render' => 'mankai_admin_portal_settings_render_gallery_uploads' ),
		'comm-smtp'               => array(
			'render' => 'mankai_comm_settings_render_smtp_page',
			'form'   => 'none',
		),
		'comm-log'                => array(
			'render' => 'mankai_comm_settings_render_log_page',
			'form'   => 'none',
			'wide'   => true,
		),
		'comm-chat'               => array(
			'render'  => 'mankai_comm_settings_render_chat_page',
			'form'    => 'own',
			'form_id' => 'cp-conv-widget-settings-form',
		),
		'testimonials-incentives' => array( 'render' => 'mankai_website_render_testimonial_incentive_settings_tab' ),
		'testimonials-google'     => array( 'render' => 'mankai_website_render_testimonial_google_review_settings_tab' ),
		'import'                  => array(
			'render' => 'mankai_import_render_clients_tab',
			'form'   => 'none',
		),
		'data-management'         => array( 'render' => 'mankai_admin_portal_settings_render_data_management' ),
	);
	// Pages a module adds post through the shared form (settings-tabs.php).
	foreach ( mankai_admin_portal_settings_module_pages() as $slug => $page ) {
		$pages += array( $slug => array( 'render' => $page['render'] ) );
	}
	return $pages;
}

/**
 * The Settings page in view (a live page slug, General when unknown).
 *
 * @return string
 */
function mankai_admin_portal_settings_active_tab() {
	$tab = sanitize_key( wp_unslash( $_GET['cps_tab'] ?? 'general' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page to show.
	return in_array( $tab, mankai_admin_portal_settings_tabs_ordered(), true ) ? $tab : 'general';
}

/**
 * Put the page title and its Save button in the shell command bar.
 *
 * The Login page also puts its on/off switch there, left of Save. The bar is
 * printed outside the page's form, so that switch posts with form="...".
 *
 * @param string              $tab  Active page slug.
 * @param array<string,mixed> $page The page's entry in mankai_admin_portal_settings_pages().
 * @return void
 */
function mankai_admin_portal_settings_register_command_bar( $tab, array $page ) {
	$form   = (string) ( $page['form'] ?? 'main' );
	$labels = mankai_admin_portal_settings_tab_labels();
	$args   = array(
		'tab_label' => $labels[ $tab ] ?? $tab,
		'show_save' => 'none' !== $form,
		'form_id'   => 'main' === $form ? 'cp-portal-settings-form' : (string) ( $page['form_id'] ?? '' ),
	);

	if ( 'login' === $tab ) {
		$switch = mankai_admin_portal_settings_login_bar_switch();
		ob_start();
		echo '<label class="cps-cmdbar-toggle" for="cps-login-enabled">';
		echo '<span class="cps-cmdbar-toggle__label">' . esc_html( $switch['label'] ) . '</span>';
		echo '<input type="hidden" name="cps[login_enabled]" value="0" form="cp-portal-settings-form" />';
		echo '<input type="checkbox" id="cps-login-enabled" name="cps[login_enabled]" value="1" form="cp-portal-settings-form"' . checked( $switch['checked'], true, false ) . ' role="switch" />';
		echo '<span class="cps-cmdbar-toggle__track" aria-hidden="true"></span>';
		echo '</label>';
		$args['pre_save_html'] = (string) ob_get_clean();
	}

	mankai_portal_admin_register_settings_shell_command_bar( $args );
}

/**
 * Settings route callback: the frame, then the active page.
 *
 * @return void
 */
function mankai_admin_portal_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$pages = mankai_admin_portal_settings_pages();
	$tab   = mankai_admin_portal_settings_active_tab();
	$page  = $pages[ $tab ] ?? $pages['general'];
	$form  = (string) ( $page['form'] ?? 'main' );
	$shell = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_set_context_command_bar' );

	if ( $shell ) {
		mankai_admin_portal_settings_register_command_bar( $tab, $page );
	}

	$wrap = 'cp-settings-portal-page admin-page-layout cp-settings-shell cp-sv-form-shell cp-settings-portal-page--flat cps-tab-' . $tab;
	// A page with a Save asks before it is left with unsaved edits; Availability saves with AJAX, so it turns clean on the answer.
	$guard = 'none' === $form ? '' : mankai_portal_unsaved_guard_attrs( array( 'save_event' => ! empty( $page['ajax_save'] ) ) );
	echo '<div class="' . esc_attr( $wrap . ( $shell ? ' cp-settings-portal-page--shell-command-bar' : '' ) ) . '"' . $guard . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	if ( ! $shell ) {
		mankai_admin_portal_settings_render_fallback_head( $tab );
	}

	echo '<div class="' . esc_attr( 'cps-page' . ( ! empty( $page['wide'] ) ? ' cps-page--wide' : '' ) ) . '">';
	if ( 'main' === $form ) {
		echo '<form id="cp-portal-settings-form" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" enctype="multipart/form-data">';
		wp_nonce_field( 'mankai_admin_portal_settings', 'cp_admin_portal_settings_nonce' );
		echo '<input type="hidden" name="action" value="mankai_admin_portal_save_settings" />';
		echo '<input type="hidden" name="cps[_tab]" value="' . esc_attr( $tab ) . '" />';
	}

	if ( is_callable( $page['render'] ) ) {
		call_user_func( $page['render'], $shell );
	}

	if ( 'main' === $form ) {
		if ( ! $shell ) {
			echo '<p class="cps-fallback-save"><button type="submit" class="crm-btn crm-btn--success">' . esc_html__( 'Save settings', 'mankai-crm' ) . '</button></p>';
		}
		echo '</form>';
	}
	if ( 'payments' === $tab ) {
		mankai_admin_portal_settings_render_calendar_regen_form();
	}
	echo '<div class="cps-drawer-backdrop" data-cps-drawer-backdrop hidden></div>';
	echo '</div></div>';

	mankai_admin_portal_settings_print_script();
}

/**
 * Title and page tabs for a Settings page drawn without the shell command
 * bar and rail (the workspace switcher turned off).
 *
 * @param string $tab Active page slug.
 * @return void
 */
function mankai_admin_portal_settings_render_fallback_head( $tab ) {
	$labels = mankai_admin_portal_settings_tab_labels();
	echo '<div class="crm-page-head cps-settings-page-head"><div class="crm-page-head__lead">';
	echo '<h1 class="crm-page-head__title">' . esc_html__( 'Settings', 'mankai-crm' ) . '</h1>';
	echo '</div></div>';
	echo '<nav class="cps-tabs cp-admin-pill-tabs" aria-label="' . esc_attr__( 'Settings pages', 'mankai-crm' ) . '">';
	foreach ( mankai_admin_portal_settings_tabs_ordered() as $slug ) {
		$class = 'cps-tab cp-admin-pill-tab' . ( $slug === $tab ? ' is-active' : '' );
		echo '<a href="' . esc_url( mankai_admin_portal_get_settings_tab_url( $slug ) ) . '" class="' . esc_attr( $class ) . '"' . ( $slug === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $labels[ $slug ] ?? $slug ) . '</a>';
	}
	echo '</nav>';
}
