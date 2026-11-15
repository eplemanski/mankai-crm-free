/**
 * Session type categories (route `session-type-categories`): the categories that sort session types into
 * rows on the booking page, with add, rename, show or hide, move and delete. Drawn from the resource
 * `session-type-categories`; the PHP page it replaces is renderer.php and categories.php in
 * src/features/session-types/.
 *
 * After a save the PHP page reloads with a notice and nothing focused; the screen shows the same notice
 * and leaves focus in the same place. A popup with changes not saved guards leaving the page.
 */
import { createView } from './view.js';
import { createEditor } from './editor.js';
import { bindActions } from './actions.js';
import { listOps, writeOp } from '../../kit/list-screen.js';
import { toast } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';
import { ActionIds } from '../../shell/api.js';

const RESOURCE = 'session-type-categories';

/**
 * The address a save leaves, as the PHP page's redirect leaves it (…&cp_stc_saved=added|deleted|saved),
 * so a reload or Back shows the same notice. The answer names it in meta.saved (the handler's own
 * notice); an answer without one leaves the address as it is, as the PHP page's redirect does.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} answer The list as it now is.
 * @return {string} The notice the address now names ('' for none).
 */
function afterSave( ctx, answer ) {
	const saved = answer.meta && answer.meta.saved;
	if ( ! saved ) {
		return '';
	}
	const url = new URL( window.location.href );
	url.searchParams.set( 'cp_stc_saved', saved );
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
	let editor = null;
	const controls = new WeakMap();
	const ids = new ActionIds();
	const view = createView(
		ctx,
		controls,
		( meta ) => {
			editor = createEditor( ctx, meta, save );
			return editor.overlay;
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
	 * One write. The answer is the list as it now is, with the page's notice; a refused write says
	 * why in a toast, except a refused name, which the popup shows at its field. The control that
	 * started it is busy until the answer (a second click sends nothing), and the action keeps its
	 * request id until a definitive answer, so trying the same action again never writes twice.
	 *
	 * @param {string}       op      save, delete or move.
	 * @param {Object}       args    Its arguments.
	 * @param {Element|null} control The control that started it.
	 * @return {Promise<Object|null|undefined>} The refusal's fields (with current: the record as it
	 *                                          now is, after a conflict), null when it was saved,
	 *                                          undefined when the control was busy.
	 */
	async function write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( writeOp( RESOURCE, op, args, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( undefined === answer || null === answer ) {
			return null === answer ? {} : undefined; // The screen has gone, or a second click.
		}
		ids.settle( action, answer );
		if ( answer.ok ) {
			asked++;
			show( answer );
			const saved = afterSave( ctx, answer );
			if ( saved ) {
				// What the address now says: a later reload of the list (after a conflict) shows the same notice.
				params = Object.assign( {}, params, { cp_stc_saved: saved } );
			}
			if ( ctx.root.ownerDocument.activeElement ) {
				ctx.root.ownerDocument.activeElement.blur();
			}
			return null;
		}
		const fields = Object.assign( {}, answer.error.fields || {} );
		if ( answer.error.current ) {
			fields.current = answer.error.current;
		}
		if ( ! fields.name ) {
			toast( { variant: 'error', title: answer.error.message } );
		}
		if (
			'conflict' === answer.error.code ||
			'not_found' === answer.error.code
		) {
			load( null );
		}
		return fields;
	}

	/**
	 * The popup's Save.
	 *
	 * @param {Object}  values  { key, name, active, version }.
	 * @param {Element} control The Save button.
	 * @return {Promise<Object|null|undefined>} As write().
	 */
	function save( values, control ) {
		return write( 'save', values, control );
	}

	bindActions( ctx, controls, {
		edit: ( row ) => editor && editor.open( row ),
		write,
	} );
	ctx.guard( () => Boolean( editor && editor.dirty() ) );
	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( editor ) {
				editor.close();
			}
			view.remove();
		},
		update( next ) {
			params = next;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
