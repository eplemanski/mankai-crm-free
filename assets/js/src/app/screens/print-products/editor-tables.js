/**
 * The print shop editor's three tables (editor.php): Sizes (with the add button and the Common sizes menu), Finish and
 * Frame, each a section with its heading, hint, table and add button.
 */
import { h } from '../../shell/dom.js';
import { sizeRow, finishRow, frameRow } from './editor-rows.js';

/**
 * One table with its heading, hint and add button(s).
 *
 * @param {Object} spec { title, hint, head: [ th ], table (data-psp-table), body (tbody id), rows, actions }.
 * @return {HTMLElement} `section.cp-print-catalog-editor__block`.
 */
function block( spec ) {
	return h(
		'section',
		{ class: 'cp-print-catalog-editor__block' },
		h( 'h2', null, spec.title ),
		h( 'p', { class: 'cp-print-catalog-editor__hint' }, spec.hint ),
		h(
			'table',
			{
				class: 'cp-print-catalog-editor__table',
				'data-psp-table': spec.table,
			},
			h( 'thead', null, h( 'tr', null, spec.head ) ),
			h( 'tbody', { id: spec.body }, spec.rows )
		),
		h( 'div', { class: 'cp-print-catalog-editor__actions' }, spec.actions )
	);
}

const th = ( text, cls ) => h( 'th', cls ? { class: cls } : null, text );

const addButton = ( id, text ) =>
	h(
		'button',
		{ type: 'button', class: 'crm-btn crm-btn--secondary crm-btn--sm', id },
		text
	);

/**
 * The Common sizes control: its button and the (hidden) menu its items fill.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} `div.cp-print-catalog-editor__common`.
 */
function commonControl( ctx ) {
	return h(
		'div',
		{ class: 'cp-print-catalog-editor__common' },
		h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--ghost crm-btn--sm',
				id: 'psp-add-common',
				'aria-expanded': 'false',
			},
			ctx.t( 'common_sizes' )
		),
		h( 'div', {
			class: 'cp-print-catalog-editor__common-menu',
			id: 'psp-common-menu',
			hidden: true,
		} )
	);
}

/**
 * The three tables.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} shop   The shop.
 * @param {string} symbol The currency sign.
 * @return {HTMLElement[]} The sections.
 */
export function tables( ctx, shop, symbol ) {
	return [
		block( {
			title: ctx.t( 'sizes' ),
			hint: ctx.t( 'sizes_hint' ),
			table: 'sizes',
			body: 'psp-sizes',
			head: [
				th( ctx.t( 'size' ) ),
				th( ctx.t( 'price' ) ),
				th( ctx.t( 'on' ), 'cp-print-catalog-editor__on-cell' ),
				th( '' ),
			],
			rows: shop.sizes.map( ( row ) =>
				sizeRow( ctx, row, symbol, true )
			),
			actions: [
				addButton( 'psp-add-size', ctx.t( 'add_size' ) ),
				commonControl( ctx ),
			],
		} ),
		block( {
			title: ctx.t( 'finishes' ),
			hint: ctx.t( 'finishes_hint' ),
			table: 'finishes',
			body: 'psp-finishes',
			head: [
				th( ctx.t( 'finishes' ) ),
				th( ctx.t( 'extra' ) ),
				th( '' ),
			],
			rows: shop.finishes.map( ( row ) =>
				finishRow( ctx, row, symbol, true )
			),
			actions: [ addButton( 'psp-add-finish', ctx.t( 'add_finish' ) ) ],
		} ),
		block( {
			title: ctx.t( 'frames' ),
			hint: ctx.t( 'frames_hint' ),
			table: 'frames',
			body: 'psp-frames',
			head: [
				th( ctx.t( 'frames' ) ),
				th( ctx.t( 'extra' ) ),
				th( ctx.t( 'color' ), 'cp-print-catalog-editor__color-cell' ),
				th(
					ctx.t( 'preview_border' ),
					'cp-print-catalog-editor__preview-cell'
				),
				th( '' ),
			],
			rows: shop.frames.map( ( row ) =>
				frameRow( ctx, row, symbol, true )
			),
			actions: [ addButton( 'psp-add-frame', ctx.t( 'add_frame' ) ) ],
		} ),
	];
}
