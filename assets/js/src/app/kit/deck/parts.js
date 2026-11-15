/**
 * The walk-through page's slides (KIT-CATALOG, the deck): one function per part type the deck's helpers make in
 * PHP (src/shared/deck.php), each drawing the markup deck-render.php prints for it. Every word, figure, bar height,
 * bar length and share arrives worked out; nothing here adds, rounds or formats.
 */
import { h, svg } from '../../shell/dom.js';

const ICONS = {
	chevron: [ [ 'path', { d: 'm9 18 6-6-6-6' } ] ],
	download: [
		[ 'path', { d: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4' } ],
		[ 'path', { d: 'm7 10 5 5 5-5M12 15V3' } ],
	],
	table: [
		[ 'rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' } ],
		[ 'path', { d: 'M3 9h18M3 15h18M12 3v18' } ],
	],
	calendar: [
		[ 'rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' } ],
		[ 'path', { d: 'M16 2v4M8 2v4M3 10h18' } ],
	],
};

/**
 * A small stroke icon (mankai_portal_deck_icon()).
 *
 * @param {string} name chevron, download, table or calendar.
 * @return {SVGElement|null} The icon.
 */
export function deckIcon( name ) {
	const shapes = ICONS[ name ];
	if ( ! shapes ) {
		return null;
	}
	return svg(
		'svg',
		{
			viewBox: '0 0 24 24',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		shapes.map( ( [ tag, props ] ) => svg( tag, props ) )
	);
}

/**
 * A number the page counts up to as its slide comes into view.
 *
 * @param {Object} count { to, currency, text }.
 * @return {HTMLElement} span.cp-deck-count.
 */
function countSpan( count ) {
	return h(
		'span',
		{
			class: 'cp-deck-count',
			'data-count': count.to,
			'data-count-currency': count.currency || null,
		},
		count.text
	);
}

const DRAW = {
	slide: ( part ) =>
		h(
			'section',
			{ class: 'cp-deck-slide' },
			h(
				'div',
				{ class: 'cp-deck-step' },
				h( 'span', { class: 'cp-deck-num' }, part.number ),
				part.step
			),
			deckParts( part.parts )
		),
	note: ( part ) =>
		h(
			'section',
			{ class: 'cp-deck-slide cp-deck-slide--note' },
			h( 'h2', { class: 'cp-deck-h' }, part.title ),
			h( 'p', { class: 'cp-deck-p' }, part.line )
		),
	offer,
	finale: ( part ) =>
		h(
			'section',
			{ class: 'cp-deck-finale' },
			h( 'span', { class: 'cp-deck-eyebrow' }, part.eyebrow ),
			h(
				'p',
				{ class: 'cp-deck-finale__line' },
				part.lead,
				h( 'b', null, part.bold ),
				'.'
			)
		),
	h: ( part ) =>
		h(
			'h2',
			{ class: 'cp-deck-h' },
			part.before,
			part.count ? [ countSpan( part.count ), part.after ] : null,
			part.pill
				? [
						' ',
						h(
							'span',
							{
								class: [
									'cp-deck-pill',
									part.pill.tone
										? 'cp-deck-pill--' + part.pill.tone
										: '',
								],
							},
							part.pill.text
						),
					]
				: null
		),
	p: ( part ) =>
		h(
			'p',
			{ class: 'cp-deck-p' },
			part.text,
			part.link
				? [
						' ',
						h(
							'a',
							{
								class: 'cp-deck-toolbar__link',
								href: part.link.url,
							},
							part.link.label
						),
					]
				: null
		),
	subhead: ( part ) => h( 'h3', { class: 'cp-deck-subhead' }, part.text ),
	chart,
	legend: ( part ) =>
		h(
			'p',
			{ class: 'cp-deck-legend' },
			part.keys.map( ( key ) =>
				h(
					'span',
					null,
					h( 'i', {
						class: [
							'cp-deck-legend__key',
							key.tone && 'soft' !== key.tone
								? 'cp-deck-legend__key--' + key.tone
								: '',
						],
					} ),
					key.text
				)
			)
		),
	facts: ( part ) =>
		h(
			'div',
			{ class: 'cp-deck-facts' },
			part.facts.map( ( fact ) =>
				h(
					'div',
					{ class: 'cp-deck-fact' },
					h(
						'b',
						{ class: 'cp-deck-fact__value' },
						fact.count ? countSpan( fact.count ) : fact.text
					),
					h( 'span', { class: 'cp-deck-fact__label' }, fact.label )
				)
			)
		),
	bars,
	flow,
	reports,
};

/**
 * A slide that offers something to set up (Website analytics without Koko).
 *
 * @param {Object} part title, lead, checks, button { label, url }, button_note, note.
 * @return {HTMLElement} section.cp-deck-slide.
 */
function offer( part ) {
	const check = () =>
		h(
			'span',
			{ class: 'cp-wa-gets__check' },
			svg(
				'svg',
				{
					viewBox: '0 0 24 24',
					fill: 'none',
					stroke: 'currentColor',
					'stroke-width': '3',
					'stroke-linecap': 'round',
					'stroke-linejoin': 'round',
					'aria-hidden': 'true',
					focusable: 'false',
				},
				svg( 'path', { d: 'M20 6 9 17l-5-5' } )
			)
		);
	return h(
		'section',
		{ class: 'cp-deck-slide' },
		h( 'h2', { class: 'cp-deck-h' }, part.title ),
		h( 'p', { class: 'cp-deck-p' }, part.lead ),
		part.checks.length
			? h(
					'ul',
					{ class: 'cp-wa-gets' },
					part.checks.map( ( text ) =>
						h( 'li', { class: 'cp-wa-gets__item' }, check(), text )
					)
				)
			: null,
		h(
			'div',
			{ class: 'cp-wa-actions' },
			h(
				'a',
				{ class: 'crm-btn crm-btn--primary', href: part.button.url },
				part.button.label
			),
			part.button_note
				? h(
						'span',
						{ class: 'cp-wa-actions__note' },
						part.button_note
					)
				: null
		),
		h( 'p', { class: 'cp-wa-actions__note' }, part.note )
	);
}

/**
 * A column chart; each bar's height and each tick's words come worked out.
 *
 * @param {Object} part aria, left, ticks, cols ( label, tip, bars ( height, tone, zero, title ) ).
 * @return {HTMLElement} div.cp-deck-chart.
 */
function chart( part ) {
	const lines = [ 0, 1, 2, 3 ].map( () =>
		h( 'i', { class: 'cp-deck-chart__line' } )
	);
	const cols = part.cols.map( ( col ) =>
		h(
			'div',
			{ class: 'cp-deck-chart__col' },
			col.bars.map( ( bar, i ) =>
				h(
					'div',
					{
						class: [
							'cp-deck-bar',
							bar.tone ? 'cp-deck-bar--' + bar.tone : '',
							bar.zero ? 'cp-deck-bar--zero' : '',
						],
						style: 'height: ' + bar.height + '%',
						title: bar.title,
					},
					col.tip && col.bars.length - 1 === i
						? h( 'span', { class: 'cp-deck-bar__tip' }, col.tip )
						: null
				)
			)
		)
	);
	return h(
		'div',
		{
			class: [ 'cp-deck-chart', part.left ? 'cp-deck-chart--left' : '' ],
			role: 'img',
			'aria-label': part.aria,
		},
		h(
			'div',
			{ class: 'cp-deck-chart__y', 'aria-hidden': 'true' },
			part.ticks.map( ( tick ) =>
				h( 'span', { class: 'cp-deck-chart__tick' }, tick )
			)
		),
		h(
			'div',
			{ class: 'cp-deck-chart__plot' },
			h(
				'div',
				{ class: 'cp-deck-chart__grid', 'aria-hidden': 'true' },
				lines
			),
			cols
		),
		h(
			'div',
			{ class: 'cp-deck-chart__x', 'aria-hidden': 'true' },
			part.cols.map( ( col ) =>
				h( 'span', { class: 'cp-deck-chart__label' }, col.label )
			)
		)
	);
}

/**
 * A list of named bars; each length (1 to 100) comes worked out.
 *
 * @param {Object} part tone, rows ( name, sub, pct, value ).
 * @return {HTMLElement} ul.cp-deck-bars.
 */
function bars( part ) {
	return h(
		'ul',
		{ class: 'cp-deck-bars' },
		part.rows.map( ( row ) =>
			h(
				'li',
				{ class: 'cp-deck-barrow' },
				h(
					'span',
					{ class: 'cp-deck-barrow__name' },
					h( 'b', null, row.name ),
					row.sub ? h( 'small', null, row.sub ) : null
				),
				h(
					'span',
					{ class: 'cp-deck-track' },
					h( 'i', {
						class: [
							'cp-deck-track__fill',
							part.tone
								? 'cp-deck-track__fill--' + part.tone
								: '',
						],
						style: 'width: ' + row.pct + '%',
					} )
				),
				h( 'span', { class: 'cp-deck-barrow__val' }, row.value )
			)
		)
	);
}

/**
 * Steps with the share that carried over between them; the last is the win.
 *
 * @param {Object} part steps ( to, text, label, arrow: null for the first, '' with no share, or the share ).
 * @return {HTMLElement} div.cp-deck-flow.
 */
function flow( part ) {
	return h(
		'div',
		{ class: 'cp-deck-flow' },
		part.steps.map( ( step ) => [
			null === step.arrow
				? null
				: h(
						'div',
						{ class: 'cp-deck-flow__arrow' },
						step.arrow ? h( 'span', null, step.arrow ) : null,
						deckIcon( 'chevron' )
					),
			h(
				'div',
				{
					class: [
						'cp-deck-flow__step',
						step.win ? 'cp-deck-flow__step--win' : '',
					],
				},
				h( 'b', { 'data-count': step.to }, step.text ),
				h( 'span', null, step.label )
			),
		] )
	);
}

/**
 * Report cards: a title, a line, a picker (a month, a quarter, a year) and its downloads, which stay links to the
 * report handler.
 *
 * @param {Object} part cards ( title, desc, pick ( label, param, options ) or null, links ( id, label, url, icon ) ).
 * @return {HTMLElement} div.cp-deck-reports.
 */
function reports( part ) {
	return h(
		'div',
		{ class: 'cp-deck-reports' },
		part.cards.map( ( card ) =>
			h(
				'div',
				{ class: 'cp-deck-report' },
				h( 'h3', { class: 'cp-deck-report__title' }, card.title ),
				h( 'p', { class: 'cp-deck-report__desc' }, card.desc ),
				card.pick
					? h(
							'select',
							{
								class: 'cp-deck-report__pick',
								'aria-label': card.pick.label,
								'data-deck-pick': card.links
									.map( ( link ) => link.id )
									.join( ' ' ),
								'data-deck-param': card.pick.param,
							},
							card.pick.options.map( ( option ) =>
								h(
									'option',
									{
										value: option.value,
										selected: option.selected
											? 'selected'
											: null,
									},
									option.label
								)
							)
						)
					: null,
				h(
					'div',
					{ class: 'cp-deck-report__actions' },
					card.links.map( ( link, i ) =>
						h(
							'a',
							{
								id: link.id,
								class: [
									'cp-deck-download',
									i > 0 ? 'cp-deck-download--quiet' : '',
								],
								href: link.url,
							},
							deckIcon( link.icon ),
							link.label
						)
					)
				)
			)
		)
	);
}

/**
 * Draws parts in order (a part of a type this kit does not know is left out, as the PHP renderer leaves it out).
 *
 * @param {Object[]} parts From the deck answer.
 * @return {Element[]} The elements.
 */
export function deckParts( parts ) {
	return parts
		.filter( ( part ) => DRAW[ part.type ] )
		.map( ( part ) => DRAW[ part.type ]( part ) );
}
