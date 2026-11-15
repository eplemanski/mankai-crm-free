/**
 * What the print shop editor reads and keeps in step with its fields (assets/js/print-shop-editor.js): the shop the
 * form holds as the save posts it, the row labels that follow what is typed, and the Common sizes menu's items.
 * The figures are parsed as the page's script parses them, and nothing more: the amounts are PHP's to validate, store and
 * show.
 */
import { h } from '../../shell/dom.js';
import { words } from './editor-rows.js';

/**
 * A figure field's number, 0 for none.
 *
 * @param {Element|null} el The input.
 * @return {number} The number (0 when empty or not a number).
 */
function numOrZero( el ) {
	if ( ! el || '' === el.value ) {
		return 0;
	}
	const n = parseFloat( el.value );
	return isNaN( n ) || ! isFinite( n ) ? 0 : n;
}

/**
 * A whole-number field's value, 0 for none.
 *
 * @param {Element|null} el The input.
 * @return {number} The number.
 */
function intOrZero( el ) {
	return el && '' !== el.value ? parseInt( el.value, 10 ) || 0 : 0;
}

const value = ( root, id ) => {
	const el = root.querySelector( '#' + id );
	return el ? el.value : '';
};

/**
 * The shop as the form holds it, in the shape the save takes.
 *
 * @param {Element} root The editor (`#psp-editor`).
 * @return {Object} The shop.
 */
export function collectShop( root ) {
	const rows = ( kind ) => [
		...root.querySelectorAll( 'tr[data-kind="' + kind + '"]' ),
	];
	const cell = ( tr, k ) => tr.querySelector( '[data-k="' + k + '"]' );
	const enabled = root.querySelector( '#psp-enabled' );
	return {
		id: value( root, 'psp-id' ),
		name: value( root, 'psp-name' ),
		logo: value( root, 'psp-logo' ),
		eta: value( root, 'psp-eta' ),
		base: numOrZero( root.querySelector( '#psp-base' ) ),
		note: value( root, 'psp-note' ),
		enabled: Boolean( enabled && enabled.checked ),
		sizes: rows( 'size' ).map( ( tr ) => ( {
			id: tr.getAttribute( 'data-id' ) || '',
			w: intOrZero( cell( tr, 'w' ) ),
			h: intOrZero( cell( tr, 'h' ) ),
			price: numOrZero( cell( tr, 'price' ) ),
			enabled: Boolean( cell( tr, 'enabled' ).checked ),
		} ) ),
		finishes: rows( 'finish' ).map( ( tr ) => ( {
			id: tr.getAttribute( 'data-id' ) || '',
			name: cell( tr, 'name' ).value,
			extra: numOrZero( cell( tr, 'extra' ) ),
		} ) ),
		frames: rows( 'frame' ).map( ( tr ) => ( {
			id: tr.getAttribute( 'data-id' ) || '',
			name: cell( tr, 'name' ).value,
			extra: numOrZero( cell( tr, 'extra' ) ),
			color: cell( tr, 'color' ).value || '#1a1a1a',
			width: intOrZero( cell( tr, 'width' ) ),
		} ) ),
	};
}

/**
 * A size's label from its two fields: "8x10", or "new size".
 *
 * @param {Object} ctx  The screen's context.
 * @param {string} w    Width as typed.
 * @param {string} high Height as typed.
 * @return {string} The label.
 */
export function sizeWho( ctx, w, high ) {
	const wi = parseInt( w, 10 );
	const hi = parseInt( high, 10 );
	return wi >= 1 && hi >= 1 ? wi + 'x' + hi : ctx.t( 'newSize' );
}

/**
 * Puts a row's labels (the fields' accessible names) back in step with what is typed in it.
 *
 * @param {Object}  ctx The screen's context.
 * @param {Element} tr  The row.
 */
export function relabel( ctx, tr ) {
	const kind = tr.getAttribute( 'data-kind' );
	const get = ( k ) => tr.querySelector( '[data-k="' + k + '"]' );
	const set = ( el, key, who ) =>
		el && el.setAttribute( 'aria-label', words( ctx, key, who ) );
	let who;
	if ( 'size' === kind ) {
		who = sizeWho( ctx, get( 'w' ).value, get( 'h' ).value );
		set( get( 'w' ), 'widthFor', who );
		set( get( 'h' ), 'heightFor', who );
		set( get( 'price' ), 'priceFor', who );
		set( get( 'enabled' ), 'onFor', who );
	} else {
		const name = get( 'name' ).value.trim();
		who = name || ctx.t( 'finish' === kind ? 'newFinish' : 'newFrame' );
		set(
			get( 'name' ),
			'finish' === kind ? 'finishNameFor' : 'frameNameFor',
			who
		);
		set( get( 'extra' ), 'extraFor', who );
		set( get( 'color' ), 'colorFor', who );
		set( get( 'width' ), 'previewFor', who );
	}
	set( tr.querySelector( '[data-remove]' ), 'removeFor', who );
}

/**
 * The Common sizes menu's items: each common size, "Added" (and off) when the table has it already.
 *
 * @param {Object}     ctx   The screen's context.
 * @param {Element}    root  The editor.
 * @param {number[][]} sizes The common sizes (width, height).
 * @return {HTMLElement[]} The menu's buttons.
 */
export function commonItems( ctx, root, sizes ) {
	const used = new Set();
	root.querySelectorAll( 'tr[data-kind="size"]' ).forEach( ( tr ) => {
		const who = sizeWho(
			ctx,
			tr.querySelector( '[data-k="w"]' ).value,
			tr.querySelector( '[data-k="h"]' ).value
		);
		if ( who !== ctx.t( 'newSize' ) ) {
			used.add( who );
		}
	} );
	return sizes.map( ( [ w, hi ] ) => {
		const key = w + 'x' + hi;
		return h(
			'button',
			{
				type: 'button',
				class: 'cp-print-catalog-editor__common-item',
				'data-common': key,
				disabled: used.has( key ),
			},
			key,
			h(
				'span',
				{ class: 'cp-print-catalog-editor__common-hint' },
				used.has( key ) ? ctx.t( 'added' ) : ctx.t( 'add' )
			)
		);
	} );
}
