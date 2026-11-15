/**
 * Clients (route `users`, desktop): the clients hub. The table of people 20 a page, the search, the
 * Type column and the Last activity order, all redrawn in place, and the details drawer, New client and
 * Edit panes. Drawn from the resource `clients` (src/app/resources/clients.php); the PHP page it replaces
 * is src/features/clients/list-hub.php with assets/js/cp-clients-hub.js, which is not on an app page.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { mountPanes } from './panes.js';
import { People } from './people.js';
import { viewOps, isBare } from './state.js';

/**
 * The person the address opens, in the PHP page's order (cp_view_lead, cp_edit_user, cp_user_id).
 *
 * @param {Object} params The address's query.
 * @return {Object} { kind, id, edit }: id 0 for none.
 */
function addressTarget( params ) {
	const num = ( key ) => parseInt( params[ key ] || '0', 10 ) || 0;
	if ( num( 'cp_view_lead' ) ) {
		return { kind: 'lead', id: num( 'cp_view_lead' ), edit: false };
	}
	const edit = num( 'cp_edit_user' );
	return {
		kind: 'user',
		id: edit || num( 'cp_user_id' ),
		edit: edit > 0,
	};
}

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell tells the
 * person; nothing they see changes).
 *
 * @param {Object} list The list answer.
 * @return {boolean} True when it does.
 */
function keepsScreen( list ) {
	const code = list && ! list.ok && list.error ? list.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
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
	let fromList = false;
	let people = null;
	let panes = null;
	const view = createView( ctx, {
		onNew: () => people && people.openAdd(),
		onRetry: () => load( null ),
	} );

	/**
	 * The first full draw: the panes after the page, and what the address opens.
	 *
	 * @param {Object} results The answers (with `open` the first time).
	 */
	function firstDraw( results ) {
		panes = mountPanes(
			ctx.root.querySelector( '.cp-clients-list-page' ),
			ctx.t
		);
		people = new People( ctx, panes );
		people.openFirst( results.open || null, addressTarget( params ) );
	}

	/**
	 * Asks for the view (and the drawer and the words, the first time) and draws the answer.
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
					viewOps( params, ! people, fromList )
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
		}
		if ( keepsScreen( results.list ) && people ) {
			ctx.setState( 'ready' );
			return;
		}
		view.draw( results.list );
		if ( ! people && results.list.ok ) {
			firstDraw( results );
		}
		remembered( results.list );
		if ( people ) {
			people.markRows();
		}
		ctx.redrawn();
		ctx.setState( results.list.ok ? 'ready' : 'error' );
	}

	/**
	 * A bare visit answered with the remembered view: the address says so, as the PHP page's does.
	 *
	 * @param {Object} list The list answer.
	 */
	function remembered( list ) {
		const meta = list.ok ? list.meta : null;
		if ( ! meta || ! isBare( params ) || ! meta.params ) {
			return;
		}
		const keys = Object.keys( meta.params );
		if ( ! keys.length ) {
			return;
		}
		const url = new URL( ctx.root.ownerDocument.defaultView.location.href );
		keys.forEach( ( key ) =>
			url.searchParams.set( key, meta.params[ key ] )
		);
		ctx.replaceAddress( url.href );
	}

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( people ) {
				people.stop();
			}
			if ( panes ) {
				panes.remove();
			}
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
