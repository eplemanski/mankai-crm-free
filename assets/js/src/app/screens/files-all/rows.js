/**
 * All files' rows (all-files-page.php: mankai_portal_storage_all_echo_row()).
 */
import { h } from '../../shell/dom.js';
import { thumb } from '../../kit/files/thumb.js';
import { clientCell, whenCell } from '../../kit/files/records.js';

/**
 * One stored thing's row: its small picture, name and what it is; its kind; the folder it is in and that folder's
 * area; whose it is; when it was added; its size.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} row One entry of the answer's rows.
 * @return {HTMLElement} `tr`.
 */
export function allRow( ctx, row ) {
	return h(
		'tr',
		{ class: 'cp-records-table__row' },
		h(
			'td',
			{ class: 'cp-records-table__td--name' },
			h(
				'span',
				{ class: 'cp-files-file' },
				thumb( row.thumb ),
				h(
					'span',
					{ class: 'cp-files-file__text' },
					h( 'span', { class: 'cp-files-file__name' }, row.name ),
					h( 'span', { class: 'cp-files-file__sub' }, row.about )
				)
			)
		),
		h( 'td', { class: 'cp-files-nowrap' }, row.kind ),
		h(
			'td',
			{ class: 'cp-records-table__td--in' },
			h(
				'span',
				{ class: 'cp-files-where' },
				h(
					row.folder.url ? 'a' : 'span',
					{
						class: 'cp-files-where__folder',
						href: row.folder.url || null,
					},
					row.folder.name
				),
				h(
					'span',
					{ class: 'cp-files-where__area' },
					h( 'i', {
						class: 'cp-files-dot cp-files-tone--' + row.area.key,
					} ),
					row.area.label
				)
			)
		),
		h( 'td', null, clientCell( row.client, ctx.t( 'no_client' ) ) ),
		h( 'td', { class: 'cp-files-nowrap' }, whenCell( row.added, true ) ),
		h( 'td', { class: 'is-num cp-files-strong' }, row.size )
	);
}

/**
 * The row a list with nothing in it holds.
 *
 * @param {string} text What it says.
 * @return {HTMLElement} `tr`.
 */
export function emptyRow( text ) {
	return h(
		'tr',
		{ class: 'cp-records-table__row' },
		h( 'td', { colspan: '6', class: 'cp-files-empty' }, text )
	);
}
