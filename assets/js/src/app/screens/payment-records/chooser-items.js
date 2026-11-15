/**
 * The second step of Record a payment, "What is it for?" (mankai_portal_payment_chooser_item_row_html(),
 * payment-chooser-rows.php): one row per open session or invoice of the client, with its kind, date and
 * status (a late status marked) and what is owed; arrows and Enter move and pick, as payment-chooser.js
 * does. Rows keep the data attributes the PHP rows carry.
 */
import { h, svg } from '../../shell/dom.js';

const PATHS = {
	session: [
		[ 'rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' } ],
		[ 'path', { d: 'M16 2v4M8 2v4M3 10h18' } ],
	],
	invoice: [
		[
			'path',
			{ d: 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z' },
		],
		[ 'polyline', { points: '14 2 14 8 20 8' } ],
		[ 'path', { d: 'M16 13H8M16 17H8' } ],
	],
	chevron: [ [ 'polyline', { points: '9 18 15 12 9 6' } ] ],
	'chevron-left': [ [ 'polyline', { points: '15 18 9 12 15 6' } ] ],
};

/**
 * One of the dialog's small drawings (mankai_portal_payment_chooser_icon()).
 *
 * @param {string} name session, invoice, chevron or chevron-left.
 * @return {SVGElement} The drawing.
 */
export function chooserIcon( name ) {
	const size = 'chevron' === name ? '18' : '16';
	return svg(
		'svg',
		{
			class: 'cp-pay-chooser__icon-svg',
			viewBox: '0 0 24 24',
			width: size,
			height: size,
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		PATHS[ name ].map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}

/**
 * The line under a row's title: its parts joined by a middle dot, a late status in its own span.
 *
 * @param {Object[]} meta [ { text, late } ].
 * @return {Array} The line's contents.
 */
function metaLine( meta ) {
	const out = [];
	meta.forEach( ( m, i ) => {
		const sep = i > 0 ? ' · ' : '';
		const last = out.length - 1;
		if ( m.late ) {
			if ( sep ) {
				out.push( sep );
			}
			out.push( h( 'span', { class: 'cp-pay-chooser__late' }, m.text ) );
		} else if ( last >= 0 && 'string' === typeof out[ last ] ) {
			out[ last ] += sep + m.text; // One text node, as the page prints it.
		} else {
			out.push( sep + m.text );
		}
	} );
	return out;
}

/**
 * One row.
 *
 * @param {Object} r An open session or invoice (payment-records.items).
 * @return {HTMLElement} The `<li>`.
 */
export function itemRow( r ) {
	return h(
		'li',
		{
			class: 'cp-pay-chooser__row',
			role: 'option',
			'aria-selected': 'false',
			id: 'cp-pay-chooser-i-' + r.id,
			'data-id': String( r.id ),
			'data-kind': r.kind,
			'data-title': r.title,
			'data-sub': r.sub,
			'data-owed': r.owed,
			'data-owed-raw': r.owed_raw,
			'data-client': String( r.client ),
			'data-receipt-to': r.receipt_to,
		},
		h(
			'span',
			{ class: 'cp-pay-chooser__tile cp-pay-chooser__tile--' + r.kind },
			chooserIcon( 'session' === r.kind ? 'session' : 'invoice' )
		),
		h(
			'span',
			{ class: 'cp-pay-chooser__text' },
			h( 'span', { class: 'cp-pay-chooser__name' }, r.title ),
			h( 'span', { class: 'cp-pay-chooser__meta' }, metaLine( r.meta ) )
		),
		h( 'span', { class: 'cp-pay-chooser__amount' }, r.owed ),
		chooserIcon( 'chevron' )
	);
}

/**
 * Marks the active row of the list (aria-selected, is-active, the list's active descendant).
 *
 * @param {HTMLElement} list  The list.
 * @param {number}      index The row, or -1 for none.
 */
export function setActive( list, index ) {
	const rows = [ ...list.querySelectorAll( '[role="option"]' ) ];
	const target = rows[ index ] || null;
	rows.forEach( ( row ) => {
		row.classList.toggle( 'is-active', row === target );
		row.setAttribute( 'aria-selected', row === target ? 'true' : 'false' );
	} );
	if ( target ) {
		list.setAttribute( 'aria-activedescendant', target.id );
		target.scrollIntoView( { block: 'nearest' } );
	} else {
		list.removeAttribute( 'aria-activedescendant' );
	}
}

/**
 * The active row's place in the list (-1 for none).
 *
 * @param {HTMLElement} list The list.
 * @return {number} The index.
 */
export function activeIndex( list ) {
	return [ ...list.querySelectorAll( '[role="option"]' ) ].findIndex(
		( row ) => row.classList.contains( 'is-active' )
	);
}
