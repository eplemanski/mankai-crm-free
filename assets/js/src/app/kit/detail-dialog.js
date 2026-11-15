/**
 * The money details dialog that payments and expenses share (#cp-pay-detail-overlay, the empty shell
 * src/features/payment-records/ajax.php prints in the footer of the finance pages, filled and opened by
 * assets/js/admin-payment-detail.js on the PHP pages). On a browser-drawn money screen the screen owns it:
 * PHP leaves its shell and script out (src/app/screens/payment-records.php), and this part draws the same
 * shell where the footer puts it (the end of #wpwrap), opens it with the same state changes (hidden,
 * aria-hidden, is-open), shows the same loading and error lines, and closes on the backdrop, the close
 * button and Escape. Its hooks (data-cp-pay-detail-dismiss) stay as markup; no script reads them here.
 */
import { h } from '../shell/dom.js';

/**
 * The body's loading or error line, as admin-payment-detail.js draws it.
 *
 * @param {string} state loading or error.
 * @param {string} text  The words.
 * @return {HTMLElement} The line's shell.
 */
function line( state, text ) {
	return h(
		'div',
		{
			class: 'cp-finance-ajax-shell cp-finance-ajax-shell--' + state,
			role: 'loading' === state ? 'status' : 'alert',
			'aria-live': 'loading' === state ? 'polite' : null,
		},
		h( 'p', { class: 'cp-pay-detail-loading' }, text )
	);
}

/**
 * The empty shell, as the footer prints it.
 *
 * @param {Object}      words   { close }.
 * @param {HTMLElement} titleEl The title.
 * @param {HTMLElement} body    The body.
 * @return {HTMLElement} The overlay, hidden.
 */
function shell( words, titleEl, body ) {
	const dismiss = { 'data-cp-pay-detail-dismiss': true };
	return h(
		'div',
		{
			id: 'cp-pay-detail-overlay',
			class: 'cp-pay-detail-overlay cp-shell-overlay',
			hidden: true,
			'aria-hidden': 'true',
		},
		h(
			'div',
			Object.assign(
				{
					class: 'cp-pay-detail-backdrop',
					tabindex: '-1',
					'aria-hidden': 'true',
				},
				dismiss
			)
		),
		h(
			'div',
			{
				class: 'cp-pay-detail-modal cp-shell-popup cp-shell-popup--dialog',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': 'cp-pay-detail-title',
			},
			h(
				'div',
				{ class: 'cp-pay-detail-modal__head cp-shell-popup__header' },
				titleEl,
				h(
					'button',
					Object.assign(
						{
							type: 'button',
							class: 'cp-pay-detail-close cp-sv-side-panel__close cp-shell-popup__close',
							'aria-label': words.close,
						},
						dismiss
					),
					'×'
				)
			),
			body
		)
	);
}

/**
 * Makes the dialog (or takes the one already on the page) and its controls.
 *
 * @param {Object} ctx   The screen's context (on, root).
 * @param {Object} words { title, close, loading }.
 * @return {Object} { overlay, body, open(), close(), isOpen(), title( text ), loading(), error( text ),
 *                  show( title, content ), remove() }.
 */
export function detailDialog( ctx, words ) {
	const doc = ctx.root.ownerDocument;
	const titleEl = h(
		'h2',
		{ id: 'cp-pay-detail-title', class: 'cp-shell-popup__title' },
		words.title
	);
	const body = h(
		'div',
		{
			class: 'cp-pay-detail-modal__body cp-shell-popup__body',
			id: 'cp-pay-detail-body',
		},
		line( 'loading', words.loading )
	);
	const overlay = shell( words, titleEl, body );
	const old = doc.getElementById( 'cp-pay-detail-overlay' );
	if ( old ) {
		old.remove();
	}
	( doc.getElementById( 'wpwrap' ) || doc.body ).append( overlay );
	const isOpen = () => ! overlay.hidden;
	const api = {
		overlay,
		body,
		isOpen,
		open() {
			overlay.removeAttribute( 'hidden' );
			overlay.setAttribute( 'aria-hidden', 'false' );
			overlay.classList.add( 'is-open' );
		},
		close() {
			overlay.setAttribute( 'hidden', 'hidden' );
			overlay.setAttribute( 'aria-hidden', 'true' );
			overlay.classList.remove( 'is-open' );
		},
		title( text ) {
			titleEl.textContent = text;
		},
		loading() {
			titleEl.textContent = words.loading;
			body.replaceChildren( line( 'loading', words.loading ) );
		},
		error( text ) {
			body.replaceChildren( line( 'error', text ) );
		},
		show( title, content ) {
			titleEl.textContent = title;
			body.replaceChildren( content );
		},
		remove: () => overlay.remove(),
	};
	ctx.on( overlay, 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		if ( target && target.closest( '[data-cp-pay-detail-dismiss]' ) ) {
			event.preventDefault();
			api.close();
		}
	} );
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && isOpen() ) {
			event.preventDefault();
			api.close();
		}
	} );
	return api;
}
