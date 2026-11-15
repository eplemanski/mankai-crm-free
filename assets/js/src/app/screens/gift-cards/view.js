/**
 * The Gift cards page (renderer.php, mankai_portal_admin_gift_cards_page()): the hub bar (search, title, New gift
 * card), the frame, the records surface (the table, then its pages or the empty state with its picture) and the two
 * dialogs after it, laid out by the kit's list view.
 */
import { h } from '../../shell/dom.js';
import { routeAddress } from '../../shell/address.js';
import { hubBar } from '../../kit/hub-bar.js';
import { barNewItem } from '../../kit/bar-new.js';
import { searchForm, syncSearch } from '../../kit/search.js';
import { listView } from '../../kit/list-view.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { headRow, cardRow } from './rows.js';

/**
 * The view's other filters, as the search form's hidden fields
 * (mankai_portal_admin_gift_cards_echo_filter_carry_fields(): in its order, empty ones left out; Unbound is '0').
 *
 * @param {Object} f The filters in force (meta.filters).
 * @return {Object} name => value.
 */
function carried( f ) {
	const carry = {};
	[
		[ 'cp_gc_status', f.status ],
		[ 'cp_gc_bound', f.bound ],
	].forEach( ( [ name, value ] ) => {
		if ( '' !== value ) {
			carry[ name ] = value;
		}
	} );
	return carry;
}

/**
 * The hub bar: the search, the title and New gift card.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   meta The list's meta.
 * @param {Function} mark ( action, control ) => control.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function cardsBar( ctx, meta, mark ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'gift-cards',
		context: 'gift-cards',
		prefix: 'gc',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: routeAddress( ctx.base, 'gift-cards' ),
			carry: carried( meta.filters ),
			name: 'cp_gc_search',
			value: meta.filters.search,
			prefix: 'gc',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
		} ),
		actions: meta.may.add
			? [
					mark(
						'new',
						barNewItem( {
							extra: 'cp-gc-new-gift-card',
							long: t( 'new_long' ),
							short: t( 'new_short' ),
						} )
					),
				]
			: [],
	} );
}

/**
 * The part under the table: the pages, the empty state, or the error state.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement|null} The part.
 */
function foot( ctx, list, onRetry ) {
	const t = ctx.t;
	const extra = 'cp-gc-empty cp-gc-records-empty';
	if ( ! list.ok ) {
		return errorState( ctx, {
			title: t( 'load_failed' ),
			text: list.error.message,
			retry: t( 'retry' ),
			onRetry,
			extra,
		} );
	}
	if ( list.data.length ) {
		return list.meta.pager
			? h( 'div', null, pager( list.meta.pager ) )
			: null;
	}
	const filtered = list.meta.filtered;
	return emptyState( {
		icon: filtered ? 'search' : 'tickets-alt',
		art: list.meta.art,
		title: t( filtered ? 'empty_filtered_title' : 'empty_title' ),
		text: t( filtered ? 'empty_filtered_text' : 'empty_text' ),
		cta: filtered
			? { url: list.meta.base, label: t( 'clear_filters' ) }
			: null,
		extra,
	} );
}

/**
 * Makes the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} jobs { mark( row ) => ( action, control ) => control, dialogs() => overlays, retry() }.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, jobs ) {
	return listView( ctx, {
		frame: () => ( {
			classes:
				'admin-page-layout cp-admin-wrap cp-gc-page cp-ap-list-page cp-gift-cards-list-page cp-gift-cards-rail-page cp-gift-cards-list-page--fullbleed cp-gift-cards-list-page--portal-shell',
			head: 'cp-gc-page-head cp-gc-page-head--portal-shell',
			title: ctx.t( 'title' ),
		} ),
		surface: 'cp-gc-records-surface',
		wrap: [
			'cp-gc-table-wrap cp-gc-records-table-wrap',
			'cp-gc-list-body',
		],
		table: {
			classes:
				'cp-ap-card-table cp-ap-card-table--gift-cards cp-gc-table cp-gc-card-table',
			id: 'cp-gc-cards-table',
			tbody: 'cp-gc-tbody',
		},
		bar: ( meta ) => cardsBar( ctx, meta, jobs.mark( null ) ),
		syncBar: ( bar, meta ) =>
			syncSearch( bar, carried( meta.filters ), meta.filters.search ),
		headKey: ( meta ) => meta.columns,
		head: ( meta ) => headRow( ctx.t, meta ),
		row: ( row ) => cardRow( row, ctx.t, jobs.mark( row ) ),
		footKey: ( list ) =>
			list.ok
				? [
						list.data.length > 0,
						list.meta.pager,
						list.meta.filtered,
						list.meta.art,
					]
				: list.error,
		foot: ( list ) => foot( ctx, list, jobs.retry ),
		kept: () => jobs.dialogs(),
	} );
}
