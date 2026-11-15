/**
 * A titled list inside a money details dialog (payment-detail-sections.php, the expense detail): the Stripe
 * and PayPal refund logs and an expense's receipts and files share this markup.
 */
import { h } from '../shell/dom.js';

/**
 * The block.
 *
 * @param {string}  title The block's title.
 * @param {Array[]} items Each item's contents, in order (a node, words, or a list of them).
 * @return {HTMLElement} `div.cp-pay-detail-refunds`.
 */
export function detailBlock( title, items ) {
	return h(
		'div',
		{ class: 'cp-pay-detail-refunds' },
		h( 'p', { class: 'cp-pay-detail-refunds__title' }, title ),
		h(
			'ul',
			{ class: 'cp-pay-detail-refunds__list' },
			items.map( ( item ) => h( 'li', null, item ) )
		)
	);
}
