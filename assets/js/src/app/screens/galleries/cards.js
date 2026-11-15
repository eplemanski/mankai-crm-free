/**
 * Client Galleries: the stage tabs and the card grid (list-view.php, mankai_portal_galleries_list_echo_grid() and
 * mankai_portal_galleries_list_echo_card()). Every card is drawn, those outside the chosen stage hidden, so the tabs
 * switch in place (kit/list-tabs.js); Select picks cards (kit/list-select.js). A card's picture is exactly the address,
 * srcset and sizes PHP made (a private-media address it signs): the browser builds none, and loads it lazily as the PHP
 * card does.
 */
import { h } from '../../shell/dom.js';
import { listTabs, listTabsItemAttrs } from '../../kit/list-tabs.js';
import {
	listSelectItemAttrs,
	listSelectCheck,
	listSelectBar,
} from '../../kit/list-select.js';

/**
 * A card's cover: the picture with its stage pill, or the "no cover" placeholder.
 *
 * @param {Object}   card The card (galleries resource).
 * @param {Function} t    Words.
 * @return {HTMLElement} `div.cp-gal-card__cover-wrap`.
 */
function cover( card, t ) {
	const pic = card.cover
		? h( 'img', {
				class: 'cp-gal-card__cover',
				src: card.cover.src,
				srcset: card.cover.srcset || null,
				sizes: card.cover.sizes || null,
				alt: '',
				loading: 'lazy',
				decoding: 'async',
			} )
		: h(
				'div',
				{ class: 'cp-gal-card__cover--placeholder' },
				h( 'span', null, t( 'no_cover' ) )
			);
	return h(
		'div',
		{ class: 'cp-gal-card__cover-wrap' },
		pic,
		card.pill
			? h(
					'span',
					{
						class: [
							'cp-admin-status cp-admin-status--' +
								card.pill.tone,
							'cp-gal-card__stage-pill',
						],
						title: card.pill.title || null,
					},
					card.pill.text
				)
			: null
	);
}

/**
 * The status pill (mankai_portal_gallery_status_badge()).
 *
 * @param {Object} status { slug, variant, solid, label }.
 * @return {HTMLElement} The pill.
 */
function statusPill( status ) {
	return h(
		'span',
		{
			class: [
				'cp-admin-status cp-admin-status--' + status.slug,
				'cp-admin-status--' + status.variant,
				status.solid ? 'cp-admin-status--solid' : '',
			],
			role: 'status',
		},
		status.label
	);
}

/**
 * The session type: its colour dot (grey without a colour) and its name.
 *
 * @param {Object} type { label, color }.
 * @return {HTMLElement} `div.cp-gal-card__type`.
 */
function typeLine( type ) {
	let dot = null;
	if ( type.color ) {
		dot = h( 'span', {
			class: 'cp-gal-card__type-dot',
			style: 'background:' + type.color,
			'aria-hidden': 'true',
		} );
	} else if ( type.label ) {
		dot = h( 'span', {
			class: 'cp-gal-card__type-dot cp-gal-card__type-dot--muted',
			'aria-hidden': 'true',
		} );
	}
	return h(
		'div',
		{ class: 'cp-gal-card__type' },
		dot,
		type.label
			? h( 'span', { class: 'cp-gal-card__type-label' }, type.label )
			: null
	);
}

/**
 * One card in its item.
 *
 * @param {Object}   card   The card.
 * @param {string}   active The chosen stage ('' for all).
 * @param {Function} t      Words.
 * @return {HTMLElement} `div.cp-gal-card-item`.
 */
export function cardItem( card, active, t ) {
	return h(
		'div',
		Object.assign(
			{ class: 'cp-gal-card-item' },
			listTabsItemAttrs( card.tab, active ),
			listSelectItemAttrs( card.id )
		),
		listSelectCheck( card.check, true ),
		h(
			'a',
			{ class: 'cp-gal-card', href: card.url, 'aria-label': card.label },
			cover( card, t ),
			h(
				'div',
				{ class: 'cp-gal-card__body' },
				h(
					'div',
					{ class: 'cp-gal-card__topline' },
					h( 'h3', { class: 'cp-gal-card__title' }, card.name ),
					h(
						'span',
						{ class: 'cp-gal-card__status' },
						statusPill( card.status )
					)
				),
				h(
					'div',
					{ class: 'cp-gal-card__subline' },
					typeLine( card.type ),
					h( 'span', { class: 'cp-gal-card__photos' }, card.photos )
				),
				card.badges.map( ( badge ) =>
					h(
						'div',
						{ class: 'cp-gal-card__subline' },
						h(
							'span',
							{
								class:
									'cp-admin-status cp-admin-status--' +
									badge.tone +
									' cp-admin-status--sm',
							},
							badge.text
						)
					)
				)
			)
		)
	);
}

/**
 * The stage tabs, the "nothing at this stage" line, the grid and Select's bar.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {Object}   list     The list answer.
 * @param {Function} onSelect ( key ) => void: a tab was chosen.
 * @return {Object} { nodes, grid, bar }.
 */
export function grid( ctx, list, onSelect ) {
	const t = ctx.t;
	const meta = list.meta;
	const active = meta.filters.stage;
	const tabs = meta.tabs;
	const shown = list.data.filter(
		( card ) => '' === active || card.tab === active
	).length;
	const cards = h(
		'div',
		{ class: 'cp-gal-grid', id: 'cp-gal-grid-view' },
		list.data.map( ( card ) => cardItem( card, active, t ) )
	);
	const bar = listSelectBar( {
		id: 'cp-gal-select-bar',
		label: t( 'selection' ),
		data: meta.select,
		words: {
			all: t( 'select_all' ),
			none: t( 'select_items' ),
			verb: meta.select.verb,
		},
	} );
	const nodes = [
		listTabs( tabs.groups, tabs.counts, {
			param: 'cp_gal_stage',
			active,
			urls: tabs.urls,
			target: 'cp-gal-grid-view',
			empty: 'cp-gal-grid-empty',
			label: tabs.label,
			all_label: tabs.all,
			ctx,
			onSelect,
		} ),
		h(
			'p',
			{
				class: 'cp-list-tabs__empty',
				id: 'cp-gal-grid-empty',
				hidden: shown > 0,
			},
			t( 'stage_empty' )
		),
		cards,
		bar,
	];
	return { nodes, grid: cards, bar };
}
