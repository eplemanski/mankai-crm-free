<?php
/**
 * The quote editor's tabbed pane (route `quotes-edit`, editor.php): Items,
 * Details, Session and Notes. The markup and classes are the invoice
 * editor's (assets/css/components/doc-editor.css).
 *
 * Every input posts a name mankai_quote_input_fields() reads (input.php), so the
 * same form feeds the preview and the save. No totals here: the preview is
 * the one place money is added up.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tab row. "Preview" only shows on a phone, where the preview has no room beside the pane.
 *
 * @return void
 */
function mankai_quote_editor_echo_tabs() {
	$tabs = array(
		'items'   => __( 'Items', 'mankai-crm' ),
		'details' => __( 'Details', 'mankai-crm' ),
		'session' => __( 'Session', 'mankai-crm' ),
		'notes'   => __( 'Notes', 'mankai-crm' ),
		'preview' => __( 'Preview', 'mankai-crm' ),
	);
	echo '<div class="cp-doc-editor__tabs" role="tablist" aria-label="' . esc_attr__( 'Quote sections', 'mankai-crm' ) . '">';
	foreach ( $tabs as $key => $label ) {
		$on       = 'items' === $key;
		$controls = 'preview' === $key ? 'cp-doc-editor-preview' : 'cp-doc-editor-panel-' . $key;
		echo '<button type="button" role="tab" class="cp-doc-editor__tab' . ( $on ? ' is-active' : '' ) . ( 'preview' === $key ? ' cp-doc-editor__tab--preview' : '' ) . '"'
			. ' id="cp-doc-editor-tab-' . esc_attr( $key ) . '" data-tab="' . esc_attr( $key ) . '" aria-controls="' . esc_attr( $controls ) . '"'
			. ' aria-selected="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $on ? '0' : '-1' ) . '">' . esc_html( $label ) . '</button>';
	}
	echo '</div>';
}

/**
 * Open one tab panel.
 *
 * @param string $key    Tab key.
 * @param bool   $active Whether it shows first.
 * @return void
 */
function mankai_quote_editor_panel_open( $key, $active = false ) {
	echo '<div class="cp-doc-editor__panel' . ( $active ? ' is-active' : '' ) . '" id="cp-doc-editor-panel-' . esc_attr( $key ) . '" data-panel="' . esc_attr( $key ) . '"'
		. ' role="tabpanel" aria-labelledby="cp-doc-editor-tab-' . esc_attr( $key ) . '"' . ( $active ? '' : ' hidden' ) . '>';
}

/**
 * Why a quote can't change any more, and how to reuse it.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_locked_note( array $ctx ) {
	$copy = mankai_quote_editor_url( 0, array( 'from' => (int) $ctx['id'] ) );
	echo '<div class="cp-doc-editor__locked" role="note"><strong>' . esc_html( mankai_quote_editor_locked_title( (string) $ctx['status'] ) ) . '</strong> ';
	echo esc_html__( 'It is the record of what was offered.', 'mankai-crm' );
	echo ' <a href="' . esc_url( $copy ) . '">' . esc_html__( 'Start a new quote from a copy', 'mankai-crm' ) . '</a>';
	echo '</div>';
}

/**
 * The locked note's first sentence: the status that locks the quote.
 *
 * @param string $status Stored status.
 * @return string
 */
function mankai_quote_editor_locked_title( $status ) {
	/* translators: %s: the quote's status, e.g. Accepted */
	return sprintf( __( 'This quote is %s, so it can no longer change.', 'mankai-crm' ), strtolower( mankai_quote_status_label( (string) $status ) ) );
}

/**
 * A chevron for a disclosure (never a triangle).
 *
 * @return string
 */
