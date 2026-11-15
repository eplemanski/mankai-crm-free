/**
 * The Testimonials kind of the website lists (mankai_website_render_testimonials_page(), card-grid-sections.php):
 * the hub bar, the page head, the pending-review banner, the records table with select mode and column filters (or
 * the empty and no-match states), and the side panel (testimonials-panel.js). Select deletes through the resource
 * (`trash`) and the list redraws in place; saving in the panel (`save`) does the same where the PHP page reloads.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { adoptNotices } from '../../shell/notices.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { listSelect } from '../../kit/list-select.js';
import { cardsEmpty, tellTrashed } from './cards-parts.js';
import { testimonialsBar, updateTestimonialsBar } from './testimonials-bar.js';
import { testimonialsSurface } from './testimonials-table.js';
import { testimonialsPanel } from './testimonials-panel.js';
import { keyOf } from './state.js';

/**
 * The page and its head (card-list.php, mankai_website_cpt_list_echo_head(): the testimonials' own head, whose
 * title and line only screen readers get).
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} m   The list's meta.
 * @return {Object} { page, main }.
 */
function frame( ctx, m ) {
	const title = h(
		'h1',
		{ class: 'crm-page-head__title screen-reader-text' },
		ctx.t( 'title' )
	);
	const main = h( 'div', { class: 'mk-portal-page-layout__main' } );
	const page = h(
		'div',
		{ class: 'wrap ' + m.wrap_classes },
		h(
			'div',
			{
				class: 'crm-page-head cp-ap-list-page-head cp-testimonials-list-head--portal-shell',
			},
			h(
				'div',
				{ class: 'cp-ap-list-title-line' },
				h(
					'div',
					{ class: 'cp-ap-list-title-stack' },
					title,
					h(
						'p',
						{ class: 'crm-page-head__subtitle screen-reader-text' },
						ctx.t( 'description' )
					)
				)
			)
		),
		h(
			'div',
			{
				class: 'mk-portal-page-layout mk-portal-page-layout--no-aside',
			},
			main
		)
	);
	contentWrap( ctx.root ).append( page );
	adoptNotices( title );
	return { page, main };
}

/**
 * The pending-review banner (testimonial-pending-banner.php).
 *
 * @param {Object|null} b { count, text, link_label, link_url }.
 * @return {HTMLElement|null} `div.mk-tm-pending-banner`.
 */
function pendingBanner( b ) {
	if ( ! b ) {
		return null;
	}
	return h(
		'div',
		{ class: 'mk-tm-pending-banner', role: 'status' },
		h(
			'span',
			{ class: 'mk-tm-pending-banner__count' },
			String( b.count )
		),
		h( 'span', null, b.text ),
		b.link_url ? ' ' : null,
		b.link_url
			? h(
					'a',
					{ class: 'mk-tm-pending-banner__link', href: b.link_url },
					b.link_label
				)
			: null
	);
}

/**
 * No rows: "No matching items" with Clear filters when a search or filter is on, else the empty state with its
 * New testimonial button (which opens the side panel).
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} m   The list's meta.
 * @return {HTMLElement} The state.
 */
function emptyState( ctx, m ) {
	if ( m.filters.active ) {
		return cardsEmpty( ctx, m );
	}
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		h( 'span', {
			class: 'dashicons dashicons-format-quote crm-empty__icon-dash',
			'aria-hidden': 'true',
		} ),
		h( 'p', { class: 'crm-empty__title' }, ctx.t( 'empty_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, ctx.t( 'empty_text' ) ),
		h(
			'span',
			{ class: 'mk-theme-cpt-empty-actions' },
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--primary crm-empty__cta mk-tm-panel-open',
					'data-mk-tm-id': '0',
				},
				m.add.label
			)
		)
	);
}

/**
 * Select mode on the table: Delete sends the picked ids to the resource.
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
		list: parts.table,
		words: {
			all: ctx.t( 'select_all' ),
			clear: ctx.t( 'select_clear' ),
			none: ctx.t( 'select_none' ),
			verb: d.verb,
			working: ctx.t( 'working' ),
			selected: ( n ) => ctx.tn( n, 'selected', [ n ] ),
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
 * The panel the address asks for (`mk_panel`: a testimonial's id, or `new`), then the address without it, as the
 * PHP page's script does once it has loaded.
 *
 * @param {Object} hooks { params(), forget( names ) }.
 * @param {Object} panel The side panel.
 */
function openFromAddress( hooks, panel ) {
	const raw = String( hooks.params().mk_panel || '' );
	let key = /^[1-9]\d*$/.test( raw ) ? raw : '';
	if ( 'new' === raw ) {
		key = '0';
	}
	if ( '' !== key ) {
		panel.open( key );
		hooks.forget( [ 'mk_panel', 'mk_saved' ] );
	}
}

/**
 * Makes the Testimonials view.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Function} mark  Unused: every control here is a button the panel or the kit handles.
 * @param {Function} write ( op, args, control ) => Promise: one write (index.js).
 * @param {Object}   hooks { params(), forget( names ) }: the address (index.js).
 * @return {Object} { draw( list ), remove(), page, act() }.
 */
export function createTestimonials( ctx, mark, write, hooks ) {
	const parts = { page: null, bar: [], banner: null, main: null };
	let key = null;
	let picker = null;
	let panel = null;

	return {
		get page() {
			return parts.page;
		},
		act() {},
		draw( list ) {
			const m = list.meta;
			if ( ! parts.page ) {
				const made = frame( ctx, m );
				parts.page = made.page;
				parts.main = made.main;
				panel = testimonialsPanel(
					ctx,
					parts.page,
					m,
					write,
					hooks.params
				);
				openFromAddress( hooks, panel );
			}
			if ( keyOf( [ list.data, m ] ) === key ) {
				return;
			}
			key = keyOf( [ list.data, m ] );
			if ( picker ) {
				picker.stop();
			}
			if ( ! parts.bar.length ) {
				const made = testimonialsBar( ctx, m );
				parts.bar = setCommandBar( ctx.root, made.parts );
				parts.toggle = made.toggle;
			} else {
				updateTestimonialsBar( parts.bar[ 1 ], m );
			}
			parts.table = null;
			replaceKids(
				parts.main,
				pendingBanner( m.banner ),
				list.data.length
					? testimonialsSurface( ctx, list, parts )
					: emptyState( ctx, m )
			);
			picker = parts.table
				? bindSelect( ctx, m, parts, parts.toggle, write )
				: null;
			tellTrashed( m.trashed );
		},
		showError( el ) {
			// The error state takes the table's place (the bar stays, to search again); the next answer redraws it.
			key = null;
			if ( picker ) {
				picker.stop();
				picker = null;
			}
			parts.table = null;
			replaceKids( parts.main, el );
		},
		remove() {
			if ( panel ) {
				panel.remove();
			}
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.page ) {
				releaseFrame( parts.page );
				parts.page.remove();
			}
		},
	};
}
