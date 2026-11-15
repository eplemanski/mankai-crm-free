/**
 * The Add and Edit expense dialog's behaviour, as assets/js/expenses-list-modal.js has it on the PHP page:
 * New expense opens it empty (today, the address's account or General / Overhead), an edit opens it filled
 * and titled Edit expense; Cancel, ×, the backdrop and Escape close it (the reused unsaved-changes guard asks
 * first when something was changed); the title field takes focus. The client and account picker is the
 * reused finance-account-picker.js, started again on each opening. Save goes to the screen.
 */
import { clientPickerApi, unsavedGuard } from '../../shell/legacy.js';
import { editorMarkup } from './editor-markup.js';
import { chooseAccount } from './account-field.js';
import { bindReceipts } from './receipts.js';

/**
 * The form's values, as the save takes them.
 *
 * @param {HTMLFormElement} form     The form.
 * @param {Object}          receipts The receipts part.
 * @param {Object}          editing  The expense being edited, or null.
 * @return {Object} { id, title, amount, date, category, notes, account, receipts, version }.
 */
function valuesOf( form, receipts, editing ) {
	const value = ( name ) => form.elements[ name ].value;
	return {
		id: editing ? editing.id : 0,
		title: value( 'cp_expense_title' ),
		amount: value( 'cp_expense_amount' ),
		date: value( 'cp_expense_date' ),
		category: value( 'cp_expense_category' ),
		notes: value( 'cp_expense_notes' ),
		account: Number( value( 'cp_expense_invoice_account_id' ) || 0 ),
		receipts: receipts.ids(),
		version: editing ? editing.version : '',
	};
}

/**
 * Makes what the fields hold also what they start from, as the markup of a fresh page prints it: an empty
 * field keeps the attribute it was printed with, an unchosen option carries none, and the picker's account
 * options are its script's.
 *
 * @param {HTMLFormElement} form The form.
 */
function asPrinted( form ) {
	form.querySelectorAll( 'input:not([type=hidden]), textarea' ).forEach(
		( field ) => {
			if (
				'TEXTAREA' === field.tagName ||
				field.hasAttribute( 'value' ) ||
				'' !== field.value
			) {
				field.defaultValue = field.value;
			}
		}
	);
	form.querySelectorAll(
		'select:not(.cp-finance-uap__account) option'
	).forEach( ( option ) => {
		option.toggleAttribute(
			'selected',
			option.selected && '' !== option.value
		);
	} );
}

/**
 * Makes the dialog.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   editor The dialog's data (expenses.editor).
 * @param {Function} onSave ( values, button ) => Promise: the save, by the screen.
 * @return {Object} { overlay, placed(), open( values ), fill( values ), close(), reset() }.
 */
export function createEditor( ctx, editor, onSave ) {
	const t = ctx.t;
	const parts = editorMarkup( t, editor, editor.values );
	const { overlay, form, title } = parts;
	const receipts = bindReceipts( ctx, form, editor.upload );
	let editing = null;

	const fill = ( v ) => {
		editing = v.id ? v : null;
		title.textContent = overlay.getAttribute(
			v.id ? 'data-title-edit' : 'data-title-new'
		);
		form.elements.cp_expense_id.value = String( v.id );
		form.elements.cp_expense_title.value = v.title;
		form.elements.cp_expense_amount.value = v.amount;
		form.elements.cp_expense_date.value = v.date;
		form.elements.cp_expense_category.value = v.category;
		form.elements.cp_expense_notes.value = v.notes;
		chooseAccount( form, v.account, clientPickerApi() );
		receipts.set( v.receipts );
	};
	const close = () => {
		overlay.setAttribute( 'hidden', 'hidden' );
		overlay.setAttribute( 'aria-hidden', 'true' );
		overlay.classList.remove( 'is-open' );
	};

	ctx.on( overlay, 'click', ( event ) => {
		if (
			event.target instanceof Element &&
			event.target.closest( '[data-cp-ex-new-dismiss]' )
		) {
			event.preventDefault();
			close();
		}
	} );
	ctx.on( overlay.ownerDocument, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && ! overlay.hidden ) {
			event.preventDefault();
			close();
		}
	} );
	ctx.on( form, 'submit', ( event ) => {
		event.preventDefault();
		onSave(
			valuesOf( form, receipts, editing ),
			form.querySelector( 'button[type="submit"]' )
		);
	} );

	return {
		overlay,
		/**
		 * Puts the dialog in the page and starts what it reuses (the account picker, the guard).
		 */
		placed() {
			receipts.set( editor.values.receipts );
			editing = editor.values.id ? editor.values : null;
			overlay.ownerDocument.dispatchEvent(
				new CustomEvent( 'cp-finance-uap-init' )
			);
			unsavedGuard.bind();
		},
		open( v ) {
			if ( v ) {
				fill( v );
			}
			overlay.removeAttribute( 'hidden' );
			overlay.setAttribute( 'aria-hidden', 'false' );
			overlay.classList.add( 'is-open' );
			ctx.timer( () => form.elements.cp_expense_title.focus(), 50 );
		},
		fill,
		close,
		/**
		 * After a save, the dialog as the list the handler's redirect loads prints it.
		 */
		reset() {
			fill( editor.idle || editor.values );
			asPrinted( form );
		},
	};
}
