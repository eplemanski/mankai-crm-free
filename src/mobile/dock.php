<?php
/**
 * The phone app's bottom bar: Home, Sessions (when that module is on), Messages, Calendar and More. Each
 * place is its icon above its name; the open one is marked by color alone.
 *
 * More is a page of its own (src/mobile/more-page.php, route `more`): who is signed in, then the pages the bar
 * does not hold. The rows of that page come from here (mankai_mobile_more_items()), so the bar knows which
 * pages belong to More and marks More while one of them is open. A module adds a row for its own phone page
 * through the mankai_mobile_more_items filter.
 *
 * The shell prints the bar on the phone surface only (mankai_admin_portal_render_bottom_dock(),
 * src/shell/shell.php, hands it to mankai_mobile_render_dock()); every other surface keeps the shell's own bar.
 *
 * Look: assets/css/mobile/mobile-06-clients-search.css, "BOTTOM DOCK".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The route of the More page.
 *
 * @return string
 */
function mankai_mobile_more_route() {
	return 'more';
}

/**
 * The routes the bar itself holds; every other phone page is reached through More.
 *
 * @return string[]
 */
function mankai_mobile_dock_bar_routes() {
	return array( '', 'sessions', 'communications', 'calendar' );
}

/**
 * The tile colors a More row may ask for. One solid color per row, white icon on it.
 *
 * @return string[]
 */
function mankai_mobile_more_tones() {
	return array( 'blue', 'violet', 'orange', 'green', 'teal', 'pink', 'slate', 'red' );
}

/**
 * The More rows the free phone app has: Clients, Today's Tasks and Expenses, each only for someone who may
 * open it.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_mobile_more_base_items() {
	$items   = array();
	$items[] = array(
		'key'   => 'clients',
		'label' => __( 'Clients', 'mankai-crm' ),
		'route' => 'users',
		'icon'  => 'users',
		'tone'  => 'violet',
	);
	if ( current_user_can( 'manage_options' ) && function_exists( 'mankai_minibrain_phone_count' ) ) {
		$items[] = array(
			'key'   => 'tasks',
			'label' => __( 'Today’s Tasks', 'mankai-crm' ),
			'route' => 'tasks',
			'icon'  => 'cards',
			'tone'  => 'orange',
			'badge' => (int) mankai_minibrain_phone_count(),
		);
	}
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && function_exists( 'mankai_mobile_data_expenses' ) ) {
		$items[] = array(
			'key'   => 'expenses',
			'label' => __( 'Expenses', 'mankai-crm' ),
			'route' => 'expenses',
			'icon'  => 'receipt',
			'tone'  => 'green',
		);
	}
	return $items;
}

/**
 * One More row brought to the shape the page prints, or null when it has no label or nowhere to go.
 *
 * @param mixed $item A row: key, label, route (or url), icon (a mankai_mobile_icon() name), tone, badge.
 * @return array<string,mixed>|null
 */
function mankai_mobile_more_clean_item( $item ) {
	if ( ! is_array( $item ) ) {
		return null;
	}
	$label = trim( wp_strip_all_tags( (string) ( $item['label'] ?? '' ) ) );
	$route = trim( (string) ( $item['route'] ?? '' ), '/' );
	$url   = (string) ( $item['url'] ?? '' );
	if ( '' === $url && '' !== $route && function_exists( 'mankai_admin_portal_url' ) ) {
		$url = mankai_admin_portal_url( $route, array( 'cp_surface' => 'mobile' ) );
	}
	if ( '' === $label || '' === $url ) {
		return null;
	}
	$tone = sanitize_key( (string) ( $item['tone'] ?? '' ) );
	$icon = sanitize_key( (string) ( $item['icon'] ?? '' ) );
	return array(
		'key'   => sanitize_key( (string) ( $item['key'] ?? $route ) ),
		'label' => $label,
		'route' => $route,
		'url'   => $url,
		'icon'  => '' !== mankai_mobile_icon( $icon ) ? $icon : 'chevron-right',
		'tone'  => in_array( $tone, mankai_mobile_more_tones(), true ) ? $tone : 'slate',
		'badge' => max( 0, (int) ( $item['badge'] ?? 0 ) ),
	);
}

