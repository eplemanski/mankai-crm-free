/**
 * What the Record a payment dialog's two steps do (payment-chooser.js on the PHP page, in the same order and
 * with the same words): search clients as the person types (the five who owe most before two letters),
 * list the chosen client's open sessions and invoices, and hand the one picked to the shell's Record
 * payment form. Every step works on the chooser's state `s`: { ctx, t, dialog, picker, list, el, client,
 * clientsAsked, itemsAsked }.
 */
import { h } from '../../shell/dom.js';
import { clientPickerApi } from '../../shell/legacy.js';
import { itemRow, setActive } from './chooser-items.js';
import { readOp } from './state.js';

/**
 * A word with a name in it.
 *
 * @param {Object} s    The chooser's state.
 * @param {string} key  The word.
 * @param {string} name The name.
 * @return {string} The words.
 */
const fmt = ( s, key, name ) => String( s.t( key ) ).replace( '%s', name );

/**
 * The second step's note line: words, a loading or empty look, and a Try again button.
 *
 * @param {Object} s    The chooser's state.
 * @param {string} text The words ('' hides it).
 * @param {Object} look { loading, empty ('' | 'paid'), retry ( function ) }.
 */
function say( s, text, look ) {
	const line = s.el( 'cp-pay-chooser-items-note' );
	line.textContent = text;
	line.hidden = '' === text;
	line.classList.toggle( 'is-loading', Boolean( look.loading ) );
	line.classList.toggle( 'is-empty', Boolean( look.empty ) );
	line.classList.toggle( 'is-empty--paid', 'paid' === look.empty );
	if ( look.retry ) {
		const again = h(
			'button',
			{ type: 'button', class: 'cp-pay-chooser__retry' },
			s.t( 'chooser_tryAgain' )
		);
		s.ctx.on( again, 'click', look.retry );
		line.append( ' ', again );
	}
}

/**
 * Who paid: asks for the clients a search finds (or who owe most) and gives them to the picker.
 *
 * @param {Object} s    The chooser's state.
 * @param {string} term What was typed.
 * @return {Promise<void>} Resolves when shown.
 */
export async function loadClients( s, term ) {
	const people = clientPickerApi();
	const mine = ++s.clientsAsked;
	if ( ! people ) {
		return;
	}
	people.wait( s.picker, true );
	people.setState( s.picker, {
		text: s.t( 'chooser_searching' ),
		loading: true,
	} );
	let res;
	try {
		res = ( await s.ctx.ask( readOp( 'clients', { q: term } ) ) ).clients;
	} catch {
		return;
	}
	if ( mine !== s.clientsAsked ) {
		return;
	}
	if ( ! res.ok ) {
		people.wait( s.picker, false );
		people.setState( s.picker, {
			text: res.error.message || s.t( 'chooser_failed' ),
			retry: s.t( 'chooser_tryAgain' ),
		} );
		return;
	}
	const search = 'search' === res.meta.mode;
	let note = { text: '' };
	if ( ! res.data.length ) {
		note = search
			? { text: fmt( s, 'chooser_noMatch', term ), empty: 'search' }
			: { text: s.t( 'chooser_nobodyOwes' ), empty: 'paid' };
	}
	people.setRows( s.picker, res.data, {
		label: search
			? s.t( 'chooser_matchLabel' )
			: s.t( 'chooser_owingLabel' ),
		note,
	} );
}

/**
 * Shows the client's open sessions and invoices, or that there are none, and the way out to an invoice.
 *
 * @param {Object} s   The chooser's state.
 * @param {Object} res The items answer.
 */
function showItems( s, res ) {
	const link = s.el( 'cp-pay-chooser-new-invoice' );
	const count = res.data.length;
	const name = s.client.name;
	s.list.replaceChildren( ...res.data.map( itemRow ) );
	s.list.classList.remove( 'is-busy' );
	s.el( 'cp-pay-chooser-what-lede' ).textContent = fmt(
		s,
		count ? 'chooser_whatLede' : 'chooser_nothingOpen',
		name
	);
	say( s, count ? '' : fmt( s, 'chooser_nothingOpenHelp', name ), {
		empty: count ? '' : 'paid',
	} );
	const help = s.el( 'cp-pay-chooser-out-text' );
	help.textContent = s.t( 'chooser_notForOne' );
	help.hidden = ! count;
	link.textContent = fmt( s, 'chooser_createInvoice', name );
	link.setAttribute( 'href', res.meta.new_invoice_url || '#' );
	link.hidden = false;
	setActive( s.list, count ? 0 : -1 );
	( count ? s.list : link ).focus();
}

/**
 * What it is for: asks for the client's open sessions and invoices and shows them.
 *
 * @param {Object} s The chooser's state.
 * @return {Promise<void>} Resolves when shown.
 */
export async function loadItems( s ) {
	const mine = ++s.itemsAsked;
	s.el( 'cp-pay-chooser-what-lede' ).textContent = fmt(
		s,
		'chooser_whatLede',
		s.client.name
	);
	s.el( 'cp-pay-chooser-out-text' ).hidden = true;
	s.el( 'cp-pay-chooser-new-invoice' ).hidden = true;
	s.list.replaceChildren();
	s.list.classList.add( 'is-busy' );
	say( s, fmt( s, 'chooser_loadingItems', s.client.name ), {
		loading: true,
	} );
	let res;
	try {
		res = (
			await s.ctx.ask(
				readOp( 'items', { client: Number( s.client.id ) } )
			)
		).items;
	} catch {
		return;
	}
	if ( mine !== s.itemsAsked ) {
		return;
	}
	if ( res.ok ) {
		showItems( s, res );
		return;
	}
	s.list.classList.remove( 'is-busy' );
	say( s, res.error.message || s.t( 'chooser_failed' ), {
		retry: () => loadItems( s ),
	} );
}

/**
 * Hands a picked session or invoice to the shell's Record payment form, as payment-chooser.js does.
 *
 * @param {Object}      s   The chooser's state.
 * @param {HTMLElement} row The row picked.
 */
export function pickItem( s, row ) {
	const detail = {
		id: row.getAttribute( 'data-id' ),
		title: row.getAttribute( 'data-title' ),
		sub: row.getAttribute( 'data-sub' ),
		owed: row.getAttribute( 'data-owed' ),
		owedRaw: row.getAttribute( 'data-owed-raw' ),
		client: Number( row.getAttribute( 'data-client' ) ),
		receiptTo: row.getAttribute( 'data-receipt-to' ) || '',
	};
	s.dialog.querySelector( '.cp-choice-dialog__close' ).click();
	s.dialog.ownerDocument.dispatchEvent(
		new CustomEvent( 'cp:record-payment-for', { detail } )
	);
}
