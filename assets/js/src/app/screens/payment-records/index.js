/**
 * Payment Records (route `payment-records`): every client payment, a page at a time, filtered from the
 * column headers and the search, each opening its details (with refunds), and Record a payment. Drawn
 * from the resource `payment-records` (src/app/resources/payment-records.php); the PHP page it replaces is
 * src/features/payment-records/.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { ActionIds } from '../../shell/api.js';
import { workMode } from '../../kit/work-mode.js';
import { createView } from './view.js';
import { createDetail } from './detail.js';
import { createChooser } from './chooser.js';
import { bindRecord } from './record.js';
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
 * Binds the rows (click, Enter, Space open the details) and the Record payment button.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} detail  The details dialog.
 * @param {Object} chooser The Record a payment dialog.
 */
function bindPage( ctx, detail, chooser ) {
	const rowOf = ( event ) =>
		event.target instanceof Element
			? event.target.closest( 'tr[data-cp-pay-detail]' )
			: null;
	ctx.on( ctx.root, 'click', ( event ) => {
		const row = rowOf( event );
		if ( row ) {
			detail.open( Number( row.getAttribute( 'data-cp-pay-detail' ) ) );
		} else if (
			event.target instanceof Element &&
			event.target.closest( '.cp-pr-record-payment' )
		) {
			chooser.started(); // choice-dialog.js opens it; the first step starts afresh.
		}
	} );
	ctx.on( ctx.root, 'keydown', ( event ) => {
		const row = rowOf( event );
		if ( row && ( 'Enter' === event.key || ' ' === event.key ) ) {
			event.preventDefault();
			detail.open( Number( row.getAttribute( 'data-cp-pay-detail' ) ) );
		}
	} );
	ctx.on( ctx.root.ownerDocument, 'cp:payment-chooser-reopen', ( event ) =>
		chooser.open( event.detail ? String( event.detail.client ) : '' )
	);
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
	let drawn = false;
	let chooser = null;
	let detail = null;
	const ids = new ActionIds();
	const view = createView( ctx, () => load( null ) );

	/**
	 * The first full draw: the dialogs, the work mode of the bar, and a dialog asked for by the address.
	 *
	 * @param {Object} list The list answer.
	 */
	function firstDraw( list ) {
		chooser = createChooser( ctx );
		view.page().append( chooser.dialog );
		detail = createDetail( ctx, ids, () => load( null ) );
		bindPage( ctx, detail, chooser );
		bindRecord( ctx, ids, () => load( null ) );
		const bar = ctx.root.querySelector( '#cp-ap-context-command-bar' );
		if ( list.meta.work_mode && bar ) {
			workMode( ctx, bar.previousElementSibling, bar );
		}
		if ( params.cp_new && list.meta.may.record ) {
			// Quick actions and the palette open the dialog by address (cp_new=1), once.
			const url = new URL( window.location.href );
			url.searchParams.delete( 'cp_new' );
			url.searchParams.delete( 'cp_from' );
			ctx.replaceAddress( url.href );
			chooser.open( '' );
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
		if ( keepsScreen( results.list ) && drawn ) {
			ctx.setState( 'ready' );
			return;
		}
		view.draw( results.list );
		if ( results.list.ok && ! drawn ) {
			firstDraw( results.list );
		}
		drawn = drawn || results.list.ok;
		remembered( results.list );
		ctx.setState( results.list.ok ? 'ready' : 'error' );
	}

	/**
	 * A bare visit answered with the remembered view: the address says so, as the PHP page's does.
	 *
	 * @param {Object} list The list answer.
	 */
	function remembered( list ) {
		const kept = list.ok && list.meta && list.meta.params;
		if ( kept && isBare( params ) && Object.keys( kept ).length ) {
			const url = new URL( window.location.href );
			Object.keys( kept ).forEach( ( key ) =>
				url.searchParams.set( key, kept[ key ] )
			);
			ctx.replaceAddress( url.href );
		}
	}

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( detail ) {
				detail.remove();
			}
			if ( chooser ) {
				chooser.remove();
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
