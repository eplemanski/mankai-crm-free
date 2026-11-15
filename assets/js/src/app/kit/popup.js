/**
 * The shell popup (KIT-CATALOG section 21): a page-level overlay holding a dialog with a header (title,
 * lede, ×) and the caller's form. It opens and closes as the categories popup does today
 * (session-types-list.js): `hidden` on the overlay, the page behind not scrolling while it is open,
 * the first field focused 50 ms after opening, closed by ×, a click on the overlay itself or Escape.
 * Today's popup puts focus nowhere when it closes; the kit copies that, so a page and its app screen
 * leave focus in the same place. The old script's hooks (data-cp-stc-*) are left out: the kit owns it.
 *
 * `admin.js` clears an inline `overflow` on <body> at every resize; the popup marks <body> with
 * data-mankai-app-lock while it holds the lock, which admin.js leaves alone.
 */
import { h } from '../shell/dom.js';

/**
 * Locks or frees the page's scroll behind the popup.
 *
 * @param {Document} doc  The document.
 * @param {boolean}  lock Lock.
 */
function scrollLock( doc, lock ) {
	doc.body.style.overflow = lock ? 'hidden' : '';
	doc.body.toggleAttribute( 'data-mankai-app-lock', lock );
}

/**
 * The popup, closed.
 *
 * @param {Object}   ctx               The screen's context (listeners and timers go through it).
 * @param {Object}   spec
 * @param {string}   spec.id           The overlay's id.
 * @param {string}   spec.titleId      The title's id (the dialog is labelled by it).
 * @param {string}   spec.title        The title (setTitle() changes it).
 * @param {string}   spec.lede         The line under it.
 * @param {string}   spec.closeLabel   "Close".
 * @param {Element}  spec.content      What the dialog holds after its header (a form).
 * @param {Function} spec.onClose      Told when it closes.
 * @param {string}   spec.dialogClass  More classes on the dialog (a variant, e.g. cp-shell-popup--wide).
 * @param {string}   spec.closeClass   More classes on × (the page's own hook, e.g. mk-tax-modal-cancel).
 * @param {Function} spec.keepOnEscape () => true when Escape belongs to something above the popup (a
 *                                     media chooser) and must not close it.
 * @param {boolean}  spec.keepScroll   The page behind keeps scrolling while it is open (a page whose own
 *                                     popup never locked it, like To-do templates').
 * @return {Object} { overlay, open(), close(), isOpen(), setTitle( text ) }.
 */
export function popup( ctx, spec ) {
	const title = h(
		'h2',
		{ class: 'cp-shell-popup__title', id: spec.titleId },
		spec.title
	);
	const close = h(
		'button',
		{
			type: 'button',
			class: [ 'cp-shell-popup__close', spec.closeClass || '' ],
			'aria-label': spec.closeLabel,
		},
		'×'
	);
	const overlay = h(
		'div',
		{
			id: spec.id,
			class: 'cp-shell-overlay cp-shell-overlay--page',
			hidden: true,
		},
		h(
			'div',
			{
				class: [
					'cp-shell-popup cp-shell-popup--dialog',
					spec.dialogClass || '',
				],
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': spec.titleId,
			},
			h(
				'div',
				{ class: 'cp-shell-popup__header' },
				title,
				h( 'p', { class: 'cp-shell-popup__lede' }, spec.lede ),
				close
			),
			spec.content
		)
	);
	const doc = overlay.ownerDocument;
	const lock = ( on ) => ! spec.keepScroll && scrollLock( doc, on );
	const api = {
		overlay,
		isOpen: () => ! overlay.hidden,
		setTitle: ( text ) => {
			title.textContent = text;
		},
		open() {
			overlay.hidden = false;
			lock( true );
			ctx.timer( () => {
				const first = overlay.querySelector(
					'input:not([type="hidden"]):not([readonly])'
				);
				if ( first ) {
					first.focus();
				}
			}, 50 );
		},
		close() {
			if ( overlay.hidden ) {
				return;
			}
			overlay.hidden = true;
			lock( false );
			if ( spec.onClose ) {
				spec.onClose();
			}
		},
	};
	ctx.on( close, 'click', () => api.close() );
	ctx.on( overlay, 'click', ( event ) => {
		if ( event.target === overlay ) {
			api.close();
		}
	} );
	ctx.on( doc, 'keydown', ( event ) => {
		if (
			'Escape' === event.key &&
			api.isOpen() &&
			! ( spec.keepOnEscape && spec.keepOnEscape() )
		) {
			api.close();
		}
	} );
	return api;
}
