/**
 * The pages under a list (KIT-CATALOG section 7), numbered form, from mankai_app_shape_pager(): every
 * word and link comes from PHP (the "Showing" sentence is formatted there).
 */
import { h } from '../shell/dom.js';

/**
 * One page number, a gap, or the current page.
 *
 * @param {Object} page { gap, n, url, current }.
 * @return {HTMLElement} The item.
 */
function pageItem( page ) {
	if ( page.gap ) {
		return h(
			'span',
			{ class: 'cp-ap-pagination__gap', 'aria-hidden': 'true' },
			'…'
		);
	}
	if ( page.current ) {
		return h(
			'span',
			{
				class: 'cp-ap-pagination__page is-current',
				'aria-current': 'page',
			},
			String( page.n )
		);
	}
	return h(
		'a',
		{ class: 'cp-ap-pagination__page', href: page.url },
		String( page.n )
	);
}

/**
 * The pager.
 *
 * @param {Object} shape { aria_label, meta, prev: {label, url}|null, next, pages: [ { gap, n, url, current } ] }.
 * @return {HTMLElement} `nav.cp-ap-pagination.cp-ap-pagination--numbered`.
 */
export function pager( shape ) {
	const many = shape.pages && shape.pages.length > 0;
	const dir = ( link, side ) =>
		link
			? h(
					'a',
					{
						class:
							'cp-ap-pagination__dir cp-ap-pagination__' + side,
						href: link.url,
					},
					link.label
				)
			: null;
	return h(
		'nav',
		{
			class: 'cp-ap-pagination cp-ap-pagination--numbered',
			'aria-label': shape.aria_label,
		},
		h(
			'div',
			{ class: 'cp-ap-pagination__bar' },
			h( 'span', { class: 'cp-ap-pagination__meta' }, shape.meta ),
			h(
				'div',
				{ class: 'cp-ap-pagination__pages' },
				many ? dir( shape.prev, 'prev' ) : null,
				many
					? h(
							'div',
							{ class: 'cp-ap-pagination__nums', role: 'list' },
							shape.pages.map( pageItem )
						)
					: null,
				many ? dir( shape.next, 'next' ) : null
			)
		)
	);
}
