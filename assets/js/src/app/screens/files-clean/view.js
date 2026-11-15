/**
 * The Clean out page (clean-page.php): the full-page header, the line under it, the lists and the tray. Drawn whole for
 * every answer, as a page load draws it.
 */
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { subpageBar } from '../../kit/files/header.js';
import { summaryLine, emptyLine } from '../../kit/files/records.js';
import { cleanSection } from './rows.js';
import { tray } from './tray.js';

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
		ctx.root.ownerDocument.body.classList.remove( 'cp-files-has-tray' );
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
				classes:
					'admin-page-layout cp-admin-wrap cp-files-sub cp-files-clean-page' +
					( ok && data.held ? ' cp-files-clean-page--held' : '' ),
				title: ok ? data.title : ctx.t( 'clean_done' ),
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
			page.append( summaryLine( data.summary ) );
			if ( data.empty ) {
				page.append( emptyLine( data.empty ) );
				return page;
			}
			page.append( ...data.sections.map( cleanSection ), tray( ctx.t ) );
			return page;
		},
		remove: clear,
	};
}
