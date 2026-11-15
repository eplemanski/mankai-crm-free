<?php
/**
 * The staff sidebar's parts: mankai_admin_portal_render_sidebar() (shell.php) splits the nav sections, then builds
 * the brand block, the desktop and phone navigation, and the top bar's utility zone or the left rail's footer
 * from these.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Split the nav sections: the `footer` registry group is pinned to the sidebar bottom (above
 * Help & Docs) instead of scrolling with the workspace groups.
 *
 * @param array $sections Nav sections from mankai_admin_portal_get_nav_sections().
 * @return array{0: array, 1: array} The other sections, then the footer group's items.
 */
function mankai_admin_portal_sidebar_split_footer_sections( $sections ) {
	$footer_items  = array();
	$body_sections = array();
	foreach ( $sections as $section ) {
		if ( isset( $section['key'] ) && 'footer' === $section['key'] ) {
			if ( ! empty( $section['items'] ) && is_array( $section['items'] ) ) {
				foreach ( $section['items'] as $footer_item ) {
					$footer_items[] = $footer_item;
				}
			}
			continue;
		}
		$body_sections[] = $section;
	}

	return array( $body_sections, $footer_items );
}

/**
 * Child route => the top-level item route it belongs to, for the items' active and expanded states.
 *
 * @param array $sections Nav sections (without the footer group).
 * @return array<string, string>
 */
function mankai_admin_portal_sidebar_child_routes( $sections ) {
	$child_routes = function_exists( 'mankai_admin_portal_build_nav_child_route_map' )
		? mankai_admin_portal_build_nav_child_route_map( $sections )
		: array();
	if ( empty( $child_routes ) ) {
		foreach ( $sections as $section ) {
			if ( empty( $section['items'] ) || ! is_array( $section['items'] ) ) {
				continue;
			}
			foreach ( $section['items'] as $item ) {
				if ( empty( $item['children'] ) || ! is_array( $item['children'] ) ) {
					continue;
				}
				$parent_route = isset( $item['route'] ) ? (string) $item['route'] : '';
				foreach ( $item['children'] as $child ) {
					$cr = isset( $child['route'] ) ? (string) $child['route'] : '';
					if ( '' !== $cr && '' !== $parent_route ) {
						$child_routes[ $cr ] = $parent_route;
					}
				}
			}
		}
	}

	return $child_routes;
}

/**
 * The left rail's collapse button, shown beside the brand when the top bar is off.
 *
 * @return string
 */
function mankai_admin_portal_render_sidebar_collapse_button_html() {
	$collapse_label_hide  = __( 'Hide sidebar', 'mankai-crm' );
	$collapse_label_show  = __( 'Show sidebar', 'mankai-crm' );
	$collapse_icon_legacy = '<span class="cp-admin-portal-sidebar__collapse-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg></span>';

	$collapse_btn_legacy  = '<button type="button" class="cp-admin-portal-sidebar__collapse" id="cp-sidebar-collapse" aria-expanded="true" aria-controls="cp-admin-portal-sidebar" aria-label="' . esc_attr( $collapse_label_hide ) . '" title="' . esc_attr( $collapse_label_hide ) . '" data-label-hide="' . esc_attr( $collapse_label_hide ) . '" data-label-show="' . esc_attr( $collapse_label_show ) . '">';
	$collapse_btn_legacy .= $collapse_icon_legacy;
	$collapse_btn_legacy .= '<span class="screen-reader-text">' . esc_html( $collapse_label_hide ) . '</span>';
	$collapse_btn_legacy .= '</button>';

	return $collapse_btn_legacy;
}

/**
 * The sidebar's brand block: the Mankai mark in the top bar, the logo, name and collapse button in the left rail.
 *
 * @param bool   $switcher_on         Whether the top bar (workspace switcher UI) renders.
 * @param string $brand_text          Brand label, already sanitized.
 * @param string $portal_home         Home URL for the brand link.
 * @param string $sidebar_logo        Logo URL for a dark background.
 * @param string $collapse_btn_legacy The left rail's collapse button.
 * @return string
 */
