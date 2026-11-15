/**
 * How the workspace follows its address and its writes, as cp-workspace.js does: a new view of the list
 * (refreshList()), a record opened in the pane (selectRecord()), a record that is gone (handleGone()), no
 * record (postEmptyPane()), and the list and the pane drawn again after a write (cp:ws-refresh). Whatever a
 * move needs is asked in one request.
 */
import { busy } from '../busy.js';
import { toast } from '../feedback.js';
import { argsOf, sameFilters } from './address.js';
import { lightTab, setCounts } from './rail.js';
import { syncStacked } from './motion.js';
import { stampState } from './layout.js';

/**
 * The pane waits for a record: the live region says so, then the loading flower.
 *
 * @param {Object} ws    The workspace.
 * @param {string} title The record's title, when the row gave one.
 */
function paneWaits( ws, title ) {
	say(
		ws,
		title
			? ws.w( 'kit_ws_loading_one', [ title ] )
			: ws.w( 'kit_ws_loading' )
	);
	ws.ui.body.setAttribute( 'aria-busy', 'true' );
	ws.host.wait( ws.w( 'kit_ws_loading' ) );
}

/**
 * Focus on the pane's heading, as cp-workspace.js focusPane() puts it there (a pane with none keeps focus
 * where it is).
 *
 * @param {Object} ws The workspace.
 */
function focusPane( ws ) {
	// As cp-workspace.js focusPane(): the work chrome's title where the layout has one (sessions).
	const heading =
		ws.ui.root.querySelector( '#cp-ws-chrome-title' ) ||
		ws.ui.body.querySelector(
			'h1, .cp-sv-at-glance-head__title, .cp-ws-ptoolbar__title'
		);
	if ( heading ) {
		heading.setAttribute( 'tabindex', '-1' );
		heading.focus( { preventScroll: true } );
	}
}

/**
 * A `pane` answer for the record asked for.
 *
 * @param {Object}  ws     The workspace.
 * @param {number}  id     The record asked for.
 * @param {Object}  answer The answer.
 * @param {boolean} focus  Move focus to the pane.
 */
function paneArrived( ws, id, answer, focus ) {
	ws.ui.body.removeAttribute( 'aria-busy' );
	if ( answer && answer.ok && answer.data.id !== id ) {
		gone( ws, id );
		return;
	}
	if ( answer && ! answer.ok && 'network' === answer.error.code ) {
		answer.error.message = ws.w( 'kit_ws_network' );
	}
	if ( ws.showPane( answer ) ) {
		say( ws, ws.w( 'kit_ws_loaded' ) );
		if ( focus ) {
			focusPane( ws );
		}
	}
}

/**
 * The record is not there any more: its row goes, the person is told, no record is open.
 *
 * @param {Object} ws The workspace.
 * @param {number} id The record.
 */
function gone( ws, id ) {
	const row = ws.ui.rows.el.querySelector(
		'.cp-ws-row[data-ws-row="' + id + '"]'
	);
	if ( row ) {
		row.remove();
	}
	toast( {
		variant: 'error',
		title: ws.w( 'kit_ws_error' ),
		message: ws.w( 'gone' ),
	} );
	noRecord( ws, ws.w( 'gone' ) );
	refreshList( ws, true );
}

/**
 * No record open: the address loses it, the pane says what to do.
 *
 * @param {Object} ws   The workspace.
 * @param {string} text What the pane says.
 */
function noRecord( ws, text ) {
	Object.assign( ws.st, { id: 0, mode: '' } );
	Object.assign( ws.drawn, { id: 0, mode: '' } );
	ws.ctx.replaceAddress( ws.address(), { follow: false } );
	ws.host.empty( text );
	ws.emptied();
	ws.ui.rows.mark( 0 );
	syncStacked( ws.win, ws.ui.root, false );
}

/**
 * The list again, from its top (cp-workspace.js refreshList()).
 *
 * @param {Object}  ws          The workspace.
 * @param {boolean} resetScroll Back to the top of the list.
 * @return {Promise<void>} Resolves when drawn.
 */
export async function refreshList( ws, resetScroll ) {
	const id = ++ws.listAsk;
	listWaits( ws );
	let answer = null;
	try {
		answer = await ws.ctx.ask(
			ws.op(
				'list',
				'list',
				argsOf( ws.st, ws.spec.idParam, { from_list: true } )
			)
		);
	} catch {
		return;
	}
	if ( id === ws.listAsk ) {
		showList( ws, answer );
		if ( resetScroll ) {
			ws.ui.listScroll.scrollTop = 0;
		}
	}
}

/**
 * Opens a record in the pane.
 *
 * @param {Object} ws      The workspace.
 * @param {number} id      The record.
 * @param {Object} options { title, focus }.
 * @return {Promise<void>} Resolves when drawn.
 */
