/**
 * The print order view's next-step card (mankai_workspace_porders_render_next_card(), src/features/print-orders/
 * view-parts.php): "Waiting on payment" with its line while the order waits on payment, else the guided step (its
 * title, its line and the button). PHP decides the words and the stage the button moves the order to; the button is
 * drawn with the attributes PHP prints on it (names from the fixed list), and actions.js writes on a press.
 *
 *   <section class="cp-po-side-card cp-po-side-card--next[ cp-po-side-card--wait]" aria-labelledby="cp-po-side-next-heading">
 *     <div class="cp-po-side-card__head"><h2 id="cp-po-side-next-heading" class="cp-po-side-card__title">title</h2></div>
 *     <div class="cp-po-side-card__body">[<p class="cp-po-side-card__lede">lede</p>]
 *       [<div class="cp-po-side-card__acts"><button type="button" class="crm-btn crm-btn--primary crm-btn--sm"
 *         data-cp-ws-porder-stage data-cp-porder data-cp-nonce>cta</button></div>]</div></section>
 */
import { h } from '../../../shell/dom.js';

/** The button's attributes: the only names taken from the data (the shaper sends the same list). */
const BUTTON_ATTRIBUTES = [
	'data-cp-ws-porder-stage',
	'data-cp-porder',
	'data-cp-nonce',
];

/**
 * The step's button.
 *
 * @param {Object} data { cta, attrs }.
 * @return {HTMLElement} The button.
 */
function stepButton( data ) {
	const attrs = {
		type: 'button',
		class: 'crm-btn crm-btn--primary crm-btn--sm',
	};
	BUTTON_ATTRIBUTES.forEach( ( name ) => {
		if ( 'string' === typeof data.attrs[ name ] ) {
			attrs[ name ] = data.attrs[ name ];
		}
	} );
	return h( 'button', attrs, data.cta );
}

/**
 * Draws the card.
 *
 * @param {Object} data { kind, title, lede, cta, attrs }.
 * @return {HTMLElement} The card.
 */
export function nextCard( data ) {
	const wait = 'wait' === data.kind;
	return h(
		'section',
		{
			class:
				'cp-po-side-card cp-po-side-card--next' +
				( wait ? ' cp-po-side-card--wait' : '' ),
			'aria-labelledby': 'cp-po-side-next-heading',
		},
		h(
			'div',
			{ class: 'cp-po-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-po-side-next-heading',
					class: 'cp-po-side-card__title',
				},
				data.title
			)
		),
		h(
			'div',
			{ class: 'cp-po-side-card__body' },
			'' !== data.lede
				? h( 'p', { class: 'cp-po-side-card__lede' }, data.lede )
				: null,
			wait
				? null
				: h(
						'div',
						{ class: 'cp-po-side-card__acts' },
						stepButton( data )
					)
		)
	);
}
