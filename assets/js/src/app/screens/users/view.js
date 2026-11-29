/**
 * The Clients page: the bar, the page frame with its screen-reader heading, and the records surface (the
 * table and its pages, or the empty state). Each part is drawn again only when what it shows changed:
 * the bar's title and search when the view changed (as today's in-place list redraws its two regions),
 * the header when the view changed, the rows by person, the pages when they changed. The heading is
 * the page load's: today's in-place list does not redraw it either. Focus in the list goes back where
 * today's in-place list puts it (kit/list-focus.js, the same rule: the same column filter's button).
 */
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { adoptNotices } from '../../shell/notices.js';
import { clientsBar, syncBar } from './bar.js';
import { headRow, drawRows } from './rows.js';
import { emptyList, listPages, listError } from './foot.js';
import { keyOf } from './state.js';

/**
 * The page element (list-hub.php: `div.wrap … cp-clients-list-page …` with its head), in the mount's
 * content wrapper, with the page load's admin notices after its heading.
 *
 * @param {Object} ctx     The screen's context.
 * @param {string} heading Clients or Leads.
 * @return {HTMLElement} The page.
 */
function pageOf( ctx, heading ) {
	const title = h(
		'h1',
		{ class: 'crm-page-head__title screen-reader-text' },
		heading
	);
	const page = h(
		'div',
		{
			class: 'wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-clients-list-page cp-clients-list-page--fullbleed cp-clients-list-page--portal-shell',
		},
		h(
			'div',
			{
				class: 'crm-page-head cp-ap-list-page-head cp-clients-list-head--portal-shell',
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
						{
							class: 'crm-page-head__subtitle screen-reader-text',
						},
						ctx.t( 'description' )
					)
				)
			)
		)
	);
	contentWrap( ctx.root ).append( page );
	adoptNotices( title );
	return page;
}

/**
 * Makes the view.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} hooks { onNew: opens New client, onRetry: asks again after an error }.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, hooks ) {
	const thead = h( 'thead' );
	const tbody = h( 'tbody' );
	const tbl = h(
		'table',
		{
			class: 'crm-table crm-table--hover crm-table--responsive cp-cl-card-table',
			id: 'cp-clients-hub-table',
		},
		thead,
		tbody
	);
	const surface = h( 'div', { class: 'cp-cl-records-surface' } );
	const keys = { head: null, foot: null };
	let bar = [];
	let page = null;
	let foot = null;
	let rows = [];

	/**
	 * The records surface for an answer: the table and its pages, the empty state, or the error.
	 *
	 * @param {Object} list The list answer.
	 */
	const drawSurface = ( list ) => {
		const has = list.ok && list.data.length > 0;
		if ( has ) {
			const headKey = keyOf( [
				list.meta.type,
				list.meta.tags,
				list.meta.sort,
			] );
			if ( headKey !== keys.head ) {
				replaceKids( thead, headRow( ctx, list.meta ) );
				keys.head = headKey;
			}
			rows = drawRows( tbody, rows, list.data, ctx.t );
		} else {
			rows = [];
			keys.head = null;
		}
		const footKey = keyOf( [
			list.ok,
			has,
			list.ok ? [ list.meta.pager, list.meta.filtered ] : list.error,
		] );
		if ( footKey !== keys.foot ) {
			if ( foot ) {
				foot.remove();
			}
			if ( ! list.ok ) {
				foot = listError( ctx, list, hooks.onRetry );
			} else {
				foot = has
					? listPages( list.meta, ctx.t )
					: emptyList( list.meta, ctx.t );
			}
			keys.foot = footKey;
		}
		replaceKids( surface, has ? tbl : null, foot );
	};

	return {
		draw( list ) {
			if ( ! page ) {
				page = pageOf(
					ctx,
					list.ok ? list.meta.heading : ctx.t( 'title' )
				);
				page.append( surface );
			}
			if ( list.ok ) {
				if ( ! bar.length ) {
					bar = setCommandBar(
						ctx.root,
						clientsBar( ctx, list.meta, hooks.onNew )
					);
				} else {
					syncBar( ctx, bar[ 1 ], list.meta );
				}
			}
			const spot = focusSpot( surface );
			drawSurface( list );
			refocus( surface, spot );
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
