/**
 * What follows Activity's table: the pages when there are events, the empty state when there are none
 * (filtered: Clear filters), or the kit's error state when the list did not come.
 */
import { h } from '../../shell/dom.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { listUrl } from './state.js';

/**
 * The pages a bar shows: 1, a gap, the pages around the current one, a gap, the last
 * (mankai_ap_pagination_visible_pages()).
 *
 * @param {number} paged The current page.
 * @param {number} max   The number of pages.
 * @return {Array<number|null>} Pages, null for a gap.
 */
export function visiblePages( paged, max ) {
	if ( max <= 7 ) {
		return Array.from( { length: max }, ( x, i ) => i + 1 );
	}
	const start = Math.max( 2, paged - 1 );
	const end = Math.min( max - 1, paged + 1 );
	const pages = [ 1, start > 2 ? null : undefined ];
	for ( let i = start; i <= end; i++ ) {
		pages.push( i );
	}
	pages.push( end < max - 1 ? null : undefined, max );
	return pages.filter( ( n ) => undefined !== n );
}

/**
 * The pager's shape from the list's meta: the numbers PHP formatted, the words, and the addresses
 * (page 1 is list_url, page n is list_url + '&' + page_arg + '=' + n).
 *
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {Object} For kit pager().
 */
export function pagerShape( meta, t ) {
	const p = meta.pager;
	const url = ( n ) =>
		1 === n ? p.list_url : p.list_url + '&' + p.page_arg + '=' + n;
	const many = meta.pages > 1;
	return {
		aria_label: t( 'pagination_label' ),
		meta: t( 'showing', [
			p.from.text,
			p.to.text,
			p.total.text,
			t( 'events' ),
		] ),
		prev:
			many && meta.page > 1
				? { label: t( 'previous' ), url: url( meta.page - 1 ) }
				: null,
		next:
			many && meta.page < meta.pages
				? { label: t( 'next' ), url: url( meta.page + 1 ) }
				: null,
		pages: many
			? visiblePages( meta.page, meta.pages ).map( ( n ) =>
					null === n
						? { gap: true }
						: {
								gap: false,
								n,
								url: url( n ),
								current: n === meta.page,
							}
				)
			: [],
	};
}

/**
 * The part under the table.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again (error state).
 * @return {HTMLElement|null} The part.
 */
export function listFoot( ctx, list, onRetry ) {
	const t = ctx.t;
	if ( ! list.ok ) {
		return errorState( ctx, {
			title: t( 'load_failed' ),
			text: list.error.message,
			retry: t( 'retry' ),
			onRetry,
			extra: 'cp-act-empty',
		} );
	}
	if ( list.data.length ) {
		return list.meta.pager
			? h(
					'div',
					{ class: 'cp-act-pages' },
					pager( pagerShape( list.meta, t ) )
				)
			: null;
	}
	return emptyState(
		list.meta.filtered
			? {
					icon: 'search',
					title: t( 'empty_filtered_title' ),
					text: t( 'empty_filtered_text' ),
					cta: {
						url: listUrl( ctx.base, {} ),
						label: t( 'clear_filters' ),
					},
					extra: 'cp-act-empty',
				}
			: {
					icon: 'list-view',
					title: t( 'empty_title' ),
					text: t( 'empty_text' ),
					cta: null,
					extra: 'cp-act-empty',
				}
	);
}
