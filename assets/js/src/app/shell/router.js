/**
 * Moving between screens without a page load, keeping everything a page load gave: the address
 * and Back and Forward in step, the scroll position and focus, the title, the body class, the
 * route's stylesheets and the top bar's current section.
 *
 * Only a plain click on a link to a route in mankaiApp.screens (or a GET form that submits to
 * one) is drawn in place, and only when the two routes share the shell (equal shell keys), the
 * target has its stylesheet bundle, and the address asks nothing the target does not read (no
 * query key outside its params). Anything else, and anything that fails on the way (a chunk, a
 * stylesheet or a reused script that does not load, a screen that throws, an answer from another
 * plugin version), is an ordinary page load of the same address: never a dead click.
 *
 * A screen adds listeners and timers only through ctx.on() and ctx.timer(): the router removes
 * them when the screen stops, and counts() says what is still there.
 *
 * A screen is a module exporting start( ctx ), which answers { stop, update? }. stop() is always
 * called before the next screen starts. update( params, { how } ), when given, takes a new query for
 * the same route (a filter, a page) without a restart (how: push, replace or pop); without it the
 * screen is restarted.
 */

import { inPlace, formAddress, readAddress } from './address.js';
import {
	swapBodyClass,
	loadSheets,
	missingScripts,
	markNav,
	setTitle,
	announce,
} from './page.js';
import {
	announceRedraw,
	confirmChoice,
	refitTopNav,
	unsavedGuard,
} from './legacy.js';
import { applyFrame, carryAddress } from './frame.js';
import { createSlots } from './slots.js';
import { ownedDialogs } from './owned-dialogs.js';
import { placeNotices, releaseNotices } from './notices.js';
import { hostedScripts } from './hosted.js';

const READY_WAIT = 4000;

/**
 * Whether a click is a plain left click the page should handle.
 *
 * @param {MouseEvent} event The click.
 * @return {boolean} True when no key or other button changes what it does.
 */
function plainClick( event ) {
	return (
		! event.defaultPrevented &&
		0 === event.button &&
		! event.metaKey &&
		! event.ctrlKey &&
		! event.shiftKey &&
		! event.altKey
	);
}

/**
 * The link a click is on, when the router may take it.
 *
 * @param {Event} event The click.
 * @return {HTMLAnchorElement|null} The link.
 */
function clickedLink( event ) {
	const target = event.target instanceof Element ? event.target : null;
	const link = target ? target.closest( 'a[href]' ) : null;
	if (
		! link ||
		link.hasAttribute( 'download' ) ||
		( link.target && '_self' !== link.target )
	) {
		return null;
	}
	return link;
}

/**
 * A promise that resolves the next time a screen says it is ready or failed, or after a wait.
 *
 * @param {Function[]} waiters The screen's list of waiters.
 * @return {Promise<void>} The promise.
 */
function whenSettled( waiters ) {
	return new Promise( ( done ) => {
		let timer = 0;
		const finish = () => {
			clearTimeout( timer ); // The wait is not left running once the screen has answered.
			done();
		};
		timer = setTimeout( finish, READY_WAIT );
		waiters.push( finish );
	} );
}

/**
 * The router. createRouter() makes one.
 */
class Router {
	/**
	 * @param {Object}   deps
	 * @param {Object}   deps.config        window.mankaiApp.
	 * @param {Window}   deps.win           The window.
	 * @param {Element}  deps.mount         The element screens draw in.
	 * @param {Function} deps.importScreen  ( chunkUrl ) => Promise<module>.
	 * @param {Function} deps.context       ( parts ) => the ctx a screen gets (adds base, ask, t, store).
	 * @param {Function} deps.t             Words.
	 * @param {Function} deps.screenScripts ( route ) => Promise<{ page, scripts }>: a screen's reused scripts.
	 * @param {Function} deps.runScripts    ( entries ) => Promise: runs them (kit/pane-host.js runScripts()).
	 * @param {Object}   deps.table         { pending(), wait() }: the table of screens (shell/table.js) while it has not
	 *                                      arrived; wait() asks for it at once if it was not asked for yet.
	 * @param {Function} deps.shown         ( route, screen ): told what a started screen answered (shell/visit.js).
	 */
	constructor( deps ) {
		this.deps = deps;
		this.config = deps.config;
		this.win = deps.win;
		this.doc = deps.win.document;
		this.mount = deps.mount;
		this.dialogs = ownedDialogs( this.doc, deps.mount );
		this.current = null;
		this.forgetHosted = () => {}; // Takes the screen on show off the update list (shell/hosted.js).
		this.visit = 0;
		this.stale = false;
		this.kept = new Set();
		this.shownAt = deps.win.location.href;
		this.onClick = this.onClick.bind( this );
		this.onSubmit = this.onSubmit.bind( this );
		this.onPop = this.onPop.bind( this );
		this.onUnload = this.onUnload.bind( this );
		this.navigate = this.navigate.bind( this );
	}

