/**
 * The Clients table's header and rows (list-filters.php, mankai_admin_portal_clients_hub_echo_table_head();
 * list-hub.php, mankai_admin_portal_clients_hub_echo_row()). Rows are drawn by person: when the rows are
 * the same people, only a row whose data changed is drawn again.
 */
import { h, swap, replaceKids } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { avatar } from '../../kit/avatar.js';
import { columnFilter } from '../../kit/column-filter.js';
import { filterMenu } from '../../kit/filter-menu.js';
import { keyOf } from './state.js';

/**
 * The Type column's menu: the Type choices, then the studio's tags in use when any client is tagged
 * (list-filters.php, mankai_admin_portal_clients_list_column_filter()).
 *
 * @param {Object} meta The list's meta.
 * @return {Object[]} The sections.
 */
function filterSections( meta ) {
	const sections = [ { limit: meta.type.limit, options: meta.type.options } ];
	if ( meta.tags ) {
		sections.push( {
			label: meta.tags.label,
			limit: meta.tags.limit,
			options: meta.tags.options,
		} );
	}
	return sections;
}

/**
 * The header row: Client, Type (its column filter, with the tags), Revenue, Last activity (the order
 * link), Status, Actions.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( ctx, meta ) {
	const t = ctx.t;
	const type = meta.type;
	const th = ( col, ...kids ) =>
		headCell( 'cp-cl-th cp-admin-col-' + col, ...kids );
	return h(
		'tr',
		null,
		th( 'client', t( 'col_client' ) ),
		th(
			'type',
			columnFilter(
				{
					key: 'cl-type',
					label: t( 'col_type' ),
					display: type.display,
					active: type.active,
				},
				filterMenu( {
					title: t( 'col_type' ),
					active: type.active,
					clearUrl: type.clear_url,
					sections: filterSections( meta ),
					tail: [],
					words: {
						clear: t( 'kit_filter_clear' ),
						find: t( 'kit_column_find' ),
						none: t( 'kit_filter_none' ),
						empty: t( 'kit_filter_empty' ),
						more: ( n ) => t( 'kit_filter_more', [ n ] ),
					},
				} )
			)
		),
		th( 'total', t( 'col_revenue' ) ),
		th(
			'last-activity',
			h(
				'a',
				{ href: meta.sort.url, class: 'crm-th-sort-link' },
				t( 'col_last' ),
				meta.sort.hint
					? h(
							'span',
							{
								class: 'crm-th-sort-link__hint',
								'aria-hidden': 'true',
							},
							meta.sort.hint
						)
					: null
			)
		),
		th( 'status', t( 'col_status' ) ),
		th( 'actions', t( 'col_actions' ) )
	);
}

/**
 * A pill: the classes and words PHP gave it.
 *
 * @param {Object} spec { class, label }.
 * @return {HTMLElement} The span.
 */
export function pill( spec ) {
	return h( 'span', { class: spec.class }, spec.label );
}

/**
 * One person's row.
 *
 * @param {Object}   r The person (mankai_app_shape_clients_row()).
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function personRow( r, t ) {
	return h(
		'tr',
		{ class: 'cp-cl-row', 'data-kind': r.kind, 'data-id': String( r.id ) },
		cell(
			{ cls: 'cp-admin-col-client', label: t( 'col_client' ) },
			h(
				'span',
				{ class: 'cp-cl-cell' },
				h( 'span', { class: 'cp-cl-cell__photo' }, avatar( r.avatar ) ),
				h(
					'span',
					{ class: 'cp-cl-cell__text' },
					h( 'span', { class: 'cp-cl-cell__name' }, r.name ),
					h( 'span', { class: 'cp-cl-cell__meta' }, r.tagline )
				)
			)
		),
		cell(
			{ cls: 'cp-admin-col-type', label: t( 'col_type' ) },
			pill( r.type )
		),
		cell(
			{ cls: 'cp-admin-col-total', label: t( 'col_revenue' ) },
			h(
				'span',
				{ class: 'cp-cl-money' },
				h( 'span', { class: 'cp-cl-money__main' }, r.revenue.main ),
				r.revenue.other
					? h(
							'span',
							{ class: 'cp-cl-money__sub' },
							r.revenue.other
						)
					: null
			)
		),
		cell(
			{ cls: 'cp-admin-col-last-activity', label: t( 'col_last' ) },
			r.last.text
				? r.last.text
				: h(
						'span',
						{ class: 'cp-users-last-activity--empty' },
						t( 'no_activity' )
					)
		),
		cell(
			{ cls: 'cp-admin-col-status', label: t( 'col_status' ) },
			pill( r.status )
		),
		cell(
			{ cls: 'cp-admin-col-actions', label: t( 'col_actions' ) },
			h(
				'div',
				{ class: 'cp-ap-row-actions' },
				h(
					'button',
					{
						type: 'button',
						class: 'cp-cl-view',
						'data-cp-cl-open': true,
					},
					t( 'view' )
				)
			)
		)
	);
}

/**
 * Draws the rows into the body: the same people keep their rows (a changed one is replaced), other
 * people are drawn new.
 *
 * @param {HTMLElement} tbody The body.
 * @param {Object[]}    drawn What is drawn now: [ { id, key, el } ] (from the last call).
 * @param {Object[]}    rows  The people.
 * @param {Function}    t     Words.
 * @return {Object[]} What is drawn after.
 */
export function drawRows( tbody, drawn, rows, t ) {
	const idOf = ( r ) => r.kind + ':' + r.id;
	const same =
		drawn.length === rows.length &&
		drawn.every( ( d, i ) => d.id === idOf( rows[ i ] ) );
	if ( same ) {
		return drawn.map( ( d, i ) => {
			const key = keyOf( rows[ i ] );
			return key === d.key
				? d
				: {
						id: d.id,
						key,
						el: swap( d.el, personRow( rows[ i ], t ) ),
					};
		} );
	}
	const next = rows.map( ( r ) => ( {
		id: idOf( r ),
		key: keyOf( r ),
		el: personRow( r, t ),
	} ) );
	replaceKids(
		tbody,
		next.map( ( d ) => d.el )
	);
	return next;
}
