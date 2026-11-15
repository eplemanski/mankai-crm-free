/**
 * Warming the screens a person is likely to open next (CONTRACT.md section 3, "A move is drawn at once"): once the first
 * screen is usable and the table of screens is in, in idle time, the code and the first data of the top bar's direct
 * links are fetched one screen at a time (shell/visit.js `prefetch`), so the first click on them finds both in memory.
 *
 * The budget, which a page load may never exceed: at most MAX_SCREENS screens, so at most MAX_SCREENS extra door
 * requests (one `shell.first` each, a read with the cost of one page load's data and none of its page), one at a time,
 * at least GAP_MS apart, each started only while the tab is visible and the person has not moved, typed or scrolled for
 * QUIET_MS, and once per page load (never again in the same page session). Nothing when the browser says to save
 * data. A screen is warmed only when the router would draw it in place and its address is the plain one (the same
 * test as a pointer resting on its link, shell/intent.js), so a page load by design is never warmed.
 */
import { wanted, begin } from './intent.js';
import { WARM_MS } from './visit.js';

export const MAX_SCREENS = 4;
export const GAP_MS = 1500;
export const QUIET_MS = 1500;
/** The top bar's direct links: the entries of the bar that are not inside a group. */
const DIRECT =
	'.cp-admin-portal-sidebar__desktop-nav a.cp-admin-portal-nav-link:not(.cp-admin-portal-nav-link--child)';

/**
 * Warms the next screens, once.
 *
 * @param {Object}   deps
 * @param {Object}   deps.config       window.mankaiApp.
 * @param {Window}   deps.win          The window.
 * @param {Object}   deps.router       The router ( current(), mayVisit() ).
 * @param {Object}   deps.visit        The visit memory ( prefetch() ).
 * @param {Function} deps.importScreen ( chunkUrl ) => Promise<module>.
 * @param {Function} deps.saveData     Whether the person asked the browser to save data.
 * @param {Function} deps.idle         ( fn ) => void: runs fn when the browser is idle.
 * @param {Function} deps.wait         ( ms ) => Promise.
 * @param {Function} deps.now          Milliseconds.
 * @return {Promise<string[]>} The routes asked for, for the proofs.
 */
export async function warmNext( deps ) {
	const { win } = deps;
	const asked = [];
	if ( deps.saveData() ) {
		return asked;
	}
	let moved = deps.now();
	const touch = () => {
		moved = deps.now();
	};
	const types = [
		'pointermove',
		'pointerdown',
		'keydown',
		'scroll',
		'wheel',
		'touchstart',
	];
	const options = { capture: true, passive: true };
	types.forEach( ( type ) => win.addEventListener( type, touch, options ) );
	try {
		await new Promise( ( go ) => deps.idle( go ) );
		const seen = new Set();
		const found = [ ...win.document.querySelectorAll( DIRECT ) ]
			.map( ( link ) => wanted( deps, link ) )
			.filter( ( visit ) => {
				const fresh = visit && visit.plain && ! seen.has( visit.route );
				if ( fresh ) {
					seen.add( visit.route );
				}
				return fresh;
			} )
			.slice( 0, MAX_SCREENS );
		for ( const visit of found ) {
			// Only while the tab is seen and the person is not doing anything; a page that never gets quiet is left alone.
			for ( let tries = 0; tries < 40; tries++ ) {
				if (
					'visible' === win.document.visibilityState &&
					deps.now() - moved >= QUIET_MS
				) {
					break;
				}
				await deps.wait( 500 );
				if ( 39 === tries ) {
					return asked;
				}
			}
			if ( deps.saveData() ) {
				return asked;
			}
			const done = begin( deps, visit, WARM_MS );
			if ( done ) {
				asked.push( visit.route );
				await done;
				await deps.wait( GAP_MS );
			}
		}
		return asked;
	} finally {
		types.forEach( ( type ) =>
			win.removeEventListener( type, touch, options )
		);
	}
}