	/**
	 * A route's entry in mankaiApp.screens.
	 *
	 * @param {string} route The route.
	 * @return {Object} { chunk, css, bodyClass, title, navAlso }.
	 */
	screenOf( route ) {
		return this.config.screens[ route ] || {};
	}

	/**
	 * Sets the mount's state, which the comparison tool and the tests wait on.
	 *
	 * @param {string} state loading, ready or error.
	 */
	setState( state ) {
		if ( 'ready' === state ) {
			placeNotices( this.mount );
		}
		this.mount.setAttribute( 'data-mankai-app-state', state );
	}

	/**
	 * Gives up on drawing in place: the browser loads the address.
	 *
	 * @param {string} href The address.
	 */
	pageLoad( href ) {
		this.win.location.assign( href );
	}

	/**
	 * Whether the screen on show has unsaved changes.
	 *
	 * @return {boolean} True when it has.
	 */
	dirty() {
		return Boolean(
			this.current && this.current.guards.some( ( check ) => check() )
		);
	}

	/**
	 * Whether the screen on show may be left: asks when it has unsaved changes.
	 *
	 * @return {Promise<boolean>} True to go on.
	 */
	async mayLeave() {
		if ( ! this.dirty() ) {
			// A guarded panel the shell holds outside the screen (a reply typed in Today's Tasks): a page load
			// would have asked about it too, through the browser.
			for ( const root of this.doc.querySelectorAll(
				'[data-cp-unsaved-guard]'
			) ) {
				if (
					! this.mount.contains( root ) &&
					! ( await unsavedGuard.mayLeave( root ) )
				) {
					return false;
				}
			}
			return true;
		}
		const t = this.deps.t;
		return confirmChoice( {
			title: t( 'unsaved_title' ),
			message: t( 'unsaved_text' ),
			confirmLabel: t( 'unsaved_leave' ),
			cancelLabel: t( 'unsaved_stay' ),
			danger: true,
		} );
	}

	/**
	 * What scrolls the screen: the mount itself or its nearest ancestor that scrolls (the CRM shell
	 * scrolls its content area, main#cp-admin-main, which is the mount), else the document.
	 *
	 * @return {Element} The scrolling element.
	 */
	scroller() {
		for (
			let el = this.mount;
			el && el !== this.doc.body;
			el = el.parentElement
		) {
			if (
				/(auto|scroll)/.test(
					this.win.getComputedStyle( el ).overflowY
				)
			) {
				return el;
			}
		}
		return this.doc.scrollingElement || this.doc.documentElement;
	}

	/**
	 * Notes where the person is on the page now, in its history entry, for Back to return to.
	 */
	saveSpot() {
		const focused = this.doc.activeElement;
		const link =
			focused && this.mount.contains( focused )
				? focused.closest( 'a[href]' )
				: null;
		this.win.history.replaceState(
			// Only the app's own keys: another script's state on an app entry would make that script
			// answer Back too (live-list.js reloads its regions for an entry marked cpLive). A hosted
			// screen whose own script writes history entries (Marketing's preview, Messages' threads)
			// says so with keepsState, and its keys stay beside the app's.
			{
				...this.keptState(),
				mankaiApp: 1,
				scroll: this.scroller().scrollTop,
				focus: link ? link.getAttribute( 'href' ) : '',
			},
			''
		);
	}

