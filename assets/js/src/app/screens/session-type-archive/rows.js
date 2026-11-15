/**
 * The archive table's rows (renderer.php, mankai_portal_admin_session_type_archive_echo_row()): name and key,
 * category, price, when it was archived, and Restore and Delete permanently. The controls' clicks are the
 * screen's (actions.js); each keeps the PHP page's own nonced address, so it still works as a plain link.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';

/**
 * One archived session type's row.
 *
 * @param {Object}   row  A type (session-type-archive.list).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what each control does (actions.js), so
 *                        no marker is added to the markup.
 * @return {HTMLElement} The `<tr>`.
 */
export function archiveRow( row, t, mark ) {
	return h(
		'tr',
		null,
		cell(
			{ cls: 'mk-tax-name', label: t( 'name' ) },
			h( 'span', { class: 'mk-tax-name__text' }, row.label ),
			h( 'span', { class: 'cpbk-id mk-tax-name__slug' }, row.key )
		),
		cell( { label: t( 'category' ) }, row.category ),
		cell( { label: t( 'price' ) }, row.price.text ),
		cell( { label: t( 'archived' ) }, row.archived.text ),
		cell(
			{ cls: 'mk-tax-actions', label: t( 'actions' ) },
			rowActions(
				mark(
					'restore',
					button( {
						variant: 'secondary',
						small: true,
						label: t( 'restore' ),
						href: row.urls.restore,
					} )
				),
				mark(
					'delete',
					button( {
						variant: 'danger',
						small: true,
						label: t( 'delete' ),
						href: row.urls.delete,
					} )
				)
			)
		)
	);
}

/**
 * The row of an empty list.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} `tr.mk-tax-empty-row`.
 */
export function emptyRow( t ) {
	return h(
		'tr',
		{ class: 'mk-tax-empty-row' },
		cell( { colspan: '5' }, t( 'empty' ) )
	);
}
