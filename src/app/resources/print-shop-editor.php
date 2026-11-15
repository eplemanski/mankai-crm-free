<?php
/**
 * Resource `print-shop-editor`: the print shop editor (route `print-products-edit`,
 * src/features/print-catalog/editor.php) as data.
 *
 * `shop` reads one shop (or a blank one for `new`) as the page prints it, from the row helpers the page prints from
 * (src/features/print-catalog/editor-rows.php). `save` calls mankai_portal_print_shop_save(), the function the page's
 * admin-ajax handler saves through, which sanitizes the shop field by field, validates it and stamps its currency; it
 * does not change a price itself. `delete` calls mankai_portal_print_shop_delete(). A write to a shop that exists
 * carries that shop's `version`; an older one answers `conflict` with the shop as it now is.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/print-products-access.php';
require_once __DIR__ . '/print-shop-editor-shapes.php';
require_once __DIR__ . '/print-shop-editor-strings.php';

/**
 * A shop as the editor shows it: the shop, or a blank one for `new`.
 *
 * @param string $key `new`, or a shop's id.
 * @return array<string,mixed>|null The shop (with `is_new`), or null when there is none such.
 */
function mankai_app_print_shop_editor_find( $key ) {
	if ( 'new' === $key ) {
		return array( 'is_new' => true ) + mankai_portal_print_shop_editor_blank();
	}
	$found = '' !== $key ? mankai_portal_print_shop( $key ) : null;
	return is_array( $found ) ? array( 'is_new' => false ) + $found : null;
}

/**
 * The editor's answer for a shop: its data, and what the screen needs around it.
 *
 * @param array<string,mixed> $shop A shop from mankai_app_print_shop_editor_find().
 * @return array<string,mixed>
 */
function mankai_app_print_shop_editor_answer( array $shop ) {
	$data = mankai_app_shape_print_shop_editor( $shop );
	return mankai_app_ok(
		$data,
		array(
			'may'      => array( 'edit' => mankai_portal_print_shop_editor_can() ),
			'heading'  => mankai_portal_print_shop_editor_heading( (bool) $shop['is_new'], (string) $data['name'] ),
			'close'    => mankai_app_url( mankai_portal_print_shop_editor_grid_url() ),
			'currency' => function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol() : '$',
			'common'   => mankai_portal_print_shop_editor_common_sizes(),
			'edit_url' => mankai_app_url( mankai_portal_print_shop_editor_url( (string) $data['id'] ) ),
			'version'  => $data['version'],
		)
	);
}

/**
 * `shop`: the shop in the address (`new` for a blank one). A shop that is not there is `not_found`: a page load is
 * sent to the list before the page is built (mankai_portal_print_shop_editor_redirect_unknown()), an in-place visit
 * goes there from the screen.
 *
 * @param array<string,mixed> $args `shop`.
 * @return array<string,mixed>
 */
function mankai_app_print_shop_editor_op_shop( array $args ) {
	$shop = mankai_app_print_shop_editor_find( (string) ( $args['shop'] ?? '' ) );
	if ( ! $shop ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_print_shop_editor_answer( $shop );
}

/**
 * Whether a posted shop holds a figure PHP would store as infinity or not-a-number (a text such as 1e999): a price is a
 * real amount.
 *
 * @param array<string,mixed> $shop The posted shop.
 * @return bool
 */
function mankai_app_print_shop_editor_has_odd_figure( array $shop ) {
	$figures = array( $shop['base'] ?? 0 );
	foreach ( array(
		'sizes'    => array( 'price', 'w', 'h' ),
		'finishes' => array( 'extra' ),
		'frames'   => array( 'extra', 'width' ),
	) as $list => $fields ) {
		foreach ( (array) ( $shop[ $list ] ?? array() ) as $row ) {
			foreach ( $fields as $field ) {
				$figures[] = is_array( $row ) ? ( $row[ $field ] ?? 0 ) : 0;
			}
		}
	}
	foreach ( $figures as $figure ) {
		if ( is_numeric( $figure ) && ! is_finite( (float) $figure ) ) {
			return true;
		}
	}
	return false;
}

/**
 * `save`: the shop, through the function the page's handler saves through. An existing shop needs its `version`.
 *
 * @param array<string,mixed> $args `shop` (the posted shop, as the page's script posts it) and `version`.
 * @return array<string,mixed>
 */
function mankai_app_print_shop_editor_op_save( array $args ) {
	$raw = isset( $args['shop'] ) && is_array( $args['shop'] ) ? $args['shop'] : array();
	if ( ! $raw ) {
		return mankai_app_fail( 'invalid', '', array( 'shop' => __( 'No shop data received.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_print_shop_editor_has_odd_figure( $raw ) ) {
		return mankai_app_fail( 'invalid', '', array( 'shop' => __( 'Enter amounts as plain numbers.', 'mankai-crm' ) ) );
	}
	$id       = isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? (string) $raw['id'] : '';
	$existing = '' !== $id ? mankai_portal_print_shop( $id ) : null;
	if ( is_array( $existing ) ) {
		$stale = mankai_app_print_shop_editor_check_version( $existing, (string) ( $args['version'] ?? '' ) );
		if ( $stale ) {
			return $stale;
		}
	}
	$saved = mankai_portal_print_shop_save( $raw );
	if ( is_wp_error( $saved ) ) {
		$messages = $saved->get_error_data();
		if ( ! is_array( $messages ) || array() === $messages ) {
			$messages = array( $saved->get_error_message() );
		}
		$fields = array();
		foreach ( array_values( $messages ) as $i => $message ) {
			$fields[ 'm' . ( $i + 1 ) ] = (string) $message;
		}
		return mankai_app_fail( 'invalid', (string) reset( $messages ), $fields );
	}
	$answer                    = mankai_app_print_shop_editor_answer( array( 'is_new' => false ) + $saved );
	$answer['meta']['was_new'] = ! is_array( $existing );
	return $answer;
}

/**
 * A refusal when the version sent is not the shop's now, or none was sent.
 *
 * @param array<string,mixed> $shop    The stored shop.
 * @param string              $version The version the browser holds.
 * @return array<string,mixed>|null The refusal, or null when the write may go on.
 */
function mankai_app_print_shop_editor_check_version( array $shop, $version ) {
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_shape_print_shop_version( $shop ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_print_shop_editor( array( 'is_new' => false ) + $shop ) ) );
	}
	return null;
}

/**
 * `delete`: the shop (its id is retired), as the page's handler does.
 *
 * @param array<string,mixed> $args `id` and `version`.
 * @return array<string,mixed>
 */
function mankai_app_print_shop_editor_op_delete( array $args ) {
	$id   = (string) ( $args['id'] ?? '' );
	$shop = '' !== $id ? mankai_portal_print_shop( $id ) : null;
	if ( ! is_array( $shop ) ) {
		return mankai_app_fail( 'not_found', __( 'Could not delete that print shop.', 'mankai-crm' ) );
	}
	$stale = mankai_app_print_shop_editor_check_version( $shop, (string) ( $args['version'] ?? '' ) );
	if ( $stale ) {
		return $stale;
	}
	if ( ! mankai_portal_print_shop_delete( $id ) ) {
		return mankai_app_fail( 'server', __( 'Could not delete that print shop.', 'mankai-crm' ) );
	}
	return mankai_app_ok( array( 'id' => $id ), array( 'close' => mankai_app_url( mankai_portal_print_shop_editor_grid_url() ) ) );
}
