/**
 * The Session type editor's drawer host: the root with its backdrop and the drawers PHP printed for the type, and how
 * an Edit pill opens one, as assets/js/session-types-editor.js does on the PHP page. One drawer is open at a time; the
 * page behind gets the body class `cp-ste-drawer-open`; Escape, the Close and Done buttons and a click on the backdrop
 * close it, and focus goes back to what had it. A pill whose drawer is not in `open` does nothing.
 */
import { h } from '../../shell/dom.js';
import { drawTree } from './drawer-tree.js';

const FIRST_CONTROL =
	'input:not([type="hidden"]):not(.screen-reader-text), select, textarea, button';

/**
 * Makes the root and the drawers, and binds the pills and the closing.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} page The editor's wrapper (the pills and the drawers are in it).
 * @param {Object}      data The editor answer's `drawers`: { list: [ { id, tree } ], open: [ id ] }.
 * @return {Object} { root, stop() }.
 */
export function createDrawerHost( ctx, page, data ) {
	const backdrop = h( 'div', {
		class: 'cp-ste-drawer-backdrop',
		id: 'cp-ste-drawer-backdrop',
		hidden: true,
		'aria-hidden': 'true',
	} );
	const root = h(
		'div',
		{ class: 'cp-ste-drawer-root', id: 'cp-ste-drawer-root' },
		backdrop,
		data.list.map( ( drawer ) => drawTree( drawer.tree ) )
	);
	let shown = null;
	let focused = null;

	/**
	 * Closes the open drawer: it slides out, then is hidden (220 ms, as the page does).
	 */
	function close() {
		if ( ! shown ) {
			return;
		}
		const closing = shown;
		closing.classList.remove( 'is-open' );
		closing.setAttribute( 'aria-hidden', 'true' );
		backdrop.classList.remove( 'is-open' );
		backdrop.setAttribute( 'aria-hidden', 'true' );
		document.body.classList.remove( 'cp-ste-drawer-open' );
		shown = null;
		document.removeEventListener( 'keydown', onKey );
		ctx.timer( () => {
			closing.hidden = true;
			if ( ! root.querySelector( '.cp-ste-drawer.is-open' ) ) {
				backdrop.hidden = true;
			}
		}, 220 );
		if ( focused && 'function' === typeof focused.focus ) {
			focused.focus();
		}
		focused = null;
	}

	/**
	 * Opens a drawer by the id the pill names.
	 *
	 * @param {string} id The drawer's id.
	 */
	function open( id ) {
		const panel = root.querySelector( '#cp-ste-drawer-' + id );
		if ( ! panel || ! data.open.includes( id ) ) {
			return;
		}
		if ( shown && shown !== panel ) {
			shown.classList.remove( 'is-open' );
			shown.setAttribute( 'aria-hidden', 'true' );
			shown.hidden = true;
			shown = null;
		}
		focused = panel.ownerDocument.activeElement;
		backdrop.hidden = false;
		panel.hidden = false;
		backdrop.setAttribute( 'aria-hidden', 'false' );
		panel.setAttribute( 'aria-hidden', 'false' );
		document.body.classList.add( 'cp-ste-drawer-open' );
		window.requestAnimationFrame( () => {
			backdrop.classList.add( 'is-open' );
			panel.classList.add( 'is-open' );
		} );
		shown = panel;
		document.addEventListener( 'keydown', onKey );
		const first = panel.querySelector( FIRST_CONTROL );
		if ( first ) {
			ctx.timer( () => first.focus(), 40 );
		}
	}

	ctx.on( page, 'click', ( event ) => {
		const pill = event.target.closest(
			'.cp-ste-module__edit[data-ste-drawer]'
		);
		if ( pill ) {
			event.preventDefault();
			open( pill.getAttribute( 'data-ste-drawer' ) );
		} else if ( event.target.closest( '[data-ste-drawer-close]' ) ) {
			event.preventDefault();
			close();
		}
	} );
	ctx.on( backdrop, 'click', close );
	/**
	 * Escape closes the open drawer wherever the focus is, as on the page (its script listens on the document). The
	 * listener is on the document only while a drawer is open and is taken off when it closes and when the editor
	 * stops: a screen that swaps its list and its editor in place (index.js) keeps its listeners on the document until
	 * it is left, so one added at every visit would never go.
	 *
	 * @param {KeyboardEvent} event The key.
	 */
	function onKey( event ) {
		if ( 'Escape' === event.key && shown ) {
			event.preventDefault();
			close();
		}
	}
	return {
		root,
		stop() {
			document.removeEventListener( 'keydown', onKey );
			document.body.classList.remove( 'cp-ste-drawer-open' );
		},
	};
}
