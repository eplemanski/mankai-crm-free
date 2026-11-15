/**
 * The editors' line rows (the invoice's and the quote's Items tab): one card per line, Add line, Remove, and the
 * row template, as the PHP pages print them (mankai_portal_invoice_editor_echo_line(), mankai_quote_editor_echo_line())
 * and as their scripts add and remove them (addLine(), removeLine()). Each row's key in the posted rows is the
 * one the PHP form would give it: the rows it starts with are 0, 1, ...; an added row takes the next key; a
 * removed row's key is not used again. The save works new lines' ids out from those keys, so they must match.
 * No totals here: a line's total shows on the preview.
 */
import { h } from '../../shell/dom.js';
import { chevron, crmField, postedValue, textarea } from './markup.js';

/**
 * A row's head: the description with Remove beside it.
 *
 * @param {Object} spec The line spec (lineRow()).
 * @param {string} name The row's field name prefix.
 * @param {string} id   The row's id prefix.
 * @param {Object} row  The row.
 * @return {HTMLElement} The head.
 */
function lineHead( spec, name, id, row ) {
	return h(
		'div',
		{ class: 'cp-doc-editor__line-head' },
		h(
			'label',
			{ class: 'screen-reader-text', for: id + '-' + spec.descId },
			spec.words.description
		),
		h( 'input', {
			type: 'text',
			class: 'crm-field__input cp-doc-editor__line-desc',
			id: id + '-' + spec.descId,
			name: name + '[' + spec.desc + ']',
			value: row[ spec.desc ] || '',
			placeholder: spec.descHint,
		} ),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-doc-editor__line-remove',
				'data-remove-line': true,
				'aria-label': spec.words.remove_line,
			},
			h( 'span', {
				class: 'dashicons dashicons-trash',
				'aria-hidden': 'true',
			} )
		)
	);
}

/**
 * A row's numbers: Qty and Unit price (no total: it shows on the preview).
 *
 * @param {Object} spec The line spec (lineRow()).
 * @param {string} name The row's field name prefix.
 * @param {string} id   The row's id prefix.
 * @param {Object} row  The row.
 * @return {HTMLElement} The numbers.
 */
function lineNums( spec, name, id, row ) {
	const qty = h( 'input', {
		type: 'number',
		class: 'crm-field__input',
		id: id + '-qty',
		name: name + '[qty]',
		value: row.qty,
		min: '0',
		step: 'any',
		inputmode: 'decimal',
		placeholder: spec.qtyHint,
	} );
	const price = h( 'input', {
		type: 'number',
		class: 'crm-field__input',
		id: id + '-price',
		name: name + '[unit_price]',
		value: row.unit_price,
		min: '0',
		step: '0.01',
		inputmode: 'decimal',
		placeholder: '0.00',
	} );
	return h(
		'div',
		{ class: 'cp-doc-editor__line-nums' },
		crmField( spec.qtyClass, id + '-qty', spec.words.qty, qty ),
		crmField(
			spec.priceClass,
			id + '-price',
			spec.words.unit_price,
			h(
				'span',
				{ class: 'crm-field__money' },
				h(
					'span',
					{ class: 'crm-field__money-prefix', 'aria-hidden': 'true' },
					spec.symbol
				),
				price
			)
		)
	);
}

/**
 * A row's note, open when it holds one.
 *
 * @param {Object} spec The line spec (lineRow()).
 * @param {string} name The row's field name prefix.
 * @param {string} id   The row's id prefix.
 * @param {string} note The note.
 * @return {HTMLElement} The note.
 */
function lineNote( spec, name, id, note ) {
	return h(
		'details',
		{ class: 'cp-doc-editor__note', open: '' !== note.trim() },
		h(
			'summary',
			{ class: 'cp-doc-editor__note-toggle' },
			h( 'span', null, spec.words.line_note ),
			chevron()
		),
		h(
			'label',
			{ class: 'screen-reader-text', for: id + '-note' },
			spec.words.line_note
		),
		textarea(
			{
				class: 'crm-field__input cp-doc-editor__note-input',
				id: id + '-note',
				name: name + '[note]',
				rows: '2',
				placeholder: spec.noteHint,
			},
			note
		)
	);
}

