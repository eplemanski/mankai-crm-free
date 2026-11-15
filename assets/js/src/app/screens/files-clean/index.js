/**
 * Files › Clean out (route `studio-storage/clean`): what is left over, the closed galleries and the photos galleries
 * hold, with tick boxes on what may go and a confirm before anything is deleted. Drawn from the resource `files`
 * (src/app/resources/files-clean.php); the PHP page it replaces is src/features/studio-storage/clean-page.php and
 * held.php. What may be deleted, and under which rules, is PHP's alone (clean-delete.php).
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { bindTicks } from './tick.js';

const RESOURCE = 'files';

/**
 * The operations that ask for the screen (and the words, the first time).
 *
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} Operations.
 */
function viewOps( withWords ) {
	const ops = [
		{ id: 'view', resource: RESOURCE, op: 'files-clean', args: {} },
	];
	if ( withWords ) {
		ops.push( {
			id: 'strings',
			resource: RESOURCE,
			op: 'strings',
			args: {},
		} );
	}
	return ops;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	let asked = 0;
	let haveWords = false;
	let ticks = null;
	let load = null;
	const view = createView( ctx, () => load( null ) );

	/**
	 * Asks for the screen (and the words, the first time) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	load = async ( first ) => {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( viewOps( ! haveWords ) );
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
		if ( ticks ) {
			ticks.stop();
			ticks = null;
		}
		const page = view.draw( results.view );
		if ( page && page.querySelector( '#cp-files-tray' ) ) {
			ticks = bindTicks( ctx, page, () => load( null ) );
		}
		ctx.redrawn();
		ctx.setState( page ? 'ready' : 'error' );
	};

	load( ctx.first && ctx.first.view ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( ticks ) {
				ticks.stop();
			}
			view.remove();
		},
		update() {
			return load( null );
		},
		refresh: () => load( null ),
	};
}
