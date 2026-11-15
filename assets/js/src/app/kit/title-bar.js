/**
 * The shell's default command bar (KIT-CATALOG section 4): the route's title in the middle, nothing either side, as
 * mankai_admin_portal_render_default_unified_chrome() prints it for a page that queued no bar (Tasks; the form
 * builder's page for a form that is not there). Place it with setCommandBar().
 */
import { h } from '../shell/dom.js';

/**
 * The default title bar.
 *
 * @param {string} title The route's title.
 * @return {HTMLElement[]} [ spacer, bar ] for setCommandBar().
 */
export function titleBar( title ) {
	const col = ( name, ...kids ) =>
		h(
			'div',
			{
				class:
					'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--' +
					name,
			},
			kids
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
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--unified',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': 'unified-default',
				'data-cp-unified-chrome': '1',
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__motion-root' },
				h(
					'div',
					{ class: 'cp-ap-context-command-bar__inner' },
					col( 'left' ),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							role: 'status',
						},
						h(
							'span',
							{
								class: 'cp-ap-context-command-bar__edit-heading-text',
							},
							title
						)
					),
					col( 'right' )
				)
			)
		),
	];
}
