<?php
/**
 * A quote's line items: the stored shape, stable ids, the rows the quote
 * editor posts, and which lines the client pays for.
 *
 * A stored line is `{id, description, qty, unit_price, note, optional,
 * default_on}`. Its amount is never stored: it is qty × unit price, rounded
 * like every other money figure (mankai_quote_line_amount()). An optional line is
 * an add-on the client can tick on their quote; `default_on` says whether it
 * starts ticked. Older quotes store `{description, qty, unit_price}` only, so
 * every reader goes through mankai_quote_lines_normalize(), which fills in the
 * rest and gives a line with no id a deterministic one: the editor's form and
 * the save that reads it back agree on it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A money value rounded the way the ledger rounds.
 *
 * @param float $amount Amount.
 * @return float
 */
function mankai_quote_round_money( $amount ) {
	return (float) mankai_portal_round_money( (float) $amount );
}

/**
 * A non-negative number from a stored or posted value ('' and junk are 0).
 *
 * @param mixed $value Raw value.
 * @return float
 */
function mankai_quote_line_number( $value ) {
	if ( is_string( $value ) ) {
		$value = str_replace( array( ',', ' ' ), '', $value );
	}
	return is_numeric( $value ) ? max( 0.0, (float) $value ) : 0.0;
}

/**
 * One line, cleaned. Null when it has neither a description nor an amount.
 *
 * @param array<string,mixed> $row Stored or posted line (unslashed).
 * @return array{id:string,description:string,qty:float,unit_price:float,note:string,optional:bool,default_on:bool}|null
 */
function mankai_quote_line_clean( array $row ) {
	$text = static function ( $key ) use ( $row ) {
		return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : '';
	};

	$description = sanitize_text_field( '' !== $text( 'description' ) ? $text( 'description' ) : $text( 'label' ) );
	$qty         = array_key_exists( 'qty', $row ) && '' !== $text( 'qty' ) ? mankai_quote_line_number( $row['qty'] ) : 1.0;
	$unit_price  = mankai_quote_round_money( mankai_quote_line_number( $row['unit_price'] ?? ( $row['amount'] ?? 0 ) ) );

	if ( '' === $description && $qty * $unit_price <= 0 ) {
		return null;
	}

	$optional = ! empty( $row['optional'] );
	return array(
		'id'          => sanitize_key( $text( 'id' ) ),
		'description' => $description,
		'qty'         => $qty,
		'unit_price'  => $unit_price,
		'note'        => sanitize_textarea_field( $text( 'note' ) ),
		'optional'    => $optional,
		'default_on'  => $optional && ! empty( $row['default_on'] ),
	);
}

/**
 * A deterministic id for a line that has none: the same line in the same place
 * always gets the same id, and it never repeats one in `$taken`.
 *
 * @param array<string,mixed> $line  The line.
 * @param string              $place Where it sits, e.g. 'stored:2' or 'new:5'.
 * @param array<string,bool>  $taken Ids in use (id => true).
 * @return string
 */
function mankai_quote_line_derived_id( array $line, $place, array $taken ) {
	$seed = implode(
		'|',
		array(
			(string) $place,
			(string) ( $line['description'] ?? '' ),
			(string) ( $line['qty'] ?? '' ),
			(string) ( $line['unit_price'] ?? '' ),
		)
	);
	do {
		$id   = 'q-' . substr( md5( $seed ), 0, 10 );
		$seed = $id;
	} while ( isset( $taken[ $id ] ) );
	return $id;
}

/**
 * Lines cleaned, each with a unique id. A line keeps its own id; one with none,
 * or with an id an earlier line already has, gets a derived one.
 *
 * @param mixed  $raw   Stored `line_items` meta or the rows to store.
 * @param string $place Prefix for derived ids ('stored' or 'new').
 * @return array<int,array<string,mixed>>
 */
function mankai_quote_lines_normalize( $raw, $place = 'stored' ) {
	$lines = array();
	foreach ( is_array( $raw ) ? $raw : array() as $row ) {
		$line = is_array( $row ) ? mankai_quote_line_clean( $row ) : null;
		if ( null !== $line ) {
			$lines[] = $line;
		}
	}

	$taken = array();
	foreach ( $lines as $line ) {
		if ( '' !== $line['id'] ) {
			$taken[ $line['id'] ] = true;
		}
	}
	$seen = array();
	foreach ( $lines as $index => $line ) {
		$id = $line['id'];
		if ( '' === $id || isset( $seen[ $id ] ) ) {
			$id           = mankai_quote_line_derived_id( $line, $place . ':' . $index, $taken );
			$taken[ $id ] = true;
		}
		$seen[ $id ]           = true;
		$lines[ $index ]['id'] = $id;
	}
	return $lines;
}

