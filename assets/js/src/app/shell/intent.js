/**
 * Starting a visit before the click (CONTRACT.md section 3, "A move is drawn at once"). When a pointer goes down on a
 * link to another screen (a mouse button, a touch, Enter on a focused link), or rests on one for HOVER_MS, the screen's
 * code is fetched and, for the screen's plain address, its first data is asked for through the door
 * (shell/visit.js `prefetch`), so the click that follows finds both in memory or already on their way.
 *
 * Only a link the router would draw in place from the screen on show is looked at: not a move that is a page load by
 * design (docs/implementation/browser-app/RELOADS.md), not a download, a link with a target of its own, an address
 * outside the CRM, a link with a key held (a new tab) or the screen already on show. Only the plain address of a
 * screen has its data asked for: a filtered address would be remembered as the list's view by the first request that
 * reads it, and a record's address carries an id; for those only the code is fetched. Nothing is fetched when the person
 * asked the browser to save data. Nothing is written, marked or used up by any of it: the operations are the same reads
 * a page load of the screen makes.
 */
import { inPlace } from './address.js';
import { missingScripts } from './page.js';

/** How long a pointer rests on a link before the visit is started. */
export const HOVER_MS = 80;

/**
 * What a link would start: the route, and whether its address is the screen's plain one.
 *
 * @param {Object}       deps { config, router, win }.
 * @param {Element|null} link The link.
 * @return {{route: string, plain: boolean}|null} The visit, or null when nothing is started for the link.
 */
export function wanted( deps, link ) {
	if (
		! link ||
		! link.href ||
		link.hasAttribute( 'download' ) ||
		( link.target && '_self' !== link.target )
	) {
		return null;
	}
	const here = deps.win.location.href;
	const target = inPlace( link.href, deps.config, here );
	const current = deps.router.current();
	if (
		! target ||
		( current && current.route === target.route ) ||
		! deps.router.mayVisit( target )
	) {
		return null;
	}
	const info = deps.config.screens[ target.route ];
	return {
		route: target.route,
		chunk: info.chunk,
		scripts: info.scripts || [],
		plain: Object.keys( target.params ).every(
			( key ) => 'mankai_app' === key
		),
	};
}

/**
 * Starts what a visit to a screen needs: its code, the reused scripts the page does not have yet, and (for its plain
 * address) its first data.
 *
 * @param {Object} deps  { win, importScreen, visit }.
 * @param {Object} found From wanted().
 * @param {number} life  How long what is fetched may be used without a check (shell/visit.js; default a hover's).
 * @return {Promise|null} Settles when the first data is in memory; null when none was asked for.
 */
export function begin( deps, found, life ) {
	deps.importScreen( found.chunk ).catch( () => {} );
	const scripts =
		missingScripts( deps.win.document, found.scripts ).length > 0;
	if ( found.plain ) {
		return deps.visit.prefetch( found.route, scripts, life );
	}
	if ( scripts ) {
		deps.visit.prefetchScripts( found.route, life );
	}
	return null;
}

/**
 * Starts listening. The listeners are on the window and passive: they change nothing about the event.
 *
 * @param {Object}   deps
 * @param {Object}   deps.config       window.mankaiApp.
 * @param {Window}   deps.win          The window.
 * @param {Object}   deps.router       The router ( current(), mayVisit() ).
 * @param {Object}   deps.visit        The visit memory ( prefetch() ).
 * @param {Function} deps.importScreen ( chunkUrl ) => Promise<module>.
 * @param {Function} deps.saveData     Whether the person asked the browser to save data.
 * @return {{stop: Function}} stop() takes the listeners off.
 */
export function watchIntent( deps ) {
	const { win } = deps;
	let timer = 0;
	let hovered = null;

	const start = ( link ) => {
		if ( deps.saveData() ) {
			return;
		}
		const visit = wanted( deps, link );
		if ( ! visit ) {
			return;
		}
		begin( deps, visit );
	};
	const linkOf = ( event ) => {
		const target =
			event.target instanceof win.Element ? event.target : null;
		return target ? target.closest( 'a[href]' ) : null;
	};
	const plain = ( event ) =>
		! event.metaKey &&
		! event.ctrlKey &&
		! event.shiftKey &&
		! event.altKey;
	const onDown = ( event ) => {
		if (
			plain( event ) &&
			( undefined === event.button || 0 === event.button )
		) {
			start( linkOf( event ) );
		}
	};
	const onKey = ( event ) => {
		if ( 'Enter' === event.key && plain( event ) ) {
			start( linkOf( event ) );
		}
	};
	const rest = () => {
		win.clearTimeout( timer );
		hovered = null;
	};
	const onOver = ( event ) => {
		if ( 'mouse' !== event.pointerType ) {
			return;
		}
		const link = linkOf( event );
		if ( link === hovered ) {
			return;
		}
		rest();
		if ( link ) {
			hovered = link;
			timer = win.setTimeout( () => {
				hovered = null;
				start( link );
			}, HOVER_MS );
		}
	};
	const onOut = ( event ) => {
		if ( hovered && ! hovered.contains( event.relatedTarget ) ) {
			rest();
		}
	};
	const options = { capture: true, passive: true };
	const events = [
		[ 'pointerdown', onDown ],
		[ 'touchstart', onDown ],
		[ 'keydown', onKey ],
		[ 'pointerover', onOver ],
		[ 'pointerout', onOut ],
	];
	events.forEach( ( [ type, handler ] ) =>
		win.addEventListener( type, handler, options )
	);
	return {
		stop() {
			rest();
			events.forEach( ( [ type, handler ] ) =>
				win.removeEventListener( type, handler, options )
			);
		},
	};
}
