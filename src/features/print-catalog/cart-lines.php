<?php
/**
 * Adding a print to the client's gallery cart: the same print added again is one line with a
 * bigger quantity, not a second line.
 *
 * Two lines are the same print when they print the same photo from the same shop, at the same size
 * and orientation, with the same finish, frame and crop. A second line for it would be taxed on its
 * own: sales tax is worked out per line and rounded per line, the way invoices do it
 * (mankai_portal_print_order_order_items_tax_totals(), renderer.php), so two $90.00 lines at 8.25%
 * carry $7.43 each ($14.86) where one $180.00 line carries $14.85, and the order's invoice would show
 * the same two lines. One line keeps the cart, the charge and the invoice on the single figure.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What makes a cart line the print it is: the photo, shop, size, orientation, finish, frame and crop.
 *
 * @param array<string,mixed> $line Cart line.
 * @return string
 */
function mankai_portal_ucart_line_signature( array $line ) {
	$vars = is_array( $line['variations'] ?? null ) ? $line['variations'] : array();
	return implode(
		'|',
		array(
			absint( $line['gallery_id'] ?? 0 ),
			absint( $line['attachment_id'] ?? 0 ),
			absint( $line['blob_id'] ?? 0 ),
			(string) ( $line['shop_id'] ?? '' ),
			(string) ( $line['size_key'] ?? '' ),
			(float) ( $line['size_w'] ?? 0 ) . 'x' . (float) ( $line['size_h'] ?? 0 ),
			(string) ( $vars['finish'] ?? '' ),
			(string) ( $vars['frame_type'] ?? '' ),
			round( (float) ( $line['crop_x'] ?? 0.5 ), 4 ) . ',' . round( (float) ( $line['crop_y'] ?? 0.5 ), 4 ),
		)
	);
}

/**
 * The cart with one more print in it. When the cart already holds the same print, that line keeps
 * its place and id and takes the new quantity on top of its own, at the price the shop asks now;
 * otherwise the print is a new line at the end.
 *
 * @param array<int,mixed>    $cart Cart lines.
 * @param array<string,mixed> $item The new line (qty, unit_price, line_total set).
 * @return array{0: array<int,array<string,mixed>>, 1: array<string,mixed>} The cart, and the line as it now stands.
 */
function mankai_portal_ucart_merge_line( array $cart, array $item ) {
	$cart = array_values( array_filter( $cart, 'is_array' ) );
	$sign = mankai_portal_ucart_line_signature( $item );
	foreach ( $cart as $i => $line ) {
		if ( mankai_portal_ucart_line_signature( $line ) !== $sign ) {
			continue;
		}
		$qty                      = max( 1, absint( $line['qty'] ?? 1 ) ) + max( 1, absint( $item['qty'] ?? 1 ) );
		$cart[ $i ]['qty']        = $qty;
		$cart[ $i ]['unit_price'] = (float) $item['unit_price'];
		$cart[ $i ]['line_total'] = round( (float) $item['unit_price'] * $qty, 2 );
		return array( $cart, $cart[ $i ] );
	}
	$cart[] = $item;
	return array( $cart, $item );
}

/**
 * Adds a print to the cart kept for this client and gallery and saves it.
 *
 * @param string              $cart_key Transient holding the cart.
 * @param array<string,mixed> $item     The new line.
 * @return array{0: array<int,array<string,mixed>>, 1: array<string,mixed>} The saved cart, and the line as it now stands.
 */
function mankai_portal_ucart_add_line( $cart_key, array $item ) {
	$cart   = get_transient( $cart_key );
	$merged = mankai_portal_ucart_merge_line( is_array( $cart ) ? $cart : array(), $item );
	set_transient( $cart_key, $merged[0], 2 * HOUR_IN_SECONDS );
	return $merged;
}
