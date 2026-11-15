/**
 * The website content lists (docs/implementation/browser-app/screens/website-lists.md): one screen
 * module for the family's routes, each drawn by the part of the family its kind names (the answer's
 * meta.kind). Every route reads and writes the one resource `website-lists` with its own name.
 *
 * After a write the PHP pages reload at an address with a flag (…&mk_restored=1) and nothing focused;
 * the screen draws the answer (the list as it now is, with the page's notice, if any), writes the
 * same flag into the address and leaves focus in the same place.
 */
import { createArchives } from './archives.js';
import { createTerms } from './terms.js';
import { createCards } from './cards.js';
import { createTestimonials } from './testimonials.js';
import { listOps, writeOp, addressAfter, paramsOf } from './state.js';
import { toast } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';
import { errorState } from '../../kit/error-state.js';
import { ActionIds } from '../../shell/api.js';

/**
 * Each kind's view: ( ctx, mark, write ) => { draw( list ), remove(), page, act( action, row, el ) }.
 * act() runs what a marked control does (a write through write(), or opening a popup).
 */
const KINDS = {
	archives: createArchives,
	terms: createTerms,
	cards: createCards,
	testimonials: createTestimonials,
};

/**
 * One click listener on the screen: a control the kind marked runs its job instead of following its
 * link.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {WeakMap}  controls Control => { action, row }.
 * @param {Function} viewOf   () => the view, or null.
 */
function bindControls( ctx, controls, viewOf ) {
	ctx.on( ctx.root, 'click', ( event ) => {
		let el = event.target instanceof Element ? event.target : null;
		while ( el && el !== ctx.root && ! controls.has( el ) ) {
			el = el.parentElement;
		}
		const found = el && controls.get( el );
		const view = viewOf();
		if ( found && view ) {
			event.preventDefault();
			view.act( found.action, found.row, el );
		}
	} );
}

/**
 * After a write, the page as the PHP page's redirect leaves it: the address with the answer's flag (a
 * reload or Back shows the same page), and nothing focused.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The write's answer's meta.
 * @return {Object|null} The new address's params, or null when the address did not change.
 */
function leaveAsRedirected( ctx, meta ) {
	const focused = ctx.root.ownerDocument.activeElement;
	if ( focused ) {
		focused.blur();
	}
	const href = addressAfter( window.location.href, meta );
	if ( ! href ) {
		return null;
	}
	ctx.replaceAddress( href );
	return paramsOf( href );
}

/**
 * The refusal of a write, as the screen hands it back: its fields, with current (the record as it now
 * is) after a conflict.
 *
 * @param {Object} answer The refused answer.
 * @return {Object} The fields.
 */
function refusal( answer ) {
	const fields = Object.assign( {}, answer.error.fields || {} );
	if ( answer.error.current ) {
		fields.current = answer.error.current;
	}
	return fields;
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
	let view = null;
	let failed = null;
	const controls = new WeakMap();
	const ids = new ActionIds();
	// A status tab chosen in place: the address names it, as list-tabs.js writes it on the PHP page.
	const hooks = {
		onTab( key ) {
			const url = new URL( window.location.href );
			if ( key ) {
				url.searchParams.set( 'cp_filter_status', key );
			} else {
				url.searchParams.delete( 'cp_filter_status' );
			}
			ctx.replaceAddress( url.href );
			params = paramsOf( url.href );
		},
		params: () => params,
		// A flag the page took in (mk_panel, mk_saved) leaves the address once it has been used.
		forget( names ) {
			const url = new URL( window.location.href );
			names.forEach( ( name ) => url.searchParams.delete( name ) );
			ctx.replaceAddress( url.href );
			params = paramsOf( url.href );
		},
	};
	const mark = ( action, el, row ) => {
		controls.set( el, { action, row } );
		return el;
	};

	/**
	 * Draws a list answer, or the error state, and says how it went.
	 *
	 * @param {Object} list The list answer.
	 */
	function show( list ) {
		if ( failed ) {
			failed.remove();
			failed = null;
		}
		if ( list.ok && ! view && KINDS[ list.meta.kind ] ) {
			view = KINDS[ list.meta.kind ]( ctx, mark, write, hooks );
		}
		if ( list.ok && view ) {
			view.draw( list );
			ctx.setState( 'ready' );
			return;
		}
		failed = errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: list.ok ? '' : list.error.message,
			retry: ctx.t( 'retry' ),
			onRetry: () => load( null ),
		} );
		// A list view puts it where its list was: left under the rows of the view before, it read as the answer and
		// sat below the fold.
		if ( view && view.showError ) {
			view.showError( failed );
		} else {
			( ( view && view.page ) || ctx.root ).append( failed );
		}
		ctx.setState( 'error' );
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
					listOps( ctx.route, params, ! haveWords )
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
	 * One write. The answer is the list as it now is; a refusal says why in a toast (unless it names a
	 * field, which the popup shows) and asks for the list again when what was shown is out of date.
	 * The control is busy until the answer, and the action keeps its request id until a definitive
	 * answer.
	 *
	 * @param {string}  op      The operation.
	 * @param {Object}  args    Its arguments.
	 * @param {Element} control The control that started it.
	 * @return {Promise<Object|null|undefined>} The refusal's fields, null when it was done, undefined
	 *                                          when the control was busy or the screen has gone.
	 */
	async function write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( writeOp( ctx.route, op, args, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( undefined === answer || null === answer ) {
			return null === answer ? {} : undefined;
		}
		ids.settle( action, answer );
		if ( answer.ok ) {
			asked++;
			show( answer );
			params = leaveAsRedirected( ctx, answer.meta ) || params;
			return null;
		}
		const fields = refusal( answer );
		if ( ! fields.name ) {
			toast( { variant: 'error', title: answer.error.message } );
		}
		if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
			load( null );
		}
		return fields;
	}

	bindControls( ctx, controls, () => view );
	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( view ) {
				view.remove();
			}
		},
		update( next ) {
			params = next;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
