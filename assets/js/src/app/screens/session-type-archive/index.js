/**
 * Session type archive (route `session-type-archive`): session types that were archived, with Restore
 * and Delete permanently. Drawn from the resource `session-type-archive`; the PHP page it replaces is
 * renderer.php and archive.php in src/features/session-types/.
 *
 * After a restore or delete the PHP page reloads with a notice and nothing focused; the screen shows the
 * same notice and leaves focus in the same place.
 */
import { createView } from './view.js';
import { bindActions } from './actions.js';
import { listOps, writeOp } from '../../kit/list-screen.js';
import { toast } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';
import { ActionIds } from '../../shell/api.js';

const RESOURCE = 'session-type-archive';

/**
 * The address a write leaves, as the PHP page's redirect leaves it (…&cp_st_arch=restored|purged), so a
 * reload or Back shows the same notice. The answer names it in meta.saved (the handler's own flag).
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} answer The list as it now is.
 * @return {string} The flag the address now names ('' for none).
 */
function afterWrite( ctx, answer ) {
	const saved = answer.meta && answer.meta.saved;
	if ( ! saved ) {
		return '';
	}
	const url = new URL( window.location.href );
	url.searchParams.set( 'cp_st_arch', saved );
	ctx.replaceAddress( url.href );
	return saved;
}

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
	const controls = new WeakMap();
	const ids = new ActionIds();
	const view = createView( ctx, controls, () => load( null ) );

	/**
	 * Draws an answer and says how it went.
	 *
	 * @param {Object} list The list answer.
	 */
	function show( list ) {
		view.draw( list );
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
				results = await ctx.ask(
					listOps( RESOURCE, params, ! haveWords )
				);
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

	/**
	 * One write. The answer is the list as it now is, with the page's notice; a refused write says why
	 * in a toast and, when the type changed meanwhile, shows the list as it now is. The control that
	 * started it is busy until the answer (a second click sends nothing), and the action keeps its
	 * request id until a definitive answer, so trying the same action again never writes twice.
	 *
	 * @param {string}       op      restore or delete.
	 * @param {Object}       args    Its arguments.
	 * @param {Element|null} control The control that started it.
	 * @return {Promise<void>} Resolves when the answer is shown.
	 */
	async function write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( writeOp( RESOURCE, op, args, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( ! answer ) {
			return; // The screen has gone, or a second click.
		}
		ids.settle( action, answer );
		if ( answer.ok ) {
			asked++;
			show( answer );
			const saved = afterWrite( ctx, answer );
			if ( saved ) {
				// What the address now says: a later reload of the list shows the same notice.
				params = Object.assign( {}, params, { cp_st_arch: saved } );
			}
			if ( ctx.root.ownerDocument.activeElement ) {
				ctx.root.ownerDocument.activeElement.blur();
			}
			return;
		}
		toast( { variant: 'error', title: answer.error.message } );
		if (
			'conflict' === answer.error.code ||
			'not_found' === answer.error.code
		) {
			load( null );
		}
	}

	bindActions( ctx, controls, write );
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
