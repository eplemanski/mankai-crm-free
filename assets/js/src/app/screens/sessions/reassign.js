/**
 * Move to another client, as assets/js/session-reassign.js drives the PHP page's dialog: the picker's pick turns Next
 * on and puts the client's name in the question; the confirm step's Move session sends the move through the resource's
 * `reassign` write (the session, the client, whether to email them their booking confirmation), then says so, closes
 * the dialog, and the session is drawn again under its new client. A refusal is shown in the confirm step in the
 * words PHP gave. The dialog is in `<body>` once opened, so every listener is on the document and counts a control as
 * the screen's only while a control in the screen opens that dialog (kit/choice-dialog.js ownedByScreen()).
 */
import { ownedByScreen } from '../../kit/choice-dialog.js';
import { toast } from '../../kit/feedback.js';
import { setUpClientPicker } from '../../shell/legacy.js';
import { runOnSession } from './write.js';

const DIALOG = '.cp-choice-dialog[data-cp-session-reassign]';

/**
 * Shows a refusal in the confirm step, or clears it.
 *
 * @param {Element}     dialog The dialog.
 * @param {string|null} text   The words, or null to hide the line.
 */
function say( dialog, text ) {
	const line = dialog.querySelector( '[data-cp-session-reassign-error]' );
	if ( line ) {
		line.textContent = text || '';
		line.hidden = ! text;
	}
}

/**
 * Sends the move.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} form   The dialog's form.
 * @param {Element} dialog The dialog.
 * @return {Promise<void>} Resolves when done.
 */
async function send( ctx, ws, form, dialog ) {
	const picked = form.querySelector( '.cp-client-picker__value' );
	if ( ! picked || '' === picked.value ) {
		return;
	}
	const go = dialog.querySelector( '[data-cp-session-reassign-go]' );
	const label = go ? go.querySelector( 'span' ) : null;
	const idle = label ? label.textContent : '';
	if ( go && label && go.getAttribute( 'data-cp-session-reassign-busy' ) ) {
		label.textContent = go.getAttribute( 'data-cp-session-reassign-busy' );
	}
	say( dialog, null );
	const mail = dialog.querySelector( '[name="send_email"]' );
	const answer = await runOnSession(
		ctx,
		ws,
		'reassign',
		{
			client: parseInt( picked.value, 10 ) || 0,
			send_email: Boolean( mail && mail.checked ),
		},
		go,
		''
	);
	if ( answer && answer.ok ) {
		toast( {
			variant: 'success',
			title: answer.data.message,
			message: '',
		} );
		dialog.ownerDocument.documentElement.classList.remove(
			'cp-choice-dialog-open'
		);
		dialog.remove();
		return;
	}
	// runOnSession toasts the refusal; the confirm step says it too, as the page's dialog does.
	say(
		dialog,
		( answer && answer.error && answer.error.message ) ||
			ctx.t( 'reassign_fail' )
	);
	if ( label ) {
		label.textContent = idle;
	}
}

/**
 * Takes the dialog's picker and send.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} ws  The workspace.
 */
export function bindReassign( ctx, ws ) {
	const doc = ctx.root.ownerDocument;
	ctx.on( doc, 'click', ( event ) => {
		const opener =
			event.target.closest &&
			event.target.closest(
				'[data-cp-choice-dialog-open="cp-sv-reassign"]'
			);
		if ( opener && ctx.root.contains( opener ) ) {
			const dialog = doc.getElementById( 'cp-sv-reassign' );
			setUpClientPicker(
				dialog && dialog.querySelector( '[data-cp-client-picker]' )
			);
		}
	} );
	ctx.on( doc, 'cp-client-picker:pick', ( event ) => {
		const dialog = event.target.closest && event.target.closest( DIALOG );
		if ( ! dialog || ! ownedByScreen( ctx.root, dialog ) ) {
			return;
		}
		const row = event.detail && event.detail.row;
		const next = dialog.querySelector( '[data-cp-session-reassign-next]' );
		const to = dialog.querySelector( '[data-cp-session-reassign-to]' );
		if ( next ) {
			next.disabled = ! row;
		}
		if ( to ) {
			to.textContent = row ? row.name || row.email || '' : '';
		}
		say( dialog, null );
	} );
	ctx.on( doc, 'submit', ( event ) => {
		const form = event.target;
		const dialog =
			form.matches && form.matches( '[data-cp-session-reassign-form]' )
				? form.closest( DIALOG )
				: null;
		if ( ! dialog || ! ownedByScreen( ctx.root, dialog ) ) {
			return;
		}
		event.preventDefault();
		send( ctx, ws, form, dialog );
	} );
}
