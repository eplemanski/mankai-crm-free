/**
 * The invoice editor's Save, as the PHP page's script does it (assets/js/invoice-editor.js saveInvoice(),
 * sendSave(), savedInvoice()): a draft can be saved without a client, opening one needs a client; the save that
 * opens a draft asks "Open this invoice?" first when it would email the client; while it runs the button says
 * Saving…; a refusal shows its words above the fields and in a toast; a save marks the form clean, writes the
 * saved invoice's editor address, points Close at its view, shows its title, turns Draft or Open into the open note
 * once it is open, and asks for the preview again (the sheet now carries the invoice number).
 *
 * The write is the resource's `save` with the invoice's version and one request id per set of fields: sending the
 * same fields again after a lost answer reuses the id, so the server saves and emails once.
 */
import { toast, confirm } from '../../kit/feedback.js';
import { afterSave, setSaving, showAlert } from '../doc-editor/save.js';
import { formArgs } from './form.js';

/** Refusals whose words are the editor's own. */
const OWN_WORDS = [ 'invalid', 'forbidden', 'not_found', 'conflict' ];

/**
 * A refusal above the fields and in a toast; a missing client opens Details at the client box.
 *
 * @param {Object}      s       The editor (index.js).
 * @param {Object|null} problem { code, message }, or null for the editor's own "could not be saved".
 */
export function showProblem( s, problem ) {
	const message = ( problem && problem.message ) || s.w.failed;
	showAlert( s.parts.alert, message );
	toast( { variant: 'error', title: s.w.failed_title, message } );
	if ( problem && 'client_required' === problem.code ) {
		s.tabs.select( 'details' );
		s.details.picker.search.focus();
	}
}

/**
 * Once open, the invoice cannot go back to draft: the choice gives way to the open note.
 *
 * @param {HTMLFormElement} form The form.
 */
function markOpened( form ) {
	const choices = form.querySelector( '#cp-doc-editor-status' );
	if ( choices ) {
		choices.querySelectorAll( 'input' ).forEach( ( input ) => {
			input.disabled = true;
		} );
		choices.hidden = true;
	}
	form.querySelector( '#cp-doc-editor-status-open' ).hidden = false;
}

/**
 * The checked Draft or Open choice.
 *
 * @param {HTMLFormElement} form The form.
 * @return {Element|null} The radio.
 */
function draftChoice( form ) {
	return form.querySelector(
		'input[name="cp_general_invoice_save_as_draft"]:checked'
	);
}

/**
 * The name of the client this save would email, or null when it emails nobody: only the save that turns a draft
 * into an open invoice does, and only when the invoice email is on and the client has an address.
 *
 * @param {Object} s The editor.
 * @return {string|null} The name.
 */
function clientToEmail( s ) {
	const draft = draftChoice( s.form );
	const key = s.details.picker.input.value;
	if ( ! s.d.open_mail || ! draft || '1' === draft.value || ! key ) {
		return null;
	}
	const option = s.picker.option( key );
	const name =
		option && option.querySelector( '.cp-doc-editor__option-name' );
	return name && option.querySelector( '.cp-doc-editor__option-email' )
		? name.textContent
		: null;
}

/**
 * Sends the save and shows what came back.
 *
 * @param {Object} s The editor.
 * @return {Promise<void>} Resolves when shown.
 */
async function send( s ) {
	const args = Object.assign( formArgs( s.form, s.lines ), {
		version: s.version,
	} );
	const action = JSON.stringify( args );
	s.saving = true;
	setSaving( s.save, true, s.w );
	const answer = await s.ctx
		.ask( {
			id: 'save',
			resource: 'invoice-editor',
			op: 'save',
			args: Object.assign( {}, args, { request_id: s.ids.of( action ) } ),
		} )
		.catch( () => null );
	s.saving = false;
	setSaving( s.save, false, s.w );
	if ( ! answer ) {
		return; // The screen has gone.
	}
	s.ids.settle( action, answer );
	if ( ! answer.ok ) {
		const fields = Object.keys( answer.error.fields || {} );
		const own = OWN_WORDS.includes( answer.error.code );
		showProblem( s, {
			code: fields[ 0 ] || answer.error.code,
			message: own ? answer.error.message : '',
		} );
		return;
	}
	s.version = answer.meta.record.version;
	s.parts.idInput.value = String( answer.data.id );
	afterSave( s.ctx, s.guard, answer.data );
	showAlert( s.parts.alert, '' );
	if ( 'open' === answer.data.status ) {
		markOpened( s.form );
	}
	toast( {
		variant: 'success',
		title: s.w.saved_title,
		message: answer.data.notice,
	} );
	// The sheet now carries the invoice number.
	s.preview.schedule();
}

/**
 * Save, from the bar's button.
 *
 * @param {Object} s The editor.
 */
export function onSave( s ) {
	if ( s.d.locked || s.saving ) {
		return;
	}
	const draft = draftChoice( s.form );
	if (
		( ! draft || '1' !== draft.value ) &&
		! s.details.picker.input.value
	) {
		showProblem( s, { code: 'client_required', message: s.w.need_client } );
		return;
	}
	const name = clientToEmail( s );
	if ( null === name ) {
		send( s );
		return;
	}
	confirm( {
		title: s.w.open_title,
		message: String( s.w.open_message ).replace( '%s', name ),
		confirmLabel: s.w.open_confirm,
		cancelLabel: s.w.cancel,
	} ).then( ( ok ) => ok && send( s ) );
}
