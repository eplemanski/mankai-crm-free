/**
 * The archive table's rows (staff-archive.php, mankai_conv_staff_archive_echo_row()): the chat, the page it
 * started on, when it started and ended, how many messages, its rating, and the link that downloads its
 * transcript. Every word is the server's finished text.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { button } from '../../kit/button.js';

/** The columns, in the order the page prints them: the key its classes use. Each is named by `col_<key>`. */
export const COLUMNS = [
	'chat',
	'page',
	'started',
	'ended',
	'messages',
	'rating',
	'actions',
];

/**
 * The header row.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t ) {
	return h(
		'tr',
		null,
		COLUMNS.map( ( key ) =>
			headCell(
				'cp-conv-archive-th cp-conv-archive-col-' + key,
				t( 'col_' + key )
			)
		)
	);
}

/**
 * Words in a cell, or the muted note when there are none.
 *
 * @param {string} text  The words ('' for none).
 * @param {string} muted The note.
 * @return {string|HTMLElement} What the cell holds.
 */
function orMuted( text, muted ) {
	return '' !== text
		? text
		: h( 'span', { class: 'cp-conv-archive-muted' }, muted );
}

/**
 * One ended chat's row.
 *
 * @param {Object}   row A chat (conversations-archive.list).
 * @param {Function} t   Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function chatRow( row, t ) {
	const col = ( key, ...kids ) =>
		cell(
			{ cls: 'cp-conv-archive-col-' + key, label: t( 'col_' + key ) },
			...kids
		);
	return h(
		'tr',
		{ 'data-id': String( row.id ) },
		col(
			'chat',
			h( 'span', { class: 'cp-conv-archive-chat' }, row.label )
		),
		col( 'page', orMuted( row.page, t( 'unknown_page' ) ) ),
		col( 'started', row.started ),
		col( 'ended', row.ended ),
		col( 'messages', String( row.messages ) ),
		col( 'rating', orMuted( row.rating, t( 'not_rated' ) ) ),
		col(
			'actions',
			h(
				'div',
				{ class: 'cp-ap-row-actions cp-conv-archive-actions' },
				row.download
					? button( {
							variant: 'secondary',
							small: true,
							label: t( 'download' ),
							href: row.download,
						} )
					: null
			)
		)
	);
}