/**
 * The rows of the More page, in order: the free app's, then a module's, then any place a module put on the
 * shell's bar list that the phone bar does not hold.
 *
 * @param array<int,array<string,mixed>> $dock_items Items from mankai_admin_portal_get_dock_nav_items().
 * @return array<int,array<string,mixed>>
 */
function mankai_mobile_more_items( array $dock_items = array() ) {
	/**
	 * Filters the rows of the phone app's More page.
	 *
	 * A module adds a row for its own phone page here (and only for someone who may open it): key, label,
	 * route (a phone route) or url, icon (a mankai_mobile_icon() name), tone (one of
	 * mankai_mobile_more_tones()) and, optionally, badge (a count).
	 *
	 * @param array<int,array<string,mixed>> $items The free app's rows.
	 */
	$items = (array) apply_filters( 'mankai_mobile_more_items', mankai_mobile_more_base_items() );
	foreach ( $dock_items as $dock_item ) {
		$route = (string) ( $dock_item['route'] ?? '' );
		if ( ! in_array( $route, mankai_mobile_dock_bar_routes(), true ) ) {
			$items[] = array(
				'key'   => $route,
				'label' => (string) ( $dock_item['label'] ?? '' ),
				'route' => $route,
			);
		}
	}
	$out  = array();
	$seen = array();
	foreach ( $items as $item ) {
		$clean = mankai_mobile_more_clean_item( $item );
		$mark  = null === $clean ? '' : ( '' !== $clean['route'] ? $clean['route'] : $clean['url'] );
		if ( null !== $clean && ! isset( $seen[ $mark ] ) ) {
			$seen[ $mark ] = true;
			$out[]         = $clean;
		}
	}
	return $out;
}

/**
 * Whether More is the open place: the More page itself, the Account page it leads to, or a page of one of
 * its rows (by the page's own route first, then by the route the shell maps it to).
 *
 * @param array<int,array<string,mixed>> $items        Rows from mankai_mobile_more_items().
 * @param string                         $active_route The page's route.
 * @return bool
 */
