<?php
/**
 * Pricing line rows (label, qty x unit price, optional note), normalised for storage.
 *
 * Session saves normalise `mankai_session_pricing_lines` with it (src/shell/actions.php,
 * src/cpts/all.php) and quotes normalise their line items with it
 * (src/features/quotes/domain.php). The names still say "project" (frozen, see
 * docs/implementation/remove-projects/INVENTORY.md section 3).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a pricing-row key was posted/stored with a real value (empty string is absent).
 *
 * @param array  $row Row.
 * @param string $key Key.
 * @return bool
 */
function mankai_portal_project_pricing_line_has_value( $row, $key ) {
	if ( ! is_array( $row ) || ! array_key_exists( $key, $row ) ) {
		return false;
	}
	$val = $row[ $key ];
	return null !== $val && '' !== $val;
}

/**
 * Normalize stored or POST pricing rows for comparison and persistence.
 *
 * Qty × unit_price is the source of truth for line total. Legacy rows with only
 * `amount` become qty 1 and unit_price = amount. Stored shape is
 * `{ id, label, qty, unit_price, amount }` plus optional `note` (invoice/quote line detail).
 *
 * @param mixed $raw Array or empty.
 * @return array<int, array{id:string,label:string,qty:float,unit_price:float,amount:float,note?:string}>
 */
function mankai_portal_normalize_project_pricing_lines_storage( $raw ) {
	if ( empty( $raw ) || ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$qty_present  = mankai_portal_project_pricing_line_has_value( $row, 'qty' );
		$unit_present = mankai_portal_project_pricing_line_has_value( $row, 'unit_price' );
		$amt_present  = mankai_portal_project_pricing_line_has_value( $row, 'amount' );

		if ( $qty_present && mankai_portal_to_float( $row['qty'] ) < 0 ) {
			continue;
		}
		if ( $unit_present && mankai_portal_to_float( $row['unit_price'] ) < 0 ) {
			continue;
		}

		if ( $qty_present ) {
			$qty = max( 0.0, mankai_portal_to_float( $row['qty'] ) );
		} elseif ( $unit_present || $amt_present ) {
			$qty = 1.0;
		} else {
			$qty = 0.0;
		}

		if ( $unit_present ) {
			$unit = max( 0.0, mankai_portal_to_float( $row['unit_price'] ) );
		} elseif ( ! $qty_present && $amt_present ) {
			$unit = max( 0.0, mankai_portal_to_float( $row['amount'] ) );
		} else {
			$unit = 0.0;
		}

		if ( ! $qty_present && ! $unit_present && $amt_present && mankai_portal_to_float( $row['amount'] ) < 0 ) {
			continue;
		}

		$amt   = $qty * $unit;
		$id    = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
		if ( '' === $label && $amt <= 0 ) {
			continue;
		}
		if ( '' === $id ) {
			$id = 'pkg_' . sanitize_key( substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 10 ) );
		}
		$built = array(
			'id'         => $id,
			'label'      => $label ? $label : __( 'Line item', 'mankai-crm' ),
			'qty'        => $qty,
			'unit_price' => mankai_portal_round_money( $unit ),
			'amount'     => mankai_portal_round_money( $amt ),
		);
		$note  = isset( $row['note'] ) ? sanitize_textarea_field( (string) $row['note'] ) : '';
		if ( '' !== $note ) {
			$built['note'] = $note;
		}
		$out[] = $built;
	}
	return $out;
}
