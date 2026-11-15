<?php
/**
 * Settings left rail chrome.
 *
 * The two settings surfaces — `settings` and the website hub (`website`) —
 * stay separate routes but render ONE combined in-flow left rail, so they read
 * as a single "Settings" page. Account stays a slide-over from the avatar row.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Known mkportal Settings tab slugs (allowlist for path aliases).
 *
 * @return string[]
 */
function mankai_admin_portal_settings_known_tab_slugs() {
	if ( function_exists( 'mankai_admin_portal_settings_tab_labels' ) ) {
		return array_keys( mankai_admin_portal_settings_tab_labels() );
	}
	return array(
		'general',
		'access',
		'routing',
		'portal',
		'login',
		'invoicing',
		'invoicing-invoices',
		'invoicing-plans',
		'invoicing-payment-plans',
		'invoicing-tax',
		'payments',
		'gallery',
		'gallery-protection',
		'gallery-upsell',
		'gallery-shipping',
		'comm',
		'comm-smtp',
		'comm-style',
		'comm-log',
		'comm-chat',
		'calendar',
		'booking-page',
		'cal-availability',
		'cal-location',
		'testimonials',
		'testimonials-incentives',
		'testimonials-google',
		'import',
		'data-management',
	);
}

/**
 * Settings tab URL helper (`/mkportal/settings/{tab}/`).
 *
 * Tab identity lives in the path. Extra flash/continuity args stay as query params.
 * Form saves still post `cps[_tab]` — this helper is for navigation / redirects only.
 *
 * @param string               $tab  Tab slug.
 * @param array<string, mixed> $args Extra query args (cps_tab is stripped if present).
 * @return string
 */
function mankai_admin_portal_get_settings_tab_url( $tab, $args = array() ) {
	$tab  = sanitize_key( (string) $tab );
	$args = is_array( $args ) ? $args : array();
	unset( $args['cps_tab'] );
	if ( '' === $tab ) {
		$tab = 'general';
	}
	$route = 'settings/' . $tab;
	return function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( $route, $args )
		: '';
}

/**
 * Settings tab slugs that are not pages: rail parents and retired pages.
 *
 * Parents forward to their first child: Client Access (`access`), Booking
 * (`calendar`), Billing & Tax (`invoicing`), Gallery (`gallery`),
 * Communications (`comm`) and Testimonials (`testimonials`). Retired pages
 * forward to where their settings went: `invoicing-plans` (split into
 * Invoices & quotes and Payment plans; the invoice and quote editors link to
 * it for due dates and quote validity) and `comm-style` (the email palette,
 * replaced by the email design builder). Every slug stays known, so old
 * bookmarks, ?cps_tab= links and the legacy comm-settings route still land.
 *
 * @return array<string,string> Alias slug => destination slug.
 */
function mankai_admin_portal_settings_tab_aliases() {
	/**
	 * Filter settings tab slug aliases (parent slug => landing child slug).
	 *
	 * @param array<string,string> $aliases Alias map.
	 */
	return (array) apply_filters(
		'mankai_admin_portal_settings_tab_aliases',
		array(
			'access'          => 'portal',
			'comm'            => 'comm-smtp',
			'comm-style'      => 'comm-smtp',
			'invoicing'       => 'invoicing-invoices',
			'invoicing-plans' => 'invoicing-invoices',
			'calendar'        => 'booking-page',
			'gallery'         => 'gallery-protection',
			'testimonials'    => 'testimonials-incentives',
		)
	);
}

/**
 * Resolve a settings tab slug through the alias map.
 *
 * @param string $tab Tab slug.
 * @return string Destination slug (unchanged when not an alias).
 */
function mankai_admin_portal_resolve_settings_tab_alias( $tab ) {
	$tab     = sanitize_key( (string) $tab );
	$aliases = mankai_admin_portal_settings_tab_aliases();
	$seen    = array();
	while ( isset( $aliases[ $tab ] ) && ! isset( $seen[ $tab ] ) ) {
		$seen[ $tab ] = true;
		$tab          = sanitize_key( (string) $aliases[ $tab ] );
	}
	return $tab;
}

