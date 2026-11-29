<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/defaults-theme.php';
require_once __DIR__ . '/defaults-session-types.php';

/**
 * Whether the USD-only launch lock is active.
 *
 * {@see MANKAI_PORTAL_LAUNCH_USD_ONLY} - docblock there explains how to disable and reversibility (full currency list + settings UI).
 *
 * @return bool
 */
function mankai_portal_launch_usd_only() {
	return (bool) apply_filters(
		'mankai_portal_launch_usd_only',
		defined( 'MANKAI_PORTAL_LAUNCH_USD_ONLY' ) && MANKAI_PORTAL_LAUNCH_USD_ONLY
	);
}

/**
 * Whether the curated 2-decimal-currency launch allowlist is active.
 *
 * {@see MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY} - docblock there explains why
 * (zero and three decimal minor units are mis-converted for Stripe/PayPal and in
 * several other call sites), how to disable it, and reversibility.
 *
 * @return bool
 */
function mankai_portal_launch_2_decimal_currencies_only() {
	return (bool) apply_filters(
		'mankai_portal_launch_2_decimal_currencies_only',
		defined( 'MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY' ) && MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY
	);
}

// Default settings structures.

/**
 * Returns the default document items for a new portal.
 *
 * @return array<int, array<string, mixed>> Default document rows.
 */
function mankai_portal_portal_foundation_default_document_items() {
	return array(
		array(
			'key'         => 'intake_summary_url',
			'label'       => mankai_portal_default_shell_word( 'doc_intake_summary_url' ),
			'description' => '',
			'order'       => 10,
		),
		array(
			'key'         => 'project_pricing_guide',
			'label'       => mankai_portal_default_shell_word( 'doc_project_pricing_guide' ),
			'description' => '',
			'order'       => 20,
		),
		array(
			'key'         => 'contract_url',
			'label'       => mankai_portal_default_shell_word( 'doc_contract_url' ),
			'description' => '',
			'order'       => 30,
		),
		array(
			'key'         => 'project_url',
			'label'       => mankai_portal_default_shell_word( 'doc_project_url' ),
			'description' => '',
			'order'       => 40,
		),
		array(
			'key'         => 'handover_credentials_url',
			'label'       => mankai_portal_default_shell_word( 'doc_handover_credentials_url' ),
			'description' => '',
			'order'       => 50,
		),
	);
}

/**
 * Returns the default shell menu items for the portal foundation.
 *
 * @return array<int, array<string, mixed>> Default shell menu rows.
 */
function mankai_portal_portal_foundation_default_shell_menu_items() {
	// Developer / designer: Dashboard, Sessions, Invoices. Documents live on the session.
	return array(
		array(
			'key'     => 'dashboard',
			'label'   => mankai_portal_default_shell_word( 'menu_dashboard' ),
			'icon'    => 'dashicons-layout',
			'order'   => 10,
			'enabled' => 1,
		),
		array(
			'key'     => 'sessions',
			'label'   => mankai_portal_default_shell_word( 'menu_sessions' ),
			'icon'    => 'dashicons-camera',
			'order'   => 20,
			'enabled' => 1,
		),
		array(
			'key'     => 'billing',
			'label'   => mankai_portal_default_shell_word( 'menu_billing' ),
			'icon'    => 'dashicons-money-alt',
			'order'   => 30,
			'enabled' => 1,
		),
	);
}

/**
 * Recommended feature toggles for a fresh install.
 *
 * Was a two-branch table until PRM-14 retired `developer`. The argument is kept
 * because callers still pass a mode, but there is only one answer now.
 *
 * @param string $mode Unused. Retained for call-site compatibility.
 * @return array<string,int>
 */
function mankai_portal_get_mode_feature_defaults( $mode = 'photographer' ) {
	unset( $mode );
	return array(
		'pricing_billing' => 1,
		'financing'       => 0,
		'documents'       => 1,
		'notifications'   => 1,
		'support'         => 1,
		'transactions'    => 1,
		'sessions'        => 1,
		'galleries'       => 1,
		'print_shop'      => 1,
	);
}

