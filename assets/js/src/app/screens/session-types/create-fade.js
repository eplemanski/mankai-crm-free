/**
 * The editor's bottom fade: a soft edge under the panels that goes away when the person has scrolled to the end, as
 * `bootCreateFade` in assets/js/session-types-editor.js does on the PHP page. It only shows or hides (the class
 * `is-at-end`); one handler on the window hears every scroll (a scrolled panel's too, which does not bubble) and the
 * resize, and a ResizeObserver on the stack hears the panels grow.
 */

/**
 * The element that scrolls the panels: the nearest scrolling ancestor, else the page.
 *
 * @param {Window}  win The window.
 * @param {Element} el  The panel stack.
 * @return {Element} The scrolling element.
 */
function scrollRootFor( win, el ) {
	const doc = win.document;
	let node = el.parentElement;
	while ( node && node !== doc.body && node !== doc.documentElement ) {
		const overflow = win.getComputedStyle( node ).overflowY;
		if (
			( 'auto' === overflow ||
				'scroll' === overflow ||
				'overlay' === overflow ) &&
			node.scrollHeight > node.clientHeight + 1
		) {
			return node;
		}
		node = node.parentElement;
	}
	return doc.scrollingElement || doc.documentElement;
}

/**
 * Keeps the fade of the page on show right for its scrolling.
 *
 * @param {Object} ctx The screen's context.
 * @return {{watch: Function, stop: Function}} watch( page ) starts for a drawn page, stop() lets go of it.
 */
export function createFade( ctx ) {
	const win = ctx.root.ownerDocument.defaultView;
	let fade = null;
	let stack = null;
	let observer = null;

	/**
	 * Shows or hides the fade for where the panels are scrolled to.
	 */
	function sync() {
		if ( ! fade || ! stack ) {
			return;
		}
		const root = scrollRootFor( win, stack );
		const page =
			root === win.document.scrollingElement ||
			root === win.document.documentElement;
		const top = page
			? win.pageYOffset || root.scrollTop || 0
			: root.scrollTop;
		const view = page ? win.innerHeight : root.clientHeight;
		fade.classList.toggle(
			'is-at-end',
			root.scrollHeight - ( top + view ) <= 24
		);
	}

	ctx.on( win, 'scroll', sync, { passive: true, capture: true } );
	ctx.on( win, 'resize', sync, { passive: true } );

	/**
	 * Lets go of the page that was on show.
	 */
	function stop() {
		if ( observer ) {
			observer.disconnect();
		}
		observer = null;
		fade = null;
		stack = null;
	}

	return {
		stop,
		watch( page ) {
			stop();
			fade = page.querySelector( '#cp-ste-create-fade' );
			stack = page.querySelector( '.cp-ste-create-stack' );
			if ( fade && stack && 'ResizeObserver' in win ) {
				observer = new win.ResizeObserver( sync );
				observer.observe( stack );
			}
			sync();
		},
	};
}
