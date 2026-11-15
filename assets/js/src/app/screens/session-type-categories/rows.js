/**
 * The categories table's rows (renderer.php, mankai_portal_admin_render_session_type_categories()): name
 * and link key, how many session types, Shown, the order controls, and Edit, Copy link and Delete. The
 * controls' clicks are the screen's (actions.js); a move or delete control keeps the PHP page's own
 * nonced address, so it still works as a plain link.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';

/**
 * The order controls: an address when the row can move that way, a disabled button when it cannot.
 *
 * @param {Object}   row  A category.
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The cell.
 */
function orderCell( row, t, mark ) {
	const move = ( dir, icon, label ) =>
		mark(
			'move-' + dir,
			button( {
				variant: 'secondary',
				small: true,
				icon,
				ariaLabel: label,
				href: row.urls[ dir ],
				disabled: ! row.may[ dir ] || ! row.urls[ dir ],
			} )
		);
	return cell(
		{ cls: 'mk-tax-actions', label: t( 'order' ) },
		rowActions(
			move( 'up', 'arrow-up-alt2', t( 'move_up' ) ),
			move( 'down', 'arrow-down-alt2', t( 'move_down' ) )
		)
	);
}

/**
 * Edit, Copy link (when the category has a booking link) and Delete.
 *
 * @param {Object}   row  A category.
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The cell.
 */
function actionsCell( row, t, mark ) {
	return cell(
		{ cls: 'mk-tax-actions', label: t( 'actions' ) },
		rowActions(
			mark(
				'edit',
				button( {
					variant: 'secondary',
					small: true,
					label: t( 'edit' ),
					extra: 'mk-tax-open-edit',
				} )
			),
			row.link
				? mark(
						'copy',
						button( {
							variant: 'secondary',
							small: true,
							label: t( 'copy_link' ),
						} )
					)
				: null,
			mark(
				'delete',
				button( {
					variant: 'danger',
					small: true,
					label: t( 'delete' ),
					href: row.urls.delete,
					extra: 'mk-tax-del',
				} )
			)
		)
	);
}

/**
 * One category's row.
 *
 * @param {Object}   row  A category (session-type-categories.list).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what each control does (actions.js), so
 *                        no marker is added to the markup.
 * @return {HTMLElement} The `<tr>`.
 */
export function categoryRow( row, t, mark ) {
	return h(
		'tr',
		{ class: row.active ? null : 'cp-ap-st-row--inactive' },
		cell(
			{ cls: 'mk-tax-name', label: t( 'name' ) },
			h( 'span', { class: 'mk-tax-name__text' }, row.name ),
			h( 'span', { class: 'cpbk-id mk-tax-name__slug' }, row.key )
		),
		cell(
			{ cls: 'mk-tax-count', label: t( 'types' ) },
			String( row.count )
		),
		cell( { cls: 'mk-tax-count', label: t( 'shown' ) }, row.shown ),
		orderCell( row, t, mark ),
		actionsCell( row, t, mark )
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
