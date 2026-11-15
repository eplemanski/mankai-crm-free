/**
 * The Receipts field's behaviour, as assets/js/expense-receipts.js has it on the PHP page: choose or drop
 * files (Enter and Space open the chooser), each uploaded in turn through the page's existing upload
 * handler (kit/receipt-upload.js; the file goes to private storage), a tile and a hidden field per receipt,
 * a remove button per tile, the busy look while uploading and the handler's refusal under the drop zone.
 */
import { h } from '../../shell/dom.js';
import { receiptUpload } from '../../kit/receipt-upload.js';
import { receiptChip } from './receipts-field.js';

/**
 * The drop zone's file chooser, drag and drop (with its drag-over look) and keys.
 *
 * @param {Object}           ctx  The screen's context.
 * @param {HTMLElement}      zone The drop zone.
 * @param {HTMLInputElement} file The file chooser.
 * @param {Function}         send ( files ) => uploads them.
 */
function bindDrop( ctx, zone, file, send ) {
	ctx.on( file, 'change', () => send( [ ...file.files ] ) );
	ctx.on( file, 'click', ( event ) => event.stopPropagation() );
	let depth = 0;
	const stop = ( event ) => {
		event.preventDefault();
		event.stopPropagation();
	};
	ctx.on( zone, 'dragenter', ( event ) => {
		stop( event );
		depth++;
		zone.classList.add( 'is-dragover' );
	} );
	ctx.on( zone, 'dragleave', ( event ) => {
		stop( event );
		depth = Math.max( 0, depth - 1 );
		zone.classList.toggle( 'is-dragover', depth > 0 );
	} );
	ctx.on( zone, 'dragover', stop );
	ctx.on( zone, 'drop', ( event ) => {
		stop( event );
		depth = 0;
		zone.classList.remove( 'is-dragover' );
		send( event.dataTransfer ? [ ...event.dataTransfer.files ] : [] );
	} );
	ctx.on( zone, 'keydown', ( event ) => {
		if ( 'Enter' === event.key || ' ' === event.key ) {
			event.preventDefault();
			file.click();
		}
	} );
}

/**
 * Binds the field.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {HTMLElement} form   The dialog's form.
 * @param {Object}      upload { url, action, nonce } (expenses.editor).
 * @return {Object} { set( receipts ), ids() }.
 */
export function bindReceipts( ctx, form, upload ) {
	const t = ctx.t;
	const q = ( id ) => form.querySelector( '#' + id );
	const zone = q( 'cp-ex-files-dropzone_modal' );
	const file = q( 'cp-ex-files-input_modal' );
	const list = q( 'cp-expense-receipt-list_modal' );
	const inputs = q( 'cp-expense-receipt-inputs_modal' );
	const shown = q( 'cp-ex-files-uploaded_modal' );
	const error = q( 'cp-ex-files-error_modal' );
	const spinner = zone.querySelector( '.cp-ex-files-dropzone__spinner' );
	const chips = new Map();

	const refresh = () => ( shown.hidden = ! list.children.length );
	const add = ( r ) => {
		const chip = receiptChip( r, t );
		const field = h( 'input', {
			type: 'hidden',
			name: 'cp_expense_receipt_ids[]',
			value: String( r.id ),
		} );
		chips.set( chip, field );
		list.append( chip );
		inputs.append( field );
		refresh();
	};
	const busy = ( on ) => {
		zone.classList.toggle( 'is-busy', on );
		zone.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		spinner.hidden = ! on;
	};
	const say = ( text ) => {
		error.textContent = text;
		error.hidden = '' === text;
	};
	const send = async ( files ) => {
		if ( ! files.length ) {
			return;
		}
		say( '' );
		for ( const one of files ) {
			busy( true );
			try {
				const d = await receiptUpload(
					upload,
					one,
					t( 'upload_failed' )
				);
				add( { id: d.id, url: d.url || '', name: d.filename || '' } );
			} catch ( e ) {
				say( e && e.message ? e.message : String( e ) );
				break;
			}
		}
		busy( false );
		file.value = '';
	};

	ctx.on( list, 'click', ( event ) => {
		const remove =
			event.target instanceof Element
				? event.target.closest( '.cp-ex-file-chip__remove' )
				: null;
		if ( remove ) {
			event.preventDefault();
			event.stopPropagation();
			const chip = remove.closest( '.cp-ex-file-chip' );
			chips.get( chip ).remove();
			chips.delete( chip );
			chip.remove();
			refresh();
		}
	} );
	bindDrop( ctx, zone, file, send );

	return {
		set( receipts ) {
			chips.forEach( ( field, chip ) => {
				field.remove();
				chip.remove();
			} );
			chips.clear();
			say( '' );
			receipts.forEach( add );
			refresh();
		},
		ids: () =>
			[ ...chips.values() ].map( ( field ) => Number( field.value ) ),
	};
}
