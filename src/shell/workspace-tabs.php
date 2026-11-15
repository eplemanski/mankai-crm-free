<?php
/**
 * Workspace local-view tabs (navigation redesign Phase 2).
 *
 * Layer 2 of the navigation design system (docs/DESIGN-SYSTEM-NAVIGATION.md):
 * pages that left the flattened global sidebar reappear as a tab strip at
 * the top of their owning workspace. One shared component; per-workspace
 * definitions below. Routes never change — the strip only links siblings.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy (flag OFF) workspace tab definitions — full Phase-1 masthead strips.
 *
 * @param bool $is_photographer Photographer vs developer workflow.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_get_workspace_tab_groups_legacy( $is_photographer ) {
	$groups = array(
		'work'        => array(
			'label'   => __( 'Sessions', 'mankai-crm' ),
			'tabs'    => array(
				'sessions'      => __( 'All sessions', 'mankai-crm' ),
				'session-types' => __( 'Session types', 'mankai-crm' ),
			),
			'aliases' => array(
				'session-type-categories' => 'session-types',
				'session-type-archive'    => 'session-types',
			),
		),
		'finance'     => array(
			'label'   => __( 'Finance', 'mankai-crm' ),
			'tabs'    => array(
				'quotes'          => __( 'Quotes', 'mankai-crm' ),
				'invoices'        => __( 'Invoices', 'mankai-crm' ),
				'payment-records' => __( 'Payments', 'mankai-crm' ),
				'expenses'        => __( 'Expenses', 'mankai-crm' ),
				'coupons'         => __( 'Coupons', 'mankai-crm' ),
				'gift-cards'      => __( 'Gift cards', 'mankai-crm' ),
			),
			'aliases' => array(
				'billing-status' => 'payment-records',
			),
		),
		'website'     => array(
			'label'   => __( 'Website', 'mankai-crm' ),
			'tabs'    => array(
				'website-public-galleries'  => __( 'Portfolio', 'mankai-crm' ),
				'website-session-offerings' => __( 'Session groups', 'mankai-crm' ),
				'website-blog'              => __( 'Blog', 'mankai-crm' ),
				'website-testimonials'      => __( 'Testimonials', 'mankai-crm' ),
			),
			'aliases' => array(
				'website-blog-categories'              => 'website-blog',
				'website-blog-archives'                => 'website-blog',
				'website-public-galleries-categories'  => 'website-public-galleries',
				'website-public-galleries-archives'    => 'website-public-galleries',
				'website-session-offerings-categories' => 'website-session-offerings',
				'website-session-offerings-archives'   => 'website-session-offerings',
				'website-testimonial-incentives'       => 'website-testimonials',
			),
		),
		/* D14 gating of the two retired tabs happens below, after the array. */
		'automations' => array(
			'label'   => __( 'Automations', 'mankai-crm' ),
			'tabs'    => array(
				'workflows'        => __( 'Workflows', 'mankai-crm' ),
				'forms'            => __( 'Forms', 'mankai-crm' ),
				'doc-templates'    => __( 'Documents', 'mankai-crm' ),
				'email-customizer' => __( 'Emails', 'mankai-crm' ),
			),
			'aliases' => array(),
		),
	);

	/*
	 * D15 (2026-09-16): the D14 retirement block that dropped Offerings and
	 * Portfolio from this strip when the install had none of that content is
	 * gone. Both tabs and their Categories/Archives aliases stay in every
	 * state now; a locked section (no page builder exposing it) gets a badge
	 * on its nav row instead (see mankai_admin_portal_get_studio_top_nav_item()
	 * and mankai_admin_portal_get_sessions_top_nav_item() in shell/nav-builder.php).
	 */

	if ( $is_photographer ) {
		$groups['galleries'] = array(
			'label'   => __( 'Galleries', 'mankai-crm' ),
			'tabs'    => array(
				'galleries'      => __( 'All galleries', 'mankai-crm' ),
				'print-orders'   => __( 'Print orders', 'mankai-crm' ),
				'print-products' => __( 'Store products', 'mankai-crm' ),
			),
			'aliases' => array(),
		);
	}

	return $groups;
}

/**
 * Slim masthead tabs when the workspace switcher UI is ON (Rev 2.1 Prompt 13).
 *
 * Sidebar owns Money / Website / Studio Tools / Booking setup / Store / Print Orders.
 * Jobs files live on each project. No masthead strip.
 *
 * @param bool $is_photographer Photographer vs developer workflow.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_get_workspace_tab_groups_switcher( $is_photographer ) {
	return array();
}

/**
 * Workspace tab definitions for the active shell.
 *
 * Each group: label (workspace name, shown as a small prefix), tabs
 * (route => label, only rendered when the route exists), and aliases
 * (route => tab route) so sub-pages mark their parent tab active.
 *
 * When {@see mankai_admin_portal_is_workspace_switcher_ui_enabled()} is true, returns the
 * slimmed Rev 2.1 set; otherwise preserves Phase-1 groups unchanged.
 *
 * @param bool $is_photographer Photographer vs developer workflow.
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_get_workspace_tab_groups( $is_photographer ) {
	$groups = ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		&& mankai_admin_portal_is_workspace_switcher_ui_enabled() )
		? mankai_admin_portal_get_workspace_tab_groups_switcher( (bool) $is_photographer )
		: mankai_admin_portal_get_workspace_tab_groups_legacy( (bool) $is_photographer );

	/**
	 * Filter the workspace tab groups (route => label per workspace).
	 *
	 * @param array $groups          Workspace tab definitions.
	 * @param bool  $is_photographer Active shell.
	 */
	return apply_filters( 'mankai_admin_portal_workspace_tab_groups', $groups, $is_photographer );
}

