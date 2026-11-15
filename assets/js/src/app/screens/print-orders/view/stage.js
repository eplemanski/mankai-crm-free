/**
 * The print order view's stage picker (mankai_workspace_porders_render_stage_picker(), src/features/print-orders/
 * view-parts.php): the Order card's stage pill with the list of stages the order can move to. PHP decides which stages
 * are offered, what each is called and the attributes of each option, which are drawn as given (names from the fixed
 * list); the press is read from them by actions.js, which writes and then draws the view again from the new data.
 *
 *   <div class="cp-sv-status-bar cp-po-status-bar" data-cp-porder-status-picker data-status="paid">
 *     <details class="cp-sv-status-picker"><summary class="cp-sv-status-picker__current" aria-label="Order stage">
 *       (pill)<span class="cp-po-status-bar__chevron" aria-hidden="true">(chevron)</span></summary>
 *       <ul class="cp-sv-status-picker__list" role="listbox"><li><button type="button" class="cp-sv-status-picker__opt"
 *         data-cp-ws-porder-stage data-cp-porder data-cp-nonce data-status role="option" aria-selected>(pill)</button></li>…</ul>
 *     </details></div>
 */
import { h, svg } from '../../../shell/dom.js';
import { statusPill } from '../../../kit/status-pill.js';

/** The option's attributes: the only names taken from the data (the shaper sends the same list). */
const OPTION_ATTRIBUTES = [
	'data-cp-ws-porder-stage',
	'data-cp-porder',
	'data-cp-nonce',
	'data-status',
	'aria-selected',
];

/**
 * The chevron after the current stage.
 *
 * @return {HTMLElement} The span.
 */
function chevron() {
	return h(
		'span',
		{ class: 'cp-po-status-bar__chevron', 'aria-hidden': 'true' },
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '12',
				height: '12',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
			svg( 'polyline', { points: '6 9 12 15 18 9' } )
		)
	);
}

/**
 * One stage on offer.
 *
 * @param {Object} option { label, tones, attrs }.
 * @return {HTMLElement} The list item.
 */
function optionItem( option ) {
	const attrs = {
		type: 'button',
		class: 'cp-sv-status-picker__opt',
		role: 'option',
	};
	OPTION_ATTRIBUTES.forEach( ( name ) => {
		if ( 'string' === typeof option.attrs[ name ] ) {
			attrs[ name ] = option.attrs[ name ];
		}
	} );
	return h(
		'li',
		null,
		h(
			'button',
			attrs,
			statusPill( { label: option.label, tones: option.tones } )
		)
	);
}

/**
 * Draws the picker.
 *
 * @param {Object}   data { status, current: { label, tones }, options }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The bar.
 */
export function stagePicker( data, t ) {
	return h(
		'div',
		{
			class: 'cp-sv-status-bar cp-po-status-bar',
			'data-cp-porder-status-picker': true,
			'data-status': data.status,
		},
		h(
			'details',
			{ class: 'cp-sv-status-picker' },
			h(
				'summary',
				{
					class: 'cp-sv-status-picker__current',
					'aria-label': t( 'stage_label' ),
				},
				statusPill( data.current ),
				chevron()
			),
			h(
				'ul',
				{ class: 'cp-sv-status-picker__list', role: 'listbox' },
				data.options.map( optionItem )
			)
		)
	);
}
