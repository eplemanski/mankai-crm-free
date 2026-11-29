/**
 * Client Galleries (route `galleries`, the card grid): every gallery as a card, the stage tabs switching in place,
 * the search and the filters panel, Select with its bulk delete (picking.js), and the New gallery dialog. Drawn from
 * the resource `galleries` (src/app/resources/galleries.php); the PHP page it replaces is src/features/galleries/
 * (list-view.php, renderer.php, bulk-delete.php, new-gallery.php). A card opens the gallery's editor (./editor/) in place,
 * and Close, Back and Forward come back to the list the same way: one screen, two views (start() below).
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createPicking } from './picking.js';
import { requestId } from '../../shell/wire.js';
import { editorOps } from './editor/ops.js';

const RESOURCE = 'galleries';

/**
 * The view's arguments: the address's query, without the renderer switch.
 *
 * @param {Object}  params   The address's query.
 * @param {boolean} fromList Asked from the list itself (Clear filters, a filter, its own link).
 * @return {Object} The `list` operation's arguments.
 */
function listArgs( params, fromList ) {
	const args = Object.assign( {}, params );
	delete args.mankai_app;
	if ( fromList ) {
		args.from_list = true;
	}
	return args;
}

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
 * The operations for a view: the list, and the words and the dialog the first time.
 *
 * @param {Object} s The screen's state.
 * @return {Object[]} The operations.
 */
function viewOps( s ) {
	const ops = [
		{
			id: 'list',
			resource: RESOURCE,
			op: 'list',
			args: listArgs( s.params, s.fromList ),
		},
	];
	if ( ! s.haveWords ) {
		ops.push( { id: 'strings', resource: RESOURCE, op: 'strings' } );
		ops.push( { id: 'dialog', resource: RESOURCE, op: 'dialog' } );
	}
	return ops;
}

/**
 * A bare visit answered with the remembered view: the address says so, as list-memory.js makes it on the PHP page,
 * and a reload or Back shows the same view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} s    The screen's state.
 * @param {Object} list The list answer.
 */
function remembered( ctx, s, list ) {
	const view = list.ok ? list.meta.params : null;
	if (
		! view ||
		! Object.keys( view ).length ||
		Object.keys( listArgs( s.params ) ).length
	) {
		return;
	}
	const url = new URL( ctx.root.ownerDocument.defaultView.location.href );
	Object.entries( view ).forEach( ( [ name, value ] ) =>
		url.searchParams.set( name, value )
	);
	ctx.replaceAddress( url.href );
	s.params = Object.assign( {}, view );
}

/**
 * A stage tab was chosen: the address says so, as list-tabs.js writes it, and the view is remembered, as
 * list-memory.js remembers it on the PHP page (the list is asked only for that, and answers unchanged).
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} s   The screen's state.
 * @param {string} key The stage ('' for all).
 */
function chooseTab( ctx, s, key ) {
	const url = new URL( ctx.root.ownerDocument.defaultView.location.href );
	const params = Object.assign( {}, s.params );
	delete params.cp_gal_stage;
	if ( key ) {
		url.searchParams.set( 'cp_gal_stage', key );
		params.cp_gal_stage = key;
	} else {
		url.searchParams.delete( 'cp_gal_stage' );
	}
	ctx.replaceAddress( url.href, { follow: false } );
	s.params = params;
	const args = listArgs( params, true );
	args.if_version = s.current ? s.current.meta.version : '';
	ctx.ask( [ { id: 'list', resource: RESOURCE, op: 'list', args } ] ).catch(
		() => null
	);
}

/**
 * Forgets the one-time notices just drawn, with the screen's own write (CONTRACT section 3): the list read leaves
 * them stored, so a reload before this is sent shows them again, the safe side. A create or deliver that could not
 * redirect left the address to go to (`meta.redirect`): it is forgotten first, then followed, as the PHP list does.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list answer.
 */
function forgetNotices( ctx, list ) {
	const meta = list.ok ? list.meta : {};
	const names = ( meta.notices || [] ).map( ( one ) => one.name );
	if ( meta.redirect ) {
		names.push( 'redirect' );
	}
	if ( names.length ) {
		const sent = ctx
			.ask( [
				{
					id: 'seen',
					resource: RESOURCE,
					op: 'notices_seen',
					args: { names, request_id: requestId() },
				},
			] )
			.catch( () => null );
		if ( meta.redirect ) {
			sent.then( () =>
				ctx.root.ownerDocument.defaultView.location.assign(
					meta.redirect
				)
			);
		}
	}
}

/**
 * The New gallery dialog opens by itself, once, for an address that asks for it (`cp_add_gallery=1`: the Overview's
 * Quick actions, the New menu), as the PHP page opens it. Not after a failed create, which posts to that same address:
 * its error notice is seen first (the PHP page does not open it for a POST).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} s    The screen's state.
 * @param {Object} list The list answer.
 */
