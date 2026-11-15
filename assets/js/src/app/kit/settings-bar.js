/**
 * The Settings command bar (KIT-CATALOG section 2, settings variant), in its unified form: what
 * mankai_portal_admin_register_settings_shell_command_bar() (src/shell/settings-tabs.php) queues and the
 * shell makes of it. A hub-list bar with a Back link to the dashboard on the left, the tab's title, and the
 * page's own actions at the end. Place it with setCommandBar().
 */
import { h, svg } from '../shell/dom.js';
import { barSpacer } from './hub-bar.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

/**
 * The Back to dashboard link (mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link()).
 *
 * @param {Object} back { url, aria, full, short }.
 * @return {HTMLElement} The link.
 */
function backLink( back ) {
	const part =
		'cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--';
	return h(
		'a',
		{
			href: back.url,
			class: 'cp-ap-context-command-bar__back cp-ap-hub-back-to-dashboard',
			'aria-label': back.aria,
		},
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__back-chevron',
				'aria-hidden': 'true',
			},
			svg(
				'svg',
				{
					width: '18',
					height: '18',
					viewBox: '0 0 24 24',
					fill: 'none',
					xmlns: SVG_NS,
					focusable: 'false',
				},
				svg( 'path', {
					d: 'M15 18l-6-6 6-6',
					stroke: 'currentColor',
					'stroke-width': '2',
					'stroke-linecap': 'round',
					'stroke-linejoin': 'round',
				} )
			)
		),
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__back-label' },
			h( 'span', { class: part + 'full' }, back.full ),
			h( 'span', { class: part + 'short' }, back.short )
		)
	);
}

/**
 * The bar.
 *
 * @param {Object}    bar
 * @param {string}    bar.context data-cp-shell-context (portal-settings).
 * @param {string}    bar.title   The tab's title (Diagnostics).
 * @param {Object}    bar.back    { url, aria, full, short }.
 * @param {Element[]} bar.actions The page's own items at the end.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function settingsBar( bar ) {
	return [
		barSpacer(),
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--portal-settings-hub cp-projects-hub--shell-profile',
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': bar.context,
			},
			h(
				'div',
				{
					class: 'cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked',
				},
				h(
					'div',
					{ class: 'cp-hub-shell-row cp-hub-shell-row--title' },
					h(
						'div',
						{ class: 'cp-projects-shell-title-rail' },
						h(
							'div',
							{
								class: 'cp-projects-shell-title-rail__lead cp-ap-hub-back-to-dashboard-wrap',
							},
							backLink( bar.back )
						),
						h(
							'div',
							{
								class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
								role: 'status',
							},
							h(
								'span',
								{ class: 'cp-projects-shell-heading-row' },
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
								class: 'cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions',
							},
							bar.actions
						)
					)
				)
			)
		),
	];
}