function mankai_admin_portal_render_sidebar_brand_html( $switcher_on, $brand_text, $portal_home, $sidebar_logo, $collapse_btn_legacy ) {
	$html = '';
	if ( $switcher_on ) {
		// Zone 1 of the top bar: the Mankai mark, home. (The workspace switcher
		// chip used to live here; every group is always visible now.)
		$html .= '<div class="cp-admin-portal-sidebar__brand cp-admin-portal-sidebar__brand--desktop-only cp-admin-portal-sidebar__brand--mark">';
		$html .= '<a class="cp-admin-portal-brand cp-admin-portal-brand--mark" href="' . esc_url( $portal_home ) . '" aria-label="' . esc_attr( $brand_text ? $brand_text : __( 'Mankai CRM', 'mankai-crm' ) ) . '" title="' . esc_attr( $brand_text ? $brand_text : __( 'Mankai CRM', 'mankai-crm' ) ) . '">';
		$html .= mankai_admin_portal_render_brand_mark_svg( 36 );
		$html .= '<span class="screen-reader-text">' . esc_html( $brand_text ? $brand_text : __( 'Mankai CRM', 'mankai-crm' ) ) . '</span>';
		$html .= '</a>';
		$html .= '</div>';
	} else {
		$html .= '<div class="cp-admin-portal-sidebar__brand cp-admin-portal-sidebar__brand--desktop-only">';
		$html .= '<a class="cp-admin-portal-brand cp-admin-portal-brand--sidebar" href="' . esc_url( $portal_home ) . '">';
		if ( $sidebar_logo ) {
			$html .= '<img src="' . esc_url( $sidebar_logo ) . '" alt="' . esc_attr( $brand_text ? $brand_text : __( 'CRM', 'mankai-crm' ) ) . '" class="cp-admin-portal-brand__logo" />';
		}
		$html .= '<span class="cp-admin-portal-brand__text">' . esc_html( $brand_text ? $brand_text : __( 'Mankai CRM', 'mankai-crm' ) ) . '</span>';
		$html .= '</a>';
		$html .= $collapse_btn_legacy;
		$html .= '</div>';
	}

	return $html;
}

/**
 * One desktop nav section: its label, then its items.
 *
 * @param array  $section      Nav section (label, items).
 * @param string $active_route Active route.
 * @param array  $child_routes Child route => top-level item route.
 * @return string
 */
function mankai_admin_portal_render_sidebar_nav_section_html( $section, $active_route, $child_routes ) {
	$html      = '';
	$sec_label = isset( $section['label'] ) ? trim( (string) $section['label'] ) : '';
	$html     .= '<div class="cp-admin-portal-nav-section">';
	if ( '' !== $sec_label ) {
		$html .= '<p class="cp-admin-portal-nav-label">' . esc_html( $sec_label ) . '</p>';
	}
	$html .= '<ul class="cp-admin-portal-nav-list">';

	foreach ( $section['items'] as $item ) {
		if ( empty( $item['url'] ) ) {
			continue;
		}
		$html .= mankai_admin_portal_render_sidebar_nav_item_html( $item, $active_route, $child_routes );
	}

	$html .= mankai_admin_portal_render_nav_more_html();
	$html .= '</ul>';
	$html .= '</div>';

	return $html;
}

/**
 * The top bar's "More" item: empty and hidden until admin-portal-shell.js finds the sections do not all fit
 * between the logo and the utility icons, then it lists the ones that moved here. Top bar only.
 *
 * @return string
 */
function mankai_admin_portal_render_nav_more_html() {
	if ( ! function_exists( 'mankai_admin_portal_shell_uses_top_nav' ) || ! mankai_admin_portal_shell_uses_top_nav() ) {
		return '';
	}
	$label = __( 'More', 'mankai-crm' );
	/* translators: %s: navigation item label. */
	$toggle = sprintf( __( 'Toggle %s submenu', 'mankai-crm' ), $label );
	$html   = '<li class="cp-admin-portal-nav-item cp-admin-portal-nav-item--has-children cp-admin-portal-nav-item--more" hidden>';
	$html  .= '<div class="cp-admin-portal-nav-row">';
	$html  .= '<button type="button" class="cp-admin-portal-nav-link cp-admin-portal-nav-link--nav-group"><span>' . esc_html( $label ) . '</span></button>';
	$html  .= '<button type="button" class="cp-admin-portal-nav-toggle" data-ap-subnav-toggle="more" aria-expanded="false" aria-label="' . esc_attr( $toggle ) . '">';
	$html  .= '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
	$html  .= '</button></div>';
	$html  .= '<ul class="cp-admin-portal-subnav cp-admin-portal-subnav--more" data-ap-subnav="more" hidden></ul>';
	$html  .= '</li>';
	return $html;
}

