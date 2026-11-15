/**
 * The card lists kind of the website lists (blog posts, portfolio, session groups;
 * mankai_website_render_post_type_card_grid(), card-grid-sections.php and card-list.php): the hub bar, the builder
 * banner when the site shows one, the page, the status tabs above the grid with the select bar, the cards, and the
 * empty and no-match states. Tabs switch in place and write the address; Select deletes through the resource
 * (`trash`), and the list redraws in place with Undo offered.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, contentWrap, releaseFrame } from '../../kit/frame.js';
import { listTabs } from '../../kit/list-tabs.js';
import { listSelect, listSelectBar } from '../../kit/list-select.js';
import { cardsBar, updateCardsBar } from './cards-bar.js';
import { card } from './card.js';
import { cardsEmpty, builderBanner, tellTrashed } from './cards-parts.js';
import { keyOf } from './state.js';

/**
 * The list's body: tabs, the empty line, the select bar and the grid.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   list  The answer.
 * @param {Object}   parts The view's parts (grid and select are set here).
 * @param {Function} onTab ( key ) => void.
 * @return {HTMLElement} `div.mk-theme-cpt-list-body`.
 */
function listBody( ctx, list, parts, onTab ) {
	const m = list.meta;
	const grid = 'cp-' + m.id_base + '-grid';
	parts.grid = h(
		'div',
		{ class: 'mk-theme-cpt-grid', id: grid },
		list.data.map( ( row ) => card( row, m.tabs.args.active, ctx ) )
	);
	parts.select = listSelectBar( {
		id: 'cp-' + m.id_base + '-select-bar',
		label: ctx.t( 'selection' ),
		data: m.select.data,
		words: {
			all: ctx.t( 'select_all' ),
			none: ctx.t( 'select_none' ),
			verb: m.select.data.verb,
		},
	} );
	return h(
		'div',
		{ class: 'mk-theme-cpt-list-body' },
		listTabs(
			m.tabs.tabs,
			m.tabs.counts,
			Object.assign( {}, m.tabs.args, { ctx, onSelect: onTab } )
		),
		h(
			'p',
			{
				class: 'cp-list-tabs__empty',
				id: grid + '-empty',
				hidden: m.tabs.shown > 0,
			},
			m.tabs.empty
		),
		parts.select,
		parts.grid
	);
}

/**
 * Select mode on the grid: Delete sends the picked ids to the resource.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   m      The list's meta.
 * @param {Object}   parts  The view's parts.
 * @param {Element}  toggle The bar's Select button.
 * @param {Function} write  ( op, args, control ) => Promise.
 * @return {Object} The picker (listSelect()).
 */
function bindSelect( ctx, m, parts, toggle, write ) {
	const d = m.select.data;
	return listSelect( ctx, {
		toggle,
		bar: parts.select,
		list: parts.grid,
		words: {
			all: ctx.t( 'select_all' ),
			clear: ctx.t( 'select_clear' ),
			none: ctx.t( 'select_none' ),
			verb: d.verb,
			working: ctx.t( 'working' ),
			selected: ( n ) => ctx.tn( n, 'selected', [ n ] ),
			// A delete that can be taken back asks nothing first (the toast offers Undo).
			ask: ( n ) =>
				d.undo
					? null
					: {
							title: ( 1 === n ? d.one : d.many ).replace(
								'%d',
								String( n )
							),
							message: d.note,
							confirmLabel: d.verb,
							danger: true,
						},
		},
		onDelete: ( ids, button ) =>
			write( 'trash', { ids }, button ).then(
				( refused ) => null === refused
			),
	} );
}

/**
 * Makes the card lists view.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Function} mark  ( action, control, row ) => control (every card control is a link: unused).
 * @param {Function} write ( op, args, control ) => Promise: one write (index.js).
 * @param {Object}   hooks { onTab( key ) }: the address after a tab change (index.js).
 * @return {Object} { draw( list ), remove(), page, act() }.
 */
export function createCards( ctx, mark, write, hooks ) {
	const parts = { page: null, bar: [], banner: null, main: null };
	let key = null;
	let picker = null;

	const frame = ( m ) => {
		parts.page = pageFrame( ctx.root, {
			classes: m.wrap_classes,
			title: ctx.t( 'title' ),
			description: ctx.t( 'description' ),
		} );
		parts.main = h( 'div', { class: 'mk-portal-page-layout__main' } );
		parts.page.append(
			h(
				'div',
				{
					class: 'mk-portal-page-layout mk-portal-page-layout--no-aside',
				},
				parts.main
			)
		);
		if ( m.banner ) {
			parts.banner = builderBanner( m.banner );
			contentWrap( ctx.root ).insertBefore( parts.banner, parts.page );
		}
	};

	return {
		get page() {
			return parts.page;
		},
		act() {},
		draw( list ) {
			const m = list.meta;
			if ( ! parts.page ) {
				frame( m );
			}
			if ( keyOf( [ list.data, m ] ) === key ) {
				return;
			}
			key = keyOf( [ list.data, m ] );
			if ( picker ) {
				picker.stop();
			}
			if ( ! parts.bar.length ) {
				const made = cardsBar( ctx, m );
				parts.bar = setCommandBar( ctx.root, made.parts );
				parts.toggle = made.toggle;
			} else {
				updateCardsBar( ctx, parts.bar[ 1 ], m );
			}
			parts.grid = null;
			replaceKids(
				parts.main,
				list.data.length
					? listBody( ctx, list, parts, hooks.onTab )
					: cardsEmpty( ctx, m )
			);
			picker = parts.grid
				? bindSelect( ctx, m, parts, parts.toggle, write )
				: null;
			tellTrashed( m.trashed );
		},
		showError( el ) {
			// The error state takes the list's place (the bar stays, to search again); the next answer redraws it.
			key = null;
			if ( picker ) {
				picker.stop();
				picker = null;
			}
			parts.grid = null;
			replaceKids( parts.main, el );
		},
		remove() {
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.banner ) {
				parts.banner.remove();
			}
			if ( parts.page ) {
				releaseFrame( parts.page );
				parts.page.remove();
			}
		},
	};
}
