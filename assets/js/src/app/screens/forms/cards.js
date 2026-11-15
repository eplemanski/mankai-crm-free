/**
 * The Forms hub's cards (src/features/forms/forms-hub.php, mankai_fb_render_session_type_hub_card() and
 * mankai_fb_render_form_hub_card()): one per session type questionnaire and the contact form, and the
 * folded group of the inactive types. Every word and address on a card comes with it; a card's Edit link is
 * an ordinary link to the builder, and its copy button is marked for the screen's one click listener.
 */
import { h, svg } from '../../shell/dom.js';

/** The line icon's attributes: a 16 pixel stroke drawing. */
const LINE = {
	width: '16',
	height: '16',
	viewBox: '0 0 24 24',
	fill: 'none',
	stroke: 'currentColor',
	'stroke-width': '2',
	'stroke-linecap': 'round',
	'stroke-linejoin': 'round',
};

/**
 * The icon of a card without a photo.
 *
 * @param {string} kind session or contact.
 * @return {SVGElement} The drawing.
 */
function cardIcon( kind ) {
	if ( 'contact' === kind ) {
		return svg(
			'svg',
			LINE,
			svg( 'path', {
				d: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
			} )
		);
	}
	return svg(
		'svg',
		LINE,
		svg( 'path', {
			d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z',
		} ),
		svg( 'polyline', { points: '14 2 14 8 20 8' } ),
		svg( 'line', { x1: '16', y1: '13', x2: '8', y2: '13' } ),
		svg( 'line', { x1: '16', y1: '17', x2: '8', y2: '17' } )
	);
}

/**
 * The round icon at the head of a card: the session type's photo, or a drawing.
 *
 * @param {Object} card The card.
 * @return {HTMLElement} `div.cp-fb-card__icon`.
 */
function iconBox( card ) {
	if ( card.photo ) {
		return h(
			'div',
			{
				class: 'cp-fb-card__icon cp-fb-card__icon--session cp-fb-card__icon--photo',
				'aria-hidden': 'true',
			},
			h( 'img', {
				src: card.photo,
				alt: '',
				loading: 'lazy',
				decoding: 'async',
			} )
		);
	}
	return h(
		'div',
		{
			class:
				'cp-fb-card__icon cp-fb-card__icon--' +
				( 'contact' === card.kind ? 'contact' : 'session' ),
		},
		cardIcon( card.kind )
	);
}

/**
 * The stats line: "10 fields · 1 step", or the hint when the type has no form yet.
 *
 * @param {Object} card The card.
 * @return {Array} The body's first parts.
 */
function bodyParts( card ) {
	const parts = [];
	if ( card.stats.length ) {
		const stats = [];
		card.stats.forEach( ( text, i ) => {
			if ( i ) {
				stats.push( h( 'span', { class: 'cp-fb-card__dot' }, '·' ) );
			}
			stats.push( h( 'span', null, text ) );
		} );
		parts.push( h( 'div', { class: 'cp-fb-card__stats' }, stats ) );
	}
	if ( card.hint ) {
		parts.push( h( 'p', { class: 'cp-fb-card__hint' }, card.hint ) );
	}
	return parts;
}

/**
 * The copy button: the booking link's chip, or the contact form's shortcode.
 *
 * @param {Object}   copy The card's copy part ({ kind, value, text, title, aria }).
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The button.
 */
function copyButton( copy, mark ) {
	if ( 'shortcode' === copy.kind ) {
		return mark(
			'copy',
			h(
				'button',
				{
					type: 'button',
					class: 'cp-fb-shortcode',
					'data-copy': copy.value,
					title: copy.title,
					'aria-label': copy.aria,
				},
				copy.text
			)
		);
	}
	return mark(
		'copy',
		h(
			'button',
			{
				type: 'button',
				class: 'cp-fb-copy-chip',
				'data-copy': copy.value,
				title: copy.title,
			},
			h( 'span', { class: 'cp-fb-copy-chip__text' }, copy.text )
		)
	);
}

/**
 * One card.
 *
 * @param {Object}   card A card of forms.list.
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} `div.cp-fb-card`.
 */
export function formCard( card, t, mark ) {
	return h(
		'div',
		{
			class: { 'cp-fb-card': true, 'cp-fb-card--dim': ! card.active },
			'data-fb-search': card.search,
		},
		h(
			'div',
			{ class: 'cp-fb-card__header' },
			iconBox( card ),
			h(
				'div',
				{ class: 'cp-fb-card__head-text' },
				h( 'h3', { class: 'cp-fb-card__title' }, card.title ),
				h(
					'span',
					{ class: 'cp-fb-card__type-label' },
					card.type_label
				)
			),
			h(
				'span',
				{
					class:
						'cp-fb-card__badge cp-fb-card__badge--' +
						card.badge.tone,
				},
				card.badge.text
			)
		),
		h(
			'div',
			{ class: 'cp-fb-card__body' },
			bodyParts( card ),
			card.active
				? null
				: h(
						'span',
						{ class: 'cp-fb-card__inactive' },
						t( 'inactive' )
					)
		),
		h(
			'div',
			{ class: 'cp-fb-card__foot' },
			h(
				'a',
				{
					href: card.edit.url,
					class: 'crm-btn crm-btn--sm crm-btn--primary cp-fb-card__cta',
				},
				card.edit.text
			),
			card.copy ? copyButton( card.copy, mark ) : null
		)
	);
}

/**
 * The folded group of inactive session types.
 *
 * @param {number}        count The number of types, as the page prints it.
 * @param {Function}      t     Words.
 * @param {HTMLElement[]} cards Their cards.
 * @return {HTMLElement} `details.cp-fb-hub-inactive`.
 */
export function inactiveGroup( count, t, cards ) {
	const line = () =>
		h( 'span', {
			class: 'cp-fb-hub-divider__line',
			'aria-hidden': 'true',
		} );
	return h(
		'details',
		{ class: 'cp-fb-hub-inactive', id: 'cp-fb-hub-inactive' },
		h(
			'summary',
			{ class: 'cp-fb-hub-divider cp-fb-hub-inactive__toggle' },
			line(),
			h(
				'span',
				{ class: 'cp-fb-hub-divider__label' },
				t( 'inactive_group' ),
				' ',
				h(
					'span',
					{ class: 'cp-fb-hub-inactive__count' },
					'(' + count + ')'
				),
				h(
					'span',
					{
						class: 'cp-fb-hub-divider__chevron',
						'aria-hidden': 'true',
					},
					svg(
						'svg',
						{
							width: '12',
							height: '12',
							viewBox: '0 0 24 24',
							fill: 'none',
							stroke: 'currentColor',
							'stroke-width': '2.5',
							'stroke-linecap': 'round',
							'stroke-linejoin': 'round',
						},
						svg( 'polyline', { points: '6 9 12 15 18 9' } )
					)
				)
			),
			line()
		),
		h( 'div', { class: 'cp-fb-hub-inactive__grid cp-fb-cards' }, cards )
	);
}