	/**
	 * The current entry's state the screen on show keeps (keepsState), or nothing.
	 *
	 * @return {Object} The state's own keys, or {}.
	 */
	keptState() {
		const state = this.win.history.state;
		return this.current &&
			this.current.screen.keepsState &&
			state &&
			'object' === typeof state
			? state
			: {};
	}

	/**
	 * Puts the scroll position and focus back (Back, Forward), or starts at the top with nothing
	 * focused (a new visit), as a page load does.
	 *
	 * @param {Object|null} spot The history entry's state for Back and Forward, null for a new visit.
	 */
	restoreSpot( spot ) {
		if ( spot ) {
			this.scroller().scrollTop = Number( spot.scroll ) || 0;
			const link = spot.focus
				? [ ...this.mount.querySelectorAll( 'a[href]' ) ].find(
						( a ) => a.getAttribute( 'href' ) === spot.focus
					)
				: null;
			if ( link ) {
				link.focus( { preventScroll: true } );
			}
			return;
		}
		this.scroller().scrollTop = 0;
		// As after a page load: nothing focused (the next Tab starts at the top of the page). The new
		// page's title is announced (page.js announce()); moving focus to the heading would be a change
		// the PHP page does not have, made on both together or not at all (review should-fix 16).
		const focused = this.doc.activeElement;
		if ( focused && focused !== this.doc.body && focused.blur ) {
			focused.blur();
		}
	}

	/**
	 * Empties the mount of what screens drew, keeping what PHP printed into it for every route
	 * (noted when the router started), in the mount and inside its wrappers.
	 */
	clearMount() {
		const drop = ( parent ) =>
			[ ...parent.childNodes ].forEach( ( node ) => {
				if ( ! this.kept.has( node ) ) {
					// A guard a screen's markup bound (a pane, an editor) lets go of the document and the window.
					if ( 1 === node.nodeType ) {
						unsavedGuard.stop( node );
					}
					node.remove();
				} else if ( 1 === node.nodeType ) {
					drop( node );
				}
			} );
		drop( this.mount );
	}

	/**
	 * Stops the screen on show.
	 */
	stopCurrent() {
		const leaving = this.current;
		if ( ! leaving ) {
			return;
		}
		this.current = null;
		this.forgetHosted();
		leaving.controller.abort();
		leaving.listeners
			.splice( 0 )
			.forEach( ( [ target, type, handler, options ] ) =>
				target.removeEventListener( type, handler, options )
			);
		leaving.timers.splice( 0 ).forEach( ( id ) => {
			this.win.clearTimeout( id );
			this.win.clearInterval( id );
		} );
		// The guards the screen's markup bound give back their listeners before the screen takes its markup away
		// (a screen's stop() may remove its own dialogs before the mount is cleared).
		unsavedGuard.stop( this.mount );
		releaseNotices( this.mount ); // Kept for the next screen's heading (shell/notices.js).
		try {
			if ( leaving.screen && 'function' === typeof leaving.screen.stop ) {
				leaving.screen.stop();
			}
		} catch ( error ) {
			this.win.console.error( error );
		}
	}

	/**
	 * A screen's listener. One on something that outlives the screen (the window, the document, the
	 * mount, <body>) is kept to be removed when it stops; one on an element the screen drew goes with
	 * that element.
	 *
	 * @param {Object}      entry   The screen's entry.
	 * @param {EventTarget} on      Where.
	 * @param {string}      type    The event.
	 * @param {Function}    handler The handler.
	 * @param {Object}      options addEventListener's options.
	 */
	listen( entry, on, type, handler, options ) {
		on.addEventListener( type, handler, options );
		// A listener with an abort signal of its own is let go by that signal (a part of a screen that stops before the screen does).
		const own = Boolean( options && options.signal );
		const lasting =
			! own &&
			( ! ( on instanceof this.win.Element ) ||
				on === this.mount ||
				on === this.doc.body ||
				on === this.doc.documentElement );
		if ( lasting ) {
			entry.listeners.push( [ on, type, handler, options ] );
		}
	}