function openNewByAddress( ctx, s, list ) {
	const asked = s.params.cp_add_gallery;
	const failed = ( ( list.ok && list.meta.notices ) || [] ).some(
		( one ) => 'create_error' === one.name
	);
	if ( s.opened || ! list.ok || ! asked || '0' === asked || failed ) {
		return;
	}
	const win = ctx.root.ownerDocument.defaultView;
	if ( s.dialog && win.mankaiChoiceDialog ) {
		s.opened = true;
		win.mankaiChoiceDialog.open( s.dialog.data.id );
	}
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
function startList( ctx ) {
	const s = {
		params: ctx.params,
		asked: 0,
		haveWords: false,
		fromList: false,
		drawn: false,
		dialog: null,
		current: null,
	};
	let view = null;

	const show = ( list, fresh, dialog ) => {
		s.asked++;
		if ( dialog && dialog.ok ) {
			s.dialog = dialog;
		}
		s.drawn = true;
		s.current = list.ok ? list : s.current;
		view.draw( list, s.dialog, fresh );
		openNewByAddress( ctx, s, list );
		forgetNotices( ctx, list );
		remembered( ctx, s, list );
		ctx.redrawn();
		ctx.setState( list.ok ? 'ready' : 'error' );
	};

	const load = async ( first ) => {
		const id = ++s.asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( viewOps( s ) );
			} catch {
				return; // The screen was left.
			}
		}
		if ( id !== s.asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			s.haveWords = true;
		}
		s.dialog = results.dialog || s.dialog;
		if ( keepsScreen( results.list ) && s.drawn ) {
			ctx.setState( 'ready' );
			return;
		}
		show( results.list );
	};

	const picking = createPicking( {
		ctx,
		resource: RESOURCE,
		current: () => s.current,
		listOp: () => ( {
			id: 'list',
			resource: RESOURCE,
			op: 'list',
			args: listArgs( s.params, true ),
		} ),
		show,
		reload: () => load( null ),
	} );
	view = createView( ctx, {
		onRetry: () => load( null ),
		onTab: ( key ) => chooseTab( ctx, s, key ),
		onDrawn: picking.bind,
	} );

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			s.asked++;
			picking.stop();
			view.remove();
		},
		update( next ) {
			s.params = next;
			s.fromList = true; // A new view of this list, asked on the list itself.
			return load( null );
		},
		refresh: () => load( null ),
	};
}

/**
 * Starts the editor. Its code is a chunk of its own, fetched when an address names a gallery. Reached in place, its
 * gallery is asked for now, in the same tick as the screen starts, so the ask goes in one request with the shell's
 * `scripts` operation (CONTRACT section 5c) instead of a second one after the chunk has come.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, refresh }.
 */
function startEditor( ctx ) {
	let running = null;
	let stopped = false;
	const pending =
		ctx.first && ctx.first.editor
			? null
			: ctx.ask( editorOps( ctx.params ) );
	if ( pending ) {
		pending.catch( () => null ); // Left before the chunk came: nobody waits for it.
	}
	import( './editor/index.js' ).then( ( editor ) => {
		running = stopped ? null : editor.startEditor( ctx, pending );
	} );
	return {
		stop() {
			stopped = true;
			if ( running ) {
				running.stop();
			}
		},
		refresh: () => running && running.refresh(),
	};
}

/**
 * A context for one view of the screen (the list, or one gallery's editor): the address and the answers printed with
 * the page are the view's own, and the listeners it puts on the document or the window go when the view does, so the
 * screen can change from the list to an editor and back without leaving any behind.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {Object}      params The address's query for this view.
 * @param {Object|null} first  The answers printed with the page, for the view the page was loaded on; null after.
 * @return {{ctx: Object, release: Function}} The view's context, and what ends its listeners.
 */
function viewContext( ctx, params, first ) {
	const ended = new AbortController();
	const view = Object.create( ctx );
	view.params = params;
	view.first = first;
	view.on = ( target, type, handler, options ) =>
		ctx.on(
			target,
			type,
			handler,
			Object.assign(
				{},
				'boolean' === typeof options ? { capture: options } : options,
				{ signal: ended.signal }
			)
		);
	return { ctx: view, release: () => ended.abort() };
}

/**
 * Starts the screen: the list, or the gallery's editor when the address names one; both are reached and left in
 * place, by a visit to the same route with another query (Close, Back, a card).
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update, refresh }.
 */
export function start( ctx ) {
	let view = null;

	const open = ( params, first ) => {
		const made = viewContext( ctx, params, first );
		// An address that names a gallery the list's own answer says is not there (the page printed the list instead) is the list: the editor would page-load to the same address, over and over.
		const missing = Boolean(
			first && first.list && first.list.ok && ! first.list.meta.editor
		);
		const id = missing ? 0 : Number( params.cp_edit_gallery ) || 0;
		view = {
			id,
			release: made.release,
			shown: id ? startEditor( made.ctx ) : startList( made.ctx ),
		};
	};
	const close = () => {
		const ending = view;
		view = null;
		if ( ending ) {
			ending.shown.stop();
			ending.release();
		}
	};

	open( ctx.params, ctx.first );

	return {
		stop: close,
		update( next ) {
			const id = Number( next.cp_edit_gallery ) || 0;
			if ( view && view.id === id ) {
				// The same gallery's editor (an address that only adds a fragment or a flag), or the list with another query.
				return id ? null : view.shown.update( next );
			}
			close();
			open( next, null );
			return null;
		},
		refresh: () => view && view.shown.refresh(),
	};
}
