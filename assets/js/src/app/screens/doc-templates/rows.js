/**
 * The Documents table's rows (renderer.php, mankai_portal_admin_render_template_list()): the template's title and a
 * start of its text, its category, when it was last saved, and Edit and Delete. Delete is the page's own link (the
 * admin-post address with its nonce); the CRM's confirm dialog asks first through the attributes the link carries, as
 * on the PHP page: its script (cp-portal-dialog.js) is on every staff page.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';

/**
 * One template's row.
 *
 * @param {Object}   row A row of doc-templates.list.
 * @param {Function} t   Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function templateRow( row, t ) {
	const actions = rowActions(
		button( {
			variant: 'primary',
			small: true,
			label: t( 'edit' ),
			href: row.urls.edit,
			extra: 'cp-dt-action-btn',
		} ),
		button( {
			variant: 'danger',
			small: true,
			label: t( 'delete' ),
			href: row.urls.delete,
			extra: 'cp-dt-action-btn',
			attrs: {
				'data-cp-confirm': t( 'delete_confirm' ),
				'data-cp-confirm-title': t( 'delete_title' ),
				'data-cp-confirm-danger': '1',
				'data-cp-confirm-ok': t( 'delete' ),
			},
		} )
	);
	actions.classList.add( 'cp-dt-actions-btns' );
	return h(
		'tr',
		{ class: 'cp-doc-template-row', 'data-cat': row.category.key },
		cell(
			{ cls: 'cp-doc-col-template', label: t( 'col_template' ) },
			h(
				'div',
				{ class: 'cp-doc-template-cell' },
				h(
					'a',
					{
						href: row.urls.edit,
						class: 'cp-doc-template-cell__title',
					},
					row.title
				),
				row.snippet
					? h(
							'p',
							{ class: 'cp-doc-template-cell__snippet' },
							row.snippet
						)
					: null
			)
		),
		cell(
			{ cls: 'cp-doc-col-category', label: t( 'col_category' ) },
			h(
				'span',
				{
					class: 'cp-doc-template-category',
					'data-cat': row.category.key,
				},
				row.category.label
			)
		),
		cell(
			{ cls: 'cp-doc-col-updated', label: t( 'col_updated' ) },
			row.updated
		),
		cell(
			{
				cls: 'cp-doc-col-actions cp-doc-template-actions',
				label: t( 'col_actions' ),
			},
			actions
		)
	);
}