function mankai_quote_editor_chevron() {
	return '<svg class="cp-doc-editor__chevron" viewBox="0 0 10 6" width="10" height="6" aria-hidden="true" focusable="false">'
		. '<path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/**
 * A line's form values, from a stored line.
 *
 * @param array<string,mixed> $line Normalized line (mankai_quote_lines_normalize()), or array() for a blank one.
 * @return array{id:string,description:string,qty:string,unit_price:string,note:string,optional:bool,default_on:bool}
 */
function mankai_quote_editor_form_row( array $line ) {
	$qty  = isset( $line['qty'] ) ? (float) $line['qty'] : 1.0;
	$unit = isset( $line['unit_price'] ) ? (float) $line['unit_price'] : 0.0;
	return array(
		'id'          => (string) ( $line['id'] ?? '' ),
		'description' => (string) ( $line['description'] ?? '' ),
		'qty'         => mankai_portal_doc_sheet_format_qty( $qty ),
		'unit_price'  => $unit > 0 ? number_format( $unit, 2, '.', '' ) : '',
		'note'        => (string) ( $line['note'] ?? '' ),
		'optional'    => ! empty( $line['optional'] ),
		'default_on'  => ! empty( $line['default_on'] ),
	);
}

/**
 * One line card: the description with Remove beside it, Qty and Unit price,
 * whether the client can choose it, then its note. `$index` is the row key in
 * cp_quote_rows[]; the template row uses `__i__`, which the script swaps for
 * the next key.
 *
 * @param string              $index  Row key.
 * @param array<string,mixed> $row    mankai_quote_editor_form_row().
 * @param string              $symbol Currency symbol.
 * @return void
 */
function mankai_quote_editor_echo_line( $index, array $row, $symbol ) {
	$name = 'cp_quote_rows[' . $index . ']';
	$id   = 'cp-doc-editor-line-' . $index;

	echo '<div class="cp-doc-editor__line" data-row="' . esc_attr( $index ) . '">';
	echo '<input type="hidden" name="' . esc_attr( $name . '[id]' ) . '" value="' . esc_attr( $row['id'] ) . '" />';
	echo '<div class="cp-doc-editor__line-head">';
	echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-desc' ) . '">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input cp-doc-editor__line-desc" id="' . esc_attr( $id . '-desc' ) . '" name="' . esc_attr( $name . '[description]' ) . '" value="' . esc_attr( $row['description'] ) . '" placeholder="' . esc_attr__( 'What it is, e.g. Two-hour portrait session', 'mankai-crm' ) . '" />';
	echo '<button type="button" class="cp-doc-editor__line-remove" data-remove-line aria-label="' . esc_attr__( 'Remove this line', 'mankai-crm' ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
	echo '</div>';

	echo '<div class="cp-doc-editor__line-nums">';
	echo '<div class="crm-field"><label for="' . esc_attr( $id . '-qty' ) . '">' . esc_html__( 'Qty', 'mankai-crm' ) . '</label>';
	echo '<input type="number" class="crm-field__input" id="' . esc_attr( $id . '-qty' ) . '" name="' . esc_attr( $name . '[qty]' ) . '" value="' . esc_attr( $row['qty'] ) . '" min="0" step="any" inputmode="decimal" placeholder="1" /></div>';
	echo '<div class="crm-field"><label for="' . esc_attr( $id . '-price' ) . '">' . esc_html__( 'Unit price', 'mankai-crm' ) . '</label>';
	echo '<span class="crm-field__money"><span class="crm-field__money-prefix" aria-hidden="true">' . esc_html( $symbol ) . '</span>';
	echo '<input type="number" class="crm-field__input" id="' . esc_attr( $id . '-price' ) . '" name="' . esc_attr( $name . '[unit_price]' ) . '" value="' . esc_attr( $row['unit_price'] ) . '" min="0" step="0.01" inputmode="decimal" placeholder="0.00" /></span></div>';
	echo '</div>';

	mankai_quote_editor_echo_line_options( $name, $id, $row );

	echo '<details class="cp-doc-editor__note"' . ( '' !== trim( $row['note'] ) ? ' open' : '' ) . '>';
	echo '<summary class="cp-doc-editor__note-toggle"><span>' . esc_html__( 'Note on this line', 'mankai-crm' ) . '</span>' . mankai_quote_editor_chevron() . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-note' ) . '">' . esc_html__( 'Note on this line', 'mankai-crm' ) . '</label>';
	echo '<textarea class="crm-field__input cp-doc-editor__note-input" id="' . esc_attr( $id . '-note' ) . '" name="' . esc_attr( $name . '[note]' ) . '" rows="2" placeholder="' . esc_attr__( 'Shown under this line on the quote', 'mankai-crm' ) . '">' . esc_textarea( $row['note'] ) . '</textarea>';
	echo '</details>';
	echo '</div>';
}

/**
 * One switch with its title and a line under it.
 *
 * @param string $input The checkbox (escaped markup).
 * @param string $title What the switch turns on.
 * @param string $sub   What that means.
 * @return string
 */
function mankai_quote_editor_toggle_inner( $input, $title, $sub ) {
	return '<span class="cp-doc-editor__switch">' . $input . '<span class="cp-doc-editor__switch-track" aria-hidden="true"></span></span>'
		. '<span class="cp-doc-editor__toggle-text"><span class="cp-doc-editor__toggle-title">' . esc_html( $title ) . '</span>'
		. '<span class="cp-doc-editor__toggle-sub">' . esc_html( $sub ) . '</span></span>';
}

/**
 * The line's add-on switches: the client can choose it, and whether it starts chosen.
 *
 * @param string              $name Row field name prefix.
 * @param string              $id   Row id prefix.
 * @param array<string,mixed> $row  mankai_quote_editor_form_row().
 * @return void
 */
function mankai_quote_editor_echo_line_options( $name, $id, array $row ) {
	$optional = '<input type="checkbox" id="' . esc_attr( $id . '-optional' ) . '" name="' . esc_attr( $name . '[optional]' ) . '" value="1" data-addon-toggle' . checked( $row['optional'], true, false ) . ' />';
	$start_on = '<input type="checkbox" id="' . esc_attr( $id . '-default' ) . '" name="' . esc_attr( $name . '[default_on]' ) . '" value="1"' . checked( $row['default_on'], true, false ) . ' />';

	echo '<div class="cp-doc-editor__line-options">';
	echo '<label class="cp-doc-editor__toggle cp-doc-editor__addon-toggle">';
	echo mankai_quote_editor_toggle_inner( $optional, __( 'Add-on', 'mankai-crm' ), __( 'The client chooses whether to include it.', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the input is built from escaped parts above; the text is escaped inside.
	echo '</label>';
	echo '<label class="cp-doc-editor__toggle cp-doc-editor__addon-default" data-addon-default' . ( $row['optional'] ? '' : ' hidden' ) . '>';
	echo mankai_quote_editor_toggle_inner( $start_on, __( 'Included to start with', 'mankai-crm' ), __( 'Ticked on their quote until they untick it.', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the input is built from escaped parts above; the text is escaped inside.
	echo '</label>';
	echo '</div>';
}

/**
 * Items: the line cards, Add line, the discount, and the row template.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_items_panel( array $ctx ) {
	$symbol = (string) mankai_portal_get_currency_symbol( (string) $ctx['currency'] );
	$lines  = mankai_quote_lines_normalize( $ctx['quote']['line_items'] ?? array() );
	$rows   = $lines ? array_map( 'mankai_quote_editor_form_row', $lines ) : array( mankai_quote_editor_form_row( array() ) );

	mankai_quote_editor_panel_open( 'items', true );
	echo '<section class="cp-doc-editor__section" aria-label="' . esc_attr__( 'Items', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor__lines" id="cp-doc-editor-lines" data-next-row="' . esc_attr( (string) count( $rows ) ) . '">';
	foreach ( array_values( $rows ) as $index => $row ) {
		mankai_quote_editor_echo_line( (string) $index, $row, $symbol );
	}
	echo '</div>';
	echo '<button type="button" class="crm-btn crm-btn--primary crm-btn--sm cp-doc-editor__add" id="cp-doc-editor-add-line">'
		. '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>'
		. '<span>' . esc_html__( 'Add line', 'mankai-crm' ) . '</span></button>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'Each line’s total shows on the preview. Turn on Add-on to let the client choose a line.', 'mankai-crm' ) . '</p>';
	echo '</section>';
	mankai_quote_editor_echo_discount( $ctx, $symbol );
	echo '<template id="cp-doc-editor-line-tpl">';
	mankai_quote_editor_echo_line( '__i__', mankai_quote_editor_form_row( array() ), $symbol );
	echo '</template>';
	echo '</div>';
}

/**
 * The discount as its field shows it: the type, and the value without trailing zeros ('' for none).
 *
 * @param array<string,mixed> $quote Quote row.
 * @return array{type:string,value:string}
 */
function mankai_quote_editor_discount_field( array $quote ) {
	$discount = mankai_quote_discount_clean( $quote['discount_type'] ?? 'amount', $quote['discount_value'] ?? 0 );
	return array(
		'type'  => (string) $discount['type'],
		'value' => $discount['value'] > 0 ? rtrim( rtrim( number_format( $discount['value'], 2, '.', '' ), '0' ), '.' ) : '',
	);
}

/**
 * The discount's two units: what each shows and what it reads as.
 *
 * @param string $symbol Currency symbol.
 * @return array<string,array{0:string,1:string}> type => [ shown, label ].
 */
function mankai_quote_editor_discount_units( $symbol ) {
	return array(
		/* translators: %s: currency symbol */
		'amount'  => array( $symbol, sprintf( __( 'An amount (%s)', 'mankai-crm' ), $symbol ) ),
		'percent' => array( '%', __( 'A percent', 'mankai-crm' ) ),
	);
}

/**
 * The discount: one field, with the choice of an amount or a percent inside it.
 *
 * @param array<string,mixed> $ctx    mankai_quote_editor_context().
 * @param string              $symbol Currency symbol.
 * @return void
 */
function mankai_quote_editor_echo_discount( array $ctx, $symbol ) {
	$discount = mankai_quote_editor_discount_field( $ctx['quote'] );
	$value    = $discount['value'];
	$units    = mankai_quote_editor_discount_units( $symbol );

	echo '<section class="cp-doc-editor__section">';
	echo '<label class="cp-doc-editor__section-title" for="cp-doc-editor-discount">' . esc_html__( 'Discount', 'mankai-crm' ) . '</label>';
	echo '<div class="cp-doc-editor__affix cp-doc-editor__unit-field">';
	echo '<input type="number" class="crm-field__input" id="cp-doc-editor-discount" name="cp_quote_discount_value" value="' . esc_attr( $value ) . '" min="0" step="0.01" inputmode="decimal" placeholder="0" />';
	echo '<span class="cp-doc-editor__unit" role="radiogroup" aria-label="' . esc_attr__( 'Take off', 'mankai-crm' ) . '">';
	foreach ( $units as $type => $unit ) {
		echo '<label class="cp-doc-editor__unit-opt"><input type="radio" name="cp_quote_discount_type" value="' . esc_attr( $type ) . '" aria-label="' . esc_attr( $unit[1] ) . '"' . checked( $discount['type'], $type, false ) . ' />'
			. '<span aria-hidden="true">' . esc_html( $unit[0] ) . '</span></label>';
	}
	echo '</span></div>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'An amount or a percent of the items, taken off before tax. Leave it empty for no discount.', 'mankai-crm' ) . '</p>';
	echo '</section>';
}
