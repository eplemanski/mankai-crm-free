/**
 * The print order view's Order card body (mankai_workspace_porders_render_items_card(), src/features/print-orders/
 * view-parts.php): the line items and the order total, or the note when there are none. Every figure is the text PHP
 * made and each picture's address is the finished one PHP signed; none is made or changed here.
 *
 *   <div class="cp-ws-pod__order-panel"><ul class="cp-ws-pod__items"><li class="cp-ws-pod__item">
 *     <span class="cp-ws-pod__item-thumb"><img src alt="" loading="lazy"></span>
 *       (or <span class="cp-ws-pod__item-thumb cp-ws-pod__item-thumb--empty" aria-hidden="true">
 *          <span class="dashicons dashicons-format-image"></span></span>)
 *     <span class="cp-ws-pod__item-main"><span …__item-name>…</span><span …__item-meta>…</span></span>
 *     <span class="cp-ws-pod__item-price">…</span></li>…</ul>
 *     <div class="cp-ws-pod__items-total"><span>Order total</span><span …__items-total-amount>…</span></div></div>
 */
import { h } from '../../../shell/dom.js';

/**
 * The picture, or the empty tile.
 *
 * @param {string} src The finished address ('' for none).
 * @return {HTMLElement} The tile.
 */
function thumb( src ) {
	if ( '' === src ) {
		return h(
			'span',
			{
				class: 'cp-ws-pod__item-thumb cp-ws-pod__item-thumb--empty',
				'aria-hidden': 'true',
			},
			h( 'span', { class: 'dashicons dashicons-format-image' } )
		);
	}
	return h(
		'span',
		{ class: 'cp-ws-pod__item-thumb' },
		h( 'img', { src, alt: '', loading: 'lazy' } )
	);
}

/**
 * One line item.
 *
 * @param {Object} row { thumb, name, meta, price }.
 * @return {HTMLElement} The item.
 */
function itemRow( row ) {
	return h(
		'li',
		{ class: 'cp-ws-pod__item' },
		thumb( row.thumb ),
		h(
			'span',
			{ class: 'cp-ws-pod__item-main' },
			h( 'span', { class: 'cp-ws-pod__item-name' }, row.name ),
			h( 'span', { class: 'cp-ws-pod__item-meta' }, row.meta )
		),
		h( 'span', { class: 'cp-ws-pod__item-price' }, row.price )
	);
}

/**
 * Draws the body.
 *
 * @param {Object}   data { rows, total }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The list and total, or the note.
 */
export function itemsCard( data, t ) {
	if ( 0 === data.rows.length ) {
		return h( 'p', { class: 'cp-ws-pod__empty-note' }, t( 'items_none' ) );
	}
	return h(
		'div',
		{ class: 'cp-ws-pod__order-panel' },
		h( 'ul', { class: 'cp-ws-pod__items' }, ...data.rows.map( itemRow ) ),
		h(
			'div',
			{ class: 'cp-ws-pod__items-total' },
			h( 'span', null, t( 'items_total' ) ),
			h( 'span', { class: 'cp-ws-pod__items-total-amount' }, data.total )
		)
	);
}
