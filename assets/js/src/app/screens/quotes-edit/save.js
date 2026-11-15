/**
 * The quote editor's Save and Save & send, as the PHP page's script does them (assets/js/quote-editor.js save(),
 * confirmSend(), savedQuote(), syncSendLabel()): sending needs someone to send to; Save & send asks "Send this
 * quote?" (another sentence for a quote already sent); while it runs both buttons are off and the running one says
 * so; a send that failed keeps the save and says why above the fields; after a save the form is clean, the address
 * is the saved quote's editor, Close goes to its view, the heading is its title, the send button's label follows its
 * status, and the preview is asked for again.
 *
 * The write is the resource's `save` (with `send`) carrying the quote's version and one request id per set of fields
 * and send: the same save sent again after a lost answer keeps its id, so the server saves and emails once.
 */
import { toast, confirm } from '../../kit/feedback.js';
import { afterSave, showAlert } from '../doc-editor/save.js';
import { formArgs } from './form.js';

const OWN_WORDS = [ 'invalid', 'forbidden', 'not_found', 'conflict' ];

/**
 * A refusal above the fields and in a toast; a missing client opens Details at the client box.
 *
 * @param {Object}      s       The editor (index.js).
 * @param {Object|null} problem { code, message }, or null for the editor's own "could not be saved".
 * @param {string}      [title] The toast's title (Not saved by default).
 */
export function showProblem( s, problem, title ) {
	const message = ( problem && problem.message ) || s.w.failed;
	showAlert( s.parts.alert, message );
	toast( { variant: 'error', title: title || s.w.failed_title, message } );
	if ( problem && 'client_required' === problem.code ) {
		s.tabs.select( 'details' );
		s.details.picker.search.focus();
	}
}

/**
 * Both buttons while a save runs: off, and the one that runs it says so.
 *
 * @param {Object}  s       The editor.
 * @param {boolean} on      Saving.
 * @param {boolean} sending It is a send.
 */
function setSaving( s, on, sending ) {
	s.saving = on;
	[ s.save, s.send ].forEach( ( button ) => {
		button.disabled = on;
	} );
	s.save.querySelector( '.cp-doc-editor__save-label' ).textContent =
		on && ! sending ? s.w.saving : s.w.save;
	if ( on && sending ) {
		s.send.textContent = s.w.sending;
	}
}

/**
 * The send button's label: Save & resend for a sent quote, else the label it was printed with.
 *
 * @param {Object} s The editor.
 */
export function syncSendLabel( s ) {
	s.send.textContent =
		'sent' === s.status ? s.w.resend : s.send.dataset.label;
}

/**
 * What a save answered.
 *
 * @param {Object} s    The editor.
 * @param {Object} data The saved quote's reply (mankai_quote_editor_saved_reply()).
 */
function saved( s, data ) {
	afterSave( s.ctx, s.guard, data );
	showAlert( s.parts.alert, data.send_fail ? data.notice : '' );
	s.parts.idInput.value = String( data.id );
	s.status = String( data.status || s.status );
	if ( data.send_fail ) {
		toast( {
			variant: 'error',
			title: s.w.not_sent_title,
			message: data.notice,
		} );
	} else {
		toast( {
			variant: 'success',
			title: data.sent ? s.w.sent_title : s.w.saved_title,
			message: data.notice,
		} );
	}
	// The sheet now carries the quote number and status.
	s.preview.schedule();
}

/**
 * Saves, and sends when asked.
 *
 * @param {Object}  s    The editor.
 * @param {boolean} send Send it too.
 * @return {Promise<void>} Resolves when shown.
 */
async function save( s, send ) {
	if ( s.d.locked || s.saving ) {
		return;
	}
	if ( send && ! s.details.picker.input.value ) {
		showProblem( s, { code: 'client_required', message: s.w.need_client } );
		return;
	}
	const args = Object.assign( formArgs( s.form, s.lines ), {
		send,
		version: s.version,
	} );
	const action = JSON.stringify( args );
	setSaving( s, true, send );
	const answer = await s.ctx
		.ask( {
			id: 'save',
			resource: 'quote-editor',
			op: 'save',
			args: Object.assign( {}, args, { request_id: s.ids.of( action ) } ),
		} )
		.catch( () => null );
	setSaving( s, false, send );
	if ( ! answer ) {
		return;
	}
	s.ids.settle( action, answer );
	if ( answer.ok ) {
		s.version = answer.meta.record.version;
		saved( s, answer.data );
	} else {
		const fields = Object.keys( answer.error.fields || {} );
		showProblem( s, {
			code: fields[ 0 ] || answer.error.code,
			message: OWN_WORDS.includes( answer.error.code )
				? answer.error.message
				: '',
		} );
	}
	syncSendLabel( s );
}

/**
 * The bar's buttons.
 *
 * @param {Object} s The editor.
 */
export function bindSave( s ) {
	s.save.addEventListener( 'click', () => save( s, false ) );
	s.send.addEventListener( 'click', () =>
		confirm( {
			title: s.w.send_title,
			message:
				'sent' === s.status
					? s.w.resend_message
					: s.d.words.send_message,
			confirmLabel: s.w.send_confirm,
			cancelLabel: s.w.cancel,
		} ).then( ( ok ) => ok && save( s, true ) )
	);
}