/**
 * One line row.
 *
 * @param {Object}   spec            The editor's line spec.
 * @param {string}   spec.name       The rows' field name (cp_general_invoice_rows, cp_quote_rows).
 * @param {string}   spec.desc       The description's field (label, description).
 * @param {string}   spec.descId     The description input's id suffix (label, desc).
 * @param {string}   spec.descHint   The description's placeholder.
 * @param {string}   spec.qtyClass   The Qty field's extra class ('' for none).
 * @param {string}   spec.priceClass The Unit price field's extra class ('' for none).
 * @param {?string}  spec.qtyHint    The Qty placeholder, or null.
 * @param {string}   spec.noteHint   The note's placeholder.
 * @param {string}   spec.symbol     The currency symbol.
 * @param {Object}   spec.words      { description, remove_line, qty, unit_price, line_note }.
 * @param {Function} [spec.options]  ( name, id, row ) => the row's extra fields (the quote's add-on switches).
 * @param {string}   index           The row's key ('__i__' for the template).
 * @param {Object}   row             { id, <desc>, qty, unit_price, note, ... } as the PHP form row.
 * @return {HTMLElement} The row.
 */
export function lineRow( spec, index, row ) {
	const name = spec.name + '[' + index + ']';
	const id = 'cp-doc-editor-line-' + index;
	return h(
		'div',
		{ class: 'cp-doc-editor__line', 'data-row': index },
		h( 'input', {
			type: 'hidden',
			name: name + '[id]',
			value: row.id || '',
		} ),
		lineHead( spec, name, id, row ),
		lineNums( spec, name, id, row ),
		spec.options ? spec.options( name, id, row ) : null,
		lineNote( spec, name, id, String( row.note || '' ) )
	);
}

/**
 * The rows, the template the PHP page prints for its script (its content is the empty row), and their
 * behaviour.
 *
 * @param {Object}   spec          The line spec (lineRow()), plus:
 * @param {Object[]} spec.rows     The rows the editor starts with.
 * @param {Object}   spec.empty    An empty row.
 * @param {Function} spec.onChange Called after a row is added or removed.
 * @param {Function} [spec.clear]  ( line ) => empties the last row instead of removing it.
 * @return {Object} { list, template, add( values ), remove( line ), rows() }.
 */
export function createLines( spec ) {
	const list = h(
		'div',
		{
			class: 'cp-doc-editor__lines',
			id: 'cp-doc-editor-lines',
			'data-next-row': String( spec.rows.length ),
		},
		spec.rows.map( ( row, n ) => lineRow( spec, String( n ), row ) )
	);
	const template = h( 'template', { id: 'cp-doc-editor-line-tpl' } );
	template.content.append( lineRow( spec, '__i__', spec.empty ) );

	function add( values ) {
		const index =
			parseInt( list.getAttribute( 'data-next-row' ), 10 ) ||
			list.children.length;
		list.setAttribute( 'data-next-row', String( index + 1 ) );
		const line = lineRow(
			spec,
			String( index ),
			Object.assign( {}, spec.empty, values || {} )
		);
		list.appendChild( line );
		return line;
	}

	function remove( line ) {
		if ( list.querySelectorAll( '.cp-doc-editor__line' ).length > 1 ) {
			line.remove();
		} else if ( spec.clear ) {
			spec.clear( line );
		} else {
			// The last row is emptied instead, so there is always one to type in.
			line.querySelectorAll( 'input, textarea' ).forEach( ( field ) => {
				field.value = /\[qty\]$/.test( field.name ) ? '1' : '';
			} );
		}
		spec.onChange();
	}

	/**
	 * The rows as the form would post them, in their order, each with its key.
	 *
	 * @param {string[]} fields The row's fields, in posting order.
	 * @return {Object[]} [ { key, <field>: value } ].
	 */
	function rows( fields ) {
		return [ ...list.querySelectorAll( '.cp-doc-editor__line' ) ].map(
			( line ) => {
				const key = line.getAttribute( 'data-row' );
				const out = { key: parseInt( key, 10 ) };
				fields.forEach( ( field ) => {
					const input = line.querySelector(
						'[name="' + spec.name + '[' + key + '][' + field + ']"]'
					);
					if ( ! input || input.disabled ) {
						return;
					}
					if ( 'checkbox' === input.type ) {
						out[ field ] = input.checked;
					} else {
						out[ field ] = postedValue( input );
					}
				} );
				return out;
			}
		);
	}

	return { list, template, add, remove, rows };
}
