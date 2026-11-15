/**
 * The invoice view's actions on a browser-drawn invoices screen, from its Actions menu: send a payment
 * reminder, cancel, reopen and delete ([data-cp-ws-invoice-remind], [data-cp-ws-invoice-cancel] with
 * data-cp-mode, [data-cp-ws-invoice-delete]). The same questions as assets/js/cp-workspace.js asks, and,
 * where the item says Undo is on (data-cp-undo="1"), no question: the action at once and an Undo offer, as
 * assets/js/cp-undo.js does (it leaves app markup alone). Then the resource's write
 * (src/app/resources/invoices.php), which answers with the list and the view as they now are in the same
 * request (kit/workspace.js write()). Record payment is the shell's own form (quick-create-payment.js); the
 * screen draws the list and the view again when it says a payment was recorded (index.js).
 */
import { confirm, toast } from '../../kit/feedback.js';
import { offerUndo, offerUndoAfterReload } from '../../shell/legacy.js';

/** The menu's items and the attribute that names their invoice. */
const ITEMS = [
	{
		selector: '[data-cp-ws-invoice-remind]',
		attr: 'data-cp-ws-invoice-remind',
	},
	{
		selector: '[data-cp-ws-invoice-cancel]',
		attr: 'data-cp-ws-invoice-cancel',
	},
	{
		selector: '[data-cp-ws-invoice-delete]',
		attr: 'data-cp-ws-invoice-delete',
	},
];

/**
 * Which write a menu item runs.
 *
 * @param {Element} button The item.
 * @return {string} remind, cancel, reopen or delete.
 */
function actionOf( button ) {
	if ( button.hasAttribute( 'data-cp-ws-invoice-remind' ) ) {
		return 'remind';
	}
	if ( button.hasAttribute( 'data-cp-ws-invoice-delete' ) ) {
		return 'delete';
	}
	return 'reopen' === button.getAttribute( 'data-cp-mode' )
		? 'reopen'
		: 'cancel';
}

/**
 * Asks before an action, as cp-workspace.js does; an item with Undo on is not asked (cp-undo.js).
 *
 * @param {Function} t      Words.
 * @param {string}   key    The action.
 * @param {Element}  button The item.
 * @return {Promise<boolean>} True to go on.
 */
function ask( t, key, button ) {
	const undo =
		'1' === button.getAttribute( 'data-cp-undo' ) &&
		( 'delete' === key || 'cancel' === key );
	if ( undo ) {
		return Promise.resolve( true );
	}
	return confirm( {
		title: t( key + '_title' ),
		message: t( key + '_message' ),
		confirmLabel: t( key + '_ok' ),
		cancelLabel:
			'cancel' === key || 'reopen' === key ? t( 'keep' ) : t( 'cancel' ),
		danger: 'cancel' === key || 'delete' === key,
	} );
}

/**
 * What the screen shows once a write has answered: the toast cp-workspace.js shows, or the Undo offer.
 * After an Undo offer the page loads again, as cp-undo.js loads it (for a delete, the list's own address
 * without the invoice), and cp-undo.js shows the offer there; without that, the offer now and the address
 * drawn as a page load draws it.
 *
 * @param {Object} ctx    The screen's context.
 * @param {string} key    The action.
 * @param {Object} answer The write's answer.
 */
function after( ctx, key, answer ) {
	const t = ctx.t;
	if ( ! answer.ok ) {
		toast( {
			variant: 'error',
			title: t( 'error' ),
			message: answer.error.message,
		} );
		return;
	}
	// With an Undo offer, as cp-undo.js: the page loads again (a deleted invoice's list without it), offering it.
	const away = new window.URL( window.location.href );
	away.searchParams.delete( 'cp_invoice_id' );
	const address = 'delete' === key ? away.toString() : '';
	if ( offerUndoAfterReload( answer.data.undo, address ) ) {
		return;
	}
	if ( offerUndo( answer.data.undo ) ) {
		ctx.navigate( address || window.location.href, { replace: true } );
		return;
	}
	toast( {
		variant: 'delete' === key ? 'destructive' : 'success',
		title: t( 'done' ),
		message: answer.data.message,
	} );
}

/**
 * Takes the view's action items.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} ws   The workspace (kit/workspace.js).
 * @param {Object} host Its pane host.
 */
export function bindInvoiceActions( ctx, ws, host ) {
	const busy = new Set();
	ITEMS.forEach( ( item ) =>
		host.onAction( item.selector, async ( button ) => {
			const key = actionOf( button );
			const id = parseInt( button.getAttribute( item.attr ) || '0', 10 );
			if (
				! id ||
				busy.has( id ) ||
				! ( await ask( ctx.t, key, button ) )
			) {
				return;
			}
			const record = ws.record();
			busy.add( id );
			const answer = await ws.write(
				key,
				{ id, version: record.id === id ? record.version : '' },
				{ control: button, removes: 'delete' === key }
			);
			busy.delete( id );
			if ( answer ) {
				after( ctx, key, answer );
			}
		} )
	);
}
