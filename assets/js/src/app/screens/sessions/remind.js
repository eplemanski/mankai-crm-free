/**
 * The Balance due dialog's Send reminder, as assets/js/session-booking-reminders.js sends it on the PHP page: the
 * confirm step's button posts the payment reminder through the resource's `remind` write (a message in Messages and an
 * email to the client), says how it went, and closes the dialog. The dialog was moved to `<body>` when it opened, so
 * the click is read on the document and counted as the screen's only while a control in the screen opens that dialog
 * (kit/choice-dialog.js ownedByScreen()).
 */
import { ownedByScreen } from '../../kit/choice-dialog.js';
import { toast } from '../../kit/feedback.js';
import { runOnSession } from './write.js';

/**
 * Closes the dialog and puts the page back as the dialog script's close does; the pane drawn again has its own copy.
 *
 * @param {Element} dialog The open dialog (in `<body>`).
 */
function closeDialog( dialog ) {
	dialog.ownerDocument.documentElement.classList.remove(
		'cp-choice-dialog-open'
	);
	dialog.remove();
}

/**
 * Takes the confirm step's Send reminder.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} ws  The workspace.
 */
export function bindRemind( ctx, ws ) {
	ctx.on( ctx.root.ownerDocument, 'click', async ( event ) => {
		const button = event.target.closest
			? event.target.closest(
					'.cp-choice-dialog [data-cp-na-pay-reminder]'
				)
			: null;
		if ( ! button || ! ownedByScreen( ctx.root, button ) ) {
			return;
		}
		event.preventDefault();
		const answer = await runOnSession(
			ctx,
			ws,
			'remind',
			{ pay_type: button.getAttribute( 'data-cp-na-pay-type' ) || '' },
			button
		);
		if ( answer && answer.ok ) {
			toast( {
				variant: 'success',
				title: ctx.t( 'remind_sent' ),
				message: answer.data.message,
			} );
			closeDialog( button.closest( '.cp-choice-dialog' ) );
		}
	} );
}
