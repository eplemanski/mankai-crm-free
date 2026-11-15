/**
 * The workspace page around the rail and the record (mankai_workspace_render_page(),
 * mankai_workspace_render_list_pane() and mankai_workspace_render_main_pane()): the page wrapper, `#cp-ws` with
 * the state it opened with (its data attributes are written once, as PHP prints them; cp-workspace.js never
 * changes them), the list section with the rail's head, rows and foot, and the main section with the record's
 * pane and the polite live region.
 */
import { h } from '../../shell/dom.js';

/**
 * The state `#cp-ws` carries, as PHP prints it on a page load.
 *
 * @param {Object} state The state.
 * @return {Object} Attribute => value.
 */
function stateAttrs( state ) {
	return {
		'data-selected-id': String( state.id ),
		'data-mode': state.mode,
		'data-view': state.view,
		'data-status': state.status,
		'data-attention': state.attention,
		'data-search': state.search,
	};
}

/**
 * `#cp-ws`'s state attributes written again, for a draw that stands for a page load (a link to the list
 * from elsewhere, the reload cp-undo.js makes after an action it can undo). Nothing else changes them.
 *
 * @param {Element} root  `#cp-ws`.
 * @param {Object}  state The state.
 */
export function stampState( root, state ) {
	Object.entries( stateAttrs( state ) ).forEach( ( [ name, value ] ) =>
		root.setAttribute( name, value )
	);
}

/**
 * Draws the page.
 *
 * @param {Object}  spec
 * @param {string}  spec.entity    data-entity (quote, invoice, print_order, session).
 * @param {string}  spec.variant   The layout's class (`cp-ws--list-rail`).
 * @param {Object}  spec.state     The state it opens with.
 * @param {string}  spec.listLabel The list section's name.
 * @param {string}  spec.mainLabel The main section's name.
 * @param {Element} spec.rail      The rail's head.
 * @param {Object}  spec.rows      kit/workspace/rows.js.
 * @param {?Node}   spec.head      What the main section shows above the record (the sessions work chrome).
 * @return {Object} { wrap, root, list, listScroll, scroll, body, live }.
 */
export function drawLayout( spec ) {
	const state = spec.state;
	const listScroll = h(
		'div',
		{
			class: 'cp-ws-list__scroll',
			id: 'cp-ws-list-scroll',
			tabindex: '-1',
		},
		spec.rows.el,
		spec.rows.foot
	);
	const list = h(
		'section',
		{ class: 'cp-ws-list', id: 'cp-ws-list', 'aria-label': spec.listLabel },
		spec.rail,
		listScroll
	);
	const body = h( 'div', {
		class: 'cp-ws-main__body',
		id: 'cp-ws-main-body',
		'aria-live': 'off',
	} );
	const scroll = h(
		'div',
		{ class: 'cp-ws-main__scroll', id: 'cp-ws-main-scroll' },
		body
	);
	const live = h( 'div', {
		class: 'cp-ws-live screen-reader-text',
		id: 'cp-ws-live',
		'aria-live': 'polite',
	} );
	const root = h(
		'div',
		Object.assign(
			{
				class: [ 'cp-ws', spec.variant ],
				id: 'cp-ws',
				'data-entity': spec.entity,
			},
			stateAttrs( state )
		),
		list,
		h(
			'section',
			{
				class: 'cp-ws-main',
				id: 'cp-ws-main',
				'aria-label': spec.mainLabel,
			},
			spec.head || null,
			scroll,
			live
		)
	);
	const wrap = h(
		'div',
		{ class: 'wrap admin-page-layout cp-ws-wrap', id: 'cp-ws-wrap' },
		root
	);
	return { wrap, root, list, listScroll, scroll, body, live };
}
