/**
 * The print order view's Payment card (mankai_workspace_porders_render_payment_card(), src/features/print-orders/
 * view-parts.php): the receipt link and the rows PHP chose (amount, refund, paid on, method, transaction). Every value
 * is the finished text PHP made from the payment ledger, in the order's currency; nothing is formatted or worked out
 * here, and the card holds no control that writes.
 *
 *   <section class="cp-po-side-card cp-po-side-card--payment" aria-labelledby="cp-po-side-payment-heading">
 *     <div class="cp-po-side-card__head"><h2 id="…" class="cp-po-side-card__title">Payment</h2>
 *       <a class="cp-po-side-card__link" href target="_blank" rel="noopener">Receipt</a></div>
 *     <div class="cp-po-side-card__body"><dl class="cp-ws-pod__kv">
 *       <div class="cp-ws-pod__kv-row"><dt>Amount</dt><dd [class="cp-ws-pod__kv-danger|cp-ws-pod__kv-mono"]>…</dd></div>…
 *     </dl></div></section>
 */
import { h } from '../../../shell/dom.js';
import { partUrl } from '../../../kit/part-attrs.js';

/** Row kind -> the word for its label and the class of its value. */
const ROWS = {
	amount: [ 'payment_amount', null ],
	refunded: [ 'payment_refunded', 'cp-ws-pod__kv-danger' ],
	paid_on: [ 'payment_paid_on', null ],
	method: [ 'payment_method', null ],
	txn: [ 'payment_txn', 'cp-ws-pod__kv-mono' ],
};

/**
 * Whether an address is an http(s) one.
 *
 * @param {string} url The address.
 * @return {boolean} True when it may be a link.
 */
function webAddress( url ) {
	try {
		return [ 'http:', 'https:' ].includes( new URL( url ).protocol );
	} catch {
		return false;
	}
}

/**
 * One row.
 *
 * @param {Object}   row { kind, value }.
 * @param {Function} t   The screen's words.
 * @return {HTMLElement|null} The row; none for a kind the card does not know.
 */
function paymentRow( row, t ) {
	const spec = ROWS[ row.kind ];
	if ( ! spec ) {
		return null;
	}
	return h(
		'div',
		{ class: 'cp-ws-pod__kv-row' },
		h( 'dt', null, t( spec[ 0 ] ) ),
		h( 'dd', spec[ 1 ] ? { class: spec[ 1 ] } : null, row.value )
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { receipt_url, rows }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function paymentCard( data, t ) {
	return h(
		'section',
		{
			class: 'cp-po-side-card cp-po-side-card--payment',
			'aria-labelledby': 'cp-po-side-payment-heading',
		},
		h(
			'div',
			{ class: 'cp-po-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-po-side-payment-heading',
					class: 'cp-po-side-card__title',
				},
				t( 'payment_title' )
			),
			webAddress( data.receipt_url )
				? h(
						'a',
						{
							class: 'cp-po-side-card__link',
							href: partUrl( data.receipt_url ),
							target: '_blank',
							rel: 'noopener',
						},
						t( 'payment_receipt' )
					)
				: null
		),
		h(
			'div',
			{ class: 'cp-po-side-card__body' },
			h(
				'dl',
				{ class: 'cp-ws-pod__kv' },
				...data.rows.map( ( row ) => paymentRow( row, t ) )
			)
		)
	);
}
