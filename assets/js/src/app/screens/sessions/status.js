/**
 * The session's status pill, as assets/js/session-status-picker.js drives it on the PHP page: a status picked from
 * the list is sent through the resource's `status` write. A change the client hears about comes back as the confirm's
 * words instead of being saved; the CRM's own dialog shows them, and only a yes sends the change again, confirmed. A
 * no leaves everything as it was. The pane (and with it the pill and the header's status) is drawn again from the
 * write's answer.
 */
import { confirm, toast } from '../../kit/feedback.js';
import { runOnSession } from './write.js';

/**
 * Sends the change, asks first when the server says to, and says how it went.
 *
 * @param {Object}  ctx       The screen's context.
 * @param {Object}  ws        The workspace.
 * @param {Element} root      The status bar.
 * @param {string}  status    The status picked.
 * @param {boolean} confirmed Whether the person said yes to the confirm.
 * @return {Promise<void>} Resolves when done.
 */
async function change( ctx, ws, root, status, confirmed ) {
	root.setAttribute( 'data-busy', '1' );
	const answer = await runOnSession(
		ctx,
		ws,
		'status',
		{ status, confirmed },
		null,
		ctx.t( 'status_error' )
	);
	root.removeAttribute( 'data-busy' );
	if ( ! answer || ! answer.ok ) {
		return;
	}
	if ( answer.data.confirm ) {
		const words = answer.data.confirm;
		const yes = await confirm( {
			title: words.title,
			message: words.message,
			confirmLabel: words.ok,
			cancelLabel: words.cancel,
			danger: words.danger,
		} );
		if ( yes ) {
			await change( ctx, ws, root, status, true );
		}
		return;
	}
	toast( {
		variant: 'success',
		title: ctx.t( 'status_done' ),
		message: answer.data.label,
	} );
}

/**
 * Takes the status pill's list.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} ws  The workspace.
 */
export function bindStatusPicker( ctx, ws ) {
	ctx.on( ctx.root, 'click', ( event ) => {
		const option = event.target.closest(
			'[data-cp-session-status-picker] .cp-sv-status-picker__opt'
		);
		if ( ! option ) {
			return;
		}
		event.preventDefault();
		const root = option.closest( '[data-cp-session-status-picker]' );
		const status = option.getAttribute( 'data-status' ) || '';
		if ( ! root || '1' === root.getAttribute( 'data-busy' ) ) {
			return;
		}
		// The list closes first, so nothing of it stays open behind the dialog.
		const details = root.querySelector( 'details' );
		if ( details ) {
			details.open = false;
		}
		if ( ! status || root.getAttribute( 'data-status' ) === status ) {
			return;
		}
		change( ctx, ws, root, status, false );
	} );
}