/**
 * The lines to store for the rows the quote editor posts. A row keeps its id
 * when it is well formed and not a repeat, so the client's add-on choices
 * still point at the same lines after staff edit the quote.
 *
 * @param mixed $rows_raw `cp_quote_rows` as posted (still slashed).
 * @return array<int,array<string,mixed>>
 */
function mankai_quote_lines_from_request( $rows_raw ) {
	$rows = is_array( $rows_raw ) ? wp_unslash( $rows_raw ) : array();
	return mankai_quote_lines_normalize( array_values( array_filter( $rows, 'is_array' ) ), 'new' );
}

/**
 * A line's amount: qty × unit price, rounded.
 *
 * @param array<string,mixed> $line Normalized line.
 * @return float
 */
function mankai_quote_line_amount( array $line ) {
	return mankai_quote_round_money( (float) ( $line['qty'] ?? 0 ) * (float) ( $line['unit_price'] ?? 0 ) );
}

/**
 * The optional line ids the client has ticked, limited to lines that are
 * still optional. Null when the client has never chosen (the defaults apply).
 *
 * @param mixed                          $choices Stored `client_choices` meta ('' or absent = never chosen).
 * @param array<int,array<string,mixed>> $lines   Normalized lines.
 * @return string[]|null
 */
function mankai_quote_client_choices( $choices, array $lines ) {
	if ( ! is_array( $choices ) ) {
		return null;
	}
	$optional = array();
	foreach ( $lines as $line ) {
		if ( ! empty( $line['optional'] ) ) {
			$optional[ $line['id'] ] = true;
		}
	}
	$out = array();
	foreach ( $choices as $id ) {
		$id = is_scalar( $id ) ? sanitize_key( (string) $id ) : '';
		if ( '' !== $id && isset( $optional[ $id ] ) && ! in_array( $id, $out, true ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/**
 * Whether the client pays for a line: every required line, and an optional one
 * the client ticked (before they choose, one that is on by default).
 *
 * @param array<string,mixed> $line    Normalized line.
 * @param string[]|null       $choices mankai_quote_client_choices().
 * @return bool
 */
function mankai_quote_line_is_chosen( array $line, $choices ) {
	if ( empty( $line['optional'] ) ) {
		return true;
	}
	return null === $choices ? ! empty( $line['default_on'] ) : in_array( (string) $line['id'], $choices, true );
}

/**
 * The lines the client pays for, in order.
 *
 * @param array<int,array<string,mixed>> $lines   Normalized lines.
 * @param string[]|null                  $choices mankai_quote_client_choices().
 * @return array<int,array<string,mixed>>
 */
function mankai_quote_lines_chosen( array $lines, $choices ) {
	$out = array();
	foreach ( $lines as $line ) {
		if ( mankai_quote_line_is_chosen( $line, $choices ) ) {
			$out[] = $line;
		}
	}
	return $out;
}

/**
 * Whether a quote has any add-on the client can choose.
 *
 * @param array<int,array<string,mixed>> $lines Normalized lines.
 * @return bool
 */
function mankai_quote_lines_have_options( array $lines ) {
	foreach ( $lines as $line ) {
		if ( ! empty( $line['optional'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The chosen lines as session pricing rows (`mankai_session_pricing_lines`).
 *
 * @param array<int,array<string,mixed>> $chosen mankai_quote_lines_chosen().
 * @return array<int,array<string,mixed>>
 */
function mankai_quote_lines_to_session_pricing_rows( array $chosen ) {
	$raw = array();
	foreach ( $chosen as $line ) {
		$raw[] = array(
			'id'         => '',
			'label'      => (string) $line['description'],
			'qty'        => (float) $line['qty'],
			'unit_price' => (float) $line['unit_price'],
			'amount'     => mankai_quote_line_amount( $line ),
			'note'       => (string) $line['note'],
		);
	}
	return mankai_portal_normalize_project_pricing_lines_storage( $raw );
}
