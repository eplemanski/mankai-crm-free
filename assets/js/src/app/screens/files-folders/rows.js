/**
 * The rows of Folders and of one folder (folders-page.php: mankai_portal_storage_folders_echo_row();
 * folder-files-page.php: mankai_portal_storage_folder_files_echo_row() and the grid).
 */
import { h } from '../../shell/dom.js';
import { filesIcon, filesFolder } from '../../kit/files/icons.js';
import { thumb } from '../../kit/files/thumb.js';
import {
	statusPill,
	clientCell,
	whenCell,
	sizeCell,
} from '../../kit/files/records.js';

/**
 * One folder's row of a top folder's table.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} row  One entry of the answer's rows.
 * @param {string} area The top folder shown (uploads have no client or status).
 * @return {HTMLElement} `tr`.
 */
export function folderRow( ctx, row, area ) {
	const cells = [
		h(
			'td',
			{ class: 'cp-records-table__td--name' },
			h(
				'span',
				{ class: 'cp-files-file' },
				filesFolder( row.area ),
				h(
					'span',
					{ class: 'cp-files-file__text' },
					h(
						row.url ? 'a' : 'span',
						{
							class: [
								'cp-files-file__name',
								row.url ? 'cp-records-table__open' : '',
							],
							href: row.url || null,
						},
						row.name
					),
					h( 'span', { class: 'cp-files-file__sub' }, row.holds )
				)
			)
		),
	];
	if ( 'upload' !== area ) {
		cells.push(
			h( 'td', null, clientCell( row.client, ctx.t( 'no_client' ) ) ),
			h(
				'td',
				null,
				h(
					'span',
					{ class: 'cp-files-where' },
					row.status
						? h(
								'span',
								null,
								statusPill( row.status.label, row.status.tone )
							)
						: null,
					row.note
						? h(
								'span',
								{ class: 'cp-files-where__area' },
								row.note
							)
						: null
				)
			)
		);
	}
	cells.push(
		h( 'td', { class: 'cp-files-nowrap' }, whenCell( row.added, false ) ),
		h( 'td', { class: 'is-num' }, sizeCell( row.size, row.copies ) ),
		h(
			'td',
			{ class: 'cp-records-table__td--go' },
			row.url ? filesIcon( 'chevron' ) : null
		)
	);
	return h(
		'tr',
		{ class: [ 'cp-records-table__row', row.url ? 'is-link' : '' ] },
		cells
	);
}

/**
 * One stored thing's row.
 *
 * @param {Object} row One entry of the answer's rows.
 * @return {HTMLElement} `tr`.
 */
export function itemRow( row ) {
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
		h(
			'td',
			null,
			row.note ? statusPill( row.note.label, row.note.tone ) : null
		),
		h( 'td', { class: 'cp-files-nowrap' }, whenCell( row.added, true ) ),
		h( 'td', { class: 'is-num' }, sizeCell( row.size, row.extra ) )
	);
}

/**
 * The folder's things as a grid: a larger picture, the name, the size, and a note when something is off.
 *
 * @param {Object[]} rows The answer's rows.
 * @return {HTMLElement} `ul.cp-files-grid`.
 */
export function itemGrid( rows ) {
	return h(
		'ul',
		{ class: 'cp-files-grid' },
		rows.map( ( row ) =>
			h(
				'li',
				{ class: 'cp-files-grid__item' },
				thumb( row.thumb, 'cp-files-thumb--large' ),
				h(
					'span',
					{ class: 'cp-files-grid__name', title: row.name },
					row.name
				),
				h(
					'span',
					{ class: 'cp-files-grid__sub' },
					h( 'span', null, row.about ),
					h( 'b', null, row.size )
				),
				row.note
					? statusPill(
							row.note.label,
							row.note.tone + ' cp-files-grid__note'
						)
					: null
			)
		)
	);
}