export async function selectRecord( ws, id, options = {} ) {
	const turn = ++ws.shown;
	paneWaits( ws, options.title || '' );
	let answer = null;
	try {
		answer = await ws.ctx.ask(
			ws.op(
				'pane',
				'pane',
				argsOf( Object.assign( {}, ws.st, { id } ), ws.spec.idParam )
			)
		);
	} catch {
		return;
	}
	if ( turn === ws.shown ) {
		paneArrived( ws, id, answer, false !== options.focus );
	}
}

/**
 * A new query for the same route. A move the screen made itself and Back and Forward change the list and
 * the pane as cp-workspace.js does; a link from elsewhere (the top bar's Quotes) is drawn as its page load.
 *
 * @param {Object} ws   The workspace.
 * @param {Object} next The address's state.
 * @param {Object} mine The screen's own move ({ resetScroll, focus, title }), or null.
 * @param {string} how  push, replace or pop.
 * @return {Promise<void>} Resolves when drawn.
 */
export async function applyUpdate( ws, next, mine, how ) {
	if ( ! ws.ui ) {
		return ws.start( null );
	}
	if ( ! mine && 'pop' !== how ) {
		return fresh( ws );
	}
	const before = ws.drawn;
	ws.drawn = Object.assign( {}, next );
	Object.assign( ws.st, next );
	const filters = ! sameFilters( next, before );
	const selection = next.id !== before.id || next.mode !== before.mode;
	lightTab( ws.ui.rail.strip, ws.st );
	if ( ws.ui.rail.input.value !== ws.st.search ) {
		ws.ui.rail.input.value = ws.st.search;
	}
	if ( 'pop' === how ) {
		ws.reveal();
	}
	const ops = [];
	const listTurn = filters ? ++ws.listAsk : 0;
	if ( filters ) {
		listWaits( ws );
		ops.push(
			ws.op(
				'list',
				'list',
				argsOf( ws.st, ws.spec.idParam, { from_list: true } )
			)
		);
	}
	const paneTurn = selection && ws.st.id ? ++ws.shown : 0;
	if ( selection ) {
		ws.ui.rows.mark( ws.st.id );
		syncStacked( ws.win, ws.ui.root, Boolean( ws.st.id ) );
		if ( paneTurn ) {
			paneWaits( ws, mine ? mine.title : '' );
			ops.push(
				ws.op( 'pane', 'pane', argsOf( ws.st, ws.spec.idParam ) )
			);
		} else {
			ws.shown++;
			ws.host.empty( ws.w( 'select_prompt' ) );
			ws.emptied();
		}
	}
	await drawMove( ws, ops, { listTurn, paneTurn, mine, how } );
}

/**
 * Asks for what a move needs and draws it.
 *
 * @param {Object} ws    The workspace.
 * @param {Array}  ops   The operations ([] when nothing is asked).
 * @param {Object} turns { listTurn, paneTurn, mine, how }.
 * @return {Promise<void>} Resolves when drawn.
 */
async function drawMove( ws, ops, turns ) {
	let results = {};
	if ( ops.length ) {
		ws.ctx.setState( 'loading' );
		try {
			results = await ws.ctx.ask( ops );
		} catch {
			return;
		}
	}
	const saved = ws.scrolls.get( ws.win.location.href );
	if ( turns.listTurn && turns.listTurn === ws.listAsk ) {
		showList( ws, results.list );
		if ( turns.mine && turns.mine.resetScroll ) {
			ws.ui.listScroll.scrollTop = 0;
		}
	}
	if ( 'pop' === turns.how && undefined !== saved ) {
		ws.ui.listScroll.scrollTop = saved;
	}
	if ( turns.paneTurn && turns.paneTurn === ws.shown ) {
		paneArrived(
			ws,
			ws.st.id,
			results.pane,
			Boolean( turns.mine && turns.mine.focus )
		);
	}
	ws.ctx.setState( 'ready' );
}

/**
 * A link to the list from elsewhere: drawn as a page load draws it (its remembered view, the record it
 * opens on), on the page already there.
 *
 * @param {Object} ws The workspace.
 * @return {Promise<void>} Resolves when drawn.
 */
async function fresh( ws ) {
	const args = ws.addressArgs();
	const turn = ++ws.shown;
	const listTurn = ++ws.listAsk;
	ws.ctx.setState( 'loading' );
	let results = null;
	try {
		results = await ws.ctx.ask( [
			ws.op(
				'list',
				'list',
				Object.assign( {}, args, { from_list: false } )
			),
			ws.op( 'pane', 'pane', args ),
		] );
	} catch {
		return;
	}
	if ( turn !== ws.shown || listTurn !== ws.listAsk || ! results.list.ok ) {
		ws.ctx.setState( results.list.ok ? 'ready' : 'error' );
		return;
	}
	const meta = results.list.meta;
	ws.adopt( meta );
	stampState( ws.ui.root, ws.st );
	ws.ui.rail.input.value = ws.st.search;
	showList( ws, results.list );
	ws.showPane( results.pane );
	ws.ui.listScroll.scrollTop = 0;
	ws.afterFirst( meta );
	ws.ctx.setState( 'ready' );
}

