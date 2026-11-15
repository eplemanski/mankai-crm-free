<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the close link, title and actions of the exit style header.
 *
 * @param string $route_key     Current route key.
 * @param int    $project_id    Related project or entity ID.
 * @param array  $trail         Trail context for the route.
 * @param string $here_lbl      Label of the current page.
 * @param string $dashboard_url URL of the portal dashboard.
 * @return string Header HTML.
 */
function mankai_portal_render_shell_header_exit( $route_key, $project_id, $trail, $here_lbl, $dashboard_url ) {
	$html = '';

	$exit      = function_exists( 'mankai_portal_get_shell_exit_copy' )
		? mankai_portal_get_shell_exit_copy( $route_key )
		: array(
			'label'   => __( 'Close', 'mankai-crm' ),
			'variant' => 'close',
		);
	$exit_lbl  = (string) ( $exit['label'] ?? __( 'Close', 'mankai-crm' ) );
	$exit_url  = (string) ( $trail['parent_url'] ?? $dashboard_url );
	$entity_id = absint( $project_id );
	if ( ! $entity_id ) {
		// The first of these the address carries names the record.
		foreach ( array( 'project_id', 'session_id', 'cp_bill_project', 'cp_print_order', 'quote_id' ) as $record_arg ) {
			if ( mankai_request_has_get( $record_arg ) ) {
				$entity_id = mankai_request_get_int( $record_arg );
				break;
			}
		}
	}
	$exit_acts = function_exists( 'mankai_portal_get_shell_exit_actions' )
		? mankai_portal_get_shell_exit_actions( $route_key, $entity_id )
		: array();

	$html .= '<div class="cp-app-header__exit-left">';
	$html .= '<a class="cp-app-header__exit" href="' . esc_url( $exit_url ) . '" aria-label="' . esc_attr( $exit_lbl ) . '">';
	$html .= '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
	$html .= '<span class="cp-app-header__exit-label">' . esc_html( $exit_lbl ) . '</span>';
	$html .= '</a>';
	$html .= '</div>';
	if ( '' !== $here_lbl ) {
		$html .= '<div class="cp-app-header__exit-title" aria-current="page">' . esc_html( $here_lbl ) . '</div>';
	} else {
		$html .= '<div class="cp-app-header__exit-title" aria-hidden="true"></div>';
	}
	$html .= '<div class="cp-app-header__content">';
	if ( ! empty( $exit_acts ) ) {
		$html .= '<div class="cp-app-header__exit-actions">';
		foreach ( $exit_acts as $act ) {
			$act_lbl = sanitize_text_field( (string) ( $act['label'] ?? '' ) );
			$act_url = (string) ( $act['url'] ?? '' );
			$act_js  = (string) ( $act['onclick'] ?? '' );
			if ( '' === $act_lbl || '' === $act_url ) {
				continue;
			}
			$html .= '<a class="cp-app-header__exit-action" href="' . esc_url( $act_url ) . '"';
			if ( '' !== $act_js ) {
				$html .= ' onclick="' . esc_attr( $act_js ) . '"';
			}
			$html .= '>' . esc_html( $act_lbl ) . '</a>';
		}
		$html .= '</div>';
	}

	return $html;
}

/**
 * Renders the logo area of the standard header.
 *
 * @param string $hello         Greeting markup, or an empty string.
 * @param string $logo_url      Logo URL, or an empty string.
 * @param string $brand_text    Brand text.
 * @param string $dashboard_url URL of the portal dashboard.
 * @return string Logo area HTML.
 */
function mankai_portal_render_shell_header_brand( $hello, $logo_url, $brand_text, $dashboard_url ) {
	$html = '';

	$html .= '<div class="cp-app-header__logo-area">';
	if ( '' !== $hello ) {
		if ( $logo_url ) {
			$html .= '<a class="cp-shell-brand cp-shell-brand--mark" href="' . esc_url( $dashboard_url ) . '">';
			$html .= '<img class="cp-shell-brand__logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $brand_text ? $brand_text : __( 'Portal', 'mankai-crm' ) ) . '" loading="lazy" decoding="async" />';
			$html .= '</a>';
		}
		$html .= $hello;
	} else {
		$html .= '<a class="cp-shell-brand" href="' . esc_url( $dashboard_url ) . '">';
		if ( $logo_url ) {
			$html .= '<img class="cp-shell-brand__logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $brand_text ? $brand_text : __( 'Portal', 'mankai-crm' ) ) . '" loading="lazy" decoding="async" />';
		}
		if ( $brand_text ) {
			$html .= '<span class="cp-shell-brand__text">' . esc_html( $brand_text ) . '</span>';
		}
		$html .= '</a>';
	}
	$html .= '</div>';

	return $html;
}

