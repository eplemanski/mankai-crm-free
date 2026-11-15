/**
 * Calendar (route `calendar`), hosted as it is. The calendar draws itself in the browser with its own scripts
 * (assets/js/cp-cal-page.js and the files it needs, loaded on every app page load); this screen puts the markup PHP
 * prints for it in the mount (the command bar before the `.cp-admin-wrap`, `#cp-cal-app` inside it), binds the bar
 * and starts the calendar on it with the data the PHP page gives it, and stops it when the person leaves. The
 * markup, the bar and the data come from the resource `calendar` (src/app/resources/calendar.php), from the
 * functions the PHP page prints them with (src/features/calendar/calendar-page.php).
 *
 * The Calendar owns the New session dialog (it prints its own copy, as on its PHP page): the router takes the shell's
 * copy out while it is shown and puts it back after (CONTRACT section 5c, "Dialogs a screen owns").
 *
 * WordPress's admin notices go after the calendar's heading (`#cp-cal-app h1`), where common.js puts them on its PHP
 * page load (shell/notices.js), and are kept for the next screen when the person leaves.
 *
 * A screen exports start( ctx ) and answers { stop } (CONTRACT section 4).
 */
import { serverNodes } from '../../kit/pane-host.js';
import { errorState } from '../../kit/error-state.js';
import { writeOp } from '../../kit/list-screen.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { restoreFields } from '../../shell/fields.js';
import { calendarScripts, unsavedGuard } from '../../shell/legacy.js';
import { requestId } from '../../shell/api.js';

const PAGE = { id: 'page', resource: 'calendar', op: 'page' };

/**
 * Calls back once the calendar has drawn its first period: `#cp-cal-body` is no longer busy loading it.
 *
 * @param {Element}  body The calendar's body.
 * @param {Function} done Called once.
 * @return {Function} Stops waiting.
 */
function whenDrawn( body, done ) {
	const win = body.ownerDocument.defaultView;
	let frame = 0;
	const check = () => {
		win.cancelAnimationFrame( frame );
		frame = win.requestAnimationFrame( () => {
			if ( ! body.hasAttribute( 'aria-busy' ) ) {
				watch.disconnect();
				done();
			}
		} );
	};
	const watch = new win.MutationObserver( check );
	watch.observe( body, {
		attributes: true,
		attributeFilter: [ 'aria-busy' ],
	} );
	check();
	return () => {
		win.cancelAnimationFrame( frame );
		watch.disconnect();
	};
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop }.
 */
export function start( ctx ) {
	const doc = ctx.root.ownerDocument;
	const wrap = ctx.root.querySelector( '.cp-admin-wrap' ) || ctx.root;
	const undo = [];
	let stopped = false;

	/**
	 * Puts the calendar in the page and starts it.
	 *
	 * @param {Object} page The `page` answer's data: { bar, body, script }.
	 */
	function host( page ) {
		const bar = serverNodes( page.bar, doc );
		const body = serverNodes( page.body, doc );
		bar.forEach( ( node ) => ctx.root.insertBefore( node, wrap ) );
		wrap.append( ...body );
		// After Back reloads the page: the fields as the person left them, before the calendar reads them.
		restoreFields( ctx.root );
		const layout = doc.getElementById( 'cp-cal-app' );
		const heading = layout ? layout.querySelector( 'h1' ) : null;
		if ( heading ) {
			adoptNotices( heading );
			undo.push( () => releaseNotices( layout ) );
		}
		// In the order the PHP page binds them: the bar's script where the bar is printed, the calendar where
		// its markup ends, then what binds at DOMContentLoaded (the expanding search, the unsaved guards).
		const commandBar = bar.find(
			( node ) => node.id === 'cp-ap-context-command-bar'
		);
		if ( commandBar ) {
			undo.push( calendarScripts.bindBar( commandBar ) );
		}
		const calBody = doc.getElementById( 'cp-cal-body' );
		if (
			! calBody ||
			! calendarScripts.start( page.script, ( url ) =>
				ctx.replaceAddress( url, { follow: false } )
			)
		) {
			ctx.setState( 'error' );
			return;
		}
		undo.push( () => calendarScripts.stop() );
		if ( commandBar ) {
			calendarScripts.bindSearch( commandBar );
		}
		const app = doc.getElementById( 'cp-cal-app' );
		unsavedGuard.start( app );
		undo.push( () => unsavedGuard.stop( app ) );
		undo.push( whenDrawn( calBody, () => ctx.setState( 'ready' ) ) );
	}

	/**
	 * Asks for the page (unless it came with the page load) and hosts it.
	 *
	 * @param {Object|null} first The `page` answer printed with the page.
	 * @return {Promise<void>} Resolves when hosted, or when the screen was left.
	 */
	async function load( first ) {
		ctx.setState( 'loading' );
		let answer = first;
		if ( ! answer ) {
			try {
				answer = await ctx.ask( PAGE );
			} catch {
				return;
			}
		}
		if ( stopped ) {
			return;
		}
		if ( answer.ok ) {
			host( answer.data );
			return;
		}
		wrap.append(
			errorState( ctx, {
				title: ctx.t( 'load_failed' ),
				text: answer.error.message,
				retry: ctx.t( 'retry' ),
				onRetry: () => {
					wrap.lastElementChild.remove();
					load( null );
				},
			} )
		);
		ctx.setState( 'error' );
	}

	// The view a person picks is kept for the next visit, as list-memory.js keeps it on a page loaded here.
	ctx.on( ctx.root, 'click', ( event ) => {
		const button =
			event.target instanceof Element
				? event.target.closest( '.cp-cal-view-btn[data-view]' )
				: null;
		if ( button && ! calendarScripts.viewRemembered() ) {
			const view = button.getAttribute( 'data-view' );
			ctx.ask(
				writeOp( 'calendar', 'view', { view }, requestId() )
			).catch( () => {} );
		}
	} );

	load( ctx.first && ctx.first.page ? ctx.first.page : null );

	return {
		stop() {
			stopped = true;
			undo.splice( 0 )
				.reverse()
				.forEach( ( back ) => back() );
		},
	};
}
