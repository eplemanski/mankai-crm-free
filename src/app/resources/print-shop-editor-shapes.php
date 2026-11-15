<?php
/**
 * What the `print-shop-editor` resource sends: one shop with its size, finish and frame rows. Each field is named here
 * (tests/AppPrintProductsTest.php fixes the lists). The rows are the ones the PHP editor prints its inputs from
 * (src/features/print-catalog/editor-rows.php), so a price shows as the page shows it and the browser formats nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stored shop's version: it changes when anything stored in the shop does.
 *
 * @param array<string,mixed> $shop A stored shop.
 * @return string
 */
function mankai_app_shape_print_shop_version( array $shop ) {
	unset( $shop['is_new'] );
	return mankai_app_version_of( $shop );
}

/**
 * A shop, as the editor draws it.
 *
 * @param array<string,mixed> $shop A shop with `is_new`.
 * @return array<string,mixed>
 */
function mankai_app_shape_print_shop_editor( array $shop ) {
	$logo    = $shop['logo'] ?? '';
	$logo_id = ( is_numeric( $logo ) && (int) $logo > 0 ) ? (int) $logo : 0;
	$thumb   = ( $logo_id && function_exists( 'wp_get_attachment_image_url' ) ) ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
	$base    = isset( $shop['base'] ) ? (float) $shop['base'] : 0;
	return array(
		'id'       => (string) ( $shop['id'] ?? '' ),
		'is_new'   => ! empty( $shop['is_new'] ),
		'version'  => mankai_app_shape_print_shop_version( $shop ),
		'name'     => (string) ( $shop['name'] ?? '' ),
		'logo'     => array(
			'id'    => $logo_id ? (string) $logo_id : '',
			'thumb' => mankai_app_url( $thumb ),
		),
		'eta'      => (string) ( $shop['eta'] ?? '' ),
		'base'     => $base > 0 ? (string) $base : '',
		'note'     => (string) ( $shop['note'] ?? '' ),
		'enabled'  => mankai_portal_print_shop_is_enabled( $shop ),
		'sizes'    => array_map( 'mankai_portal_print_shop_editor_size_data', isset( $shop['sizes'] ) && is_array( $shop['sizes'] ) ? array_values( $shop['sizes'] ) : array() ),
		'finishes' => array_map( 'mankai_portal_print_shop_editor_finish_data', isset( $shop['finishes'] ) && is_array( $shop['finishes'] ) ? array_values( $shop['finishes'] ) : array() ),
		'frames'   => array_map( 'mankai_portal_print_shop_editor_frame_data', isset( $shop['frames'] ) && is_array( $shop['frames'] ) ? array_values( $shop['frames'] ) : array() ),
	);
}
