/**
 * The Print orders section of the session view (mankai_portal_session_render_print_orders_section(), src/features/
 * sessions/print-orders-section.php): the orders the session's client placed from its gallery, one card each. The
 * section is read only and outside the session balance. Every amount, word, count and date arrives as the text the PHP
 * page shows (an amount as its two printed parts, which kit/money.js draws as the page's `.cp-money`), so nothing here
 * adds, formats or compares a number. A card's Open link keeps the address PHP made; the state is the kit's pill.
 *
 *   <section class="cp-sv-section cp-sv-section--documents-flat" aria-labelledby="cp-sv-sess-porders-heading">
 *     <details class="cp-sv-activity-details cp-sv-docs-details" open>
 *       <summary class="cp-sv-activity-details__summary">
 *         <span id="cp-sv-sess-porders-heading" class="cp-sv-activity-details__title">Print orders
 *           <span class="cp-sv-activity-details__count">(2)</span></span>
 *         <span class="cp-sv-activity-details__chev" aria-hidden="true">›</span></summary>
 *       <div class="cp-sv-activity-details__body"><p class="cp-sv-activity-empty">note</p>
 *         <div class="cp-sv-docs-stack cp-sv-docs-stack--flat">
 *           <div class="cp-sv-doc-card"><div class="cp-sv-doc-card__title">title</div>
 *             <div class="cp-sv-doc-card__meta">[<span class="cp-sv-doc-card__cat">date</span>]
 *               [<span class="cp-sv-doc-card__cat">amount</span>][<span class="cp-sv-doc-card__cat">Refunded amount</span>]
 *               <span class="cp-admin-status cp-admin-status--info">state</span>
 *               [<a class="crm-btn crm-btn--ghost crm-btn--sm" href="…">Open</a>]</div></div>…
 *         </div></div></details></section>
 */
import { h } from '../../../shell/dom.js';
import { money } from '../../../kit/money.js';
import { statusPill } from '../../../kit/status-pill.js';
import { partUrl } from '../../../kit/part-attrs.js';

/**
 * One chip of an order's meta line.
 *
 * @param {...*} kids What the chip holds.
 * @return {HTMLElement} The span.
 */
function chip( ...kids ) {
	return h( 'span', { class: 'cp-sv-doc-card__cat' }, ...kids );
}

/**
 * One order's card.
 *
 * @param {Object} order { title, date, amount, refunded, status, open }.
 * @return {HTMLElement} The card.
 */
function orderCard( order ) {
	return h(
		'div',
		{ class: 'cp-sv-doc-card' },
		h( 'div', { class: 'cp-sv-doc-card__title' }, order.title ),
		h(
			'div',
			{ class: 'cp-sv-doc-card__meta' },
			order.date ? chip( order.date ) : null,
			order.amount ? chip( money( order.amount ) ) : null,
			order.refunded
				? chip(
						order.refunded.label + ' ',
						money( order.refunded.amount )
					)
				: null,
			statusPill( order.status ),
			order.open
				? h(
						'a',
						{
							class: 'crm-btn crm-btn--ghost crm-btn--sm',
							href: partUrl( order.open.url ),
						},
						order.open.label
					)
				: null
		)
	);
}

/**
 * Draws the section.
 *
 * @param {Object} data mankai_app_shape_sessions_part_print_orders(): { title, count, note, orders }.
 * @return {HTMLElement} The section.
 */
export function printOrdersSection( data ) {
	return h(
		'section',
		{
			class: 'cp-sv-section cp-sv-section--documents-flat',
			'aria-labelledby': 'cp-sv-sess-porders-heading',
		},
		h(
			'details',
			{ class: 'cp-sv-activity-details cp-sv-docs-details', open: true },
			h(
				'summary',
				{ class: 'cp-sv-activity-details__summary' },
				h(
					'span',
					{
						id: 'cp-sv-sess-porders-heading',
						class: 'cp-sv-activity-details__title',
					},
					data.title + ' ',
					h(
						'span',
						{ class: 'cp-sv-activity-details__count' },
						data.count
					)
				),
				h(
					'span',
					{
						class: 'cp-sv-activity-details__chev',
						'aria-hidden': 'true',
					},
					'›'
				)
			),
			h(
				'div',
				{ class: 'cp-sv-activity-details__body' },
				h( 'p', { class: 'cp-sv-activity-empty' }, data.note ),
				h(
					'div',
					{ class: 'cp-sv-docs-stack cp-sv-docs-stack--flat' },
					...data.orders.map( orderCard )
				)
			)
		)
	);
}
