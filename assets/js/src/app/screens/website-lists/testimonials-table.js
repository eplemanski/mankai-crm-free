/**
 * The Testimonials table (card-grid-sections.php, mankai_website_card_grid_echo_testimonials_table() and
 * mankai_website_card_grid_echo_testimonial_row(); the column heads are testimonials-columns.php): the select
 * bar, the head with the Status and Rating column filters, and a row per testimonial. A row's author and Edit
 * button open the side panel (`.mk-tm-panel-open`, testimonials-panel.js); the words, stars, dates and filter
 * choices all come from PHP.
 */
import { h } from '../../shell/dom.js';
import { table } from '../../kit/table.js';
import { cell, headCell } from '../../kit/cell.js';
import { listColumn } from '../../kit/list-column.js';
import {
	listSelectBar,
	listSelectCheck,
	listSelectItemAttrs,
} from '../../kit/list-select.js';

/**
 * The head row.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} m   The list's meta (columns).
 * @return {HTMLElement} `tr`.
 */
function headRow( ctx, m ) {
	const t = ctx.t;
	const words = {
		clear: t( 'kit_filter_clear' ),
		find: t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => ctx.tn( n, 'kit_filter_more', [ n ] ),
	};
	return h(
		'tr',
		null,
		headCell( 'mk-tm-th', t( 'col_author' ) ),
		headCell(
			'mk-tm-th mk-tm-th--status',
			listColumn( m.columns.status, words )
		),
		headCell(
			'mk-tm-th mk-tm-th--rating',
			listColumn( m.columns.rating, words )
		),
		headCell( 'mk-tm-th', t( 'col_quote' ) ),
		headCell( 'mk-tm-th', t( 'col_updated' ) ),
		headCell( 'mk-tm-th', t( 'col_actions' ) )
	);
}

/**
 * The author's avatar button: the client's photo, or their initials.
 *
 * @param {Object} row The row.
 * @return {HTMLElement} `button.mk-tm-author__avatar-wrap`.
 */
function avatarButton( row ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'mk-tm-author__avatar-wrap mk-tm-panel-open',
			'data-mk-tm-id': String( row.id ),
			'aria-hidden': row.photo ? null : 'true',
		},
		row.photo
			? h( 'img', {
					src: row.photo,
					alt: '',
					class: 'mk-tm-author__avatar',
					width: '36',
					height: '36',
					loading: 'lazy',
					decoding: 'async',
				} )
			: h(
					'span',
					{ class: 'mk-tm-author__avatar-fallback' },
					row.initials
				)
	);
}

/**
 * One row.
 *
 * @param {Object} row A testimonial (mankai_app_shape_website_testimonial()).
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} `tr`.
 */
function bodyRow( row, ctx ) {
	const id = String( row.id );
	const pending = 'pending' === row.status.key;
	return h(
		'tr',
		listSelectItemAttrs( row.id ),
		cell(
			{ cls: 'mk-tm-author' },
			h(
				'div',
				{ class: 'mk-tm-author__byline' },
				listSelectCheck( row.select_label, false ),
				avatarButton( row ),
				h(
					'div',
					{ class: 'mk-tm-author__nameblock' },
					h(
						'button',
						{
							type: 'button',
							class: 'mk-tm-author__name mk-tm-panel-open',
							'data-mk-tm-id': id,
						},
						row.name
					),
					row.subtitle
						? h(
								'span',
								{ class: 'mk-tm-author__subtitle' },
								row.subtitle
							)
						: null
				)
			)
		),
		cell(
			{ cls: 'mk-tm-status' + ( pending ? ' is-pending' : '' ) },
			h(
				'span',
				{
					class: [
						'cp-admin-status cp-admin-status--' + row.status.tone,
						row.status.solid ? 'cp-admin-status--solid' : '',
					],
					'data-mk-status': row.status.key,
				},
				row.status.label
			)
		),
		cell(
			{ cls: 'mk-tm-rating' },
			h(
				'span',
				{
					class: 'mk-tm-rating__stars',
					'aria-label': row.rating.label,
				},
				row.rating.stars
			)
		),
		cell(
			{ cls: 'mk-tm-quote' },
			row.quote
				? h( 'span', { class: 'mk-tm-quote__text' }, row.quote )
				: h( 'span', { class: 'mk-tm-quote__empty' }, '-' )
		),
		cell(
			{ cls: 'mk-tm-updated' },
			h( 'span', { class: 'mk-tm-updated__date' }, row.updated )
		),
		cell(
			{ cls: 'mk-tm-actions' },
			h(
				'span',
				{ class: 'cp-ap-row-actions' },
				h(
					'button',
					{
						type: 'button',
						class: 'crm-btn crm-btn--secondary crm-btn--sm mk-tm-panel-open',
						'data-mk-tm-id': id,
					},
					ctx.t( 'edit' )
				)
			)
		)
	);
}

/**
 * The surface: the select bar and the table under their wrappers.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} list  The answer.
 * @param {Object} parts The view's parts (select and table are set here).
 * @return {HTMLElement} `div.mk-tm-records-surface`.
 */
export function testimonialsSurface( ctx, list, parts ) {
	const m = list.meta;
	parts.table = table( {
		classes: 'cp-ap-card-table mk-tm-card-table',
		id: 'cp-website-testimonials-table',
		head: headRow( ctx, m ),
		rows: list.data.map( ( row ) => bodyRow( row, ctx ) ),
	} );
	parts.select = listSelectBar( {
		id: 'cp-' + m.id_base + '-select-bar',
		label: ctx.t( 'selection' ),
		data: m.select.data,
		words: {
			all: ctx.t( 'select_all' ),
			none: ctx.t( 'select_none' ),
			verb: m.select.data.verb,
		},
	} );
	return h(
		'div',
		{ class: 'mk-tm-records-surface' },
		h(
			'div',
			{ class: 'crm-table-wrap mk-tm-records-table-wrap' },
			h( 'div', { class: 'cp-ap-list-body' }, parts.select, parts.table )
		)
	);
}
