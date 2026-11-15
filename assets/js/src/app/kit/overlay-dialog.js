/**
 * The money dialogs' frame (KIT-CATALOG section 21, "coupon and gift card edit modals"): a page overlay opened by
 * its `is-open` class (popups/coupon-edit-modal.css), holding a shell dialog with a header (title, lede, ×), a body
 * and a footer, each part carrying its family's classes (cp-cpn-modal__head, cp-gc-modal__body, ...).
 *
 *   <div class="cp-{f}-overlay cp-shell-overlay" id="{id}"[ hidden]>
 *     <div class="cp-{f}-modal[ {extra}] cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="{titleId}">
 *       <div class="cp-{f}-modal__head cp-shell-popup__header"><h2 class="cp-{f}-modal__title cp-shell-popup__title" id="{titleId}">…</h2>
 *         <p class="cp-shell-popup__lede">…</p><button type="button" class="cp-{f}-modal__close cp-sv-side-panel__close cp-shell-popup__close" aria-label="{close}">×</button></div>
 *       <div class="cp-{f}-modal__body cp-shell-popup__body">…</div>
 *       <div class="cp-{f}-modal__foot cp-shell-popup__footer">…</div>
 *     </div>
 *   </div>
 *
 * It opens and closes as the pages' own scripts do it (coupons.js, gift-cards.js): no focus is moved, the page behind
 * keeps its scroll, and ×, a click on the overlay itself and Escape close it. A dialog that starts `hidden` also
 * toggles that attribute. Before any of those closes it, `mayClose` is asked (the unsaved question the pages' guard
 * asks). The old scripts' hooks (onclick, data-cp-unsaved-guard) are left out: the kit owns this behaviour.
 */
import { h } from '../shell/dom.js';

/**
 * The dialog, closed.
 *
 * @param {Object}    ctx             The screen's context (listeners go through it).
 * @param {Object}    spec
 * @param {string}    spec.id         The overlay's id.
 * @param {string}    spec.family     The class family: cpn (coupons) or gc (gift cards).
 * @param {string}    spec.extra      More classes on the dialog.
 * @param {string}    spec.titleId    The title's id.
 * @param {string}    spec.title      The title (setTitle() changes it).
 * @param {string}    spec.lede       The line under it; `false` for a dialog that has none.
 * @param {string}    spec.closeLabel "Close".
 * @param {string}    spec.closeId    The close button's id, where the page gives it one.
 * @param {Element[]} spec.body       The body's content.
 * @param {Element[]} spec.footer     The footer's buttons.
 * @param {boolean}   spec.hidden     Starts with the `hidden` attribute, and toggles it.
 * @param {Function}  spec.mayClose   () => Promise<boolean>: asked before ×, the overlay or Escape closes it.
 * @return {Object} { overlay, open(), close(), requestClose(), isOpen(), setTitle( text ) }.
 */
export function overlayDialog( ctx, spec ) {
	const f = 'cp-' + spec.family + '-modal';
	const title = h(
		'h2',
		{ class: f + '__title cp-shell-popup__title', id: spec.titleId },
		spec.title
	);
	const close = h(
		'button',
		{
			type: 'button',
			id: spec.closeId || null,
			class: f + '__close cp-sv-side-panel__close cp-shell-popup__close',
			'aria-label': spec.closeLabel,
		},
		'×'
	);
	const overlay = h(
		'div',
		{
			class: 'cp-' + spec.family + '-overlay cp-shell-overlay',
			id: spec.id,
			hidden: Boolean( spec.hidden ),
		},
		h(
			'div',
			{
				class: [
					f,
					spec.extra || '',
					'cp-shell-popup cp-shell-popup--dialog',
				],
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': spec.titleId,
			},
			h(
				'div',
				{ class: f + '__head cp-shell-popup__header' },
				title,
				false === spec.lede
					? null
					: h( 'p', { class: 'cp-shell-popup__lede' }, spec.lede ),
				close
			),
			h( 'div', { class: f + '__body cp-shell-popup__body' }, spec.body ),
			h(
				'div',
				{ class: f + '__foot cp-shell-popup__footer' },
				spec.footer
			)
		)
	);
	const api = {
		overlay,
		isOpen: () => overlay.classList.contains( 'is-open' ),
		setTitle: ( text ) => {
			title.textContent = text;
		},
		open() {
			if ( spec.hidden ) {
				overlay.hidden = false;
			}
			overlay.classList.add( 'is-open' );
		},
		close() {
			overlay.classList.remove( 'is-open' );
			if ( spec.hidden ) {
				overlay.hidden = true;
			}
		},
		async requestClose() {
			if ( ! api.isOpen() ) {
				return;
			}
			if ( ! spec.mayClose || ( await spec.mayClose() ) ) {
				api.close();
			}
		},
	};
	ctx.on( close, 'click', () => api.requestClose() );
	ctx.on( overlay, 'click', ( event ) => {
		if ( event.target === overlay ) {
			api.requestClose();
		}
	} );
	ctx.on( overlay.ownerDocument, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && api.isOpen() ) {
			api.requestClose();
		}
	} );
	return api;
}