/**
 * Renders the back and current page pill that replaces a nav tab on record pages.
 *
 * @param array $trail Trail context for the route, or an empty array.
 * @return string Trail pill HTML, or an empty string.
 */
function mankai_portal_render_shell_header_trail( $trail ) {
	$trail_html = '';
	if ( ! empty( $trail ) ) {
		$back_lbl = sprintf(
			/* translators: %s: parent page name */
			__( 'Back to %s', 'mankai-crm' ),
			(string) $trail['parent_label']
		);
		$trail_html  = '<span class="cp-pill-nav__trail" data-cp-nav-trail="1">';
		$trail_html .= '<a class="cp-pill-nav__trail-back" href="' . esc_url( (string) $trail['parent_url'] ) . '" aria-label="' . esc_attr( $back_lbl ) . '">';
		$trail_html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';
		$trail_html .= '</a>';
		$trail_html .= '<a class="cp-pill-nav__trail-root" href="' . esc_url( (string) $trail['parent_url'] ) . '">' . esc_html( (string) $trail['parent_label'] ) . '</a>';
		$trail_html .= '<span class="cp-pill-nav__trail-sep" aria-hidden="true">&rsaquo;</span>';
		$trail_html .= '<span class="cp-pill-nav__trail-here" aria-current="page">' . esc_html( (string) $trail['here_label'] ) . '</span>';
		$trail_html .= '</span>';
	}

	return $trail_html;
}

/**
 * Renders the pill navigation of the standard header.
 *
 * @param array<int, array<string, mixed>> $nav_items  Primary navigation rows.
 * @param array                            $trail      Trail context for the route.
 * @param string                           $trail_html Trail pill HTML, or an empty string.
 * @return string Navigation HTML.
 */
