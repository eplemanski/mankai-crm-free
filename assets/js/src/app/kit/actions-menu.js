/**
 * The Actions menu of a record's bar (mankai_workspace_render_menupop_open(), src/features/workspace/actions-menu.php): a
 * native `details` menu, drawn from rows PHP decided (a link, a button, a divider), with the attributes the pane's
 * scripts and the screen's actions read on each row (`data-cp-*`). The pane host closes it (kit/pane-host.js).
 *
 *   <div class="cp-ws-split-menus" data-cp-ws-split-menus="1"><details class="cp-ws-menupop">
 *     <summary class="crm-btn crm-btn--accent crm-btn--sm">Actions {chevron}</summary>
 *     <div class="cp-ws-menupop__panel" role="menu">{rows}</div></details></div>
 */
import { h, svg } from '../shell/dom.js';
import { partAttrs } from './part-attrs.js';

/**
 * The chevron in the summary.
 *
 * @return {HTMLElement} `span.cp-ws-menupop__chevron`.
 */
function chevron() {
	return h(
		'span',
		{ class: 'cp-ws-menupop__chevron', 'aria-hidden': 'true' },
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '12',
				height: '12',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
			svg( 'polyline', { points: '6 9 12 15 18 9' } )
		)
	);
}

/**
 * One row of the menu.
 *
 * @param {Object} row { kind: link|button|sep, label, icon, danger, attrs }.
 * @return {HTMLElement} The row.
 */
export function menuRow( row ) {
	if ( 'sep' === row.kind ) {
		return h( 'div', { class: 'cp-ws-menupop__sep' } );
	}
	const link = 'link' === row.kind;
	const attrs = partAttrs( row.attrs );
	// A row's own classes (the one that opens a side panel) come after the item's.
	const own =
		'cp-ws-menupop__item' +
		( row.danger ? ' cp-ws-menupop__item--danger' : '' ) +
		( attrs.class ? ' ' + attrs.class : '' );
	return h(
		link ? 'a' : 'button',
		Object.assign(
			{
				type: link ? null : 'button',
				role: 'menuitem',
			},
			attrs,
			{ class: own }
		),
		h( 'span', {
			class: 'dashicons dashicons-' + row.icon,
			'aria-hidden': 'true',
		} ),
		row.label
	);
}

/**
 * The menu.
 *
 * @param {Object} menu { label, items }.
 * @return {HTMLElement} `div.cp-ws-split-menus`.
 */
export function actionsMenu( menu ) {
	return h(
		'div',
		{ class: 'cp-ws-split-menus', 'data-cp-ws-split-menus': '1' },
		h(
			'details',
			{ class: 'cp-ws-menupop' },
			h(
				'summary',
				{ class: 'crm-btn crm-btn--accent crm-btn--sm' },
				menu.label,
				chevron()
			),
			h(
				'div',
				{ class: 'cp-ws-menupop__panel', role: 'menu' },
				menu.items.map( menuRow )
			)
		)
	);
}
