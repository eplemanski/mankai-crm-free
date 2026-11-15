/**
 * The print shop editor's close bar (editor.php, mankai_admin_portal_register_close_command_bar()): Close, the shop's name,
 * and on the right the Actions menu (Delete print shop, for a shop that exists) and Save.
 */
import { h, svg } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';

/**
 * The Actions menu (mankai_workspace_header_actions_menu()): a native details menu with the one destructive item.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} `div.cp-ws-split-menus`.
 */
function actionsMenu( ctx ) {
	const chevron = h(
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
	return h(
		'div',
		{ class: 'cp-ws-split-menus', 'data-cp-ws-split-menus': '1' },
		h(
			'details',
			{ class: 'cp-ws-menupop' },
			h(
				'summary',
				{ class: 'cp-ap-context-command-bar__item' },
				ctx.t( 'actions' ),
				chevron
			),
			h(
				'div',
				{ class: 'cp-ws-menupop__panel', role: 'menu' },
				h(
					'button',
					{
						type: 'button',
						class: 'cp-ws-menupop__item cp-ws-menupop__item--danger',
						role: 'menuitem',
						id: 'psp-delete',
					},
					h( 'span', {
						class: 'dashicons dashicons-trash',
						'aria-hidden': 'true',
					} ),
					ctx.t( 'delete_item' )
				)
			)
		)
	);
}

/**
 * The bar.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Object}  meta  The answer's meta (heading, close).
 * @param {boolean} isNew Whether the shop is a new one (no Actions menu).
 * @return {Object} { parts: [ spacer, bar ], save }.
 */
export function editorBar( ctx, meta, isNew ) {
	const save = h(
		'button',
		{
			type: 'button',
			id: 'psp-save',
			class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta',
			disabled: true,
		},
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			ctx.t( 'save' )
		)
	);
	const parts = closeBar( {
		context: 'print-products-edit',
		closeUrl: meta.close,
		closeLabel: ctx.t( 'close' ),
		title: meta.heading,
		right: [ isNew ? null : actionsMenu( ctx ), save ],
		replacesNav: true,
	} );
	return { parts, save };
}
