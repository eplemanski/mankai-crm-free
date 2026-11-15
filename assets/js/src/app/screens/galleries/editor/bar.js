/**
 * The editor's command bar (edit-screen-sections.php: mankai_portal_gallery_editor_queue_command_bar()), in its
 * unified form: Close, the gallery's name, Preview, Deliver (shown only while the gallery can be delivered) and the
 * Actions menu, which stays server-made (the menu's items are a filter's answer).
 */
import { h } from '../../../shell/dom.js';
import { barSpacer } from '../../../kit/hub-bar.js';
import { serverNodes } from '../../../kit/pane-host.js';

const COL = 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--';
const ITEM = 'cp-ap-context-command-bar__item';

/**
 * A bar item's icon and label.
 *
 * @param {string} icon  The dashicon's name.
 * @param {string} label The words.
 * @return {HTMLElement[]} The icon and the label.
 */
function iconLabel( icon, label ) {
	return [
		h( 'span', {
			class: 'dashicons dashicons-' + icon,
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, label ),
	];
}

/**
 * The bar.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} bar The `bar` part of the answer.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function editorBar( ctx, bar ) {
	const t = ctx.t;
	const doc = ctx.root.ownerDocument;
	const tools = h( 'div', { class: 'cp-gal-edit-header-actions' } );
	if ( bar.preview_url ) {
		tools.append(
			h(
				'a',
				{
					href: bar.preview_url,
					class: ITEM + ' cp-gal-edit-preview',
					target: '_blank',
					rel: 'noopener noreferrer',
					title: bar.preview_tip,
				},
				iconLabel( 'external', t( 'preview' ) )
			)
		);
	}
	tools.append(
		h(
			'button',
			{
				type: 'button',
				class:
					ITEM +
					' cp-ap-context-command-bar__item--deliver cp-gal-edit-deliver',
				id: 'cp-gs-deliver-btn',
				hidden: ! bar.can_deliver,
			},
			iconLabel( 'yes-alt', t( 'deliver' ) )
		),
		...serverNodes( bar.actions.html, doc )
	);
	return [
		barSpacer(),
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--gallery-edit cp-projects-hub--shell-profile',
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': 'gallery-edit',
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__motion-root' },
				h(
					'div',
					{ class: 'cp-ap-context-command-bar__inner' },
					h(
						'div',
						{ class: COL + 'left' },
						h(
							'a',
							{
								href: bar.close_url,
								class: ITEM + ' cp-nav-back cp-gal-edit-close',
								'aria-label': t( 'close' ),
							},
							iconLabel( 'no-alt', t( 'close' ) )
						)
					),
					h(
						'div',
						{
							class:
								COL +
								'center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-view-title',
							role: 'status',
						},
						h(
							'span',
							{
								class: 'cp-ap-context-command-bar__edit-heading-text',
							},
							bar.heading
						)
					),
					h( 'div', { class: COL + 'right' }, tools )
				)
			)
		),
	];
}