/**
 * Recommended client-portal menu for a fresh install.
 *
 * Dashboard, Sessions, Print Orders, Invoices. Documents live on the session.
 *
 * @param string $mode Unused. Retained for call-site compatibility.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_get_mode_menu_defaults( $mode = 'photographer' ) {
	unset( $mode );
	return array(
		array(
			'key'     => 'dashboard',
			'label'   => mankai_portal_default_shell_word( 'menu_dashboard' ),
			'icon'    => 'dashicons-calendar-alt',
			'order'   => 10,
			'enabled' => 1,
		),
		array(
			'key'     => 'sessions',
			'label'   => mankai_portal_default_shell_word( 'menu_sessions' ),
			'icon'    => 'dashicons-camera',
			'order'   => 20,
			'enabled' => 1,
		),
		array(
			'key'     => 'print_shop',
			'label'   => mankai_portal_default_shell_word( 'menu_print_shop' ),
			'icon'    => 'dashicons-printer',
			'order'   => 40,
			'enabled' => 1,
		),
		array(
			'key'     => 'billing',
			'label'   => mankai_portal_default_shell_word( 'menu_billing' ),
			'icon'    => 'dashicons-money-alt',
			'order'   => 50,
			'enabled' => 1,
		),
	);
}

/**
 * Default payment plan presets (portal foundation settings). Each row maps to session meta:
 * payment_mode, deposit_percent, plan_months, finance_charge_percent.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_default_payment_plan_presets() {
	return array(
		array(
			'key'                    => 'pay_in_full',
			'label'                  => mankai_portal_default_plan_label( 'pay_in_full' ),
			'payment_mode'           => 'pay_in_full',
			'deposit_percent'        => '0',
			'plan_months'            => 0,
			'finance_charge_percent' => '0',
		),
		array(
			'key'                    => 'deposit_25_12',
			'label'                  => mankai_portal_default_plan_label( 'deposit_25_12' ),
			'payment_mode'           => 'deposit_and_plan',
			'deposit_percent'        => '25',
			'plan_months'            => 12,
			'finance_charge_percent' => '0',
		),
		array(
			'key'                    => 'deposit_50_6',
			'label'                  => mankai_portal_default_plan_label( 'deposit_50_6' ),
			'payment_mode'           => 'deposit_and_plan',
			'deposit_percent'        => '50',
			'plan_months'            => 6,
			'finance_charge_percent' => '0',
		),
		array(
			'key'                    => 'deposit_30_10_finance_5',
			'label'                  => mankai_portal_default_plan_label( 'deposit_30_10_finance_5' ),
			'payment_mode'           => 'deposit_and_plan',
			'deposit_percent'        => '30',
			'plan_months'            => 10,
			'finance_charge_percent' => '5',
		),
	);
}

/**
 * Returns the default portal foundation settings for a new install.
 *
 * @return array<string, mixed> Foundation settings for a new install.
 */
function mankai_portal_get_portal_foundation_defaults() {
	return array(
		// Stored for one release so unsanitized reads are photography-first.
		// Not product identity in UI (Prompts 5–6). Prompt 3 migrate stamps
		// existing sites before these defaults can fill missing keys.
		'portal_mode'             => 'photographer',
		'currency'                => 'USD',
		'theme'                   => mankai_portal_get_default_foundation_theme(),
		'routing'                 => array(
			'base_slug' => 'account',
		),
		'features'                => array_merge(
			array(
				'enhanced_navigation' => 1,
			),
			mankai_portal_get_mode_feature_defaults( 'photographer' )
		),
		'documents'               => array(
			'items' => mankai_i18n_with( 'client', 'mankai_portal_portal_foundation_default_document_items' ),
		),
		'booking'                 => array(
			'base_slug'                                   => 'book',
			'default_redirect'                            => '',
			'gc_slug'                                     => 'gift-cards',
			// Heading and intro of the public `/book/` services page.
			'services_title'                              => mankai_i18n_with( 'client', static fn() => __( 'Book a session', 'mankai-crm' ) ),
			'services_intro'                              => '',
			/**
			 * For pay-in-full and deposit/retainer sessions (not milestone invoices): if a
			 * remainder remains, staff start asking this many days before the session.
			 * Overdue is the day after the session date unless next_due_date_override is set.
			 */
			'pay_in_full_balance_due_days_before_session' => 14,
		),
		'shell'                   => array(
			'brand_text'          => '',
			'logo_url'            => '',
			'logo_url_light'      => '',
			'show_menu_labels'    => 1,
			'avatar_behavior'     => 'initials',
			'show_logout'         => 1,
			'sidebar_cta_enabled' => 1,
			'sidebar_cta_text'    => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'sidebar_cta_text' ) ),
			'sidebar_cta_url'     => '',
			'sidebar_cta_subtext' => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'sidebar_cta_subtext' ) ),
			'support_cta_kicker'  => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'support_cta_kicker' ) ),
			'support_cta_heading' => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'support_cta_heading' ) ),
			'support_cta_subtext' => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'support_cta_subtext' ) ),
			'support_cta_btn'     => mankai_i18n_with( 'client', static fn() => mankai_portal_default_shell_word( 'support_cta_btn' ) ),
			'support_cta_image'   => ( defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : '' ) . 'assets/img/support-banner-default.jpg',
			// New installs: Sessions menu key. Existing photographer sites remap
			// stored projects+Sessions rows in mankai_portal_shell_menu_items_from_modules.
			'menu_items'          => mankai_i18n_with( 'client', 'mankai_portal_get_mode_menu_defaults' ),
		),
		'session_types'           => mankai_portal_get_default_session_types(),
		'session_type_categories' => mankai_i18n_with( 'client', 'mankai_portal_get_default_session_type_categories' ),
		'payment_plan_presets'    => mankai_i18n_with( 'client', 'mankai_portal_get_default_payment_plan_presets' ),
		'invoicing'               => mankai_portal_get_default_invoicing_settings(),
		'form_styles'             => array(
			'accent_color'  => '',
			'border_radius' => '8',
			'button_style'  => 'filled',
		),
		'gift_cards'              => array(
			'accent' => '#0a0a0a',
		),
		'support_page'            => mankai_portal_get_support_page_defaults(),
		'show_diag_banner'        => 0,
	);
}

