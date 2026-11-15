<?php
/**
 * Client portal PWA Pattern D sheet (Account: the phone's avatar opens it). The More sheet, which nothing
 * opened, is gone.
 *
 * Markup classes are cp-pwa-sheet / cp-pwa-scrim. PHP functions are mankai_portal_*.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Account sheet element id.
 *
 * @return string
 */
function mankai_portal_pwa_account_sheet_id() {
	return 'cp-pwa-sheet-account';
}

/**
 * Build a dock/sheet row from a live portal route.
 *
 * @param string $route_key        Route key.
 * @param string $active_menu_key  Current menu key.
 * @param string $label_override   Optional label.
 * @return array<string, mixed>|null
 */
function mankai_portal_pwa_resolve_route_item( $route_key, $active_menu_key = '', $label_override = '' ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( '' === $route_key ) {
		return null;
	}

	if ( function_exists( 'mankai_portal_is_portal_route_enabled' ) && ! mankai_portal_is_portal_route_enabled( $route_key ) ) {
		return null;
	}

	$def = array();
	if ( function_exists( 'mankai_portal_get_portal_route_definition' ) ) {
		$maybe = mankai_portal_get_portal_route_definition( $route_key );
		$def   = is_array( $maybe ) ? $maybe : array();
	}
	if ( empty( $def ) ) {
		return null;
	}

	$url = '';
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( $route_key );
	}
	if ( '' === $url ) {
		return null;
	}

	$menu_key = sanitize_key( (string) ( $def['menu_key'] ?? $route_key ) );
	if ( '' === $menu_key ) {
		$menu_key = $route_key;
	}

	$label = sanitize_text_field( (string) $label_override );
	if ( '' === $label ) {
		$label = sanitize_text_field( (string) ( $def['title'] ?? '' ) );
	}
	if ( '' === $label ) {
		$label = ucfirst( str_replace( '_', ' ', $route_key ) );
	}

	$icon = sanitize_text_field( (string) ( $def['icon'] ?? 'dashicons-admin-generic' ) );
	if ( '' === $icon ) {
		$icon = 'dashicons-admin-generic';
	}

	$active_menu_key = sanitize_key( (string) $active_menu_key );

	return array(
		'route_key' => $route_key,
		'menu_key'  => $menu_key,
		'label'     => $label,
		'url'       => $url,
		'icon'      => $icon,
		'active'    => ( '' !== $active_menu_key && $active_menu_key === $menu_key ),
	);
}

/**
 * Shared Pattern D sheet chrome.
 *
 * @param string $sheet_id Sheet id.
 * @param string $title    Visible title.
 * @param string $body     Safe HTML body.
 * @return string
 */
function mankai_portal_render_pwa_sheet( $sheet_id, $title, $body ) {
	$sheet_id = sanitize_html_class( (string) $sheet_id );
	if ( '' === $sheet_id ) {
		return '';
	}

	$title_id = $sheet_id . '-title';

	$html  = '<div class="cp-pwa-scrim" id="' . esc_attr( $sheet_id ) . '-scrim" hidden data-sheet-scrim="' . esc_attr( $sheet_id ) . '"></div>';
	$html .= '<div class="cp-pwa-sheet" id="' . esc_attr( $sheet_id ) . '" hidden role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $title_id ) . '">';
	$html .= '<div class="cp-pwa-sheet__handle"></div>';
	$html .= '<div class="cp-pwa-sheet__head">';
	$html .= '<h2 id="' . esc_attr( $title_id ) . '">' . esc_html( (string) $title ) . '</h2>';
	$html .= '<button type="button" class="cp-pwa-sheet__close" data-sheet-close="' . esc_attr( $sheet_id ) . '" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	$html .= '</div>';
	$html .= '<div class="cp-pwa-sheet__body">' . $body . '</div>';
	$html .= '</div>';

	return $html;
}

/**
 * Account sheet: identity plus the same rows as the desktop profile menu (Account, Transactions, Activity, Log Out).
 *
 * @return string
 */
function mankai_portal_render_pwa_account_sheet_body() {
	$user = ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'wp_get_current_user' ) )
		? wp_get_current_user()
		: null;

	$display_name = '';
	$user_email   = '';
	$avatar       = '';
	if ( $user instanceof WP_User ) {
		$display_name = sanitize_text_field( (string) $user->display_name );
		$user_email   = function_exists( 'sanitize_email' ) ? sanitize_email( (string) $user->user_email ) : (string) $user->user_email;
		$avatar       = function_exists( 'mankai_portal_get_shell_avatar_markup' )
			? mankai_portal_get_shell_avatar_markup( $user )
			: '';
	}
	if ( '' === $display_name ) {
		$display_name = __( 'Client', 'mankai-crm' );
	}

	$settings_url  = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'settings' )
		: '';
	$activity_url  = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'notifications' )
		: '';
	$dashboard_url = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'dashboard' )
		: ( function_exists( 'home_url' ) ? home_url( '/' ) : '/' );
	$logout_url    = function_exists( 'wp_logout_url' ) ? wp_logout_url( $dashboard_url ) : $dashboard_url;

	$html  = '<div class="cp-pwa-idline">';
	$html .= '<span class="cp-shell-avatar cp-pwa-idline__av" aria-hidden="true">' . $avatar . '</span>';
	$html .= '<div class="cp-pwa-idline__copy">';
	$html .= '<strong>' . esc_html( $display_name ) . '</strong>';
	if ( '' !== $user_email ) {
		$html .= '<span>' . esc_html( $user_email ) . '</span>';
	}
	$html .= '</div></div>';

	$html .= '<div class="cp-pwa-sheet__links">';
	if ( '' !== $settings_url ) {
		$html .= '<a class="cp-pwa-sheet__link" href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Account', 'mankai-crm' ) . '</a>';
	}
	$tx_url = function_exists( 'mankai_portal_shell_transactions_url' ) ? mankai_portal_shell_transactions_url() : '';
	if ( '' !== $tx_url ) {
		$html .= '<a class="cp-pwa-sheet__link" href="' . esc_url( $tx_url ) . '">' . esc_html__( 'Transactions', 'mankai-crm' ) . '</a>';
	}
	if ( '' !== $activity_url ) {
		$html .= '<a class="cp-pwa-sheet__link" href="' . esc_url( $activity_url ) . '">' . esc_html__( 'Activity', 'mankai-crm' ) . '</a>';
	}
	$html .= '<div class="cp-pwa-sheet__sep" role="separator"></div>';
	$html .= '<a class="cp-pwa-sheet__link cp-pwa-sheet__logout" href="' . esc_url( $logout_url ) . '">' . esc_html__( 'Log Out', 'mankai-crm' ) . '</a>';
	$html .= '</div>';

	return $html;
}

/**
 * The Account sheet for the PWA wrap.
 *
 * @return string
 */
function mankai_portal_render_pwa_sheets() {
	return mankai_portal_render_pwa_sheet(
		mankai_portal_pwa_account_sheet_id(),
		__( 'Account', 'mankai-crm' ),
		mankai_portal_render_pwa_account_sheet_body()
	);
}
