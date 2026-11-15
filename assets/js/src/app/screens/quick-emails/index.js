/**
 * Quick responses (route `quick-emails`): the saved response templates, with search, pages, New template,
 * Edit and Delete. Drawn from the resource `quick-emails`; the PHP page it replaces is renderer.php in
 * src/features/quick-emails/.
 *
 * After a save or a delete the PHP page shows a toast and reloads; the screen shows the same toast and
 * draws the list as it now is, with nothing focused.
 */
import { createView } from './view.js';
import { createModal } from './modal.js';
import { bindActions } from './actions.js';
import { listOps, writeOp } from './state.js';
import { saidDone, refusal } from './outcome.js';
import { busy } from '../../kit/busy.js';
import { ActionIds } from '../../shell/api.js';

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
	let modal = null;
	const view = createView(
		ctx,
		controls,
		() => {
			modal = createModal( ctx, ( values, control ) =>
				write( 'save', values, control )
			);
			return modal.overlay;
		},
		() => load( null )
	);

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

	/**
	 * One write. The answer is the list as it now is; a refused write says why in a toast, and when the
	 * template changed meanwhile the list is shown as it now is. The control that started it is busy
	 * until the answer (a second click sends nothing), and the action keeps its request id until a
	 * definitive answer, so trying the same action again never writes twice.
	 *
	 * @param {string}       op      save or delete.
	 * @param {Object}       args    Its arguments.
	 * @param {Element|null} control The control that started it.
	 * @return {Promise<Object|null|undefined>} The refusal's fields (with current: the template as it
	 *                                          now is, after a conflict), null when it went through,
	 *                                          undefined when the control was busy.
	 */
	async function write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( writeOp( op, args, params, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( undefined === answer || null === answer ) {
			return null === answer ? {} : undefined; // The screen has gone, or a second click.
		}
		ids.settle( action, answer );
		if ( answer.ok ) {
			asked++;
			show( answer );
			saidDone( ctx.t, answer.meta.saved );
			if ( ctx.root.ownerDocument.activeElement ) {
				ctx.root.ownerDocument.activeElement.blur();
			}
			return null;
		}
		const fields = refusal( ctx.t, answer );
		if ( 'not_found' === answer.error.code && modal ) {
			modal.close();
		}
		if (
			'conflict' === answer.error.code ||
			'not_found' === answer.error.code
		) {
			load( null );
		}
		return fields;
	}

	bindActions( ctx, controls, {
		add: () => modal && modal.open( null ),
		edit: ( row ) => modal && modal.open( row ),
		write,
	} );
	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( modal ) {
				modal.close();
			}
			view.remove();
		},
		update( next ) {
			params = next;
			// A search or a page is a page load on the PHP page: nothing is focused after it.
			const focused = ctx.root.ownerDocument.activeElement;
			if ( focused && ctx.root.contains( focused ) ) {
				focused.blur();
			}
			return load( null );
		},
		refresh: () => load( null ),
	};
}
