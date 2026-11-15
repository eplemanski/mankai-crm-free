<?php
/**
 * What the `print-products` resource sends: a print shop's card and the "no payment processor" notice. Each names every
 * field it sends (tests/AppPrintProductsTest.php fixes the lists).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A print shop's card, as the Products list prints it.
 *
 * @param array<string,mixed>  $shop  A print shop with an id.
 * @param array<string,string> $state From mankai_portal_print_shop_staff_state().
 * @return array<string,mixed>
 */
function mankai_app_shape_print_products_card( array $shop, array $state ) {
	$name = (string) ( $shop['name'] ?? '' );
	return array(
		'id'           => (string) $shop['id'],
		'version'      => mankai_app_print_products_card_version( $shop ),
		'name'         => $name,
		'thumb'        => mankai_app_url( mankai_portal_print_products_card_thumb( $shop ) ),
		'eta'          => mankai_portal_print_products_card_eta( $shop ),
		'state'        => array(
			'key'   => (string) $state['key'],
			'group' => (string) $state['group'],
			'label' => (string) $state['label'],
			'tone'  => sanitize_html_class( (string) $state['tone'] ),
			'next'  => (string) $state['next'],
		),
		'select_label' => mankai_admin_portal_list_select_check_label( $name ),
		'urls'         => array( 'edit' => mankai_app_url( mankai_portal_print_shop_editor_url( (string) $shop['id'] ) ) ),
	);
}

/**
 * A shop's version on its card: the editor's (mankai_app_shape_print_shop_version()), so a bulk delete can refuse a shop
 * that changed since the list was drawn.
 *
 * @param array<string,mixed> $shop The shop.
 * @return string
 */
function mankai_app_print_products_card_version( array $shop ) {
	if ( ! function_exists( 'mankai_app_shape_print_shop_version' ) ) {
		require_once __DIR__ . '/print-shop-editor-shapes.php';
	}
	return mankai_app_shape_print_shop_version( $shop );
}

/**
 * The "no payment processor" notice.
 *
 * @param array{text:string,link:string,url:string}|null $notice From mankai_portal_print_products_payment_notice().
 * @return array{text:string,link:string,url:string}|null
 */
function mankai_app_shape_print_products_notice( $notice ) {
	if ( ! is_array( $notice ) ) {
		return null;
	}
	return array(
		'text' => (string) $notice['text'],
		'link' => (string) $notice['link'],
		'url'  => mankai_app_url( (string) $notice['url'] ),
	);
}
