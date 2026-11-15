/**
 * The rows of the session view's Actions menu (src/features/sessions/actions-menu-rows.php): the ones before the rows
 * a module adds through its hook (Record payment, the documents, the questionnaire, the edit modules, Deliver gallery,
 * Run custom workflow) and the ones after them (the divider and Delete session), and the action sheet's grids (the same
 * actions as tiles, on narrow screens). Drawn with the kit's menu row
 * (kit/actions-menu.js) into the menu PHP prints around them; the work chrome moves the whole menu into the bar
 * (kit/work-chrome.js). The rows a module adds, and the dialog each opens, are the server's own, between the two.
 */
import { h } from '../../../shell/dom.js';
import { menuRow } from '../../../kit/actions-menu.js';
import { partAttrs } from '../../../kit/part-attrs.js';

/**
 * Draws the rows.
 *
 * @param {Object} data mankai_app_shape_sessions_part_menu_rows(): { rows: [ { kind, label, icon, danger, attrs } ] }.
 * @return {DocumentFragment} The rows, one after another.
 */
export function menuRows( data ) {
	const frag = document.createDocumentFragment();
	data.rows.forEach( ( row ) => frag.append( menuRow( row ) ) );
	return frag;
}

/**
 * One tile of the action sheet.
 *
 * @param {Object} tile { tag, class, icon, label, attrs }.
 * @return {HTMLElement} `li.cp-ap-action-sheet__grid-item`.
 */
function sheetTile( tile ) {
	return h(
		'li',
		{ class: 'cp-ap-action-sheet__grid-item' },
		h(
			tile.tag,
			Object.assign(
				{
					type: 'button' === tile.tag ? 'button' : null,
					class: tile.class,
				},
				partAttrs( tile.attrs )
			),
			h( 'span', {
				class: 'dashicons dashicons-' + tile.icon,
				'aria-hidden': 'true',
			} ),
			h( 'span', { class: 'cp-ap-action-sheet__row-text' }, tile.label )
		)
	);
}

/**
 * The action sheet's grids (the Actions menu on narrow screens): a title and a list of tiles each.
 *
 * @param {Object} data mankai_app_shape_sessions_part_sheet(): { sections: [ { title, label, danger, tiles } ] }.
 * @return {DocumentFragment} The titles and lists, one after another.
 */
export function actionSheet( data ) {
	const frag = document.createDocumentFragment();
	data.sections.forEach( ( section ) => {
		if ( section.title ) {
			frag.append(
				h(
					'p',
					{ class: 'cp-ap-action-sheet__grid-section-title' },
					section.title
				)
			);
		}
		frag.append(
			h(
				'ul',
				{
					class:
						'cp-ap-action-sheet__grid' +
						( section.danger
							? ' cp-ap-action-sheet__grid--danger'
							: '' ),
					role: 'list',
					'aria-label': section.label,
				},
				section.tiles.map( sheetTile )
			)
		);
	} );
	return frag;
}
