/**
 * Clean out's lists (clean-page.php: mankai_portal_storage_clean_echo_head(), ..._columns() and ..._echo_row()).
 */
import { h } from '../../shell/dom.js';
import { filesIcon, filesFolder } from '../../kit/files/icons.js';
import { recordsTable, whenCell } from '../../kit/files/records.js';

/**
 * One line of a list.
 *
 * @param {Object} row One entry of a section's rows.
 * @return {HTMLElement} `tr`.
 */
function cleanRow( row ) {
	const tick = row.tick;
	return h(
		'tr',
		{ class: [ 'cp-records-table__row', row.url ? 'is-link' : '' ] },
		tick
			? h(
					'td',
					{ class: 'cp-records-table__td--tick' },
					h( 'input', {
						type: 'checkbox',
						class: 'cp-files-tick',
						value: tick.key,
						'data-kind': tick.kind,
						'data-files': String( tick.files ),
						'data-bytes': String( tick.bytes ),
						'data-name': row.name,
						'aria-label': tick.label,
					} )
				)
			: null,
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
					h( 'span', { class: 'cp-files-file__sub' }, row.sub )
				)
			)
		),
		h( 'td', { class: 'cp-files-clean-note' }, row.note ),
		h( 'td', { class: 'cp-files-nowrap' }, whenCell( row.when, false ) ),
		h( 'td', { class: 'is-num cp-files-strong' }, row.size ),
		h(
			'td',
			{ class: 'cp-records-table__td--go' },
			row.url && row.go
				? h( 'span', { class: 'cp-files-go' }, row.go )
				: null,
			row.url ? filesIcon( 'chevron' ) : null
		)
	);
}

/**
 * The columns of a list: the heading of the first holds a box that ticks the whole list.
 *
 * @param {Object[]} columns A section's columns.
 * @return {Object[]} Columns for recordsTable().
 */
function cleanColumns( columns ) {
	return columns.map( ( column ) =>
		column.tick
			? {
					key: column.key,
					node: h( 'input', {
						type: 'checkbox',
						class: 'cp-files-tick-all',
						'aria-label': column.label,
					} ),
				}
			: column
	);
}

/**
 * One list: its head (name, one line about it, what it adds up to) and its table.
 *
 * @param {Object} section One entry of the answer's sections.
 * @return {HTMLElement} `section.cp-files-section`.
 */
export function cleanSection( section ) {
	return h(
		'section',
		{
			class: [
				'cp-files-section',
				'held' === section.key ? 'cp-files-section--held' : '',
			],
		},
		h(
			'header',
			{ class: 'cp-files-section__head' },
			h(
				'div',
				{ class: 'cp-files-section__heading' },
				h( 'h2', { class: 'cp-files-section__title' }, section.title ),
				h( 'p', { class: 'cp-files-section__desc' }, section.desc )
			),
			h(
				'p',
				{ class: 'cp-files-section__total' },
				h( 'b', null, section.size ),
				h( 'span', null, section.count )
			)
		),
		recordsTable( {
			label: section.title,
			columns: cleanColumns( section.columns ),
			rows: section.rows.map( cleanRow ),
		} )
	);
}