/**
 * A write from the pane, then the list's first page and (unless the record went) its pane, in one
 * request. The control is busy until the answer; the action keeps its request id until a definitive
 * answer, so trying it again never writes twice. After a stale version or a record that is gone, the list
 * and the pane are asked again.
 *
 * @param {Object} ws      The workspace.
 * @param {string} name    The write operation.
 * @param {Object} args    Its arguments (id, version and its own).
 * @param {Object} options { control, removes: the write takes the record away }. An answer with `data.confirm` (the
 *                         write asked for a yes first and changed nothing) leaves the list and the pane as they are.
 * @return {Promise<Object|null|undefined>} The write's answer; null when the screen has gone, undefined
 *                                          when the control was busy.
 */
export async function runWrite( ws, name, args, options = {} ) {
	// The action is its name, its record and what it sends: a Save of changed notes after a lost answer is a new
	// action, never answered with the first one's kept answer (review 4, finding 1).
	const key = JSON.stringify( [ name, args.id ] );
	const ops = [
		ws.op(
			'write',
			name,
			Object.assign( {}, args, { request_id: ws.ids.of( key, args ) } )
		),
		ws.op(
			'list',
			'list',
			argsOf( ws.st, ws.spec.idParam, { from_list: true } )
		),
	];
	if ( ! options.removes ) {
		ops.push( ws.op( 'pane', 'pane', argsOf( ws.st, ws.spec.idParam ) ) );
	}
	const results = await busy( options.control || null, () =>
		ws.ctx.ask( ops ).catch( () => null )
	);
	if ( ! results ) {
		return results;
	}
	const answer = results.write;
	ws.ids.settle( key, answer );
	if ( ! answer.ok ) {
		if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
			refreshList( ws, false );
			ws.select( ws.st.id, { focus: false } );
		}
		return answer;
	}
	if ( answer.data && answer.data.confirm ) {
		// The write only asked first (a change the client hears about): nothing was changed, so nothing is drawn again.
		return answer;
	}
	++ws.listAsk;
	showList( ws, results.list );
	if ( answer.data.removed && answer.data.id === ws.st.id ) {
		noRecord( ws, ws.w( 'select_prompt' ) );
	} else if ( results.pane && answer.data.id === ws.st.id ) {
		ws.shown++;
		paneArrived( ws, ws.st.id, results.pane, false );
	}
	return answer;
}

/**
 * The list's first page and the open record's pane again, in one request, after something outside the
 * workspace changed them (a payment recorded in the shell's Record payment form): cp-workspace.js
 * refreshList() and selectRecord() on cp:payment-created and cp:ws-refresh. The list keeps its scroll.
 *
 * @param {Object} ws The workspace.
 * @return {Promise<void>} Resolves when drawn.
 */
export async function refreshAll( ws ) {
	const listTurn = ++ws.listAsk;
	const ops = [
		ws.op(
			'list',
			'list',
			argsOf( ws.st, ws.spec.idParam, { from_list: true } )
		),
	];
	const paneTurn = ws.st.id && 'edit' !== ws.st.mode ? ++ws.shown : 0;
	listWaits( ws );
	if ( paneTurn ) {
		paneWaits( ws, '' );
		ops.push( ws.op( 'pane', 'pane', argsOf( ws.st, ws.spec.idParam ) ) );
	}
	let results = null;
	try {
		results = await ws.ctx.ask( ops );
	} catch {
		return;
	}
	if ( listTurn === ws.listAsk ) {
		showList( ws, results.list );
	}
	if ( paneTurn && paneTurn === ws.shown ) {
		paneArrived( ws, ws.st.id, results.pane, false );
	}
}

/**
 * A list answer drawn as the rail's first page, in place of what was there.
 *
 * @param {Object} ws     The workspace.
 * @param {Object} answer The `list` answer.
 */
function showList( ws, answer ) {
	const { rows, rail } = ws.ui;
	rows.el.removeAttribute( 'aria-busy' );
	rows.el.classList.remove( 'is-loading' );
	if ( ! answer || ! answer.ok ) {
		return;
	}
	rows.show( answer.data, answer.meta );
	setCounts( rail.strip, answer.meta.views );
	rows.mark( ws.st.id );
}

/**
 * The list waits for its next view (cp-workspace.js refreshList()).
 *
 * @param {Object} ws The workspace.
 */
function listWaits( ws ) {
	ws.ui.rows.el.setAttribute( 'aria-busy', 'true' );
	ws.ui.rows.el.classList.add( 'is-loading' );
}

/**
 * Words for the polite live region.
 *
 * @param {Object} ws   The workspace.
 * @param {string} text What to say.
 */
function say( ws, text ) {
	ws.ui.live.textContent = text || '';
}
