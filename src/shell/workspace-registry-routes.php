<?php
/**
 * Page rows of the workspace registry: every destination outside the Settings
 * rail, by workspace (Studio, Store, Money, Website, Studio Tools, Global), in
 * nav order.
 *
 * Kept apart from mankai_admin_portal_get_workspace_registry() (workspace-registry.php),
 * which merges these first and the Settings rail rows (workspace-registry-settings.php)
 * last. The entry shape is described on that function.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page rows, keyed by destination id, in nav order.
 *
 * @param callable $e Entry builder from mankai_admin_portal_get_workspace_registry() (fills in the defaults).
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_registry( callable $e ) {
	return mankai_admin_portal_workspace_route_rows_studio( $e )
		+ mankai_admin_portal_workspace_route_rows_sessions( $e )
		+ mankai_admin_portal_workspace_route_rows_store( $e )
		+ mankai_admin_portal_workspace_route_rows_money( $e )
		+ mankai_admin_portal_workspace_route_rows_website_hub( $e )
		+ mankai_admin_portal_workspace_route_rows_portfolio_offerings( $e )
		+ mankai_admin_portal_workspace_route_rows_blog_testimonials( $e )
		+ mankai_admin_portal_workspace_route_rows_tools( $e )
		+ mankai_admin_portal_workspace_route_rows_global( $e );
}

/**
 * Studio: Overview, Clients and the Leads redirect, Messages and Inbox with their
 * children, the Comm Settings redirect, and Calendar.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_studio( callable $e ) {
	return array(
		''                      => $e(
			array(
				'route'     => '',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Overview', 'mankai-crm' ),
				'notes'     => 'Studio Overview landing',
			)
		),
		'users'                 => $e(
			array(
				'route'     => 'users',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Clients', 'mankai-crm' ),
			)
		),
		'leads'                 => $e(
			array(
				'route'     => 'leads',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'redirect',
				'parent'    => 'users',
				'highlight' => 'users',
				'label'     => __( 'Leads', 'mankai-crm' ),
				'notes'     => 'Redirects to users?cp_type=lead',
			)
		),
		'conversations'         => $e(
			array(
				'route'     => 'conversations',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Messages', 'mankai-crm' ),
			)
		),
		'communications'        => $e(
			array(
				'route'     => 'communications',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Inbox', 'mankai-crm' ),
			)
		),
		'quick-emails'          => $e(
			array(
				'route'     => 'quick-emails',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'contextual',
				'parent'    => 'communications',
				'highlight' => 'communications',
				'label'     => __( 'Quick responses', 'mankai-crm' ),
				'notes'     => 'Child of the Messages dropdown',
			)
		),
		'conversations-archive' => $e(
			array(
				'route'     => 'conversations-archive',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'contextual',
				'parent'    => 'conversations',
				'highlight' => 'conversations',
				'label'     => __( 'Archived chats', 'mankai-crm' ),
				'notes'     => 'Child of the Messages dropdown',
			)
		),
		'comm-settings'         => $e(
			array(
				'route'          => 'comm-settings',
				'workspace'      => 'global',
				'treatment'      => 'redirect',
				'parent'         => 'communications-settings',
				'settings_group' => 'features',
				'highlight'      => null,
				'label'          => __( 'Comm Settings', 'mankai-crm' ),
				'notes'          => 'Redirects to Settings → Communications; ?cp_comm_editor=1 is ignored (no standalone editor)',
			)
		),
		'calendar'              => $e(
			array(
				'route'     => 'calendar',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Calendar', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Studio, sessions / galleries / booking: Sessions, Session Types and its two
 * aliases, Galleries, and the two hybrid-only appointment rows.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_sessions( callable $e ) {
	return array(
		'sessions'                => $e(
			array(
				'route'     => 'sessions',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Sessions', 'mankai-crm' ),
			)
		),
		'session-types'           => $e(
			array(
				'route'     => 'session-types',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Session Types', 'mankai-crm' ),
			)
		),
		'session-type-categories' => $e(
			array(
				'route'     => 'session-type-categories',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'alias',
				'parent'    => 'session-types',
				'modes'     => array( 'photographer', 'hybrid' ),
				'module'    => 'sessions',
				'highlight' => 'session-types',
				'label'     => __( 'Session type categories', 'mankai-crm' ),
			)
		),
		'session-type-archive'    => $e(
			array(
				'route'     => 'session-type-archive',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'alias',
				'parent'    => 'session-types',
				'modes'     => array( 'photographer', 'hybrid' ),
				'module'    => 'sessions',
				'highlight' => 'session-types',
				'label'     => __( 'Session type archive', 'mankai-crm' ),
			)
		),
		'galleries'               => $e(
			array(
				'route'     => 'galleries',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'direct',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Galleries', 'mankai-crm' ),
			)
		),
		// These two carried 'developer' until PRM-14 and never listed 'photographer',
		// so they resolve as unavailable today. Kept on 'hybrid' alone to preserve
		// that exactly - repointing them at the surviving mode would switch two nav
		// destinations on, which is a feature change rather than a mode retirement.
		'appointments'            => $e(
			array(
				'route'     => 'appointments',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'redirect',
				'parent'    => 'sessions',
				'highlight' => 'sessions',
				'modes'     => array( 'hybrid' ),
				'optional'  => true,
				'label'     => __( 'Appointments', 'mankai-crm' ),
				'notes'     => 'Redirects to sessions?cp_view=upcoming; hub PHP is redirect-only (Prompt 36)',
			)
		),
		'appointment-types'       => $e(
			array(
				'route'     => 'appointment-types',
				'workspace' => 'studio',
				'area'      => 'studio',
				'treatment' => 'nested',
				'parent'    => 'booking-setup',
				'modes'     => array( 'hybrid' ),
				'label'     => __( 'Appointment Types', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Store (print / products): Print Orders, Products and its editor, and the five
 * retired product pages that redirect to it.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_store( callable $e ) {
	return array(
		'print-orders'        => $e(
			array(
				'route'     => 'print-orders',
				'workspace' => 'store',
				'area'      => 'studio',
				'treatment' => 'direct',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Print Orders', 'mankai-crm' ),
			)
		),
		'print-products'      => $e(
			array(
				'route'     => 'print-products',
				'workspace' => 'store',
				'area'      => 'studio',
				'treatment' => 'direct',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Products', 'mankai-crm' ),
			)
		),
		'print-products-edit' => $e(
			array(
				'route'     => 'print-products-edit',
				'workspace' => 'store',
				'area'      => 'studio',
				'treatment' => 'contextual',
				'parent'    => 'print-products',
				'highlight' => 'print-products',
				'modes'     => array( 'photographer', 'hybrid' ),
				'label'     => __( 'Edit print shop', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Money: Quotes, Invoices, the two record pages, Coupons, Gift Cards, and the
 * Billing status redirect.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_money( callable $e ) {
	return array(
		'quotes'          => $e(
			array(
				'route'     => 'quotes',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Quotes', 'mankai-crm' ),
			)
		),
		'invoices'        => $e(
			array(
				'route'     => 'invoices',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Invoices', 'mankai-crm' ),
			)
		),
		'payment-records' => $e(
			array(
				'route'     => 'payment-records',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'nested',
				'parent'    => 'records',
				'label'     => __( 'Payment Records', 'mankai-crm' ),
			)
		),
		'expenses'        => $e(
			array(
				'route'     => 'expenses',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'nested',
				'parent'    => 'records',
				'label'     => __( 'Expense Records', 'mankai-crm' ),
			)
		),
		'coupons'         => $e(
			array(
				'route'     => 'coupons',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Coupons', 'mankai-crm' ),
			)
		),
		'gift-cards'      => $e(
			array(
				'route'     => 'gift-cards',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Gift Cards', 'mankai-crm' ),
			)
		),
		'billing-status'  => $e(
			array(
				'route'     => 'billing-status',
				'workspace' => 'money',
				'area'      => 'studio',
				'treatment' => 'redirect',
				'parent'    => 'invoices',
				'highlight' => 'invoices',
				'label'     => __( 'Billing status', 'mankai-crm' ),
				'notes'     => 'Redirects to invoices; masthead historically aliased payments — registry follows R2.1 invoices',
			)
		),
	);
}

/**
 * Website settings hub (the Engine stays theme-owned): the Website row, its three
 * retired bookmark aliases, and Theme wp-admin.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_website_hub( callable $e ) {
	return array(
		'website'            => $e(
			array(
				'route'     => 'website',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'settings',
				'modes'     => array( 'theme', 'both' ),
				'optional'  => true,
				'label'     => __( 'Website', 'mankai-crm' ),
				'notes'     => 'Footer Website settings hub — not a Website panel nav item',
			)
		),
		'website-appearance' => $e(
			array(
				'route'     => 'website-appearance',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'settings',
				'parent'    => 'website',
				'highlight' => 'website',
				'modes'     => array( 'theme', 'both' ),
				'optional'  => true,
				'label'     => __( 'Page designs', 'mankai-crm' ),
				'notes'     => 'Retired bookmark alias — redirects to the Website settings (src/features/website/retired-hub-routes.php)',
			)
		),
		'website-identity'   => $e(
			array(
				'route'     => 'website-identity',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'settings',
				'parent'    => 'website',
				'highlight' => 'website',
				'modes'     => array( 'theme', 'both' ),
				'optional'  => true,
				'label'     => __( 'Studio details', 'mankai-crm' ),
				'notes'     => 'Legacy bookmark — Studio details merged into Settings → General → Business Information; redirects there',
			)
		),
		'website-demos'      => $e(
			array(
				'route'     => 'website-demos',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'settings',
				'parent'    => 'website',
				'highlight' => 'website',
				'modes'     => array( 'theme', 'both' ),
				'optional'  => true,
				'label'     => __( 'Page designs', 'mankai-crm' ),
				'notes'     => 'Retired bookmark alias — redirects to the Website settings (src/features/website/retired-hub-routes.php)',
			)
		),
		'theme-wp-admin'     => $e(
			array(
				'route'     => 'theme-wp-admin',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website',
				'modes'     => array( 'theme', 'both' ),
				'optional'  => true,
				'highlight' => 'website',
				'label'     => __( 'Theme wp-admin', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Website plugin catalogs: Portfolio and Session groups, each with its categories
 * and archives.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_portfolio_offerings( callable $e ) {
	return array(
		'website-public-galleries'             => $e(
			array(
				'route'     => 'website-public-galleries',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'direct',
				'modes'     => array( 'both' ),
				'label'     => __( 'Portfolio', 'mankai-crm' ),
			)
		),
		'website-public-galleries-categories'  => $e(
			array(
				'route'     => 'website-public-galleries-categories',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-public-galleries',
				'modes'     => array( 'both' ),
				'highlight' => 'website-public-galleries',
				'label'     => __( 'Portfolio categories', 'mankai-crm' ),
			)
		),
		'website-public-galleries-archives'    => $e(
			array(
				'route'     => 'website-public-galleries-archives',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-public-galleries',
				'modes'     => array( 'both' ),
				'highlight' => 'website-public-galleries',
				'label'     => __( 'Portfolio archives', 'mankai-crm' ),
			)
		),
		'website-session-offerings'            => $e(
			array(
				'route'     => 'website-session-offerings',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'direct',
				'modes'     => array( 'both' ),
				'module'    => 'sessions',
				'label'     => __( 'Session groups', 'mankai-crm' ),
			)
		),
		'website-session-offerings-categories' => $e(
			array(
				'route'     => 'website-session-offerings-categories',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-session-offerings',
				'modes'     => array( 'both' ),
				'module'    => 'sessions',
				'highlight' => 'website-session-offerings',
				'label'     => __( 'Session group categories', 'mankai-crm' ),
			)
		),
		'website-session-offerings-archives'   => $e(
			array(
				'route'     => 'website-session-offerings-archives',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-session-offerings',
				'modes'     => array( 'both' ),
				'module'    => 'sessions',
				'highlight' => 'website-session-offerings',
				'label'     => __( 'Session group archives', 'mankai-crm' ),
			)
		),
	);
}

/**
 * Website plugin catalogs: Blog with its categories and archives, then
 * Testimonials and the incentives redirect.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_blog_testimonials( callable $e ) {
	return array(
		'website-blog'                   => $e(
			array(
				'route'     => 'website-blog',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'direct',
				'modes'     => array( 'both' ),
				'label'     => __( 'Blog', 'mankai-crm' ),
			)
		),
		'website-blog-categories'        => $e(
			array(
				'route'     => 'website-blog-categories',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-blog',
				'modes'     => array( 'both' ),
				'highlight' => 'website-blog',
				'label'     => __( 'Blog categories', 'mankai-crm' ),
			)
		),
		'website-blog-archives'          => $e(
			array(
				'route'     => 'website-blog-archives',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'alias',
				'parent'    => 'website-blog',
				'modes'     => array( 'both' ),
				'highlight' => 'website-blog',
				'label'     => __( 'Blog archives', 'mankai-crm' ),
			)
		),
		'website-testimonials'           => $e(
			array(
				'route'     => 'website-testimonials',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'direct',
				'modes'     => array( 'both' ),
				'label'     => __( 'Testimonials', 'mankai-crm' ),
			)
		),
		'website-testimonial-incentives' => $e(
			array(
				'route'     => 'website-testimonial-incentives',
				'workspace' => 'website',
				'area'      => 'marketing',
				'treatment' => 'redirect',
				'parent'    => 'website-testimonials',
				'modes'     => array( 'both' ),
				'highlight' => 'website-testimonials',
				'label'     => __( 'Testimonial incentives', 'mankai-crm' ),
				'notes'     => 'Redirects to Settings → Testimonials → Incentives (cps_tab:testimonials-incentives)',
			)
		),
	);
}

/**
 * Studio Tools: Workflows, Forms, Documents, Emails, Storage, and the leftover
 * Media Library route.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_tools( callable $e ) {
	return array(
		'workflows'        => $e(
			array(
				'route'     => 'workflows',
				'workspace' => 'tools',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Workflows', 'mankai-crm' ),
			)
		),
		'forms'            => $e(
			array(
				'route'     => 'forms',
				'workspace' => 'tools',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Forms', 'mankai-crm' ),
			)
		),
		'doc-templates'    => $e(
			array(
				'route'     => 'doc-templates',
				'workspace' => 'tools',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Documents', 'mankai-crm' ),
			)
		),
		'email-customizer' => $e(
			array(
				'route'     => 'email-customizer',
				'workspace' => 'tools',
				'area'      => 'studio',
				'treatment' => 'direct',
				'label'     => __( 'Emails', 'mankai-crm' ),
			)
		),
		'studio-storage'   => $e(
			array(
				'route'     => 'studio-storage',
				'workspace' => 'tools',
				'area'      => 'files',
				'treatment' => 'direct',
				'label'     => __( 'Storage', 'mankai-crm' ),
			)
		),
		'filebase'         => $e(
			array(
				'route'     => 'filebase',
				'workspace' => 'tools',
				'area'      => 'studio',
				'treatment' => 'redirect',
				'optional'  => true,
				'label'     => __( 'Media Library', 'mankai-crm' ),
				'notes'     => 'Leftover CRM route — 302s to upload.php',
			)
		),
	);
}

/**
 * Global / Settings routes: Settings, the System Health parent and Diagnostics,
 * Account, the removed Bookkeeping, and Help & Docs.
 *
 * @param callable $e Entry builder.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_workspace_route_rows_global( callable $e ) {
	return array(
		'settings'             => $e(
			array(
				'route'     => 'settings',
				'workspace' => 'global',
				'treatment' => 'settings',
				'label'     => __( 'Settings', 'mankai-crm' ),
				'notes'     => 'Opens settings side panel root',
			)
		),
		'system-health'        => $e(
			array(
				'route'             => null,
				'workspace'         => 'global',
				'treatment'         => 'settings',
				'settings_group'    => 'system',
				'settings_pageless' => true,
				'label'             => __( 'System Health', 'mankai-crm' ),
				'notes'             => 'Parent-only rail row: no page of its own, expands to Diagnostics (route system-health, owned by system-health-checks) and Data Management. The `system-health` URL itself is unchanged and lands on Diagnostics.',
			)
		),
		'system-health-checks' => $e(
			array(
				'route'           => 'system-health',
				'workspace'       => 'global',
				'treatment'       => 'settings',
				'settings_group'  => 'system',
				'settings_parent' => 'system-health',
				'label'           => __( 'Diagnostics', 'mankai-crm' ),
				'notes'           => 'The checks page itself. Keeps the original /mkportal/system-health/ URL so every existing link and bookmark still lands here — no alias hop needed.',
			)
		),
		'account-settings'     => $e(
			array(
				'route'     => 'account-settings',
				'workspace' => 'global',
				'treatment' => 'global',
				'label'     => __( 'Account', 'mankai-crm' ),
				'notes'     => 'Avatar row only — not in Settings panel',
			)
		),
		'bookkeeping'          => $e(
			array(
				'route'     => 'bookkeeping',
				'workspace' => 'global',
				'treatment' => 'removed',
				'label'     => __( 'Bookkeeping', 'mankai-crm' ),
				'notes'     => 'Removed from route map; stay removed',
			)
		),
		'help-center'          => $e(
			array(
				'route'     => null,
				'workspace' => 'global',
				'treatment' => 'global',
				'label'     => __( 'Help & Docs', 'mankai-crm' ),
				'notes'     => 'External docs URL — no route map entry',
			)
		),
	);
}
