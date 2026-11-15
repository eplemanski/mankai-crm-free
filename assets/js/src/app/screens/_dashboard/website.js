/**
 * The Website card (mankai_portal_analytics_render_overview_card(), website-analytics/overview-card.php): Koko
 * Analytics' last 7 days, or the card that offers Koko, or nothing once that card was hidden.
 */
import { h } from '../../shell/dom.js';
import { cardHead, cardLink } from './card.js';
import { ovIcon } from './icons.js';

/**
 * The numbers: visitors and their change, the spark, the booking page's funnel, where visitors came from.
 *
 * @param {Object}   numbers The card's numbers.
 * @param {Function} t       The screen's words.
 * @return {Array} The body's parts.
 */
function numbersBody( numbers, t ) {
	const funnel = [];
	numbers.funnel.forEach( ( step, i ) => {
		funnel.push( h( 'b', null, step.count ), ' ' + step.word );
		if ( i < numbers.funnel.length - 1 ) {
			funnel.push( ovIcon( 'chevr' ) );
		}
	} );
	return [
		h(
			'div',
			{ class: 'cp-ov-web__top' },
			h(
				'div',
				null,
				h(
					'div',
					{ class: 'cp-ov-web__big' },
					numbers.visitors,
					numbers.change
						? [
								' ',
								h(
									'span',
									{
										class:
											'cp-ov-pill cp-ov-pill--' +
											numbers.change.tone,
									},
									numbers.change.text
								),
							]
						: null
				),
				h( 'div', { class: 'cp-ov-web__sub' }, numbers.sub )
			),
			h(
				'div',
				{ class: 'cp-ov-spark', 'aria-hidden': 'true' },
				numbers.spark.map( ( day ) =>
					h( 'i', {
						class: [ 'cp-ov-spark__bar', day.now ? 'is-now' : '' ],
						style: 'height: ' + day.pct + '%',
					} )
				)
			)
		),
		h(
			'div',
			{ class: 'cp-ov-panel cp-ov-funnel' },
			h( 'span', { class: 'cp-ov-funnel__label' }, t( 'booking_page' ) ),
			h( 'div', { class: 'cp-ov-funnel__row' }, funnel )
		),
		numbers.sources.length
			? [
					h( 'span', { class: 'cp-ov-sublabel' }, t( 'sources' ) ),
					h(
						'ul',
						{ class: 'cp-ov-sources' },
						numbers.sources.map( ( source ) =>
							h(
								'li',
								{ class: 'cp-ov-source' },
								h(
									'span',
									{ class: 'cp-ov-source__name' },
									source.label
								),
								h(
									'span',
									{ class: 'cp-ov-track' },
									h( 'i', {
										class: 'cp-ov-track__fill',
										style: 'width: ' + source.width + '%',
									} )
								),
								h(
									'span',
									{ class: 'cp-ov-source__val' },
									source.value
								)
							)
						)
					),
				]
			: null,
	];
}

/**
 * The card that offers Koko Analytics.
 *
 * @param {Object}   install The install card's parts.
 * @param {Function} t       The screen's words.
 * @return {HTMLElement} `section.cp-ov-card`.
 */
function installCard( install, t ) {
	return h(
		'section',
		{ class: 'cp-ov-card' },
		cardHead( {
			icon: 'globe',
			tone: 'slate',
			title: t( 'website' ),
			desc: t( 'install_desc' ),
			aside: [
				h(
					'a',
					{ class: 'cp-ov-link', href: install.hide_url },
					t( 'hide' )
				),
			],
		} ),
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			h(
				'div',
				{ class: 'cp-ov-install' },
				h( 'p', { class: 'cp-ov-install__lead' }, install.lead ),
				install.benefits.length
					? h(
							'ul',
							{ class: 'cp-ov-panel cp-ov-install__list' },
							install.benefits.map( ( benefit ) =>
								h(
									'li',
									null,
									h(
										'span',
										{
											class: 'cp-ov-icon cp-ov-icon--xs cp-ov-icon--green',
										},
										ovIcon( 'check', 3 )
									),
									benefit
								)
							)
						)
					: null,
				h(
					'div',
					{ class: 'cp-ov-install__actions' },
					h(
						'a',
						{
							class: 'crm-btn crm-btn--primary',
							href: install.cta.url,
						},
						install.cta.label
					),
					install.free
						? h(
								'span',
								{ class: 'cp-ov-install__note' },
								install.free
							)
						: null
				),
				h( 'p', { class: 'cp-ov-install__note' }, install.note )
			)
		)
	);
}

/**
 * The Website card.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.website's data.
 * @return {HTMLElement|null} The card, or null when it is hidden.
 */
export function websiteCard( ctx, data ) {
	const t = ctx.t;
	if ( 'install' === data.mode ) {
		return installCard( data.install, t );
	}
	if ( 'stats' !== data.mode ) {
		return null;
	}
	let body;
	if ( 'unread' === data.body ) {
		body = h(
			'p',
			{ class: 'cp-ov-empty' },
			t( 'koko_unread' ) + ' ',
			h( 'a', { href: data.koko_url }, t( 'open_koko' ) )
		);
	} else if ( 'none' === data.body ) {
		body = h( 'p', { class: 'cp-ov-empty' }, t( 'no_visits' ) );
	} else {
		body = numbersBody( data.numbers, t );
	}
	return h(
		'section',
		{ class: 'cp-ov-card' },
		cardHead( {
			icon: 'globe',
			tone: 'blue',
			title: t( 'website' ),
			desc: t( 'website_desc' ),
			aside: [ cardLink( data.page_url, t( 'full_stats' ) ) ],
		} ),
		h( 'div', { class: 'cp-ov-card__body' }, body )
	);
}
