/**
 * What the kit's pager() is given, from a list answer's `meta` (KIT-CATALOG section 7): the pages a bar shows,
 * and the "Showing 1 to 20 of 45 templates" sentence from the numbers PHP formatted. The addresses are PHP's
 * own (`meta.pager.list_url` is page 1; page n is list_url + '&' + page_arg + '=' + n).
 */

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
 * The pager's shape.
 *
 * @param {Object}   meta The list's meta: { page, pages, pager: { from, to, total, list_url, page_arg } }.
 * @param {Function} t    Words: showing (with four values), previous, next, pagination_label.
 * @param {string}   noun What the rows are, in the sentence ("templates").
 * @return {Object} For kit pager().
 */
export function pagerShape( meta, t, noun ) {
	const p = meta.pager;
	const url = ( n ) =>
		1 === n ? p.list_url : p.list_url + '&' + p.page_arg + '=' + n;
	const many = meta.pages > 1;
	return {
		aria_label: t( 'pagination_label' ),
		meta: t( 'showing', [ p.from.text, p.to.text, p.total.text, noun ] ),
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
