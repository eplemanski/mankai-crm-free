/**
 * System health (route `system-health`): every check the plugin runs on itself, grouped, with a summary,
 * Force refresh, Copy report, a Test connection button for the integrations that have one and Retry for
 * failed background jobs. Drawn from the resource `system-health`, whose `list` runs the checks on the
 * server; the PHP page it replaces is renderer.php in src/features/system-health/.
 *
 * Force refresh and a job's Retry are the link and the form the PHP page prints: they leave for the
 * admin-post handlers and come back to this route with a notice in the address.
 */
import { createView } from './view.js';
import { bindActions } from './actions.js';
import { listOps } from './state.js';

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
	let meta = null;
	const view = createView( ctx, () => load( null ) );

	/**
	 * Draws an answer and says how it went.
	 *
	 * @param {Object} list The list answer.
	 */
	function show( list ) {
		view.draw( list );
		meta = list.ok ? list.meta : meta;
		ctx.setState( list.ok ? 'ready' : 'error' );
	}

	/**
	 * Asks for the list (and the words, the first time) and draws it.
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
				results = await ctx.ask( listOps( params, ! haveWords ) );
			} catch {
				return;
			}
		}
		if ( id === asked ) {
			if ( results.strings && results.strings.ok ) {
				ctx.addStrings( results.strings.data );
				haveWords = true;
			}
			show( results.list );
		}
	}

	bindActions( ctx, () => ( meta ? meta.fail : null ) );
	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update( next ) {
			params = next;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
