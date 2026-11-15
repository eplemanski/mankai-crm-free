/**
 * The rows of the print shop editor's three tables (editor.php, mankai_portal_print_shop_editor_echo_size_row() and its
 * finish and frame twins) and the rows its script adds (assets/js/print-shop-editor.js). A row from the server prints its
 * values as attributes, as the PHP page does; a row the person adds sets them as properties, as the script does, so the
 * two look the same in the tree as they do on the PHP page.
 */
import { h } from '../../shell/dom.js';

/**
 * Fills a printf-style word with a name.
 *
 * @param {Object} ctx The screen's context.
 * @param {string} key The word (a string with %s).
 * @param {string} who The row's name.
 * @return {string} The text.
 */
export function words( ctx, key, who ) {
	return ctx.t( key, [ who ] );
}

/**
 * An input: its value as an attribute (a row from the server) or as a property (a row added by hand, when it has one).
 *
 * @param {Object}  props  Attributes.
 * @param {string}  value  The value ('' for none).
 * @param {boolean} server Whether the row came from the server.
 * @return {HTMLInputElement} The input.
 */
function field( props, value, server ) {
	const el = h( 'input', props );
	if ( server ) {
		el.setAttribute( 'value', value );
	} else if ( value ) {
		el.value = value;
	}
	return el;
}

/**
 * A price input with its currency sign.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { k (data-k), value, aria, server, symbol }.
 * @return {HTMLElement} `span.cp-print-catalog-editor__money`.
 */
function money( ctx, spec ) {
	return h(
		'span',
		{ class: 'cp-print-catalog-editor__money' },
		h(
			'span',
			{ class: 'crm-field__money-prefix', 'aria-hidden': 'true' },
			spec.symbol
		),
		field(
			{
				type: 'number',
				min: '0',
				step: '0.01',
				'data-k': spec.k,
				placeholder: ctx.t( 'moneyPlaceholder' ),
				'aria-label': spec.aria,
			},
			spec.value,
			spec.server
		)
	);
}

/**
 * The On switch of a size row.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {string}  who    The row's label.
 * @param {boolean} on     Checked.
 * @param {boolean} server Whether the row came from the server.
 * @return {HTMLElement} `label.cp-print-catalog-editor__switch`.
 */
function onSwitch( ctx, who, on, server ) {
	const box = h( 'input', {
		type: 'checkbox',
		'data-k': 'enabled',
		checked: server && on,
		'aria-label': words( ctx, 'onFor', who ),
	} );
	if ( ! server ) {
		box.checked = on;
	}
	return h(
		'label',
		{ class: 'cp-print-catalog-editor__switch' },
		box,
		h( 'span', { class: 'cp-print-catalog-editor__switch-track' } )
	);
}

/**
 * A row's remove button.
 *
 * @param {Object} ctx  The screen's context.
 * @param {string} kind size, finish or frame.
 * @param {string} who  The row's label.
 * @return {HTMLElement} `button.cp-print-catalog-editor__remove`.
 */
function removeButton( ctx, kind, who ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'cp-print-catalog-editor__remove',
			'data-remove': kind,
			'aria-label': words( ctx, 'removeFor', who ),
		},
		h( 'span', {
			class: 'dashicons dashicons-trash',
			'aria-hidden': 'true',
		} )
	);
}

/**
 * A size row.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  row    { id, w, h, who, price, enabled }.
 * @param {string}  symbol The currency sign.
 * @param {boolean} server Whether the row came from the server.
 * @return {HTMLElement} `tr`.
 */
export function sizeRow( ctx, row, symbol, server ) {
	return h(
		'tr',
		{ 'data-kind': 'size', 'data-id': row.id },
		h(
			'td',
			{ class: 'cp-print-catalog-editor__size-cell' },
			h(
				'span',
				{ class: 'cp-print-catalog-editor__wh' },
				field(
					{
						type: 'number',
						min: '1',
						step: '1',
						'data-k': 'w',
						placeholder: 'W',
						'aria-label': words( ctx, 'widthFor', row.who ),
					},
					row.w,
					server
				),
				h(
					'span',
					{
						class: 'cp-print-catalog-editor__wh-x',
						'aria-hidden': 'true',
					},
					'x'
				),
				field(
					{
						type: 'number',
						min: '1',
						step: '1',
						'data-k': 'h',
						placeholder: 'H',
						'aria-label': words( ctx, 'heightFor', row.who ),
					},
					row.h,
					server
				)
			)
		),
		h(
			'td',
			null,
			money( ctx, {
				k: 'price',
				value: row.price,
				aria: words( ctx, 'priceFor', row.who ),
				server,
				symbol,
			} )
		),
		h(
			'td',
			{ class: 'cp-print-catalog-editor__on-cell' },
			onSwitch( ctx, row.who, row.enabled, server )
		),
		h( 'td', null, removeButton( ctx, 'size', row.who ) )
	);
}

/**
 * A finish row.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  row    { id, name, who, extra }.
 * @param {string}  symbol The currency sign.
 * @param {boolean} server Whether the row came from the server.
 * @return {HTMLElement} `tr`.
 */
export function finishRow( ctx, row, symbol, server ) {
	return h(
		'tr',
		{ 'data-kind': 'finish', 'data-id': row.id },
		h(
			'td',
			null,
			field(
				{
					type: 'text',
					'data-k': 'name',
					placeholder: ctx.t( 'finishPlaceholder' ),
					'aria-label': words( ctx, 'finishNameFor', row.who ),
				},
				row.name,
				server
			)
		),
		h(
			'td',
			null,
			money( ctx, {
				k: 'extra',
				value: row.extra,
				aria: words( ctx, 'extraFor', row.who ),
				server,
				symbol,
			} )
		),
		h( 'td', null, removeButton( ctx, 'finish', row.who ) )
	);
}

/**
 * A frame row.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  row    { id, name, who, extra, color, width }.
 * @param {string}  symbol The currency sign.
 * @param {boolean} server Whether the row came from the server.
 * @return {HTMLElement} `tr`.
 */
export function frameRow( ctx, row, symbol, server ) {
	const color = field(
		{
			type: 'color',
			'data-k': 'color',
			'aria-label': words( ctx, 'colorFor', row.who ),
		},
		row.color,
		server
	);
	const width = field(
		{
			type: 'number',
			min: '0',
			max: '20',
			step: '1',
			'data-k': 'width',
			placeholder: '0',
			'aria-label': words( ctx, 'previewFor', row.who ),
		},
		row.width,
		server
	);
	if ( ! server ) {
		// The script's new row sets these two as properties (a colour input always holds one).
		color.value = row.color;
		width.value = row.width;
	}
	return h(
		'tr',
		{ 'data-kind': 'frame', 'data-id': row.id },
		h(
			'td',
			null,
			field(
				{
					type: 'text',
					'data-k': 'name',
					placeholder: ctx.t( 'framePlaceholder' ),
					'aria-label': words( ctx, 'frameNameFor', row.who ),
				},
				row.name,
				server
			)
		),
		h(
			'td',
			null,
			money( ctx, {
				k: 'extra',
				value: row.extra,
				aria: words( ctx, 'extraFor', row.who ),
				server,
				symbol,
			} )
		),
		h( 'td', { class: 'cp-print-catalog-editor__color-cell' }, color ),
		h( 'td', { class: 'cp-print-catalog-editor__preview-cell' }, width ),
		h( 'td', null, removeButton( ctx, 'frame', row.who ) )
	);
}