	/**
	 * A screen's timer, cleared when it stops; a one-off leaves the count once it has run.
	 *
	 * @param {Object}   entry  The screen's entry.
	 * @param {Function} run    What to run.
	 * @param {number}   ms     When.
	 * @param {boolean}  repeat Every ms (an interval).
	 * @return {number} The timer's id.
	 */
	time( entry, run, ms, repeat ) {
		if ( repeat ) {
			const every = this.win.setInterval( run, ms );
			entry.timers.push( every );
			return every;
		}
		const once = this.win.setTimeout( () => {
			const at = entry.timers.indexOf( once );
			if ( at >= 0 ) {
				entry.timers.splice( at, 1 );
			}
			run();
		}, ms );
		entry.timers.push( once );
		return once;
	}

	/**
	 * The context a screen gets.
	 *
	 * @param {Object} entry  The screen's entry (route, params, controller, guards, waiters).
	 * @param {Object} target { route, params, url }.
	 * @param {Object} first  Results printed with the page, or null.
	 * @return {Object} The ctx.
	 */
	context( entry, target, first ) {
		const signal = entry.controller.signal;
		return this.deps.context( {
			root: this.mount,
			route: target.route,
			params: target.params,
			first,
			signal,
			// A screen that has stopped no longer moves the person or touches the address.
			navigate: ( href, options ) =>
				signal.aborted
					? Promise.resolve()
					: this.navigate( href, options ),
			setState: ( state ) => {
				if ( ! signal.aborted ) {
					this.setState( state );
					if ( 'loading' !== state ) {
						entry.waiters.splice( 0 ).forEach( ( done ) => done() );
					}
				}
			},
			guard: ( check ) => entry.guards.push( check ),
			redrawn: () => announceRedraw( this.win.location.href ),
			on: ( on, type, handler, options ) =>
				this.listen( entry, on, type, handler, options ),
			timer: ( run, ms, repeat ) => this.time( entry, run, ms, repeat ),
			// The address after a save, as a page's redirect would leave it, without a visit: the
			// current history entry changes, nothing is asked or drawn. With { follow: false } it is the
			// address a page's own script writes with history.replaceState() (the workspace's open
			// record): what the page load built from the old address stays as it was.
			replaceAddress: ( href, options = {} ) => {
				if ( signal.aborted ) {
					return;
				}
				const url = new URL( href, this.win.location.href );
				this.win.history.replaceState( { mankaiApp: 1 }, '', url.href );
				entry.url = url.href;
				if ( false !== options.follow ) {
					this.follow( url.href );
				}
			},
			kit: this.deps.kit || {},
			kitVersion: this.deps.kitVersion || '',
			slots: createSlots( {
				lists:
					this.screenOf( target.route ).slots ||
					( this.deps.slots || {} )[ target.route ] ||
					{},
				doc: this.doc,
				kit: this.deps.kit || {},
				load: ( url ) => this.deps.importScreen( url ),
				isOn: () => ! signal.aborted,
				onError: ( error ) => this.win.console.error( error ),
			} ),
		} );
	}

	/**
	 * Starts a screen in the mount.
	 *
	 * @param {Object}      mod    The screen's module.
	 * @param {Object}      target { route, params, url }.
	 * @param {Object|null} first  Results printed with the page.
	 * @param {Promise}     ready  The screen's reused scripts have run (screenScripts()): its answers wait for them.
	 * @return {Promise<void>} Resolves when the screen says it is ready (or failed), or after a wait.
	 */
	startScreen( mod, target, first, ready = null ) {
		const entry = {
			route: target.route,
			params: target.params,
			url: target.url.href,
			controller: new AbortController(),
			guards: [],
			waiters: [],
			listeners: [],
			timers: [],
			screen: {},
		};
		const settled = whenSettled( entry.waiters );
		const ctx = this.context( entry, target, first );
		if ( ready ) {
			// An answer reaches the screen once its scripts have run, as on a page load (they run before it draws).
			const ask = ctx.ask;
			ctx.ask = ( ...args ) =>
				ask( ...args ).then( ( answer ) =>
					ready.then(
						() => answer,
						() => answer
					)
				);
		}
		this.current = entry;
		// Every screen on show is on the update list: a tab found on an old build stops it the way leaving does, its
		// markup left where it is (CONTRACT section 3, "Hosted old scripts in a tab left open across an update").
		this.forgetHosted = hostedScripts.add( () => this.stopCurrent() );
		this.setState( 'loading' );
		try {
			entry.screen = mod.start( ctx ) || {};
			this.deps.shown?.( target.route, entry.screen ); // Visit memory (shell/visit.js).
		} catch ( error ) {
			this.setState( 'error' );
			throw error;
		}
		return settled;
	}

