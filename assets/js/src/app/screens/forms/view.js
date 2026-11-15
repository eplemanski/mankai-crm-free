/**
 * The Forms hub's page: the bar with its search, the page head, and the records surface holding the cards (or
 * the empty state of a studio with no session types, or the kit's error state). The bar and the surface are
 * made once; the cards in the surface are drawn again when the list is.
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { releaseFrame } from '../../kit/frame.js';
import { listPage } from '../../kit/list-page.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { keyOf } from '../../kit/list-screen.js';
import { formCard, inactiveGroup } from './cards.js';
import { bindSearch } from './find.js';

/**
 * The hub's bar: the search on the left, the title in the middle, nothing on the right.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function forBar( ctx ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'forms',
		context: 'forms-list',
		prefix: 'fb',
		title: t( 'title' ),
		headingWrap: 'cp-fb-shell-heading-row',
		search: searchForm( ctx, {
			action: '#',
			name: '',
			value: '',
			prefix: 'fb',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
			// Filtered in the browser by the page's own script: no name, nothing posted.
			formClass:
				'cp-admin-filter-search cp-ap-list-search-form cp-fb-hub-search cp-fb-hub-bar-search',
			inputId: 'cp-fb-hub-search',
			inputClass: 'cp-admin-filter-search__input cp-fb-hub-search__input',
			autocomplete: 'off',
			formAutocomplete: 'off',
		} ),
		actions: [],
	} );
}

/**
 * The studio has no session types: where to make some.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The empty state.
 */
function noTypes( ctx, meta ) {
	const state = emptyState( {
		icon: 'camera',
		title: ctx.t( 'empty_title' ),
		text: ctx.t( 'empty_text' ),
		extra: 'crm-empty--fb-hub cp-fb-records-empty',
		cta: null,
	} );
	state.append(
		h(
			'a',
			{
				href: meta.empty.url,
				class: 'crm-btn crm-btn--primary crm-empty__cta',
			},
			ctx.t( 'empty_cta' )
		)
	);
	return state;
}

/**
 * The cards, the group of inactive types, and the state the search shows when nothing matches.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   list The list answer.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement[]} What the surface holds.
 */
function cards( ctx, list, mark ) {
	const t = ctx.t;
	const made = list.data.map( ( card ) => formCard( card, t, mark ) );
	const shown = made.filter( ( el, i ) => ! list.data[ i ].group );
	const folded = made.filter( ( el, i ) => list.data[ i ].group );
	const grid = h(
		'div',
		{ class: 'cp-fb-cards', id: 'cp-fb-hub-list' },
		shown
	);
	if ( folded.length ) {
		grid.append( inactiveGroup( list.meta.inactive.text, t, folded ) );
	}
	const none = h(
		'div',
		{
			class: 'cp-fb-hub-empty-search crm-empty crm-empty--ap-list crm-empty--fb-hub-search',
			id: 'cp-fb-hub-empty-search',
			hidden: true,
			role: 'status',
		},
		h( 'p', { class: 'crm-empty__title' }, t( 'no_match_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, t( 'no_match_text' ) ),
		h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--secondary crm-empty__cta',
				id: 'cp-fb-hub-clear-search',
			},
			t( 'clear_search' )
		)
	);
	return [ grid, none ];
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} mark    ( action, control ) => control: notes what a control does.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, mark, onRetry ) {
	const surface = h( 'div', { class: 'cp-fb-records-surface' } );
	let bar = [];
	let page = null;
	let sync = null;
	let key = null;

	return {
		draw( list ) {
			const t = ctx.t;
			if ( ! page ) {
				page = listPage( ctx.root, {
					classes:
						'admin-page-layout cp-admin-wrap cp-ap-list-page cp-fb-hub-page cp-forms-list-page cp-forms-rail-page cp-forms-list-page--fullbleed cp-fb-hub-page--portal-shell cp-forms-list-page--portal-shell',
					head: 'crm-page-head--stack cp-ap-list-page-head cp-fb-hub-head--portal-shell',
					title: t( 'title' ),
					subtitle: t( 'description' ),
				} );
				page.append( surface );
				bar = setCommandBar( ctx.root, forBar( ctx ) );
				sync = bindSearch(
					ctx,
					surface,
					bar[ 1 ].querySelector( 'form[role="search"]' )
				);
			}
			const next = keyOf( [
				list.ok,
				list.ok ? list.meta.version : list.error,
			] );
			if ( next === key ) {
				return;
			}
			key = next;
			if ( ! list.ok ) {
				surface.replaceChildren(
					errorState( ctx, {
						title: t( 'load_failed' ),
						text: list.error.message,
						retry: t( 'retry' ),
						onRetry,
						extra: 'cp-fb-records-empty',
					} )
				);
			} else if ( list.meta.empty ) {
				surface.replaceChildren( noTypes( ctx, list.meta ) );
			} else {
				surface.replaceChildren( ...cards( ctx, list, mark ) );
				sync();
			}
		},
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( page ) {
				releaseFrame( page );
				page.remove();
			}
		},
	};
}
