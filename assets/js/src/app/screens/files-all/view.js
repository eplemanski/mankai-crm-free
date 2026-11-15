/**
 * The All files page (all-files-page.php): the full-page header with its search and Export, the line under it, the
 * records table with its column filters, and the pages. A new view of the list (a filter, a sort, a page, a search)
 * redraws only the list and keeps the header, as the PHP page's in-place list does (live-list.js): an open search stays
 * open and focus goes back to the column filter that was used.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { subpageBar, syncSubpageBar } from '../../kit/files/header.js';
import {
	summaryLine,
	recordsTable,
	pagesBlock,
} from '../../kit/files/records.js';
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { allColumns } from './head.js';
import { allRow, emptyRow } from './rows.js';

/**
 * What the list region holds.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The answer's data.
 * @return {Element[]} The summary line, the table and the pages.
 */
function listParts( ctx, data ) {
	return [
		summaryLine( data.summary ),
		recordsTable( {
			label: data.label,
			columns: allColumns( ctx, data ),
			rows: data.rows.length
				? data.rows.map( ( row ) => allRow( ctx, row ) )
				: [ emptyRow( data.empty ) ],
		} ),
		h( 'div', null, pagesBlock( data.pager ) ),
	];
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( answer ), remove() }.
 */
export function createView( ctx, onRetry ) {
	let bar = [];
	let page = null;
	let live = null;

	const clear = () => {
		bar.forEach( ( el ) => el.remove() );
		bar = [];
		live = null;
		if ( page ) {
			releaseFrame( page );
			page.remove();
			page = null;
		}
	};

	return {
		/**
		 * Draws the answer, or the error state.
		 *
		 * @param {Object} answer The answer.
		 * @return {Element|null} The page; null when the answer was an error.
		 */
		draw( answer ) {
			const ok = answer.ok && answer.data && answer.data.screen;
			if ( ok && live ) {
				const spot = focusSpot( live );
				syncSubpageBar( bar[ 1 ], answer.data.header );
				replaceKids( live, ...listParts( ctx, answer.data ) );
				refocus( live, spot );
				return page;
			}
			clear();
			page = pageFrame( ctx.root, {
				classes:
					'admin-page-layout cp-admin-wrap cp-files-sub cp-files-all-page',
				title: ok ? answer.data.title : ctx.t( 'all_files' ),
			} );
			if ( ! ok ) {
				page.append(
					errorState( ctx, {
						title: ctx.t( 'load_failed' ),
						text: answer.error ? answer.error.message : '',
						retry: ctx.t( 'retry' ),
						onRetry,
					} )
				);
				return null;
			}
			bar = setCommandBar(
				ctx.root,
				subpageBar( ctx, answer.data.header )
			);
			live = h(
				'div',
				{ class: 'cp-files-live' },
				...listParts( ctx, answer.data )
			);
			page.append( live );
			return page;
		},
		remove: clear,
	};
}
