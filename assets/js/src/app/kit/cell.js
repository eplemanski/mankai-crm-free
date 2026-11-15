/**
 * Table cells (KIT-CATALOG section 5). Every body cell carries `data-label` (its column's name): the
 * phone layout turns rows into cards with attr(data-label), so a cell without it breaks silently.
 */
import { h } from '../shell/dom.js';

/**
 * A body cell.
 *
 * @param {Object} spec { cls: its classes, label: its column's name, colspan? }.
 * @param {...*}   kids What it holds.
 * @return {HTMLTableCellElement} The cell.
 */
export function cell( spec, ...kids ) {
	return h(
		'td',
		{
			class: spec.cls || null,
			'data-label': spec.label || null,
			colspan: spec.colspan || null,
		},
		kids
	);
}

/**
 * A header cell: `<th scope="col">`.
 *
 * @param {string} cls  Its classes ('' for none, as on the categories table).
 * @param {...*}   kids What it holds (text, a column filter, a screen-reader label).
 * @return {HTMLTableCellElement} The cell.
 */
export function headCell( cls, ...kids ) {
	return h( 'th', { scope: 'col', class: cls || null }, kids );
}
