/**
 * The Documents list's records surface: the table (its header, its rows or the no-match row) with the pages under
 * it, or the empty state of a library with no templates. Each part is drawn again only when what it shows changed: the
 * header when the view changed (a new category or search, as today's in-place list redraws it), the body when the
 * rows did, the pages when they did.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { table } from '../../kit/table.js';
import { errorState } from '../../kit/error-state.js';
import { keyOf } from '../../kit/list-screen.js';
import { headRow } from './head.js';
import { templateRow } from './rows.js';
import { libraryEmpty, noMatchRow, pages } from './foot.js';

/**
 * Makes the surface.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { el, draw( list ) }.
 */
export function createSurface( ctx, onRetry ) {
	const el = h( 'div', { class: 'cp-dt-records-surface' } );
	const tbl = table( {
		classes: 'cp-doc-templates-table cp-dt-card-table',
		id: 'cp-doc-templates-table',
	} );
	const thead = tbl.querySelector( 'thead' );
	const tbody = h( 'tbody' );
	const keys = { head: null, body: null, foot: null };
	let foot = null;

	const forget = () => {
		keys.head = null;
		keys.body = null;
		keys.foot = null;
	};

	/**
	 * The table's parts that changed.
	 *
	 * @param {Object} list The list answer.
	 */
	const drawTable = ( list ) => {
		const meta = list.meta;
		if ( ! tbl.isConnected ) {
			el.replaceChildren( tbl );
			keys.foot = null;
		}
		const headKey = keyOf( [ meta.category, meta.filters.search ] );
		if ( headKey !== keys.head ) {
			replaceKids( thead, headRow( ctx, meta ) );
			keys.head = headKey;
		}
		const bodyKey = keyOf( [ list.data, meta.total ] );
		if ( bodyKey !== keys.body ) {
			replaceKids(
				tbody,
				list.data.length
					? list.data.map( ( row ) => templateRow( row, ctx.t ) )
					: noMatchRow( ctx, meta )
			);
			tbl.append( tbody );
			keys.body = bodyKey;
		}
		const footKey = keyOf( [ list.data.length, meta.pager ] );
		if ( footKey !== keys.foot ) {
			if ( foot ) {
				foot.remove();
			}
			foot = list.data.length ? pages( ctx, meta ) : null;
			if ( foot ) {
				el.append( foot );
			}
			keys.foot = footKey;
		}
	};

	return {
		el,
		draw( list ) {
			if ( ! list.ok ) {
				el.replaceChildren(
					errorState( ctx, {
						title: ctx.t( 'load_failed' ),
						text: list.error.message,
						retry: ctx.t( 'retry' ),
						onRetry,
						extra: 'cp-dt-empty',
					} )
				);
				forget();
			} else if ( 0 === list.meta.all ) {
				el.replaceChildren( libraryEmpty( ctx, list.meta ) );
				forget();
			} else {
				drawTable( list );
			}
		},
	};
}
