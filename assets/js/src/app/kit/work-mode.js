/**
 * The command bar's scroll "work mode" (KIT-CATALOG section 2, "Behaviour owners": the kit owns it for a
 * browser-drawn bar): past about 48px of scroll the shell and the bar take their docked classes, the
 * spacer keeps the page from jumping, and the bar slides into place; back under 16px it undocks. The same
 * thresholds, classes and motion as assets/js/shell-command-bar.js, which binds a PHP bar once at load and
 * so cannot serve a bar drawn later. Whether a bar's context docks is PHP's to say (its work-mode list).
 */

const ENTER = 48;
const EXIT = 16;

/**
 * The element that scrolls the page's content, when it is not the window.
 *
 * @param {Document} doc The document.
 * @return {Element|null} The scrolling element.
 */
function scrollerOf( doc ) {
	let el = doc.querySelector( '.cp-admin-portal-content' );
	while ( el && el !== doc.documentElement ) {
		const oy = doc.defaultView.getComputedStyle( el ).overflowY;
		if (
			( 'auto' === oy || 'scroll' === oy || 'overlay' === oy ) &&
			el.scrollHeight > el.clientHeight + 2
		) {
			return el;
		}
		el = el.parentElement;
	}
	return null;
}

/**
 * Binds work mode to a bar.
 *
 * @param {Object}      ctx    The screen's context (on, timer, signal).
 * @param {HTMLElement} spacer The bar's spacer.
 * @param {HTMLElement} bar    The bar.
 */
export function workMode( ctx, spacer, bar ) {
	const doc = bar.ownerDocument;
	const win = doc.defaultView;
	const shell = doc.querySelector( '.cp-admin-portal-shell' );
	if ( ! shell ) {
		return;
	}
	const motion =
		bar.querySelector( '.cp-ap-context-command-bar__motion-root' ) || bar;
	const reduced = win.matchMedia( '(prefers-reduced-motion: reduce)' );
	let docked = false;
	let pending = false;
	// The PHP page's script runs where it is printed, right after the bar, before the content under it is in the
	// page: it finds no inner scroller there and follows the window until a resize picks one. The same here, so a
	// content area that scrolls by itself (the editors at a phone's width) leaves the bar where the PHP page does.
	let scroller = null;
	const clear = () => {
		motion.style.transition = '';
		motion.style.transform = '';
	};
	const setSpacer = () => {
		spacer.style.height = docked ? ( bar.offsetHeight || 0 ) + 'px' : '0px';
	};
	const slide = ( from ) => {
		const dy = from - motion.getBoundingClientRect().top;
		if ( Math.abs( dy ) < 0.75 ) {
			clear();
			return;
		}
		motion.style.transition = 'none';
		motion.style.transform = 'translateY(' + dy + 'px)';
		win.requestAnimationFrame( () =>
			win.requestAnimationFrame( () => {
				motion.style.transition =
					'transform 0.52s cubic-bezier(0.22, 1, 0.36, 1)';
				motion.style.transform = 'translateY(0)';
				ctx.timer( clear, 620 );
			} )
		);
	};
	const go = () => {
		const from = motion.getBoundingClientRect().top;
		shell.classList.toggle( 'cp-ap-cmd-work-mode', docked );
		bar.classList.toggle( 'cp-ap-context-command-bar--work-mode', docked );
		if ( reduced.matches ) {
			win.requestAnimationFrame( () =>
				win.requestAnimationFrame( setSpacer )
			);
			return;
		}
		setSpacer();
		win.requestAnimationFrame( () =>
			win.requestAnimationFrame( () => slide( from ) )
		);
	};
	const sync = () => {
		const y = Math.max(
			win.pageYOffset || doc.documentElement.scrollTop || 0,
			scroller ? scroller.scrollTop || 0 : 0
		);
		const next = docked ? y > EXIT : y >= ENTER;
		if ( next !== docked ) {
			docked = next;
			go();
		}
	};
	const tick = () => {
		if ( ! pending ) {
			pending = true;
			win.requestAnimationFrame( () => {
				pending = false;
				sync();
			} );
		}
	};
	ctx.on( win, 'scroll', tick, { passive: true } );
	ctx.on( win, 'resize', () => {
		const next = scrollerOf( doc );
		if ( next && next !== scroller ) {
			ctx.on( next, 'scroll', tick, { passive: true } );
		}
		scroller = next;
		if ( docked ) {
			setSpacer();
			clear();
		}
	} );
	if ( ctx.signal ) {
		// Leaving the screen leaves the shell undocked for the next one.
		ctx.signal.addEventListener( 'abort', () =>
			shell.classList.remove( 'cp-ap-cmd-work-mode' )
		);
	}
	sync();
}
