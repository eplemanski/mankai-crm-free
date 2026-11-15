/**
 * The print shop editor's clicks, keys and typing (assets/js/print-shop-editor.js bind()), by delegation on the editor's
 * root and the document. The listeners go through ctx.on(), so leaving the screen takes them away.
 */
import { sizeRow, finishRow, frameRow } from './editor-rows.js';
import { relabel, commonItems } from './editor-form.js';
import {
	setDirty,
	requestClose,
	saveShop,
	deleteShop,
	chooseLogo,
} from './editor-actions.js';

const field = ( st, id ) => st.root.querySelector( '#' + id );

/**
 * Whether a field has the focus (Escape then belongs to the field).
 *
 * @param {Document} doc The document.
 * @return {boolean} True when it has.
 */
function fieldHasFocus( doc ) {
	const el = doc.activeElement;
	if ( ! el ) {
		return false;
	}
	return (
		[ 'input', 'select', 'textarea' ].includes(
			( el.tagName || '' ).toLowerCase()
		) ||
		Boolean(
			el.closest && el.closest( '.wp-picker-container, .iris-picker' )
		)
	);
}

/**
 * Closes the Common sizes menu.
 *
 * @param {Object} st The editor's state.
 */
function closeCommon( st ) {
	field( st, 'psp-common-menu' ).hidden = true;
	field( st, 'psp-add-common' ).setAttribute( 'aria-expanded', 'false' );
}

/**
 * Opens or closes the Common sizes menu, listing what is not in the table yet.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} st  The editor's state.
 */
function toggleCommon( ctx, st ) {
	const menu = field( st, 'psp-common-menu' );
	if ( ! menu.hidden ) {
		closeCommon( st );
		return;
	}
	menu.replaceChildren(
		...commonItems( ctx, st.root, st.answer.meta.common )
	);
	menu.hidden = false;
	field( st, 'psp-add-common' ).setAttribute( 'aria-expanded', 'true' );
}

/**
 * Adds a row to a table and marks the form changed.
 *
 * @param {Object}  st  The editor's state.
 * @param {string}  id  The table body's id.
 * @param {Element} row The row.
 * @return {Element} The row.
 */
function addRow( st, id, row ) {
	field( st, id ).append( row );
	setDirty( st, true );
	return row;
}

/**
 * Adds a size row (empty, or from the Common sizes menu).
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} st  The editor's state.
 * @param {*}      w   Width ('' for none).
 * @param {*}      hi  Height ('' for none).
 */
function addSize( ctx, st, w, hi ) {
	const row = {
		id: '',
		w: w ? String( w ) : '',
		h: hi ? String( hi ) : '',
		who: ctx.t( 'newSize' ),
		price: '',
		enabled: true,
	};
	relabel(
		ctx,
		addRow(
			st,
			'psp-sizes',
			sizeRow( ctx, row, st.answer.meta.currency, false )
		)
	);
}

/**
 * The buttons that add a row or open something, by id.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner.
 * @param {Object} st     The editor's state.
 * @return {Object} Button id => what it does.
 */
function buttons( ctx, runner, st ) {
	const symbol = st.answer.meta.currency;
	const blank = { id: '', name: '', extra: '' };
	return {
		'psp-add-size': () => addSize( ctx, st, '', '' ),
		'psp-add-finish': () =>
			addRow(
				st,
				'psp-finishes',
				finishRow(
					ctx,
					{ ...blank, who: ctx.t( 'newFinish' ) },
					symbol,
					false
				)
			),
		'psp-add-frame': () =>
			addRow(
				st,
				'psp-frames',
				frameRow(
					ctx,
					{
						...blank,
						who: ctx.t( 'newFrame' ),
						color: '#1a1a1a',
						width: '0',
					},
					symbol,
					false
				)
			),
		'psp-add-common': () => toggleCommon( ctx, st ),
		'psp-logo-btn': () => chooseLogo( ctx, st ),
	};
}

/**
 * A click inside the editor: a remove button, a common size, or one of the buttons.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  runner The screen's runner.
 * @param {Object}  st     The editor's state.
 * @param {Element} target What was clicked.
 */
function clicked( ctx, runner, st, target ) {
	const rm = target.closest( '[data-remove]' );
	if ( rm ) {
		rm.closest( 'tr' ).remove();
		setDirty( st, true );
		return;
	}
	const common = target.closest( '[data-common]' );
	if ( common && ! common.disabled ) {
		const [ w, hi ] = common.getAttribute( 'data-common' ).split( 'x' );
		addSize( ctx, st, parseInt( w, 10 ) || '', parseInt( hi, 10 ) || '' );
		field( st, 'psp-common-menu' ).replaceChildren(
			...commonItems( ctx, st.root, st.answer.meta.common )
		);
		return;
	}
	const button = target.closest( 'button[id]' );
	const run = button ? buttons( ctx, runner, st )[ button.id ] : null;
	if ( run ) {
		run();
	}
}

/**
 * Binds the editor.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner.
 * @param {Object} st     The editor's state.
 */
export function bindEditor( ctx, runner, st ) {
	const root = st.root;
	const doc = ctx.root.ownerDocument;
	ctx.on( root, 'input', ( event ) => {
		const tr = event.target.closest
			? event.target.closest( 'tr[data-kind]' )
			: null;
		if ( tr ) {
			relabel( ctx, tr );
		}
		setDirty( st, true );
	} );
	ctx.on( root, 'change', ( event ) => {
		if ( 'psp-enabled' === event.target.id ) {
			const on = event.target.checked;
			const pill = field( st, 'psp-enabled-pill' );
			pill.classList.toggle( 'is-on', on );
			pill.textContent = ctx.t( on ? 'active' : 'inactive' );
		}
		setDirty( st, true );
	} );
	ctx.on( root, 'click', ( event ) =>
		clicked( ctx, runner, st, event.target )
	);
	ctx.on( st.save, 'click', () => saveShop( ctx, runner, st ) );
	// Delete is in the bar's Actions menu, outside the editor's root.
	const del = st.bar[ 1 ].querySelector( '#psp-delete' );
	if ( del ) {
		ctx.on( del, 'click', () => deleteShop( ctx, runner, st, del ) );
	}
	ctx.on( doc, 'click', ( event ) => {
		if (
			! event.target.closest ||
			! event.target.closest( '.cp-print-catalog-editor__common' )
		) {
			closeCommon( st );
		}
	} );
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' !== event.key || fieldHasFocus( doc ) ) {
			return;
		}
		event.preventDefault();
		if ( ! field( st, 'psp-common-menu' ).hidden ) {
			closeCommon( st );
			return;
		}
		requestClose( ctx, st );
	} );
}
