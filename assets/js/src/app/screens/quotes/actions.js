/**
 * The quote view's actions on a browser-drawn quotes screen: send, resend, extend, mark accepted, mark
 * declined and delete, from the buttons the server-made view carries ([data-cp-quote-action]). The same
 * questions as assets/js/quote-workspace.js asks (which leaves app markup alone), then the resource's write
 * (src/app/resources/quotes.php, mankai_quote_staff_action()), which answers with the list and the view as
 * they now are in the same request (kit/workspace.js write()).
 */
import { confirm, toast } from '../../kit/feedback.js';
import { offerUndo } from '../../shell/legacy.js';

/** Action => what its question has (a note, a red button). */
const ACTIONS = {
	send: {},
	resend: {},
	extend: {},
	accept: {},
	decline: { note: true },
	delete: { danger: true },
};

/** Statuses of a quote the client already has: deleting one asks its own question. */
const SENT = [ 'sent', 'changes_requested', 'declined' ];

/**
 * Asks before an action, as quote-workspace.js does; a decline may carry a note.
 *
 * @param {Function} t   Words.
 * @param {string}   key The action.
 * @return {Promise<Object|null>} The action's own arguments, or null when the person said no.
 */
async function ask( t, key ) {
	let note = '';
	const spec = {
		title: t( key + '_title' ),
		message: t( key + '_message' ),
		confirmLabel: t( key + '_ok' ),
		cancelLabel: t( 'cancel' ),
		danger: Boolean( ACTIONS[ key ].danger ),
	};
	if ( ACTIONS[ key ].note ) {
		Object.assign( spec, {
			notePlaceholder: t( 'decline_note' ),
			noteMaxlength: 500,
			onNote: ( value ) => {
				note = value;
			},
		} );
	}
	if ( ! ( await confirm( spec ) ) ) {
		return null;
	}
	return ACTIONS[ key ].note ? { reason: note } : {};
}

/**
 * Asks before a delete: where it can be undone, only a quote the client has asks (its link stops
 * working); otherwise both questions are asked, as quote-workspace.js does.
 *
 * @param {Function} t      Words.
 * @param {string}   status The quote's stored status.
 * @param {boolean}  undo   A delete can be undone.
 * @return {Promise<Object|null>} { confirm } when it may go, null when the person said no.
 */
async function askDelete( t, status, undo ) {
	const sent = SENT.includes( status );
	const again = () =>
		confirm( {
			title: t( 'delete_sent_title' ),
			message: t( 'delete_sent_message' ),
			confirmLabel: t( 'delete_ok' ),
			cancelLabel: t( 'cancel' ),
			danger: true,
		} ).then( ( yes ) => ( yes ? { confirm: true } : null ) );
	if ( undo ) {
		return sent ? again() : {};
	}
	if ( ! ( await ask( t, 'delete' ) ) ) {
		return null;
	}
	return sent ? again() : {};
}

/**
 * Takes the view's action buttons.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} ws    The workspace (kit/workspace.js).
 * @param {Object} host  Its pane host.
 * @param {Object} words { undo }: a delete can be undone.
 */
export function bindQuoteActions( ctx, ws, host, words ) {
	const t = ctx.t;
	const busy = new Set();
	host.onAction( '[data-cp-quote-action]', async ( button ) => {
		const key = button.getAttribute( 'data-cp-quote-action' );
		const id = parseInt(
			button.getAttribute( 'data-cp-quote-id' ) || '0',
			10
		);
		if ( ! ACTIONS[ key ] || ! id || busy.has( id ) ) {
			return;
		}
		const more =
			'delete' === key
				? await askDelete(
						t,
						button.getAttribute( 'data-cp-quote-status' ) || '',
						words.undo
					)
				: await ask( t, key );
		if ( ! more ) {
			return;
		}
		const record = ws.record();
		busy.add( id );
		const args = Object.assign(
			{ id, version: record.id === id ? record.version : '' },
			more
		);
		const answer = await ws.write( key, args, {
			control: button,
			removes: 'delete' === key,
		} );
		busy.delete( id );
		if ( ! answer ) {
			return;
		}
		if ( ! answer.ok ) {
			toast( {
				variant: 'error',
				title: t( 'error' ),
				message: answer.error.message,
			} );
		} else if ( ! ( 'delete' === key && offerUndo( answer.data.undo ) ) ) {
			toast( {
				variant: 'delete' === key ? 'destructive' : 'success',
				title: t( 'done' ),
				message: answer.data.message,
			} );
		}
	} );
}
