/**
 * List tables (KIT-CATALOG section 5): the shared classes, the page's own, and the two wrappers the
 * records pages put around them. A table with no rows has no `<tbody>` at all, as PHP prints it.
 */
import { h } from '../shell/dom.js';

/**
 * A list table.
 *
 * @param {Object}    spec
 * @param {string}    spec.classes The page's own classes after `crm-table crm-table--hover crm-table--responsive`
 *                                 (and, for most pages, `cp-ap-card-table`); `lead` puts classes before them.
 * @param {string}    spec.lead    Classes before the shared ones (categories: mk-tax-manage-table).
 * @param {string}    spec.id      The table's id.
 * @param {Element}   spec.head    The header row (`<tr>` of headCell()s).
 * @param {Element[]} spec.rows    The rows; none leaves out the body.
 * @return {HTMLTableElement} The table.
 */
export function table( spec ) {
	return h(
		'table',
		{
			class: [
				spec.lead || '',
				'crm-table crm-table--hover crm-table--responsive',
				spec.classes,
			],
			id: spec.id || null,
		},
		h( 'thead', null, spec.head ),
		spec.rows && spec.rows.length ? h( 'tbody', null, spec.rows ) : null
	);
}

/**
 * The two wrappers of a records table: `div.crm-table-wrap {wrap}` > `div.cp-ap-list-body {body}`.
 *
 * @param {string}  wrap  The outer wrapper's own classes.
 * @param {string}  body  The inner wrapper's own classes ('' for none).
 * @param {Element} inner The table.
 * @return {HTMLElement} The outer wrapper.
 */
export function tableWrap( wrap, body, inner ) {
	return h(
		'div',
		{ class: [ 'crm-table-wrap', wrap ] },
		h( 'div', { class: [ 'cp-ap-list-body', body ] }, inner )
	);
}