/**
 * The attribute the browser-drawn app finds a nav or dock item by (src/app/frame.php): its route, and the extra
 * address arguments when the item names a filtered view of it (two rows of one route stay apart).
 *
 * @param string $route The item's route.
 * @param string $url   The item's address ('' when the route alone names it).
 * @param string $kind  '' for a top item or a dock item, `child` for a submenu row, `group` for a group row.
 * @return string Escaped attribute with a leading space, or '' for an item with neither route nor address.
 */
function mankai_admin_portal_nav_key_attr( $route, $url, $kind = '' ) {
	parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
	unset( $query['page'], $query['route'] );
	ksort( $query );
	$key = (string) $route . ( $query ? '?' . http_build_query( $query ) : '' );
	if ( '' === $key && '' === (string) $url ) {
		return '';
	}
	// A submenu row and a group row are named apart from the top item they share a route with (Sessions > All Sessions).
	$key = ( '' !== (string) $kind ? $kind . ':' : '' ) . ( '' !== $key ? $key : '_home' );
	return ' data-cp-nav-key="' . esc_attr( $key ) . '"';
}

/**
 * A desktop nav item's state: whether it is the current page, the parent or a peer of it, whether its
 * submenu starts open, and the classes and title its row carries.
 *
 * @param array  $item         Nav item.
 * @param string $active_route Active route.
 * @param array  $child_routes Child route => top-level item route.
 * @return array<string, mixed>
 */
function mankai_admin_portal_sidebar_nav_item_state( $item, $active_route, $child_routes ) {
	$item_route     = isset( $item['route'] ) ? (string) $item['route'] : '';
	$peer_routes    = ( ! empty( $item['peer_routes'] ) && is_array( $item['peer_routes'] ) ) ? $item['peer_routes'] : array();
	$no_ext         = empty( $item['external'] );
	$peer_active    = $no_ext && $peer_routes && in_array( $active_route, $peer_routes, true );
	$nav_query      = isset( $_GET ) && is_array( $_GET ) ? $_GET : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$is_route_match = $no_ext && (
		function_exists( 'mankai_admin_portal_nav_item_matches_request' )
			? mankai_admin_portal_nav_item_matches_request( $item, $active_route, $nav_query )
			: ( $active_route === $item_route )
	);
	$has_children   = ! empty( $item['children'] );
	$child_active   = $has_children && isset( $child_routes[ $active_route ] ) && $child_routes[ $active_route ] === $item_route;
	// Nested children mark the parent active (Rev 2.1 related/parent accent).
	$is_active      = $is_route_match || $peer_active || $child_active;
	$is_nav_group   = ! empty( $item['nav_group'] );
	$is_related     = $child_active || ( $peer_active && ! $is_route_match );
	$top_nav_flyout = function_exists( 'mankai_admin_portal_shell_uses_top_nav' ) && mankai_admin_portal_shell_uses_top_nav();
	// Top bar: flyouts stay closed on load (hover opens them); sidebar keeps expand.
	$is_expanded = $top_nav_flyout ? false : ( $is_active || $child_active );

	$link_class = 'cp-admin-portal-nav-link';
	if ( $is_active && ! ( $is_nav_group && $child_active && ! $is_route_match ) ) {
		$link_class .= ' cp-admin-portal-nav-link--active';
	}
	if ( $is_related ) {
		$link_class .= ' cp-admin-portal-nav-link--related';
	}
	if ( $is_nav_group ) {
		$link_class .= ' cp-admin-portal-nav-link--nav-group';
	}
	$link_title = ! empty( $item['raw_label'] ) ? wp_strip_all_tags( (string) $item['label'] ) : (string) $item['label'];

	$item_class = 'cp-admin-portal-nav-item';
	if ( $has_children ) {
		$item_class .= ' cp-admin-portal-nav-item--has-children';
	}
	if ( $is_nav_group ) {
		$item_class .= ' cp-admin-portal-nav-item--nav-group';
	}
	if ( $is_related ) {
		$item_class .= ' cp-admin-portal-nav-item--child-active';
	}
	$nav_style = isset( $item['nav_style'] ) ? sanitize_key( (string) $item['nav_style'] ) : '';
	if ( 'button' === $nav_style ) {
		$item_class .= ' cp-admin-portal-nav-item--btn';
		$link_class .= ' cp-admin-portal-nav-link--btn';
	} elseif ( 'archive' === $nav_style ) {
		$item_class .= ' cp-admin-portal-nav-item--archive';
		$link_class .= ' cp-admin-portal-nav-link--archive';
	}

	return array(
		'item_route'     => $item_route,
		'no_ext'         => $no_ext,
		'is_route_match' => $is_route_match,
		'has_children'   => $has_children,
		'child_active'   => $child_active,
		'is_nav_group'   => $is_nav_group,
		'top_nav_flyout' => $top_nav_flyout,
		'is_expanded'    => $is_expanded,
		'link_class'     => $link_class,
		'link_title'     => $link_title,
		'item_class'     => $item_class,
	);
}