function mankai_mobile_more_is_open( array $items, $active_route ) {
	$raw = (string) strtok( trim( (string) $active_route, '/' ) . '/', '/' );
	if ( in_array( $raw, array( mankai_mobile_more_route(), 'account-settings' ), true ) ) {
		return true;
	}
	$mapped = function_exists( 'mankai_admin_portal_normalize_mobile_active_route' ) ? (string) mankai_admin_portal_normalize_mobile_active_route( $active_route ) : $raw;
	foreach ( $items as $item ) {
		if ( '' !== $item['route'] && in_array( $item['route'], array( $raw, $mapped ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * One place of the bar: the icon (with a count on it when there is one) above the name.
 *
 * @param array<string,mixed> $place url, label, aria (the spoken name), icon_html, badge, active, current
 *                                   (aria-current), key_attr (the shell's nav key attribute).
 * @return string
 */
function mankai_mobile_dock_place( array $place ) {
	$badge = max( 0, (int) ( $place['badge'] ?? 0 ) );
	$html  = '<a href="' . esc_url( (string) $place['url'] ) . '" class="cp-admin-portal-dock__item' . ( ! empty( $place['active'] ) ? ' is-active' : '' ) . '"';
	$html .= ! empty( $place['current'] ) ? ' aria-current="page"' : '';
	$html .= ' aria-label="' . esc_attr( (string) ( $place['aria'] ?? $place['label'] ) ) . '"' . (string) ( $place['key_attr'] ?? '' ) . '>';
	$html .= '<span class="cp-admin-portal-dock__icon-wrap"><span class="cp-admin-portal-dock__glyph" aria-hidden="true">' . (string) $place['icon_html'] . '</span>';
	if ( $badge > 0 ) {
		$html .= '<span class="cp-admin-portal-dock__badge" aria-hidden="true">' . esc_html( $badge > 99 ? '99+' : (string) $badge ) . '</span>';
	}
	return $html . '</span><span class="cp-admin-portal-dock__label" aria-hidden="true">' . esc_html( (string) $place['label'] ) . '</span></a>';
}

/**
 * The word a bar place shows under its icon. A place is about 72 px wide on a phone, so the bar has its own short
 * word for each of its places ("Sessioner" where the page itself is "Fotograferinger"); the full name stays in the
 * place's aria-label and everywhere else. A label a module or the studio changed is shown as it is.
 *
 * @param string $route The place's route.
 * @param string $label Its full label.
 * @return string
 */
function mankai_mobile_dock_short_label( $route, $label ) {
	$places = array(
		''               => array( __( 'Home', 'mankai-crm' ), _x( 'Home', 'phone tab bar: one short word under an icon', 'mankai-crm' ) ),
		'sessions'       => array( __( 'Sessions', 'mankai-crm' ), _x( 'Sessions', 'phone tab bar: one short word under an icon', 'mankai-crm' ) ),
		'communications' => array( __( 'Messages', 'mankai-crm' ), _x( 'Messages', 'phone tab bar: one short word under an icon', 'mankai-crm' ) ),
		'calendar'       => array( __( 'Calendar', 'mankai-crm' ), _x( 'Calendar', 'phone tab bar: one short word under an icon', 'mankai-crm' ) ),
	);
	$route = (string) $route;
	return isset( $places[ $route ] ) && (string) $label === $places[ $route ][0] ? $places[ $route ][1] : (string) $label;
}

/**
 * One of the shell's bar items (Home, Sessions, Messages, Calendar) as a place of the phone bar.
 *
 * @param array<string,mixed> $item   An item from mankai_admin_portal_get_dock_nav_items().
 * @param bool                $active Whether it is the open page.
 * @return string
 */
function mankai_mobile_dock_link( array $item, $active ) {
	$route = (string) ( $item['route'] ?? '' );
	$label = wp_strip_all_tags( (string) ( $item['label'] ?? '' ) );
	$badge = isset( $item['dock_badge'] ) ? max( 0, (int) $item['dock_badge'] ) : 0;
	$aria  = $label;
	if ( $badge > 0 ) {
		$aria .= ' (' . sprintf(
			/* translators: %d: number of conversations that need the studio's reply */
			_n( '%d needs a reply', '%d need a reply', $badge, 'mankai-crm' ),
			$badge
		) . ')';
	}
	$icon = '';
	if ( 0 === strpos( (string) ( $item['icon'] ?? '' ), 'svg:' ) ) {
		$icon = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">' . substr( (string) $item['icon'], 4 ) . '</svg>';
	}
	return mankai_mobile_dock_place(
		array(
			'url'       => (string) ( $item['url'] ?? '' ),
			'label'     => mankai_mobile_dock_short_label( $route, $label ),
			'aria'      => $aria,
			'icon_html' => $icon,
			'badge'     => $badge,
			'active'    => $active,
			'current'   => $active,
			'key_attr'  => function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $route, (string) ( $item['url'] ?? '' ) ) : '',
		)
	);
}

/**
 * The phone app's bottom bar.
 *
 * @param string $active_route    The page's route.
 * @param bool   $is_photographer Whether the Sessions module is on.
 * @return string
 */
function mankai_mobile_render_dock( $active_route, $is_photographer ) {
	$nav_active = function_exists( 'mankai_admin_portal_normalize_mobile_active_route' ) ? (string) mankai_admin_portal_normalize_mobile_active_route( $active_route ) : (string) $active_route;
	$raw        = (string) strtok( trim( (string) $active_route, '/' ) . '/', '/' );
	$dock_items = function_exists( 'mankai_admin_portal_get_dock_nav_items' ) ? (array) mankai_admin_portal_get_dock_nav_items( $is_photographer ) : array();
	$on_more    = mankai_mobile_more_is_open( mankai_mobile_more_items( $dock_items ), $active_route );

	$html  = '<nav class="cp-admin-portal-dock" aria-label="' . esc_attr__( 'Primary navigation', 'mankai-crm' ) . '">';
	$html .= '<div class="cp-admin-portal-dock__inner">';
	foreach ( $dock_items as $item ) {
		$route = (string) ( $item['route'] ?? '' );
		if ( in_array( $route, mankai_mobile_dock_bar_routes(), true ) ) {
			$html .= mankai_mobile_dock_link( $item, ! $on_more && $nav_active === $route );
		}
	}
	$html .= mankai_mobile_dock_place(
		array(
			'url'       => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( mankai_mobile_more_route(), array( 'cp_surface' => 'mobile' ) ) : '',
			'label'     => __( 'More', 'mankai-crm' ),
			'icon_html' => mankai_mobile_icon( 'more-horizontal', 24 ),
			'active'    => $on_more,
			'current'   => mankai_mobile_more_route() === $raw,
		)
	);
	return $html . '</div></nav>';
}
