/**
 * The New template and Edit template dialog (renderer.php, mankai_comm_admin_quick_emails_echo_modal()),
 * opened, filled and closed as assets/js/quick-emails.js does it on the PHP page: `is-open` and aria-hidden on
 * the overlay, the page behind not scrolling, the name focused on opening, closed by ×, Cancel, a click on
 * the overlay itself or Escape. Save goes through the resource (index.js); a template that changed
 * meanwhile fills the dialog with what it is now.
 */
import { h } from '../../shell/dom.js';
import { isBusy } from '../../kit/busy.js';

/**
 * A labelled field of the dialog.
 *
 * @param {string}      id    The control's id.
 * @param {string}      label The label.
 * @param {HTMLElement} input The control.
 * @return {HTMLElement} The field.
 */
const field = ( id, label, input ) =>
	h(
		'div',
		{ class: 'cp-qem-field' },
		h( 'label', { class: 'cp-comm-qe-label', for: id }, label ),
		input
	);

/**
 * The dialog, closed.
 *
 * @param {Object} t Words.
 * @return {Object} { overlay, parts: { title, close, cancel, save, id, name, body } }.
 */
function modalMarkup( t ) {
	const parts = {
		title: h(
			'h2',
			{
				class: 'cp-qem-modal__title cp-shell-popup__title',
				id: 'cp-qe-modal-title',
			},
			t( 'new_title' )
		),
		close: h(
			'button',
			{
				type: 'button',
				class: 'cp-qem-modal__close cp-pay-detail-close cp-shell-popup__close',
				id: 'cp-qe-close',
				'aria-label': t( 'close' ),
			},
			'×'
		),
		id: h( 'input', { type: 'hidden', id: 'cp-qe-edit-id', value: '' } ),
		name: h( 'input', {
			type: 'text',
			id: 'cp-qe-title',
			placeholder: t( 'name_placeholder' ),
		} ),
		body: h( 'textarea', {
			id: 'cp-qe-body',
			rows: '8',
			placeholder: t( 'body_placeholder' ),
		} ),
		cancel: h(
			'button',
			{
				type: 'button',
				id: 'cp-qe-cancel',
				class: 'crm-btn crm-btn--secondary',
			},
			t( 'cancel' )
		),
		save: h(
			'button',
			{
				type: 'button',
				id: 'cp-qe-save',
				class: 'crm-btn crm-btn--success',
			},
			t( 'save_template' )
		),
	};
	const overlay = h(
		'div',
		{
			class: 'cp-qem-overlay cp-shell-overlay',
			id: 'cp-qe-overlay',
			'aria-hidden': 'true',
		},
		h(
			'div',
			{
				class: 'cp-qem-modal cp-shell-popup cp-shell-popup--dialog',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': 'cp-qe-modal-title',
			},
			h(
				'div',
				{ class: 'cp-qem-modal__head cp-shell-popup__header' },
				parts.title,
				parts.close
			),
			h(
				'div',
				{ class: 'cp-qem-modal__body cp-shell-popup__body' },
				parts.id,
				field( 'cp-qe-title', t( 'template_name' ), parts.name ),
				field( 'cp-qe-body', t( 'message_body' ), parts.body )
			),
			h(
				'div',
				{ class: 'cp-qem-modal__foot cp-shell-popup__footer' },
				parts.cancel,
				parts.save
			)
		)
	);
	return { overlay, parts };
}

/**
 * Makes the dialog.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Function} onSave ( { id, title, body, version }, button ) => Promise: the refusal's fields
 *                          (current: the template as it now is, after a conflict), null when saved,
 *                          undefined when a save was already in flight.
 * @return {Object} { overlay, open( row|null ), close(), isOpen() }.
 */
export function createModal( ctx, onSave ) {
	const t = ctx.t;
	const { overlay, parts } = modalMarkup( t );
	const doc = overlay.ownerDocument;
	let editing = null;

	const isOpen = () => overlay.classList.contains( 'is-open' );
	const lock = ( on ) => {
		doc.body.style.overflow = on ? 'hidden' : '';
		doc.body.toggleAttribute( 'data-mankai-app-lock', on );
	};

	/**
	 * Fills the dialog for a template, or empties it for a new one.
	 *
	 * @param {Object|null} row The template, or null.
	 */
	function fill( row ) {
		editing = row;
		parts.title.textContent = row ? t( 'edit_title' ) : t( 'new_title' );
		parts.id.value = row ? row.id : '';
		parts.name.value = row ? row.title : '';
		parts.body.value = row ? row.body : '';
	}

	function open( row ) {
		fill( row );
		overlay.classList.add( 'is-open' );
		overlay.setAttribute( 'aria-hidden', 'false' );
		lock( true );
		parts.name.focus();
	}

	function close() {
		overlay.classList.remove( 'is-open' );
		overlay.setAttribute( 'aria-hidden', 'true' );
		lock( false );
	}

	ctx.on( parts.cancel, 'click', close );
	ctx.on( parts.close, 'click', close );
	ctx.on( overlay, 'click', ( event ) => {
		if ( event.target === overlay ) {
			close();
		}
	} );
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && isOpen() ) {
			close();
		}
	} );
	ctx.on( parts.save, 'click', async () => {
		if ( isBusy( parts.save ) ) {
			return;
		}
		parts.save.textContent = t( 'saving' );
		const refused = await onSave(
			{
				id: editing ? editing.id : '',
				title: parts.name.value,
				body: parts.body.value,
				version: editing ? editing.version : '',
			},
			parts.save
		);
		parts.save.textContent = t( 'save_template' );
		if ( undefined === refused ) {
			return; // Already saving: the second press sent nothing.
		}
		if ( refused && refused.current ) {
			// Changed elsewhere: the dialog shows the template as it is now, and the next Save is made on it.
			fill( refused.current );
		} else if ( ! refused ) {
			close();
			fill( null );
		}
	} );

	return { overlay, open, close, isOpen };
}