/**
 * Authoritative Communications settings URL.
 *
 * Communications itself has no page; this lands on its first child, Email
 * delivery (`settings/comm-smtp`).
 *
 * @param array<string, mixed> $args Extra query args.
 * @return string
 */
function mankai_admin_portal_get_communications_settings_url( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	$tab  = mankai_admin_portal_resolve_settings_tab_alias( 'comm' );
	if ( function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		return mankai_admin_portal_get_settings_tab_url( $tab, $args );
	}
	return function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'settings', array_merge( array( 'cps_tab' => $tab ), $args ) )
		: '';
}

/**
 * Query-arg allowlist a Settings-tab redirect may carry forward.
 *
 * Covers the flash/status flags and next-step hints settings.php itself
 * reads from $_GET, plus the workspace-switcher continuity keys
 * ({@see mankai_admin_portal_continuity_query_keys()}). Everything else seen on
 * an incoming settings request is routing identity (`page`, `route`,
 * `mankai_admin_portal`, `mankai_admin_route`, `cps_tab`, ...) or unrelated/unknown
 * input, so redirect builders drop it instead of echoing $_GET verbatim
 * into a wp_safe_redirect() target.
 *
 * @return string[]
 */
function mankai_admin_portal_settings_redirect_carry_keys() {
	$keys = array(
		'cp_settings_saved',
		'cps_next_tab',
		'cps_next_anchor',
		'cp_cal_ics_regen',
		'cp_cal_settings_saved',
		'cp_cal_home_saved',
		'cp_cal_ics_options_saved',
		'cp_print_products_saved',
	);
	if ( function_exists( 'mankai_admin_portal_continuity_query_keys' ) ) {
		$keys = array_merge( $keys, mankai_admin_portal_continuity_query_keys() );
	}
	return $keys;
}

/**
 * Build redirect target for legacy `comm-settings` → Settings Communications.
 *
 * @return string URL or empty when redirect should not run.
 */
function mankai_admin_portal_get_comm_settings_redirect_url() {
	$args = array();
	foreach ( mankai_admin_portal_settings_redirect_carry_keys() as $key ) {
		if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}
	return mankai_admin_portal_get_communications_settings_url( $args );
}

/**
 * Whether this request may print the Settings rail and its layout. Never on the phone surface: Settings has no
 * phone page there, only the "Best on a bigger screen" card, and a phone never shows any of the desktop CRM.
 *
 * @return bool
 */
function mankai_admin_portal_settings_rail_available() {
	return ! ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() );
}

/**
 * Whether the current route should show the System Settings rail.
 *
 * @param string $active_route Current mkportal route.
 * @return bool
 */
function mankai_admin_portal_is_settings_panel_route( $active_route ) {
	$route = (string) $active_route;
	if ( 'settings' === $route ) {
		return true;
	}
	return in_array( $route, array( 'system-health' ), true );
}

/**
 * Whether the shell should use the permanent settings layout (rail + content).
 *
 * @param string $active_route Current mkportal route.
 * @return bool
 */
function mankai_admin_portal_is_settings_layout_route( $active_route ) {
	if ( ! mankai_admin_portal_settings_rail_available() ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_settings_panel_route' ) && mankai_admin_portal_is_settings_panel_route( $active_route ) ) {
		return true;
	}
	if ( function_exists( 'mankai_admin_portal_is_website_settings_panel_route' ) && mankai_admin_portal_is_website_settings_panel_route( $active_route ) ) {
		return true;
	}
	return false;
}

/**
 * Flatten the Website Settings command bar into the same in-flow hub row
 * System Settings uses (no boxed header band).
 *
 * @param string $html Queued command-bar markup.
 * @return string
 */
function mankai_admin_portal_normalize_settings_command_bar_html( $html ) {
	$html = (string) $html;
	if ( false !== strpos( $html, 'cp-ap-context-command-bar--website-hub' )
		&& false === strpos( $html, 'cp-ap-context-command-bar--hub-list' ) ) {
		$html = str_replace(
			'cp-ap-context-command-bar--website-hub',
			'cp-ap-context-command-bar--website-hub cp-ap-context-command-bar--hub-list cp-projects-hub--shell-profile',
			$html
		);
	}
	return $html;
}