function mankai_portal_render_shell_header_pill_nav( $nav_items, $trail, $trail_html ) {
	$html = '';

	$nav_cls    = 'cp-app-header__pill-nav' . ( '' !== $trail_html ? ' cp-app-header__pill-nav--trail' : '' );
	$html      .= '<nav class="' . esc_attr( $nav_cls ) . '" aria-label="' . esc_attr__( 'Primary', 'mankai-crm' ) . '">';
	$trail_used = false;
	foreach ( $nav_items as $item ) {
		if ( '' !== $trail_html && (string) ( $item['route_key'] ?? '' ) === (string) ( $trail['parent_route'] ?? '' ) ) {
			$html      .= $trail_html;
			$trail_used = true;
			continue;
		}
		$item_icon = (string) ( $item['icon'] ?? '' );
		$active    = ! empty( $item['active'] ) && '' === $trail_html;
		$link_cls  = 'cp-pill-nav__link' . ( $active ? ' is-active' : '' );
		$html     .= '<a href="' . esc_url( (string) $item['url'] ) . '" class="' . esc_attr( $link_cls ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>';
		$html     .= '<span class="cp-pill-nav__icon" aria-hidden="true">' . mankai_portal_get_shell_nav_item_svg_icon_html( $item_icon ) . '</span>';
		$html     .= '<span class="cp-pill-nav__label">' . esc_html( (string) $item['label'] ) . '</span>';
		$html     .= '</a>';
	}
	if ( '' !== $trail_html && ! $trail_used ) {
		$html .= $trail_html;
	}
	$html .= '</nav>';

	return $html;
}

/**
 * The client's Transactions page, for the avatar's Account menu (desktop and phone): every payment in one
 * list, with no other menu link to it. '' when that page is off.
 *
 * @return string
 */
function mankai_portal_shell_transactions_url() {
	if ( ! function_exists( 'mankai_portal_get_portal_route_url' ) || ( function_exists( 'mankai_portal_is_portal_route_enabled' ) && ! mankai_portal_is_portal_route_enabled( 'transactions' ) ) ) {
		return '';
	}
	return (string) mankai_portal_get_portal_route_url( 'transactions' );
}

/**
 * Renders the profile button and menu of the header.
 *
 * @param mixed  $user         Current user, or null when logged out.
 * @param string $display_name Sanitized display name.
 * @param string $user_email   Sanitized email address.
 * @param bool   $pwa_surface  Whether the PWA surface is active.
 * @param bool   $show_logout  Whether the menu shows a log out link.
 * @param string $settings_url Account settings URL.
 * @param string $activity_url Activity URL, or an empty string.
 * @param string $logout_url   Log out URL.
 * @return string Profile HTML, or an empty string when logged out.
 */
function mankai_portal_render_shell_header_profile( $user, $display_name, $user_email, $pwa_surface, $show_logout, $settings_url, $activity_url, $logout_url ) {
	$html   = '';
	$tx_url = mankai_portal_shell_transactions_url();

	if ( $user instanceof WP_User ) {
		$html .= '<div class="cp-shell-profile" data-cp-shell-profile>';
		if ( $pwa_surface && function_exists( 'mankai_portal_pwa_account_sheet_id' ) ) {
			$account_id = mankai_portal_pwa_account_sheet_id();
			$html      .= '<button type="button" class="cp-shell-profile__trigger" data-sheet-target="' . esc_attr( $account_id ) . '" aria-controls="' . esc_attr( $account_id ) . '" aria-expanded="false" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Account', 'mankai-crm' ) . '">';
		} else {
			$html .= '<button type="button" class="cp-shell-profile__trigger" data-cp-shell-profile-toggle aria-expanded="false" aria-haspopup="menu" aria-label="' . esc_attr__( 'Account', 'mankai-crm' ) . '">';
		}
		$html .= '<span class="cp-shell-avatar" aria-hidden="true">' . mankai_portal_get_shell_avatar_markup( $user ) . '</span>';
		$html .= '<span class="cp-shell-profile__name">' . esc_html( $display_name ? $display_name : __( 'Client', 'mankai-crm' ) ) . '</span>';
		$html .= '<span class="dashicons dashicons-arrow-down-alt2 cp-shell-profile__caret" aria-hidden="true"></span>';
		$html .= '</button>';
		if ( ! $pwa_surface ) {
			$html .= '<div class="cp-shell-profile__menu" data-cp-shell-profile-menu role="menu" hidden>';
			$html .= '<div class="cp-shell-profile__identity">';
			$html .= '<span class="cp-shell-avatar cp-shell-avatar--lg" aria-hidden="true">' . mankai_portal_get_shell_avatar_markup( $user ) . '</span>';
			$html .= '<div>';
			$html .= '<div class="cp-shell-profile__display-name">' . esc_html( $display_name ? $display_name : __( 'Client', 'mankai-crm' ) ) . '</div>';
			if ( '' !== $user_email ) {
				$html .= '<div class="cp-shell-profile__email">' . esc_html( $user_email ) . '</div>';
			}
			$html .= '</div>';
			$html .= '</div>';
			$html .= '<div class="cp-shell-profile__links">';
			$html .= '<a class="cp-shell-profile__link" role="menuitem" href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Account', 'mankai-crm' ) . '</a>';
			$html .= '' !== $tx_url ? '<a class="cp-shell-profile__link" role="menuitem" href="' . esc_url( $tx_url ) . '">' . esc_html__( 'Transactions', 'mankai-crm' ) . '</a>' : '';
			if ( '' !== $activity_url ) {
				$html .= '<a class="cp-shell-profile__link" role="menuitem" href="' . esc_url( $activity_url ) . '">' . esc_html__( 'Activity', 'mankai-crm' ) . '</a>';
			}
			if ( $show_logout ) {
				$html .= '<div class="cp-shell-profile__sep" role="separator"></div>';
				$html .= '<a class="cp-shell-profile__link cp-shell-profile__link--out" role="menuitem" href="' . esc_url( $logout_url ) . '">' . esc_html__( 'Log Out', 'mankai-crm' ) . '</a>';
			}
			$html .= '</div>';
			$html .= '</div>';
		}
		$html .= '</div>';
	}

	return $html;
}
