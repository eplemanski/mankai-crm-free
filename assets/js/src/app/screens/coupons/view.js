/**
 * The Coupons page (renderer.php, mankai_portal_admin_coupons_page()): the hub bar (search, title, New coupon), the
 * frame, the records surface (the table, then its pages or the empty state) and the dialog after it, laid out by the
 * kit's list view.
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
import { headRow, couponRow } from './rows.js';

/**
 * The view's other filters, as the search form's hidden fields (mankai_portal_admin_coupons_echo_filter_carry_fields():
 * in its order, empty ones left out).
 *
 * @param {Object} f The filters in force (meta.filters).
 * @return {Object} name => value.
 */
function carried( f ) {
	const carry = {};
	[
		[ 'cp_cpn_status', f.status ],
		[ 'cp_cpn_applies', f.applies ],
	].forEach( ( [ name, value ] ) => {
		if ( '' !== value ) {
			carry[ name ] = value;
		}
	} );
	return carry;
}

/**
 * The hub bar: the search, the title and New coupon.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   meta The list's meta.
 * @param {Function} mark ( action, control ) => control.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function couponsBar( ctx, meta, mark ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'coupons',
		context: 'coupons',
		prefix: 'cpn',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: routeAddress( ctx.base, 'coupons' ),
			carry: carried( meta.filters ),
			name: 'cp_cpn_search',
			value: meta.filters.search,
			prefix: 'cpn',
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
							extra: 'cp-cpn-new-coupon',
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
	const extra = 'cp-cpn-empty cp-cpn-records-empty';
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
 * @param {Object} jobs { mark( row ) => ( action, control ) => control, dialog( meta ) => overlay, retry() }.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, jobs ) {
	return listView( ctx, {
		frame: () => ( {
			classes:
				'admin-page-layout cp-admin-wrap cp-cpn-page cp-ap-list-page cp-coupons-list-page cp-coupons-rail-page cp-coupons-list-page--fullbleed cp-coupons-list-page--portal-shell',
			head: 'cp-cpn-page-head cp-cpn-page-head--portal-shell',
			title: ctx.t( 'title' ),
		} ),
		surface: 'cp-cpn-records-surface',
		wrap: [
			'cp-cpn-table-wrap cp-cpn-records-table-wrap',
			'cp-cpn-list-body',
		],
		table: {
			classes:
				'cp-ap-card-table cp-ap-card-table--coupons cp-cpn-table cp-cpn-card-table',
			id: 'cp-cpn-coupons-table',
			tbody: 'cp-cpn-tbody',
		},
		bar: ( meta ) => couponsBar( ctx, meta, jobs.mark( null ) ),
		syncBar: ( bar, meta ) =>
			syncSearch( bar, carried( meta.filters ), meta.filters.search ),
		headKey: ( meta ) => [ meta.columns, meta.show_applies ],
		head: ( meta ) => headRow( ctx.t, meta ),
		row: ( row, meta ) =>
			couponRow( row, ctx.t, meta.show_applies, jobs.mark( row ) ),
		footKey: ( list ) =>
			list.ok
				? [ list.data.length > 0, list.meta.pager, list.meta.filtered ]
				: list.error,
		foot: ( list ) => foot( ctx, list, jobs.retry ),
		kept: ( meta ) => [ jobs.dialog( meta ) ],
	} );
}
