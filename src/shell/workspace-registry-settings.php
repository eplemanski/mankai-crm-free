<?php
/**
 * Settings rail rows of the workspace registry: every `cps_tab:*` destination,
 * that is each Settings page and each parent row of the Settings side menu.
 *
 * Kept apart from mankai_admin_portal_get_workspace_registry() (workspace-registry.php),
 * which merges these in last. Page renderers: src/shell/settings.php; rail order
 * and labels: src/shell/settings-tabs.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Settings rail rows, keyed `cps_tab:<slug>`, in menu order.
 *
 * @param callable $e Entry builder from mankai_admin_portal_get_workspace_registry() (fills in the defaults).
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_registry( callable $e ) {
	$rows = mankai_admin_portal_settings_rail_rows_studio( $e )
		+ mankai_admin_portal_settings_rail_rows_booking( $e )
		+ mankai_admin_portal_settings_rail_rows_billing( $e )
		+ mankai_admin_portal_settings_rail_rows_gallery( $e )
		+ mankai_admin_portal_settings_rail_rows_messages( $e )
		+ mankai_admin_portal_settings_rail_rows_system( $e );
	return $rows + mankai_admin_portal_settings_rail_rows_modules( $e, $rows );
}

/**
 * Settings rail: the pages modules add (mankai_admin_portal_settings_module_pages()), each under the
 * parent row it names and in that parent's group. They come after the built-in rows, so each
 * lists last under its parent (Tips after Tax & currency).
 *
 * @param callable                            $e    Entry builder.
 * @param array<string, array<string, mixed>> $rows The built-in rows.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_modules( callable $e, array $rows ) {
	$out = array();
	if ( ! function_exists( 'mankai_admin_portal_settings_module_pages' ) ) {
		return $out;
	}
	foreach ( mankai_admin_portal_settings_module_pages() as $slug => $page ) {
		$parent                    = 'cps_tab:' . sanitize_key( (string) ( $page['parent'] ?? '' ) );
		$has_parent                = isset( $rows[ $parent ] );
		$out[ 'cps_tab:' . $slug ] = $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => $slug,
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => $has_parent ? (string) $rows[ $parent ]['settings_group'] : 'features',
				'settings_parent' => $has_parent ? $parent : null,
				'label'           => (string) $page['label'],
				'notes'           => 'Added by a module through mankai_admin_portal_settings_module_pages.',
			)
		);
	}
	return $out;
}

/**
 * Settings rail: Studio and client access: General, then Client Access and its pages.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_studio( callable $e ) {
	return array(
		'cps_tab:general' => $e(
			array(
				'route'          => 'settings',
				'cps_tab'        => 'general',
				'workspace'      => 'global',
				'treatment'      => 'settings',
				'settings_group' => 'general',
				'label'          => __( 'General', 'mankai-crm' ),
			)
		),
		'cps_tab:access'  => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'access',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'general',
				'settings_pageless' => true,
				'label'             => __( 'Client Access', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to Client portal / Login page / Links & embeds. The slug itself redirects to portal.',
			)
		),
		'cps_tab:portal'  => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'portal',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:access',
				'label'           => __( 'Client portal', 'mankai-crm' ),
				'notes'           => 'Who can get an account (Allow registration) and the portal menu',
			)
		),
		'cps_tab:login'   => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'login',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:access',
				'label'           => __( 'Login page', 'mankai-crm' ),
			)
		),
		'cps_tab:routing' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'routing',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:access',
				'label'           => __( 'Links & embeds', 'mankai-crm' ),
				'notes'           => 'Portal, login and booking page addresses, plus the booking and gift card embeds',
			)
		),
	);
}

/**
 * Settings rail: Booking and its pages: Booking page, Availability, Golden hour.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_booking( callable $e ) {
	return array(
		'cps_tab:calendar'         => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'calendar',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'general',
				'settings_pageless' => true,
				'label'             => __( 'Booking', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row (slug kept as calendar): expands to Booking page / Availability / Golden hour. The slug itself redirects to booking-page. Calendar sync is on cps_tab:payments (Integrations).',
			)
		),
		'cps_tab:booking-page'     => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'booking-page',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:calendar',
				'label'           => __( 'Booking page', 'mankai-crm' ),
				'notes'           => 'Booking page heading, intro and where clients go after booking',
			)
		),
		'cps_tab:cal-availability' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'cal-availability',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:calendar',
				'label'           => __( 'Availability', 'mankai-crm' ),
				'notes'           => 'Mirror of the Calendar page weekly availability editor: same wp_mankai_calendar_availability rows, same mankai_cal_save_availability endpoint. Not a second copy.',
			)
		),
		'cps_tab:cal-location'     => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'cal-location',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'general',
				'settings_parent' => 'cps_tab:calendar',
				'label'           => __( 'Golden hour', 'mankai-crm' ),
				'notes'           => 'mankai_cal_home_label / _address / _lat / _lng for sun times',
			)
		),
	);
}

/**
 * Settings rail: Billing & Tax and its pages, then Integrations.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_billing( callable $e ) {
	return array(
		'cps_tab:invoicing'               => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'invoicing',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'business',
				'settings_pageless' => true,
				'label'             => __( 'Billing & Tax', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to the cps_tab:invoicing-* children (Tips only with the tips add-on). The slug itself (and the retired invoicing-plans) redirects to invoicing-invoices.',
			)
		),
		'cps_tab:invoicing-invoices'      => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'invoicing-invoices',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'business',
				'settings_parent' => 'cps_tab:invoicing',
				'label'           => __( 'Invoices & quotes', 'mankai-crm' ),
				'notes'           => 'Invoice and milestone invoice due dates, quote validity',
			)
		),
		'cps_tab:invoicing-payment-plans' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'invoicing-payment-plans',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'business',
				'settings_parent' => 'cps_tab:invoicing',
				'label'           => __( 'Payment plans', 'mankai-crm' ),
				'notes'           => 'When the remaining balance is due, and the payment plan presets',
			)
		),
		'cps_tab:invoicing-tax'           => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'invoicing-tax',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'business',
				'settings_parent' => 'cps_tab:invoicing',
				'label'           => __( 'Tax & currency', 'mankai-crm' ),
				'notes'           => 'Sales tax rate/label and the default currency',
			)
		),
		'cps_tab:payments'                => $e(
			array(
				'route'          => 'settings',
				'cps_tab'        => 'payments',
				'workspace'      => 'global',
				'treatment'      => 'settings',
				'settings_group' => 'business',
				'label'          => __( 'Integrations', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Settings rail: Gallery and its pages: Image protection, Upselling, Print shipping, Uploads.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_gallery( callable $e ) {
	return array(
		'cps_tab:gallery'            => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'gallery',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'features',
				'settings_pageless' => true,
				'modes'             => array( 'both' ),
				'module'            => 'galleries',
				'label'             => __( 'Gallery', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to the four cps_tab:gallery-* children. The slug itself redirects to gallery-protection.',
			)
		),
		'cps_tab:gallery-protection' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'gallery-protection',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:gallery',
				'modes'           => array( 'both' ),
				'module'          => 'galleries',
				'label'           => __( 'Image protection', 'mankai-crm' ),
				'notes'           => 'Watermark studio plus right-click/devtools protection toggles',
			)
		),
		'cps_tab:gallery-upsell'     => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'gallery-upsell',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:gallery',
				'modes'           => array( 'both' ),
				'module'          => 'galleries',
				'label'           => __( 'Upselling', 'mankai-crm' ),
				'notes'           => 'Global per-photo and whole-gallery unlock pricing',
			)
		),
		'cps_tab:gallery-shipping'   => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'gallery-shipping',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:gallery',
				'modes'           => array( 'both' ),
				'module'          => 'galleries',
				'label'           => __( 'Print shipping', 'mankai-crm' ),
				'notes'           => 'Print order fulfillment mode and client-facing shipping note',
			)
		),
		'cps_tab:gallery-uploads'    => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'gallery-uploads',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:gallery',
				'modes'           => array( 'both' ),
				'module'          => 'galleries',
				'label'           => __( 'Uploads', 'mankai-crm' ),
				'notes'           => 'Largest photo staff may upload; a video add-on adds its Videos card here',
			)
		),
	);
}

/**
 * Settings rail: Communications and Testimonials, each with its pages.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_messages( callable $e ) {
	return array(
		'cps_tab:comm'                    => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'comm',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'features',
				'settings_pageless' => true,
				'label'             => __( 'Communications', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to the three cps_tab:comm-* children. The slug itself (and the retired comm-style) redirects to comm-smtp.',
			)
		),
		'cps_tab:comm-smtp'               => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'comm-smtp',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:comm',
				'label'           => __( 'Email delivery', 'mankai-crm' ),
				'notes'           => 'Outbound SMTP connection form',
			)
		),
		'cps_tab:comm-log'                => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'comm-log',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:comm',
				'label'           => __( 'Delivery log', 'mankai-crm' ),
				'notes'           => 'Paginated mankai_mail_log table',
			)
		),
		'cps_tab:comm-chat'               => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'comm-chat',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:comm',
				'label'           => __( 'Chat assistant', 'mankai-crm' ),
				'notes'           => 'Public chat-bubble settings',
			)
		),
		'cps_tab:testimonials'            => $e(
			array(
				'route'             => 'settings',
				'cps_tab'           => 'testimonials',
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'features',
				'settings_pageless' => true,
				'modes'             => array( 'both' ),
				'label'             => __( 'Testimonials', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to Incentives and Google review. The slug itself redirects to testimonials-incentives.',
			)
		),
		'cps_tab:testimonials-incentives' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'testimonials-incentives',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:testimonials',
				'modes'           => array( 'both' ),
				'label'           => __( 'Thank-you reward', 'mankai-crm' ),
				'notes'           => 'Portal thank-you reward after shoot complete: gift card or extra gallery photos; auto vs staff publish',
			)
		),
		'cps_tab:testimonials-google'     => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'testimonials-google',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'features',
				'settings_parent' => 'cps_tab:testimonials',
				'modes'           => array( 'both' ),
				'label'           => __( 'Google review', 'mankai-crm' ),
				'notes'           => 'Optional Google review URL shown on the session page. Never a reward.',
			)
		),
	);
}

/**
 * Settings rail: System rows: Import and Data management.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_settings_rail_rows_system( callable $e ) {
	return array(
		'cps_tab:import'          => $e(
			array(
				'route'          => 'settings',
				'cps_tab'        => 'import',
				'workspace'      => 'global',
				'treatment'      => 'settings',
				'settings_group' => 'system',
				'label'          => __( 'Import', 'mankai-crm' ),
			)
		),
		'cps_tab:data-management' => $e(
			array(
				'route'           => 'settings',
				'cps_tab'         => 'data-management',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'system',
				'settings_parent' => 'system-health',
				'label'           => __( 'Data management', 'mankai-crm' ),
				'notes'           => 'Moved off General: diagnostics banner plus the delete-all-data-on-uninstall danger zone. Same cps[show_diag_banner] / cps[wipe_on_uninstall] fields.',
			)
		),
	);
}