	/**
	 * Records the visit in the history.
	 *
	 * @param {string} how push, replace or pop.
	 * @param {URL}    url The address.
	 */
	record( how, url ) {
		// The renderer switch the page was loaded with (mankai_app, CONTRACT section 1) stays in the address
		// of an in-place visit, so Back after a page load elsewhere comes back to the same renderer.
		const now = new URL( this.win.location.href ).searchParams.get(
			'mankai_app'
		);
		if ( null !== now && ! url.searchParams.has( 'mankai_app' ) ) {
			url.searchParams.set( 'mankai_app', now );
		}
		if ( 'push' === how ) {
			this.win.history.pushState( { mankaiApp: 1 }, '', url.href );
		} else if ( 'replace' === how ) {
			this.win.history.replaceState( { mankaiApp: 1 }, '', url.href );
		}
	}

	/**
	 * What outside the mount was built from the address follows it (shell/frame.js carryAddress), where
	 * the PHP page would have built it again: a visit to another route (a page load there) and a save
	 * (its redirect). A new view of the same list does not: on the PHP page live-list.js swaps the list
	 * in place and leaves them as the page load built them.
	 *
	 * @param {string} href The new address.
	 */
	follow( href ) {
		carryAddress( this.doc, this.shownAt, href, this.config.base );
		this.shownAt = href;
	}

	/**
	 * A visit to the same route with a new query, handed to the screen on show.
	 *
	 * @param {Object} target { route, params, url }.
	 * @param {string} how    push, replace or pop.
	 * @param {Object} spot   The entry's state for pop.
	 */
	updateInPlace( target, how, spot ) {
		const entry = this.current;
		this.record( how, target.url );
		entry.params = target.params;
		entry.url = target.url.href;
		const settled = whenSettled( entry.waiters );
		// A screen that cannot take the new query is left by a page load, never a dead click.
		const fail = ( error ) => {
			this.win.console.error( error );
			this.pageLoad( target.url.href );
		};
		try {
			// How the query came (a click, a replaced entry, Back or Forward): a screen that keeps its own
			// history-like state (the workspace's open record) answers Back as the PHP page does.
			Promise.resolve(
				entry.screen.update( target.params, { how } )
			).catch( fail );
		} catch ( error ) {
			fail( error ); // The page is going; a spot put back meanwhile does no harm.
		}
		// A screen that keeps its own place on Back and Forward (the workspace, as cp-workspace.js keeps
		// its list's scroll and leaves focus where it is) says so with ownsSpot.
		if ( spot && ! entry.screen.ownsSpot ) {
			// After the new view is drawn: a scroll position put back on the old one would be cut
			// to its height.
			settled.then( () => this.restoreSpot( spot ) );
		}
	}

	/**
	 * Loads the reused scripts a screen names that this page does not have (src/app/screen-scripts.php): they load
	 * only where their screen is drawn. Rejects, and so makes the visit a page load, when they need the page around
	 * them (the media library's templates) or cannot be had. The ask is made before the first await, so it goes in the
	 * same request as whatever the screen asks while it starts.
	 *
	 * @param {string} route The screen's route.
	 * @param {Object} info  Its entry in mankaiApp.screens.
	 * @return {Promise<void>} Resolves when they have run.
	 */
	async screenScripts( route, info ) {
		if ( ! missingScripts( this.doc, info.scripts || [] ).length ) {
			return;
		}
		const answer = this.deps.screenScripts
			? await this.deps.screenScripts( route )
			: null;
		if ( ! answer || ! answer.ok || answer.data.page ) {
			throw new Error( 'scripts' );
		}
		await this.deps.runScripts( answer.data.scripts );
		// A script its own loader keeps to its page load (the form builder's, the Settings pages') never comes
		// this way: the screen is not drawn without it.
		if ( missingScripts( this.doc, info.scripts || [] ).length ) {
			throw new Error( 'scripts' );
		}
	}

