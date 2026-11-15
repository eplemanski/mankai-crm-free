/**
 * Documents (route `doc-templates`): the document templates, a page at a time, searched from the bar and filtered by
 * category from the column header. Drawn from the resource `doc-templates` (src/app/resources/doc-templates.php); the
 * PHP page it replaces is src/features/doc-templates/renderer.php. A row opens the editor, and New template opens a
 * dialog whose cards open the editor or the starter library, by ordinary links.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { viewOps, isBare, viewAddress } from './state.js';
import { keepsScreen } from '../../kit/list-screen.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	let params = ctx.params;
	let asked = 0;
	let haveWords = false;
	let fromList = false;
	let drawn = false;
	const view = createView( ctx, () => load( null ) );

	/**
	 * A bare visit answered with the remembered view: the address says so, as the PHP page's does (list-memory.js puts
	 * the restored address in place), and Back and reload show the same view.
	 *
	 * @param {Object} list The list answer.
	 */
	function remembered( list ) {
		const viewArgs = list.ok && list.meta ? list.meta.params : null;
		if ( viewArgs && isBare( params ) && Object.keys( viewArgs ).length ) {
			ctx.replaceAddress( viewAddress( ctx.base, viewArgs, params ) );
		}
	}

	/**
	 * Asks for the view (and the words, the first time) and draws the answer.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask(
					viewOps( params, ! haveWords, fromList )
				);
			} catch {
				return; // The screen was left: nothing to draw.
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			haveWords = true;
		}
		if ( keepsScreen( results.list ) && drawn ) {
			// Signed out or a refused nonce: the shell says so; what is on screen stays as it is.
			ctx.setState( 'ready' );
			return;
		}
		drawn = true;
		view.draw( results.list );
		remembered( results.list );
		ctx.redrawn();
		ctx.setState( results.list.ok ? 'ready' : 'error' );
	}

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update( next ) {
			params = next;
			fromList = true; // A new view of this list, asked on the list itself.
			return load( null );
		},
		refresh: () => load( null ),
	};
}
