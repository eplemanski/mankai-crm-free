/**
 * The templates table's rows (renderer.php, mankai_comm_admin_quick_emails_page()): name, a preview of the
 * message, and Edit and Delete. Each Edit button keeps the data-* the PHP page's script reads. The controls'
 * clicks are the screen's (index.js); each control is known by the map the view fills, not by a marker.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';

/**
 * One template's row.
 *
 * @param {Object}   row  A template (quick-emails.list).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what each control does.
 * @return {HTMLElement} The `<tr>`.
 */
export function templateRow( row, t, mark ) {
	return h(
		'tr',
		{ class: 'cp-qe-row', 'data-id': row.id },
		cell(
			{ cls: 'cp-qem-title', label: t( 'col_template' ) },
			h( 'span', { class: 'cp-qem-title__text' }, row.title )
		),
		cell(
			{ cls: 'cp-qem-preview', label: t( 'col_preview' ) },
			h( 'span', { class: 'cp-qem-preview__text' }, row.preview )
		),
		cell(
			{ cls: 'cp-qem-actions', label: t( 'col_actions' ) },
			rowActions(
				row.may.edit
					? mark(
							'edit',
							button( {
								variant: 'secondary',
								small: true,
								label: t( 'edit' ),
								extra: 'cp-qe-edit',
								attrs: {
									'data-id': row.id,
									'data-title': row.title,
									'data-body': row.body,
								},
							} )
						)
					: null,
				row.may.delete
					? mark(
							'delete',
							button( {
								variant: 'danger',
								small: true,
								label: t( 'delete' ),
								extra: 'cp-qe-delete',
								attrs: { 'data-id': row.id },
							} )
						)
					: null
			)
		)
	);
}