	/**
	 * Puts a new route's screen on show: its stylesheets, body class, title and top bar, then the
	 * screen itself.
	 *
	 * @param {Object} target { route, params, url }.
	 * @param {string} how    push, replace or pop.
	 * @param {Object} spot   The entry's state for pop.
	 * @param {number} id     This visit's number; a later visit wins.
	 * @return {Promise<void>} Resolves when done.
	 */
	async switchScreen( target, how, spot, id ) {
		const info = this.screenOf( target.route );
		let mod;
		let sheets;
		try {
			[ mod, sheets ] = await Promise.all( [
				this.deps.importScreen( info.chunk ),
				loadSheets( this.doc, info.css || [] ),
			] );
		} catch {
			this.pageLoad( target.url.href );
			return;
		}
		if ( id !== this.visit ) {
			sheets.cancel();
			return;
		}
		const leaving = this.screenOf(
			this.current ? this.current.route : this.config.route
		);
		this.stopCurrent();
		sheets.commit();
		swapBodyClass( this.doc, leaving.bodyClasses, info.bodyClasses );
		setTitle( this.doc, info.title );
		announce( this.doc, info.title );
		if ( ! applyFrame( this.doc, info.frame || null ) ) {
			markNav( this.doc, info.nav || target.route, info.navAlso || [] );
		}
		refitTopNav( this.doc );
		this.mount.setAttribute( 'data-mankai-app', target.route );
		this.record( how, target.url );
		this.follow( target.url.href );
		this.clearMount();
		this.dialogs.apply( ( info.frame || {} ).owns );
		// Asked in the same tick as the screen's first read, so both go in one request (shell/api.js); a page load
		// runs them before the screen draws too, as the screen draws only when its answer is back.
		const ready = this.screenScripts( target.route, info );
		ready.catch( () => {
			if ( id === this.visit ) {
				this.pageLoad( target.url.href );
			}
		} );
		try {
			await this.startScreen( mod, target, null, ready );
		} catch {
			this.pageLoad( target.url.href );
			return;
		}
		this.restoreSpot( spot );
	}

	/**
	 * Whether an address may be drawn in place (CONTRACT.md section 5a, "In-place visits").
	 *
	 * @param {Object} target { route, params, url }.
	 * @return {boolean} True when it may.
	 */
	mayVisit( target ) {
		const info = this.screenOf( target.route );
		const from = this.screenOf(
			this.current ? this.current.route : this.config.route
		);
		// mankai_app is the switch that picks the renderer (CONTRACT section 1), not a screen's query.
		const reads = [ ...( info.params || [] ), 'mankai_app' ];
		return (
			! this.stale &&
			! info.early &&
			from.shell === info.shell &&
			Array.isArray( info.css ) &&
			info.css.length > 0 &&
			Object.keys( target.params ).every( ( key ) =>
				reads.includes( key )
			)
		);
	}

	/**
	 * Gets the facts of a screen the page was printed without (its shell key, stylesheets, frame), so the visit is
	 * decided on them: a cold page (after an update) knows only a few screens' keys, and a visit to another is not a
	 * page load for that (CONTRACT.md section 3, "Getting ready"). Nothing is asked for a screen whose facts are known.
	 *
	 * @param {string} route The screen's route.
	 * @return {Promise<void>} Resolves when it is known, or when it could not be had (the visit is then a page load).
	 */
	async learn( route ) {
		const info = this.screenOf( route );
		if ( this.stale || ! info.chunk || info.shell || ! this.deps.learn ) {
			return;
		}
		await this.deps.learn( route );
	}

