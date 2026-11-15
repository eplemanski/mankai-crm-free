/**
 * The Coupons table's header and rows (renderer.php, mankai_portal_admin_coupons_echo_table_headers() and
 * _echo_row()): Code, Discount, Applies To (a column filter, only where the column shows), Usage, Assigned User,
 * Status (a column filter), and Edit and Delete. Every word in a row comes from PHP; the controls' clicks are the
 * screen's (actions.js), known by the map the screen keeps, not by a marker in the markup.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';
import { listColumn } from '../../kit/list-column.js';

/**
 * The filter menu's words, from the shell's.
 *
 * @param {Function} t Words.
 * @return {Object} { clear, find, none, empty, more( n ) }.
 */
export function menuWords( t ) {
	return {
		clear: t( 'kit_filter_clear' ),
		find: t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => t( 'kit_filter_more', [ n ] ),
	};
}

/**
 * The header row.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (columns, show_applies).
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t, meta ) {
	const words = menuWords( t );
	const th = ( text ) => headCell( 'cp-cpn-th', text );
	return h(
		'tr',
		null,
		th( t( 'col_code' ) ),
		th( t( 'col_discount' ) ),
		meta.columns.applies
			? headCell(
					'cp-cpn-th cp-cpn-th--applies',
					listColumn( meta.columns.applies, words )
				)
			: null,
		th( t( 'col_usage' ) ),
		th( t( 'col_user' ) ),
		headCell(
			'cp-cpn-th cp-cpn-th--status',
			listColumn( meta.columns.status, words )
		),
		th( t( 'col_actions' ) )
	);
}

/**
 * One coupon's row.
 *
 * @param {Object}   row         A coupon (coupons.list).
 * @param {Function} t           Words.
 * @param {boolean}  showApplies The Applies To column shows.
 * @param {Function} mark        ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The `<tr>`.
 */
export function couponRow( row, t, showApplies, mark ) {
	const c = row.cells;
	return h(
		'tr',
		{ 'data-id': row.id },
		cell(
			{ cls: 'cp-cpn-code', label: t( 'col_code' ) },
			h( 'span', { class: 'cpbk-id' }, row.code )
		),
		cell(
			{ cls: 'cp-cpn-discount', label: t( 'col_discount' ) },
			c.discount
		),
		showApplies
			? cell(
					{ cls: 'cp-cpn-applies', label: t( 'col_applies' ) },
					c.applies
				)
			: null,
		cell( { cls: 'cp-cpn-usage', label: t( 'col_usage' ) }, c.usage ),
		cell( { cls: 'cp-cpn-user', label: t( 'col_user' ) }, c.who ),
		cell(
			{ cls: 'cp-cpn-status', label: t( 'col_status' ) },
			h(
				'span',
				{ class: 'cp-admin-status ' + row.status.classes },
				row.status.text
			)
		),
		cell(
			{ cls: 'cp-cpn-actions', label: t( 'col_actions' ) },
			rowActions(
				mark(
					'edit',
					button( {
						variant: 'secondary',
						small: true,
						label: t( 'edit' ),
					} )
				),
				mark(
					'delete',
					button( {
						variant: 'danger',
						small: true,
						label: t( 'delete' ),
					} )
				)
			)
		)
	);
}
