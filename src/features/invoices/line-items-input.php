<?php
/**
 * An invoice's line items from the rows the invoice editor posts, matched back
 * to the lines the invoice already stores.
 *
 * The editor's form carries only what staff edit on a line (label, quantity,
 * price, note) and the line's id. Every other key a stored line has, such as a
 * print order line's `group`, `group_label` and `attachment_id` or a booking
 * line's `source`, comes from the stored line with that id, never from the
 * request. Stored lines without an id (older invoices and the ones the classic
 * form saved) get a deterministic id when they are read, so the form the
 * editor renders and the save that reads it back agree on it.
 *
 * The save (mankai_portal_save_general_invoice_core(), src/shell/actions.php) and
 * the editor's live preview (mankai_portal_invoice_sheet_input_rows(),
 * sheet-input.php) both build their rows here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The keys the editor sets on a line: what staff type (label, qty, unit_price,
 * note), the id, and what the normalizer works out from them (amount, taxable).
 * A stored line keeps every other key through a save.
 *
 * @return string[]
 */
function mankai_portal_invoice_line_item_edited_keys() {
	return array( 'id', 'label', 'qty', 'unit_price', 'amount', 'taxable', 'note' );
}

/**
 * A deterministic id for a line that has none: the same line in the same place
 * always gets the same id, and it never repeats one in `$taken`.
 *
 * @param array<string,mixed> $line  The line (stored or posted).
 * @param string              $place Where it sits, e.g. 'stored:2' or 'new:5'.
 * @param array<string,bool>  $taken Ids in use (id => true).
 * @return string
 */
function mankai_portal_invoice_line_item_derived_id( array $line, $place, array $taken ) {
	$parts = array( (string) $place );
	foreach ( array( 'label', 'qty', 'unit_price', 'amount' ) as $key ) {
		$parts[] = isset( $line[ $key ] ) && is_scalar( $line[ $key ] ) ? (string) $line[ $key ] : '';
	}
	$seed = implode( '|', $parts );
	do {
		$id   = 'line-' . substr( md5( $seed ), 0, 10 );
		$seed = $id;
	} while ( isset( $taken[ $id ] ) );
	return $id;
}

/**
 * Give every line a unique id. A line keeps its own; a line with none, or
 * with an id an earlier line already has, gets a derived one.
 *
 * @param array<int,array<string,mixed>> $lines Normalized lines (mankai_portal_normalize_invoice_line_items_list()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_invoice_line_items_with_ids( array $lines ) {
	$lines = array_values( $lines );
	$taken = array();
	foreach ( $lines as $line ) {
		$id = sanitize_key( (string) ( $line['id'] ?? '' ) );
		if ( '' !== $id ) {
			$taken[ $id ] = true;
		}
	}

	$seen = array();
	foreach ( $lines as $index => $line ) {
		$id = sanitize_key( (string) ( $line['id'] ?? '' ) );
		if ( '' === $id || isset( $seen[ $id ] ) ) {
			$id           = mankai_portal_invoice_line_item_derived_id( $line, 'stored:' . $index, $taken );
			$taken[ $id ] = true;
		}
		$seen[ $id ]           = true;
		$lines[ $index ]['id'] = $id;
	}
	return $lines;
}

/**
 * An invoice's stored lines, normalized, each with its id.
 *
 * @param int $invoice_id Standalone invoice (mankai_crm_invoice) the caller has checked; 0 for a new one.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_invoice_line_items_stored( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id ) {
		return array();
	}
	$key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
	return mankai_portal_invoice_line_items_with_ids( mankai_portal_normalize_invoice_line_items_list( get_post_meta( $invoice_id, $key, true ) ) );
}

/**
 * One posted row, read field by field: only the fields the form edits.
 *
 * @param array<string,mixed> $row Posted row, already unslashed.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_line_item_from_posted_row( array $row ) {
	$field = static function ( $key ) use ( $row ) {
		return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? $row[ $key ] : null;
	};

	$amount = $field( 'amount' );
	$unit   = $field( 'unit_price' );
	$qty    = $field( 'qty' );
	$line   = array(
		'id'         => sanitize_key( (string) $field( 'id' ) ),
		'label'      => sanitize_text_field( (string) $field( 'label' ) ),
		'qty'        => null === $qty ? 1 : $qty,
		'unit_price' => null !== $unit ? $unit : ( null !== $amount ? $amount : '' ),
		'amount'     => null === $amount ? '' : $amount,
		'taxable'    => 1,
	);
	if ( array_key_exists( 'note', $row ) ) {
		$line['note'] = sanitize_textarea_field( (string) $field( 'note' ) );
	}
	return $line;
}

/**
 * The line items to store for the rows the editor posted.
 *
 * A posted row whose id is a stored line's keeps that id and every key the
 * form doesn't edit (mankai_portal_invoice_line_item_edited_keys()). A row with no
 * id, an id the invoice doesn't have, or an id an earlier row already used is
 * a new line and gets a new id. Stored lines no row posts are deleted. Amounts
 * are then normalized as they always were
 * (mankai_portal_normalize_invoice_line_items_list()), so a row without a price or
 * a quantity is left off.
 *
 * @param mixed                          $rows_raw cp_general_invoice_rows as posted (slashed).
 * @param array<int,array<string,mixed>> $stored   The invoice's lines (mankai_portal_invoice_line_items_stored()); empty for a new invoice.
 * @return array<int,array<string,mixed>> Normalized lines.
 */
function mankai_portal_invoice_line_items_from_request( $rows_raw, array $stored = array() ) {
	$rows_raw = is_array( $rows_raw ) ? wp_unslash( $rows_raw ) : array();
	$by_id    = array();
	foreach ( mankai_portal_invoice_line_items_with_ids( $stored ) as $line ) {
		$by_id[ $line['id'] ] = $line;
	}
	$taken  = array_fill_keys( array_keys( $by_id ), true );
	$edited = array_flip( mankai_portal_invoice_line_item_edited_keys() );

	$rows_in = array();
	foreach ( $rows_raw as $index => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$line = mankai_portal_invoice_line_item_from_posted_row( $row );
		if ( '' !== $line['id'] && isset( $by_id[ $line['id'] ] ) ) {
			$line = array_merge( array_diff_key( $by_id[ $line['id'] ], $edited ), $line );
			unset( $by_id[ $line['id'] ] );
		} else {
			$line['id']           = mankai_portal_invoice_line_item_derived_id( $line, 'new:' . $index, $taken );
			$taken[ $line['id'] ] = true;
		}
		$rows_in[] = $line;
	}
	return mankai_portal_normalize_invoice_line_items_list( $rows_in );
}
