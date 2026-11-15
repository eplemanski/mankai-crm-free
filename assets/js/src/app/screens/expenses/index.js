/**
 * Expense Records (route `expenses`): every expense, a page at a time, filtered from the column headers and
 * the search, each opening its details (Edit, Delete with Undo), and New expense. Drawn from the resource
 * `expenses` (src/app/resources/expenses.php); the PHP page it replaces is src/features/expenses/.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { ActionIds } from '../../shell/api.js';
import { workMode } from '../../kit/work-mode.js';
import { createView } from './view.js';
import { createDetail } from './detail.js';
import { createEditor } from './editor.js';
import { createActions } from './actions.js';
import { viewOps, isBare } from './state.js';

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell says so).
 *
 * @param {Object} list The list answer.
 * @return {boolean} True when it does.
 */
function keepsScreen( list ) {
	const code = list && ! list.ok && list.error ? list.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * Binds the rows (click, Enter, Space open the details) and New expense.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} parts { editor, detail, blank }.
 */
function bindPage( ctx, parts ) {
	const rowOf = ( event ) =>
		event.target instanceof Element
			? event.target.closest( 'tr[data-cp-expense-detail]' )
			: null;
	const open = ( row ) =>
		parts.detail.open(
			Number( row.getAttribute( 'data-cp-expense-detail' ) )
		);
	ctx.on( ctx.root, 'click', ( event ) => {
		const row = rowOf( event );
		if ( row ) {
			open( row );
		} else if (
			event.target instanceof Element &&
			event.target.closest( '.cp-ex-open-new-expense' )
		) {
			parts.editor.open( parts.blank );
		}
	} );
	ctx.on( ctx.root, 'keydown', ( event ) => {
		const row = rowOf( event );
		if ( row && ( 'Enter' === event.key || ' ' === event.key ) ) {
			event.preventDefault();
			open( row );
		}
	} );
}

/**
 * The first full draw: the dialogs, the bar's work mode, and the dialog an address opens (as
 * expenses-list-modal.js does: it opens, and the address forgets it).
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} view    The view.
 * @param {Object} list    The list answer.
 * @param {Object} editor  The editor's data (expenses.editor).
 * @param {Object} actions The screen's actions.
 * @return {Object} { editor, detail, blank }.
 */
function firstDraw( ctx, view, list, editor, actions ) {
	const parts = {
		editor: createEditor( ctx, editor, actions.save ),
		detail: createDetail( ctx, actions ),
		blank: editor.new,
	};
	view.page().append( parts.editor.overlay );
	parts.editor.placed();
	bindPage( ctx, parts );
	const bar = ctx.root.querySelector( '#cp-ap-context-command-bar' );
	if ( list.meta.work_mode && bar ) {
		workMode( ctx, bar.previousElementSibling, bar );
	}
	if ( editor.open ) {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'cp_ex_edit' );
		url.searchParams.delete( 'cp_ex_account' );
		ctx.replaceAddress( url.href );
		parts.editor.open( 'new' === editor.open ? editor.new : null );
	}
	return parts;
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
	let fromList = false;
	let after = null;
	let parts = null;
	const view = createView( ctx, () => load( null ) );
	const actions = createActions( ctx, new ActionIds(), () => ( {
		parts,
		after,
		view,
	} ) );

	/**
	 * A bare visit answered with the remembered view: the address says so, as the PHP page's does.
	 *
	 * @param {Object} list The list answer.
	 */
	const remembered = ( list ) => {
		const kept = list.meta.params;
		if ( kept && isBare( params ) && Object.keys( kept ).length ) {
			const url = new URL( window.location.href );
			Object.keys( kept ).forEach( ( key ) =>
				url.searchParams.set( key, kept[ key ] )
			);
			ctx.replaceAddress( url.href );
		}
	};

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
				return;
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			haveWords = true;
		}
		if ( keepsScreen( results.list ) && parts ) {
			ctx.setState( 'ready' );
			return;
		}
		view.draw( results.list );
		if ( results.list.ok ) {
			after = results.list.meta.after;
			if ( ! parts && results.editor && results.editor.ok ) {
				parts = firstDraw(
					ctx,
					view,
					results.list,
					results.editor.data,
					actions
				);
			}
			remembered( results.list );
		}
		ctx.setState( results.list.ok ? 'ready' : 'error' );
	}

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( parts ) {
				parts.editor.close();
				parts.detail.remove();
			}
			view.remove();
		},
		update( next ) {
			params = next;
			fromList = true;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