/**
 * One desktop nav item: an optional divider row, then the item's link, its submenu toggle and its submenu.
 *
 * @param array  $item         Nav item (it has a URL).
 * @param string $active_route Active route.
 * @param array  $child_routes Child route => top-level item route.
 * @return string
 */
function mankai_admin_portal_render_sidebar_nav_item_html( $item, $active_route, $child_routes ) {
	list(
		'item_route'     => $item_route,
		'no_ext'         => $no_ext,
		'is_route_match' => $is_route_match,
		'has_children'   => $has_children,
		'child_active'   => $child_active,
		'is_nav_group'   => $is_nav_group,
		'top_nav_flyout' => $top_nav_flyout,
		'is_expanded'    => $is_expanded,
		'link_class'     => $link_class,
		'link_title'     => $link_title,
		'item_class'     => $item_class,
	) = mankai_admin_portal_sidebar_nav_item_state( $item, $active_route, $child_routes );

	$html = '';
	if ( ! empty( $item['divider_before'] ) ) {
		$html .= '<li class="cp-admin-portal-nav-item cp-admin-portal-nav-item--rule" role="presentation">';
		$html .= '<span class="cp-admin-portal-nav-rule"></span>';
		if ( ! empty( $item['divider_label'] ) ) {
			$html .= '<span class="cp-admin-portal-nav-rule-label">' . esc_html( (string) $item['divider_label'] ) . '</span>';
		}
		$html .= '</li>';
	}
	$html .= '<li class="' . esc_attr( $item_class ) . '">';

	$ext_attrs    = ! empty( $item['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
	$html        .= '<div class="cp-admin-portal-nav-row">';
	$aria_current = ( $is_route_match && $no_ext && ! $is_nav_group ) ? ' aria-current="page"' : '';
	$html        .= '<a href="' . esc_url( $item['url'] ) . '"' . $ext_attrs . ' class="' . esc_attr( $link_class ) . ( ! empty( $item['external'] ) ? ' cp-admin-portal-nav-link--help-docs' : '' ) . '"' . $aria_current . ' title="' . esc_attr( $link_title ) . '"' . ( function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $item_route, (string) $item['url'] ) : '' ) . '>';
	// Top-level bar items go icon-free in the flat top nav; the icon
	// budget is spent one level down, on each dropdown's sub items.
	if ( ! $top_nav_flyout ) {
		$item_icon = isset( $item['icon'] ) ? (string) $item['icon'] : 'dashicons-admin-generic';
		if ( function_exists( 'mankai_admin_portal_nav_item_icon_html' ) ) {
			$html .= mankai_admin_portal_nav_item_icon_html( $item_icon, 18 );
		} elseif ( strpos( $item_icon, 'svg:' ) === 0 ) {
			$svg_paths = substr( $item_icon, 4 );
			$html     .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $svg_paths . '</svg></span>';
		} else {
			$html .= '<span class="dashicons ' . esc_attr( $item_icon ) . '" aria-hidden="true"></span>';
		}
	}
	$html .= '<span' . ( ! empty( $item['external'] ) ? ' class="cp-admin-portal-nav-link--help-docs__txt"' : '' ) . '>' . ( ! empty( $item['raw_label'] ) ? wp_kses_post( $item['label'] ) : esc_html( $item['label'] ) ) . '</span>';
	$html .= mankai_admin_portal_nav_badge_html_for( $item );
	if ( ! empty( $item['external'] ) ) {
		$html .= '<svg class="cp-admin-portal-nav-link--help-docs__ext" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';
	}
	$html .= '</a>';

	if ( $has_children ) {
		/* translators: %s: navigation item label. */
		$toggle_label = sprintf( __( 'Toggle %s submenu', 'mankai-crm' ), $link_title );
		// Force-expand when a nested/peer child is active so sessionStorage cannot
		// collapse it. Never in the top bar: `data-ap-forced` opts the item out of
		// the hover-flyout wiring, which would pin the dropdown open on that page.
		$forced_attr = ( $child_active && ! $top_nav_flyout ) ? ' data-ap-forced="1"' : '';
		$html       .= '<button type="button" class="cp-admin-portal-nav-toggle" data-ap-subnav-toggle="' . esc_attr( $item_route ) . '"' . $forced_attr . ' aria-expanded="' . ( $is_expanded ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $toggle_label ) . '">';
		$html       .= '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
		$html       .= '</button>';
	}
	$html .= '</div>';

	if ( $has_children ) {
		// The mega panel is a top-bar treatment only: in the left rail the
		// same children render as one column with the headings inline.
		$html .= mankai_admin_portal_render_nav_subnav_html(
			(array) $item['children'],
			$active_route,
			$item_route,
			(bool) $is_expanded,
			(bool) $top_nav_flyout,
			1,
			! empty( $item['nav_mega'] ) && $top_nav_flyout
		);
	}

	$html .= '</li>';

	return $html;
}

/**
 * The phone navigation inside the sidebar: its links, the larger-display tip and Help & Docs.
 *
 * @param array  $mobile_nav    Items from mankai_admin_portal_get_mobile_nav_items().
 * @param string $nav_active    Active route, normalized for the phone navigation.
 * @param string $wp_admin_hint Advanced settings URL.
 * @param string $docs_url      Help and documentation URL.
 * @return string
 */
function mankai_admin_portal_render_sidebar_mobile_nav_html( $mobile_nav, $nav_active, $wp_admin_hint, $docs_url ) {
	$html  = '';
	$html .= '<nav class="cp-admin-portal-sidebar__mobile-nav" aria-label="' . esc_attr__( 'Mobile CRM navigation', 'mankai-crm' ) . '">';
	$html .= '<ul class="cp-admin-portal-mobile-nav-list">';
	foreach ( $mobile_nav as $mitem ) {
		$m_route  = (string) ( $mitem['route'] ?? '' );
		$m_active = ( $nav_active === $m_route );
		$m_class  = 'cp-admin-portal-nav-link cp-admin-portal-mobile-nav-link' . ( $m_active ? ' cp-admin-portal-nav-link--active' : '' );
		$html    .= '<li class="cp-admin-portal-mobile-nav-item">';
		$html    .= '<a href="' . esc_url( $mitem['url'] ) . '" class="' . esc_attr( $m_class ) . '"' . ( $m_active ? ' aria-current="page"' : '' ) . ( function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $m_route, (string) $mitem['url'] ) : '' ) . '>';
		if ( strpos( $mitem['icon'], 'svg:' ) === 0 ) {
			$svg_paths = substr( $mitem['icon'], 4 );
			$html     .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $svg_paths . '</svg></span>';
		}
		$html .= '<span>' . ( ! empty( $mitem['raw_label'] ) ? wp_kses_post( $mitem['label'] ) : esc_html( $mitem['label'] ) ) . '</span>';
		$html .= '</a></li>';
	}
	$html .= '</ul>';
	$html .= '<div class="cp-admin-portal-mobile-nav-tip" role="note">';
	$html .= '<p class="cp-ap-nav-display-hint">';
	$html .= esc_html__( 'Some screens work best on a larger display. Use advanced settings for galleries, workflows, and financial tools.', 'mankai-crm' );
	$html .= ' <a class="cp-ap-nav-display-hint__link" href="' . esc_url( $wp_admin_hint ) . '">' . esc_html__( 'Advanced settings', 'mankai-crm' ) . '</a>';
	$html .= '</p>';
	$html .= '</div>';
	$html .= '<div class="cp-admin-portal-mobile-nav-help">';
	$html .= '<a href="' . esc_url( $docs_url ) . '" target="_blank" rel="noopener" class="cp-admin-portal-nav-link cp-admin-portal-mobile-nav-help-link" title="' . esc_attr__( 'Help and documentation (opens in a new tab)', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>';
	$html .= '<span>' . esc_html__( 'Help & Docs', 'mankai-crm' ) . '</span></a>';
	$html .= '</div>';
	$html .= '</nav>';

	return $html;
}

/**
 * The top bar's utility zone: the chrome toggle, search, the Settings gear and the account menu.
 *
 * @param array  $footer_items The footer group's items.
 * @param string $active_route Active route.
 * @return string
 */
function mankai_admin_portal_render_sidebar_top_bar_dock_html( $footer_items, $active_route ) {
	$user         = wp_get_current_user();
	$account_name = ( $user instanceof WP_User && $user->ID ) ? (string) $user->display_name : __( 'Account', 'mankai-crm' );
	$account_url  = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'account-settings' ) : '';
	$account_av   = ( $user instanceof WP_User && $user->ID )
		? mankai_admin_portal_strip_avatar_link_wrappers( function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( $user->ID, $user->display_name, '', 'cp-admin-portal-sidebar__account-avatar-img' ) : '' )
		: '';

	$html  = '';
	$html .= '<div class="cp-admin-portal-sidebar__dock" role="navigation" aria-label="' . esc_attr__( 'Account and utilities', 'mankai-crm' ) . '">';

	if ( function_exists( 'mankai_admin_portal_render_chrome_toggle_html' ) ) {
		$html .= mankai_admin_portal_render_chrome_toggle_html( 'dock' );
	}

	// Zone 3: search, Settings, account. Icons only — the bar stays a bar.
	$html .= '<div class="cp-admin-portal-sidebar__dock-actions">';
	$html .= mankai_admin_portal_render_search_trigger_html( 'cp-admin-portal-search-trigger--dock', '', true );
	foreach ( $footer_items as $item ) {
		$html .= mankai_admin_portal_render_settings_icon_link_html( $item, $active_route );
	}
	$html .= '</div>';

	$html .= '<div class="cp-admin-portal-sidebar__account-wrap" data-ap-profile>';
	$html .= '<button type="button" class="cp-admin-portal-sidebar__account" data-ap-profile-toggle aria-expanded="false" aria-haspopup="true" aria-controls="cp-admin-portal-account-menu" aria-label="' . esc_attr__( 'Account menu', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-admin-portal-sidebar__account-avatar" aria-hidden="true">' . $account_av . '</span>';
	$html .= '<span class="cp-admin-portal-sidebar__account-meta">';
	$html .= '<span class="cp-admin-portal-sidebar__account-name">' . esc_html( $account_name ? $account_name : __( 'Account', 'mankai-crm' ) ) . '</span>';
	$html .= '</span>';
	$html .= '<span class="cp-admin-portal-sidebar__account-caret" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><polyline points="6 9 12 15 18 9" fill="none" stroke="currentColor" stroke-width="2"/></svg></span>';
	$html .= '</button>';
	$html .= '<div class="cp-admin-portal-sidebar__account-menu" id="cp-admin-portal-account-menu" data-ap-profile-menu hidden>';
	// Search and Settings moved out to the bar's utility zone above.
	$menu_rows = '';
	if ( function_exists( 'mankai_admin_portal_render_minibrain_trigger_button' ) ) {
		$menu_rows .= mankai_admin_portal_render_minibrain_trigger_button( 'menu' );
	}
	$html .= $menu_rows;
	if ( $account_url ) {
		if ( '' !== trim( $menu_rows ) ) {
			$html .= '<div class="cp-admin-portal-sidebar__account-menu-sep" role="separator"></div>';
		}
		$html .= '<a class="cp-admin-portal-sidebar__account-item" href="' . esc_url( $account_url ) . '" data-cp-side-panel-trigger="account" aria-controls="cp-account-panel" aria-expanded="false">';
		$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>';
		$html .= '<span class="cp-admin-portal-sidebar__account-item-label">' . esc_html__( 'Account settings', 'mankai-crm' ) . '</span>';
		$html .= '</a>';
	}
	// Log out, last and set apart: a plain link (never a form or a script), so the page's logout handler drops this
	// browser's push subscription and saved pages before it goes (mankai_admin_portal_staff_logout_url()).
	$logout_url = function_exists( 'mankai_admin_portal_staff_logout_url' ) ? mankai_admin_portal_staff_logout_url() : wp_logout_url();
	$html      .= '<div class="cp-admin-portal-sidebar__account-menu-sep" role="separator"></div>';
	$html      .= '<a class="cp-admin-portal-sidebar__account-item cp-admin-portal-sidebar__account-item--danger" href="' . esc_url( $logout_url ) . '">';
	$html      .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg></span>';
	$html      .= '<span class="cp-admin-portal-sidebar__account-item-label">' . esc_html__( 'Log out', 'mankai-crm' ) . '</span>';
	$html      .= '</a>';
	$html      .= '</div>';
	$html      .= '</div>';

	$html .= '</div>';

	return $html;
}

/**
 * The left rail's footer: search and the footer group's links, then Help & Docs.
 *
 * @param array  $footer_items The footer group's items.
 * @param string $active_route Active route.
 * @param string $docs_url     Help and documentation URL.
 * @return string
 */
function mankai_admin_portal_render_sidebar_rail_footer_html( $footer_items, $active_route, $docs_url ) {
	$html = '';
	if ( ! empty( $footer_items ) ) {
		$html .= '<div class="cp-admin-portal-sidebar__footer-nav" role="navigation" aria-label="' . esc_attr__( 'Configuration', 'mankai-crm' ) . '">';
		$html .= '<ul class="cp-admin-portal-nav-list">';
		$html .= '<li class="cp-admin-portal-nav-item cp-admin-portal-sidebar__dock-item--search">';
		$html .= mankai_admin_portal_render_search_trigger_html( 'cp-admin-portal-search-trigger--dock' );
		$html .= '</li>';
		foreach ( $footer_items as $item ) {
			if ( empty( $item['url'] ) ) {
				continue;
			}
			$item_route  = isset( $item['route'] ) ? (string) $item['route'] : '';
			$peer_routes = ( ! empty( $item['peer_routes'] ) && is_array( $item['peer_routes'] ) ) ? $item['peer_routes'] : array();
			$is_match    = ( $active_route === $item_route );
			$is_active   = $is_match || ( $peer_routes && in_array( $active_route, $peer_routes, true ) );
			$link_class  = 'cp-admin-portal-nav-link' . ( $is_active ? ' cp-admin-portal-nav-link--active' : '' );
			$item_label  = (string) ( $item['label'] ?? '' );
			$item_icon   = isset( $item['icon'] ) ? (string) $item['icon'] : 'dashicons-admin-generic';

			$html .= '<li class="cp-admin-portal-nav-item">';
			$html .= '<a href="' . esc_url( $item['url'] ) . '" class="' . esc_attr( $link_class ) . '"' . ( $is_match ? ' aria-current="page"' : '' ) . ' title="' . esc_attr( $item_label ) . '">';
			if ( strpos( $item_icon, 'svg:' ) === 0 ) {
				$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . substr( $item_icon, 4 ) . '</svg></span>';
			} else {
				$html .= '<span class="dashicons ' . esc_attr( $item_icon ) . '" aria-hidden="true"></span>';
			}
			$html .= '<span>' . esc_html( $item_label ) . '</span>';
			$html .= '</a>';
			$html .= '</li>';
		}
		$html .= '</ul>';
		$html .= '</div>';
	}

	$html .= '<div class="cp-admin-portal-sidebar__footer cp-admin-portal-sidebar__footer--help" role="navigation" aria-label="' . esc_attr__( 'Help and documentation', 'mankai-crm' ) . '">';
	$html .= '<a href="' . esc_url( $docs_url ) . '" target="_blank" rel="noopener noreferrer" class="cp-admin-portal-nav-link cp-admin-portal-nav-link--help-docs cp-admin-portal-sidebar__help-link" title="' . esc_attr__( 'Help and documentation (opens in a new tab)', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>';
	$html .= '<span class="cp-admin-portal-nav-link--help-docs__txt">' . esc_html__( 'Help & Docs', 'mankai-crm' ) . '</span>';
	$html .= '<svg class="cp-admin-portal-nav-link--help-docs__ext" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';
	$html .= '</a>';
	$html .= '</div>';

	return $html;
}
