/**
 * The small ring a move shows when it has been waiting longer than WAIT_MS (CONTRACT.md section 3, "A move is drawn at
 * once"). The router tells the document `mankai-app:visit` as a move begins (a click, Back or Forward, a new view of the
 * same screen); the ring appears only if the screen on show has not said it is ready again by then, so a move answered
 * from memory never shows it. It is a positioned element in <body> (never in the flow, never inside the mount the
 * router empties), and it is removed from the document, not hidden, as soon as the screen is ready or has failed, when
 * the next move begins, or after GIVE_UP_MS. It is the CRM's one loading mark, `spin( 'sm' )` (shell/spin.js, kept in
 * the shell chunk); the words for screen readers are the shell's own `loading`.
 */
import { spin } from './spin.js';

/** Longer than a move answered by a quiet server takes (about 0.4 s there is the slowest case measured), so a normal move never flashes it. */
export const WAIT_MS = 300;
const GIVE_UP_MS = 20000;

/**
 * Starts watching.
 *
 * @param {Object}   deps
 * @param {Document} deps.doc   The document.
 * @param {Element}  deps.mount The element screens draw in.
 * @param {Function} deps.t     Words.
 * @return {{stop: Function}} stop() takes the listener off.
 */
export function watchWait( { doc, mount, t } ) {
	const win = doc.defaultView;
	let timer = 0;
	let ring = null;
	let giveUp = 0;
	let watcher = null;

	const clear = () => {
		win.clearTimeout( timer );
		win.clearTimeout( giveUp );
		timer = 0;
		if ( watcher ) {
			watcher.disconnect();
			watcher = null;
		}
		if ( ring ) {
			win.removeEventListener( 'resize', centre );
			win.removeEventListener( 'scroll', centre, true );
			ring.remove();
			ring = null;
		}
	};
	// The centre of what the person can see of the content area: the mount's box cut to the window, so it is right
	// with the WordPress menu open or folded, below the CRM's top bar, and while the page is scrolled.
	const centre = () => {
		const box = mount.getBoundingClientRect();
		const left = Math.max( box.left, 0 );
		const right = Math.min( box.right, win.innerWidth );
		const top = Math.max( box.top, 0 );
		const bottom = Math.min( box.bottom, win.innerHeight );
		ring.style.setProperty(
			'--ring-top',
			Math.round( ( top + bottom ) / 2 ) + 'px'
		);
		ring.style.setProperty(
			'--ring-left',
			Math.round( ( left + right ) / 2 ) + 'px'
		);
	};
	const show = () => {
		// The shared loader carries its look (cp-mankai-spin); mankai-app-wait only places it.
		ring = spin( 'sm', t( 'loading' ), doc );
		ring.classList.add( 'mankai-app-wait' );
		ring.setAttribute( 'aria-live', 'polite' );
		centre();
		doc.body.appendChild( ring );
		win.addEventListener( 'resize', centre );
		win.addEventListener( 'scroll', centre, true );
		giveUp = win.setTimeout( clear, GIVE_UP_MS - WAIT_MS );
	};
	const onVisit = ( event ) => {
		clear();
		// A new view of the screen on show (a filter, a record opened in its pane) has its own busy state; the ring is
		// for a move to another screen.
		if (
			event.detail &&
			event.detail.route === mount.getAttribute( 'data-mankai-app' )
		) {
			return;
		}
		// The screen on show says ready again when the move is drawn; a screen that is ready now has not begun yet.
		let began = 'ready' !== mount.getAttribute( 'data-mankai-app-state' );
		watcher = new win.MutationObserver( () => {
			const state = mount.getAttribute( 'data-mankai-app-state' );
			if ( 'ready' !== state && 'error' !== state ) {
				began = true;
			} else if ( began ) {
				clear();
			}
		} );
		watcher.observe( mount, {
			attributes: true,
			attributeFilter: [ 'data-mankai-app-state' ],
		} );
		timer = win.setTimeout( show, WAIT_MS );
	};
	doc.addEventListener( 'mankai-app:visit', onVisit );
	return {
		stop() {
			doc.removeEventListener( 'mankai-app:visit', onVisit );
			clear();
		},
	};
}