/**
 * Defaults for the `invoicing` settings group (Settings > Billing & Tax).
 *
 * Sanitized by mankai_portal_sanitize_foundation_invoicing() (core/settings-invoicing.php).
 *
 * @return array<string,mixed>
 */
function mankai_portal_get_default_invoicing_settings() {
	return array(
		/**
		 * Appointment fee invoice lines: both (legacy) | session_only | none.
		 * - both: sync fee row onto session + project bills when applicable.
		 * - session_only: never add fee to project invoices (fees not tied to project totals).
		 * - none: do not add fee lines to entity invoices (use standalone / payments only).
		 */
		'appointment_fee_line_mode'      => 'both',
		/** Percent 0–100; line amounts are pre-tax. */
		'sales_tax_rate_percent'         => '0',
		'sales_tax_label'                => mankai_i18n_with( 'client', static fn() => __( 'Sales tax', 'mankai-crm' ) ),
		/** Default days after milestone-invoice generation (site timezone) for `next_due_date_override`; 0 = leave unset. */
		'milestone_invoice_net_due_days' => 30,
		/** Standalone invoices without their own due date are due this many days after issue (0-365). */
		'invoice_due_days'               => 14,
		/** Quotes without their own valid-until date stay valid this many days after they're sent (0-365, 0 = no end). */
		'quote_valid_days'               => 30,
		/**
		 * Automatic payment reminders (shared/payment-reminder-ladder.php): a
		 * reminder `days_before` the due date (0 = none), one on it, then one on
		 * each of `late_days` after it. A site that already had sessions or
		 * invoices starts with them off (shared/payment-reminder-setup.php).
		 */
		'reminders'                      => array(
			'enabled'     => 1,
			'days_before' => 3,
			'late_days'   => array( 3, 7, 14 ),
		),
		/**
		 * Legal details printed on invoices, quotes and reports (Settings > General > Legal details).
		 * The address and phone live in the website identity (mankai_canvas_identity), not here.
		 */
		'business'                       => array(
			'legal_name'   => '',
			'tax_id_label' => '',
			'tax_id'       => '',
		),
	);
}

/**
 * Returns the default support page settings.
 *
 * @return array<string, string> Default support email setting.
 */
function mankai_portal_get_support_page_defaults() {
	return array(
		'support_email' => '',
	);
}

/**
 * Login escape-hatch email defaults. The Support form copy is retired.
 *
 * @return array<string,mixed>
 */
function mankai_portal_get_support_page_defaults_for_mode() {
	return mankai_portal_get_support_page_defaults();
}

/**
 * Shipped session-type categories.
 *
 * They only sort the default session types into rows on the `/book/` services
 * page, so there is one per shipped type and no blurb or image. `key` is
 * immutable once an install stores it: `/book/?category=<key>` links are copied
 * out of the CRM and pasted into the studio's own site.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_default_session_type_categories() {
	return array(
		array(
			'key'    => 'portraits',
			'name'   => mankai_portal_default_category_name( 'portraits' ),
			'order'  => 10,
			'active' => 1,
		),
		array(
			'key'    => 'weddings',
			'name'   => mankai_portal_default_category_name( 'weddings' ),
			'order'  => 20,
			'active' => 1,
		),
		array(
			'key'    => 'headshots',
			'name'   => mankai_portal_default_category_name( 'headshots' ),
			'order'  => 30,
			'active' => 1,
		),
	);
}

/**
 * Returns the shipped session types for a new install, written in the language for clients (the site's own language
 * when none is chosen yet): they are saved as the studio's own and shown on its public booking page. A site that
 * already has its session types keeps what it saved.
 *
 * @return array<int, array<string, mixed>> Shipped session type rows.
 */
function mankai_portal_get_default_session_types() {
	return mankai_i18n_with(
		'client',
		static function () {
			return array(
				mankai_portal_get_default_session_type_portrait(),
				mankai_portal_get_default_session_type_wedding(),
				mankai_portal_get_default_session_type_headshot(),
			);
		}
	);
}