/**
 * Resolve the tab group + active tab route for a given route.
 *
 * @param string $active_route Current mkportal route.
 * @param bool   $is_photographer Active shell.
 * @return array{group:array<string,mixed>,active:string}|null
 */
function mankai_admin_portal_resolve_workspace_tabs( $active_route, $is_photographer ) {
	foreach ( mankai_admin_portal_get_workspace_tab_groups( $is_photographer ) as $group ) {
		$tabs    = ( isset( $group['tabs'] ) && is_array( $group['tabs'] ) ) ? $group['tabs'] : array();
		$aliases = ( isset( $group['aliases'] ) && is_array( $group['aliases'] ) ) ? $group['aliases'] : array();
		if ( isset( $tabs[ $active_route ] ) ) {
			return array(
				'group'  => $group,
				'active' => $active_route,
			);
		}
		if ( isset( $aliases[ $active_route ] ) && isset( $tabs[ $aliases[ $active_route ] ] ) ) {
			return array(
				'group'  => $group,
				'active' => $aliases[ $active_route ],
			);
		}
	}
	return null;
}

/**
 * The masthead of a route: its workspace's label and view tabs, the current one marked, or null when the route has
 * no tabs. Tabs whose route is not registered in the route map are skipped, and a group left with fewer than two is
 * none. The shell draws the header from this, and the browser-drawn app sends it as the route's frame
 * (src/app/frame.php), so the two never differ.
 *
 * @param string $active_route Current mkportal route.
 * @return array{label:string,aria:string,tabs:array<int,array{route:string,label:string,url:string,current:bool}>}|null
 */
function mankai_admin_portal_masthead_data( $active_route ) {
	if ( ! function_exists( 'mankai_admin_portal_url' ) || ! function_exists( 'mankai_admin_portal_get_route_map' ) ) {
		return null;
	}
	$is_photographer = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$resolved        = mankai_admin_portal_resolve_workspace_tabs( (string) $active_route, $is_photographer );
	if ( null === $resolved ) {
		return null;
	}
	$route_map = mankai_admin_portal_get_route_map();
	$label     = isset( $resolved['group']['label'] ) ? (string) $resolved['group']['label'] : '';
	$tabs      = array();
	foreach ( (array) $resolved['group']['tabs'] as $route => $tab_label ) {
		if ( isset( $route_map[ $route ] ) ) {
			$tabs[] = array(
				'route'   => (string) $route,
				'label'   => (string) $tab_label,
				'url'     => (string) mankai_admin_portal_url( $route ),
				'current' => ( $route === $resolved['active'] ),
			);
		}
	}
	if ( count( $tabs ) < 2 ) {
		return null;
	}
	return array(
		'label' => $label,
		/* translators: %s: workspace name */
		'aria'  => sprintf( __( '%s views', 'mankai-crm' ), $label ),
		'tabs'  => $tabs,
	);
}

/**
 * The view tab strip for a masthead (mankai_admin_portal_masthead_data()), or '' for none.
 *
 * @param array<string,mixed>|null $masthead The masthead.
 * @return string Escaped markup.
 */
function mankai_admin_portal_masthead_tabs_html( $masthead ) {
	if ( ! is_array( $masthead ) ) {
		return '';
	}
	$links = '';
	foreach ( $masthead['tabs'] as $tab ) {
		$links .= '<a href="' . esc_url( $tab['url'] ) . '" class="cp-ap-workspace-tabs__link' . ( $tab['current'] ? ' is-active' : '' ) . '"' . ( $tab['current'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['label'] ) . '</a>';
	}
	// No workspace label in the strip — the masthead's row-one title names the
	// workspace (redundancy rule: every location fact is stated exactly once).
	return '<nav class="cp-ap-workspace-tabs cp-ap-workspace-tabs--masthead" aria-label="' . esc_attr( $masthead['aria'] ) . '">' . $links . '</nav>';
}

/**
 * The masthead the shell shows for a route after the surface guards, or null when it shows none.
 *
 * Guards:
 * - Desktop surface only for now (mobile local views land in Phase 4).
 * - Immersive builder editors (form / workflow / email builders, calendar,
 *   inbox, media library) stay chrome-free; workspace master-detail hubs
 *   keep the strip.
 *
 * @param string $active_route Current mkportal route.
 * @return array<string,mixed>|null See mankai_admin_portal_masthead_data().
 */
function mankai_admin_portal_masthead( $active_route ) {
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return null;
	}
	$is_builder       = function_exists( 'mankai_admin_portal_is_builder_route' ) && mankai_admin_portal_is_builder_route( (string) $active_route );
	$is_workspace_hub = function_exists( 'mankai_workspace_is_workspace_view_request' ) && mankai_workspace_is_workspace_view_request();
	if ( $is_builder && ! $is_workspace_hub ) {
		return null;
	}
	return mankai_admin_portal_masthead_data( (string) $active_route );
}

/**
 * Strip HTML for the shell slot after surface guards, or '' when suppressed (mankai_admin_portal_masthead()).
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_maybe_get_workspace_tabs_html( $active_route ) {
	return mankai_admin_portal_masthead_tabs_html( mankai_admin_portal_masthead( (string) $active_route ) );
}
