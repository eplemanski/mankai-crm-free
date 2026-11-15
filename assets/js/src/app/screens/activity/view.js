/**
 * Activity's page: the bar, the frame, the records surface (table and what follows it). Each part is
 * drawn again only when what it shows changed: the bar when the search or the export changed, the
 * header when the view changed (a new filter or page, as today's in-place list redraws it), the rows
 * by id, the part under the table when the pages or the state changed.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { table, tableWrap } from '../../kit/table.js';
import { activityBar, syncBar } from './bar.js';
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { headRow } from './head.js';
import { drawRows } from './rows.js';
import { listFoot } from './foot.js';
import { keyOf } from '../../kit/list-screen.js';

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, onRetry ) {
	const thead = h( 'thead' );
	const tbody = h( 'tbody' );
	const tbl = table( {
		classes: 'cp-ap-card-table cp-ap-card-table--activity cp-act-table',
		id: 'cp-act-table',
	} );
	tbl.replaceChildren( thead );
	const surface = h(
		'div',
		{ class: 'cp-act-surface' },
		tableWrap( 'cp-act-table-wrap', 'cp-act-list-body', tbl )
	);
	const keys = { head: null, foot: null };
	let bar = [];
	let page = null;
	let foot = null;
	let rows = [];

	const drawFoot = ( list ) => {
		const key = keyOf( [
			list.ok,
			list.ok && list.data.length > 0,
			list.ok ? list.meta.pager : list.error,
		] );
		if ( key !== keys.foot ) {
			if ( foot ) {
				foot.remove();
			}
			foot = listFoot( ctx, list, onRetry );
			if ( foot ) {
				surface.append( foot );
			}
			keys.foot = key;
		}
	};

	return {
		draw( list ) {
			const spot = focusSpot( surface );
			if ( ! page ) {
				page = pageFrame( ctx.root, {
					classes: 'admin-page-layout cp-admin-wrap cp-act-page',
					title: ctx.t( 'title' ),
				} );
				page.append( surface );
			}
			if ( list.ok ) {
				const meta = list.meta;
				if ( ! bar.length ) {
					bar = setCommandBar( ctx.root, activityBar( ctx, meta ) );
				} else {
					syncBar( ctx, bar[ 1 ], meta );
				}
				const headKey = keyOf( [
					meta.filters,
					meta.chosen,
					meta.kinds,
					meta.who,
					meta.quick,
				] );
				if ( headKey !== keys.head ) {
					replaceKids( thead, headRow( ctx, meta ) );
					keys.head = headKey;
				}
				rows = drawRows( tbody, rows, list.data, ctx.t );
				if ( list.data.length && ! tbody.isConnected ) {
					tbl.append( tbody );
				} else if ( ! list.data.length ) {
					tbody.remove();
				}
			}
			drawFoot( list );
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