	/**
	 * Draws an address in place, or loads it when that cannot be done.
	 *
	 * @param {Object} target { route, params, url } from inPlace().
	 * @param {string} how    push (a click), replace, or pop (Back, Forward).
	 * @return {Promise<void>} Resolves when done.
	 */
	async go( target, how ) {
		await this.learn( target.route );
		if ( ! this.mayVisit( target ) ) {
			this.pageLoad( target.url.href );
			return;
		}
		const spot = 'pop' === how ? this.win.history.state || {} : null;
		const id = ++this.visit;
		if ( ! ( await this.mayLeave() ) ) {
			if ( 'pop' === how && this.current ) {
				this.win.history.pushState(
					{ mankaiApp: 1 },
					'',
					this.current.url
				);
			}
			return;
		}
		// Told to the page's own scripts, as a page load would have ended them (the Today's Tasks deck).
		this.doc.dispatchEvent(
			new CustomEvent( 'mankai-app:visit', {
				detail: { route: target.route },
			} )
		);
		if ( 'pop' !== how ) {
			this.saveSpot();
		}
		const current = this.current;
		if (
			current &&
			current.route === target.route &&
			'function' === typeof current.screen.update
		) {
			this.updateInPlace( target, how, spot );
			return;
		}
		await this.switchScreen( target, how, spot, id );
	}

	/**
	 * Opens an address: in place when it can be, else as a page load. For screens (ctx.navigate).
	 *
	 * @param {string} href    The address.
	 * @param {Object} options { replace } to change the current history entry instead of adding one.
	 * @return {Promise<void>} Resolves when done.
	 */
	async navigate( href, options = {} ) {
		const here = this.win.location.href;
		const target =
			inPlace( href, this.config, here ) ||
			( await this.afterTable( href, here ) );
		if ( ! target ) {
			this.pageLoad( new URL( href, here ).href );
			return;
		}
		await this.go( target, options.replace ? 'replace' : 'push' );
	}

	/**
	 * Whether the table of screens has still to arrive and the address is one of the CRM's: a screen the table would
	 * name is not known yet, and a visit to it waits for the table instead of being a page load (CONTRACT.md section 3,
	 * "The table of screens").
	 *
	 * @param {string} href The address.
	 * @param {string} here The page's address.
	 * @return {boolean} True when the visit should wait for the table.
	 */
	waitsForTable( href, here ) {
		const table = this.deps.table;
		return (
			!! table &&
			table.pending() &&
			!! readAddress( href, this.config.base, here )
		);
	}

	/**
	 * Waits for the table of screens, then reads the address again.
	 *
	 * @param {string} href The address.
	 * @param {string} here The page's address.
	 * @return {Promise<Object|null>} The visit, or null when it is still not a screen (or the table failed).
	 */
	async afterTable( href, here ) {
		if ( ! this.waitsForTable( href, here ) ) {
			return null;
		}
		await this.deps.table.wait();
		return inPlace( href, this.config, here );
	}

	/**
	 * A click on a link to a screen.
	 *
	 * @param {MouseEvent} event The click.
	 */
	onClick( event ) {
		const link = plainClick( event ) ? clickedLink( event ) : null;
		const here = this.win.location.href;
		const target = link ? inPlace( link.href, this.config, here ) : null;
		if ( target ) {
			event.preventDefault();
			this.go( target, 'push' );
		} else if ( link && this.waitsForTable( link.href, here ) ) {
			// A screen the table will name: decided once the table is in, a page load only if it still is not one.
			event.preventDefault();
			this.navigate( link.href );
		}
	}

	/**
	 * A GET form that submits to a screen (a search, a date range).
	 *
	 * @param {SubmitEvent} event The submit.
	 */
	onSubmit( event ) {
		const form = event.target;
		if (
			event.defaultPrevented ||
			! ( form instanceof this.win.HTMLFormElement ) ||
			'get' !==
				( form.getAttribute( 'method' ) || 'get' ).toLowerCase() ||
			( form.target && '_self' !== form.target )
		) {
			return;
		}
		const fields = [
			...new this.win.FormData(
				form,
				event.submitter || undefined
			).entries(),
		].filter( ( pair ) => 'string' === typeof pair[ 1 ] );
		const here = this.win.location.href;
		const href = formAddress(
			form.getAttribute( 'action' ) || '',
			fields,
			here
		);
		const target = inPlace( href, this.config, here );
		if ( target ) {
			event.preventDefault();
			this.go( target, 'push' );
		} else if ( this.waitsForTable( href, here ) ) {
			event.preventDefault();
			this.navigate( href );
		}
	}

