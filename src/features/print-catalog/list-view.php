<?php
/**
 * The Products list's pieces (route `print-products`, drawn by the browser: src/app/resources/print-products.php):
 * the studio's print shops as cards under the state tabs All, Needs setup, Active and Inactive. A card's picture,
 * delivery time and tab come from here, and the state it wears from staff-state.php. While no payment processor is
 * connected, a notice above the cards says clients can't see the print shop yet. Styles:
 * assets/css/surfaces/print-catalog.css and the shared .mk-theme-cpt-* cards of surfaces/theme-pages.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/staff-state.php';

/**
 * The "no payment processor" notice as data, shared by the PHP list and the browser-drawn one: what it says, the
 * words of its link and where the link goes (Settings, Integrations). Null when a processor is connected.
 *
 * @return array{text:string,link:string,url:string}|null
 */
function mankai_portal_print_products_payment_notice() {
	if ( ! function_exists( 'mankai_portal_gateway_is_ready' ) || mankai_portal_gateway_is_ready() ) {
		return null;
	}
	return array(
		'text' => __( 'Clients can’t see the print shop until a payment processor is connected.', 'mankai-crm' ),
		'link' => __( 'Connect one in Integrations', 'mankai-crm' ),
		'url'  => function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? mankai_admin_portal_get_settings_tab_url( 'payments' ) : mankai_admin_portal_url( 'settings' ),
	);
}

/**
 * A shop's picture for its card: the image's address, or '' when it has none.
 *
 * @param array<string,mixed> $shop A print shop.
 * @return string
 */
function mankai_portal_print_products_card_thumb( array $shop ) {
	$logo = $shop['logo'] ?? '';
	return ( is_numeric( $logo ) && (int) $logo > 0 ) ? (string) wp_get_attachment_url( (int) $logo ) : '';
}

/**
 * The delivery time a card shows, or its "No ETA set" line.
 *
 * @param array<string,mixed> $shop A print shop.
 * @return string
 */
function mankai_portal_print_products_card_eta( array $shop ) {
	$eta = trim( (string) ( $shop['eta'] ?? '' ) );
	return '' !== $eta ? $eta : __( 'No ETA set', 'mankai-crm' );
}

/**
 * A tab key as the list takes it: the key of one of the tabs, else '' for All.
 *
 * @param string $tab The key asked for.
 * @return string
 */
function mankai_portal_print_products_list_tab_for( $tab ) {
	return array_key_exists( (string) $tab, mankai_portal_print_shop_staff_state_groups() ) ? (string) $tab : '';
}
