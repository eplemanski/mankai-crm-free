/**
 * What the two editors share around the save: the Close bar with its Save button, the label while saving, the
 * alert above the fields, the unsaved-changes guard (the same mankaiPortalUnsavedGuard the PHP pages start, with the
 * same options and words), the address and the bar after a save, and the notice for an editor that cannot open.
 * As the PHP pages' scripts do it (assets/js/invoice-editor.js, quote-editor.js).
 */
import { h } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap } from '../../kit/frame.js';
import { unsavedGuard } from '../../shell/legacy.js';

/**
 * The green Save button.
 *
 * @param {string} label "Save".
 * @return {HTMLButtonElement} The button.
 */
export function saveButton( label ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--success cp-doc-editor__save',
			id: 'cp-doc-editor-save',
		},
		h( 'span', {
			class: 'dashicons dashicons-saved',
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-doc-editor__save-label' }, label )
	);
}

/**
 * The editor's Close bar: Close, the heading, and the page's buttons, covering the top navigation on one row.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { context, closeUrl, close, heading, right }.
 * @return {Element[]} [ spacer, bar ].
 */
export function editorBar( ctx, spec ) {
	return setCommandBar(
		ctx.root,
		closeBar( {
			context: spec.context,
			closeUrl: spec.closeUrl,
			closeLabel: spec.close,
			title: spec.heading,
			right: spec.right,
			replacesNav: true,
			// Close | Save stay one row at every desktop width (shell/command-bar.css).
			classes: 'cp-ap-context-command-bar--one-row',
		} )
	);
}

/**
 * Puts the editor (or its notice) in the page, after the shell's banners.
 *
 * @param {Object}  ctx The screen's context.
 * @param {Element} el  The editor.
 */
export function place( ctx, el ) {
	contentWrap( ctx.root ).appendChild( el );
}

/**
 * The notice for an editor that cannot open, as the PHP page prints it.
 *
 * @param {string} text "This invoice is not available."
 * @param {string} back "Back to invoices".
 * @param {string} href The list.
 * @return {HTMLElement} The card.
 */
export function unavailable( text, back, href ) {
	return h(
		'div',
		{ class: 'cp-admin-card' },
		h( 'p', null, text + ' ', h( 'a', { href }, back ) )
	);
}

/**
 * The Save button's label while a save runs.
 *
 * @param {Element|null} button The button.
 * @param {boolean}      on     Saving.
 * @param {Object}       words  { save, saving }.
 */
export function setSaving( button, on, words ) {
	if ( ! button ) {
		return;
	}
	button.disabled = on;
	const label = button.querySelector( '.cp-doc-editor__save-label' );
	if ( label ) {
		label.textContent = on ? words.saving : words.save;
	}
}

/**
 * The alert above the fields; '' hides it.
 *
 * @param {Element} alert   The alert.
 * @param {string}  message The words.
 */
export function showAlert( alert, message ) {
	alert.textContent = message || '';
	alert.hidden = ! message;
}

/**
 * The unsaved-changes guard on the form, as the PHP page starts it. A locked editor has none.
 *
 * @param {Element} form   The form.
 * @param {boolean} locked Its charges are locked.
 * @return {Object|null} The guard ({ markDirty, markClean }), or null.
 */
export function guardForm( form, locked ) {
	if ( locked ) {
		return null;
	}
	return unsavedGuard.init( form, {
		exitSelector: 'a.cp-nav-back',
		saveSelector: '',
		ignoreSelector: '[role="combobox"]',
		guardLinks: true,
	} );
}

/**
 * The form never submits itself: Enter in a field would, and the guard would call it saved.
 *
 * @param {Element} form The form.
 */
export function holdSubmit( form ) {
	form.addEventListener( 'submit', ( event ) => event.preventDefault() );
	form.addEventListener( 'keydown', ( event ) => {
		if ( 'Enter' === event.key && 'INPUT' === event.target.tagName ) {
			event.preventDefault();
		}
	} );
}

/**
 * After a save: the guard is clean, the address is the saved record's editor (replaced, not a visit), Close goes
 * to its view, and the heading is its title.
 *
 * @param {Object}      ctx   The screen's context.
 * @param {Object|null} guard The guard.
 * @param {Object}      data  { edit_url, view_url, heading }.
 */
export function afterSave( ctx, guard, data ) {
	if ( guard ) {
		guard.markClean();
	}
	if ( data.edit_url ) {
		ctx.replaceAddress( data.edit_url, { follow: false } );
	}
	const close = ctx.root.querySelector( 'a.cp-nav-back' );
	if ( close && data.view_url ) {
		close.href = data.view_url;
	}
	const heading = ctx.root.querySelector(
		'.cp-ap-context-command-bar__edit-heading-text'
	);
	if ( heading && data.heading ) {
		heading.textContent = data.heading;
	}
}
