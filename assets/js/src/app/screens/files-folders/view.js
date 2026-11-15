/**
 * The page of Folders and of one folder (folders-page.php, folder-files-page.php): the full-page header, the line
 * under it, and the records table (or the grid, or the one line a screen says when it has nothing), then the pages.
 * Drawn whole for every answer, as a page load draws it.
 */
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { subpageBar } from '../../kit/files/header.js';
import {
	summaryLine,
	recordsTable,
	pagesBlock,
	emptyLine,
} from '../../kit/files/records.js';
import { folderRow, itemRow, itemGrid } from './rows.js';

const CLASSES = {
	folders:
		'admin-page-layout cp-admin-wrap cp-files-sub cp-files-folders-page',
	folder: 'admin-page-layout cp-admin-wrap cp-files-sub cp-files-folder-page',
	gone: 'admin-page-layout cp-admin-wrap cp-files-sub cp-files-folder-page',
};

/**
 * What goes under the summary line.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The answer's data.
 * @return {Array<Element>} The parts.
 */
function body( ctx, data ) {
	if ( data.empty ) {
		return [ emptyLine( data.empty ) ];
	}
	const parts = [];
	if ( 'folder' === data.screen && 'grid' === data.view ) {
		parts.push( itemGrid( data.rows ) );
	} else {
		parts.push(
			recordsTable( {
				label: data.label,
				columns: data.columns,
				rows: data.rows.map( ( row ) =>
					'folders' === data.screen
						? folderRow( ctx, row, data.area )
						: itemRow( row )
				),
			} )
		);
	}
	if ( data.pager ) {
		parts.push( pagesBlock( data.pager ) );
	}
	return parts;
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

	const clear = () => {
		bar.forEach( ( el ) => el.remove() );
		bar = [];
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
			clear();
			const ok = answer.ok && answer.data && answer.data.screen;
			const data = ok ? answer.data : null;
			page = pageFrame( ctx.root, {
				classes: ok ? CLASSES[ data.screen ] : CLASSES.folders,
				title: ok ? data.title : ctx.t( 'title' ),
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
			bar = setCommandBar( ctx.root, subpageBar( ctx, data.header ) );
			page.append( summaryLine( data.summary ), ...body( ctx, data ) );
			return page;
		},
		remove: clear,
	};
}
