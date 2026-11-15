/**
 * The Gift cards table's header and rows (renderer.php, mankai_portal_admin_gift_cards_echo_table_headers() and
 * _echo_row()): Code, Value, Balance, Recipient, Bound User (a column filter with a people search), Status (a column
 * filter), Created, and History (when the card was used) and Deactivate (while it is active). Every word and amount in
 * a row comes from PHP; the controls' clicks are the screen's.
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
function menuWords( t ) {
	return {
		clear: t( 'kit_filter_clear' ),
		find: t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => t( 'kit_filter_more', [ n ] ),
	};
}

/**
 * The client picker's words, as the JSON the PHP picker prints (data-cp-client-picker-strings).
 *
 * @param {Function} t Words.
 * @return {string} JSON.
 */
function pickerWords( t ) {
	return JSON.stringify( {
		empty: t( 'picker_empty' ),
		noMatch: t( 'picker_no_match' ),
		more: t( 'picker_more' ),
		change: t( 'picker_change' ),
		clear: t( 'picker_clear' ),
	} );
}

/**
 * The header row.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (columns).
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t, meta ) {
	const words = menuWords( t );
	const th = ( key ) => headCell( 'cp-gc-th', t( key ) );
	return h(
		'tr',
		null,
		th( 'col_code' ),
		th( 'col_value' ),
		th( 'col_balance' ),
		th( 'col_recipient' ),
		headCell(
			'cp-gc-th cp-gc-th--bound',
			listColumn( meta.columns.bound, words, pickerWords( t ) )
		),
		headCell(
			'cp-gc-th cp-gc-th--status',
			listColumn( meta.columns.status, words )
		),
		th( 'col_created' ),
		th( 'col_actions' )
	);
}

/**
 * One card's row.
 *
 * @param {Object}   row  A card (gift-cards.list).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The `<tr>`.
 */
export function cardRow( row, t, mark ) {
	const c = row.cells;
	const td = ( cls, key, ...kids ) =>
		cell( { cls, label: t( key ) }, ...kids );
	return h(
		'tr',
		{ 'data-id': row.id },
		td(
			'cp-gc-code-cell',
			'col_code',
			h( 'span', { class: 'cpbk-id' }, row.code )
		),
		td( 'cp-gc-value', 'col_value', row.value.text ),
		td( 'cp-gc-balance', 'col_balance', row.balance.text ),
		td( 'cp-gc-recipient', 'col_recipient', c.recipient ),
		td( 'cp-gc-bound', 'col_bound', c.bound ),
		td(
			'cp-gc-status',
			'col_status',
			h(
				'span',
				{ class: 'cp-admin-status ' + row.status.classes },
				row.status.text
			)
		),
		td( 'cp-gc-created cp-gc-cell--muted', 'col_created', c.created ),
		td(
			'cp-gc-actions',
			'col_actions',
			rowActions(
				row.history.length
					? mark(
							'history',
							button( {
								variant: 'secondary',
								small: true,
								label: t( 'history' ),
							} )
						)
					: null,
				row.may.deactivate
					? mark(
							'deactivate',
							button( {
								variant: 'danger',
								small: true,
								label: t( 'deactivate' ),
							} )
						)
					: null
			)
		)
	);
}
