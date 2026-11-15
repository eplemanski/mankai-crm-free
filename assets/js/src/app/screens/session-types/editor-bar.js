/**
 * The Session type editor's command bar (src/features/session-types/renderer.php,
 * mankai_portal_admin_register_session_type_edit_shell_command_bar(), and header-actions.php): Close on the left, the
 * heading in the middle, the Actions menu and Save on the right. Every word comes from the resource's `bar`.
 *
 * Save is drawn disabled in this step (the editor is read-only; the next step wires it to the save function). The
 * Actions menu is the native `details.cp-ws-menupop` whose one-open, click-outside and Escape behaviour is the reused
 * script assets/js/cp-actions-menu.js (it listens on the document and is loaded for this route).
 */
import { h, svg } from '../../shell/dom.js';

/**
 * One item of the Actions menu.
 *
 * @param {Object} item { tag, label, icon, danger, attrs }.
 * @return {HTMLElement} The link or button.
 */
function menuItem( item ) {
	const attrs = Object.assign( {}, item.attrs );
	return h(
		item.tag,
		Object.assign(
			{
				class: [
					'cp-ws-menupop__item',
					item.danger ? 'cp-ws-menupop__item--danger' : '',
				],
				role: 'menuitem',
				type: 'button' === item.tag ? 'button' : null,
			},
			attrs
		),
		h( 'span', {
			class: 'dashicons dashicons-' + item.icon,
			'aria-hidden': 'true',
		} ),
		item.label
	);
}

/**
 * The Actions menu: the items in order, then, after a divider, the destructive ones.
 *
 * @param {Object} bar The resource's bar (actions, actions_label).
 * @return {HTMLElement|null} The menu, or null when there are no items.
 */
function actionsMenu( bar ) {
	if ( ! bar.actions.length ) {
		return null;
	}
	const safe = bar.actions.filter( ( item ) => ! item.danger );
	const danger = bar.actions.filter( ( item ) => item.danger );
	return h(
		'div',
		{ class: 'cp-ws-split-menus', 'data-cp-ws-split-menus': '1' },
		h(
			'details',
			{ class: 'cp-ws-menupop' },
			h(
				'summary',
				{ class: 'cp-ap-context-command-bar__item' },
				bar.actions_label,
				h(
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
				)
			),
			h(
				'div',
				{ class: 'cp-ws-menupop__panel', role: 'menu' },
				safe.map( menuItem ),
				safe.length && danger.length
					? h( 'div', { class: 'cp-ws-menupop__sep' } )
					: null,
				danger.map( menuItem )
			)
		)
	);
}

/**
 * The bar and its spacer, to be placed with setCommandBar().
 *
 * @param {Object}  bar  The resource's bar.
 * @param {boolean} live Save works (false in this step: it is drawn disabled).
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function editorBar( bar, live ) {
	const close = h(
		'a',
		{
			href: bar.close.url,
			class: 'cp-ap-context-command-bar__item cp-nav-back',
			'aria-label': bar.close.aria,
		},
		h( 'span', {
			class: 'dashicons dashicons-no-alt',
			'aria-hidden': 'true',
		} ),
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			bar.close.label
		)
	);
	const save = h(
		'button',
		{
			type: 'submit',
			form: 'cp-ste-form',
			class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta',
			disabled: ! live,
		},
		h( 'span', {
			class: 'dashicons dashicons-' + bar.save.icon,
			'aria-hidden': 'true',
		} ),
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			bar.save.label
		)
	);
	return [
		h( 'div', {
			class: 'cp-ap-context-command-bar__flow-spacer',
			id: 'cp-ap-context-command-bar-spacer',
			'aria-hidden': 'true',
		} ),
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--unified cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--session-type-edit-shell cp-projects-hub--shell-profile',
				id: 'cp-ap-context-command-bar',
				'data-cp-unified-chrome': '1',
				'data-cp-shell-context': bar.context,
				'data-cp-entity-panel-nonce': '',
				'data-cp-entity-type': 'session_type',
				'data-cp-entity-id': bar.entity,
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__motion-root' },
				h(
					'div',
					{ class: 'cp-ap-context-command-bar__inner' },
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left',
						},
						close
					),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							role: 'status',
						},
						h(
							'span',
							{ class: 'cp-ste-shell-heading-row' },
							h(
								'span',
								{
									class: 'cp-ap-context-command-bar__edit-heading-text',
								},
								bar.title
							)
						)
					),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right',
						},
						actionsMenu( bar ),
						save
					)
				)
			)
		),
	];
}