/**
 * Active settings-panel destination id for highlight (cps_tab:* or route id).
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_get_settings_panel_active_id( $active_route ) {
	$route = (string) $active_route;
	if ( 'system-health' === $route ) {
		/*
		 * System Health is a pageless rail parent now. The route still resolves to
		 * the same diagnostics page, but the rail row that owns it is the child
		 * `system-health-checks` — returning the parent id would open the
		 * disclosure with nothing inside it highlighted.
		 */
		return 'system-health-checks';
	}
	if ( 'settings' === $route ) {
		$tab = isset( $_GET['cps_tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['cps_tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $tab ) {
			$tab = 'general';
		}
		return 'cps_tab:' . $tab;
	}
	return '';
}

/**
 * Build URL for a settings panel registry row.
 *
 * @param array<string, mixed> $entry Registry entry.
 * @return string
 */
function mankai_admin_portal_get_settings_panel_item_url( array $entry ) {
	if ( ! empty( $entry['url'] ) && is_string( $entry['url'] ) ) {
		return (string) $entry['url'];
	}
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	$cps_tab = isset( $entry['cps_tab'] ) ? (string) $entry['cps_tab'] : '';
	if ( '' !== $cps_tab ) {
		return mankai_admin_portal_get_settings_tab_url( $cps_tab );
	}
	$mkws = isset( $entry['mkws'] ) ? sanitize_key( (string) $entry['mkws'] ) : '';
	if ( '' !== $mkws ) {
		if ( function_exists( 'mankai_crm_website_hub_url' ) ) {
			return (string) mankai_crm_website_hub_url( $mkws );
		}
		return mankai_admin_portal_url( 'website', array( 'mkws' => $mkws ) );
	}
	$route = isset( $entry['route'] ) ? (string) $entry['route'] : '';
	if ( '' === $route ) {
		return '';
	}
	return mankai_admin_portal_url( $route );
}

/**
 * SVG path markup for a settings panel destination (Feather-style, 24 viewBox).
 *
 * @param string $id Destination id (cps_tab:* | system-health).
 * @return string Inner SVG paths (no svg wrapper), empty when unknown.
 */
