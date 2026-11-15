<?php
/**
 * Deleting print shops from the Products list (route `print-products`): Select picks them
 * (src/shell/list-select.php) and this removes them in one write to the shops option, retiring
 * their ids as the editor's Delete does for one (mankai_portal_print_shop_delete(), shops.php).
 *
 * What goes with a shop: clients can't order from it, and a print from it still in a client's
 * cart drops out when they check out (mankai_portal_ucart_reprice(), checkout-records.php). Past
 * orders keep what was ordered: each order line stores its product name (shop, size and options),
 * size and prices.
 *
 * Loaded from editor.php, on every request, so admin-ajax.php has the handler.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_print_shop_bulk_delete', 'mankai_portal_ajax_print_shop_bulk_delete' );

/**
 * Remove print shops in one write to the shops option. Their ids are retired and never reused.
 *
 * @param array<int,string> $ids Shop ids.
 * @return array<int,string> The ids removed, in the order given; ids of no shop are left out.
 */
function mankai_portal_print_shops_delete( array $ids ) {
	$ids     = array_values( array_unique( array_map( 'strval', $ids ) ) );
	$payload = mankai_portal_print_shops_payload();
	$found   = array();
	$kept    = array();
	foreach ( $payload['shops'] as $row ) {
		$id = is_array( $row ) ? (string) ( $row['id'] ?? '' ) : '';
		if ( '' !== $id && in_array( $id, $ids, true ) ) {
			$found[ $id ] = true;
			continue;
		}
		$kept[] = $row;
	}
	$gone = array_values( array_filter( $ids, static fn( $id ) => isset( $found[ $id ] ) ) );
	if ( ! $gone ) {
		return array();
	}
	$payload['shops'] = $kept;
	foreach ( $gone as $id ) {
		if ( ! in_array( $id, $payload['retired_ids'], true ) ) {
			$payload['retired_ids'][] = $id;
		}
	}
	update_option( MANKAI_PORTAL_OPT_PRINT_SHOPS, $payload, false );
	return $gone;
}

/**
 * What the select bar asks and says (the bar's arguments), shared by the PHP list and the browser-drawn one.
 *
 * @param string $bar_id  The bar's id.
 * @param string $grid_id Id of the grid holding the shop cards.
 * @return array<string,string>
 */
function mankai_portal_print_shop_select_bar_args( $bar_id, $grid_id ) {
	return array(
		'id'           => (string) $bar_id,
		'target'       => (string) $grid_id,
		'action'       => 'mankai_print_shop_bulk_delete',
		'nonce_action' => 'mankai_print_shop_bulk_delete',
		/* translators: %d: 1 */
		'one'          => __( 'Delete %d print shop?', 'mankai-crm' ),
		/* translators: %d: how many print shops */
		'many'         => __( 'Delete %d print shops?', 'mankai-crm' ),
		'note'         => __( 'This can’t be undone. Clients can’t order from them anymore, and prints from them already in a cart are removed at checkout. Past orders keep what was ordered.', 'mankai-crm' ),
		/* translators: %d: 1 */
		'done_one'     => __( '%d print shop deleted.', 'mankai-crm' ),
		/* translators: %d: how many print shops */
		'done_many'    => __( '%d print shops deleted.', 'mankai-crm' ),
	);
}

/**
 * AJAX: delete the print shops the Products list's Select picked, in one write. The shared check
 * stops a request without the nonce or manage_options, the capability the editor's Save and
 * Delete need (mankai_portal_print_shop_editor_can(), editor.php); an id of no shop is reported back
 * as not deleted.
 *
 * @return void
 */
function mankai_portal_ajax_print_shop_bulk_delete() {
	$ids  = mankai_admin_portal_list_select_request_ids( 'mankai_print_shop_bulk_delete', 'sanitize_text_field', 'manage_options' );
	$gone = mankai_portal_print_shops_delete( $ids );
	mankai_admin_portal_list_select_send_result( $gone, array_values( array_diff( $ids, $gone ) ) );
}
