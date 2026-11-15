/**
 * Messages (route `conversations`), hosted as it is. Messages draws itself in the browser with its own scripts (the
 * workspace, the poller and the reply drafts, loaded on every app page load); this screen puts the markup PHP prints for
 * it in the mount, starts the scripts on it and stops them when the person leaves. The markup comes from the resource
 * `conversations` (src/app/resources/conversations.php), from the function the PHP page prints it with
 * (src/features/conversations/staff-workspace.php); the scripts keep their own REST routes.
 *
 * The workspace keeps its own history entries (a thread opened, the tab switched, Back): they are the ones the PHP page
 * writes, and its own listener answers Back and Forward between them. A visit to the same screen with another address
 * (a link to a thread, the Messages item of the top bar) draws it again, as the page load it replaces would.
 *
 * A screen exports start( ctx ) and answers { stop, update, ownsSpot } (CONTRACT section 4).
 */
import { serverNodes } from '../../kit/pane-host.js';
import { errorState } from '../../kit/error-state.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { conversationScripts } from '../../shell/legacy.js';

const PAGE = { id: 'page', resource: 'conversations', op: 'page' };

/**
 * Whether the history entry on show is one the workspace wrote itself (a thread, a tab or a search it opened).
 *
 * @param {Window} win The window.
 * @return {boolean} True when it is.
 */
function ownEntry( win ) {
	const state = win.history.state;
	return Boolean(
		state && 'object' === typeof state && 'conversation' in state
	);
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update, ownsSpot }.
 */
export function start( ctx ) {
	const doc = ctx.root.ownerDocument;
	const wrap = ctx.root.querySelector( '.cp-admin-wrap' ) || ctx.root;
	const undo = [];
	let stopped = false;
	let visit = 0;

	/**
	 * Takes back what the last draw put in the page: the scripts, then the markup.
	 */
	function unhost() {
		undo.splice( 0 )
			.reverse()
			.forEach( ( back ) => back() );
	}

	/**
	 * Puts the workspace in the page and starts its scripts.
	 *
	 * @param {Object} page The `page` answer's data: { body, poll }.
	 */
	function host( page ) {
		const nodes = serverNodes( page.body, doc );
		wrap.append( ...nodes );
		undo.push( () => nodes.forEach( ( node ) => node.remove() ) );
		// WordPress's admin notices, which common.js moves after the page's first heading on a page load.
		const layout = nodes.find( ( node ) => node.matches?.( '.wrap' ) );
		const heading = layout ? layout.querySelector( 'h1' ) : null;
		if ( layout && heading ) {
			adoptNotices( heading );
			undo.push( () => releaseNotices( layout ) );
		}
		if (
			! conversationScripts.start( page.poll, ( href ) =>
				ctx.navigate( href )
			)
		) {
			ctx.setState( 'error' );
			return;
		}
		undo.push( () => conversationScripts.stop() );
		ctx.setState( 'ready' );
	}

	/**
	 * Asks for the page (unless it came with the page load) and hosts it.
	 *
	 * @param {Object|null} first  The `page` answer printed with the page load.
	 * @param {Object}      params The address's query.
	 * @return {Promise<void>} Resolves when hosted, or when the screen was left.
	 */
	async function load( first, params ) {
		const mine = ++visit;
		ctx.setState( 'loading' );
		let answer = first;
		if ( ! answer ) {
			try {
				answer = await ctx.ask( { ...PAGE, args: params } );
			} catch {
				return;
			}
		}
		if ( stopped || mine !== visit ) {
			return;
		}
		if ( answer.ok ) {
			host( answer.data );
			return;
		}
		const failure = errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: answer.error.message,
			retry: ctx.t( 'retry' ),
			onRetry: () => {
				failure.remove();
				load( null, params );
			},
		} );
		wrap.append( failure );
		undo.push( () => failure.remove() );
		ctx.setState( 'error' );
	}

	load( ctx.first && ctx.first.page ? ctx.first.page : null, ctx.params );

	return {
		// The workspace keeps its list's scroll and its focus itself, as the PHP page does.
		ownsSpot: true,
		// Its own history entries carry the open thread, the tab and the search (ownEntry()): the router keeps them when the
		// entry is left, so Back finds the thread again instead of reloading the workspace (review 6, N2).
		keepsState: true,
		update( params, { how } ) {
			// Back and Forward between the workspace's own entries: its own listener has drawn them already.
			if ( 'pop' === how && ownEntry( doc.defaultView ) ) {
				return Promise.resolve();
			}
			unhost();
			return load( null, params );
		},
		stop() {
			stopped = true;
			unhost();
		},
	};
}
