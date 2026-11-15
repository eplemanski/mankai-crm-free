<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_bar_menu', 'mankai_portal_register_admin_bar_node', 31 );
add_action( 'admin_enqueue_scripts', 'mankai_portal_enqueue_wp_chrome_brand_css' );
add_action( 'wp_enqueue_scripts', 'mankai_portal_enqueue_wp_chrome_brand_css' );

/**
 * Toolbar shortcut into the CRM (WordPress admin bar), with the brand mark.
 *
 * Lives in the always-loaded bootstrap set so it also appears on the public
 * site when a staff user is logged in — not only inside wp-admin.
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
 * @return void
 */
function mankai_portal_register_admin_bar_node( $wp_admin_bar ) {
	if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$href = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url()
		: admin_url( 'admin.php?page=cp-ledger-portal' );

	// The logo is part of the WordPress changes switch; off, the node is a plain text link.
	$logo = function_exists( 'mankai_portal_get_brand_logo_url' ) && mankai_portal_wp_changes_enabled() ? mankai_portal_get_brand_logo_url() : '';
	$icon = ( '' !== $logo )
		? '<img class="cp-ab-mankai-logo" src="' . esc_url( $logo ) . '" alt="" width="18" height="18" decoding="async" />'
		: '';

	$wp_admin_bar->add_node(
		array(
			'id'    => 'mankai-crm',
			'title' => $icon . '<span class="ab-label">' . esc_html__( 'Mankai CRM', 'mankai-crm' ) . '</span>',
			'href'  => $href,
			'meta'  => array(
				'title' => __( 'Open Mankai CRM', 'mankai-crm' ),
			),
		)
	);
}

/**
 * The Mankai mark in WordPress's own chrome, for staff: the white logo on the top-level admin menu item
 * and the cradle logo aligned on the admin bar (assets/css/shell/wp-chrome-brand.css). In wp-admin, and on
 * the site while the admin bar shows. Only while the WordPress changes switch is on (Settings > General).
 *
 * @return void
 */
function mankai_portal_enqueue_wp_chrome_brand_css() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) || ! mankai_portal_wp_changes_enabled() ) {
		return;
	}
	$bar = function_exists( 'is_admin_bar_showing' ) && is_admin_bar_showing();
	if ( ! $bar && ! is_admin() ) {
		return;
	}
	if ( ! function_exists( 'mankai_portal_get_brand_logo_url' ) || '' === mankai_portal_get_brand_logo_url() ) {
		return;
	}
	$rel = 'assets/css/shell/wp-chrome-brand.css';
	wp_enqueue_style( 'mankai-wp-chrome-brand', trailingslashit( MANKAI_PORTAL_URL ) . $rel, $bar ? array( 'admin-bar' ) : array(), (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . $rel ) );
}
