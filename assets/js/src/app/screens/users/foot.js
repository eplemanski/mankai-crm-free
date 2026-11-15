/**
 * What the Clients list shows besides its rows: the pages under the table (list-filters.php,
 * mankai_admin_portal_clients_hub_echo_pages(): shown even for one page), the empty state when nobody is
 * listed (mankai_admin_portal_clients_hub_echo_empty(): no table at all, and no icon), or the kit's error
 * state when the list did not come.
 */
import { h } from '../../shell/dom.js';
import { pager } from '../../kit/pager.js';
import { errorState } from '../../kit/error-state.js';

/**
 * The pages a bar shows: up to 7 all, else 1, a gap, the pages around the current one, a gap, the last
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
	const pages = [ 1 ];
	if ( start > 2 ) {
		pages.push( null );
	}
	for ( let i = start; i <= end; i++ ) {
		pages.push( i );
	}
	if ( end < max - 1 ) {
		pages.push( null );
	}
	pages.push( max );
	return pages;
}

/**
 * The pager's shape from the list's meta: the numbers PHP formatted and the addresses (page 1 is
 * list_url, page n is list_url + '&' + page_arg + '=' + n).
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
			t( 'people' ),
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
 * The empty state.
 *
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement} `div.crm-empty.crm-empty--ap-list[role=status]`.
 */
export function emptyList( meta, t ) {
	const filtered = meta.filtered;
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		h(
			'p',
			{ class: 'crm-empty__title' },
			t( filtered ? 'empty_filtered_title' : 'empty_title' )
		),
		h(
			'p',
			{ class: 'crm-empty__text' },
			t( filtered ? 'empty_filtered_text' : 'empty_text' )
		),
		filtered
			? h(
					'a',
					{
						href: meta.clear,
						class: 'crm-btn crm-btn--secondary crm-empty__cta',
					},
					t( 'clear_filters' )
				)
			: null
	);
}

/**
 * The pages under the table, or null when there are none to show.
 *
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement|null} `div.cp-cl-pages`.
 */
export function listPages( meta, t ) {
	return meta.pager
		? h( 'div', { class: 'cp-cl-pages' }, pager( pagerShape( meta, t ) ) )
		: null;
}

/**
 * The kit's error state for a list that did not come.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement} The state.
 */
export function listError( ctx, list, onRetry ) {
	return errorState( ctx, {
		title: ctx.t( 'load_failed' ),
		text: list.error.message,
		retry: ctx.t( 'retry' ),
		onRetry,
	} );
}