	/**
	 * The page's own address as a visit (a #fragment on it does not stop that).
	 *
	 * @return {Object|null} { route, params, url }.
	 */
	here() {
		const href = this.win.location.href;
		return inPlace( href, this.config, href.split( '#' )[ 0 ] + '#~' );
	}

	/**
	 * Back and Forward.
	 */
	onPop() {
		const target = this.here();
		if ( target ) {
			this.go( target, 'pop' );
		} else if ( this.current ) {
			this.pageLoad( this.win.location.href );
		}
	}

	/**
	 * The browser's own prompt when the tab closes with unsaved changes.
	 *
	 * @param {BeforeUnloadEvent} event The event.
	 */
	onUnload( event ) {
		if ( this.dirty() ) {
			event.preventDefault();
			event.returnValue = '';
		}
	}

	/**
	 * Starts the screen the page was loaded for and begins taking clicks.
	 *
	 * @param {Object} mod The screen's module, already loaded.
	 * @return {Promise<void>} Resolves when the first screen is ready.
	 */
	async start( mod ) {
		const win = this.win;
		if ( 'scrollRestoration' in win.history ) {
			win.history.scrollRestoration = 'manual';
		}
		win.history.replaceState( { mankaiApp: 1 }, '' );
		// What PHP printed into the mount for every route (the .cp-admin-wrap with the banners and
		// the noscript link, CONTRACT section 1), two levels deep: a screen draws inside the wrapper.
		this.kept = new Set( this.mount.childNodes );
		[ ...this.mount.children ].forEach( ( el ) =>
			el.childNodes.forEach( ( node ) => this.kept.add( node ) )
		);
		// The shell's copies of the dialogs this screen draws itself (shell/owned-dialogs.js).
		this.dialogs.apply(
			( this.screenOf( this.config.route ).frame || {} ).owns
		);
		// On the window, after every other listener: a script that cancels a click or a submit (an
		// unsaved-changes guard, the date range's check of the typed days) has had its say, and
		// a form's fields are final. Older scripts that load addresses themselves must leave app
		// pages alone (live-list.js has to stand down when the page has a [data-mankai-app] mount).
		win.addEventListener( 'click', this.onClick );
		win.addEventListener( 'submit', this.onSubmit );
		win.addEventListener( 'popstate', this.onPop );
		win.addEventListener( 'beforeunload', this.onUnload );
		const target = this.here() || {
			route: this.config.route,
			params: {},
			url: new URL( win.location.href ),
		};
		try {
			await this.startScreen( mod, target, this.config.first || null );
		} catch ( error ) {
			win.console.error( error );
		}
	}
}

/**
 * Makes the router.
 *
 * @param {Object} deps See Router.
 * @return {Object} { start, go, navigate, current, markStale, counts }.
 */
export function createRouter( deps ) {
	const router = new Router( deps );
	return {
		start: ( mod ) => router.start( mod ),
		go: ( target, how ) => router.go( target, how ),
		navigate: router.navigate,
		current: () => router.current,
		/** An answer came from another plugin version: the next navigation is a page load. */
		markStale: () => {
			router.stale = true;
		},
		/**
		 * Whether an address would be drawn in place from the screen on show (shell/intent.js).
		 *
		 * @param {Object} target { route, params, url }.
		 * @return {boolean} True when it would.
		 */
		mayVisit: ( target ) => router.mayVisit( target ),
		/** Whether the screen on show has unsaved changes. */
		dirty: () => router.dirty(),
		/** Asks, when the screen on show has unsaved changes, whether it may be left; true to go on. */
		mayLeave: () => router.mayLeave(),
		/**
		 * Listeners and timers the screen on show has added (a stopped screen leaves none).
		 *
		 * @return {{listeners: number, timers: number}} The counts.
		 */
		counts: () => ( {
			listeners: router.current ? router.current.listeners.length : 0,
			timers: router.current ? router.current.timers.length : 0,
		} ),
		/**
		 * The shell dialogs held out of the document for the screen on show (their root ids).
		 *
		 * @return {string[]} Ids.
		 */
		heldDialogs: () => router.dialogs.held(),
	};
}