function mankai_admin_portal_get_settings_panel_icon_paths( $id ) {
	$id  = (string) $id;
	$map = array(
		'cps_tab:general'                 => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/>',
		'cps_tab:access'                  => '<path d="M21 2l-2 2"/><path d="M11.39 11.61a5.5 5.5 0 11-7.778 7.778 5.5 5.5 0 017.777-7.777z"/><path d="M11.39 11.61L15.5 7.5l3 3L22 7l-3-3-3.5 3.5"/>',
		'cps_tab:routing'                 => '<path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>',
		'cps_tab:portal'                  => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',
		'cps_tab:login'                   => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
		'cps_tab:invoicing'               => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
		'cps_tab:invoicing-invoices'      => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="14" x2="15" y2="14"/><line x1="9" y1="18" x2="13" y2="18"/>',
		'cps_tab:invoicing-payment-plans' => '<path d="M12 2l10 5-10 5L2 7l10-5z"/><path d="M2 17l10 5 10-5M2 12l10 5 10-5"/>',
		'cps_tab:booking-page'            => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M9 16l2 2 4-4"/>',
		'cps_tab:invoicing-tax'           => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
		'cps_tab:payments'                => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
		'cps_tab:gallery'                 => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
		'cps_tab:gallery-protection'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
		'cps_tab:gallery-upsell'          => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
		'cps_tab:gallery-shipping'        => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
		'cps_tab:comm'                    => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
		'cps_tab:comm-smtp'               => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
		'cps_tab:comm-log'                => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="14" y2="17"/>',
		'cps_tab:comm-chat'               => '<path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/>',
		'cps_tab:calendar'                => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'cps_tab:cal-availability'        => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/>',
		'cps_tab:cal-location'            => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0116 0z"/><circle cx="12" cy="10" r="3"/>',
		'cps_tab:testimonials'            => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
		'cps_tab:testimonials-incentives' => '<path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 110-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 100-5C13 2 12 7 12 7z"/>',
		'cps_tab:testimonials-google'     => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/>',
		'cps_tab:import'                  => '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
		'cps_tab:data-management'         => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
		'system-health'                   => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
		'system-health-checks'            => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
	);

	// A module page's own icon (settings-tabs.php), SVG shapes only.
	$module = ( ! isset( $map[ $id ] ) && 0 === strpos( $id, 'cps_tab:' ) && function_exists( 'mankai_admin_portal_settings_module_pages' ) && function_exists( 'wp_kses' ) )
		? ( mankai_admin_portal_settings_module_pages()[ substr( $id, 8 ) ]['icon'] ?? '' ) : '';
	if ( is_string( $module ) && '' !== $module ) {
		$geometry   = array_fill_keys( array( 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'width', 'height', 'points' ), true );
		$map[ $id ] = wp_kses( $module, array_fill_keys( array( 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon' ), $geometry ) );
	}

	/**
	 * Filter settings panel icon SVG paths by destination id.
	 *
	 * @param string $paths Inner SVG markup.
	 * @param string $id    Destination id.
	 */
	$paths = isset( $map[ $id ] ) ? $map[ $id ] : '<circle cx="12" cy="12" r="3"/><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>';
	return (string) apply_filters( 'mankai_admin_portal_settings_panel_icon_paths', $paths, $id );
}

/**
 * Chevron glyph for an expandable rail row.
 *
 * @return string
 */
function mankai_admin_portal_settings_panel_caret_svg() {
	return '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';
}

/**
 * One rail row — a plain link, or a disclosure when the row has children.
 *
 * Placeholder treatment for nested rows (Communications is the only group that
 * has any today): a native <details>/<summary> disclosure with an indented
 * sub-list, open when one of its children is the active page. No JS, no bespoke
 * animation — everything visual lives in the fenced block at the end of
 * assets/css/shell/settings-panel.css so the look can be swapped wholesale once
 * the reference design lands.
 *
 * A row carrying `settings_pageless` has no page of its own, so its summary is
 * a toggle rather than a link; children always render as links.
 *
 * @param mixed    $entry     Registry entry (with optional `children`).
 * @param string   $active_id Active destination id.
 * @param callable $icon_cb   Icon paths callback.
 * @param bool     $is_child  True when rendering inside a sub-list.
 * @return string
 */
function mankai_admin_portal_render_settings_panel_item_html( $entry, $active_id, $icon_cb, $is_child = false ) {
	if ( ! is_array( $entry ) ) {
		return '';
	}
	$id_row = (string) ( $entry['_id'] ?? '' );
	if ( '' === $id_row || 'account-settings' === $id_row ) {
		return '';
	}

	$label    = (string) ( $entry['label'] ?? $id_row );
	$children = ( ! empty( $entry['children'] ) && is_array( $entry['children'] ) ) ? $entry['children'] : array();
	$pageless = ! empty( $entry['settings_pageless'] );
	$active   = (string) $active_id;

	$icon  = '<span class="cp-settings-item__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
		. (string) call_user_func( $icon_cb, $id_row ) . '</svg></span>';
	$text  = '<span class="cp-settings-item__label">' . esc_html( $label ) . '</span>';
	$li_cl = 'cp-settings-group__item' . ( $is_child ? ' cp-settings-group__item--child' : '' );

	if ( empty( $children ) ) {
		$url = mankai_admin_portal_get_settings_panel_item_url( $entry );
		if ( '' === $url || $pageless ) {
			return '';
		}
		$is_active = ( $active === $id_row );
		$class     = 'cp-settings-item' . ( $is_child ? ' cp-settings-item--child' : '' ) . ( $is_active ? ' is-active' : '' );

		$html  = '<li class="' . esc_attr( $li_cl ) . '">';
		$html .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '"';
		$html .= ' data-settings-id="' . esc_attr( $id_row ) . '"';
		if ( $is_active ) {
			$html .= ' aria-current="page"';
		}
		$html .= '>' . $icon . $text . '</a>';
		$html .= '</li>';
		return $html;
	}

	$child_html = '';
	$has_active = ( $active === $id_row );
	foreach ( $children as $child ) {
		if ( is_array( $child ) && (string) ( $child['_id'] ?? '' ) === $active ) {
			$has_active = true;
		}
		$child_html .= mankai_admin_portal_render_settings_panel_item_html( $child, $active, $icon_cb, true );
	}
	if ( '' === $child_html ) {
		return '';
	}

	$sub_id = 'cp-settings-sub-' . sanitize_key( str_replace( ':', '-', $id_row ) );

	$html  = '<li class="' . esc_attr( $li_cl ) . ' cp-settings-group__item--parent">';
	$html .= '<details class="cp-settings-disclosure" data-settings-id="' . esc_attr( $id_row ) . '"' . ( $has_active ? ' open' : '' ) . '>';
	$html .= '<summary class="cp-settings-item cp-settings-item--parent' . ( $has_active ? ' is-open' : '' ) . '">';
	$html .= $icon . $text;
	$html .= '<span class="cp-settings-item__caret" aria-hidden="true">' . mankai_admin_portal_settings_panel_caret_svg() . '</span>';
	$html .= '</summary>';
	$html .= '<ul class="cp-settings-group__list cp-settings-sublist" id="' . esc_attr( $sub_id ) . '">' . $child_html . '</ul>';
	$html .= '</details>';
	$html .= '</li>';

	return $html;
}

/**
 * Shared side-panel chrome (System Settings / Website settings).
 *
 * @param array $args Panel args: id, panel_key, title, close_label (optional), tree (the groups of
 *                    rows), active_id, icon_cb (optional callable for a row's icon paths).
 * @return string
 */
function mankai_admin_portal_render_side_panel_html( array $args ) {
	$id        = (string) ( $args['id'] ?? '' );
	$panel_key = (string) ( $args['panel_key'] ?? '' );
	$title     = (string) ( $args['title'] ?? '' );
	$tree      = ( ! empty( $args['tree'] ) && is_array( $args['tree'] ) ) ? $args['tree'] : array();
	$active_id = (string) ( $args['active_id'] ?? '' );
	$icon_cb   = ( isset( $args['icon_cb'] ) && is_callable( $args['icon_cb'] ) )
		? $args['icon_cb']
		: 'mankai_admin_portal_get_settings_panel_icon_paths';

	if ( '' === $id || '' === $panel_key || empty( $tree ) ) {
		return '';
	}

	$title_id = $id . '-title';
	$list_id  = $id . '-list';

	$html  = '<aside class="cp-settings-panel cp-settings-panel--rail is-open"';
	$html .= ' id="' . esc_attr( $id ) . '"';
	$html .= ' data-cp-side-panel="' . esc_attr( $panel_key ) . '"';
	$html .= ' aria-label="' . esc_attr( $title ) . '"';
	$html .= ' aria-hidden="false"';
	$html .= '>';
	$html .= '<div class="cp-settings-panel__inner">';
	$html .= '<div class="cp-settings-panel__header">';
	$html .= '<div class="cp-settings-panel__header-row">';
	$html .= '<h2 class="cp-settings-panel__title" id="' . esc_attr( $title_id ) . '">' . esc_html( $title ) . '</h2>';
	$html .= '</div>';
	$html .= '</div>';

	$html .= '<div class="cp-settings-panel__scroll" id="' . esc_attr( $list_id ) . '" role="navigation" aria-labelledby="' . esc_attr( $title_id ) . '">';
	foreach ( $tree as $group ) {
		$gid   = (string) ( $group['id'] ?? '' );
		$items = ( ! empty( $group['items'] ) && is_array( $group['items'] ) ) ? $group['items'] : array();
		if ( empty( $items ) ) {
			continue;
		}

		/*
		 * The uppercase GENERAL / BUSINESS / FEATURES / WEBSITE / SYSTEM heading
		 * that used to sit above each group is gone — grouping now reads from
		 * proximity alone. The group order and the data-settings-group hook are
		 * unchanged, so the order/grouping (and any CSS or test that pins it)
		 * still works; only the visible label was dropped.
		 */
		$html .= '<div class="cp-settings-group" data-settings-group="' . esc_attr( $gid ) . '">';
		$html .= '<ul class="cp-settings-group__list">';
		foreach ( $items as $entry ) {
			$html .= mankai_admin_portal_render_settings_panel_item_html( $entry, $active_id, $icon_cb );
		}
		$html .= '</ul>';
		$html .= '</div>';
	}
	$html .= '</div>'; // scroll
	$html .= '</div>'; // inner
	$html .= '</aside>';

	return $html;
}

/**
 * Render the combined Settings rail for the `settings` route (empty when the
 * switcher UI flag is off).
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_render_settings_panel_html( $active_route = '' ) {
	if ( ! function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		|| ! mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		return '';
	}
	if ( ! mankai_admin_portal_settings_rail_available() || ! mankai_admin_portal_is_settings_panel_route( $active_route ) ) {
		return '';
	}
	if ( ! function_exists( 'mankai_admin_portal_get_settings_panel_tree' ) ) {
		return '';
	}

	$mode = function_exists( 'mankai_admin_portal_get_nav_mode_context' )
		? mankai_admin_portal_get_nav_mode_context()
		: 'photographer';
	$tree = mankai_admin_portal_get_combined_settings_panel_tree( $mode );
	$html = mankai_admin_portal_render_side_panel_html(
		array(
			'id'        => 'cp-settings-panel',
			'panel_key' => 'studio',
			'title'     => __( 'Settings', 'mankai-crm' ),
			'tree'      => $tree,
			'active_id' => mankai_admin_portal_get_combined_settings_panel_active_id( $active_route ),
			'icon_cb'   => 'mankai_admin_portal_get_combined_settings_panel_icon_paths',
		)
	);

	/**
	 * Filter System Settings side panel HTML.
	 *
	 * @param string $html         Markup.
	 * @param string $active_route Active route.
	 */
	return (string) apply_filters( 'mankai_admin_portal_settings_panel_html', $html, (string) $active_route );
}

/**
 * Build Website settings panel tree from theme website-settings tabs.
 *
 * Uses {@see mankai_crm_website_tab_definitions()} when the Photography theme
 * is active so the side panel matches the hub tab strip.
 *
 * @return array<int, array{id:string,label:string,items:array<int,array<string,mixed>>}>
 */
function mankai_admin_portal_get_website_settings_panel_tree() {
	if ( ! function_exists( 'mankai_admin_portal_is_website_workspace_available' )
		|| ! mankai_admin_portal_is_website_workspace_available() ) {
		return array();
	}
	$tabs = array();
	if ( function_exists( 'mankai_crm_website_tab_definitions' ) ) {
		$got  = mankai_crm_website_tab_definitions();
		$tabs = is_array( $got ) ? $got : array();
	}

	if ( ! $tabs ) {
		return apply_filters( 'mankai_admin_portal_website_settings_panel_tree', array() );
	}
	$items = array();
	if ( is_array( $tabs ) ) {
		foreach ( $tabs as $mkws => $label ) {
			$mkws = sanitize_key( (string) $mkws );
			if ( '' === $mkws ) {
				continue;
			}
			$items[] = array(
				'_id'   => 'mkws:' . $mkws,
				'mkws'  => $mkws,
				'label' => (string) $label,
			);
		}
	}

	if ( empty( $items ) ) {
		return array();
	}

	$tree = array(
		array(
			'id'    => 'tabs',
			'label' => '',
			'items' => $items,
		),
	);

	/**
	 * Filter Website settings panel tree.
	 *
	 * @param array<int, array{id:string,label:string,items:array}> $tree Tree.
	 */
	return apply_filters( 'mankai_admin_portal_website_settings_panel_tree', $tree );
}

/**
 * Active Website settings panel destination id (`mkws:{key}`).
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_get_website_settings_panel_active_id( $active_route ) {
	if ( 'website' !== (string) $active_route ) {
		return '';
	}
	// The theme's Website pages come first, as in the panel's list; Branding is the theme's first page.
	if ( function_exists( 'mankai_crm_website_valid_mkws_keys' ) ) {
		$mkws  = isset( $_GET['mkws'] ) ? sanitize_key( (string) wp_unslash( $_GET['mkws'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is open.
		$valid = (array) mankai_crm_website_valid_mkws_keys();
		return 'mkws:' . ( in_array( $mkws, $valid, true ) ? $mkws : 'branding' );
	}
	return '';
}

/**
 * Whether the Website settings dock / panel should treat this route as active.
 *
 * @param string $active_route Current mkportal route.
 * @return bool
 */
function mankai_admin_portal_is_website_settings_panel_route( $active_route ) {
	return 'website' === (string) $active_route;
}

/**
 * Icon paths for Website settings destinations (`mkws:*`).
 *
 * @param string $id Destination id.
 * @return string
 */
function mankai_admin_portal_get_website_settings_panel_icon_paths( $id ) {
	$id    = (string) $id;
	$mkws  = ( 0 === strpos( $id, 'mkws:' ) ) ? substr( $id, 5 ) : $id;
	$map   = array(
		'branding'     => '<circle cx="12" cy="12" r="3"/><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>',
		'design'       => '<circle cx="13.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="10.5" r="2.5"/><circle cx="8.5" cy="7.5" r="2.5"/><circle cx="6.5" cy="12.5" r="2.5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 011.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>',
		'chrome'       => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 8h18M3 16h18"/>',
		'pages'        => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'starters'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
		'identity'     => '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
		'layouts'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'demos'        => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
		'routing'      => '<path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>',
		'layout'       => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'navigation'   => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
		'footer'       => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 15h18"/>',
		'contact'      => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
		'four_oh_four' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/>',
		'seo'          => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
		'integrations' => '<path d="M12 2v6M12 16v6M4.93 4.93l4.24 4.24M14.83 14.83l4.24 4.24M2 12h6M16 12h6M4.93 19.07l4.24-4.24M14.83 9.17l4.24-4.24"/>',
		'maintenance'  => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>',
	);
	$paths = isset( $map[ $mkws ] ) ? $map[ $mkws ] : '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/>';

	/**
	 * Filter Website settings panel icon SVG paths.
	 *
	 * @param string $paths Inner SVG markup.
	 * @param string $id    Destination id.
	 */
	return (string) apply_filters( 'mankai_admin_portal_website_settings_panel_icon_paths', $paths, $id );
}

/**
 * One Settings rail for both settings surfaces.
 *
 * Settings (`settings`) and the website hub (`website`) stay separate routes,
 * but share a single rail so the two read as one page. The website tabs land
 * as their own "Website" group, ahead of the System group.
 *
 * @param string $mode Nav mode context (photographer|developer|hybrid).
 * @return array<int, array{id:string,label:string,items:array<int,array<string,mixed>>}>
 */
function mankai_admin_portal_get_combined_settings_panel_tree( $mode = 'photographer' ) {
	$tree = function_exists( 'mankai_admin_portal_get_settings_panel_tree' )
		? mankai_admin_portal_get_settings_panel_tree( $mode )
		: array();
	if ( ! is_array( $tree ) ) {
		$tree = array();
	}

	$tree = mankai_admin_portal_nest_settings_panel_children( $tree );

	$web = function_exists( 'mankai_admin_portal_get_website_settings_panel_tree' )
		? mankai_admin_portal_get_website_settings_panel_tree()
		: array();
	$web = is_array( $web ) ? array_values( $web ) : array();

	if ( ! empty( $web ) ) {
		if ( is_array( $web[0] ) ) {
			$web[0]['id']    = 'website';
			$web[0]['label'] = __( 'Website', 'mankai-crm' );
		}
		// Ahead of System, whatever the group filter did to the order.
		$at = count( $tree );
		foreach ( $tree as $i => $group ) {
			if ( is_array( $group ) && 'system' === (string) ( $group['id'] ?? '' ) ) {
				$at = $i;
				break;
			}
		}
		array_splice( $tree, $at, 0, $web );
	}

	/**
	 * Filter the combined Settings side panel tree.
	 *
	 * @param array<int, array{id:string,label:string,items:array}> $tree Tree.
	 * @param string                                                $mode Nav mode context.
	 */
	$out = apply_filters( 'mankai_admin_portal_combined_settings_panel_tree', $tree, (string) $mode );
	return is_array( $out ) ? $out : $tree;
}

/**
 * Fold rows that declare a `settings_parent` into that parent's `children`.
 *
 * Runs on the rendered (combined) tree only — mankai_admin_portal_get_settings_panel_tree()
 * stays a flat group list, which is what the registry-coverage tests and every
 * non-rail consumer read.
 *
 * A child whose parent is missing from the tree stays where it is rather than
 * disappearing.
 *
 * @param array<int, array<string, mixed>> $tree Group tree.
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_nest_settings_panel_children( array $tree ) {
	// Every id currently in the tree — a child whose parent is absent stays put.
	$known = array();
	foreach ( $tree as $group ) {
		foreach ( ( is_array( $group['items'] ?? null ) ? $group['items'] : array() ) as $item ) {
			if ( is_array( $item ) && '' !== (string) ( $item['_id'] ?? '' ) ) {
				$known[ (string) $item['_id'] ] = true;
			}
		}
	}

	// Pass 1: lift every row that declares a known parent out of its group.
	$claimed = array();
	foreach ( $tree as $gi => $group ) {
		$keep = array();
		foreach ( ( is_array( $group['items'] ?? null ) ? $group['items'] : array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$parent_id = (string) ( $item['settings_parent'] ?? '' );
			if ( '' !== $parent_id && isset( $known[ $parent_id ] ) ) {
				$claimed[ $parent_id ][] = $item;
				continue;
			}
			$keep[] = $item;
		}
		$tree[ $gi ]['items'] = $keep;
	}

	if ( empty( $claimed ) ) {
		return $tree;
	}

	// Pass 2: hand each parent its children (groups are final by now).
	foreach ( $tree as $gi => $group ) {
		foreach ( ( is_array( $group['items'] ?? null ) ? $group['items'] : array() ) as $ii => $item ) {
			$id = is_array( $item ) ? (string) ( $item['_id'] ?? '' ) : '';
			if ( '' !== $id && isset( $claimed[ $id ] ) ) {
				$tree[ $gi ]['items'][ $ii ]['children'] = $claimed[ $id ];
			}
		}
	}

	return $tree;
}

/**
 * Icon paths for the combined rail (routes `mkws:*` to the website map).
 *
 * @param string $id Destination id.
 * @return string
 */
function mankai_admin_portal_get_combined_settings_panel_icon_paths( $id ) {
	$id = (string) $id;
	if ( 0 === strpos( $id, 'mkws:' ) && function_exists( 'mankai_admin_portal_get_website_settings_panel_icon_paths' ) ) {
		return mankai_admin_portal_get_website_settings_panel_icon_paths( $id );
	}
	return mankai_admin_portal_get_settings_panel_icon_paths( $id );
}

/**
 * Active destination id for the combined rail (`mkws:*` on the website route).
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_get_combined_settings_panel_active_id( $active_route ) {
	$route = (string) $active_route;
	if ( 'website' === $route && function_exists( 'mankai_admin_portal_get_website_settings_panel_active_id' ) ) {
		return mankai_admin_portal_get_website_settings_panel_active_id( $route );
	}
	return mankai_admin_portal_get_settings_panel_active_id( $route );
}

/**
 * Render the combined Settings rail for the `website` route.
 *
 * Same tree and title as the `settings` rail — only the element id and
 * panel_key differ, which the shell and the Playwright suite both pin.
 *
 * @param string $active_route Current mkportal route.
 * @return string
 */
function mankai_admin_portal_render_website_settings_panel_html( $active_route = '' ) {
	if ( ! function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		|| ! mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		return '';
	}
	if ( ! mankai_admin_portal_settings_rail_available() || ! mankai_admin_portal_is_website_settings_panel_route( $active_route ) ) {
		return '';
	}

	$mode = function_exists( 'mankai_admin_portal_get_nav_mode_context' )
		? mankai_admin_portal_get_nav_mode_context()
		: 'photographer';
	$tree = mankai_admin_portal_get_combined_settings_panel_tree( $mode );
	if ( empty( $tree ) ) {
		return '';
	}

	$html = mankai_admin_portal_render_side_panel_html(
		array(
			'id'        => 'cp-website-settings-panel',
			'panel_key' => 'website',
			'title'     => __( 'Settings', 'mankai-crm' ),
			'tree'      => $tree,
			'active_id' => mankai_admin_portal_get_combined_settings_panel_active_id( $active_route ),
			'icon_cb'   => 'mankai_admin_portal_get_combined_settings_panel_icon_paths',
		)
	);

	/**
	 * Filter Website settings side panel HTML.
	 *
	 * @param string $html         Markup.
	 * @param string $active_route Active route.
	 */
	return (string) apply_filters( 'mankai_admin_portal_website_settings_panel_html', $html, (string) $active_route );
}
