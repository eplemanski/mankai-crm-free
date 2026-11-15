/**
 * Record a payment, step by step (payment-chooser-dialog.php and payment-chooser.js on the PHP page): the
 * shared choice dialog (opened, closed and paged by the reused choice-dialog.js) with "Who paid?" (the
 * shared client picker, its searches answered by `payment-records.clients`) and "What is it for?" (the
 * client's open sessions and invoices, `payment-records.items`). Picking one hands it to the shell's
 * Record payment form with the event the PHP page uses (cp:record-payment-for); the form's Change asks for
 * this dialog again (cp:payment-chooser-reopen).
 */
import { h } from '../../shell/dom.js';
import { clientPickerApi } from '../../shell/legacy.js';
import { setActive, activeIndex } from './chooser-items.js';
import { chooserMarkup, CHOOSER_ID } from './chooser-markup.js';
import { loadClients, loadItems, pickItem } from './chooser-steps.js';

/**
 * The row an event happened on.
 *
 * @param {Event} event The event.
 * @return {HTMLElement|null} The row.
 */
const rowOf = ( event ) =>
	event.target instanceof Element
		? event.target.closest( '.cp-pay-chooser__row' )
		: null;

/**
 * Binds the list of the second step: arrows and Enter, the pointer, a click.
 *
 * @param {Object} s The chooser's state.
 */
function bindList( s ) {
	const rows = () => [ ...s.list.querySelectorAll( '[role="option"]' ) ];
	s.ctx.on( s.list, 'keydown', ( event ) => {
		const all = rows();
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			const next =
				activeIndex( s.list ) + ( 'ArrowDown' === event.key ? 1 : -1 );
			if ( all.length ) {
				setActive(
					s.list,
					Math.max( 0, Math.min( all.length - 1, next ) )
				);
			}
		} else if ( 'Enter' === event.key && all[ activeIndex( s.list ) ] ) {
			event.preventDefault();
			pickItem( s, all[ activeIndex( s.list ) ] );
		}
	} );
	s.ctx.on( s.list, 'mousemove', ( event ) => {
		const row = rowOf( event );
		if ( row && ! row.classList.contains( 'is-active' ) ) {
			setActive( s.list, rows().indexOf( row ) );
		}
	} );
	s.ctx.on( s.list, 'click', ( event ) => {
		const row = rowOf( event );
		if ( row ) {
			pickItem( s, row );
		}
	} );
}

/**
 * Makes the dialog and binds its steps.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { dialog, open( reopenFor ), started(), remove() }.
 */
export function createChooser( ctx ) {
	const dialog = chooserMarkup( ctx.t );
	const s = {
		ctx,
		t: ctx.t,
		dialog,
		picker: dialog.querySelector( '[data-cp-client-picker]' ),
		list: dialog.querySelector( '#cp-pay-chooser-items' ),
		el: ( id ) => dialog.querySelector( '#' + id ),
		client: null,
		clientsAsked: 0,
		itemsAsked: 0,
	};
	const input = () => s.el( 'cp-pay-chooser-q' );
	const resetWho = () => {
		input().value = '';
		const people = clientPickerApi();
		if ( people ) {
			people.setRows( s.picker, [], {} );
		}
		loadClients( s, '' );
	};
	ctx.on( s.picker, 'cp-client-picker:query', ( event ) =>
		loadClients( s, event.detail.term )
	);
	ctx.on( s.picker, 'cp-client-picker:retry', () =>
		loadClients( s, input().value.trim() )
	);
	ctx.on( s.picker, 'cp-client-picker:pick', ( event ) => {
		const row = event.detail && event.detail.row;
		if ( row ) {
			s.client = { id: String( row.id ), name: row.name };
			s.el( 'cp-pay-chooser-go-what' ).click();
			loadItems( s );
		}
	} );
	bindList( s );

	return {
		dialog,
		/**
		 * Opens the dialog: on its first step, or on the second for the client the form was opened for.
		 *
		 * @param {string} reopenFor The client to go back to ('' for a fresh start).
		 */
		open( reopenFor ) {
			const opener = h( 'button', {
				type: 'button',
				hidden: true,
				'data-cp-choice-dialog-open': CHOOSER_ID,
			} );
			dialog.ownerDocument.body.append( opener );
			opener.click();
			opener.remove();
			if ( reopenFor && s.client && s.client.id === reopenFor ) {
				s.el( 'cp-pay-chooser-go-what' ).click();
				loadItems( s );
			} else {
				resetWho();
			}
		},
		started: resetWho,
		remove: () => dialog.remove(),
	};
}
